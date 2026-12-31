<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    protected $table = 'positions';

    protected $fillable = [
        'company_id',
        'department_id',
        'title',
        'code',
        'job_grade',
        'job_description',
        'duties_responsibilities',
        'manpower_quota',
        'is_active',
    ];

    protected $casts = [
        'manpower_quota' => 'integer',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'position_id');
    }
}
