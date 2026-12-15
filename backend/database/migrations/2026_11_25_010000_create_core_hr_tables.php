<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('registration_no')->nullable();
                $table->string('address')->nullable();
                $table->string('state_code')->nullable();
                $table->string('country')->default('MALAYSIA');
                $table->string('region_rule_set')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('name');
                $table->string('code');
                $table->string('state_code')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('name');
                $table->string('code');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('positions')) {
            Schema::create('positions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->string('title');
                $table->string('code');
                $table->string('job_grade')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('user_accounts')) {
            Schema::create('user_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('username')->unique();
                $table->string('email')->unique();
                $table->string('password_hash');
                $table->string('status')->default('Active');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('name');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_roles')) {
            Schema::create('user_roles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('user_accounts')->cascadeOnDelete();
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'role_id']);
            });
        }

        if (! Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table) {
                $table->id();
                $table->string('employee_no')->unique();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('position_id')->nullable()->constrained('positions')->nullOnDelete();
                $table->foreignId('reports_to_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('user_accounts')->nullOnDelete();
                $table->string('first_name');
                $table->string('last_name');
                $table->string('full_name');
                $table->string('id_type')->default('IC');
                $table->date('date_of_birth')->nullable();
                $table->string('gender_code')->nullable();
                $table->string('nationality_code')->default('MALAYSIAN');
                $table->string('marital_status')->nullable();
                $table->string('address_1')->nullable();
                $table->string('address_2')->nullable();
                $table->string('city')->nullable();
                $table->string('postcode')->nullable();
                $table->string('state_code')->nullable();
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->string('employment_type')->default('PERMANENT');
                $table->string('employment_status')->default('Active');
                $table->date('hire_date')->nullable();
                $table->date('confirmation_date')->nullable();
                $table->date('last_working_day')->nullable();
                $table->string('photo_path')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('user_accounts')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('user_accounts')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('recipient_user_id')->constrained('user_accounts')->cascadeOnDelete();
                $table->string('channel')->default('INAPP');
                $table->string('template_code');
                $table->json('payload_json')->nullable();
                $table->string('related_entity')->nullable();
                $table->unsignedBigInteger('related_id')->nullable();
                $table->string('status')->default('Sent');
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
                $table->index(['recipient_user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('user_accounts');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
