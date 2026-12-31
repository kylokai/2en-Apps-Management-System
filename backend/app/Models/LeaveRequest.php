<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    protected $table = 'leave_requests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'employee_id',
        'handover_employee_id',
        'approver_manager_id',
        'owner_staff_id',
        'owner_name',
        'department_code',
        'type',
        'start_date',
        'end_date',
        'start_session',
        'end_session',
        'days',
        'reason',
        'handover',
        'file_name',
        'waived',
        'carry_days',
        'carry_year',
        'status',
        'current_step',
        'steps_json',
        'timeline_json',
        'manager_approved_at',
        'rejected_by_role',
        'submitted_at',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'handover_employee_id' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'days' => 'float',
        'waived' => 'boolean',
        'carry_days' => 'float',
        'carry_year' => 'integer',
        'current_step' => 'integer',
        'steps_json' => 'array',
        'timeline_json' => 'array',
        'manager_approved_at' => 'datetime',
        'submitted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function handoverEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'handover_employee_id');
    }
}
