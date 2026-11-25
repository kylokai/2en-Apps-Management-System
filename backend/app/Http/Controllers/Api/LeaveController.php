<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;

class LeaveController extends \App\Http\Controllers\LeaveController
{
    public function index(Request $request): array
    {
        return [
            'status' => 'success',
            'module' => 'LeaveController',
            'data' => [],
        ];
    }
}
