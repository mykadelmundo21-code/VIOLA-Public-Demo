<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class Sf1StudentImportParser
{
    public function parse(string $path): ?array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        try {
            $sheet = $spreadsheet->getSheet(0);
            $title = $this->cellValue($sheet, 'A1');

            if (stripos($title, 'School Form 1') === false) {
                return null;
            }

            $schoolYear = $this->cellValue($sheet, 'T4');
            $gradeLevel = $this->normalizeGradeLevel(
                $this->cellValue($sheet, 'AE4')
            );
            $section = $this->cellValue($sheet, 'AM4');
            $rows = [];

            for ($rowNumber = 7; $rowNumber <= 27; $rowNumber++) {
                $studentId = $this->cellValue($sheet, "A{$rowNumber}");
                $fullName = $this->cellValue($sheet, "C{$rowNumber}");

                if ($studentId === '' && $fullName === '') {
                    continue;
                }

                [$lastName, $firstName, $middleName] = $this->splitName($fullName);
                $fatherName = $this->cellValue($sheet, "AB{$rowNumber}");
                $motherName = $this->cellValue($sheet, "AF{$rowNumber}");
                $guardianName = $this->cellValue($sheet, "AK{$rowNumber}");
                $parentName = $this->resolveParentName(
                    $guardianName,
                    $motherName,
                    $fatherName
                );

                $rows[] = [
                    '_row_number' => $rowNumber,
                    'student_id' => $this->normalizeStudentId($studentId),
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'student_email' => '',
                    'student_contact' => '',
                    'parent_name' => $parentName,
                    'parent_email' => '',
                    'parent_contact' => $this->normalizeParentContact(
                        $this->cellValue($sheet, "AP{$rowNumber}")
                    ),
                    'grade_level' => $gradeLevel,
                    'section' => $section,
                    'school_year' => $schoolYear,
                ];
            }

            return [
                'school_year' => $schoolYear,
                'grade_level' => $gradeLevel,
                'section' => $section,
                'rows' => $rows,
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function cellValue(Worksheet $sheet, string $coordinate): string
    {
        return trim((string) $sheet->getCell($coordinate)->getFormattedValue());
    }

    private function normalizeGradeLevel(string $gradeLevel): string
    {
        if (preg_match('/\b(11|12)\b/', $gradeLevel, $matches)) {
            return 'Grade '.$matches[1];
        }

        return $gradeLevel;
    }

    private function resolveParentName(
        string $guardianName,
        string $motherName,
        string $fatherName
    ): string {
        foreach ([$guardianName, $motherName, $fatherName] as $name) {
            if ($this->isValidParentName($name)) {
                return $name;
            }
        }

        return '';
    }

    private function isValidParentName(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        $normalizedName = strtolower(trim($name));
        $compactName = preg_replace('/[\s._\/-]+/', '', $normalizedName);

        return ! in_array(
            $compactName,
            ['na', 'none', 'null', 'notapplicable'],
            true
        );
    }

    private function normalizeParentContact(string $contact): string
    {
        $digits = preg_replace('/\D+/', '', $contact);

        if (! is_string($digits)) {
            return $contact;
        }

        if (preg_match('/^9[0-9]{9}$/', $digits) === 1) {
            return '0'.$digits;
        }

        if (preg_match('/^09[0-9]{9}$/', $digits) === 1) {
            return $digits;
        }

        if (preg_match('/^639[0-9]{9}$/', $digits) === 1) {
            return '0'.substr($digits, 2);
        }

        return $contact;
    }

    private function normalizeStudentId(string $studentId): string
    {
        if (preg_match('/^[0-9]{1,12}$/', $studentId) === 1) {
            return str_pad($studentId, 12, '0', STR_PAD_LEFT);
        }

        return $studentId;
    }

    private function splitName(string $fullName): array
    {
        $parts = array_map('trim', explode(',', $fullName, 3));

        if (count($parts) < 2) {
            return ['', '', ''];
        }

        return [
            $parts[0],
            $parts[1],
            $parts[2] ?? '',
        ];
    }
}
