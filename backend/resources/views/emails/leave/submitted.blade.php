<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $isReapply ? 'Leave re-application' : 'New leave application' }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
@php
    $days = rtrim(rtrim(number_format((float) $leaveRequest->days, 2, '.', ''), '0'), '.');
    $start = $leaveRequest->start_date?->format('d M Y') ?? '—';
    $end = $leaveRequest->end_date?->format('d M Y') ?? '—';
@endphp
<div style="max-width:600px;margin:0 auto;padding:24px;">
    <div style="background:#182c4d;color:#ffffff;padding:20px 24px;border-radius:12px 12px 0 0;">
        <div style="font-size:11px;letter-spacing:1.5px;text-transform:uppercase;opacity:.75;">2en Apps HRMS</div>
        <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;">
            {{ $isReapply ? 'Leave re-application submitted' : 'New leave application submitted' }}
        </h1>
    </div>
    <div style="background:#ffffff;padding:24px;border:1px solid #e5e7eb;border-top:0;border-radius:0 0 12px 12px;">
        <p style="margin:0 0 12px;font-size:15px;">Hi {{ $recipientLabel }},</p>
        <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
            <strong>{{ $leaveRequest->owner_name }}</strong>
            {{ $isReapply ? 're-submitted' : 'submitted' }} a
            <strong>{{ $typeName }}</strong> request that is waiting for your review.
        </p>

        <table style="width:100%;border-collapse:collapse;font-size:14px;margin:0 0 18px;">
            <tr>
                <td style="padding:8px 0;color:#6b7280;width:150px;">Request ID</td>
                <td style="padding:8px 0;"><strong>{{ $leaveRequest->id }}</strong></td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Leave type</td>
                <td style="padding:8px 0;">{{ $typeName }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Applicant</td>
                <td style="padding:8px 0;">{{ $leaveRequest->owner_name }}@if($leaveRequest->department_code) · {{ $leaveRequest->department_code }}@endif</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Period</td>
                <td style="padding:8px 0;">{{ $start }} &rarr; {{ $end }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Duration</td>
                <td style="padding:8px 0;">{{ $days }} {{ (float) $leaveRequest->days == 1 ? 'day' : 'days' }}</td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Reason</td>
                <td style="padding:8px 0;">{{ $leaveRequest->reason ?: '—' }}</td>
            </tr>
            @if($leaveRequest->handover)
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Substitute / handover</td>
                <td style="padding:8px 0;">{{ $leaveRequest->handover }}</td>
            </tr>
            @endif
        </table>

        <a href="{{ $inboxUrl }}" style="display:inline-block;background:#1e4bb8;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:700;font-size:14px;">
            Open Approval Inbox
        </a>

        <p style="margin:20px 0 0;font-size:12px;color:#9ca3af;">
            This is an automated message from 2en Apps HR Management System. Please do not reply to this email.
        </p>
    </div>
</div>
</body>
</html>
