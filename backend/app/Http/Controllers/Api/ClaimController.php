<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use Carbon\Carbon;

class ClaimController extends Controller
{
    private const HR_ROLES = ['HR_ADMIN', 'HR_MANAGER', 'OWNER_BOSS'];
    private const MANAGER_ROLES = ['MANAGER', 'LINE_MANAGER'];

    // 1. Senarai Tuntutan Mengikut Peranan & Penapis Bulan
    public function index(Request $request)
    {
        $employeeId = $request->query('employee_id');
        $roleCode = $this->getEmployeeRole($employeeId);
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);

        $query = DB::table('claims as c')
            ->join('employees as e', 'c.employee_id', '=', 'e.id')
            ->leftJoin('departments as d', 'e.department_id', '=', 'd.id')
            ->leftJoin('positions as p', 'e.position_id', '=', 'p.id')
            ->select(
                'c.*',
                'e.full_name as employee_name',
                'e.employee_no',
                'e.reports_to_employee_id',
                'd.name as department_name',
                'p.title as position_title'
            )
            ->orderByDesc('c.created_at');

        if (in_array($roleCode, ['STAFF', 'INTERN', 'EMPLOYEE'])) {
            $query->where('c.employee_id', $employeeId);
        } elseif (in_array($roleCode, self::MANAGER_ROLES)) {
            $query->where(function ($q) use ($employeeId) {
                $q->where('c.employee_id', $employeeId)
                  ->orWhere(function ($sub) use ($employeeId) {
                      $sub->where('e.reports_to_employee_id', $employeeId)
                          ->where('c.status', '!=', 'DRAFT');
                  });
            });
        } else {
            $query->whereNotIn('c.status', ['DRAFT', 'PENDING_MANAGER']);
        }

        $claims = $query->get();

        foreach ($claims as $claim) {
            $cats = DB::table('claim_items')
                ->where('claim_id', $claim->id)
                ->pluck('expense_category')
                ->unique()
                ->implode(', ');
            $claim->categories_summary = $cats ?: '-';
        }

        // Ringkasan Perbelanjaan Mengikut Projek (Hanya untuk Manager & HR + Gabung Duplikat)
        if (in_array($roleCode, array_merge(self::MANAGER_ROLES, self::HR_ROLES))) {
            $rawProjects = DB::table('claims')
                ->select('project_name', DB::raw('COALESCE(approved_amount, net_amount) as amt'))
                ->whereNotIn('status', ['REJECTED', 'DRAFT'])
                ->whereYear('claim_date', $year)
                ->whereMonth('claim_date', $month)
                ->get();

            $grouped = [];
            foreach ($rawProjects as $row) {
                $cleanKey = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $row->project_name));
                if (!$cleanKey) {
                    $cleanKey = 'GENERAL';
                }

