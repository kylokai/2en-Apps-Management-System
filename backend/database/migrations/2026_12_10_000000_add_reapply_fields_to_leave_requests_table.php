<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_requests')) {
            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('leave_requests', 'approver_manager_id')) {
                $table->unsignedBigInteger('approver_manager_id')->nullable()->index();
            }

            if (! Schema::hasColumn('leave_requests', 'manager_approved_at')) {
                $table->timestamp('manager_approved_at')->nullable();
            }

            if (! Schema::hasColumn('leave_requests', 'rejected_by_role')) {
                $table->string('rejected_by_role', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('leave_requests')) {
            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'approver_manager_id')) {
                $table->dropColumn('approver_manager_id');
            }

            if (Schema::hasColumn('leave_requests', 'manager_approved_at')) {
                $table->dropColumn('manager_approved_at');
            }

            if (Schema::hasColumn('leave_requests', 'rejected_by_role')) {
                $table->dropColumn('rejected_by_role');
            }
        });
    }
};
