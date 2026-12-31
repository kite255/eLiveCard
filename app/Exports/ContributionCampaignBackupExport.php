<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ContributionCampaignBackupExport implements WithMultipleSheets
{
    /** @param array<string, array{headings: array, rows: array}> $data */
    public function __construct(private array $data) {}

    public function sheets(): array
    {
        $sheets = [];
        foreach ($this->data as $title => $sheet) {
            $sheets[] = new ContributionBackupSheet($title, $sheet['headings'], $sheet['rows']);
        }
        return $sheets;
    }
}
