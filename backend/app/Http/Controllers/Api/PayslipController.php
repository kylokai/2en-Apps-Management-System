<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class PayslipController extends Controller
{
    /** Roles allowed to upload, correct and review every employee's payslips. */
    private const HR_ROLES = ['HR_ADMIN', 'HR_MANAGER'];

    /** Finance may review payroll records but cannot upload or delete. */
    private const VIEW_ALL_ROLES = ['HR_ADMIN', 'HR_MANAGER', 'FINANCE'];

    /**
     * Resolve the signed-in account from the bearer token issued at login.
     */
    private function actor(Request $request): ?UserAccount
    {
        $token = $request->bearerToken();
        if (!$token) {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($token);
        if (!$accessToken || ($accessToken->expires_at && $accessToken->expires_at->isPast())) {
            return null;
        }

        $account = $accessToken->tokenable;

        if (!$account instanceof UserAccount || $account->status !== 'Active') {
            return null;
        }

        return $account;
    }

    private function roleCodes(UserAccount $account): array
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $account->id)
            ->pluck('roles.code')
            ->all();
    }

    private function ownEmployeeId(UserAccount $account): ?int
    {
        $id = DB::table('employees')->where('user_id', $account->id)->value('id');

        return $id ? (int) $id : null;
    }

    private function audit(Request $request, UserAccount $account, string $action, int $employeeId, int $recordId, array $after): void
    {
        DB::table('audit_logs')->insert([
            'actor_user_id' => $account->id,
            'actor_role' => $this->roleCodes($account)[0] ?? null,
            'action' => $action,
            'table_name' => 'payslips',
            'record_id' => $recordId,
            'employee_id' => $employeeId,
            'after_json' => json_encode($after),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * HR / Finance see all monthly records (with optional filters).
     * Everyone else is silently limited to their own payslips.
     */
    public function index(Request $request)
    {
        $account = $this->actor($request);
        if (!$account) {
            return response()->json(['message' => 'Sesi tamat. Sila log masuk semula.'], 401);
        }

        $request->validate([
            'employee_id' => 'nullable|integer',
            'month' => 'nullable|date_format:Y-m',
            'year' => 'nullable|digits:4',
            'q' => 'nullable|string|max:100',
        ]);

        $roles = $this->roleCodes($account);
        $canManage = (bool) array_intersect($roles, self::HR_ROLES);
        $canViewAll = (bool) array_intersect($roles, self::VIEW_ALL_ROLES);
        $ownId = $this->ownEmployeeId($account);

        if (!$canViewAll && !$ownId) {
            return response()->json(['message' => 'Tiada rekod gaji untuk akaun ini.'], 403);
        }

        $query = DB::table('payslips as ps')
            ->join('employees as e', 'e.id', '=', 'ps.employee_id')
            ->leftJoin('user_accounts as ua', 'ua.id', '=', 'ps.uploaded_by')
            ->select([
                'ps.id',
                'ps.employee_id',
                'e.employee_no',
                'e.full_name',
                'ps.pay_month',
                'ps.title',
                'ps.file_name',
                'ps.mime_type',
                'ps.size_bytes',
                'ps.version',
                'ps.notes',
                'ps.uploaded_by',
                'ua.username as uploaded_by_name',
                'ps.created_at as uploaded_at',
            ]);

        if (!$canViewAll) {
            $query->where('ps.employee_id', $ownId);
        } elseif ($request->filled('employee_id')) {
            $query->where('ps.employee_id', $request->integer('employee_id'));
        }

        if ($request->filled('month')) {
            $query->where('ps.pay_month', $request->string('month')->toString());
        }
        if ($request->filled('year')) {
            $query->where('ps.pay_month', 'like', $request->string('year')->toString() . '-%');
        }
        if ($request->filled('q')) {
            $term = '%' . $request->string('q')->toString() . '%';
            $query->where(function ($w) use ($term) {
                $w->where('e.full_name', 'like', $term)
                    ->orWhere('e.employee_no', 'like', $term);
            });
        }

        $rows = $query->orderByDesc('ps.pay_month')
            ->orderBy('e.full_name')
            ->get();

        $this->audit($request, $account, 'VIEW_SENSITIVE', $ownId ?? 0, 0, [
            'resource' => 'payslips.index',
            'records' => $rows->count(),
        ]);

        return response()->json([
            'status' => 'success',
            'can_manage' => $canManage,
            'can_view_all' => $canViewAll,
            'data' => $rows,
        ]);
    }

    /**
     * Stream a stored payslip file. Access is checked against the token owner.
     */
    public function download(Request $request, $id)
    {
        $account = $this->actor($request);
        if (!$account) {
            return response()->json(['message' => 'Sesi tamat. Sila log masuk semula.'], 401);
        }

        $payslip = DB::table('payslips')->where('id', $id)->first();
        if (!$payslip) {
            return response()->json(['message' => 'Payslip tidak ditemui.'], 404);
        }

        $roles = $this->roleCodes($account);
        $canViewAll = (bool) array_intersect($roles, self::VIEW_ALL_ROLES);
        $ownId = $this->ownEmployeeId($account);

        if (!$canViewAll && (int) $payslip->employee_id !== $ownId) {
            return response()->json(['message' => 'Anda hanya boleh melihat payslip sendiri.'], 403);
        }

        if (!Storage::exists($payslip->file_path)) {
            return response()->json(['message' => 'Fail payslip tidak ditemui pada storan.'], 404);
        }

        $this->audit($request, $account, 'EXPORT', (int) $payslip->employee_id, (int) $payslip->id, [
            'pay_month' => $payslip->pay_month,
            'file_name' => $payslip->file_name,
        ]);

        return Storage::download($payslip->file_path, $payslip->file_name, [
            'Content-Type' => $payslip->mime_type,
        ]);
    }

    /**
     * HR upload / replacement. One payslip per employee per month;
     * re-uploading keeps a version counter and replaces the old file.
     */
    public function store(Request $request)
    {
        $account = $this->actor($request);
        if (!$account) {
            return response()->json(['message' => 'Sesi tamat. Sila log masuk semula.'], 401);
        }

        if (!(bool) array_intersect($this->roleCodes($account), self::HR_ROLES)) {
            return response()->json(['message' => 'Hanya HR dibenarkan memuat naik payslip.'], 403);
        }

        $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'pay_month' => 'required|date_format:Y-m',
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'title' => 'nullable|string|max:150',
            'notes' => 'nullable|string|max:500',
        ]);

        $employeeId = $request->integer('employee_id');
        $payMonth = $request->string('pay_month')->toString();
        $employee = DB::table('employees')->where('id', $employeeId)->first();
        $existing = DB::table('payslips')
            ->where('employee_id', $employeeId)
            ->where('pay_month', $payMonth)
            ->first();

        $version = $existing ? (int) $existing->version + 1 : 1;
        $extension = strtolower($request->file('file')->getClientOriginalExtension());
        $fileName = sprintf(
            '%s_%s_v%d_%s.%s',
            Str::slug($employee->employee_no ?? 'EMP'),
            str_replace('-', '', $payMonth),
            $version,
            Str::random(8),
            $extension,
        );
        $filePath = 'payslips/' . $fileName;

        Storage::putFileAs('payslips', $request->file('file'), $fileName, 'private');

        $values = [
            'title' => $request->input('title') ?: 'Monthly payslip',
            'file_name' => $request->file('file')->getClientOriginalName(),
            'file_path' => $filePath,
            'mime_type' => $request->file('file')->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => $request->file('file')->getSize(),
            'version' => $version,
            'notes' => $request->input('notes'),
            'uploaded_by' => $account->id,
            'updated_at' => now(),
        ];

        DB::table('payslips')->updateOrInsert(
            ['employee_id' => $employeeId, 'pay_month' => $payMonth],
            $values + ['created_at' => now()],
        );

        $recordId = (int) DB::table('payslips')
            ->where('employee_id', $employeeId)
            ->where('pay_month', $payMonth)
            ->value('id');

        if ($existing && $existing->file_path !== $filePath && Storage::exists($existing->file_path)) {
            Storage::delete($existing->file_path);
        }

        $this->audit($request, $account, $existing ? 'UPDATE' : 'CREATE', $employeeId, $recordId, [
            'pay_month' => $payMonth,
            'employee_no' => $employee->employee_no ?? null,
            'file_name' => $values['file_name'],
            'version' => $version,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $existing
                ? "Payslip {$payMonth} untuk {$employee->full_name} dikemas kini (versi {$version})."
                : "Payslip {$payMonth} untuk {$employee->full_name} berjaya dimuat naik.",
            'id' => $recordId,
        ], $existing ? 200 : 201);
    }

    /**
     * HR-only removal of an incorrect payslip record and its file.
     */
    public function destroy(Request $request, $id)
    {
        $account = $this->actor($request);
        if (!$account) {
            return response()->json(['message' => 'Sesi tamat. Sila log masuk semula.'], 401);
        }

        if (!(bool) array_intersect($this->roleCodes($account), self::HR_ROLES)) {
            return response()->json(['message' => 'Hanya HR dibenarkan memadam payslip.'], 403);
        }

        $payslip = DB::table('payslips')->where('id', $id)->first();
        if (!$payslip) {
            return response()->json(['message' => 'Payslip tidak ditemui.'], 404);
        }

        if (Storage::exists($payslip->file_path)) {
            Storage::delete($payslip->file_path);
        }

        DB::table('payslips')->where('id', $id)->delete();
        $this->audit($request, $account, 'DELETE', (int) $payslip->employee_id, (int) $payslip->id, [
            'pay_month' => $payslip->pay_month,
            'file_name' => $payslip->file_name,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Rekod payslip dipadam dan direkodkan dalam audit log.',
        ]);
    }
}
