<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'counting_mode',
        'requires_substitute',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'requires_substitute' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}