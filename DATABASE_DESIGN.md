# DATABASE_DESIGN.md

## 2en-Apps HRMS — Database Design (Supervisor Review)

**Project:** 2en-Apps-Management-System  
**Branch / scope:** eature/leave-module (inspected from ackend/database/migrations/)  
**Database:** MySQL (hrms_core, XAMPP local)  
**Migration source of truth:** ackend/database/migrations/*.php (10 migrations)  
**Related doc:** DATABASE_CONVENTIONS.md

> This document reflects the **actual schema defined by migrations in this branch**. Tables not present in migrations are marked as **Planned / Pending** and are not claimed as implemented.

---

## 1. System Overview & Master ERD (Mermaid.js)

### 1.1 Scope note (accuracy)
The ERD below includes **all tables created by current migrations**. The Leave module currently models workflow using columns/JSON on leave_requests and balances/JSON on employees; `leave_types` and `branches.rest_days_json` are present as additive schema for leave type counting-mode/rest-day configuration, while **leave_request_days and leave_approvals are not existing tables in this branch**.

### 1.2 Master ERD (actual tables)

Note: Mermaid ERD field syntax is simplified for GitHub rendering (type + field + PK/FK marker only). Full column details are in section 2.

```mermaid
erDiagram
    COMPANIES {
        bigint id PK
        string name
        string registration_no
        string address
        string state_code
        string country
        string region_rule_set
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    BRANCHES {
        bigint id PK
        bigint company_id FK
        string name
        string code
        string state_code
        json rest_days_json
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    DEPARTMENTS {
        bigint id PK
        bigint company_id FK
        bigint branch_id FK
        string name
        string code
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    POSITIONS {
        bigint id PK
        bigint company_id FK
        bigint department_id FK
        string title
        string code
        string job_grade
        boolean is_active
        datetime created_at
        datetime updated_at
    }
    USER_ACCOUNTS {
        bigint id PK
        string username
        string email
        string password_hash
        string status
        datetime last_login_at
        datetime created_at
        datetime updated_at
    }
    ROLES {
        bigint id PK
        string code
        string name
        datetime created_at
        datetime updated_at
    }
    USER_ROLES {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
        datetime created_at
        datetime updated_at
    }
    EMPLOYEES {
        bigint id PK
        string employee_no
        bigint company_id FK
        bigint branch_id FK
        bigint department_id FK
        bigint position_id FK
        bigint reports_to_employee_id FK
        bigint user_id FK
        string full_name
        string email
        string employment_status
        date hire_date
        json balance_json
        json carry_json
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }
    NOTIFICATIONS {
        bigint id PK
        bigint recipient_user_id FK
        string channel
        string template_code
        json payload_json
        string related_entity
        bigint related_id
        string status
        datetime sent_at
        datetime created_at
        datetime updated_at
    }
    LEAVE_REQUESTS {
        string id PK
        bigint employee_id FK
        bigint handover_employee_id FK
        string owner_staff_id
        string owner_name
        string department_code
        string type
        date start_date
        date end_date
        decimal days
        string status
        int current_step
        json steps_json
        json timeline_json
        bigint approver_manager_id FK
        datetime manager_approved_at
        string rejected_by_role
        datetime created_at
        datetime updated_at
    }
    HOLIDAYS {
        string id PK
        string name
        date holiday_date
        string source
        string state_scope
        string repl_date
        int year
        bigint created_by FK
        datetime created_at
    }
    USERS {
        bigint id PK
        string name
        string email
        datetime email_verified_at
        string password
        string remember_token
        datetime created_at
        datetime updated_at
    }
    PASSWORD_RESET_TOKENS {
        string email PK
        string token
        datetime created_at
    }
    SESSIONS {
        string id PK
        bigint user_id
        string ip_address
        text user_agent
        text payload
        int last_activity
    }
    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
        text name
        string token
        text abilities
        datetime last_used_at
        datetime expires_at
        datetime created_at
        datetime updated_at
    }
    CACHE {
        string key PK
        text value
        int expiration
    }
    CACHE_LOCKS {
        string key PK
        string owner
        int expiration
    }
    JOBS {
        bigint id PK
        string queue
        text payload
        int attempts
        int reserved_at
        int available_at
        int created_at
    }
    JOB_BATCHES {
        string id PK
        string name
        int total_jobs
        int pending_jobs
        int failed_jobs
        text failed_job_ids
        text options
        int cancelled_at
        int created_at
        int finished_at
    }
    FAILED_JOBS {
        bigint id PK
        string uuid
        text connection
        text queue
        text payload
        text exception
        datetime failed_at
    }
    LEAVE_TYPES {
        bigint id PK
        string code UK
        string name
        enum counting_mode
        boolean requires_substitute
        boolean is_active
        int sort_order
        datetime created_at
        datetime updated_at
    }
    COMPANIES ||--o{ BRANCHES : has
    COMPANIES ||--o{ DEPARTMENTS : has
    COMPANIES ||--o{ POSITIONS : has
    COMPANIES ||--o{ EMPLOYEES : employs
    BRANCHES ||--o{ DEPARTMENTS : contains
    BRANCHES ||--o{ EMPLOYEES : assigns
    DEPARTMENTS ||--o{ POSITIONS : has
    DEPARTMENTS ||--o{ EMPLOYEES : assigns
    POSITIONS ||--o{ EMPLOYEES : assigns
    USER_ACCOUNTS ||--o{ USER_ROLES : has
    ROLES ||--o{ USER_ROLES : assigned
    USER_ACCOUNTS ||--o| EMPLOYEES : login_for
    USER_ACCOUNTS ||--o{ EMPLOYEES : audits
    USER_ACCOUNTS ||--o{ NOTIFICATIONS : receives
    EMPLOYEES ||--o{ EMPLOYEES : reports_to
    EMPLOYEES ||--o{ LEAVE_REQUESTS : submits
    EMPLOYEES ||--o{ LEAVE_REQUESTS : handover
    EMPLOYEES ||--o{ HOLIDAYS : creates
    USERS ||--o{ SESSIONS : has
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : tokenable
    USER_ACCOUNTS ||--o{ PERSONAL_ACCESS_TOKENS : tokenable
```

### 1.3 ERD reading notes
- **Solid FK constraints** exist where constrained(...) / foreign key definitions are declared in migrations.
- `leave_requests.approver_manager_id` is a nullable FK to `employees.id` (`nullOnDelete()`), declared in `2026_12_29_000000_add_approver_manager_fk_to_leave_requests_table.php`.
- sessions.user_id is nullable/indexed but has no FK constraint.
- personal_access_tokens uses Laravel Sanctum polymorphic morphs('tokenable') (can point to user_accounts or other tokenable models).
- leave_requests.owner_staff_id / department_code are denormalized snapshot/index fields (no FK constraints).

---

## 2. Module-by-Module Data Dictionary

### 2.1 Core / Shared Module (Authentication, Company, Departments, Employees)

#### 2.1.1 `companies` (company master)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Company identifier. |
| name | VARCHAR | No |  | Legal/display company name. |
| registration_no | VARCHAR | Yes |  | Business registration number. |
| address | VARCHAR | Yes |  | Company address (added for migrate/seed compatibility). |
| state_code | VARCHAR | Yes |  | State code (e.g. MY state). |
| country | VARCHAR | No | Default: `MALAYSIA` | Country name/code value. |
| region_rule_set | VARCHAR | Yes |  | Region/rule-set identifier for policy localization. |
| is_active | BOOLEAN | No | Default: `true` | Active/inactive master flag. |
| created_at | TIMESTAMP | Yes |  | Laravel created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Laravel updated timestamp. |

#### 2.1.2 `branches` (branch master)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Branch identifier. |
| company_id | BIGINT (unsigned) | No | FK -> `companies.id`, cascade on delete | Owning company. |
| name | VARCHAR | No |  | Branch name. |
| code | VARCHAR | No | Unique with `company_id` (`company_id,code`) | Branch code. |
| state_code | VARCHAR | Yes |  | Branch state code. |
| rest_days_json | JSON | Yes | Added in `2026_12_28_112908` | Weekly rest days (0=Sun..6=Sat). When null: default `[0,6]` (Sat/Sun); `[]` = no rest days. |
| is_active | BOOLEAN | No | Default: `true` | Active/inactive flag. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.3 `departments` (department master)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Department identifier. |
| company_id | BIGINT (unsigned) | No | FK -> `companies.id`, cascade on delete | Owning company. |
| branch_id | BIGINT (unsigned) | Yes | FK -> `branches.id`, null on delete | Optional branch scope. |
| name | VARCHAR | No |  | Department name. |
| code | VARCHAR | No | Unique with `company_id` (`company_id,code`) | Department code. |
| is_active | BOOLEAN | No | Default: `true` | Active/inactive flag. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.4 `positions` (job position master)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Position identifier. |
| company_id | BIGINT (unsigned) | No | FK -> `companies.id`, cascade on delete | Owning company. |
| department_id | BIGINT (unsigned) | No | FK -> `departments.id`, cascade on delete | Owning department. |
| title | VARCHAR | No |  | Position title. |
| code | VARCHAR | No | Unique with `company_id` (`company_id,code`) | Position code. |
| job_grade | VARCHAR | Yes |  | Optional grade/level. |
| is_active | BOOLEAN | No | Default: `true` | Active/inactive flag. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.5 `user_accounts` (authentication / login identity)
Source: `2026_11_25_010000_create_core_hr_tables.php`, `2026_12_14_000000_add_last_login_at_to_user_accounts_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | User account identifier (auth identity). |
| username | VARCHAR | No | Unique | Login username. |
| email | VARCHAR | No | Unique | Login email. |
| password_hash | VARCHAR | No |  | Hashed password (application-managed). |
| status | VARCHAR | No | Default: `Active` | Account status (e.g. Active/Inactive). |
| last_login_at | TIMESTAMP | Yes | Added by migration (after `status`) | Last successful login timestamp; guarded by `Schema::hasColumn`. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.6 `roles` (RBAC role master)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Role identifier. |
| code | VARCHAR | No | Unique | Stable role code (e.g. `hr_admin`, `manager`, `staff`). |
| name | VARCHAR | No |  | Display role name. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.7 `user_roles` (user-account to role mapping)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Mapping row identifier. |
| user_id | BIGINT (unsigned) | No | FK -> `user_accounts.id`, cascade on delete; Unique with `role_id` | Auth user account. |
| role_id | BIGINT (unsigned) | No | FK -> `roles.id`, cascade on delete; Unique with `user_id` | Assigned role. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.8 `employees` (HR employee record)
Source: `2026_11_25_010000_create_core_hr_tables.php`, `2026_11_25_040000_add_leave_balance_columns_to_employees_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Employee HR record identifier. |
| employee_no | VARCHAR | No | Unique | Employee number (business key). |
| company_id | BIGINT (unsigned) | No | FK -> `companies.id`, cascade on delete | Company assignment. |
| branch_id | BIGINT (unsigned) | Yes | FK -> `branches.id`, null on delete | Branch assignment. |
| department_id | BIGINT (unsigned) | Yes | FK -> `departments.id`, null on delete | Department assignment. |
| position_id | BIGINT (unsigned) | Yes | FK -> `positions.id`, null on delete | Position assignment. |
| reports_to_employee_id | BIGINT (unsigned) | Yes | FK -> `employees.id` (self), null on delete | Reporting manager (employee record). |
| user_id | BIGINT (unsigned) | Yes | FK -> `user_accounts.id`, null on delete | Linked login account (optional 1-to-1 style link by design). |
| first_name | VARCHAR | No |  | First name. |
| last_name | VARCHAR | No |  | Last name. |
| full_name | VARCHAR | No |  | Full display name. |
| id_type | VARCHAR | No | Default: `IC` | Identity document type. |
| date_of_birth | DATE | Yes |  | Date of birth. |
| gender_code | VARCHAR | Yes |  | Gender code. |
| nationality_code | VARCHAR | No | Default: `MALAYSIAN` | Nationality code. |
| marital_status | VARCHAR | Yes |  | Marital status. |
| address_1 | VARCHAR | Yes |  | Address line 1. |
| address_2 | VARCHAR | Yes |  | Address line 2. |
| city | VARCHAR | Yes |  | City. |
| postcode | VARCHAR | Yes |  | Postcode. |
| state_code | VARCHAR | Yes |  | State code. |
| phone | VARCHAR | Yes |  | Phone number. |
| email | VARCHAR | Yes |  | Employee email (HR contact; may align with login email). |
| employment_type | VARCHAR | No | Default: `PERMANENT` | Employment type. |
| employment_status | VARCHAR | No | Default: `Active` | Employment lifecycle status. |
| hire_date | DATE | Yes |  | Hire/start date (used by leave accrual/probation logic). |
| confirmation_date | DATE | Yes |  | Confirmation date (probation completion). |
| last_working_day | DATE | Yes |  | Last working day (offboarding). |
| photo_path | VARCHAR | Yes |  | Profile photo path. |
| balance_json | JSON | Yes | Added by migration; backfilled defaults | Leave balance snapshot by leave code (AL/MC/PL/ML/CL/HL/EL/RL/UL). |
| carry_json | JSON | Yes | Added by migration; backfilled defaults | Annual leave carry-forward metadata (`from_year`, `days`, `used`). |
| created_by | BIGINT (unsigned) | Yes | FK -> `user_accounts.id`, null on delete | Audit: creator account. |
| updated_by | BIGINT (unsigned) | Yes | FK -> `user_accounts.id`, null on delete | Audit: updater account. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |
| deleted_at | TIMESTAMP | Yes | Soft delete | Soft-delete marker. |

#### 2.1.9 `notifications` (in-app/system notification records)
Source: `2026_11_25_010000_create_core_hr_tables.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto, unsigned) | No | PK | Notification identifier. |
| recipient_user_id | BIGINT (unsigned) | No | FK -> `user_accounts.id`, cascade on delete; Index (`recipient_user_id,status`) | Recipient auth account. |
| channel | VARCHAR | No | Default: `INAPP` | Delivery channel (e.g. INAPP/email). |
| template_code | VARCHAR | No |  | Template/event code. |
| payload_json | JSON | Yes |  | Structured notification payload. |
| related_entity | VARCHAR | Yes |  | Related domain entity name. |
| related_id | BIGINT (unsigned) | Yes |  | Related entity ID (polymorphic-like reference, no FK). |
| status | VARCHAR | No | Default: `Sent`; Index (`recipient_user_id,status`) | Delivery/read/business status. |
| sent_at | TIMESTAMP | Yes |  | Sent timestamp. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.1.10 Platform / Framework tables (Laravel defaults present in migrations)
These are framework support tables created by Laravel migrations in this repo; they are not HR business-domain masters but are part of the actual schema.

**`users`** (Laravel default auth table; not the HRMS primary auth table)
Source: `0001_01_01_000000_create_users_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto) | No | PK | Laravel default user ID. |
| name | VARCHAR | No |  | Name. |
| email | VARCHAR | No | Unique | Email. |
| email_verified_at | TIMESTAMP | Yes |  | Email verification timestamp. |
| password | VARCHAR | No |  | Password hash. |
| remember_token | VARCHAR | Yes |  | Remember-me token. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

**`password_reset_tokens`** (Laravel default)
Source: `0001_01_01_000000_create_users_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| email | VARCHAR | No | PK | Reset email key. |
| token | VARCHAR | No |  | Reset token. |
| created_at | TIMESTAMP | Yes |  | Token creation time. |

**`sessions`** (Laravel default)
Source: `0001_01_01_000000_create_users_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | VARCHAR | No | PK | Session ID. |
| user_id | BIGINT | Yes | Index (no FK constraint declared) | Associated user ID (nullable). |
| ip_address | VARCHAR(45) | Yes |  | Client IP. |
| user_agent | TEXT | Yes |  | User agent. |
| payload | LONGTEXT | No |  | Serialized session payload. |
| last_activity | INTEGER | No | Index | Last activity unix timestamp. |

**`personal_access_tokens`** (Sanctum)
Source: `2026_11_24_032901_create_personal_access_tokens_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (auto) | No | PK | Token ID. |
| tokenable_type | VARCHAR | No | Polymorphic morph index (`tokenable_type, tokenable_id`) | Token owner model class. |
| tokenable_id | BIGINT (unsigned) | No | Polymorphic morph index | Token owner model ID. |
| name | TEXT | No |  | Token name. |
| token | VARCHAR(64) | No | Unique | Hashed token value. |
| abilities | TEXT | Yes |  | Allowed abilities/scopes. |
| last_used_at | TIMESTAMP | Yes |  | Last usage timestamp. |
| expires_at | TIMESTAMP | Yes | Index | Expiry timestamp. |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

**`cache` / `cache_locks`** (Laravel default)
Source: `0001_01_01_000001_create_cache_table.php`

| Table | Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|---|
| cache | key | VARCHAR | No | PK | Cache key. |
| cache | value | MEDIUMTEXT | No |  | Serialized cached value. |
| cache | expiration | INTEGER | No | Index | Expiry unix timestamp. |
| cache_locks | key | VARCHAR | No | PK | Lock key. |
| cache_locks | owner | VARCHAR | No |  | Lock owner token. |
| cache_locks | expiration | INTEGER | No | Index | Lock expiry unix timestamp. |

**`jobs` / `job_batches` / `failed_jobs`** (Laravel queue defaults)
Source: `0001_01_01_000002_create_jobs_table.php`

| Table | Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|---|
| jobs | id | BIGINT (auto) | No | PK | Queue job ID. |
| jobs | queue | VARCHAR | No | Index | Queue name. |
| jobs | payload | LONGTEXT | No |  | Serialized job payload. |
| jobs | attempts | UNSIGNED TINYINT | No |  | Attempt count. |
| jobs | reserved_at | UNSIGNED INT | Yes |  | Reserved timestamp (unix). |
| jobs | available_at | UNSIGNED INT | No |  | Available timestamp (unix). |
| jobs | created_at | UNSIGNED INT | No |  | Created timestamp (unix). |
| job_batches | id | VARCHAR | No | PK | Batch ID. |
| job_batches | name | VARCHAR | No |  | Batch name. |
| job_batches | total_jobs | INTEGER | No |  | Total jobs. |
| job_batches | pending_jobs | INTEGER | No |  | Pending jobs. |
| job_batches | failed_jobs | INTEGER | No |  | Failed jobs. |
| job_batches | failed_job_ids | LONGTEXT | No |  | Failed job IDs payload. |
| job_batches | options | MEDIUMTEXT | Yes |  | Batch options. |
| job_batches | cancelled_at | INTEGER | Yes |  | Cancelled timestamp. |
| job_batches | created_at | INTEGER | No |  | Created timestamp. |
| job_batches | finished_at | INTEGER | Yes |  | Finished timestamp. |
| failed_jobs | id | BIGINT (auto) | No | PK | Failed job row ID. |
| failed_jobs | uuid | VARCHAR | No | Unique | Failed job UUID. |
| failed_jobs | connection | TEXT | No |  | Connection name. |
| failed_jobs | queue | TEXT | No |  | Queue name. |
| failed_jobs | payload | LONGTEXT | No |  | Payload. |
| failed_jobs | exception | LONGTEXT | No |  | Exception trace. |
| failed_jobs | failed_at | TIMESTAMP | No | Default: current | Failure timestamp. |

### 2.2 Leave Application Module

#### 2.2.1 `leave_requests` (leave application / workflow record) — **existing**
Sources: `2026_11_25_020136_create_leave_requests_table.php`, `2026_12_10_000000_add_reapply_fields_to_leave_requests_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | VARCHAR(30) | No | PK | Business request ID (e.g. `LR-...`). |
| employee_id | BIGINT (unsigned) | No | FK -> `employees.id`, `restrictOnDelete`; Index (`employee_id,start_date,status`) | Applicant employee record. |
| handover_employee_id | BIGINT (unsigned) | Yes | FK -> `employees.id`, `nullOnDelete` | Optional handover employee record. |
| owner_staff_id | VARCHAR(30) | No | Index | Denormalized owner/staff ID snapshot for display/filtering. |
| owner_name | VARCHAR(150) | No |  | Denormalized owner name snapshot. |
| department_code | VARCHAR(20) | Yes | Index | Denormalized department code snapshot. |
| type | VARCHAR(2) | No |  | Leave type code (e.g. AL, MC, ML, PL, HL, UL, RL, EL, CL). |
| start_date | DATE | No | Index (`employee_id,start_date,status`) | Leave start date. |
| end_date | DATE | No |  | Leave end date. |
| start_session | VARCHAR(4) | No | Default: `FULL` | Start session (`FULL`/`AM`/`PM`). |
| end_session | VARCHAR(4) | No | Default: `FULL` | End session (`FULL`/`AM`/`PM`). |
| days | DECIMAL(4,2) | No |  | Calculated requested day count (supports 0.5). |
| reason | TEXT | Yes |  | Applicant reason. |
| handover | VARCHAR(150) | Yes |  | Handover display text/name. |
| file_name | VARCHAR(255) | Yes |  | Supporting document filename/reference. |
| waived | BOOLEAN | No | Default: `false` | Notice-period waiver flag. |
| carry_days | DECIMAL(4,2) | No | Default: `0` | Carry-forward days consumed by this request. |
| carry_year | UNSIGNED SMALLINT | Yes |  | Carry-forward source year. |
| status | ENUM(`DRAFT`,`PENDING`,`APPROVED`,`REJECTED`,`CANCELLED`) | No | Default: `PENDING`; Index; part of composite index | Workflow status. |
| current_step | UNSIGNED SMALLINT | No | Default: `1` | Current workflow step pointer. |
| steps_json | JSON | No |  | Workflow step definitions/state snapshot. |
| timeline_json | JSON | No |  | Audit/timeline events snapshot. |
| submitted_at | TIMESTAMP | Yes |  | Submission timestamp. |
| approver_manager_id | BIGINT (unsigned) | Yes | Index, FK -> `employees.id`, `nullOnDelete` | Selected approving department manager (`employees.id`). |
| manager_approved_at | TIMESTAMP | Yes |  | Manager approval timestamp (used for Case A reapply routing). |
| rejected_by_role | VARCHAR(20) | Yes |  | Role that rejected (used for reapply routing). |
| created_at | TIMESTAMP | Yes |  | Created timestamp. |
| updated_at | TIMESTAMP | Yes |  | Updated timestamp. |

#### 2.2.2 `holidays` (holiday calendar used by leave calculations) — **existing**
Source: `2026_11_25_030000_create_holidays_table.php`

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | VARCHAR(30) | No | PK | Holiday business ID. |
| name | VARCHAR(120) | No |  | Holiday name. |
| holiday_date | DATE | No | Index | Holiday date. |
| source | ENUM(`Federal`,`State`,`Company`) | No | Default: `Company` | Holiday source/category. |
| state_scope | VARCHAR(20) | No | Default: `All` | State scope/applicability. |
| repl_date | VARCHAR(10) | No | Default: `�?"` (as stored in migration) | Replacement date text; default appears as encoded dash in migration. |
| year | UNSIGNED SMALLINT | No | Index | Holiday year for filtering. |
| created_by | BIGINT (unsigned) | Yes | FK -> `employees.id`, `nullOnDelete` | Employee who created the record. |
| created_at | TIMESTAMP | No | `useCurrent()` | Creation timestamp (only `created_at` is defined). |

#### 2.2.3 Leave module schema coverage & logical concepts

| Table / Concept | Status in current migrations | Actual implementation in this branch |
|---|---|---|
| `leave_types` | **Present (additive)** | Master table for leave type config (`code`, `counting_mode`, `requires_substitute`, etc.), seeded by `LeaveSeeder`. `leave_requests.type` stores the code (no FK yet). |
| `leave_request_days` | **Not present** | Per-day breakdown is calculated at runtime by application logic (frontend/backend day-count rules); no normalized day-row table exists. |
| `leave_approvals` | **Not present** | Approval workflow is stored in `leave_requests.steps_json`, `timeline_json`, `current_step`, `approver_manager_id`, `manager_approved_at`, `rejected_by_role`, `status`. |

> **Design note:** If audit/reporting requirements grow, `leave_request_days` and `leave_approvals` are natural normalization targets (and `leave_requests.type` can be FK-linked to `leave_types.code`).



#### 2.2.4 `leave_types`
| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| id | BIGINT (unsigned) | No | PK | Primary key. |
| code | VARCHAR(10) | No | Unique | Leave type code (e.g. AL/MC/HL). |
| name | VARCHAR(100) | No | - | Display name. |
| counting_mode | ENUM(`working_day`, `calendar_day`) | No | Default: `working_day` | Day-count mode. `working_day` excludes PH + branch rest days; `calendar_day` excludes PH only. |
| requires_substitute | BOOLEAN | No | Default: `false` | Whether substitute/coverage is required by type rule. |
| is_active | BOOLEAN | No | Default: `true` | Active flag. |
| sort_order | UNSIGNED SMALLINT | No | Default: `0` | UI/order hint. |
| created_at | TIMESTAMP | Yes | - | Created timestamp. |
| updated_at | TIMESTAMP | Yes | - | Updated timestamp. |
**Day-counting rule:** Public holidays (`holidays`) are excluded for all leave types. For `working_day` types, branch rest days (`branches.rest_days_json`) are also excluded; for `calendar_day` types (`HL`), rest days are counted. `leave_requests.days` remains the stored day-count field.

### 2.3 Profile / Payroll Module (planned / pending integration)

#### 2.3.1 `payslips` (from `feature/profile-module`) — **planned/pending integration in this branch**
No payslip migration exists in `backend/database/migrations/` on `feature/leave-module`.

| Column Name | Data Type | Nullable | Key / Constraint | Description |
|---|---|---|---|---|
| *(pending migration)* | - | - | - | Payslip schema to be imported from `feature/profile-module` after branch integration/review. |

**Alignment flag (important):** Before merging Profile/Payroll schema, confirm the payslip owner FK target:
- **Preferred (HR domain):** `payslips.employee_id -> employees.id` (employee HR record).
- **Only if auth-owned by design:** `payslips.user_account_id -> user_accounts.id`.
- Do **not** mix `employees` and `user_accounts` targets without an explicit domain decision. Also confirm naming consistency (`employee_id` type matches `employees.id` bigint unsigned).

### 2.4 Attendance Module (placeholder) — **pending migration**
No attendance migration exists in this branch.

| Proposed Table | Status | Expected Core Link | Notes |
|---|---|---|---|
| `attendance_logs` / `attendances` (TBD) | Pending migration | Likely `employee_id -> employees.id` | Should also consider company/department/date indexes and shift/clock-in rules; confirm FK target during design review. |

### 2.5 Claim Module (placeholder) — **pending migration**
No claim migration exists in this branch.

| Proposed Table | Status | Expected Core Link | Notes |
|---|---|---|---|
| `claims` / `claim_items` (TBD) | Pending migration | Likely `employee_id -> employees.id` | Should define approval flow, receipt attachment, amount/status fields, and FK alignment before migration. |

---

## 3. Relationships Summary

### 3.1 Core shared tables (how modules connect)

- **`user_accounts` (auth identity)** is the login/auth master record.
  - Stores credentials/login identity (`username`, `email`, `password_hash`, `status`, `last_login_at`).
  - Linked to RBAC via `user_roles` (`user_accounts.id -> user_roles.user_id`, `roles.id -> user_roles.role_id`).
  - Receives system notifications via `notifications.recipient_user_id -> user_accounts.id`.
  - Can be referenced by audit columns (`employees.created_by/updated_by -> user_accounts.id`).
  - Can own Sanctum tokens through polymorphic `personal_access_tokens.tokenable_type/tokenable_id`.

- **`employees` (HR personnel record)** is the HR/domain master record.
  - Stores personal/employment/organization data and leave balance snapshots (`balance_json`, `carry_json`).
  - Optionally linked to login via `employees.user_id -> user_accounts.id`.
  - Belongs to organization structure: `company_id -> companies.id`, optional `branch_id/department_id/position_id`.
  - Self-references reporting line via `reports_to_employee_id -> employees.id`.

### 3.2 Leave module connections

- `leave_requests.employee_id -> employees.id` (required): identifies the leave applicant's HR record.
- `leave_requests.handover_employee_id -> employees.id` (optional): identifies handover person.
- `leave_requests.approver_manager_id -> employees.id` (optional, `nullOnDelete`): designated approving department manager (`employees` HR record, not `user_accounts`).
- `leave_requests.owner_staff_id / owner_name / department_code` are denormalized snapshots for query/display convenience.
- `holidays.created_by -> employees.id` (optional): audit trail for holiday creation.
- Leave entitlement/balance is currently embedded in `employees.balance_json` / `carry_json`; leave type config is stored in `leave_types` (linked by `code` to `leave_requests.type`), while per-day/approval rows are not normalized into separate tables.

### 3.3 Planned module connections (future)

- **Profile/Payroll (`payslips`)**: should link to `employees.id` (HR owner) unless explicitly designed as auth-owned.
- **Attendance**: should link attendance records to `employees.id` (and optionally company/branch/department snapshots).
- **Claims**: should link claims/claim items to `employees.id` and use `user_accounts` only for auth/audit actors where appropriate.

### 3.4 FK alignment / consistency flags (for review)

- **`employees` vs `user_accounts` FK alignment is critical**:
  - Use `employees.id` for HR-domain ownership (leave applicant, reporting line, payslip owner, attendance owner, claim owner).
  - Use `user_accounts.id` for authentication/audit/notification recipients/actors.
- **Current mixed-pattern examples (valid but must stay intentional):**
  - `leave_requests.employee_id` -> `employees.id` (correct HR owner)
  - `leave_requests.approver_manager_id` -> `employees.id` (correct HR manager approver; FK enforced via `nullOnDelete`)
  - `notifications.recipient_user_id` -> `user_accounts.id` (correct auth recipient)
  - `holidays.created_by` -> `employees.id` (HR actor reference; different pattern than `employees.created_by` which references `user_accounts`)
- **Recommendation before next cross-module merge:** standardize audit actor references (`created_by/updated_by/approved_by`) and document whether they point to `employees` or `user_accounts` per module.

---

## 4. Migration Inventory (inspected)

| # | Migration | Purpose |
|---|---|---|
| 1 | `0001_01_01_000000_create_users_table.php` | Laravel default `users`, `password_reset_tokens`, `sessions` |
| 2 | `0001_01_01_000001_create_cache_table.php` | Laravel cache tables |
| 3 | `0001_01_01_000002_create_jobs_table.php` | Laravel queue tables |
| 4 | `2026_11_24_032901_create_personal_access_tokens_table.php` | Sanctum personal access tokens |
| 5 | `2026_11_25_010000_create_core_hr_tables.php` | Core HR tables (companies/branches/departments/positions/user_accounts/roles/user_roles/employees/notifications) |
| 6 | `2026_11_25_020136_create_leave_requests_table.php` | Leave requests table |
| 7 | `2026_11_25_030000_create_holidays_table.php` | Holidays table |
| 8 | `2026_11_25_040000_add_leave_balance_columns_to_employees_table.php` | Adds/backfills `employees.balance_json`, `carry_json` |
| 9 | `2026_12_10_000000_add_reapply_fields_to_leave_requests_table.php` | Adds leave reapply routing fields to `leave_requests` |
| 10 | `2026_12_14_000000_add_last_login_at_to_user_accounts_table.php` | Adds `last_login_at` to `user_accounts` |
| 11 | `2026_12_28_112907_create_leave_types_table.php` | Creates `leave_types` (additive; counting mode/config) |
| 12 | `2026_12_28_112908_add_rest_days_json_to_branches_table.php` | Adds nullable `rest_days_json` to `branches` (additive) |
| 13 | `2026_12_29_000000_add_approver_manager_fk_to_leave_requests_table.php` | Adds FK `leave_requests.approver_manager_id -> employees.id` (`nullOnDelete`, guarded) |

**No migrations found for:** `payslips`, `attendance*`, `claim*`, `leave_request_days`, `leave_approvals` on this branch.
