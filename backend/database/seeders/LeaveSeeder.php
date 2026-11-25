<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LeaveSeeder extends Seeder
{
    public function run(): void
    {
        $password = '2enapps123';

        $companyId = DB::table('companies')->where('name', '2en Apps Sdn. Bhd.')->value('id');
        if (! $companyId) {
            $companyId = DB::table('companies')->insertGetId([
                'name' => '2en Apps Sdn. Bhd.',
                'registration_no' => '202601000001',
                'state_code' => 'SELANGOR',
                'country' => 'MALAYSIA',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $branches = [];
        foreach ([
            ['Arkib Negara', 'ARKIB', 'WP_PUTRAJAYA'],
            ['SPRM Putrajaya', 'SPRM', 'WP_PUTRAJAYA'],
            ['HQ Cyberjaya', 'HQ', 'SELANGOR'],
            ['PBM Putrajaya', 'PBM', 'WP_PUTRAJAYA'],
        ] as $branch) {
            DB::table('branches')->updateOrInsert(
                ['company_id' => $companyId, 'code' => $branch[1]],
                ['name' => $branch[0], 'state_code' => $branch[2], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            $branches[$branch[1]] = DB::table('branches')->where('company_id', $companyId)->where('code', $branch[1])->value('id');
        }

        $departments = [];
        foreach ([
            ['Human Resource', 'HR'],
            ['Development', 'DEV'],
            ['Quality Assurance', 'QA'],
            ['Business Analysis', 'BA'],
            ['Project', 'PROJECT'],
        ] as $department) {
            DB::table('departments')->updateOrInsert(
                ['company_id' => $companyId, 'code' => $department[1]],
                ['name' => $department[0], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
            $departments[$department[1]] = DB::table('departments')->where('company_id', $companyId)->where('code', $department[1])->value('id');
        }

        $positions = [];
        foreach ([
            ['Owner / Boss', 'BOSS', 'HR'],
            ['HR Admin', 'HR_ADMIN', 'HR'],
            ['HR Manager', 'HR_MANAGER', 'HR'],
            ['Department Manager', 'DEPT_MANAGER', 'DEV'],
            ['Staff', 'STAFF', 'DEV'],
            ['Intern', 'INTERN', 'DEV'],
        ] as $position) {
            DB::table('positions')->updateOrInsert(
                ['company_id' => $companyId, 'code' => $position[1]],
                [
                    'department_id' => $departments[$position[2]],
                    'title' => $position[0],
                    'job_grade' => $position[1],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $positions[$position[1]] = DB::table('positions')->where('company_id', $companyId)->where('code', $position[1])->value('id');
        }

        $roleIds = [];
        foreach ([
            ['OWNER_BOSS', 'Owner / Boss'],
            ['HR_ADMIN', 'HR Admin'],
            ['MANAGER', 'Department Manager'],
            ['STAFF', 'Staff'],
            ['INTERN', 'Intern'],
        ] as $role) {
            DB::table('roles')->updateOrInsert(['code' => $role[0]], ['name' => $role[1], 'description' => null, 'is_system' => true, 'created_at' => now()]);
            $roleIds[$role[0]] = DB::table('roles')->where('code', $role[0])->value('id');
        }

        $defaultBalance = [
            'AL' => 10,
            'MC' => 14,
            'EL' => 3,
            'RL' => 0,
            'UL' => 0,
            'PL' => 3,
            'ML' => 60,
            'CL' => 3,
            'HL' => 30,
        ];
        $balance = fn (array $overrides = []) => array_merge($defaultBalance, $overrides);

        $people = [
            ['key' => 'boss', 'staff_id' => 'EMP-2026-0001', 'name' => 'Ahmad Fauzi', 'email' => 'ahmad.fauzi@2enapps.com', 'role' => 'OWNER_BOSS', 'position' => 'BOSS', 'department' => 'HR', 'branch' => 'HQ', 'manager' => null, 'balance' => $balance(['AL' => 12])],
            ['key' => 'hr', 'staff_id' => 'EMP-2026-0002', 'name' => 'Siti Aminah', 'email' => 'siti.aminah@2enapps.com', 'role' => 'HR_ADMIN', 'position' => 'HR_ADMIN', 'department' => 'HR', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance()],
            ['key' => 'hr_manager', 'staff_id' => 'EMP-2026-0003', 'name' => 'Nurul Aini', 'email' => 'nurul.aini@2enapps.com', 'role' => 'MANAGER', 'position' => 'HR_MANAGER', 'department' => 'HR', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance(['AL' => 12])],
            ['key' => 'manager_dev', 'staff_id' => 'EMP-2026-0004', 'name' => 'Li Wei Ming', 'email' => 'li.wei.ming@2enapps.com', 'role' => 'MANAGER', 'position' => 'DEPT_MANAGER', 'department' => 'DEV', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance(['AL' => 5])],
            ['key' => 'staff_dev', 'staff_id' => 'EMP-2026-0005', 'name' => 'Aina Najwa', 'email' => 'aina.najwa@2enapps.com', 'role' => 'STAFF', 'position' => 'STAFF', 'department' => 'DEV', 'branch' => 'HQ', 'manager' => 'manager_dev', 'balance' => $balance(['AL' => 8])],
            ['key' => 'intern_dev', 'staff_id' => 'EMP-2026-0006', 'name' => 'Arun Kumar', 'email' => 'arun.kumar@2enapps.com', 'role' => 'INTERN', 'position' => 'INTERN', 'department' => 'DEV', 'branch' => 'HQ', 'manager' => 'manager_dev', 'balance' => $balance(['AL' => 0, 'RL' => 1])],
            ['key' => 'staff_hr', 'staff_id' => 'EMP-2026-0007', 'name' => 'Mei Ling', 'email' => 'mei.ling@2enapps.com', 'role' => 'STAFF', 'position' => 'STAFF', 'department' => 'HR', 'branch' => 'HQ', 'manager' => 'hr_manager', 'balance' => $balance()],
            ['key' => 'manager_qa', 'staff_id' => 'EMP-2026-0008', 'name' => 'Hafiz Rahman', 'email' => 'hafiz.rahman@2enapps.com', 'role' => 'MANAGER', 'position' => 'DEPT_MANAGER', 'department' => 'QA', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance(['AL' => 12])],
            ['key' => 'staff_qa', 'staff_id' => 'EMP-2026-0009', 'name' => 'Priya Raman', 'email' => 'priya.raman@2enapps.com', 'role' => 'STAFF', 'position' => 'STAFF', 'department' => 'QA', 'branch' => 'HQ', 'manager' => 'manager_qa', 'balance' => $balance()],
            ['key' => 'manager_ba', 'staff_id' => 'EMP-2026-0010', 'name' => 'Daniel Lim', 'email' => 'daniel.lim@2enapps.com', 'role' => 'MANAGER', 'position' => 'DEPT_MANAGER', 'department' => 'BA', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance(['AL' => 12])],
            ['key' => 'manager_project', 'staff_id' => 'EMP-2026-0011', 'name' => 'Ravi Menon', 'email' => 'ravi.menon@2enapps.com', 'role' => 'MANAGER', 'position' => 'DEPT_MANAGER', 'department' => 'PROJECT', 'branch' => 'HQ', 'manager' => 'boss', 'balance' => $balance(['AL' => 12])],
        ];

        $employeeIds = [];
        foreach ($people as $person) {
            User::updateOrCreate(
                ['email' => $person['email']],
                ['name' => $person['name'], 'password' => $password, 'email_verified_at' => now()]
            );

            $userAccountId = DB::table('user_accounts')->where('email', $person['email'])->value('id');
            if (! $userAccountId) {
                $userAccountId = DB::table('user_accounts')->insertGetId([
                    'username' => strstr($person['email'], '@', true),
                    'email' => $person['email'],
                    'password_hash' => Hash::make($password),
                    'status' => 'Active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('user_roles')->updateOrInsert([
                'user_id' => $userAccountId,
                'role_id' => $roleIds[$person['role']],
            ], ['assigned_at' => now(), 'scope_company_id' => null, 'scope_department_id' => null]);

            $names = explode(' ', $person['name']);
            $employee = Employee::updateOrCreate(
                ['employee_no' => $person['staff_id']],
                [
                    'company_id' => $companyId,
                    'branch_id' => $branches[$person['branch']],
                    'department_id' => $departments[$person['department']],
                    'position_id' => $positions[$person['position']],
                    'user_id' => $userAccountId,
                    'first_name' => $names[0],
                    'last_name' => end($names),
                    'full_name' => $person['name'],
                    'nationality_code' => 'MALAYSIAN',
                    'state_code' => $person['branch'] === 'HQ' ? 'SELANGOR' : 'WP_PUTRAJAYA',
                    'email' => $person['email'],
                    'phone' => sprintf('012-345 %04d', count($employeeIds) + 1),
                    'employment_type' => $person['role'] === 'INTERN' ? 'INTERN' : 'PERMANENT',
                    'employment_status' => 'Active',
                    'hire_date' => '2023-03-01',
                    'balance_json' => $person['balance'],
                    'carry_json' => ['from_year' => 0, 'days' => 0, 'used' => 0],
                ]
            );

            $employeeIds[$person['key']] = (int) $employee->id;
        }

        Employee::whereNull('deleted_at')
            ->whereNotIn('employee_no', array_column($people, 'staff_id'))
            ->update(['employment_status' => 'Terminated', 'deleted_at' => now()]);

        foreach ($people as $person) {
            if ($person['manager']) {
                Employee::where('id', $employeeIds[$person['key']])->update([
                    'reports_to_employee_id' => $employeeIds[$person['manager']],
                ]);
            }
        }

        DB::table('notifications')->delete();
        Holiday::query()->delete();
        LeaveRequest::query()->delete();

        $holidays = [
            ['H1', '2026-08-31', 'National Day (Merdeka)', 'Federal', 'All', '—'],
            ['H2', '2026-09-16', 'Malaysia Day', 'Federal', 'All', '—'],
            ['H3', '2026-11-08', 'Deepavali', 'State', 'SEL, WLY', '—'],
            ['H4', '2026-11-28', 'Company Closure Day', 'Company', 'All', '2026-11-30'],
            ['H5', '2026-12-25', 'Christmas Day', 'Federal', 'All', '—'],
            ['H6', '2027-01-01', "New Year's Day", 'Federal', 'All', '—'],
        ];

        foreach ($holidays as $holiday) {
            Holiday::create([
                'id' => $holiday[0],
                'holiday_date' => $holiday[1],
                'name' => $holiday[2],
                'source' => $holiday[3],
                'state_scope' => $holiday[4],
                'repl_date' => $holiday[5],
                'year' => (int) substr($holiday[1], 0, 4),
                'created_by' => $employeeIds['hr'],
            ]);
        }

        $requests = [
            [
                'id' => 'REQ-2026-0143',
                'employee_key' => 'staff_dev',
                'handover' => 'Arun Kumar',
                'type' => 'AL',
                'start' => '2026-11-24',
                'end' => '2026-11-24',
                'days' => 1,
                'reason' => 'Family commitment in Cyberjaya.',
                'file' => null,
                'status' => 'PENDING',
                'step' => 2,
                'submitted' => '17 Nov 2026, 09:12',
                'steps' => [
                    ['name' => 'Substitute · Arun Kumar', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager · Li Wei Ming', 'role' => 'manager', 'status' => 'pending'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Najwa', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Request created'],
                    ['label' => 'Substitute assigned', 'by' => 'Aina Najwa', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Handover to Arun Kumar before approval'],
                ],
            ],
            [
                'id' => 'REQ-2026-0142',
                'employee_key' => 'manager_dev',
                'handover' => 'Aina Najwa',
                'type' => 'AL',
                'start' => '2026-11-23',
                'end' => '2026-11-24',
                'days' => 2,
                'reason' => 'Family event out of town.',
                'file' => null,
                'status' => 'PENDING',
                'step' => 1,
                'submitted' => '17 Nov 2026, 09:12',
                'steps' => [
                    ['name' => 'Boss', 'role' => 'boss', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Li Wei Ming', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Department manager leave routes to Boss only'],
                ],
            ],
            [
                'id' => 'REQ-2026-0141',
                'employee_key' => 'hr',
                'handover' => 'Mei Ling',
                'type' => 'MC',
                'start' => '2026-11-18',
                'end' => '2026-11-19',
                'days' => 2,
                'reason' => 'Medical check-up and recovery.',
                'file' => 'MC_1811.pdf',
                'status' => 'PENDING',
                'step' => 1,
                'submitted' => '16 Nov 2026, 16:40',
                'steps' => [
                    ['name' => 'Department Manager · Nurul Aini', 'role' => 'manager', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Siti Aminah', 'status' => 'ok', 'time' => '16 Nov 16:40', 'note' => 'HR Admin leave routes to own department manager'],
                ],
            ],
            [
                'id' => 'REQ-2026-0140',
                'employee_key' => 'boss',
                'handover' => '—',
                'type' => 'AL',
                'start' => '2026-12-01',
                'end' => '2026-12-02',
                'days' => 2,
                'reason' => 'Annual holiday.',
                'file' => null,
                'status' => 'PENDING',
                'step' => 1,
                'submitted' => '15 Nov 2026, 11:05',
                'steps' => [
                    ['name' => 'HR Admin (record & finalisation)', 'role' => 'hr_admin', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Ahmad Fauzi', 'status' => 'ok', 'time' => '15 Nov 11:05', 'note' => 'Boss leave sent to HR Admin for finalisation'],
                ],
            ],
            [
                'id' => 'REQ-2026-0138',
                'employee_key' => 'intern_dev',
                'handover' => 'Li Wei Ming',
                'type' => 'RL',
                'start' => '2026-11-10',
                'end' => '2026-11-10',
                'days' => 1,
                'reason' => 'Replacement for working on Deepavali.',
                'file' => null,
                'status' => 'APPROVED',
                'step' => 3,
                'submitted' => '02 Nov 2026, 10:00',
                'steps' => [
                    ['name' => 'Substitute · Li Wei Ming', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager · Li Wei Ming', 'role' => 'manager', 'status' => 'approved'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'approved'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Arun Kumar', 'status' => 'ok', 'time' => '02 Nov 10:00', 'note' => 'PH worked on 8 Nov'],
                    ['label' => 'Substitute assigned', 'by' => 'Arun Kumar', 'status' => 'ok', 'time' => '02 Nov 10:00', 'note' => 'Handover to Li Wei Ming'],
                    ['label' => 'Department Manager approved', 'by' => 'Li Wei Ming', 'status' => 'ok', 'time' => '03 Nov 11:20', 'note' => 'RL granted 1:1'],
                    ['label' => 'HR Admin approved', 'by' => 'Siti Aminah', 'status' => 'ok', 'time' => '03 Nov 15:00', 'note' => 'Ledger debited 1 day'],
                ],
            ],
            [
                'id' => 'REQ-2026-0135',
                'employee_key' => 'staff_dev',
                'handover' => 'Siti Aminah',
                'type' => 'AL',
                'start' => '2026-10-05',
                'end' => '2026-10-07',
                'days' => 3,
                'reason' => 'Annual holiday.',
                'file' => null,
                'status' => 'APPROVED',
                'step' => 3,
                'submitted' => '25 Sep 2026, 14:22',
                'steps' => [
                    ['name' => 'Substitute · Siti Aminah', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager · Li Wei Ming', 'role' => 'manager', 'status' => 'approved'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'approved'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Najwa', 'status' => 'ok', 'time' => '25 Sep 14:22', 'note' => '—'],
                    ['label' => 'Substitute assigned', 'by' => 'Aina Najwa', 'status' => 'ok', 'time' => '25 Sep 14:22', 'note' => 'Handover to Siti Aminah'],
                    ['label' => 'Department Manager approved', 'by' => 'Li Wei Ming', 'status' => 'ok', 'time' => '26 Sep 09:00', 'note' => 'Approved'],
                    ['label' => 'HR Admin approved', 'by' => 'Siti Aminah', 'status' => 'ok', 'time' => '26 Sep 15:30', 'note' => 'Ledger debited 3 days'],
                ],
            ],
            [
                'id' => 'REQ-2026-0132',
                'employee_key' => 'staff_dev',
                'handover' => '—',
                'type' => 'UL',
                'start' => '2026-06-12',
                'end' => '2026-06-12',
                'days' => 1,
                'reason' => 'Personal matter.',
                'file' => null,
                'status' => 'REJECTED',
                'step' => 1,
                'submitted' => '11 Jun 2026, 09:40',
                'steps' => [
                    ['name' => 'Department Manager · Li Wei Ming', 'role' => 'manager', 'status' => 'rejected'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Najwa', 'status' => 'ok', 'time' => '11 Jun 09:40', 'note' => '—'],
                    ['label' => 'Department Manager rejected', 'by' => 'Li Wei Ming', 'status' => 'bad', 'time' => '12 Jun 11:20', 'note' => 'Insufficient coverage that week'],
                ],
            ],
            [
                'id' => 'REQ-2026-0130',
                'employee_key' => 'staff_hr',
                'handover' => '—',
                'type' => 'UL',
                'start' => '2026-09-20',
                'end' => '2026-09-20',
                'days' => 1,
                'reason' => 'Personal matter.',
                'file' => null,
                'status' => 'REJECTED',
                'step' => 1,
                'submitted' => '18 Sep 2026, 11:02',
                'steps' => [
                    ['name' => 'Department Manager · Nurul Aini', 'role' => 'manager', 'status' => 'rejected'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Mei Ling', 'status' => 'ok', 'time' => '18 Sep 11:02', 'note' => '—'],
                    ['label' => 'Department Manager rejected', 'by' => 'Nurul Aini', 'status' => 'bad', 'time' => '18 Sep 13:40', 'note' => 'Insufficient coverage that week'],
                ],
            ],
        ];

        foreach ($requests as $request) {
            $owner = Employee::findOrFail($employeeIds[$request['employee_key']]);
            $handoverEmployee = $request['handover'] !== '—'
                ? Employee::where('full_name', $request['handover'])->first()
                : null;

            LeaveRequest::create([
                'id' => $request['id'],
                'employee_id' => (int) $owner->id,
                'handover_employee_id' => $handoverEmployee ? (int) $handoverEmployee->id : null,
                'owner_staff_id' => $owner->employee_no,
                'owner_name' => $owner->full_name,
                'department_code' => $owner->department?->code ?? '',
                'type' => $request['type'],
                'start_date' => $request['start'],
                'end_date' => $request['end'],
                'start_session' => 'FULL',
                'end_session' => 'FULL',
                'days' => $request['days'],
                'reason' => $request['reason'],
                'handover' => $request['handover'] === '—' ? '' : $request['handover'],
                'file_name' => $request['file'],
                'waived' => false,
                'carry_days' => 0,
                'carry_year' => null,
                'status' => $request['status'],
                'current_step' => $request['step'],
                'steps_json' => $request['steps'],
                'timeline_json' => $request['timeline'],
                'submitted_at' => Carbon::createFromFormat('d M Y, H:i', $request['submitted']),
            ]);
        }
    }
}
