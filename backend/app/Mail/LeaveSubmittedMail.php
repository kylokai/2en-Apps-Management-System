<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeaveSubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public LeaveRequest $leaveRequest,
        public string $recipientLabel = 'Approver',
        public bool $isReapply = false,
        public string $typeName = '',
        public string $inboxUrl = '',
    ) {
    }

    public function envelope(): Envelope
    {
        $action = $this->isReapply ? 'Re-application' : 'New application';

        return new Envelope(
            subject: $action.' · '.$this->typeName.' · '.$this->leaveRequest->owner_name.' ('.$this->leaveRequest->id.')',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.leave.submitted',
        );
    }
}
