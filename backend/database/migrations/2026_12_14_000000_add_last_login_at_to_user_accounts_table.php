<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_accounts') || Schema::hasColumn('user_accounts', 'last_login_at')) {
            return;
        }

        Schema::table('user_accounts', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_accounts') || ! Schema::hasColumn('user_accounts', 'last_login_at')) {
            return;
        }

        Schema::table('user_accounts', function (Blueprint $table) {
            $table->dropColumn('last_login_at');
        });
    }
};
