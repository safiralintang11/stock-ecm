<?php

namespace App\Imports;

use App\Models\Product;
use App\Models\User;
use App\Services\Stock\StockRejectService;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RejectStocksImport extends BaseImport implements SkipsUnknownSheets, WithMultipleSheets
{
    protected StockRejectService $rejectService;

    public function __construct(User $user, StockRejectService $rejectService)
    {
        parent::__construct($user);
        $this->rejectService = $rejectService;
    }

    public function sheets(): array
    {
        return [
            'Saldo Reject' => $this,
            'Data' => $this,
            'Worksheet' => $this,
        ];
    }

    public function onUnknownSheet(string|int $sheetName): void
    {
    }

    protected function processRow(mixed $row): void
    {
        $product = $this->productBySku(
            $this->strCell($row, 'sku') ?? $this->strCell($row, 'sku_produk')
        );

        // Format export: satu baris berisi Reject dari Utama dan Reject dari Display.
        if ($this->hasCell($row, 'reject_dari_utama') || $this->hasCell($row, 'reject_dari_display')) {
            $this->processBalance($product, 'main', $this->intCell($row, 'reject_dari_utama'));
            $this->processBalance($product, 'display', $this->intCell($row, 'reject_dari_display'));

            return;
        }

        // Format template: satu baris per lokasi.
        $location = $this->strCell($row, 'from_location')
            ?? $this->strCell($row, 'lokasi')
            ?? 'main';
        $target = $this->intCell($row, 'reject_stock')
            ?? $this->intCell($row, 'saldo_reject')
            ?? $this->intCell($row, 'qty');

        $this->processBalance($product, $location, $target);
    }

    protected function processBalance(Product $product, string $location, ?int $target): void
    {
        if (! in_array($location, ['main', 'display'])) {
            throw ValidationException::withMessages(['from_location' => 'Lokasi harus "main" atau "display".']);
        }

        if ($target === null || $target < 0) {
            throw ValidationException::withMessages(['reject_stock' => 'Saldo Reject wajib berupa angka bulat minimal 0.']);
        }

        $this->rejectService->setBalance($product, $location, $target, today(), $this->user);
    }
}