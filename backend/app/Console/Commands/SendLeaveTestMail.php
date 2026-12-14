<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\LeaveMailer;
use Illuminate\Console\Command;

class SendLeaveTestMail extends Command
{
    protected $signature = 'mail:test-leave {--to= : Recipient email override}';

    protected $description = 'Send sample Leave notification emails to the configured mailer (Mailpit) for verification';

    public function handle(LeaveMailer $mailer): int
    {
        $leaveRequest = LeaveRequest::with('employee')->orderByDesc('submitted_at')->first()
            ?: LeaveRequest::orderByDesc('id')->first();

        if (! $leaveRequest) {
            $this->error('No leave requests found. Seed the database first.');

            return self::FAILURE;
        }

        $to = (string) ($this->option('to') ?: 'aina.rahman@2enapps.my');
        $recipient = Employee::whereNull('deleted_at')->where('email', $to)->first()
            ?: Employee::whereNull('deleted_at')->orderBy('id')->first();

        if (! $recipient) {
            $this->error('No employee recipients available.');

            return self::FAILURE;
        }

        $mailer->sendSubmitted($leaveRequest, $recipient, 'Test Approver', false);

        $reviewer = Employee::whereNull('deleted_at')->where('email', 'wei.jian@2enapps.my')->first() ?: $recipient;
        $mailer->sendDecision(
            $leaveRequest,
            $reviewer,
            'Department Manager',
            'staff',
            'approve',
            'PENDING',
            'Sample escalation remark for Mailpit verification.',
            'manager'
        );

        $this->info('Sample leave emails dispatched to '.$recipient->email.'.');
        $this->line('Check Mailpit at http://localhost:8025');

        return self::SUCCESS;
    }
}
