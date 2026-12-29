<?php

namespace App\Services;

use App\Mail\LeaveDecisionMail;
use App\Mail\LeaveSubmittedMail;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Position;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class LeaveMailer
{
    private const LEAVE_TYPE_NAMES = [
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

    /**
     * Notify the designated approver that a new (or re-submitted) leave
     * application needs their review.
     */
    public function sendSubmitted(LeaveRequest $leaveRequest, ?Employee $recipient, string $recipientLabel, bool $isReapply): void
    {
        if (! $recipient) {
            Log::warning('Leave mail skipped: no approver recipient resolved', ['request' => $leaveRequest->id]);

            return;
        }

        $mail = new LeaveSubmittedMail(
            $leaveRequest,
            $recipientLabel,
            $isReapply,
            $this->typeName((string) $leaveRequest->type),
            $this->inboxUrl(),
        );

        $this->safeSend('leave-submitted '.$leaveRequest->id, $recipient, $mail);
    }

    /**
     * Notify the applicant of a decision, and inform HR Admin for final
     * verification when a department manager approves a staff/intern request.
     */
    public function sendDecision(
        LeaveRequest $leaveRequest,
        Employee $reviewer,
        string $reviewerRoleLabel,
        string $applicantRole,
        string $decision,
        string $status,
        string $remark,
        string $stepRole
    ): void {
        $applicant = $leaveRequest->employee
            ?: Employee::whereNull('deleted_at')->where('id', (int) $leaveRequest->employee_id)->first();

        if (! $applicant) {
            Log::warning('Leave mail skipped: applicant not found', ['request' => $leaveRequest->id]);

            return;
        }

        $typeName = $this->typeName((string) $leaveRequest->type);
        $statusLabel = $this->statusLabel($decision, $status);

        $applicantMail = new LeaveDecisionMail(
            $leaveRequest,
            $statusLabel,
            (string) $reviewer->full_name,
            $reviewerRoleLabel,
            $remark,
            $typeName,
            false,
            $this->inboxUrl(),
        );

        $this->safeSend('leave-decision '.$statusLabel.' '.$leaveRequest->id, $applicant, $applicantMail);

        $escalatedToHr = $decision === 'approve'
            && $status === 'PENDING'
            && $stepRole === 'manager'
            && in_array($applicantRole, ['staff', 'intern'], true);

        if (! $escalatedToHr) {
            return;
        }

        $hr = $this->findByRole('hr_admin');
        if (! $hr || (int) $hr->id === (int) $applicant->id) {
            return;
        }

        $hrMail = new LeaveDecisionMail(
            $leaveRequest,
            'Awaiting final verification',
            (string) $reviewer->full_name,
            $reviewerRoleLabel,
            $remark,
            $typeName,
            true,
            $this->inboxUrl(),
        );

        $this->safeSend('leave-hr-verification '.$leaveRequest->id, $hr, $hrMail);
    }

    /**
     * Dispatch a mailable without ever breaking the caller when the local
     * mail server (Mailpit) is unavailable.
     */
    private function safeSend(string $context, Employee $recipient, Mailable $mail): void
    {
        $email = trim((string) $recipient->email);
        if ($email === '') {
            Log::warning('Leave mail skipped: recipient has no email', [
                'context' => $context,
                'employee' => $recipient->full_name,
            ]);

            return;
        }

        try {
            Mail::to($email)->send($mail);
        } catch (Throwable $e) {
            Log::warning('Leave mail delivery failed (continuing without email)', [
                'context' => $context,
                'to' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function statusLabel(string $decision, string $status): string
    {
        if ($decision === 'reject') {
            return 'Rejected';
        }

        if ($decision === 'clarify') {
            return 'Clarification Requested';
        }

        return $status === 'APPROVED' ? 'Approved' : 'Escalated';
    }

    private function typeName(string $code): string
    {
        return self::LEAVE_TYPE_NAMES[$code] ?? $code;
    }

    private function inboxUrl(): string
    {
        $base = rtrim((string) config('mail.frontend_url', config('app.url', 'http://localhost')), '/');

        return $base.'/#leave/inbox';
    }

    private function findByRole(string $role): ?Employee
    {
        $roleCodes = $role === 'boss' ? ['OWNER_BOSS', 'BOSS'] : ['HR_ADMIN', 'HR_MANAGER'];
        $positionCodes = $role === 'boss' ? ['BOSS'] : ['HR_ADMIN'];

        if (DB::getSchemaBuilder()->hasTable('user_roles')) {
            $userIds = DB::table('user_roles')
                ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->whereIn('roles.code', $roleCodes)
                ->pluck('user_roles.user_id')
                ->all();

            if ($userIds !== []) {
                $candidate = Employee::whereNull('deleted_at')->whereIn('user_id', $userIds)->first();
                if ($candidate) {
                    return $candidate;
                }
            }
        }

        $positionIds = Position::whereIn('code', $positionCodes)->pluck('id')->all();

        return $positionIds !== []
            ? Employee::whereNull('deleted_at')->whereIn('position_id', $positionIds)->first()
            : null;
    }
}
