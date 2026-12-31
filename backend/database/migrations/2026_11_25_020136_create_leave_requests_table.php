<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->string('id', 30)->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('handover_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('owner_staff_id', 30)->index();
            $table->string('owner_name', 150);
            $table->string('department_code', 20)->nullable()->index();
            $table->string('type', 2);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('start_session', 4)->default('FULL');
            $table->string('end_session', 4)->default('FULL');
            $table->decimal('days', 4, 2);
            $table->text('reason')->nullable();
            $table->string('handover', 150)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->boolean('waived')->default(false);
            $table->decimal('carry_days', 4, 2)->default(0);
            $table->unsignedSmallInteger('carry_year')->nullable();
            $table->enum('status', ['DRAFT', 'PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'])->default('PENDING')->index();
            $table->unsignedSmallInteger('current_step')->default(1);
            $table->json('steps_json');
            $table->json('timeline_json');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
