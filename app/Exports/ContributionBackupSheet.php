<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ContributionBackupSheet extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, WithCustomValueBinder, WithStrictNullComparison, WithStyles
{
    public function __construct(private string $sheetTitle, private array $headings, private array $rows) {}

    public function title(): string { return $this->sheetTitle; }
    public function headings(): array { return $this->headings; }
    public function array(): array { return $this->rows; }

    // User text, IDs and phone numbers must never be interpreted as formulas
    // or converted to numeric/scientific format by Excel.
    public function bindValue(Cell $cell, $value = null): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $last = Coordinate::stringFromColumnIndex(count($this->headings));
        $sheet->freezePane('A2');
        if ($this->sheetTitle !== 'Campaign Summary' && count($this->rows) > 0) {
            $sheet->setAutoFilter('A1:'.$last.(count($this->rows) + 1));
        }
        foreach ($this->headings as $index => $heading) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))
                ->setWidth(in_array($heading, ['Contributor', 'Value', 'Reversal reason'], true) ? 36 : max(16, min(28, strlen($heading) + 3)));
        }
        return [1 => [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '213B73']],
        ]];
    }
}
