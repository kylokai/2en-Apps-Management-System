# Database Conventions (HRMS)

This document defines the database rules for the 2en-Apps HRMS (`backend/database`). Follow it for every module to keep shared schema, migrations, and seeders consistent.

## 1. Core Shared Tables & Ownership

| Table | Owner / Purpose |
|---|---|
| `companies` | Company/organization master data (shared). |
| `departments` | Department master data under a company (shared). |
| `user_accounts` | **Primary login/auth table** (credentials, login status). |
| `employees` | **HR employee records** (profile, employment, reporting line). Linked to login via `user_id` -> `user_accounts.id`. |
| `holidays` | Company/public holiday calendar used by leave/attendance calculations. |
| `leave_requests` | Leave module requests; references employee records. |

**Rules**
- `user_accounts` = authentication identity. `employees` = HR/personnel record. They are related but **not interchangeable**.
- All module foreign keys must reference the correct existing table and column type (`unsignedBigInteger` for Laravel ids) consistently.
- **Never mix `employees` and `user_accounts` as the FK target without verifying the real target table.** (e.g. a manager/approver/owner field must point to `employees.id` or `user_accounts.id` deliberately, not by assumption.)
- Before adding an FK, confirm the target table/column exists in migrations and matches the domain meaning (auth vs HR record).

## 2. Naming Conventions

- **Tables:** `snake_case`, plural (e.g. `leave_requests`, `attendance_logs`, `payslips`).
- **Columns:** `snake_case`, singular/meaningful (e.g. `start_date`, `employment_status`).
- **Foreign keys:** `<singular_table>_id` and declared with `$table->foreignId('employee_id')` (add `->constrained('employees')` / `->nullOnDelete()` / `->cascadeOnDelete()` as appropriate).
- **Primary keys:** `$table->id()` (or explicit string PK only when the module already requires it, e.g. `leave_requests.id`).
- **Timestamps:** every table must include `$table->timestamps();` (and `softDeletes()` only when the module needs soft delete).
- **Pivot/junction tables:** plural snake_case combining entities in alphabetical/domain order (e.g. `role_user` style only when conventional; otherwise clear plural name) with FKs + timestamps where relevant.

## 3. Migration Safety Rules

- **Shared-table changes must be guarded.** When adding/changing columns on shared/existing tables, wrap with schema checks:
  ```php
  if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'hire_date')) {
      Schema::table('employees', function (Blueprint $table) {
          $table->date('hire_date')->nullable();
      });
  }
  ```
- **Respect chronological order.** Migration filenames/timestamps must ensure parent tables are created before child tables/FKs that depend on them.
- **Never modify an already-merged migration.** Create a new migration for schema changes (additive, reversible when possible).
- Keep migrations idempotent/safe where practical (`hasTable`/`hasColumn` guards, nullable/defaults for new non-breaking columns).
- For new FKs on existing data, prefer `nullable()` + backfill, then constrain, to avoid fresh/seed failures.

## 4. Seeder Safety Rules

- **Seeders must be idempotent.** Do not use raw `Model::create()` / blind inserts for reference or demo rows that may be re-seeded.
- Use `firstOrCreate()`, `updateOrCreate()`, or `updateOrInsert()` keyed by a stable unique value (id, code, email, employee_no):
  ```php
  DB::table('employees')->updateOrInsert(
      ['employee_no' => 'EMP-2026-0042'],
      ['full_name' => 'Aina Binti Rahman', 'email' => 'aina.rahman@2enapps.my']
  );
  ```
- Seed parent rows before children (companies -> departments -> users/accounts -> employees -> module rows).
- Do not assume optional columns exist across branches; guard with `Schema::getColumnListing()`/`Schema::hasColumn()` when seeding shared tables.
- Never hardcode secrets beyond agreed local demo credentials; keep demo data deterministic.

## 5. Pre-PR Checklist (Mandatory)

Before opening a Pull Request to `develop`:

- [ ] Run from `backend/`:
  ```bash
  php artisan migrate:fresh --seed
  ```
  It must finish with **zero errors** (migrations + all seeders).
- [ ] If you added/changed files in `backend/database/` (migrations, seeders, factories), **tag the Database Lead for review** in the PR.
- [ ] Confirm new/changed FKs reference the correct table (`user_accounts` vs `employees`) and column types.
- [ ] Confirm new shared-table columns use `Schema::hasColumn`/`hasTable` guards.
- [ ] Confirm seeder changes are idempotent (`firstOrCreate`/`updateOrCreate`/`updateOrInsert`).
- [ ] Do not include unrelated module changes in the same DB PR.