                if (!isset($grouped[$cleanKey])) {
                    $grouped[$cleanKey] = [
                        'project_name' => $cleanKey,
                        'total_claims' => 0,
                        'total_spent' => 0.0,
                    ];
                }
                $grouped[$cleanKey]['total_claims']++;
                $grouped[$cleanKey]['total_spent'] += (float) $row->amt;
            }

            usort($grouped, fn($a, $b) => $b['total_spent'] <=> $a['total_spent']);
            $projectSummary = array_values($grouped);
        } else {
            $projectSummary = [];
        }

        // Notifikasi Mengikut Peranan
        $notifications = DB::table('claim_tracking_logs as l')
            ->join('claims as c', 'l.claim_id', '=', 'c.id')
            ->join('employees as e', 'c.employee_id', '=', 'e.id')
            ->select('l.*', 'c.ref_no', 'c.id as claim_id', 'e.full_name as owner_name')
            ->where(function ($q) use ($employeeId, $roleCode) {
                if (in_array($roleCode, self::HR_ROLES)) {
                    $q->where('l.action_label', 'APPROVED_MANAGER')
                      ->orWhere(function ($sub) {
                          $sub->where('l.action_label', 'RESUBMITTED')->where('c.status', 'PENDING_HR');
                      })
                      ->orWhere(function ($sub) {
                          $sub->where('l.action_label', 'SUBMITTED')
                              ->whereIn('l.actor_role', array_merge(self::MANAGER_ROLES, self::HR_ROLES));
                      });
                } elseif (in_array($roleCode, self::MANAGER_ROLES)) {
                    $q->where(function ($sub) use ($employeeId) {
                        $sub->where('e.reports_to_employee_id', $employeeId)
                            ->where('l.action_label', 'SUBMITTED');
                    })->orWhere(function ($sub) use ($employeeId) {
                        $sub->where('c.employee_id', $employeeId)
                            ->whereIn('l.action_label', ['VERIFIED_HR', 'APPROVED_HR', 'PAID', 'REJECTED', 'KIV']);
                    });
                } else {
                    $q->where('c.employee_id', $employeeId)
                      ->whereIn('l.action_label', ['APPROVED_MANAGER', 'VERIFIED_HR', 'APPROVED_HR', 'PAID', 'REJECTED', 'KIV']);
                }
            })
            ->where('l.actor_employee_id', '!=', $employeeId)
            ->orderByDesc('l.created_at')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $claims,
            'project_summary' => $projectSummary,
            'bank_account' => $this->profileBankAccount($employeeId, $roleCode),
            'notifications' => $notifications,
        ]);
    }

    // 2. Semak Kuota Pantry Berdasarkan Site (Hanya Kira Pending, Approved & Paid)
    public function checkPantryQuota(Request $request)
    {
        $site = strtoupper(trim($request->query('site', '')));
        $date = Carbon::parse($request->query('date', now()));
        $excludeClaimId = $request->query('exclude_claim_id');

        $quota = DB::table('claim_pantry_quotas')
            ->where('site_location', $site)
            ->where('is_active', true)
            ->first();

        if (!$quota) {
            return response()->json(['has_limit' => false, 'site' => $site]);
        }

        $usedQuery = DB::table('claim_items as ci')
            ->join('claims as c', 'ci.claim_id', '=', 'c.id')
            ->where('c.pantry_site', $site)
            ->where('ci.expense_category', 'PANTRY')
            ->whereIn('c.status', ['PENDING_MANAGER', 'PENDING_HR','KIV','VERIFIED_HR', 'PAID'])
            ->whereYear('c.claim_date', $date->year)
            ->whereMonth('c.claim_date', $date->month);

        if ($excludeClaimId) {
            $usedQuery->where('c.id', '!=', $excludeClaimId);
        }

        $usedAmount = (float) $usedQuery->sum('ci.amount');
        $limit = (float) $quota->monthly_limit;
        $remaining = max(0, $limit - $usedAmount);

        return response()->json([
            'has_limit' => true,
            'site' => $site,
            'month_year' => $date->format('M Y'),
            'monthly_limit' => $limit,
            'used_amount' => $usedAmount,
            'remaining_balance' => $remaining,
        ]);
    }

    // 3. Hantar Tuntutan Baharu (Dengan Kuota Server & Medan Tambahan HR)
    public function store(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'role_code' => 'nullable|string',
            'claim_type' => 'required|string',
            'project_name' => 'required|string',
            'pantry_site' => 'nullable|string',
            'claim_date' => 'required|date',
            'advancement_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.item_date' => 'required|date',
            'items.*.expense_category' => 'required|string',
            'items.*.description' => 'required|string',
            'items.*.amount' => 'required|numeric|min:0.01',
        ]);

        $employee = DB::table('employees')->where('id', $request->employee_id)->first();
        $roleCode = $this->getEmployeeRole($employee->id);
        $isDraft = filter_var($request->is_draft, FILTER_VALIDATE_BOOLEAN);
        $overQuotaAllowed = filter_var($request->is_over_quota, FILTER_VALIDATE_BOOLEAN);

        $initialStatus = $isDraft
            ? 'DRAFT'
            : (in_array($roleCode, array_merge(self::MANAGER_ROLES, self::HR_ROLES)) ? 'PENDING_HR' : 'PENDING_MANAGER');

        $date = Carbon::parse($request->claim_date);
        [$totalAmount, $hasPantry, $pantryTotal] = $this->calculateItems($request->items);

        // Penguatkuasaan Had Kuota Pantry di Pelayan (Server Enforcement)
        if ($hasPantry && !$isDraft && !$overQuotaAllowed) {
            $site = strtoupper(trim($request->pantry_site ?? 'HQ'));
            $quotaCheck = $this->getServerPantryBalance($site, $date);
            if ($quotaCheck !== null && $pantryTotal > $quotaCheck) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Pantry amount (RM " . number_format($pantryTotal, 2) . ") exceeds remaining monthly quota for {$site} (RM " . number_format($quotaCheck, 2) . ")."
                ], 422);
            }
        }

        $advance = (float) ($request->advancement_amount ?? 0);
        $netAmount = max(0, $totalAmount - $advance);
        [$bankName, $accountNo] = $this->resolvePaymentAccount($employee->id, $roleCode, $request);

        DB::beginTransaction();
        try {
            // Format Rujukan: PC/yyyy/mm/nn untuk Petty Cash, CLAIM/PROJ/yyyy/mm/nn untuk lain-lain
            $projCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $request->project_name));
            if ($projCode === 'HQ') {
                $projCode = 'OFFICE';
            }
            $prefix = $request->claim_type === 'PETTY_CASH' ? 'PC' : ('CLAIM/' . ($projCode ?: 'GEN'));
            $pattern = $prefix . '/' . $date->format('Y/m') . '/%';
            $count = DB::table('claims')->where('ref_no', 'like', $pattern)->lockForUpdate()->count() + 1;
            $refNo = sprintf('%s/%s/%02d', $prefix, $date->format('Y/m'), $count);

            while (DB::table('claims')->where('ref_no', $refNo)->exists()) {
                $count++;
                $refNo = sprintf('%s/%s/%02d', $prefix, $date->format('Y/m'), $count);
            }

            $claimId = DB::table('claims')->insertGetId([
                'ref_no' => $refNo,
                'employee_id' => $employee->id,
                'claim_type' => $request->claim_type,
                'project_name' => strtoupper($request->project_name),
                'pantry_site' => $hasPantry && $request->pantry_site ? strtoupper($request->pantry_site) : null,
                'claim_date' => $request->claim_date,
                'total_amount' => $totalAmount,
                'advancement_amount' => $advance,
                'net_amount' => $netAmount,
                'is_over_quota' => $hasPantry ? $overQuotaAllowed : false,
                'payment_bank_name' => $bankName,
                'payment_account_no' => $accountNo,
                'status' => $initialStatus,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->saveClaimItems($claimId, $request);

            if (!$isDraft) {
                DB::table('claim_tracking_logs')->insert([
                    'claim_id' => $claimId,
                    'actor_employee_id' => $employee->id,
                    'actor_name' => $employee->full_name,
                    'actor_role' => $roleCode,
                    'action_label' => 'SUBMITTED',
                    'remarks' => ($hasPantry && $overQuotaAllowed) ? "Over Quota Pantry ({$request->pantry_site})" : null,
                    'created_at' => now(),
                ]);
            }


            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $isDraft ? "Draft $refNo saved." : "Claim $refNo submitted successfully!"
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // 4. Kemas Kini & Hantar Semula (Draft / Rejected)
    public function resubmit(Request $request, $id)
    {
        $claim = DB::table('claims')->where('id', $id)->first();

        if ($err = $this->guardStatus($claim, ['DRAFT', 'REJECTED', 'KIV'], 'edit')) {
            return $err;
        }

        if ((int) $claim->employee_id !== (int) $request->employee_id) {
            return response()->json(['message' => 'Unauthorized: Only the claim owner can edit this claim.'], 403);
        }

        $employee = DB::table('employees')->where('id', $request->employee_id)->first();
        $roleCode = $this->getEmployeeRole($employee->id);
        $isDraft = filter_var($request->is_draft, FILTER_VALIDATE_BOOLEAN);
        $overQuotaAllowed = filter_var($request->is_over_quota, FILTER_VALIDATE_BOOLEAN);

        $prior = DB::table('claim_tracking_logs')->where('claim_id', $id)->pluck('action_label')->toArray();
        $wasSubmitted = !empty(array_intersect($prior, ['SUBMITTED', 'RESUBMITTED']));
        $skipManager = in_array($claim->status, ['REJECTED', 'KIV'])
            || !empty(array_intersect($prior, ['REJECTED', 'KIV', 'APPROVED_MANAGER']))
            || in_array($roleCode, array_merge(self::MANAGER_ROLES, self::HR_ROLES));
        $nextStatus = $isDraft ? 'DRAFT' : ($skipManager ? 'PENDING_HR' : 'PENDING_MANAGER');

        [$totalAmount, $hasPantry, $pantryTotal] = $this->calculateItems($request->items);

        if ($hasPantry && !$isDraft && !$overQuotaAllowed) {
            $site = strtoupper(trim($request->pantry_site ?? 'HQ'));
            $quotaCheck = $this->getServerPantryBalance($site, Carbon::parse($claim->claim_date), $id);
            if ($quotaCheck !== null && $pantryTotal > $quotaCheck) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Pantry amount exceeds remaining monthly quota for {$site} (RM " . number_format($quotaCheck, 2) . ")."
                ], 422);
            }
        }

        $advance = (float) ($request->advancement_amount ?? 0);
        $netAmount = max(0, $totalAmount - $advance);
        [$bankName, $accountNo] = $this->resolvePaymentAccount($employee->id, $roleCode, $request);

        DB::beginTransaction();
        try {
            DB::table('claims')->where('id', $id)->update([
                'claim_type' => $request->claim_type,
                'project_name' => strtoupper($request->project_name),
                'pantry_site' => $hasPantry && $request->pantry_site ? strtoupper($request->pantry_site) : null,
                'total_amount' => $totalAmount,
                'advancement_amount' => $advance,
                'net_amount' => $netAmount,
                'approved_amount' => null,
                'is_over_quota' => $hasPantry ? $overQuotaAllowed : false,
                'payment_bank_name' => $bankName,
                'payment_account_no' => $accountNo,
                'status' => $nextStatus,
                'rejection_remarks' => $isDraft ? $claim->rejection_remarks : null,
                'updated_at' => now(),
            ]);

            DB::table('claim_items')->where('claim_id', $id)->delete();
            $this->saveClaimItems($id, $request);

            if (!$isDraft) {
                DB::table('claim_tracking_logs')->insert([
                    'claim_id' => $id,
                    'actor_employee_id' => $employee->id,
                    'actor_name' => $employee->full_name,
                    'actor_role' => $roleCode,
                    'action_label' => $wasSubmitted ? 'RESUBMITTED' : 'SUBMITTED',
                    'remarks' => ($hasPantry && $overQuotaAllowed) ? "Over Quota Pantry ({$request->pantry_site})" : null,
                    'created_at' => now(),
                ]);
            }


            DB::commit();

                 return response()->json([
                'status' => 'success',
                'message' => $isDraft ? "Draft {$claim->ref_no} saved." : "Claim {$claim->ref_no} resubmitted!"
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    // 5. Butiran Penuh Tuntutan
    public function show($id)
    {
        $claim = DB::table('claims as c')
            ->join('employees as e', 'c.employee_id', '=', 'e.id')
            ->leftJoin('departments as d', 'e.department_id', '=', 'd.id')
            ->leftJoin('positions as p', 'e.position_id', '=', 'p.id')
            ->select(
                'c.*',
                'e.full_name as employee_name',
                'e.employee_no',
                'd.name as department_name',
                'p.title as position_title'
            )
            ->where('c.id', $id)
            ->first();

        if (!$claim) {
            return response()->json(['message' => 'Claim not found'], 404);
        }

        if (empty($claim->payment_bank_name)) {
            $prof = $this->profileBankAccount($claim->employee_id, $this->getEmployeeRole($claim->employee_id));
            if ($prof) {
                $claim->payment_bank_name = $prof['bank_name'];
                $claim->payment_account_no = $prof['account_number'];
            }
        }

        $items = DB::table('claim_items')->where('claim_id', $id)->get();
        $logs = DB::table('claim_tracking_logs')->where('claim_id', $id)->orderByDesc('created_at')->get();

        return response()->json([
            'claim' => $claim,
            'items' => $items,
            'logs' => $logs,
        ]);
    }

    // 6. Kelulusan Manager
    public function approveManager(Request $request, $id)
    {
        $claim = DB::table('claims')->where('id', $id)->first();

        if ($err = $this->guardStatus($claim, ['PENDING_MANAGER'], 'approve')) {
            return $err;
        }

        $actorRole = $this->getEmployeeRole($request->actor_employee_id);
        $owner = DB::table('employees')->where('id', $claim->employee_id)->first();
        if (!in_array($actorRole, self::MANAGER_ROLES) || !$owner
            || (int) $owner->reports_to_employee_id !== (int) $request->actor_employee_id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $actor = DB::table('employees')->where('id', $request->actor_employee_id)->first();

        DB::table('claims')->where('id', $id)->update([
            'status' => 'PENDING_HR',
            'updated_at' => now(),
        ]);

        DB::table('claim_tracking_logs')->insert([
            'claim_id' => $id,
            'actor_employee_id' => $actor->id ?? null,
            'actor_name' => $actor->full_name ?? 'Manager',
            'actor_role' => $actorRole,
            'action_label' => 'APPROVED_MANAGER',
            'remarks' => $request->remarks,
            'created_at' => now(),
        ]);

        $this->sendClaimEmailAlert($id, 'APPROVED_MANAGER', $actor->full_name ?? 'Manager', $request->remarks);

        return response()->json(['status' => 'success', 'message' => 'Claim approved and forwarded to HR.']);
    }

    // 7. Tolak Tuntutan
    public function reject(Request $request, $id)
    {
        $request->validate(['remarks' => 'required|string|min:3']);

        $claim = DB::table('claims')->where('id', $id)->first();

        if ($err = $this->guardStatus($claim, ['PENDING_MANAGER', 'PENDING_HR', 'KIV'], 'reject')) {
            return $err;
        }

        $actorRole = $this->getEmployeeRole($request->actor_employee_id);
        if ($claim->status === 'PENDING_MANAGER') {
            $owner = DB::table('employees')->where('id', $claim->employee_id)->first();
            $allowed = in_array($actorRole, self::MANAGER_ROLES) && $owner
                && (int) $owner->reports_to_employee_id === (int) $request->actor_employee_id;
        } else {
            $allowed = in_array($actorRole, self::HR_ROLES);
        }
        if (!$allowed) return response()->json(['message' => 'Unauthorized.'], 403);

        $actor = DB::table('employees')->where('id', $request->actor_employee_id)->first();

        DB::table('claims')->where('id', $id)->update([
            'status' => 'REJECTED',
            'rejection_remarks' => $request->remarks,
            'updated_at' => now(),
        ]);

        DB::table('claim_tracking_logs')->insert([
            'claim_id' => $id,
            'actor_employee_id' => $actor->id ?? null,
            'actor_name' => $actor->full_name ?? 'Approver',
            'actor_role' => $actorRole,
            'action_label' => 'REJECTED',
            'remarks' => $request->remarks,
            'created_at' => now(),
        ]);

        $this->sendClaimEmailAlert($id, 'REJECTED', $actor->full_name ?? 'Approver', $request->remarks);

        return response()->json(['status' => 'success', 'message' => 'Claim has been rejected.']);
    }

     // 7B. Tangguh Sementara / KIV oleh HR
 public function kivHr(Request $request, $id)
 {
     $request->validate(['remarks' => 'required|string|min:3']);
     $claim = DB::table('claims')->where('id', $id)->first();
     if ($err = $this->guardStatus($claim, ['PENDING_HR', 'VERIFIED_HR'], 'place on KIV')) return $err;

        $actorRole = $this->getEmployeeRole($request->actor_employee_id);
        if (!in_array($actorRole, self::HR_ROLES)) {
            return response()->json(['message' => 'Unauthorized: HR only.'], 403);
        }

     $actor = DB::table('employees')->where('id', $request->actor_employee_id)->first();

     DB::table('claims')->where('id', $id)->update([
         'status' => 'KIV',
         'rejection_remarks' => $request->remarks,
         'updated_at' => now(),
     ]);

     DB::table('claim_tracking_logs')->insert([
         'claim_id' => $id,
         'actor_employee_id' => $actor->id ?? null,
         'actor_name' => $actor->full_name ?? 'HR Admin',
         'actor_role' => $actorRole,
         'action_label' => 'KIV',
         'remarks' => $request->remarks,
         'created_at' => now(),
     ]);

     return response()->json(['status' => 'success', 'message' => 'Claim has been placed under KIV.']);
 }


    // 8. Pengesahan / Kelulusan HR (Dengan Sekatan Amaun & Catatan Wajib untuk Self-Claim)
    public function verifyHr(Request $request, $id)
    {
        $claim = DB::table('claims as c')
            ->select('c.*')
            ->where('c.id', $id)
            ->first();

        if ($err = $this->guardStatus($claim, ['PENDING_HR', 'KIV'], 'verify or approve')) {
            return $err;
        }

        $actorRole = $this->getEmployeeRole($request->actor_employee_id);
        if (!in_array($actorRole, self::HR_ROLES)) {
            return response()->json(['message' => 'Unauthorized: HR only.'], 403);
        }

        $request->validate([
            'approved_amount' => 'required|numeric|min:0|max:' . $claim->net_amount,
        ], [
            'approved_amount.max' => 'Approved amount cannot exceed claimed net amount (RM ' . number_format($claim->net_amount, 2) . ').'
        ]);

        $isSelfClaim = ((int) $claim->employee_id === (int) $request->actor_employee_id);
        if ($isSelfClaim && empty(trim($request->remarks ?? ''))) {
            return response()->json(['message' => 'A remark / approval reference is required for your own claim.'], 422);
        }

        $actor = DB::table('employees')->where('id', $request->actor_employee_id)->first();
        $claimantRole = $this->getEmployeeRole($claim->employee_id);
        $isManagerOrHrClaim = in_array($claimantRole, array_merge(self::MANAGER_ROLES, self::HR_ROLES));

        DB::table('claims')->where('id', $id)->update([
            'approved_amount' => $request->approved_amount,
            'balance_amount' => $request->approved_amount,
            'status' => 'VERIFIED_HR',
            'updated_at' => now(),
        ]);

        DB::table('claim_tracking_logs')->insert([
            'claim_id' => $id,
            'actor_employee_id' => $actor->id ?? null,
            'actor_name' => $actor->full_name ?? 'HR Admin',
            'actor_role' => $actorRole,
            'action_label' => $isManagerOrHrClaim ? 'APPROVED_HR' : 'VERIFIED_HR',
            'remarks' => $request->remarks,
            'created_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $isManagerOrHrClaim ? 'Claim approved by HR.' : 'Claim verified by HR.'
        ]);
    }

    // 9. Rekod Pembayaran HR (Sokong Bayaran Separa)
    public function recordPayment(Request $request, $id)
    {
        $request->validate([
            'paid_amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_reference' => 'required|string',
        ]);

        $claim = DB::table('claims')->where('id', $id)->first();

        if ($err = $this->guardStatus($claim, ['VERIFIED_HR'], 'record payment for')) {
            return $err;
        }

        $actorRole = $this->getEmployeeRole($request->actor_employee_id);
        if (!in_array($actorRole, self::HR_ROLES)) {
            return response()->json(['message' => 'Unauthorized: HR only.'], 403);
        }

        $actor = DB::table('employees')->where('id', $request->actor_employee_id)->first();

        $approved = (float) ($claim->approved_amount ?? $claim->net_amount);
        $alreadyPaid = (float) ($claim->paid_amount ?? 0);
        $remainingBal = max(0, $approved - $alreadyPaid);
        if ((float) $request->paid_amount > $remainingBal + 0.009) {
            return response()->json([
                'message' => 'Paid amount cannot exceed remaining balance (RM ' . number_format($remainingBal, 2) . ').'
            ], 422);
        }
        $newPaid = $alreadyPaid + (float) $request->paid_amount;
        $balance = max(0, $approved - $newPaid);
        $finalStatus = $balance <= 0.009 ? 'PAID' : 'VERIFIED_HR';

        $slipPath = $claim->payment_slip_path;
        if ($request->hasFile('payment_slip')) {
            $slipPath = $request->file('payment_slip')->store('payment_slips', 'public');
        }

        DB::table('claims')->where('id', $id)->update([
            'paid_amount' => $newPaid,
            'balance_amount' => $balance,
            'payment_date' => $request->payment_date,
            'payment_reference' => $request->payment_reference,
            'payment_slip_path' => $slipPath,
            'status' => $finalStatus,
            'updated_at' => now(),
        ]);

        DB::table('claim_tracking_logs')->insert([
            'claim_id' => $id,
            'actor_employee_id' => $actor->id ?? null,
            'actor_name' => $actor->full_name ?? 'HR Admin',
            'actor_role' => $actorRole,
            'action_label' => 'PAID',
            'remarks' => "Ref: {$request->payment_reference} (RM " . number_format((float) $request->paid_amount, 2) . ")",
            'created_at' => now(),
        ]);

        $this->sendClaimEmailAlert($id, 'PAID', $actor->full_name ?? 'HR Admin', "Ref: {$request->payment_reference} (RM " . number_format((float) $request->paid_amount, 2) . ")");

        return response()->json(['status' => 'success', 'message' => 'Payment recorded successfully!']);
    }

    // 10. Eksport CSV Lengkap dengan Description & UTF-8 BOM untuk Excel
    public function exportCsv()
    {
        $rows = DB::table('claims as c')
            ->join('employees as e', 'c.employee_id', '=', 'e.id')
            ->select('c.*', 'e.full_name')
            ->where('c.status', '!=', 'DRAFT')
            ->orderByDesc('c.claim_date')
            ->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Laporan_Tuntutan_2EN_' . date('Ymd') . '.csv"',
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM supaya Excel papar aksara dengan betul
            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'REF NO', 'NAME', 'DATE OF CLAIM', 'PROJECT', 'PANTRY SITE',
                'CLAIM TYPE', 'DESCRIPTION', 'AMOUNT (RM)', 'APPROVED AMT (RM)', 'PAID (RM)',
                'BALANCE (RM)', 'DATE OF PAYMENT', 'PAYMENT REF', 'BANK', 'ACCOUNT NO', 'STATUS'
            ]);

            foreach ($rows as $r) {
                $desc = DB::table('claim_items')
                    ->where('claim_id', $r->id)
                    ->pluck('description')
                    ->implode('; ');

                fputcsv($file, [
                    $r->ref_no, $r->full_name, $r->claim_date, $r->project_name,
                    $r->pantry_site ?? '-', $r->claim_type, $desc ?: '-',
                    $r->net_amount, $r->approved_amount ?? '-',
                    $r->paid_amount, $r->balance_amount, $r->payment_date ?? '-',
                    $r->payment_reference ?? '-', $r->payment_bank_name ?? '-',
                    $r->payment_account_no ?? '-', $r->status
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    
    // 11. Smart OCR Scanner (Resit Staf & Slip Bayaran Bank HR)
    public function scanReceipt(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'mode' => 'nullable|string|in:RECEIPT,PAYMENT_SLIP',
        ]);

        $apiKey = env('GEMINI_API_KEY');
        if (empty($apiKey)) {
            return response()->json([
                'status' => 'skipped',
                'message' => 'OCR API key (GEMINI_API_KEY) is not configured yet. Please fill in manually.',
            ], 200);
        }

        $file = $request->file('file');
        $mode = $request->input('mode', 'RECEIPT');
        $mimeType = $file->getMimeType() ?: 'image/jpeg';
        $base64Data = base64_encode(file_get_contents($file->getRealPath()));

        $prompt = $mode === 'PAYMENT_SLIP'
            ? 'Extract payment transfer details from this Malaysian bank transfer slip (DuitNow / Maybank2u / CIMB / Public Bank / etc.). Return ONLY valid JSON with keys: "reference_no" (string or null), "date" (YYYY-MM-DD or null), "amount" (number or null), "bank_name" (string or null).'
            : 'Extract receipt details from this Malaysian expense receipt/invoice. Return ONLY valid JSON with keys: "receipt_no" (invoice/receipt/bill ID string or null), "date" (YYYY-MM-DD or null), "merchant" (store/company name string or null), "description" (short summary of items purchased string or null), "amount" (final grand total paid number or null), "category" (one of: PETROL, TOLL, PARKING, ACCOMMODATION, FNB, MEDICAL, PANTRY, or null).';

        try {
                         $models = ['gemini-3-flash-preview', 'gemini-2.5-flash', 'gemini-2.5-flash-lite'];
            $response = null;

            foreach ($models as $modelName) {
                $res = Http::timeout(20)->withoutVerifying()->post(
                    'https://generativelanguage.' . 'googleapis.com'
                    . "/v1beta/models/{$modelName}:generateContent?key=" . $apiKey,
                    [
                        'contents' => [[
                            'parts' => [
                                ['text' => $prompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => $mimeType,
                                        'data' => $base64Data,
                                    ],
                                ],
                            ],
                        ]],
                        'generationConfig' => [
                            'response_mime_type' => 'application/json',
                            'temperature' => 0.1,
                        ],
                    ]
                );

                $response = $res;
                if ($res->successful()) {
                    break;
                }
            }

            if (!$response || !$response->successful()) {
                return response()->json([
                    'status' => 'skipped',
                    'message' => 'OCR server is temporarily busy. You may fill in the fields manually.',
                ], 200);
            }


            $rawText = $response->json('candidates.0.content.parts.0.text', '{}');
            $rawText = preg_replace('/^```json|```$/m', '', trim($rawText));
            $parsed = json_decode($rawText, true) ?: [];

            $isDuplicate = false;
            if ($mode === 'RECEIPT' && !empty($parsed['receipt_no'])) {
                $isDuplicate = DB::table('claim_items as ci')
                    ->join('claims as c', 'ci.claim_id', '=', 'c.id')
                    ->where('ci.receipt_no', trim($parsed['receipt_no']))
                    ->whereNotIn('c.status', ['REJECTED', 'DRAFT'])
                    ->exists();
            }

            return response()->json([
                'status' => 'success',
                'data' => $parsed,
                'is_duplicate_receipt' => $isDuplicate,
            ]);
                } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'OCR Error: ' . $e->getMessage(),
            ], 200);
        }
    }

    /* ================= FUNGSI BANTUAN DALAMAN ================= */

    private function calculateItems(array $items): array
    {
        $total = 0;
        $hasPantry = false;
        $pantryTotal = 0;

        foreach ($items as $item) {
            $amt = (float) ($item['amount'] ?? 0);
            $total += $amt;

            if (($item['expense_category'] ?? '') === 'PANTRY') {
                $hasPantry = true;
                $pantryTotal += $amt;
            }
        }

        return [$total, $hasPantry, $pantryTotal];
    }

    private function getServerPantryBalance(string $site, Carbon $date, $excludeId = null): ?float
    {
        $quota = DB::table('claim_pantry_quotas')
            ->where('site_location', $site)
            ->where('is_active', true)
            ->first();

        if (!$quota) {
            return null;
        }

        $q = DB::table('claim_items as ci')
            ->join('claims as c', 'ci.claim_id', '=', 'c.id')
            ->where('c.pantry_site', $site)
            ->where('ci.expense_category', 'PANTRY')
            ->whereIn('c.status', ['PENDING_MANAGER', 'PENDING_HR', 'KIV', 'VERIFIED_HR', 'PAID'])
            ->whereYear('c.claim_date', $date->year)
            ->whereMonth('c.claim_date', $date->month);

        if ($excludeId) {
            $q->where('c.id', '!=', $excludeId);
        }

        return max(0, (float) $quota->monthly_limit - (float) $q->sum('ci.amount'));
    }

    private function saveClaimItems($claimId, Request $request): void
    {
        foreach ($request->items as $idx => $item) {
            $receiptPath = $item['existing_receipt_path'] ?? null;
            if ($request->hasFile("items.$idx.receipt")) {
                $receiptPath = $request->file("items.$idx.receipt")->store('claim_receipts', 'public');
            }

            $memoPath = $item['existing_memo_path'] ?? null;
            if ($request->hasFile("items.$idx.memo")) {
                $memoPath = $request->file("items.$idx.memo")->store('claim_memos', 'public');
            }

            DB::table('claim_items')->insert([
                'claim_id' => $claimId,
                'item_date' => $item['item_date'],
                'expense_category' => $item['expense_category'],
                'description' => $item['description'],
                'receipt_no' => $item['receipt_no'] ?? null,
                'payee_name' => $item['payee_name'] ?? null,
                'medical_store_name' => $item['medical_store_name'] ?? null,
                'distance_km' => !empty($item['distance_km']) ? $item['distance_km'] : null,
                'amount' => $item['amount'],
                'receipt_path' => $receiptPath,
                'memo_path' => $memoPath,
                'created_at' => now(),
            ]);
        }
    }

    private function resolvePaymentAccount($employeeId, string $roleCode, Request $request): array
    {
        if (in_array($roleCode, self::HR_ROLES)) {
            return [$request->payment_bank_name ?: null, $request->payment_account_no ?: null];
        }

        $prof = $this->profileBankAccount($employeeId, $roleCode);

        return [$prof['bank_name'] ?? null, $prof['account_number'] ?? null];
    }

    private function profileBankAccount($employeeId, string $roleCode): ?array
    {
        if (!$employeeId || in_array($roleCode, self::HR_ROLES)) {
            return null;
        }

        $row = DB::table('bank_accounts as b')
            ->leftJoin('ref_bank as rb', 'b.bank_id', '=', 'rb.code')
            ->where('b.employee_id', $employeeId)
            ->orderByDesc('b.is_primary')
            ->select('b.*', 'rb.label_en as bank_label')
            ->first();

        if (!$row) {
            return null;
        }

        $accountNo = $row->account_no_enc ?? null;
        if ($accountNo !== null && $accountNo !== '') {
            try {
                $accountNo = Crypt::decryptString($accountNo);
            } catch (\Throwable $e) {
                // Jika bukan data yang disulitkan, kekalkan nilai asal
            }
        }

        return [
            'bank_name' => $row->bank_label ?? $row->bank_id ?? null,
            'account_number' => $accountNo,
            'account_holder_name' => $row->account_holder_name ?? null,
        ];
    }

    private function getEmployeeRole($employeeId): string
    {
        $emp = $employeeId ? DB::table('employees')->where('id', $employeeId)->first() : null;
        if (!$emp) return 'STAFF';
        if (!empty($emp->role_code)) return strtoupper($emp->role_code);

        if (\Illuminate\Support\Facades\Schema::hasColumns('users', ['employee_id', 'role_code'])) {
            $user = DB::table('users')->where('employee_id', $employeeId)->first();
            if ($user && !empty($user->role_code)) return strtoupper($user->role_code);
        }

        $dept = !empty($emp->department_id)
            ? DB::table('departments')->where('id', $emp->department_id)->value('name')
            : '';
        $dept = strtoupper($dept ?? '');
        if (str_contains($dept, 'HR') || str_contains($dept, 'HUMAN RESOURCE')) return 'HR_ADMIN';

        return DB::table('employees')->where('reports_to_employee_id', $employeeId)->exists() ? 'MANAGER' : 'STAFF';
    }

    private function guardStatus($claim, array $allowedStatuses, string $actionName)
    {
        if (!$claim) {
            return response()->json(['message' => 'Claim not found.'], 404);
        }

        if (!in_array($claim->status, $allowedStatuses)) {
            return response()->json([
                'message' => "Cannot {$actionName} claim while status is {$claim->status}."
            ], 422);
        }

        return null;
    }

    private function sendClaimEmailAlert($claimId, string $event, string $actorName, ?string $remarks = null): void
    {
        try {
            $claim = DB::table('claims as c')
                ->join('employees as e', 'c.employee_id', '=', 'e.id')
                ->select('c.*', 'e.full_name as owner_name', 'e.email as owner_email', 'e.reports_to_employee_id')
                ->where('c.id', $claimId)
                ->first();

            if (!$claim) {
                return;
            }

            $recipients = [];

            if ($claim->status === 'PENDING_MANAGER' && !empty($claim->reports_to_employee_id)) {
                $mgr = DB::table('employees')->where('id', $claim->reports_to_employee_id)->first();
                if ($mgr && !empty($mgr->email)) {
                    $recipients[] = $mgr->email;
                }
            } elseif ($claim->status === 'PENDING_HR') {
                $hrEmails = DB::table('employees as e')
                    ->leftJoin('departments as d', 'e.department_id', '=', 'd.id')
                    ->whereNotNull('e.email')
                    ->where(function ($q) {
                        $q->where('d.name', 'like', '%HR%')
                          ->orWhere('d.name', 'like', '%Human Resource%');
                    })
                    ->pluck('e.email')
                    ->toArray();
                $recipients = array_merge($recipients, $hrEmails);
            } else {
                if (!empty($claim->owner_email)) {
                    $recipients[] = $claim->owner_email;
                }
            }

            $recipients = array_unique(array_filter($recipients));
            if (empty($recipients)) {
                return;
            }

            $subject = "[2en Apps HR] Claim {$claim->ref_no} - {$event}";
            $amountStr = number_format((float) ($claim->approved_amount ?? $claim->net_amount), 2);
            $body = "Hello,\n\n"
                . "There is an update on claim {$claim->ref_no} ({$claim->owner_name} - {$claim->project_name}):\n"
                . "• Status / Action: {$event}\n"
                . "• Updated By: {$actorName}\n"
                . "• Amount: RM {$amountStr}\n"
                . ($remarks ? "• Remarks: {$remarks}\n" : '')
                . "\nPlease log in to the 2en Apps HR Workspace to review the details.\n\n"
                . "Thank you,\n2en Apps HR System";

            foreach ($recipients as $to) {
                Mail::raw($body, function ($msg) use ($to, $subject) {
                    $msg->to($to)->subject($subject);
                });
            }
        } catch (\Throwable $e) {
            Log::warning('Claim email notification skipped: ' . $e->getMessage());
        }
    }
}
