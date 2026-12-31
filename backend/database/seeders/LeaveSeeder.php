<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LeaveSeeder extends Seeder
{
    public function run(): void
    {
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
            'boss' => ['employee_no' => 'OWNER-0001', 'status' => 'Active', 'balance' => $balance(['AL' => 12])],
            'hr' => ['employee_no' => 'EMP-2021-0007', 'status' => 'Active', 'balance' => $balance()],
            'manager' => ['employee_no' => 'EMP-2024-0025', 'status' => 'Active', 'balance' => $balance(['AL' => 5])],
            'staff' => ['employee_no' => 'EMP-2026-0042', 'status' => 'Active', 'balance' => $balance(['AL' => 8])],
            'intern' => ['employee_no' => 'EMP-2026-0071', 'status' => 'Probation', 'balance' => $balance(['AL' => 0, 'RL' => 1])],
        ];

        $employeeIds = [];
        foreach ($people as $key => $person) {
            $employee = Employee::where('employee_no', $person['employee_no'])->firstOrFail();
            $employee->update([
                'employment_status' => $person['status'],
                'deleted_at' => null,
                'balance_json' => $person['balance'],
            ]);
            $employeeIds[$key] = (int) $employee->id;
        }

        Employee::whereNull('deleted_at')
            ->whereNotIn('employee_no', array_column($people, 'employee_no'))
            ->update(['employment_status' => 'Terminated', 'deleted_at' => now()]);

        DB::table('notifications')->delete();
        LeaveRequest::query()->delete();

        $holidays = [
            ['H1', '2026-08-31', 'National Day (Merdeka)', 'Federal', 'All', '-'],
            ['H2', '2026-09-16', 'Malaysia Day', 'Federal', 'All', '-'],
            ['H3', '2026-11-08', 'Deepavali', 'State', 'SEL, WLY', '-'],
            ['H4', '2026-11-28', 'Company Closure Day', 'Company', 'All', '2026-11-30'],
            ['H5', '2026-12-25', 'Christmas Day', 'Federal', 'All', '-'],
            ['H6', '2027-01-01', "New Year's Day", 'Federal', 'All', '-'],
            ['H7', '2027-01-22', 'Thaipusam', 'State', 'SEL, WLY', '-'],
            ['H8', '2027-02-01', 'Federal Territory Day', 'State', 'WLY', '-'],
            ['H9', '2027-02-06', 'Chinese New Year', 'Federal', 'All', '-'],
            ['H10', '2027-02-07', 'Chinese New Year (2nd Day)', 'Federal', 'All', '-'],
            ['H11', '2027-02-24', 'Nuzul Al-Quran', 'State', 'SEL, WLY', '-'],
            ['H12', '2027-03-10', 'Hari Raya Aidilfitri', 'Federal', 'All', '-'],
            ['H13', '2027-03-11', 'Hari Raya Aidilfitri (2nd Day)', 'Federal', 'All', '-'],
            ['H14', '2027-05-01', 'Labour Day', 'Federal', 'All', '-'],
            ['H15', '2027-05-17', 'Hari Raya Haji', 'Federal', 'All', '-'],
            ['H16', '2027-05-20', 'Wesak Day', 'Federal', 'All', '-'],
            ['H17', '2027-06-07', "Yang di-Pertuan Agong's Birthday", 'Federal', 'All', '-'],
            ['H18', '2027-08-31', 'National Day (Merdeka)', 'Federal', 'All', '-'],
            ['H19', '2027-09-16', 'Malaysia Day', 'Federal', 'All', '-'],
            ['H20', '2027-10-28', 'Deepavali', 'Federal', 'All', '-'],
            ['H21', '2027-12-11', "Sultan of Selangor's Birthday", 'State', 'SEL', '-'],
            ['H22', '2027-12-25', 'Christmas Day', 'Federal', 'All', '-'],
        ];

        foreach ($holidays as $holiday) {
            Holiday::updateOrCreate(
                ['id' => $holiday[0]],
                [
                    'holiday_date' => $holiday[1],
                    'name' => $holiday[2],
                    'source' => $holiday[3],
                    'state_scope' => $holiday[4],
                    'repl_date' => $holiday[5],
                    'year' => (int) substr($holiday[1], 0, 4),
                    'created_by' => $employeeIds['hr'],
                ]
            );
        }

        $leaveTypes = [
            ['code' => 'AL', 'name' => 'Annual Leave', 'counting_mode' => 'working_day', 'requires_substitute' => true, 'sort_order' => 1],
            ['code' => 'MC', 'name' => 'Medical Leave', 'counting_mode' => 'working_day', 'requires_substitute' => false, 'sort_order' => 2],
            ['code' => 'EL', 'name' => 'Emergency Leave', 'counting_mode' => 'working_day', 'requires_substitute' => false, 'sort_order' => 3],
            ['code' => 'RL', 'name' => 'Replacement Leave', 'counting_mode' => 'working_day', 'requires_substitute' => true, 'sort_order' => 4],
            ['code' => 'UL', 'name' => 'Unpaid Leave', 'counting_mode' => 'working_day', 'requires_substitute' => true, 'sort_order' => 5],
            ['code' => 'PL', 'name' => 'Paternity Leave', 'counting_mode' => 'working_day', 'requires_substitute' => true, 'sort_order' => 6],
            ['code' => 'ML', 'name' => 'Maternity Leave', 'counting_mode' => 'working_day', 'requires_substitute' => true, 'sort_order' => 7],
            ['code' => 'CL', 'name' => 'Compassionate Leave', 'counting_mode' => 'working_day', 'requires_substitute' => false, 'sort_order' => 8],
            ['code' => 'HL', 'name' => 'Hospital Leave', 'counting_mode' => 'calendar_day', 'requires_substitute' => false, 'sort_order' => 9],
        ];
        foreach ($leaveTypes as $leaveType) {
            DB::table('leave_types')->updateOrInsert(
                ['code' => $leaveType['code']],
                $leaveType + ['is_active' => true, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        $requests = [
            [
                'id' => 'REQ-2026-0143',
                'employee_key' => 'staff',
                'handover' => 'Muhammad Arif Bin Kamal',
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
                    ['name' => 'Substitute - Muhammad Arif Bin Kamal', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'pending'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Binti Rahman', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Request created'],
                    ['label' => 'Substitute assigned', 'by' => 'Aina Binti Rahman', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Handover to Muhammad Arif Bin Kamal before approval'],
                ],
            ],
            [
                'id' => 'REQ-2026-0142',
                'employee_key' => 'manager',
                'handover' => 'Aina Binti Rahman',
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
                    ['label' => 'Submitted', 'by' => 'Lim Wei Jian', 'status' => 'ok', 'time' => '17 Nov 09:12', 'note' => 'Department manager leave routes to Boss only'],
                ],
            ],
            [
                'id' => 'REQ-2026-0141',
                'employee_key' => 'hr',
                'handover' => 'Aina Binti Rahman',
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
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'pending'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Siti Aminah Binti Osman', 'status' => 'ok', 'time' => '16 Nov 16:40', 'note' => 'HR Admin leave routes to own department manager'],
                ],
            ],
            [
                'id' => 'REQ-2026-0140',
                'employee_key' => 'boss',
                'handover' => 'Aina Binti Rahman',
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
                    ['label' => 'Submitted', 'by' => 'Mohd Faisal Bin Kamal', 'status' => 'ok', 'time' => '15 Nov 11:05', 'note' => 'Boss leave sent to HR Admin for finalisation'],
                ],
            ],
            [
                'id' => 'REQ-2026-0138',
                'employee_key' => 'intern',
                'handover' => 'Aina Binti Rahman',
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
                    ['name' => 'Substitute - Aina Binti Rahman', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'approved'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'approved'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Muhammad Arif Bin Kamal', 'status' => 'ok', 'time' => '02 Nov 10:00', 'note' => 'PH worked on 8 Nov'],
                    ['label' => 'Substitute assigned', 'by' => 'Muhammad Arif Bin Kamal', 'status' => 'ok', 'time' => '02 Nov 10:00', 'note' => 'Handover to Aina Binti Rahman'],
                    ['label' => 'Department Manager approved', 'by' => 'Lim Wei Jian', 'status' => 'ok', 'time' => '03 Nov 11:20', 'note' => 'RL granted 1:1'],
                    ['label' => 'HR Admin approved', 'by' => 'Siti Aminah Binti Osman', 'status' => 'ok', 'time' => '03 Nov 15:00', 'note' => 'Ledger debited 1 day'],
                ],
            ],
            [
                'id' => 'REQ-2026-0135',
                'employee_key' => 'staff',
                'handover' => 'Muhammad Arif Bin Kamal',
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
                    ['name' => 'Substitute - Muhammad Arif Bin Kamal', 'role' => 'staff', 'status' => 'approved'],
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'approved'],
                    ['name' => 'HR Admin', 'role' => 'hr_admin', 'status' => 'approved'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Binti Rahman', 'status' => 'ok', 'time' => '25 Sep 14:22', 'note' => '-'],
                    ['label' => 'Substitute assigned', 'by' => 'Aina Binti Rahman', 'status' => 'ok', 'time' => '25 Sep 14:22', 'note' => 'Handover to Muhammad Arif Bin Kamal'],
                    ['label' => 'Department Manager approved', 'by' => 'Lim Wei Jian', 'status' => 'ok', 'time' => '26 Sep 09:00', 'note' => 'Approved'],
                    ['label' => 'HR Admin approved', 'by' => 'Siti Aminah Binti Osman', 'status' => 'ok', 'time' => '26 Sep 15:30', 'note' => 'Ledger debited 3 days'],
                ],
            ],
            [
                'id' => 'REQ-2026-0132',
                'employee_key' => 'staff',
                'handover' => '-',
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
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'rejected'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Aina Binti Rahman', 'status' => 'ok', 'time' => '11 Jun 09:40', 'note' => '-'],
                    ['label' => 'Department Manager rejected', 'by' => 'Lim Wei Jian', 'status' => 'bad', 'time' => '12 Jun 11:20', 'note' => 'Insufficient coverage that week'],
                ],
            ],
            [
                'id' => 'REQ-2026-0130',
                'employee_key' => 'intern',
                'handover' => '-',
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
                    ['name' => 'Department Manager - Lim Wei Jian', 'role' => 'manager', 'status' => 'rejected'],
                ],
                'timeline' => [
                    ['label' => 'Submitted', 'by' => 'Muhammad Arif Bin Kamal', 'status' => 'ok', 'time' => '18 Sep 11:02', 'note' => '-'],
                    ['label' => 'Department Manager rejected', 'by' => 'Lim Wei Jian', 'status' => 'bad', 'time' => '18 Sep 13:40', 'note' => 'Insufficient coverage that week'],
                ],
            ],
        ];

        foreach ($requests as $request) {
            $owner = Employee::findOrFail($employeeIds[$request['employee_key']]);
            $handoverEmployee = $request['handover'] !== '-'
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
                'handover' => $request['handover'] === '-' ? '' : $request['handover'],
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
