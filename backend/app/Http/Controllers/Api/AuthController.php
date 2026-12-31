<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim($request->email));
        $user = DB::table('user_accounts')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user || !Hash::check($request->password, $user->password_hash)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Emel atau kata laluan tidak sah. Guna akaun demo (kata laluan: demo1234).',
            ], 401);
        }

        $role = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->select('roles.code', 'roles.name')
            ->first();

        $employee = DB::table('v_staff_directory')
            ->where('id', DB::table('employees')->where('user_id', $user->id)->value('id'))
            ->first();

        // Pastikan rekod User wujud (untuk keserasian modul lain)
        $authUser = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (!$authUser) {
            $authUser = User::create([
                'name' => $user->username,
                'email' => $user->email,
                'password' => Hash::make($request->password),
            ]);
        }

        if (Schema::hasColumn('user_accounts', 'last_login_at')) {
            DB::table('user_accounts')->where('id', $user->id)->update(['last_login_at' => now()]);
        }

        // Jana satu Bearer token rasmi daripada UserAccount
        $account = UserAccount::findOrFail($user->id);
        $account->tokens()->where('name', 'hrms-web')->delete();
        $token = $account->createToken('hrms-web')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'account_id' => $user->id,
                'email' => $user->email,
                'role_code' => $role->code ?? 'STAFF',
                'role_name' => $role->name ?? 'Staff',
                'employee' => $employee,
            ],
        ]);
    }

    public function user(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'user' => $request->user(),
        ]);
    }
}