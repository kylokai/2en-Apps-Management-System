<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeds three months of demo payslips so the HR review screen and the
 * employee's payroll section have records before the first real upload.
 */
class PayslipSeeder extends Seeder
{
    private const MONTHS = ['2026-08', '2026-09', '2026-10'];

    public function run(): void
    {
        Storage::makeDirectory('payslips');

        $hrId = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.code', 'HR_ADMIN')
            ->value('user_roles.user_id');

        $employees = DB::table('employees')->whereNull('deleted_at')->orderBy('id')->get();

        foreach ($employees as $employee) {
            foreach (self::MONTHS as $month) {
                $path = sprintf(
                    'payslips/demo_%s_%s.pdf',
                    Str::slug($employee->employee_no ?? 'EMP'),
                    str_replace('-', '', $month),
                );

                if (!Storage::exists($path)) {
                    Storage::put($path, $this->pdf($employee, $month), 'private');
                }

                DB::table('payslips')->updateOrInsert(
                    ['employee_id' => $employee->id, 'pay_month' => $month],
                    [
                        'title' => 'Monthly payslip',
                        'file_name' => "Payslip_{$month}_{$employee->employee_no}.pdf",
                        'file_path' => $path,
                        'mime_type' => 'application/pdf',
                        'size_bytes' => Storage::size($path),
                        'version' => 1,
                        'notes' => 'Demo payslip generated for the HRMS prototype.',
                        'uploaded_by' => $hrId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
        }
    }

    /**
     * Build a small, valid PDF containing the payslip summary lines.
     */
    private function pdf(object $employee, string $month): string
    {
        $lines = [
            '2EN APPS SDN. BHD.',
            'MONTHLY PAYSLIP - ' . strtoupper($month),
            'Employee: ' . $employee->full_name,
            'Staff ID: ' . $employee->employee_no,
            'Basic salary: RM ' . number_format((float) ($employee->basic_salary ?? 0), 2),
            '',
            'Demo document - no statutory figures are calculated.',
        ];

        $escaped = array_map(
            fn ($line) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line),
            $lines,
        );

        $stream = "BT\n/F1 12 Tf\n50 780 Td\n";
        foreach ($escaped as $index => $line) {
            $stream .= $index === 0 ? "($line) Tj\n" : "0 -22 Td ($line) Tj\n";
        }
        $stream .= "ET\n";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }
}
