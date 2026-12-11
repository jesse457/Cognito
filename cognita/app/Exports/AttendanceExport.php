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
     * @param  array{classroom: string, date: string, date_label: string, present: int, absent: int, rows: list<array<string, mixed>>}  $report
     */
    public function __construct(private readonly array $report) {}

    /**
     * Returns the spreadsheet rows for the export.
     *
     * @return Collection<int, array<int, string|int>>
     */
    public function collection(): Collection
    {
        return collect($this->report['rows'])->map(static fn (array $row): array => [
            $row['name'],
            $row['email'],
            $row['status'],
            $row['first_joined'],
            $row['last_seen'],
            $row['duration'],
        ]);
    }

    /**
     * Returns the spreadsheet heading row.
     *
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['Student', 'Email', 'Status', 'First joined', 'Last seen', 'Time in class'];
    }

    /**
     * Returns the width of each spreadsheet column.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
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
