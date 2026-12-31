<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->string('id', 30)->primary();
            $table->string('name', 120);
            $table->date('holiday_date')->index();
            $table->enum('source', ['Federal', 'State', 'Company'])->default('Company');
            $table->string('state_scope', 20)->default('All');
            $table->string('repl_date', 10)->default('—');
            $table->unsignedSmallInteger('year')->index();
            $table->foreignId('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
