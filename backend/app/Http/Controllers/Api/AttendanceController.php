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

    private function formatDurationLabel(int $mins): string
    {
        if ($mins <= 0) {
            return '0j 00m';
        }
        return sprintf('%dj %02dm', intdiv($mins, 60), $mins % 60);
    }

    private function getScheduledMinutesForShift(string $shiftType): int
    {
        $upper = strtoupper(trim($shiftType));
        if ($upper === 'OT') {
            return 0;
        }
        if (str_starts_with($upper, 'A') || str_starts_with($upper, 'B')) {
            return 720;
        }
        return 540;
    }

    private function evaluateLateness(string $inTime, string $shiftType, bool $otEligible): array
    {
        $upperShift = strtoupper(trim($shiftType));
        $ignoredShifts = ['OT', 'C', 'OFF', 'AL', 'EL', 'MC', 'MIA', 'WFA', 'WFH', 'LEAVE'];

        if (in_array($upperShift, $ignoredShifts)) {
            return ['is_late' => false, 'late_minutes' => 0];
        }

        try {
            [$h, $m] = array_map('intval', explode(':', substr($inTime, 0, 5)));
            $actualMinutes = ($h * 60) + $m;

            $isNightShift = (str_starts_with($upperShift, 'B') && !str_starts_with($upperShift, 'BA'))
                || ($otEligible && ($h >= 18 || $h < 6));

            if ($isNightShift) {
                $cutoffMinutes = 21 * 60; // 21:00
                if ($h < 6) {
                    $actualMinutes += 1440;
                }
            } else {
                $cutoffMinutes = 9 * 60; // 09:00
            }

            if ($actualMinutes > $cutoffMinutes) {
                return [
                    'is_late' => true,
                    'late_minutes' => $actualMinutes - $cutoffMinutes,
                ];
            }
        } catch (\Throwable $e) {
            return ['is_late' => false, 'late_minutes' => 0];
        }

        return ['is_late' => false, 'late_minutes' => 0];
    }

    private function evaluateDayPunches(array $times, ?string $manualStatus = null, bool $isRevised = false, ?string $remark = null, bool $otEligible = false): array
    {
        $cleanTimes = array_values(array_unique(array_filter(array_map(function ($t) {
            $t = trim((string) $t);
            return preg_match('/^\d{1,2}:\d{2}/', $t) ? substr($t, 0, 5) : null;
        }, $times))));

        sort($cleanTimes);

        $inTime = $cleanTimes[0] ?? null;
        $outTime = count($cleanTimes) > 1 ? $cleanTimes[count($cleanTimes) - 1] : null;
        $nonWorkingCodes = ['LEAVE', 'AL', 'MC', 'EL', 'WFH', 'WFA', 'CLIENTSITE', 'HQ OFFICE', 'BPH SITE', 'SPRM SITE', 'JPS OFFICE', 'OFF', 'C', 'MIA'];

        $shiftType = $manualStatus ?: 'C';
        $durationMinutes = 0;
        $otMinutes = 0;
        $lateMinutes = 0;
        $isLate = false;

        if ($manualStatus && in_array(strtoupper(trim($manualStatus)), $nonWorkingCodes)) {
            $shiftType = trim($manualStatus);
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
                } elseif ($otEligible && ($firstHour >= 18 || $firstHour < 6)) {
                    $shiftType = 'B (2100-0900)';
                } elseif ($otEligible && $durationMinutes >= 660) {
                    $shiftType = 'A (0900-2100)';
                } else {
                    $shiftType = 'N (0900-1800)';
                }

                $lateness = $this->evaluateLateness($inTime, $shiftType, $otEligible);
                $isLate = $lateness['is_late'];
                $lateMinutes = $lateness['late_minutes'];

                if ($otEligible) {
                    $schedMins = $this->getScheduledMinutesForShift($shiftType);
                    if ($durationMinutes > $schedMins) {
                        $otMinutes = $durationMinutes - $schedMins;
                    }
                }
            } catch (\Throwable $e) {
                $shiftType = 'LOGGED';
            }
        } elseif ($inTime && !$outTime) {
            $firstHour = (int) explode(':', $inTime)[0];
            $shiftType = $manualStatus ?: (($otEligible && ($firstHour >= 18 || $firstHour < 6)) ? 'B (2100-0900)' : 'MISSING OUT');

            $lateness = $this->evaluateLateness($inTime, $shiftType, $otEligible);
            $isLate = $lateness['is_late'];
            $lateMinutes = $lateness['late_minutes'];
        } elseif ($manualStatus) {
            $shiftType = $manualStatus;
        }

        return [
            'times' => $cleanTimes,
            'in' => $inTime,
            'out' => $outTime,
            'punch_count' => count($cleanTimes),
            'shift' => $shiftType,
            'minutes' => $durationMinutes,
            'ot_minutes' => $otMinutes,
            'ot_label' => $otMinutes > 0 ? $this->formatDurationLabel($otMinutes) : '',
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'hours' => round($durationMinutes / 60, 2),
            'is_revised' => $isRevised,
            'remark' => $remark ?? '',
        ];
    }

    private function recalculateStaffSummary(array &$days, array $existingSummary = [], ?bool $forceOtEligible = null): array
    {
        $otEligible = $forceOtEligible !== null
            ? $forceOtEligible
            : (bool) ($existingSummary['ot_eligible'] ?? false);

        $nonWorkingCodes = ['LEAVE', 'AL', 'MC', 'EL', 'WFH', 'WFA', 'CLIENTSITE', 'HQ OFFICE', 'BPH SITE', 'SPRM SITE', 'JPS OFFICE', 'OFF', 'C', 'MIA'];
        $remoteOrSitePresentCodes = ['WFH', 'WFA', 'CLIENTSITE', 'HQ OFFICE', 'BPH SITE', 'SPRM SITE', 'JPS OFFICE'];
        $presentDays = 0;
        $totalMins = 0;
        $otMins = 0;
        $otDays = 0;
        $missingCount = 0;
        $lateDays = 0;
        $totalLateMins = 0;

        foreach ($days as &$d) {
            $dur = (int) ($d['minutes'] ?? 0);
            $shiftCode = strtoupper(trim((string) ($d['shift'] ?? '')));

            if (!empty($d['in']) && !in_array($shiftCode, $nonWorkingCodes)) {
                $lateness = $this->evaluateLateness($d['in'], $d['shift'] ?? '', $otEligible);
                $d['is_late'] = $lateness['is_late'];
                $d['late_minutes'] = $lateness['late_minutes'];
            }

            if ($otEligible && $dur > 0 && !in_array($shiftCode, $nonWorkingCodes)) {
                $schedMins = $this->getScheduledMinutesForShift($shiftCode);
                if ($dur > $schedMins) {
                    $d['ot_minutes'] = $dur - $schedMins;
                    $d['ot_label'] = $this->formatDurationLabel($d['ot_minutes']);
                } else {
                    $d['ot_minutes'] = 0;
                    $d['ot_label'] = '';
                }
            } else {
                $d['ot_minutes'] = 0;
                $d['ot_label'] = '';
            }

            if (!empty($d['in']) || in_array($shiftCode, $remoteOrSitePresentCodes)) {
                $presentDays++;
            }
            if ($shiftCode === 'MISSING OUT') {
                $missingCount++;
            }
            if (!empty($d['is_late'])) {
                $lateDays++;
                $totalLateMins += (int) ($d['late_minutes'] ?? 0);
            }
            if (($d['ot_minutes'] ?? 0) > 0) {
                $otDays++;
                $otMins += (int) $d['ot_minutes'];
            }
            $totalMins += $dur;
        }
        unset($d);

        $existingSummary['ot_eligible'] = $otEligible;
        $existingSummary['calc_present_days'] = $presentDays;
        $existingSummary['calc_missing_out'] = $missingCount;
        $existingSummary['calc_late_days'] = $lateDays;
        $existingSummary['calc_late_mins'] = $totalLateMins;
        $existingSummary['calc_ot_days'] = $otDays;
        $existingSummary['calc_ot_mins'] = $otMins;
        $existingSummary['calc_total_hours'] = sprintf('%02d:%02d', intdiv($totalMins, 60), $totalMins % 60);
        $existingSummary['calc_ot_hours'] = $this->formatDurationLabel($otMins);

        return $existingSummary;
    }

    private function normalizeStaffKey(string $staffName, string $deviceId): string
    {
        $cleanName = strtoupper(preg_replace('/\s+/', ' ', trim($staffName)));
        return $cleanName !== '' ? 'NAME:' . $cleanName : 'ID:' . trim($deviceId);
    }

    private function matchHqMandatoryStaff(string $rawName): ?string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9\s]/', ' ', trim($rawName)));
        $clean = preg_replace('/\s+/', ' ', trim($clean));
        if ($clean === '') {
            return null;
        }

        $hqDirectory = [
            'KHAIRULANAM' => ['KHAIRULANAM', 'KHAIRUL ANAM', 'ANAM'],
            'MURSALINA'   => ['MURSALINA', 'ALIN'],
            'ATIKAH'      => ['ATIKAH', 'EKAH'],
            'SHAFIQAH'    => ['SHAFIQAH', 'SYAFIQAH'],
            'NADHIRAH'    => ['NADHIRAH', 'NADIRAH'],
            'ATHIRAH'     => ['ATHIRAH', 'ATIRAH'],
            'ALIYAH'      => ['ALIYAH', 'ALIAH'],
            'HAPISAH'     => ['HAPISAH', 'HAFISAH'],
            'ALEESA'      => ['ALEESA', 'ALISA'],
            'SUFREE'      => ['SUFREE', 'SUFRI'],
            'ASYURA'      => ['ASYURA', 'ASHURA'],
            'AIEZAT'      => ['AIEZAT', 'AIZAT'],
            'SYAFIQ'      => ['SYAFIQ', 'SHAFIQ'],
            'ADLINA'      => ['ADLINA'],
            'SABRINA'     => ['SABRINA'],
            'NABILA'      => ['NABILA', 'NABILAH'],
            'HAMZAH'      => ['HAMZAH'],
            'SYAMIL'      => ['SYAMIL', 'SHAMIL'],
            'VICKY'       => ['VICKY'],
            'AIZUL'       => ['AIZUL'],
            'INTAN'       => ['INTAN'],
            'HAZIM'       => ['HAZIM'],
            'IMAN'        => ['IMAN'],
            'ILYA'        => ['ILYA'],
            'ANA'         => ['ANA'],
        ];

        $tokens = explode(' ', $clean);

        foreach ($hqDirectory as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (str_contains($alias, ' ')) {
                    $pattern = '/\b' . preg_quote($alias, '/') . '\b/';
                    if (preg_match($pattern, $clean)) {
                        return $canonical;
                    }
                } else {
                    if (in_array($alias, $tokens, true)) {
                        return $canonical;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Semak padanan nama tepat atau perkataan penuh (tanpa str_contains).
     * Mengelakkan kes salah padan seperti AIN -> ZAINI atau AMIN -> AMINAH.
     */
    private function isAccurateNameMatch(string $rawName, string $fullName): bool
    {
        $rawClean = strtoupper(preg_replace('/\s+/', ' ', trim($rawName)));
        $fullClean = strtoupper(preg_replace('/\s+/', ' ', trim($fullName)));

        if ($rawClean === '' || $fullClean === '') {
            return false;
        }

        // 1. Padanan tepat 100%
        if ($rawClean === $fullClean) {
            return true;
        }

        // Abaikan nama terlalu pendek (< 3 huruf seperti "A", "B", "H", "I") untuk padanan perkataan
        if (strlen($rawClean) < 3) {
            return false;
        }

        // 2. Padanan perkataan penuh menggunakan word boundary (\b)
        $patternRawInFull = '/\b' . preg_quote($rawClean, '/') . '\b/';
        $patternFullInRaw = '/\b' . preg_quote($fullClean, '/') . '\b/';

        return (bool) (preg_match($patternRawInFull, $fullClean) || preg_match($patternFullInRaw, $rawClean));
    }

    /**
     * Ekstrak rekod pekerja secara seragam daripada kedua-dua format fail:
     * 1) Format HQ (AttendanceRecord: jadual melintang Employee ID | Card No. | Name | Department | YYYY/MM/DD...)
     * 2) Format JPS/Standard (blok menegak ID: ... Name: ... dan baris masa di bawahnya)
     */
    private function extractStaffRecordsFromSheet(array $rawRows, string $sheetName): array
    {
        $records = [];
        $periodLabel = '';
        $totalRows = count($rawRows);

        // KES A: Format Jadual Melintang HQ
        $headerRowIdx = -1;
        $idCol = 0;
        $nameCol = 2;
        $deptCol = 3;
        $dateCols = [];
        $firstDateStr = '';
        $lastDateStr = '';

        for ($r = 0; $r < min(15, $totalRows); $r++) {
            $row = $rawRows[$r];
            $foundEmpId = false;
            $foundName = false;
            foreach ($row as $cIdx => $val) {
                $v = trim((string) $val);
                if (strcasecmp($v, 'Employee ID') === 0) {
                    $idCol = $cIdx;
                    $foundEmpId = true;
                } elseif (strcasecmp($v, 'Name') === 0) {
                    $nameCol = $cIdx;
                    $foundName = true;
                } elseif (strcasecmp($v, 'Department') === 0) {
                    $deptCol = $cIdx;
                } elseif (preg_match('/^(\d{4}[\/\-]\d{2}[\/\-](\d{1,2}))/', $v, $m)) {
                    $dateCols[$cIdx] = (int) $m[2];
                    if ($firstDateStr === '') {
                        $firstDateStr = $m[1];
                    }
                    $lastDateStr = $m[1];
                }
            }

            if ($foundEmpId && $foundName && !empty($dateCols)) {
                $headerRowIdx = $r;
                if ($firstDateStr !== '' && $lastDateStr !== '') {
                    $periodLabel = "{$firstDateStr} ~ {$lastDateStr}";
                }
                break;
            }
        }

        if ($headerRowIdx >= 0) {
            for ($r = $headerRowIdx + 1; $r < $totalRows; $r++) {
                $row = $rawRows[$r];
                $deviceId = trim((string) ($row[$idCol] ?? ''));
                $staffName = trim((string) ($row[$nameCol] ?? ''));
                $rawDept = trim((string) ($row[$deptCol] ?? ''));

                if ($deviceId === '' && $staffName === '') {
                    continue;
                }
                if ($staffName === '' && !is_numeric($deviceId)) {
                    continue;
                }

                $dayTimes = array_fill(1, 31, []);
                $dayRaws = array_fill(1, 31, []);

                foreach ($dateCols as $cIdx => $dayNum) {
                    if ($dayNum < 1 || $dayNum > 31) {
                        continue;
                    }
                    $cellVal = isset($row[$cIdx]) ? trim((string) $row[$cIdx]) : '';
                    if ($cellVal !== '') {
                        if (preg_match_all('/\b(\d{1,2}:\d{2})\b/', $cellVal, $matches)) {
                            $dayTimes[$dayNum] = array_merge($dayTimes[$dayNum], $matches[1]);
                            $dayRaws[$dayNum][] = implode(' ', $matches[1]);
                        }
                    }
                }

                $records[] = [
                    'device_id' => $deviceId,
                    'staff_name' => $staffName,
                    'raw_dept' => $rawDept,
                    'day_times' => $dayTimes,
                    'day_raws' => $dayRaws,
                ];
            }

            return [
                'period_label' => $periodLabel,
                'records' => $records,
            ];
        }

        // KES B: Format Biometrik Menegak JPS/Standard
        for ($r = 0; $r < $totalRows; $r++) {
            $row = $rawRows[$r];
            if (isset($row[0]) && stripos((string) $row[0], 'Date') !== false && !empty($row[1]) && $periodLabel === '') {
                $periodLabel = trim((string) $row[1]);
            }

            $col0 = isset($row[0]) ? trim((string) $row[0]) : '';
            if (stripos($col0, 'ID') === 0 && str_contains($col0, ':')) {
                $deviceId = trim((string) ($row[2] ?? ''));
                $staffName = trim((string) ($row[9] ?? ''));
                $rawDept = trim((string) ($row[17] ?? ''));

                if ($staffName === '') {
                    foreach ($row as $idx => $val) {
                        $cell = trim((string) $val);
                        if (stripos($cell, 'Name') === 0 && str_contains($cell, ':')) {
                            for ($k = $idx + 1; $k < count($row); $k++) {
                                $candidate = trim((string) $row[$k]);
                                if ($candidate !== '' && !str_contains($candidate, ':')) {
                                    $staffName = $candidate;
                                    break 2;
                                }
                            }
                        }
                    }
                }

                $dayTimes = array_fill(1, 31, []);
                $dayRaws = array_fill(1, 31, []);
                $dayHeaderRow = ($r > 0) ? $rawRows[$r - 1] : [];
                $punchRow = ($r + 1 < $totalRows) ? $rawRows[$r + 1] : [];
                $nextCol0 = isset($punchRow[0]) ? trim((string) $punchRow[0]) : '';
                $hasPunches = ($nextCol0 !== '1');

                for ($c = 0; $c < 31; $c++) {
                    $dayNum = isset($dayHeaderRow[$c]) && is_numeric($dayHeaderRow[$c])
                        ? (int) $dayHeaderRow[$c]
                        : ($c + 1);

                    if ($dayNum < 1 || $dayNum > 31) {
                        continue;
                    }

                    $rawCell = ($hasPunches && isset($punchRow[$c])) ? trim((string) $punchRow[$c]) : '';
                    if ($rawCell !== '') {
                        $times = preg_split('/\r\n|\r|\n|\s+/', $rawCell) ?: [];
                        $dayTimes[$dayNum] = array_merge($dayTimes[$dayNum], $times);
                        $dayRaws[$dayNum][] = $rawCell;
                    }
                }

                $records[] = [
                    'device_id' => $deviceId,
                    'staff_name' => $staffName,
                    'raw_dept' => $rawDept,
                    'day_times' => $dayTimes,
                    'day_raws' => $dayRaws,
                ];
            }
        }

        return [
            'period_label' => $periodLabel,
            'records' => $records,
        ];
    }

    public function previewFiles(Request $request)
    {
        try {
            $uploadedFiles = $request->file('files') ?: ($request->hasFile('file') ? [$request->file('file')] : []);
            if (empty($uploadedFiles)) {
                return response()->json(['status' => 'error', 'message' => 'Tiada fail dipilih.'], 422);
            }

            $detectedEntries = [];
            $periodLabel = '';

            foreach ($uploadedFiles as $file) {
                $fileName = $file->getClientOriginalName();
                $ext = strtolower($file->getClientOriginalExtension());
                if (!in_array($ext, ['xls', 'xlsx', 'csv'])) {
                    continue;
                }

                $spreadsheet = $this->loadBiometricSpreadsheet($file->getPathname(), $ext);
                $sheetNames = $spreadsheet->getSheetNames();

                foreach ($sheetNames as $index => $sheetName) {
                    $worksheet = $spreadsheet->getSheet($index);
                    $rawRows = $worksheet->toArray(null, true, true, false);
                    $extracted = $this->extractStaffRecordsFromSheet($rawRows, $sheetName);

                    if ($periodLabel === '' && $extracted['period_label'] !== '') {
                        $periodLabel = $extracted['period_label'];
                    }

                    foreach ($extracted['records'] as $rec) {
                        $deviceId = $rec['device_id'];
                        $staffName = $rec['staff_name'];
                        $rawDept = $rec['raw_dept'];
                        $hqMatched = $this->matchHqMandatoryStaff($staffName);

                        $rawKey = $this->normalizeStaffKey($staffName, $deviceId);

                        // Kira hari aktif (hari yang ada sekurang-kurangnya 1 masa sah)
                        $activeDayNums = [];
                        foreach ($rec['day_times'] ?? [] as $dNum => $timesList) {
                            foreach ($timesList as $tVal) {
                                if (preg_match('/^\d{1,2}:\d{2}/', trim((string) $tVal))) {
                                    $activeDayNums[$dNum] = true;
                                    break;
                                }
                            }
                        }

                        // Kesan jika baris itu kemungkinan "noise" (tiada huruf langsung)
                        $isNoise = ($staffName === '' || !preg_match('/[a-zA-Z]/', $staffName));

                        if (!isset($detectedEntries[$rawKey])) {
                            $detectedEntries[$rawKey] = [
                                'raw_key' => $rawKey,
                                'raw_name' => $staffName ?: "ID #{$deviceId}",
                                'device_ids' => $deviceId !== '' ? [$deviceId] : [],
                                'sources' => [$fileName],
                                'raw_dept' => $rawDept,
                                'hq_matched' => $hqMatched,
                                'active_day_map' => $activeDayNums,
                                'is_registered' => false,
                                'is_noise' => $isNoise,
                                'include' => !$isNoise,
                            ];
                        } else {
                            if ($deviceId !== '' && !in_array($deviceId, $detectedEntries[$rawKey]['device_ids'])) {
                                $detectedEntries[$rawKey]['device_ids'][] = $deviceId;
                            }
                            if (!in_array($fileName, $detectedEntries[$rawKey]['sources'])) {
                                $detectedEntries[$rawKey]['sources'][] = $fileName;
                            }
                            $detectedEntries[$rawKey]['active_day_map'] = $detectedEntries[$rawKey]['active_day_map'] + $activeDayNums;
                        }
                    }
                }
            }

            $employees = DB::table('employees')->select('full_name')->get();
            $entriesList = array_values($detectedEntries);

            foreach ($entriesList as &$entry) {
                $upperRaw = strtoupper(trim($entry['raw_name']));
                $suggested = $entry['hq_matched'] ?: $upperRaw;
                $isRegistered = false;

                foreach ($employees as $emp) {
                    $empUpper = strtoupper(trim($emp->full_name));
                    if ($this->isAccurateNameMatch($upperRaw, $empUpper)) {
                        $suggested = $empUpper;
                        $isRegistered = true;
                        break;
                    }
                }

                $entry['target_name'] = $suggested;
                $entry['is_registered'] = $isRegistered;
                $entry['active_days'] = count($entry['active_day_map']);
                unset($entry['active_day_map']);
            }
            unset($entry);

            // Susun: Staf berdaftar di paling atas, diikuti yang ada log, kemudian nama mengikut abjad
            usort($entriesList, function ($a, $b) {
                if ($a['is_registered'] !== $b['is_registered']) {
                    return $b['is_registered'] <=> $a['is_registered'];
                }
                $aHasLog = $a['active_days'] > 0 ? 0 : 1;
                $bHasLog = $b['active_days'] > 0 ? 0 : 1;
                if ($aHasLog !== $bHasLog) {
                    return $aHasLog <=> $bHasLog;
                }
                return strcmp($a['target_name'], $b['target_name']);
            });

            return response()->json([
                'status' => 'success',
                'period_label' => $periodLabel,
                'entries' => $entriesList,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    public function importExcel(Request $request)
    {
        try {
            $uploadedFiles = [];
            if ($request->hasFile('files')) {
                $uploadedFiles = $request->file('files');
            } elseif ($request->hasFile('file')) {
                $uploadedFiles = [$request->file('file')];
            }

            if (empty($uploadedFiles)) {
                return response()->json(['status' => 'error', 'message' => 'Tiada fail diterima oleh pelayan.'], 422);
            }

            $overwriteSamePeriod = filter_var($request->input('overwrite', true), FILTER_VALIDATE_BOOLEAN);
            $hqOnly = filter_var($request->input('hq_only', false), FILTER_VALIDATE_BOOLEAN);
            $customLabel = trim((string) $request->input('custom_label', ''));
            $nameMapRaw = $request->input('name_map', '{}');
            $nameMap = is_string($nameMapRaw) ? (json_decode($nameMapRaw, true) ?? []) : (is_array($nameMapRaw) ? $nameMapRaw : []);
            $excludedKeysRaw = $request->input('excluded_keys', '[]');
            $excludedKeys = is_string($excludedKeysRaw) ? (json_decode($excludedKeysRaw, true) ?? []) : (is_array($excludedKeysRaw) ? $excludedKeysRaw : []);

            $employeeDeptMap = DB::table('employees')
                ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
                ->select('employees.full_name', 'departments.name as dept_name')
                ->get();

            $periodLabel = '';
            $allSheetNames = [];
            $allSheetsPayload = [];
            $summaryMap = [];
            $aggregatedStaff = [];
            $fileNamesList = [];

            foreach ($uploadedFiles as $file) {
                $fileName = $file->getClientOriginalName();
                $ext = strtolower($file->getClientOriginalExtension());

                if (!in_array($ext, ['xls', 'xlsx', 'csv'])) {
                    return response()->json(['status' => 'error', 'message' => "Format fail ({$fileName}) tidak disokong."], 422);
                }

                $fileNamesList[] = $fileName;
                $isOps24hFile = !$hqOnly && (bool) preg_match('/\b(jps|jpn|ifos|ops|shift|24h)\b/i', $fileName . ' ' . $customLabel);

                $spreadsheet = $this->loadBiometricSpreadsheet($file->getPathname(), $ext);
                $sheetNames = $spreadsheet->getSheetNames();

                foreach ($sheetNames as $index => $sheetName) {
                    $allSheetNames[] = count($uploadedFiles) > 1 ? "[{$fileName}] {$sheetName}" : $sheetName;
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
                        'sheet_index' => count($allSheetsPayload),
                        'sheet_name' => count($uploadedFiles) > 1 ? "[{$fileName}] {$sheetName}" : $sheetName,
                        'rows_data' => $cleanedRows,
                    ];

                    if ($index === 0 || stripos($sheetName, 'summary') !== false) {
                        foreach ($rawRows as $rIdx => $row) {
                            if ($rIdx >= 4 && !empty($row[0]) && is_numeric($row[0]) && count($row) <= 16) {
                                $staffId = trim((string) $row[0]);
                                $summaryMap[$staffId] = [
                                    'std_hours' => $row[3] ?? '210:00',
                                    'actual_hours' => $row[4] ?? '00:00',
                                    'attend_ratio' => $row[11] ?? '30/0',
                                ];
                            }
                        }
                    }

                    $extracted = $this->extractStaffRecordsFromSheet($rawRows, $sheetName);
                    if ($periodLabel === '' && $extracted['period_label'] !== '') {
                        $periodLabel = $extracted['period_label'];
                    }

                    foreach ($extracted['records'] as $rec) {
                        $deviceId = $rec['device_id'];
                        $rawStaffName = $rec['staff_name'];
                        $rawDept = $rec['raw_dept'];

                        $rawKey = $this->normalizeStaffKey($rawStaffName, $deviceId);
                        if (in_array($rawKey, $excludedKeys, true)) {
                            continue;
                        }

                        $hqMatched = $this->matchHqMandatoryStaff($rawStaffName);
                        if ($hqOnly && $hqMatched === null && empty($nameMap[$rawKey])) {
                            continue;
                        }

                        if (!empty($nameMap[$rawKey])) {
                            $finalStaffName = trim((string) $nameMap[$rawKey]);
                        } elseif ($hqOnly && $hqMatched !== null) {
                            $finalStaffName = $hqMatched;
                        } else {
                            $finalStaffName = $rawStaffName;
                        }

                        $staffKey = $this->normalizeStaffKey($finalStaffName, $deviceId);

                        $assignedDept = 'IT';
                        if (stripos($rawDept, 'hr') !== false || stripos($finalStaffName, 'hr') !== false) {
                            $assignedDept = 'HR';
                        } else {
                            foreach ($employeeDeptMap as $emp) {
                                if ($this->isAccurateNameMatch($finalStaffName, $emp->full_name) && !empty($emp->dept_name)) {
                                    $assignedDept = stripos($emp->dept_name, 'human') !== false || stripos($emp->dept_name, 'hr') !== false ? 'HR' : 'IT';
                                    break;
                                }
                            }
                        }

                        $staffOtEligible = $isOps24hFile || (!$hqOnly && (bool) preg_match('/\b(jps|jpn|ifos|ops)\b/i', $rawDept . ' ' . $finalStaffName));

                        if (!isset($aggregatedStaff[$staffKey])) {
                            $aggregatedStaff[$staffKey] = [
                                'device_user_id' => $deviceId,
                                'staff_name' => $finalStaffName,
                                'department' => $assignedDept,
                                'ot_eligible' => $staffOtEligible,
                                'day_times' => array_fill(1, 31, []),
                                'day_raws' => array_fill(1, 31, []),
                            ];
                        } else {
                            if ($staffOtEligible) {
                                $aggregatedStaff[$staffKey]['ot_eligible'] = true;
                            }
                            if ($assignedDept === 'HR') {
                                $aggregatedStaff[$staffKey]['department'] = 'HR';
                            }
                        }

                        for ($dayNum = 1; $dayNum <= 31; $dayNum++) {
                            if (!empty($rec['day_times'][$dayNum])) {
                                $aggregatedStaff[$staffKey]['day_times'][$dayNum] = array_merge(
                                    $aggregatedStaff[$staffKey]['day_times'][$dayNum],
                                    $rec['day_times'][$dayNum]
                                );
                            }
                            if (!empty($rec['day_raws'][$dayNum])) {
                                $aggregatedStaff[$staffKey]['day_raws'][$dayNum] = array_merge(
                                    $aggregatedStaff[$staffKey]['day_raws'][$dayNum],
                                    $rec['day_raws'][$dayNum]
                                );
                            }
                        }
                    }
                }
            }

            $finalPeriod = $periodLabel ?: 'Imported Sheet';
            if ($customLabel !== '') {
                $combinedFileLabel = $customLabel;
            } else {
                $combinedFileLabel = count($fileNamesList) > 1
                    ? count($fileNamesList) . ' Fail Gabungan (' . implode(', ', array_slice($fileNamesList, 0, 2)) . (count($fileNamesList) > 2 ? '...' : '') . ')'
                    : $fileNamesList[0];
            }

            DB::beginTransaction();

            $existingImport = $overwriteSamePeriod
                ? DB::table('attendance_imports')->where('period_label', $finalPeriod)->orderByDesc('id')->first()
                : null;

            $isOverwritten = false;

            if ($existingImport) {
                $isOverwritten = true;
                $importId = $existingImport->id;
                $oldLogs = DB::table('attendance_logs')->where('import_id', $importId)->get();

                $oldByKey = [];
                foreach ($oldLogs as $oLog) {
                    $k = $this->normalizeStaffKey($oLog->staff_name, $oLog->device_user_id);
                    $oldByKey[$k] = $oLog;
                }

                foreach ($oldByKey as $k => $prevStaff) {
                    if (!isset($aggregatedStaff[$k])) {
                        $prevSummary = json_decode($prevStaff->summary_data, true) ?? [];
                        $prevDays = collect(json_decode($prevStaff->days_data, true) ?? [])->keyBy('day');

                        $days = [];
                        for ($dayNum = 1; $dayNum <= 31; $dayNum++) {
                            $oldDay = $prevDays->get($dayNum);
                            if ($oldDay) {
                                $days[] = $oldDay;
                            } else {
                                $eval = $this->evaluateDayPunches([], null, false, null, (bool) ($prevSummary['ot_eligible'] ?? false));
                                $eval['day'] = $dayNum;
                                $eval['raw'] = '';
                                $days[] = $eval;
                            }
                        }

                        $aggregatedStaff[$k] = [
                            'device_user_id' => $prevStaff->device_user_id,
                            'staff_name' => $prevStaff->staff_name,
                            'department' => $prevStaff->department,
                            'ot_eligible' => (bool) ($prevSummary['ot_eligible'] ?? false),
                            'prebuilt_days' => $days,
                            'prebuilt_summary' => $prevSummary,
                        ];
                    }
                }

                DB::table('attendance_imports')->where('id', $importId)->update([
                    'file_name' => $combinedFileLabel,
                    'total_staff' => count($aggregatedStaff),
                    'sheet_names' => json_encode($allSheetNames),
                    'updated_at' => now(),
                ]);

                DB::table('attendance_logs')->where('import_id', $importId)->delete();
                DB::table('attendance_sheets')->where('import_id', $importId)->delete();

                foreach ($aggregatedStaff as $k => $staffItem) {
                    $prevStaff = $oldByKey[$k] ?? null;
                    $finalDept = $prevStaff ? $prevStaff->department : $staffItem['department'];
                    $prevOtFlag = null;
                    $prevDays = collect();

                    if ($prevStaff) {
                        $prevSummary = json_decode($prevStaff->summary_data, true) ?? [];
                        if (array_key_exists('ot_eligible', $prevSummary)) {
                            $prevOtFlag = (bool) $prevSummary['ot_eligible'];
                        }
                        $prevDays = collect(json_decode($prevStaff->days_data, true) ?? [])->keyBy('day');
                    }

                    $effectiveOt = $prevOtFlag ?? (bool) $staffItem['ot_eligible'];

                    if (isset($staffItem['prebuilt_days'])) {
                        $mergedDays = $staffItem['prebuilt_days'];
                    } else {
                        $mergedDays = [];
                        for ($dayNum = 1; $dayNum <= 31; $dayNum++) {
                            $oldDay = $prevDays->get($dayNum);
                            if ($oldDay && !empty($oldDay['is_revised'])) {
                                $mergedDays[] = $oldDay;
                                continue;
                            }

                            $existingTimes = ($oldDay && !empty($oldDay['times'])) ? $oldDay['times'] : [];
                            $combinedTimes = array_merge($existingTimes, $staffItem['day_times'][$dayNum] ?? []);

                            $eval = $this->evaluateDayPunches($combinedTimes, null, false, null, $effectiveOt);
                            $eval['day'] = $dayNum;
                            $eval['raw'] = implode(' | ', $staffItem['day_raws'][$dayNum] ?? []);
                            $mergedDays[] = $eval;
                        }
                    }

                    $finalSummary = $this->recalculateStaffSummary(
                        $mergedDays,
                        $summaryMap[$staffItem['device_user_id']] ?? ($staffItem['prebuilt_summary'] ?? []),
                        $effectiveOt
                    );

                    DB::table('attendance_logs')->insert([
                        'import_id' => $importId,
                        'device_user_id' => $staffItem['device_user_id'],
                        'staff_name' => $staffItem['staff_name'],
                        'department' => $finalDept,
                        'days_data' => json_encode($mergedDays),
                        'summary_data' => json_encode($finalSummary),
                        'created_at' => now(),
                    ]);
                }
            } else {
                $importId = DB::table('attendance_imports')->insertGetId([
                    'file_name' => $combinedFileLabel,
                    'period_label' => $finalPeriod,
                    'total_staff' => count($aggregatedStaff),
                    'sheet_names' => json_encode($allSheetNames),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($aggregatedStaff as $staffItem) {
                    $days = [];
                    for ($dayNum = 1; $dayNum <= 31; $dayNum++) {
                        $eval = $this->evaluateDayPunches(
                            $staffItem['day_times'][$dayNum] ?? [],
                            null,
                            false,
                            null,
                            (bool) $staffItem['ot_eligible']
                        );
                        $eval['day'] = $dayNum;
                        $eval['raw'] = implode(' | ', $staffItem['day_raws'][$dayNum] ?? []);
                        $days[] = $eval;
                    }

                    $baseSummary = $this->recalculateStaffSummary(
                        $days,
                        $summaryMap[$staffItem['device_user_id']] ?? [],
                        (bool) $staffItem['ot_eligible']
                    );

                    DB::table('attendance_logs')->insert([
                        'import_id' => $importId,
                        'device_user_id' => $staffItem['device_user_id'],
                        'staff_name' => $staffItem['staff_name'],
                        'department' => $staffItem['department'],
                        'days_data' => json_encode($days),
                        'summary_data' => json_encode($baseSummary),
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

            $fileCount = count($fileNamesList);
            $msg = $isOverwritten
                ? "{$fileCount} fail Excel ({$finalPeriod}) berjaya digabungkan & dicantumkan rekod pekerjanya!"
                : "{$fileCount} fail Excel ({$finalPeriod}) berjaya diimport!";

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

            $otEligible = $request->has('ot_eligible')
                ? filter_var($request->input('ot_eligible'), FILTER_VALIDATE_BOOLEAN)
                : (bool) ($summaryData['ot_eligible'] ?? false);

            if ($request->has('day')) {
                $targetDay = (int) $request->input('day');
                $clockIn = trim((string) $request->input('clock_in', ''));
                $clockOut = trim((string) $request->input('clock_out', ''));
                $manualStatus = trim((string) $request->input('status', ''));
                $remark = trim((string) $request->input('remark', ''));

                if (strtoupper($manualStatus) === 'OT') {
                    $otEligible = true;
                }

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
                            $remark,
                            $otEligible
                        );
                        $eval['day'] = $targetDay;
                        $eval['raw'] = $d['raw'] ?? '';
                        $d = $eval;
                        break;
                    }
                }
                unset($d);
            }

            $updatedSummary = $this->recalculateStaffSummary($daysData, $summaryData, $otEligible);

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