<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Position;
use App\Services\LeaveMailer;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeaveController extends Controller
{
    private const LEAVE_TYPES = [
        'AL' => 'Annual Leave',
        'MC' => 'Medical Leave',
        'EL' => 'Emergency Leave',
        'RL' => 'Replacement Leave',
        'UL' => 'Unpaid Leave',
        'PL' => 'Paternity Leave',
        'ML' => 'Maternity Leave',
        'CL' => 'Compositional leave',
        'HL' => 'Hospital Leave',
    ];

    private const SUBSTITUTE_TYPES = ['AL', 'RL', 'UL', 'PL', 'ML'];

    public function __construct(private readonly LeaveMailer $leaveMailer)
    {
    }

    public function bootstrap(Request $request): array
    {
        $employee = $this->currentEmployee();
        $people = $this->people();
        $data = $this->bundle($employee, $people);

        $data['user'] = $people[$employee->employee_no] ?? $this->mapPerson($employee, $this->rolesByUser(collect([$employee])));
        $data['departments'] = Department::orderBy('id')->get()->map(fn (Department $department) => [
            'code' => $department->code,
            'name' => $department->name,
            'sort_order' => (int) $department->id,
        ])->all();
        $data['positions'] = Position::orderBy('id')->get()->map(fn (Position $position) => [
            'code' => $position->code,
            'title' => $position->title,
            'level' => $position->job_grade ?: $position->code,
            'sort_order' => (int) $position->id,
        ])->all();
        $data['stations'] = Branch::orderBy('id')->get()->map(fn (Branch $branch) => [
            'code' => $branch->code,
            'name' => $branch->name,
            'state_code' => $branch->state_code,
            'rest_days' => $this->normalizeRestDays($branch->rest_days_json ?? null),
            'sort_order' => (int) $branch->id,
        ])->all();
        $data['leave_types'] = $this->leaveTypeDefinitions();

        return $data;
    }

    public function summary(Request $request): array
    {
        return $this->bootstrap($request);
    }

    public function index(Request $request): array
    {
        return $this->bundle($this->currentEmployee());
    }

    public function show(Request $request, string $id): array
    {
        $employee = $this->currentEmployee();
        $people = $this->people();
        $leaveRequest = LeaveRequest::where('id', $id)->firstOrFail();

        return $this->bundle($employee, $people, [
            'request' => $this->mapLeaveRequest($leaveRequest, $people),
        ]);
    }

    public function store(Request $request): array
    {
        $request->validate([
            'type' => 'required|string|size:2',
            'start' => 'required|string',
            'end' => 'required|string',
            'start_session' => 'sometimes|string',
            'end_session' => 'sometimes|string',
            'reason' => 'sometimes|string|nullable',
            'handover' => 'sometimes|string|nullable|max:150',
            'file' => 'nullable',
            'waived' => 'sometimes|boolean',
            'save_draft' => 'sometimes|boolean',
            'edit_id' => 'sometimes|string|nullable|max:30',
            'approver_manager_id' => 'sometimes|nullable|string|max:50',
        ]);

        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'file|mimes:pdf,jpg,jpeg,png|max:5120',
            ]);
        }

        $employee = $this->currentEmployee();
        $type = strtoupper(trim((string) $request->input('type')));
        if (! array_key_exists($type, self::LEAVE_TYPES)) {
            throw ValidationException::withMessages(['type' => 'Unknown leave type: '.$type]);
        }

        $start = $this->validLeaveDate($request->input('start'));
        $end = $this->validLeaveDate($request->input('end'));
        if ($end < $start) {
            throw ValidationException::withMessages(['end' => 'End date must be on or after the start date.']);
        }

        $startSession = strtoupper((string) ($request->input('start_session') ?: 'FULL'));
        $endSession = strtoupper((string) ($request->input('end_session') ?: 'FULL'));
        if (! in_array($startSession, ['FULL', 'AM', 'PM'], true) || ! in_array($endSession, ['FULL', 'AM', 'PM'], true)) {
            throw ValidationException::withMessages(['start_session' => 'Invalid start or end session.']);
        }

        $days = $this->computeWorkingDays($start, $end, $startSession, $endSession, $employee, $type);
        $saveDraft = (bool) $request->boolean('save_draft');
        $reason = trim((string) ($request->input('reason') ?? ''));
        if (! $saveDraft && $reason === '') {
            throw ValidationException::withMessages(['reason' => 'Please enter a reason for the leave request.']);
        }

        $ownerStaffId = trim((string) ($request->input('edit_id') ?? '')) !== ''
            ? (string) (LeaveRequest::where('id', trim((string) $request->input('edit_id')))->value('owner_staff_id') ?: $employee->employee_no)
            : $employee->employee_no;
        if (! $saveDraft) {
            $overlap = LeaveRequest::where('owner_staff_id', $ownerStaffId)
                ->whereIn('status', ['PENDING', 'APPROVED'])
                ->when(trim((string) ($request->input('edit_id') ?? '')) !== '', function ($q) use ($request) {
                    $q->where('id', '!=', trim((string) $request->input('edit_id')));
                })
                ->whereDate('start_date', '<=', $end)
                ->whereDate('end_date', '>=', $start)
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'start' => 'This request overlaps with an existing pending or approved leave for the same employee.',
                ]);
            }
        }

        $handover = trim((string) ($request->input('handover') ?? ''));
        $needsSubstitute = $this->leaveTypeNeedsSubstitute($type);
        if (! $saveDraft && $needsSubstitute && $handover === '') {
            throw ValidationException::withMessages(['handover' => 'A substitute / handover colleague is required for this leave type.']);
        }

        $handoverEmployee = $handover !== '' ? $this->employeeByName($handover) : null;
        if ($handover !== '' && ! $handoverEmployee) {
            throw ValidationException::withMessages(['handover' => 'Substitute must be an active employee: '.$handover]);
        }
        if ($handoverEmployee && (int) $handoverEmployee->id === (int) $employee->id) {
            throw ValidationException::withMessages(['handover' => 'You cannot assign yourself as substitute.']);
        }

        $editId = trim((string) ($request->input('edit_id') ?? ''));
        $old = $editId !== '' ? LeaveRequest::where('id', $editId)->first() : null;
        if ($editId !== '' && ! $old) {
            throw ValidationException::withMessages(['edit_id' => 'Request not found: '.$editId]);
        }
        if ($old) {
            $ownerStaffId = (string) $old->owner_staff_id;
            if ($ownerStaffId !== $employee->employee_no && ! in_array($this->roleFor($employee), ['boss', 'hr_admin'], true)) {
                abort(403, 'You can only edit your own requests.');
            }
            if (! in_array($old->status, ['DRAFT', 'REJECTED'], true)) {
                throw ValidationException::withMessages(['edit_id' => 'Only draft or rejected requests can be resubmitted.']);
            }
        }

        $ownerStaffId = $old ? (string) $old->owner_staff_id : $employee->employee_no;
        $ownerName = $old ? (string) $old->owner_name : $employee->full_name;
        $departmentCode = $old ? (string) $old->department_code : $this->departmentCodeFor($employee);
        $applicant = $old ? $this->employeeByStaffId($ownerStaffId) ?: $employee : $employee;

        $carryDays = 0.0;
        $carryYear = null;
        if ($type === 'AL' && ! $saveDraft) {
            $availableCarry = $this->carryAvailable($applicant, $start);
            $snapshot = $this->annualLeaveSnapshot($applicant);
            if ($snapshot['probation']) {
                throw ValidationException::withMessages([
                    'type' => 'Annual Leave accrues from month 7 of service. Probation staff cannot apply for Annual Leave yet.',
                ]);
            }
            if ($days > $snapshot['available'] + $availableCarry) {
                throw ValidationException::withMessages([
                    'days' => 'Insufficient Annual Leave balance. Carry-forward (max 2 days) can only be used for leave starting 1 Jan - 31 Mar.',
                ]);
            }
            if ($availableCarry > 0) {
                $carryDays = min($days, $availableCarry);
                $carryYear = (int) $this->carryConfig($applicant)['from_year'];
            }
        }

        $applicantRole = $this->roleFor($applicant);
        $needsManagerStep = in_array($applicantRole, ['staff', 'intern', 'hr_admin'], true);

        $approverValue = trim((string) ($request->input('approver_manager_id') ?? ''));
        $approverManager = null;
        if ($approverValue !== '') {
            $approverManager = $this->employeeByStaffId($approverValue);
            if (! $approverManager && ctype_digit($approverValue)) {
                $approverManager = Employee::with(['department', 'position', 'branch', 'manager'])
                    ->whereNull('deleted_at')->where('id', (int) $approverValue)->first();
            }
            if (! $approverManager) {
                $approverManager = $this->employeeByName($approverValue);
            }
            if (! $approverManager || $this->roleFor($approverManager) !== 'manager') {
                throw ValidationException::withMessages([
                    'approver_manager_id' => 'Select a valid Approving Manager (a department manager).',
                ]);
            }
        }
        if ($needsManagerStep && ! $approverManager && ! $saveDraft) {
            throw ValidationException::withMessages([
                'approver_manager_id' => 'Please select an Approving Manager.',
            ]);
        }
        if (! $approverManager && $old && $old->approver_manager_id) {
            $approverManager = Employee::with(['department', 'position', 'branch', 'manager'])
                ->whereNull('deleted_at')->where('id', (int) $old->approver_manager_id)->first();
        }

        $rejectedByHr = $old
            && $old->status === 'REJECTED'
            && (string) $old->rejected_by_role === 'hr_admin'
            && $old->manager_approved_at !== null;

        $managerName = (string) ($approverManager?->full_name ?? ($applicant->manager?->full_name ?? ''));
        $steps = $this->buildSteps($applicantRole, $needsSubstitute, $handover, $managerName);
        if ($rejectedByHr) {
            foreach ($steps as $stepIndex => $step) {
                if (($step['role'] ?? '') === 'manager') {
                    $steps[$stepIndex]['status'] = 'approved';
                    $steps[$stepIndex]['timeline_status'] = 'ok';
                }
            }
        }
        $currentStep = $this->firstPendingStep($steps);
        $short = now()->format('d M H:i');
        $timeline = [[
            'label' => $old ? 'Resubmitted' : ($saveDraft ? 'Saved as draft' : 'Submitted'),
            'by' => $employee->full_name,
            'status' => 'ok',
            'time' => $short,
            'note' => $saveDraft ? 'Not submitted' : ($request->hasFile('file') ? 'Document attached' : 'Request created'),
        ]];
        if ($needsSubstitute && $handover !== '') {
            $timeline[] = [
                'label' => 'Substitute assigned',
                'by' => $employee->full_name,
                'status' => 'ok',
                'time' => $short,
                'note' => 'Handover to '.$handover.' before approval',
            ];
        }

        $id = $old ? (string) $old->id : $this->nextLeaveRequestId();
        $filePath = $this->resolveAttachment($request, $old ? $old->file_name : null);
        $attributes = [
            'employee_id' => (int) $applicant->id,
            'handover_employee_id' => $handoverEmployee ? (int) $handoverEmployee->id : null,
            'approver_manager_id' => $approverManager ? (int) $approverManager->id : null,
            'owner_staff_id' => $ownerStaffId,
            'owner_name' => $ownerName,
            'department_code' => $departmentCode,
            'type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'start_session' => $startSession,
            'end_session' => $endSession,
            'days' => $days,
            'reason' => $reason,
            'handover' => $handover,
            'file_name' => $filePath,
            'waived' => $request->boolean('waived'),
            'carry_days' => round($carryDays, 1),
            'carry_year' => $carryYear,
            'status' => $saveDraft ? 'DRAFT' : 'PENDING',
            'current_step' => $currentStep,
            'steps_json' => $steps,
            'timeline_json' => $timeline,
            'manager_approved_at' => $rejectedByHr ? ($old->manager_approved_at ?? now()) : null,
            'rejected_by_role' => null,
            'submitted_at' => now(),
        ];

        DB::transaction(function () use ($old, $id, $attributes) {
            if ($old) {
                $old->fill($attributes)->save();
                $this->deleteNotificationsForReference($id);
                $this->deleteNotificationsForReference($id.'-SUB');
                $this->deleteNotificationsForReference($id.'-SUBOK');
            } else {
                LeaveRequest::create(array_merge(['id' => $id], $attributes));
            }
        });

        $people = $this->people();
        $saved = LeaveRequest::where('id', $id)->firstOrFail();
        if (! $saveDraft) {
            $this->notifyLeaveStep($saved, 'New approval request');
            $this->notifySubstitute($saved, 'assigned');

            [$mailRecipient, $mailLabel] = $this->submissionMailRecipient(
                $saved,
                $applicantRole,
                $rejectedByHr,
                $approverManager
            );
            $this->leaveMailer->sendSubmitted($saved, $mailRecipient, $mailLabel, $old !== null);
        }

        return $this->bundle($employee, $people, [
            'request' => $this->mapLeaveRequest($saved, $people),
        ]);
    }

    /**
     * Resolve who should receive the "new / re-application" email.
     *
     * @return array{0: ?Employee, 1: string}
     */
    private function submissionMailRecipient(
        LeaveRequest $leaveRequest,
        string $applicantRole,
        bool $rejectedByHr,
        ?Employee $approverManager
    ): array {
        if ($applicantRole === 'manager') {
            return [$this->recipientForStep(['role' => 'boss'], $leaveRequest), 'Boss'];
        }

        if ($rejectedByHr) {
            return [$this->recipientForStep(['role' => 'hr_admin'], $leaveRequest), 'HR Admin'];
        }

        if ($approverManager) {
            return [$approverManager, 'Department Manager'];
        }

        $steps = is_array($leaveRequest->steps_json) ? $leaveRequest->steps_json : [];
        $step = $steps[(int) $leaveRequest->current_step - 1] ?? null;
        if (! is_array($step)) {
            return [null, 'Approver'];
        }

        $label = match ((string) ($step['role'] ?? '')) {
            'boss' => 'Boss',
            'hr_admin' => 'HR Admin',
            'manager' => 'Department Manager',
            default => 'Approver',
        };

        return [$this->recipientForStep($step, $leaveRequest), $label];
    }

    public function decide(Request $request, string $id): array
    {
        $data = $request->validate([
            'decision' => 'required|string|in:approve,reject,clarify',
            'remark' => 'sometimes|string|nullable|max:500',
        ]);

        return $this->runDecision($request, $id, (string) $data['decision']);
    }

    public function approve(Request $request, string $id): array
    {
        return $this->runDecision($request, $id, 'approve');
    }

    public function reject(Request $request, string $id): array
    {
        return $this->runDecision($request, $id, 'reject');
    }

    public function clarify(Request $request, string $id): array
    {
        return $this->runDecision($request, $id, 'clarify');
    }

    public function cancel(Request $request, string $id): array
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $employee = $this->currentEmployee();
        $leaveRequest = LeaveRequest::where('id', $id)->firstOrFail();
        if ($leaveRequest->owner_staff_id !== $employee->employee_no && ! in_array($this->roleFor($employee), ['boss', 'hr_admin'], true)) {
            abort(403, 'You can only cancel your own requests.');
        }
        if (! in_array($leaveRequest->status, ['DRAFT', 'PENDING', 'APPROVED'], true)) {
            throw ValidationException::withMessages(['id' => 'This request can no longer be cancelled.']);
        }

        $reason = trim((string) $request->input('reason'));
        $reversed = $leaveRequest->status === 'APPROVED';
        $note = 'No ledger change';
        $timeline = is_array($leaveRequest->timeline_json) ? $leaveRequest->timeline_json : [];
        $timeline[] = [
            'label' => 'Cancelled',
            'by' => $this->actorLabel($employee),
            'status' => 'bad',
            'time' => now()->format('d M H:i'),
            'note' => $reason,
        ];

        DB::transaction(function () use ($leaveRequest, $timeline, $reversed, &$note) {
            if ($reversed) {
                $note = $this->reverseLeaveBalance($leaveRequest)['note'];
            }
            $leaveRequest->status = 'CANCELLED';
            $leaveRequest->timeline_json = $timeline;
            $leaveRequest->save();
        });

        $people = $this->people();
        $saved = $leaveRequest->fresh() ?: $leaveRequest;
        $this->notifyLeaveApplicant(
            $saved,
            'decision_rejected',
            'Leave cancelled',
            'Your '.$this->leaveTypeName((string) $saved->type).' request '.$saved->id.' was cancelled. '.$note.'.'
        );

        return $this->bundle($employee, $people, [
            'request' => $this->mapLeaveRequest($saved, $people),
        ]);
    }

    public function notifications(): array
    {
        $employee = $this->currentEmployee();

        return [
            'ok' => true,
            'notifications' => $this->notificationsFor($employee),
            'unread' => $this->unreadCount($employee),
        ];
    }

    public function markNotificationsRead(Request $request): array
    {
        $request->validate([
            'ids' => 'sometimes|array',
            'ids.*' => 'integer',
        ]);

        $employee = $this->currentEmployee();
        $userId = $this->userIdFor($employee);
        if ($userId) {
            $query = DB::table('notifications')->where('recipient_user_id', $userId);
            $ids = $request->input('ids');
            if (is_array($ids) && $ids !== []) {
                $query->whereIn('id', $ids);
            }
            $query->update(['status' => 'Read']);
        }

        return [
            'ok' => true,
            'notifications' => $this->notificationsFor($employee),
            'unread' => $this->unreadCount($employee),
        ];
    }

    public function holidays(): array
    {
        return [
            'ok' => true,
            'holidays' => $this->allHolidays(),
        ];
    }

    public function addHoliday(Request $request): array
    {
        $request->validate([
            'name' => 'required|string|max:120',
            'date' => 'required|string',
            'source' => 'sometimes|string|max:20',
            'state' => 'sometimes|string|nullable|max:20',
            'repl' => 'sometimes|string|nullable|max:20',
        ]);

        $employee = $this->currentEmployee();
        $this->assertHolidayAdmin($employee);

        $name = trim((string) $request->input('name'));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Holiday name is required.']);
        }

        $date = $this->validLeaveDate($request->input('date'));
        $source = trim((string) ($request->input('source') ?: 'Company'));
        if (! in_array($source, ['Federal', 'State', 'Company'], true)) {
            throw ValidationException::withMessages(['source' => 'Invalid holiday source.']);
        }

        $state = trim((string) ($request->input('state') ?: 'All'));
        $repl = trim((string) ($request->input('repl') ?: '-'));
        if ($repl === '' || $repl === '—' || $repl === 'â€”' || $repl === '-') {
            $repl = '-';
        }
        if ($repl !== '-') {
            $repl = $this->validLeaveDate($repl);
        }

        $id = 'H'.date('YmdHis').mt_rand(10, 99);
        $holiday = Holiday::create([
            'id' => $id,
            'name' => substr($name, 0, 120),
            'holiday_date' => $date,
            'source' => $source,
            'state_scope' => substr($state, 0, 20),
            'repl_date' => $repl,
            'year' => (int) substr($date, 0, 4),
            'created_by' => (int) $employee->id,
        ]);

        foreach ($this->activeEmployees() as $person) {
            if ((int) $person->id === (int) $employee->id) {
                continue;
            }
            $this->notify(
                $person,
                'company_holiday',
                'New '.$source.' holiday added',
                $name.' on '.$date.' — the date is now disabled for leave.',
                'HOL-'.$id,
                'calendar',
                'holiday'
            );
        }

        return $this->bundle($employee, null, [
            'holiday' => $this->mapHoliday($holiday),
        ]);
    }

    public function deleteHoliday(string $id): array
    {
        $employee = $this->currentEmployee();
        $this->assertHolidayAdmin($employee);
        if ($id === '') {
            throw ValidationException::withMessages(['id' => 'Holiday id is required.']);
        }

        Holiday::where('id', $id)->delete();

        return $this->bundle($employee);
    }

    private function runDecision(Request $request, string $id, string $decision): array
    {
        $request->validate([
            'remark' => 'sometimes|string|nullable|max:500',
        ]);

        $employee = $this->currentEmployee();
        $leaveRequest = LeaveRequest::where('id', $id)->firstOrFail();
        $role = $this->roleFor($employee);
        if (! $this->canActOnLeave($role, $employee, $leaveRequest)) {
            abort(403, 'This request is no longer in your action queue.');
        }

        $remark = trim((string) ($request->input('remark') ?? ''));
        if (in_array($decision, ['reject', 'clarify'], true) && $remark === '') {
            throw ValidationException::withMessages(['remark' => 'A remark is required for this decision.']);
        }

        $steps = is_array($leaveRequest->steps_json) ? $leaveRequest->steps_json : [];
        $currentStep = (int) $leaveRequest->current_step;
        $index = $currentStep - 1;
        $stepName = (string) ($steps[$index]['name'] ?? 'Approver');
        $stepRole = (string) ($steps[$index]['role'] ?? '');
        $status = (string) $leaveRequest->status;
        $ledgerNote = ['note' => '', 'carry' => 0];
        $carryDaysActual = round((float) $leaveRequest->carry_days, 1);
        $managerApprovedAt = $leaveRequest->manager_approved_at;
        $rejectedByRole = $leaveRequest->rejected_by_role;

        if ($decision === 'clarify') {
            $steps[$index]['status'] = 'pending';
            $steps[$index]['timeline_status'] = 'pend';
        } elseif ($decision === 'reject') {
            $steps[$index]['status'] = 'rejected';
            $status = 'REJECTED';
            $rejectedByRole = $role;
        } else {
            $steps[$index]['status'] = 'approved';
            if ($stepRole === 'manager') {
                $managerApprovedAt = now();
            }
            if ($currentStep < count($steps)) {
                $currentStep++;
                $steps[$currentStep - 1]['status'] = 'pending';
            } else {
                $status = 'APPROVED';
            }
        }

        $timeline = is_array($leaveRequest->timeline_json) ? $leaveRequest->timeline_json : [];
        $timeline[] = [
            'label' => $stepName.($decision === 'approve' ? ' approved' : ($decision === 'reject' ? ' rejected' : ' asked for clarification')),
            'by' => $this->actorLabel($employee),
            'status' => $decision === 'approve' ? 'ok' : ($decision === 'reject' ? 'bad' : 'pend'),
            'time' => now()->format('d M H:i'),
            'note' => $remark !== '' ? $remark : ($decision === 'approve' ? 'Approved' : '—'),
        ];

        DB::transaction(function () use ($leaveRequest, $status, $currentStep, $steps, $timeline, $managerApprovedAt, $rejectedByRole, &$ledgerNote, &$carryDaysActual) {
            if ($status === 'APPROVED') {
                $ledgerNote = $this->debitLeaveBalance($leaveRequest);
                $carryDaysActual = round((float) $ledgerNote['carry'], 1);
            }
            $leaveRequest->status = $status;
            $leaveRequest->current_step = $currentStep;
            $leaveRequest->steps_json = $steps;
            $leaveRequest->timeline_json = $timeline;
            $leaveRequest->carry_days = $carryDaysActual;
            $leaveRequest->manager_approved_at = $managerApprovedAt;
            $leaveRequest->rejected_by_role = $rejectedByRole;
            $leaveRequest->save();
        });

        $people = $this->people();
        $saved = $leaveRequest->fresh() ?: $leaveRequest;
        $typeName = $this->leaveTypeName((string) $leaveRequest->type);
        $period = $leaveRequest->start_date?->format('Y-m-d').' - '.$leaveRequest->end_date?->format('Y-m-d');

        if ($decision === 'clarify') {
            $this->notifyLeaveApplicant($saved, 'decision_clarify', 'Clarification requested', $this->actorLabel($employee).' asked about your '.$typeName.' request: '.$remark);
        } elseif ($decision === 'reject') {
            $this->notifyLeaveApplicant($saved, 'decision_rejected', 'Leave rejected', 'Your '.$typeName.' ('.$period.') was rejected by '.$this->actorLabel($employee).'.');
        } elseif ($status === 'APPROVED') {
            $this->notifyLeaveApplicant($saved, 'decision_approved', 'Leave approved', 'Your '.$typeName.' ('.$period.') was approved by '.$this->actorLabel($employee).'. '.$ledgerNote['note'].'.');
            $this->notifySubstitute($saved, 'confirmed');
        } else {
            $this->notifyLeaveStep($saved, 'Approval request advanced');
        }

        $applicant = $saved->employee ?: $this->employeeByStaffId((string) $saved->owner_staff_id);
        $applicantRole = $applicant ? $this->roleFor($applicant) : 'staff';
        $this->leaveMailer->sendDecision(
            $saved,
            $employee,
            $this->roleLabelFor($role),
            $applicantRole,
            $decision,
            $status,
            $remark,
            $stepRole
        );

        return $this->bundle($employee, $people, [
            'request' => $this->mapLeaveRequest($saved, $people),
        ]);
    }

    protected function currentEmployee(): Employee
    {
        $query = Employee::with(['department', 'position', 'branch', 'manager'])
            ->whereNull('deleted_at');

        $authEmail = auth()->user()?->email;
        $accountId = $authEmail ? null : (request()->header('X-Leave-Account-Id') ?: request()->input('account_id'));
        $email = $authEmail ?: (request()->header('X-Leave-Email') ?: request()->input('email'));
        $userId = $authEmail ? null : ($accountId ?: auth()->id());

        $employee = $authEmail ? (clone $query)->where('email', $authEmail)->first() : null;
        if (! $employee && $userId) {
            $employee = (clone $query)->where('user_id', $userId)->first();
        }
        if (! $employee && $email) {
            $employee = (clone $query)->where('email', $email)->first();
        }
        if (! $employee) {
            abort(404, 'No active employee profile is linked to the authenticated user.');
        }

        return $employee;
    }

    private function activeEmployees()
    {
        return Employee::with(['department', 'position', 'branch', 'manager'])
            ->whereNull('deleted_at')
            ->whereNotIn('employment_status', ['Resigned', 'Terminated', 'ExEmployee'])
            ->orderBy('employee_no')
            ->get();
    }

    private function people(): array
    {
        $employees = $this->activeEmployees();
        $roles = $this->rolesByUser($employees);
        $people = [];

        foreach ($employees as $employee) {
            $person = $this->mapPerson($employee, $roles);
            $people[$person['staff_id']] = $person;
        }

        uasort($people, function (array $left, array $right) {
            return [$left['position_sort'], $left['department_sort'], $left['staff_id']]
                <=> [$right['position_sort'], $right['department_sort'], $right['staff_id']];
        });

        return $people;
    }

    private function mapPerson(Employee $employee, array $rolesByUser): array
    {
        $role = $this->roleFor($employee, $rolesByUser);
        $al = $this->annualLeaveSnapshot($employee);
        $balances = is_array($employee->balance_json) ? $employee->balance_json : $this->defaultBalances();
        $balances['AL'] = $al['available'];
        $address = array_filter([
            $employee->address_1,
            $employee->address_2,
            $employee->city,
            $employee->postcode,
            $employee->state_code,
        ]);

        return [
            'id' => (string) $employee->id,
            'staff_id' => (string) $employee->employee_no,
            'full_name' => (string) $employee->full_name,
            'email' => (string) $employee->email,
            'station' => (string) ($employee->branch?->name ?? ''),
            'phone' => (string) ($employee->phone ?? ''),
            'address' => implode(', ', $address),
            'balance_json' => $balances,
            'carry_json' => is_array($employee->carry_json) ? $employee->carry_json : ['from_year' => 0, 'days' => 0, 'used' => 0],
            'probation' => $al['probation'],
            'months_of_service' => $al['months_of_service'],
            'al_entitlement' => $al['entitlement'],
            'al_accrued' => $al['accrued'],
            'al_used' => $al['used'],
            'al_pending' => $al['pending'],
            'department_code' => (string) ($employee->department?->code ?? ''),
            'department_name' => (string) ($employee->department?->name ?? ''),
            'department_sort' => (int) ($employee->department_id ?? 0),
            'position_code' => (string) ($employee->position?->code ?? ''),
            'position_title' => (string) ($employee->position?->title ?? ''),
            'position_sort' => (int) ($employee->position_id ?? 0),
            'role' => $role,
            'manager_name' => (string) ($employee->manager?->full_name ?? ''),
            'manager_staff_id' => (string) ($employee->manager?->employee_no ?? ''),
        ];
    }

    private function rolesByUser($employees): array
    {
        $userIds = collect($employees)->pluck('user_id')->filter()->unique()->values()->all();
        if ($userIds === []) {
            return [];
        }

        if (DB::getSchemaBuilder()->hasTable('user_roles')) {
            return DB::table('user_roles')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->whereIn('user_roles.user_id', $userIds)
                ->get(['user_roles.user_id', 'roles.code'])
                ->groupBy('user_id')
                ->map(fn ($rows) => $rows->pluck('code')->all())
                ->all();
        }

        return [];
    }

    private function roleFor(Employee $employee, ?array $rolesByUser = null): string
    {
        $userId = (int) ($employee->user_id ?: $this->userIdFor($employee));
        $codes = is_array($rolesByUser) ? ($rolesByUser[(string) $userId] ?? []) : [];
        if ($codes === [] && $userId > 0 && DB::getSchemaBuilder()->hasTable('user_roles')) {
            $codes = DB::table('user_roles')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->where('user_roles.user_id', $userId)
                ->pluck('roles.code')
                ->all();
        }

        foreach ($codes as $code) {
            $mapped = $this->mapRoleCode((string) $code);
            if ($mapped !== null) {
                return $mapped;
            }
        }

        $positionCode = (string) ($employee->position?->code ?? '');
        if ($positionCode === '' && $employee->position_id) {
            $positionCode = (string) (DB::table('positions')->where('id', $employee->position_id)->value('code') ?? '');
        }

        return match (strtoupper($positionCode)) {
            'BOSS', 'OWNER_BOSS' => 'boss',
            'HR_ADMIN', 'HR_MANAGER' => 'hr_admin',
            'DEPT_MANAGER', 'MANAGER', 'LINE_MANAGER' => 'manager',
            'INTERN' => 'intern',
            default => 'staff',
        };
    }

    private function mapRoleCode(string $code): ?string
    {
        return match (strtoupper($code)) {
            'OWNER_BOSS', 'BOSS' => 'boss',
            'HR_ADMIN', 'HR_MANAGER' => 'hr_admin',
            'MANAGER', 'LINE_MANAGER', 'DEPT_MANAGER' => 'manager',
            'INTERN' => 'intern',
            'STAFF', 'EMPLOYEE', 'FINANCE', 'IT_ADMIN', 'AUDITOR', 'DPO' => 'staff',
            default => null,
        };
    }

    private function userIdFor(Employee $employee): ?int
    {
        if ($employee->user_id) {
            return (int) $employee->user_id;
        }

        if ($employee->email) {
            if (DB::getSchemaBuilder()->hasTable('user_accounts')) {
                $id = DB::table('user_accounts')->where('email', $employee->email)->value('id');
                if ($id) {
                    return (int) $id;
                }
            }

            $id = DB::table('users')->where('email', $employee->email)->value('id');

            return $id ? (int) $id : null;
        }

        return null;
    }

    private function employeeByStaffId(string $staffId): ?Employee
    {
        return Employee::with(['department', 'position', 'branch', 'manager'])
            ->whereNull('deleted_at')
            ->where('employee_no', $staffId)
            ->first();
    }

    private function employeeByName(string $name): ?Employee
    {
        return Employee::with(['department', 'position', 'branch', 'manager'])
            ->whereNull('deleted_at')
            ->where(function ($query) use ($name) {
                $query->where('full_name', $name)->orWhere('employee_no', $name);
            })
            ->first();
    }

    private function departmentCodeFor(Employee $employee): string
    {
        return (string) ($employee->department?->code ?? '');
    }

    private function bundle(Employee $employee, ?array $people = null, array $extra = []): array
    {
        $people ??= $this->people();

        return array_merge([
            'ok' => true,
            'requests' => $this->allLeaveRequests($people),
            'people' => array_values($people),
            'holidays' => $this->allHolidays(),
            'notifications' => $this->notificationsFor($employee),
            'unread' => $this->unreadCount($employee),
        ], $extra);
    }

    private function allLeaveRequests(array $people): array
    {
        return LeaveRequest::with(['employee', 'handoverEmployee'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (LeaveRequest $leaveRequest) => $this->mapLeaveRequest($leaveRequest, $people))
            ->all();
    }

    private function mapLeaveRequest(LeaveRequest $leaveRequest, array $people): array
    {
        $steps = is_array($leaveRequest->steps_json) ? $leaveRequest->steps_json : [];
        $timeline = is_array($leaveRequest->timeline_json) ? $leaveRequest->timeline_json : [];

        return [
            'id' => (string) $leaveRequest->id,
            'owner_staff_id' => (string) $leaveRequest->owner_staff_id,
            'owner' => (string) $leaveRequest->owner_name,
            'type' => (string) $leaveRequest->type,
            'start' => $leaveRequest->start_date?->format('Y-m-d') ?? '',
            'end' => $leaveRequest->end_date?->format('Y-m-d') ?? '',
            'ss' => (string) $leaveRequest->start_session,
            'es' => (string) $leaveRequest->end_session,
            'days' => (float) $leaveRequest->days,
            'reason' => (string) ($leaveRequest->reason ?? ''),
            'handover' => (string) ($leaveRequest->handover ?? ''),
            'file' => $leaveRequest->file_name !== null && $leaveRequest->file_name !== '' ? (string) $leaveRequest->file_name : null,
            'waived' => (bool) $leaveRequest->waived,
            'carry_days' => (float) $leaveRequest->carry_days,
            'carry_year' => $leaveRequest->carry_year !== null ? (int) $leaveRequest->carry_year : null,
            'status' => (string) $leaveRequest->status,
            'step' => (int) $leaveRequest->current_step,
            'submitted' => $leaveRequest->submitted_at?->format('d M Y, H:i') ?? '',
            'dept' => (string) ($leaveRequest->department_code ?? ''),
            'approver_manager_id' => $leaveRequest->approver_manager_id !== null ? (int) $leaveRequest->approver_manager_id : null,
            'manager_approved_at' => $leaveRequest->manager_approved_at?->format('d M Y, H:i') ?? '',
            'rejected_by_role' => (string) ($leaveRequest->rejected_by_role ?? ''),
            'steps' => $steps,
            'timeline' => $timeline,
            'applicant' => $people[$leaveRequest->owner_staff_id] ?? null,
        ];
    }

    private function allHolidays(): array
    {
        return Holiday::orderBy('holiday_date')->orderBy('id')->get()
            ->map(fn (Holiday $holiday) => $this->mapHoliday($holiday))
            ->all();
    }

    private function mapHoliday(Holiday $holiday): array
    {
        return [
            'id' => (string) $holiday->id,
            'name' => (string) $holiday->name,
            'date' => $holiday->holiday_date?->format('Y-m-d') ?? '',
            'source' => (string) $holiday->source,
            'state' => (string) $holiday->state_scope,
            'repl' => (string) $holiday->repl_date,
            'year' => (int) $holiday->year,
        ];
    }

    private function notificationsFor(Employee $employee): array
    {
        $userId = $this->userIdFor($employee);
        if (! $userId) {
            return [];
        }

        return DB::table('notifications')
            ->where('recipient_user_id', $userId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(function ($row) {
                $payload = json_decode((string) $row->payload_json, true);
                $payload = is_array($payload) ? $payload : [];

                return [
                    'id' => (string) $row->id,
                    'category' => (string) ($payload['category'] ?? ''),
                    'title' => (string) ($payload['title'] ?? $row->template_code),
                    'body' => (string) ($payload['body'] ?? ''),
                    'reference' => (string) ($payload['reference'] ?? ''),
                    'target_screen' => (string) ($payload['screen'] ?? ''),
                    'is_read' => $row->status === 'Read' ? 1 : 0,
                    'time' => Carbon::parse($row->created_at)->format('d M H:i'),
                ];
            })
            ->all();
    }

    private function unreadCount(Employee $employee): int
    {
        $userId = $this->userIdFor($employee);
        if (! $userId) {
            return 0;
        }

        return (int) DB::table('notifications')
            ->where('recipient_user_id', $userId)
            ->whereNotIn('status', ['Read', 'Failed'])
            ->count();
    }

    private function notify(
        Employee $recipient,
        string $category,
        string $title,
        string $body,
        string $reference,
        string $screen,
        string $entityType = 'leave_request'
    ): void {
        $userId = $this->userIdFor($recipient);
        if (! $userId) {
            return;
        }

        DB::table('notifications')->insert([
            'recipient_user_id' => $userId,
            'channel' => 'INAPP',
            'template_code' => substr($category, 0, 60),
            'payload_json' => json_encode([
                'category' => substr($category, 0, 40),
                'title' => $title,
                'body' => $body,
                'reference' => substr($reference, 0, 40),
                'screen' => substr($screen, 0, 30),
            ], JSON_UNESCAPED_UNICODE),
            'related_entity' => substr($entityType, 0, 40),
            'related_id' => null,
            'status' => 'Sent',
            'created_at' => now(),
        ]);
    }

    private function deleteNotificationsForReference(string $reference): void
    {
        if (! DB::getSchemaBuilder()->hasTable('notifications')) {
            return;
        }

        DB::table('notifications')
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.reference')) = ?", [$reference])
            ->delete();
    }

    private function notifyLeaveStep(LeaveRequest $leaveRequest, string $title): void
    {
        $steps = is_array($leaveRequest->steps_json) ? $leaveRequest->steps_json : [];
        $index = (int) $leaveRequest->current_step - 1;
        $step = $steps[$index] ?? null;
        if (! is_array($step)) {
            return;
        }

        $recipient = $this->recipientForStep($step, $leaveRequest);
        if (! $recipient) {
            return;
        }

        $days = $this->formatDays((float) $leaveRequest->days);
        $this->notify(
            $recipient,
            'new_request',
            $title,
            $leaveRequest->owner_name.' applied for '.$this->leaveTypeName((string) $leaveRequest->type)
                .' ('.$days.((float) $leaveRequest->days == 1 ? ' day' : ' days').').',
            (string) $leaveRequest->id,
            'inbox'
        );
    }

    private function notifyLeaveApplicant(LeaveRequest $leaveRequest, string $category, string $title, string $body): void
    {
        $applicant = $this->employeeByStaffId((string) $leaveRequest->owner_staff_id);
        if (! $applicant) {
            $applicant = $leaveRequest->employee;
        }
        if (! $applicant) {
            return;
        }

        $this->notify($applicant, $category, $title, $body, (string) $leaveRequest->id, 'requests');
    }

    private function notifySubstitute(LeaveRequest $leaveRequest, string $phase): void
    {
        $substitute = $leaveRequest->handoverEmployee;
        if (! $substitute && $leaveRequest->handover) {
            $substitute = $this->employeeByName((string) $leaveRequest->handover);
        }
        if (! $substitute) {
            return;
        }

        $days = $this->formatDays((float) $leaveRequest->days);
        $when = $leaveRequest->start_date?->format('d M').' - '.$leaveRequest->end_date?->format('d M');
        if ($phase === 'confirmed') {
            $title = 'Leave approved — handover confirmed';
            $body = $leaveRequest->owner_name.'’s '.$this->leaveTypeName((string) $leaveRequest->type)
                .' ('.$days.((float) $leaveRequest->days == 1 ? ' day' : ' days').') is approved for '.$when.'.';
            $category = 'substitute_confirmed';
            $reference = $leaveRequest->id.'-SUBOK';
        } else {
            $title = 'You are listed as substitute / handover';
            $body = $leaveRequest->owner_name.' applied for '.$this->leaveTypeName((string) $leaveRequest->type)
                .' ('.$days.((float) $leaveRequest->days == 1 ? ' day' : ' days').'), '.$when.'. Please cover their work.';
            $category = 'substitute_assigned';
            $reference = $leaveRequest->id.'-SUB';
        }

        $this->notify($substitute, $category, $title, $body, (string) $reference, 'requests');
    }

    private function recipientForStep(array $step, LeaveRequest $leaveRequest): ?Employee
    {
        $role = (string) ($step['role'] ?? '');
        if ($role === 'staff') {
            $name = (string) ($step['name'] ?? '');
            $marker = mb_strpos($name, '·');
            if ($marker !== false) {
                $name = trim(mb_substr($name, $marker + mb_strlen('·')));
            }

            return $name !== '' ? $this->employeeByName($name) : null;
        }

        $applicant = $leaveRequest->employee ?: $this->employeeByStaffId((string) $leaveRequest->owner_staff_id);
        if (! $applicant) {
            return null;
        }

        if ($role === 'manager') {
            $manager = $applicant->manager;
            if ($manager && $this->roleFor($manager) === 'manager') {
                return $manager;
            }

            $position = Position::where('code', 'DEPT_MANAGER')
                ->when($applicant->department_id, fn ($query) => $query->where('department_id', $applicant->department_id))
                ->first();
            if ($position) {
                return Employee::whereNull('deleted_at')->where('position_id', $position->id)->first();
            }

            return null;
        }

        $roleCodes = $role === 'boss' ? ['OWNER_BOSS', 'BOSS'] : ['HR_ADMIN', 'HR_MANAGER'];
        $positionCodes = $role === 'boss' ? ['BOSS'] : ['HR_ADMIN'];
        $userIds = [];
        if (DB::getSchemaBuilder()->hasTable('user_roles')) {
            $userIds = DB::table('user_roles')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->whereIn('roles.code', $roleCodes)
                ->pluck('user_roles.user_id')
                ->all();
        }
        if ($userIds !== []) {
            $candidate = Employee::whereNull('deleted_at')->whereIn('user_id', $userIds)->first();
            if ($candidate) {
                return $candidate;
            }
        }

        $positionIds = Position::whereIn('code', $positionCodes)->pluck('id')->all();

        return $positionIds !== []
            ? Employee::whereNull('deleted_at')->whereIn('position_id', $positionIds)->first()
            : null;
    }

    private function actorLabel(Employee $employee): string
    {
        return match ($this->roleFor($employee)) {
            'boss' => 'Boss',
            'hr_admin' => 'HR Admin',
            'manager' => 'Department Manager · '.$employee->full_name,
            default => (string) $employee->full_name,
        };
    }

    private function roleLabelFor(string $role): string
    {
        return match ($role) {
            'boss' => 'Boss',
            'hr_admin' => 'HR Admin',
            'manager' => 'Department Manager',
            'intern' => 'Intern',
            default => 'Staff',
        };
    }

    private function assertHolidayAdmin(Employee $employee): void
    {
        if (! in_array($this->roleFor($employee), ['hr_admin', 'boss'], true)) {
            abort(403, 'Only HR Admin or Boss can change the holiday calendar.');
        }
    }

    private function canActOnLeave(string $role, Employee $employee, LeaveRequest $leaveRequest): bool
    {
        if ($leaveRequest->status !== 'PENDING') {
            return false;
        }

        $steps = is_array($leaveRequest->steps_json) ? $leaveRequest->steps_json : [];
        $index = (int) $leaveRequest->current_step - 1;
        $step = $steps[$index] ?? null;
        if (! is_array($step) || ($step['role'] ?? '') !== $role) {
            return false;
        }
        if ($role === 'manager') {
            if ($leaveRequest->approver_manager_id !== null) {
                if ((int) $employee->id !== (int) $leaveRequest->approver_manager_id) {
                    return false;
                }
            } elseif ((string) $leaveRequest->department_code !== $this->departmentCodeFor($employee)) {
                return false;
            }
        }

        return true;
    }

    private function buildSteps(string $role, bool $needsSubstitute, string $handover, string $manager = ''): array
    {
        $steps = [];
        if ($needsSubstitute) {
            $steps[] = [
                'name' => $handover !== '' ? 'Substitute · '.$handover : 'Find substitute',
                'role' => 'staff',
                'status' => $handover !== '' ? 'approved' : 'pending',
            ];
        }

        $manager = $manager !== '' ? $manager : 'Manager';
        if ($role === 'manager') {
            $steps[] = ['name' => 'Boss', 'role' => 'boss', 'status' => 'pending'];
        } elseif ($role === 'hr_admin') {
            $steps[] = ['name' => 'Department Manager · '.$manager, 'role' => 'manager', 'status' => 'pending'];
        } elseif ($role === 'boss') {
            $steps[] = ['name' => 'HR Admin (record & finalisation)', 'role' => 'hr_admin', 'status' => 'pending'];
        } else {
            $steps[] = ['name' => 'Department Manager · '.$manager, 'role' => 'manager', 'status' => 'pending'];
            $steps[] = ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'pending'];
        }

        return $steps;
    }

    private function firstPendingStep(array $steps): int
    {
        foreach ($steps as $index => $step) {
            if (is_array($step) && ($step['status'] ?? '') === 'pending') {
                return $index + 1;
            }
        }

        return count($steps);
    }

    private function leaveTypeName(string $code): string
    {
        $type = $this->leaveTypeDefinitions()[$code] ?? null;
        return $type['name'] ?? (self::LEAVE_TYPES[$code] ?? $code);
    }

    private function leaveTypeNeedsSubstitute(string $code): bool
    {
        $type = $this->leaveTypeDefinitions()[$code] ?? null;
        if (is_array($type) && array_key_exists('requires_substitute', $type)) {
            return (bool) $type['requires_substitute'];
        }

        return in_array($code, self::SUBSTITUTE_TYPES, true);
    }

    private function leaveTypeDefinitions(): array
    {
        static $definitions;

        if (is_array($definitions)) {
            return $definitions;
        }

        $definitions = [];
        if (DB::getSchemaBuilder()->hasTable('leave_types')) {
            foreach (LeaveType::query()->orderBy('sort_order')->orderBy('code')->get() as $type) {
                $definitions[$type->code] = [
                    'code' => (string) $type->code,
                    'name' => (string) $type->name,
                    'counting_mode' => (string) $type->counting_mode,
                    'requires_substitute' => (bool) $type->requires_substitute,
                    'is_active' => (bool) $type->is_active,
                ];
            }
        }

        foreach (self::LEAVE_TYPES as $code => $name) {
            if (! isset($definitions[$code])) {
                $definitions[$code] = [
                    'code' => $code,
                    'name' => $name,
                    'counting_mode' => 'working_day',
                    'requires_substitute' => in_array($code, self::SUBSTITUTE_TYPES, true),
                    'is_active' => true,
                ];
            }
        }

        return $definitions;
    }

    private function countingModeFor(string $type): string
    {
        $definition = $this->leaveTypeDefinitions()[$type] ?? null;
        $mode = is_array($definition) ? (string) ($definition['counting_mode'] ?? 'working_day') : 'working_day';

        return $mode === 'calendar_day' ? 'calendar_day' : 'working_day';
    }

    private function restDaysFor(?Employee $employee): array
    {
        $branch = $employee?->branch;
        if (! $branch && $employee && $employee->branch_id) {
            $branch = Branch::find($employee->branch_id);
        }

        return $this->normalizeRestDays($branch?->rest_days_json ?? null);
    }

    private function normalizeRestDays($value): array
    {
        if ($value === null) {
            return [0, 6];
        }
        $days = is_array($value) ? $value : [0, 6];
        $normalized = [];
        foreach ($days as $day) {
            if (is_numeric($day)) {
                $n = (int) $day;
                if ($n >= 0 && $n <= 6) {
                    $normalized[] = $n;
                }
            }
        }
        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    private function isRestDay(Carbon $date, array $restDays): bool
    {
        return in_array($date->dayOfWeek, $restDays, true);
    }

    private function formatDays(float $days): string
    {
        return (string) ($days == floor($days) ? (int) $days : $days);
    }

    private function validLeaveDate($value): string
    {
        $date = trim((string) $value);
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        $errors = DateTime::getLastErrors();
        if (! $parsed || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $parsed->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['date' => 'Dates must use the YYYY-MM-DD format.']);
        }

        return $date;
    }

    private function computeWorkingDays(string $start, string $end, string $startSession, string $endSession, Employee $employee, string $leaveType = 'AL'): float
    {
        $holidayDates = Holiday::whereBetween('holiday_date', [$start, $end])
            ->get()
            ->map(fn (Holiday $holiday) => $holiday->holiday_date?->format('Y-m-d'))
            ->all();
        $countingMode = $this->countingModeFor($leaveType);
        $restDays = $this->restDaysFor($employee);

        $cursor = Carbon::parse($start);
        $last = Carbon::parse($end);
        $countableDates = [];
        while ($cursor->lessThanOrEqualTo($last)) {
            $date = $cursor->format('Y-m-d');
            $isHoliday = in_array($date, $holidayDates, true);
            $isRestDay = $countingMode === 'working_day' && $this->isRestDay($cursor, $restDays);
            if (! $isHoliday && ! $isRestDay) {
                $countableDates[] = $date;
            }
            $cursor->addDay();
        }

        if ($countableDates === []) {
            $message = $countingMode === 'calendar_day'
                ? 'The selected range contains no countable leave days (public holidays are excluded).'
                : 'The selected range contains no countable leave days (rest days and public holidays are excluded).';
            throw ValidationException::withMessages(['days' => $message]);
        }

        if (count($countableDates) === 1) {
            if ($startSession === 'AM' && $endSession === 'PM') {
                return 1.0;
            }

            return $startSession === 'FULL' || $endSession === 'FULL' ? 1.0 : 0.5;
        }

        $days = (float) count($countableDates);
        if ($startSession !== 'FULL') {
            $days -= 0.5;
        }
        if ($endSession !== 'FULL') {
            $days -= 0.5;
        }

        return round($days, 1);
    }

    private function resolveAttachment(Request $request, ?string $existing): ?string
    {
        if ($request->hasFile('file')) {
            return $request->file('file')->store('leave-attachments', 'local') ?: null;
        }

        $value = trim((string) ($request->input('file') ?? ''));
        if ($value === '' || strtolower($value) === 'null') {
            return $existing;
        }

        return $value;
    }

    private function nextLeaveRequestId(): string
    {
        $year = date('Y');
        $row = DB::table('leave_requests')
            ->where('id', 'like', 'REQ-'.$year.'-%')
            ->selectRaw('MAX(CAST(SUBSTRING(id, 10) AS UNSIGNED)) AS max_no')
            ->first();

        return sprintf('REQ-%s-%04d', $year, ((int) ($row->max_no ?? 0)) + 1);
    }

    private function defaultBalances(): array
    {
        return [
            'AL' => 10,
            'MC' => 14,
            'PL' => 3,
            'ML' => 60,
            'CL' => 3,
            'HL' => 30,
            'EL' => 3,
            'RL' => 0,
            'UL' => 0,
        ];
    }

    private function balancesFor(Employee $employee): array
    {
        return is_array($employee->balance_json) ? $employee->balance_json : $this->defaultBalances();
    }

    private function balanceForType(Employee $employee, string $type): float
    {
        return (float) ($this->balancesFor($employee)[$type] ?? 0);
    }

    private function carryConfig(Employee $employee): array
    {
        $raw = is_array($employee->carry_json) ? $employee->carry_json : [];

        return [
            'from_year' => (int) ($raw['from_year'] ?? 0),
            'days' => max(0, min(2, (float) ($raw['days'] ?? 0))),
            'used' => max(0, (float) ($raw['used'] ?? 0)),
        ];
    }

    private function carryIsInWindow(int $fromYear, string $startDate): bool
    {
        if ($fromYear < 1) {
            return false;
        }

        $year = (int) substr($startDate, 0, 4);
        $month = (int) substr($startDate, 5, 2);

        return $year === $fromYear + 1 && $month >= 1 && $month <= 3;
    }

    private function carryAvailable(Employee $employee, string $startDate): float
    {
        $carry = $this->carryConfig($employee);
        if (! $this->carryIsInWindow((int) $carry['from_year'], $startDate)) {
            return 0.0;
        }

        return max(0, round((float) $carry['days'] - (float) $carry['used'], 1));
    }

    private function annualLeaveSnapshot(Employee $employee): array
    {
        $asOf = Carbon::now();
        $hire = $employee->hire_date ? Carbon::parse($employee->hire_date) : null;
        $months = 0;
        $probation = false;
        $entitlement = 10.0;
        $accrued = 0.0;

        if ($hire) {
            $probationEnd = $hire->copy()->addMonthsNoOverflow(6);
            $months = (int) floor($hire->diffInMonths($asOf));
            $probation = $asOf->lt($probationEnd);

            $serviceYears = $hire->diffInYears($asOf);
            if ($serviceYears >= 5) {
                $entitlement = 16.0;
            } elseif ($serviceYears >= 2) {
                $entitlement = 12.0;
            } else {
                $entitlement = 12.0;
            }

            $yearStart = $asOf->copy()->startOfYear();
            $yearEnd = $asOf->copy()->endOfYear();
            $accrualStart = $probationEnd->gt($yearStart) ? $probationEnd->copy()->startOfMonth() : $yearStart->copy();
            $accrualEnd = $asOf->copy()->startOfMonth();

            if (! $probation && $accrualEnd->gte($accrualStart)) {
                $eligibleMonths = (int) $accrualStart->diffInMonths($accrualEnd) + 1;
                $maxMonths = (int) $accrualStart->diffInMonths($yearEnd->copy()->startOfMonth()) + 1;
                $eligibleMonths = max(0, min($eligibleMonths, $maxMonths, 12));
                $accrued = round(min($entitlement, ($entitlement / 12) * $eligibleMonths), 1);
            }
        }

        $used = 0.0;
        $pending = 0.0;
        if ($employee->id) {
            $yearStart = $asOf->copy()->startOfYear()->format('Y-m-d');
            $yearEnd = $asOf->copy()->endOfYear()->format('Y-m-d');
            $rows = LeaveRequest::where('employee_id', (int) $employee->id)
                ->where('type', 'AL')
                ->whereIn('status', ['APPROVED', 'PENDING'])
                ->whereBetween('start_date', [$yearStart, $yearEnd])
                ->get(['status', 'days', 'carry_days']);

            foreach ($rows as $row) {
                $carryPortion = min((float) $row->days, max(0, (float) ($row->carry_days ?? 0)));
                $balancePortion = max(0, (float) $row->days - $carryPortion);
                if ($row->status === 'APPROVED') {
                    $used += $balancePortion;
                } elseif ($row->status === 'PENDING') {
                    $pending += $balancePortion;
                }
            }
        }

        $available = max(0, round($accrued - $used - $pending, 1));

        return [
            'months_of_service' => $months,
            'probation' => $probation,
            'entitlement' => $entitlement,
            'accrued' => $accrued,
            'used' => round($used, 1),
            'pending' => round($pending, 1),
            'available' => $available,
        ];
    }

    private function debitLeaveBalance(LeaveRequest $leaveRequest): array
    {
        $type = (string) $leaveRequest->type;
        $startDate = $leaveRequest->start_date?->format('Y-m-d') ?? '';
        if ($type === 'UL') {
            return ['note' => 'UL flag sent to payroll', 'carry' => 0];
        }

        $employee = $leaveRequest->employee ?: $this->employeeByStaffId((string) $leaveRequest->owner_staff_id);
        if (! $employee) {
            return ['note' => 'No ledger change', 'carry' => 0];
        }

        $balances = $this->balancesFor($employee);
        $carry = $this->carryConfig($employee);
        $days = (float) $leaveRequest->days;
        $carryUsed = 0.0;

        if ($type === 'AL' && $this->carryIsInWindow((int) $carry['from_year'], $startDate)) {
            $available = max(0, min(2, (float) $carry['days']) - (float) $carry['used']);
            $carryUsed = round(min($days, max(0, (float) $leaveRequest->carry_days), $available), 1);
            $newUsed = round((float) $carry['used'] + $carryUsed, 1);
            $carry['used'] = $newUsed == floor($newUsed) ? (int) $newUsed : $newUsed;
        }

        $fromBalance = round($days - $carryUsed, 1);
        if ($type === 'AL') {
            $employee->carry_json = $carry;
            $employee->save();
        } else {
            $next = round((float) ($balances[$type] ?? 0) - $fromBalance, 1);
            $balances[$type] = $next == floor($next) ? (int) $next : $next;
            $employee->balance_json = $balances;
            $employee->carry_json = $carry;
            $employee->save();
        }

        $note = $this->formatDays($days).' day(s) debited from ledger';
        if ($carryUsed > 0) {
            $note .= ' ('.$this->formatDays($carryUsed).' from '.$carry['from_year'].' carry-forward)';
        }

        return ['note' => $note, 'carry' => $carryUsed];
    }

    private function reverseLeaveBalance(LeaveRequest $leaveRequest): array
    {
        $type = (string) $leaveRequest->type;
        if ($type === 'UL') {
            return ['note' => 'UL flag reversed in payroll', 'carry' => 0];
        }

        $employee = $leaveRequest->employee ?: $this->employeeByStaffId((string) $leaveRequest->owner_staff_id);
        if (! $employee) {
            return ['note' => 'No ledger change', 'carry' => 0];
        }

        $balances = $this->balancesFor($employee);
        $carry = $this->carryConfig($employee);
        $days = (float) $leaveRequest->days;
        $carryUsed = min($days, max(0, (float) $leaveRequest->carry_days));
        if ($type === 'AL' && $carryUsed > 0) {
            $newUsed = round((float) $carry['used'] - $carryUsed, 1);
            $carry['used'] = max(0, $newUsed);
        }

        $next = round((float) ($balances[$type] ?? 0) + ($days - $carryUsed), 1);
        if ($type === 'AL') {
            $employee->carry_json = $carry;
            $employee->save();
        } else {
            $balances[$type] = $next == floor($next) ? (int) $next : $next;
            $employee->balance_json = $balances;
            $employee->carry_json = $carry;
            $employee->save();
        }

        $note = $this->formatDays($days).' day(s) reversed to ledger';
        if ($carryUsed > 0) {
            $note .= ' ('.$this->formatDays($carryUsed).' carry-forward returned)';
        }

        return ['note' => $note, 'carry' => $carryUsed];
    }
}
