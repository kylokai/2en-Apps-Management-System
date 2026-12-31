<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leave_requests') || ! Schema::hasTable('employees')) {
            return;
        }

        if ($this->hasApproverFk()) {
            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('approver_manager_id')
                ->references('id')
                ->on('employees')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('leave_requests')) {
            return;
        }

        if (! $this->hasApproverFk()) {
            return;
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign(['approver_manager_id']);
        });
    }

    private function hasApproverFk(): bool
    {
        foreach (Schema::getForeignKeys('leave_requests') as $fk) {
            if (in_array('approver_manager_id', $fk['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
