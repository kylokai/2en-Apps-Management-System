<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Carbon\Carbon;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        try {
            $imports = DB::table('attendance_imports')
                ->orderByDesc('id')
                ->get()
                ->map(function ($imp) {
                    $imp->sheet_names = json_decode($imp->sheet_names, true) ?? [];
                    return $imp;
                });

            if ($imports->isEmpty()) {
                return response()->json([
                    'status' => 'success',
                    'imports' => [],
                    'active_import' => null,
                    'attend_logs' => [],
                    'sheets' => [],
                ]);
            }

            $activeId = $request->query('import_id') ?: $imports->first()->id;
            $activeImport = $imports->firstWhere('id', (int) $activeId) ?? $imports->first();

            $attendLogs = DB::table('attendance_logs')
                ->where('import_id', $activeImport->id)
                ->orderBy('id')
                ->get()
                ->map(function ($row) {
                    $row->days_data = json_decode($row->days_data, true) ?? [];
                    $row->summary_data = json_decode($row->summary_data, true) ?? [];
                    return $row;
                });

            $sheets = DB::table('attendance_sheets')
                ->where('import_id', $activeImport->id)
                ->orderBy('sheet_index')
                ->get()
                ->map(function ($s) {
                    $s->rows_data = json_decode($s->rows_data, true) ?? [];
                    return $s;
                });

            return response()->json([
                'status' => 'success',
                'imports' => $imports,
                'active_import' => $activeImport,
                'attend_logs' => $attendLogs,
                'sheets' => $sheets,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function loadBiometricSpreadsheet(string $filePath, string $ext): Spreadsheet
    {
        try {
            return IOFactory::load($filePath);
        } catch (\Throwable $e) {
            $rawContent = file_get_contents($filePath);

            if ($rawContent !== false && (stripos($rawContent, '<table') !== false || stripos($rawContent, '<html') !== false || stripos($rawContent, '<?xml') !== false)) {
                $cleanHtml = preg_replace('/<meta[^>]*>/i', '', $rawContent);
                $tempHtml = tempnam(sys_get_temp_dir(), 'att_html_') . '.html';
                file_put_contents($tempHtml, $cleanHtml);
                try {
                    $reader = IOFactory::createReader('Html');
                    $spreadsheet = $reader->load($tempHtml);
                    @unlink($tempHtml);
                    return $spreadsheet;
                } catch (\Throwable $htmlErr) {
                    @unlink($tempHtml);
                }
            }

            if ($ext === 'xls') {
                $tempIn = tempnam(sys_get_temp_dir(), 'biff5_') . '.xls';
                $tempOut = tempnam(sys_get_temp_dir(), 'conv_') . '.xlsx';
                copy($filePath, $tempIn);

                $psCmd = sprintf(
                    'powershell -NoProfile -NonInteractive -Command "$xl = New-Object -ComObject Excel.Application; $xl.Visible = $false; $xl.DisplayAlerts = $false; $wb = $xl.Workbooks.Open(\'%s\'); $wb.SaveAs(\'%s\', 51); $wb.Close($false); $xl.Quit()"',
                    str_replace("'", "''", $tempIn),
                    str_replace("'", "''", $tempOut)
                );
                @exec($psCmd);

                if (!file_exists($tempOut) || filesize($tempOut) === 0) {
                    $pyCmd = sprintf(
                        'python -c "import pandas as pd; xl=pd.ExcelFile(r\'%s\'); w=pd.ExcelWriter(r\'%s\', engine=\'openpyxl\'); [xl.parse(s, header=None).to_excel(w, sheet_name=s, index=False, header=False) for s in xl.sheet_names]; w.close()"',
                        $tempIn,
                        $tempOut
                    );
                    @exec($pyCmd);
                }

                @unlink($tempIn);

                if (file_exists($tempOut) && filesize($tempOut) > 0) {
                    $spreadsheet = IOFactory::load($tempOut);
                    @unlink($tempOut);
                    return $spreadsheet;
                }
            }

            throw new \RuntimeException(
                'Format fail .xls ini tidak dapat dibuka secara automatik. Sila Save As sebagai .xlsx di Excel dan muat naik semula.'
            );
        }
    }

    private function evaluateDayPunches(array $times, ?string $manualStatus = null, bool $isRevised = false, ?string $remark = null): array
    {
        $cleanTimes = array_values(array_unique(array_filter(array_map(function ($t) {
            $t = trim((string) $t);
            return preg_match('/^\d{1,2}:\d{2}/', $t) ? substr($t, 0, 5) : null;
        }, $times))));

        sort($cleanTimes);

        $inTime = $cleanTimes[0] ?? null;
        $outTime = count($cleanTimes) > 1 ? $cleanTimes[count($cleanTimes) - 1] : null;
        $shiftType = $manualStatus ?: 'OFF';
        $durationMinutes = 0;
        $otMinutes = 0;
        $lateMinutes = 0;
        $isLate = false;

        if ($inTime && !in_array($manualStatus, ['LEAVE', 'MC', 'EL', 'WFH', 'OFF'])) {
            try {
                $tIn = Carbon::createFromFormat('H:i', $inTime);
                $firstHour = (int) explode(':', $inTime)[0];
                if ($firstHour >= 6 && $firstHour < 18) {
                    $cutoff = Carbon::createFromFormat('H:i', '09:00');
                    if ($tIn->greaterThan($cutoff)) {
                        $lateMinutes = $cutoff->diffInMinutes($tIn);
                        $isLate = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($manualStatus && in_array($manualStatus, ['LEAVE', 'MC', 'EL', 'WFH', 'OFF'])) {
            $shiftType = $manualStatus;
            $isLate = false;
            $lateMinutes = 0;
        } elseif ($inTime && $outTime) {
            try {
                $t1 = Carbon::createFromFormat('H:i', $inTime);
                $t2 = Carbon::createFromFormat('H:i', $outTime);
                if ($t2->lessThan($t1)) {
                    $t2->addDay();
                }
                $durationMinutes = $t1->diffInMinutes($t2);
                $firstHour = (int) explode(':', $inTime)[0];

                if ($manualStatus) {
                    $shiftType = $manualStatus;
                } elseif ($durationMinutes > 540) {
                    $otMinutes = $durationMinutes - 540;
                    $shiftType = ($firstHour >= 18 || $firstHour < 6) ? 'B (12H)' : 'A (12H)';
                } else {
                    $shiftType = 'N (Normal)';
                }
            } catch (\Throwable $e) {
                $shiftType = 'LOGGED';
            }
        } elseif ($inTime && !$outTime) {
            $firstHour = (int) explode(':', $inTime)[0];
            $shiftType = $manualStatus ?: (($firstHour >= 18 || $firstHour < 6) ? 'B (Night)' : 'MISSING OUT');
        }

        return [
            'times' => $cleanTimes,
            'in' => $inTime,
            'out' => $outTime,
            'punch_count' => count($cleanTimes),
            'shift' => $shiftType,
            'minutes' => $durationMinutes,
            'ot_minutes' => $otMinutes,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'hours' => round($durationMinutes / 60, 2),
            'is_revised' => $isRevised,
            'remark' => $remark ?? '',
        ];
    }

    private function recalculateStaffSummary(array $days, array $existingSummary = []): array
    {
        $presentDays = 0;
        $totalMins = 0;
        $otMins = 0;
        $missingCount = 0;
        $lateDays = 0;
        $totalLateMins = 0;

        foreach ($days as $d) {
            if (!empty($d['in']) || in_array($d['shift'] ?? '', ['WFH'])) {
                $presentDays++;
            }
            if (($d['shift'] ?? '') === 'MISSING OUT') {
                $missingCount++;
            }
            if (!empty($d['is_late'])) {
                $lateDays++;
                $totalLateMins += (int) ($d['late_minutes'] ?? 0);
            }
            $totalMins += (int) ($d['minutes'] ?? 0);
            $otMins += (int) ($d['ot_minutes'] ?? 0);
        }

        $existingSummary['calc_present_days'] = $presentDays;
        $existingSummary['calc_missing_out'] = $missingCount;
        $existingSummary['calc_late_days'] = $lateDays;
        $existingSummary['calc_late_mins'] = $totalLateMins;
        $existingSummary['calc_total_hours'] = sprintf('%02d:%02d', intdiv($totalMins, 60), $totalMins % 60);
        $existingSummary['calc_ot_hours'] = sprintf('%02d:%02d', intdiv($otMins, 60), $otMins % 60);

        return $existingSummary;
    }

    public function importExcel(Request $request)
    {
        try {
            if (!$request->hasFile('file')) {
                return response()->json(['status' => 'error', 'message' => 'Tiada fail diterima oleh pelayan.'], 422);
            }

            $file = $request->file('file');
            $fileName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());
            $overwriteSamePeriod = filter_var($request->input('overwrite', true), FILTER_VALIDATE_BOOLEAN);

            if (!in_array($ext, ['xls', 'xlsx', 'csv'])) {
                return response()->json(['status' => 'error', 'message' => 'Format fail tidak disokong.'], 422);
            }

            $spreadsheet = $this->loadBiometricSpreadsheet($file->getPathname(), $ext);
            $sheetNames = $spreadsheet->getSheetNames();
            $periodLabel = '';
            $allSheetsPayload = [];
            $summaryMap = [];
            $parsedLogs = [];

            $employeeDeptMap = DB::table('employees')
                ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                ->select('employees.full_name', 'departments.name as dept_name')
                ->get();

            foreach ($sheetNames as $index => $sheetName) {
                $worksheet = $spreadsheet->getSheet($index);
                $rawRows = $worksheet->toArray(null, true, true, false);

                $cleanedRows = [];
                foreach ($rawRows as $rVals) {
                    $hasContent = false;
                    foreach ($rVals as $cell) {
                        if ($cell !== null && trim((string) $cell) !== '') {
                            $hasContent = true;
                            break;
                        }
                    }
                    if ($hasContent) {
                        $cleanedRows[] = array_map(fn($v) => $v === null ? '' : trim((string) $v), $rVals);
                    }
                }

                $allSheetsPayload[] = [
                    'sheet_index' => $index,
                    'sheet_name' => $sheetName,
                    'rows_data' => $cleanedRows,
                ];

                if ($index === 0 || stripos($sheetName, 'summary') !== false) {
                    foreach ($rawRows as $rIdx => $row) {
                        if (isset($row[0]) && stripos((string) $row[0], 'Date') !== false && !empty($row[1])) {
                            $periodLabel = trim((string) $row[1]);
                        }
                        if ($rIdx >= 4 && !empty($row[0]) && is_numeric($row[0])) {
                            $staffId = trim((string) $row[0]);
                            $summaryMap[$staffId] = [
                                'std_hours' => $row[3] ?? '210:00',
                                'actual_hours' => $row[4] ?? '00:00',
                                'attend_ratio' => $row[11] ?? '30/0',
                            ];
                        }
                    }
                }

                if ($index === 1 || stripos($sheetName, 'log') !== false) {
                    $totalRows = count($rawRows);
                    for ($r = 0; $r < $totalRows; $r++) {
                        $row = $rawRows[$r];
                        $col0 = isset($row[0]) ? trim((string) $row[0]) : '';

                        if (stripos($col0, 'ID') === 0 && str_contains($col0, ':')) {
                            $deviceId = trim((string) ($row[2] ?? ''));
                            $staffName = trim((string) ($row[9] ?? ''));
                            $rawDept = trim((string) ($row[17] ?? ''));

                            $assignedDept = 'IT';
                            if (stripos($rawDept, 'hr') !== false || stripos($staffName, 'hr') !== false) {
                                $assignedDept = 'HR';
                            } else {
                                foreach ($employeeDeptMap as $emp) {
                                    if ($staffName !== '' && stripos($emp->full_name, $staffName) !== false && !empty($emp->dept_name)) {
                                        $assignedDept = stripos($emp->dept_name, 'human') !== false || stripos($emp->dept_name, 'hr') !== false ? 'HR' : 'IT';
                                        break;
                                    }
                                }
                            }

                            $dayHeaderRow = ($r > 0) ? $rawRows[$r - 1] : [];
                            $punchRow = ($r + 1 < $totalRows) ? $rawRows[$r + 1] : [];
                            $nextCol0 = isset($punchRow[0]) ? trim((string) $punchRow[0]) : '';
                            $hasPunches = ($nextCol0 !== '1');

                            $days = [];
                            for ($c = 0; $c < 31; $c++) {
                                $dayNum = isset($dayHeaderRow[$c]) && is_numeric($dayHeaderRow[$c])
                                    ? (int) $dayHeaderRow[$c]
                                    : ($c + 1);

                                if ($dayNum < 1 || $dayNum > 31) {
                                    continue;
                                }

                                $rawCell = ($hasPunches && isset($punchRow[$c])) ? trim((string) $punchRow[$c]) : '';
                                $times = preg_split('/\r\n|\r|\n|\s+/', $rawCell) ?: [];

                                $eval = $this->evaluateDayPunches($times);
                                $eval['day'] = $dayNum;
                                $eval['raw'] = $rawCell;
                                $days[] = $eval;
                            }

                            $baseSummary = $this->recalculateStaffSummary($days, $summaryMap[$deviceId] ?? []);

                            $parsedLogs[] = [
                                'device_user_id' => $deviceId,
                                'staff_name' => $staffName,
                                'department' => $assignedDept,
                                'days_data' => $days,
                                'summary_data' => $baseSummary,
                            ];
                        }
                    }
                }
            }

            $finalPeriod = $periodLabel ?: 'Imported Sheet';

            DB::beginTransaction();

            $existingImport = $overwriteSamePeriod
                ? DB::table('attendance_imports')->where('period_label', $finalPeriod)->orderByDesc('id')->first()
                : null;

            $isOverwritten = false;

            if ($existingImport) {
                $isOverwritten = true;
                $importId = $existingImport->id;
                $oldLogs = DB::table('attendance_logs')->where('import_id', $importId)->get()->keyBy('device_user_id');

                DB::table('attendance_imports')->where('id', $importId)->update([
                    'file_name' => $fileName,
                    'total_staff' => count($parsedLogs),
                    'sheet_names' => json_encode($sheetNames),
                    'updated_at' => now(),
                ]);

                DB::table('attendance_logs')->where('import_id', $importId)->delete();
                DB::table('attendance_sheets')->where('import_id', $importId)->delete();

                foreach ($parsedLogs as $log) {
                    $prevStaff = $oldLogs->get($log['device_user_id']);
                    $finalDept = $prevStaff ? $prevStaff->department : $log['department'];
                    $mergedDays = $log['days_data'];

                    if ($prevStaff) {
                        $prevDays = collect(json_decode($prevStaff->days_data, true) ?? [])->keyBy('day');
                        foreach ($mergedDays as &$newDay) {
                            $oldDay = $prevDays->get($newDay['day']);
                            if ($oldDay && !empty($oldDay['is_revised'])) {
                                $newDay = $oldDay;
                            }
                        }
                        unset($newDay);
                    }

                    $finalSummary = $this->recalculateStaffSummary($mergedDays, $log['summary_data']);

                    DB::table('attendance_logs')->insert([
                        'import_id' => $importId,
                        'device_user_id' => $log['device_user_id'],
                        'staff_name' => $log['staff_name'],
                        'department' => $finalDept,
                        'days_data' => json_encode($mergedDays),
                        'summary_data' => json_encode($finalSummary),
                        'created_at' => now(),
                    ]);
                }
            } else {
                $importId = DB::table('attendance_imports')->insertGetId([
                    'file_name' => $fileName,
                    'period_label' => $finalPeriod,
                    'total_staff' => count($parsedLogs),
                    'sheet_names' => json_encode($sheetNames),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($parsedLogs as $log) {
                    DB::table('attendance_logs')->insert([
                        'import_id' => $importId,
                        'device_user_id' => $log['device_user_id'],
                        'staff_name' => $log['staff_name'],
                        'department' => $log['department'],
                        'days_data' => json_encode($log['days_data']),
                        'summary_data' => json_encode($log['summary_data']),
                        'created_at' => now(),
                    ]);
                }
            }

            foreach ($allSheetsPayload as $sItem) {
                DB::table('attendance_sheets')->insert([
                    'import_id' => $importId,
                    'sheet_index' => $sItem['sheet_index'],
                    'sheet_name' => $sItem['sheet_name'],
                    'rows_data' => json_encode($sItem['rows_data']),
                    'created_at' => now(),
                ]);
            }

            DB::commit();

            $msg = $isOverwritten
                ? "Data tempoh ({$finalPeriod}) telah dikemas kini (Overwrite) dan semakan manual HR sedia ada dikekalkan!"
                : "Fail Excel ({$finalPeriod}) berjaya diimport! Rekod HQ telah ditapis kepada Earliest In & Last Out.";

            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'import_id' => $importId,
            ]);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function reviseLog(Request $request, $logId)
    {
        try {
            $log = DB::table('attendance_logs')->where('id', $logId)->first();
            if (!$log) {
                return response()->json(['status' => 'error', 'message' => 'Rekod staf tidak ditemui.'], 404);
            }

            $department = $request->input('department', $log->department);
            if (!in_array($department, ['IT', 'HR'])) {
                $department = 'IT';
            }

            $daysData = json_decode($log->days_data, true) ?? [];
            $summaryData = json_decode($log->summary_data, true) ?? [];

            if ($request->has('day')) {
                $targetDay = (int) $request->input('day');
                $clockIn = trim((string) $request->input('clock_in', ''));
                $clockOut = trim((string) $request->input('clock_out', ''));
                $manualStatus = trim((string) $request->input('status', ''));
                $remark = trim((string) $request->input('remark', ''));

                foreach ($daysData as &$d) {
                    if ((int) $d['day'] === $targetDay) {
                        $newTimes = [];
                        if ($clockIn !== '') {
                            $newTimes[] = $clockIn;
                        }
                        if ($clockOut !== '') {
                            $newTimes[] = $clockOut;
                        }

                        $eval = $this->evaluateDayPunches(
                            $newTimes,
                            $manualStatus !== '' ? $manualStatus : null,
                            true,
                            $remark
                        );
                        $eval['day'] = $targetDay;
                        $eval['raw'] = $d['raw'] ?? '';
                        $d = $eval;
                        break;
                    }
                }
                unset($d);
            }

            $updatedSummary = $this->recalculateStaffSummary($daysData, $summaryData);

            DB::table('attendance_logs')
                ->where('id', $logId)
                ->update([
                    'department' => $department,
                    'days_data' => json_encode($daysData),
                    'summary_data' => json_encode($updatedSummary),
                ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Semakan manual berjaya disimpan.',
                'days_data' => $daysData,
                'summary_data' => $updatedSummary,
                'department' => $department,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function destroy($id)
    {
        DB::table('attendance_imports')->where('id', $id)->delete();
        return response()->json(['status' => 'success']);
    }
}