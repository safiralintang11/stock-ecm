<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RejectStocksExport implements Export, WithMultipleSheets
{
    public function __construct(private string $search = '')
    {
    }

    public function sheets(): array
    {
        return [
            new Sheets\RejectStockBalanceSheet($this->search),
            new Sheets\RejectStockHistorySheet($this->search),
        ];
    }
}