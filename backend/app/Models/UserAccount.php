<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Login account mapped to the HRMS `user_accounts` table.
 * Used to issue and resolve bearer tokens for payslip access.
 */
class UserAccount extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'user_accounts';

    protected $fillable = [
        'username',
        'email',
        'password_hash',
        'status',
    ];

    protected $hidden = [
        'password_hash',
    ];

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }
}
