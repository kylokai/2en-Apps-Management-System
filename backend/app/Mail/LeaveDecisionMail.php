<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeaveDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public LeaveRequest $leaveRequest,
        public string $statusLabel = 'Updated',
        public string $reviewerName = '',
        public string $reviewerRoleLabel = '',
        public string $remark = '',
        public string $typeName = '',
        public bool $forHr = false,
        public string $inboxUrl = '',
    ) {
    }

    public function envelope(): Envelope
    {
        $prefix = $this->forHr ? 'Final verification needed' : 'Leave '.$this->statusLabel;

        return new Envelope(
            subject: $prefix.' · '.$this->typeName.' · '.$this->leaveRequest->id,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.leave.decision',
        );
    }
}
