<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\ExportStyles;
use App\Models\Product;
use App\Models\RejectStock;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

class RejectStockBalanceSheet implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithTitle
{
    use ExportStyles;

    public function __construct(private string $search = '')
    {
    }

    public function title(): string
    {
        return 'Saldo Reject';
    }

    public function collection(): Collection
    {
        $rejects = RejectStock::query()
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => [
                'main' => (int) $rows->firstWhere('from_location', 'main')?->qty ?? 0,
                'display' => (int) $rows->firstWhere('from_location', 'display')?->qty ?? 0,
            ]);

        return Product::query()
            ->withBalances()
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('sku', 'like', "%{$this->search}%")))
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'name' => $p->name,
                'sku' => $p->sku,
                'unit' => $p->unit,
                'main_qty' => (int) ($p->main_qty ?? 0),
                'display_qty' => (int) ($p->display_qty ?? 0),
                'reject_main' => $rejects[$p->id]['main'] ?? 0,
                'reject_display' => $rejects[$p->id]['display'] ?? 0,
            ]);
    }

    public function headings(): array
    {
        return ['Produk', 'SKU', 'Satuan', 'Stock Utama', 'Stock Display', 'Reject dari Utama', 'Reject dari Display'];
    }

    public function map($row): array
    {
        return [
            $row['name'],
            $row['sku'],
            $row['unit'],
            $row['main_qty'],
            $row['display_qty'],
            $row['reject_main'],
            $row['reject_display'],
        ];
    }
}