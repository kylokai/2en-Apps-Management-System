<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Leave {{ $statusLabel }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
@php
    $days = rtrim(rtrim(number_format((float) $leaveRequest->days, 2, '.', ''), '0'), '.');
    $start = $leaveRequest->start_date?->format('d M Y') ?? '—';
    $end = $leaveRequest->end_date?->format('d M Y') ?? '—';
    $colors = [
        'Approved' => ['#dcfce7', '#166534'],
        'Rejected' => ['#fee2e2', '#991b1b'],
        'Escalated' => ['#fef3c7', '#92400e'],
        'Clarification Requested' => ['#dbeafe', '#1e40af'],
        'Awaiting final verification' => ['#fef3c7', '#92400e'],
    ];
    [$badgeBg, $badgeText] = $colors[$statusLabel] ?? ['#e5e7eb', '#374151'];
    $showRemark = $remark !== '' && ! in_array($statusLabel, ['Approved'], true);
@endphp
<div style="max-width:600px;margin:0 auto;padding:24px;">
    <div style="background:#182c4d;color:#ffffff;padding:20px 24px;border-radius:12px 12px 0 0;">
        <div style="font-size:11px;letter-spacing:1.5px;text-transform:uppercase;opacity:.75;">2en Apps HRMS</div>
        <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;">
            {{ $forHr ? 'Leave awaiting final verification' : 'Leave request update' }}
        </h1>
    </div>
    <div style="background:#ffffff;padding:24px;border:1px solid #e5e7eb;border-top:0;border-radius:0 0 12px 12px;">
        <div style="margin-bottom:16px;">
            <span style="display:inline-block;background:{{ $badgeBg }};color:{{ $badgeText }};padding:5px 12px;border-radius:999px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;">
                {{ $statusLabel }}
            </span>
        </div>

        @if($forHr)
            <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
                <strong>{{ $reviewerName }}</strong> ({{ $reviewerRoleLabel }}) approved
                <strong>{{ $leaveRequest->owner_name }}</strong>'s
                <strong>{{ $typeName }}</strong> request. It now awaits your final verification.
            </p>
        @elseif($statusLabel === 'Approved')
            <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
                Good news — your <strong>{{ $typeName }}</strong> request has been
                <strong>approved</strong> by <strong>{{ $reviewerName }}</strong> ({{ $reviewerRoleLabel }}).
            </p>
        @elseif($statusLabel === 'Rejected')
            <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
                Your <strong>{{ $typeName }}</strong> request was
                <strong>rejected</strong> by <strong>{{ $reviewerName }}</strong> ({{ $reviewerRoleLabel }}).
            </p>
        @elseif($statusLabel === 'Clarification Requested')
            <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
                <strong>{{ $reviewerName }}</strong> ({{ $reviewerRoleLabel }}) has asked for
                <strong>clarification</strong> on your <strong>{{ $typeName }}</strong> request.
            </p>
        @else
            <p style="margin:0 0 16px;font-size:15px;line-height:1.55;">
                Your <strong>{{ $typeName }}</strong> request was approved by
                <strong>{{ $reviewerName }}</strong> ({{ $reviewerRoleLabel }}) and has been
                <strong>escalated to HR Admin</strong> for final verification.
            </p>
        @endif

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
                <td style="padding:8px 0;">{{ $leaveRequest->owner_name }}</td>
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
                <td style="padding:8px 0;color:#6b7280;">Status</td>
                <td style="padding:8px 0;"><strong>{{ $statusLabel }}</strong></td>
            </tr>
            <tr>
                <td style="padding:8px 0;color:#6b7280;">Reviewer</td>
                <td style="padding:8px 0;">{{ $reviewerName }} ({{ $reviewerRoleLabel }})</td>
            </tr>
        </table>

        @if($showRemark)
        <div style="border-left:4px solid #f59e0b;background:#fffbeb;padding:12px 14px;border-radius:6px;margin:0 0 18px;">
            <div style="font-size:12px;font-weight:700;color:#92400e;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;">
                {{ $statusLabel === 'Rejected' ? 'Rejection reason' : 'Reviewer remark' }}
            </div>
            <div style="font-size:14px;line-height:1.5;color:#78350f;">{{ $remark }}</div>
        </div>
        @endif

        <a href="{{ $inboxUrl }}" style="display:inline-block;background:#1e4bb8;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:700;font-size:14px;">
            {{ $forHr ? 'Open Approval Inbox' : 'Open Leave Requests' }}
        </a>

        <p style="margin:20px 0 0;font-size:12px;color:#9ca3af;">
            This is an automated message from 2en Apps HR Management System. Please do not reply to this email.
        </p>
    </div>
</div>
</body>
</html>
