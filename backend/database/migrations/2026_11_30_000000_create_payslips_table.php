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
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')
                ->constrained('employees')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->char('pay_month', 7)->comment('YYYY-MM');
            $table->string('title', 150)->default('Monthly payslip');
            $table->string('file_name', 255);
            $table->string('file_path', 500)->comment('Private storage key, never a public URL');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('version')->default(1);
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('user_accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'pay_month']);
            $table->index('pay_month');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
