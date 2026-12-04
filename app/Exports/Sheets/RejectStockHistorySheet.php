<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\ExportStyles;
use App\Models\StockReject;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;

class RejectStockHistorySheet implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithTitle
{
    use ExportStyles;

    public function __construct(private string $search = '')
    {
    }

    public function title(): string
    {
        return 'Riwayat Reject';
    }

    public function collection(): Collection
    {
        return StockReject::query()
            ->with(['product:id,sku,name,unit', 'user:id,name'])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('trx_no', 'like', "%{$this->search}%")
                ->orWhereHas('product', fn ($p) => $p
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('sku', 'like', "%{$this->search}%"))))
            ->orderByDesc('reject_date')
            ->orderByDesc('id')
            ->get();
    }

    public function headings(): array
    {
        return ['Tanggal', 'No. Transaksi', 'Produk', 'SKU', 'Lokasi', 'Qty', 'User', 'Keterangan'];
    }

    public function map($reject): array
    {
        return [
            $reject->reject_date->format('Y-m-d'),
            $reject->trx_no,
            $reject->product?->name,
            $reject->product?->sku,
            $reject->from_location === 'main' ? 'Stock Utama' : 'Stock Display',
            $reject->qty,
            $reject->user?->name,
            $reject->note,
        ];
    }
}