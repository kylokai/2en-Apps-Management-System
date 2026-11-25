<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $table = 'employees';

    protected $fillable = [
        'employee_no',
        'company_id',
        'branch_id',
        'department_id',
        'position_id',
        'reports_to_employee_id',
        'user_id',
        'first_name',
        'last_name',
        'full_name',
        'id_type',
        'date_of_birth',
        'gender_code',
        'race_code',
        'religion_code',
        'nationality_code',
        'marital_status',
        'address_1',
        'address_2',
        'city',
        'postcode',
        'state_code',
        'country',
        'phone',
        'email',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        'next_of_kin_name',
        'next_of_kin_relationship',
        'next_of_kin_phone',
        'employment_type',
        'employment_status',
        'hire_date',
        'confirmation_date',
        'probation_end_date',
        'probation_months',
        'notice_period_days',
        'notice_date',
        'last_working_day',
        'termination_date',
        'termination_reason',
        'photo_path',
        'pdpa_notice_version',
        'pdpa_consent_at',
        'consent_biometrics',
        'biometric_consent_at',
        'retention_class',
        'retention_until',
        'created_by',
        'updated_by',
        'balance_json',
        'carry_json',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'hire_date' => 'date',
        'confirmation_date' => 'date',
        'probation_end_date' => 'date',
        'notice_date' => 'date',
        'last_working_day' => 'date',
        'termination_date' => 'date',
        'pdpa_consent_at' => 'datetime',
        'biometric_consent_at' => 'datetime',
        'retention_until' => 'date',
        'consent_biometrics' => 'boolean',
        'balance_json' => 'array',
        'carry_json' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_employee_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'reports_to_employee_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'employee_id');
    }

    public function handoverLeaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'handover_employee_id');
    }

    public function createdHolidays(): HasMany
    {
        return $this->hasMany(Holiday::class, 'created_by');
    }
}
