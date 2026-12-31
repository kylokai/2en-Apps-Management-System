<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'balance_json')) {
                $table->json('balance_json')->nullable();
            }

            if (! Schema::hasColumn('employees', 'carry_json')) {
                $table->json('carry_json')->nullable();
            }
        });

        $balances = json_encode([
            'AL' => 10,
            'MC' => 14,
            'PL' => 3,
            'ML' => 60,
            'CL' => 3,
            'HL' => 30,
            'EL' => 0,
            'RL' => 0,
            'UL' => 0,
        ]);

        DB::table('employees')->whereNull('balance_json')->update(['balance_json' => $balances]);
        DB::table('employees')->whereNull('carry_json')->update([
            'carry_json' => json_encode(['from_year' => 0, 'days' => 0, 'used' => 0]),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'balance_json')) {
                $table->dropColumn('balance_json');
            }

            if (Schema::hasColumn('employees', 'carry_json')) {
                $table->dropColumn('carry_json');
            }
        });
    }
};
