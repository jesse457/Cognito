<?php

declare(strict_types=1);

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Exports an attendance report as a spreadsheet. The report data is provided to the constructor. */
class AttendanceExport implements FromCollection, WithColumnWidths, WithHeadings, WithStyles
{
    /**
     * Creates an export from the given attendance report.
     *
     * @param  array{classroom: string, requires_school_id?: bool, school_id_label?: string, date: string, date_label: string, present: int, absent: int, rows: list<array<string, mixed>>}  $report
     */
    public function __construct(private readonly array $report) {}

    /**
     * Returns the spreadsheet rows for the export.
     *
     * @return Collection<int, array<int, string|int>>
     */
    public function collection(): Collection
    {
        $requiresSchoolId = (bool) ($this->report['requires_school_id'] ?? false);
        $isAggregate = ($this->report['mode'] ?? 'day') === 'aggregate';

        return collect($this->report['rows'])->map(static function (array $row) use ($requiresSchoolId, $isAggregate): array {
            $values = [$row['name'], $row['email']];

            if ($requiresSchoolId) {
                $values[] = $row['school_id'] ?? '';
            }

            if ($isAggregate) {
                $values[] = (int) ($row['sessions_attended'] ?? 0).'/'.(int) ($row['total_sessions'] ?? 0);
                $values[] = ($row['rate'] ?? null) === null ? '' : ((int) $row['rate'].'%');
                $values[] = $row['duration'];
                $values[] = $row['last_attended'] ?? '-';

                return $values;
            }

            $values[] = $row['status'];
            $values[] = $row['first_joined'];
            $values[] = $row['last_seen'];
            $values[] = $row['duration'];

            return $values;
        });
    }

    /**
     * Returns the spreadsheet heading row.
     *
     * @return array<int, string>
     */
    public function headings(): array
    {
        $headings = ['Student', 'Email'];

        if ((bool) ($this->report['requires_school_id'] ?? false)) {
            $headings[] = (string) ($this->report['school_id_label'] ?? 'School ID');
        }

        if (($this->report['mode'] ?? 'day') === 'aggregate') {
            $headings[] = 'Sessions attended';
            $headings[] = 'Attendance rate';
            $headings[] = 'Total time in class';
            $headings[] = 'Last attended';

            return $headings;
        }

        $headings[] = 'Status';
        $headings[] = 'First joined';
        $headings[] = 'Last seen';
        $headings[] = 'Time in class';

        return $headings;
    }

    /**
     * Returns the width of each spreadsheet column.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        if ((bool) ($this->report['requires_school_id'] ?? false)) {
            return [
                'A' => 30,
                'B' => 36,
                'C' => 18,
                'D' => 12,
                'E' => 15,
                'F' => 15,
                'G' => 16,
            ];
        }

        return [
            'A' => 30,
            'B' => 36,
            'C' => 12,
            'D' => 15,
            'E' => 15,
            'F' => 16,
        ];
    }

    /**
     * Returns the styles to apply to the spreadsheet. The first row is bold.
     *
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
