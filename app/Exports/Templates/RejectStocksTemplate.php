<?php

namespace App\Exports\Templates;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RejectStocksTemplate implements Export, WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new GenericTemplateSheet('Saldo Reject', ['Produk', 'SKU', 'Lokasi', 'Reject Stock'], [
                ['Contoh Produk A', 'PRD001', 'main', 5],
                ['Contoh Produk B', 'PRD002', 'display', 0],
            ]),
            new TemplateNotesSheet([
                'Baris pertama adalah header — jangan diubah atau dihapus.',
                'Format kolom sama dengan sheet Saldo Reject pada Export Stock Reject.',
                'SKU: gunakan SKU yang sudah terdaftar. Jika belum ada, import Master Produk terlebih dahulu.',
                'Lokasi: "main" (reject dari Stock Utama) atau "display" (reject dari Stock Display).',
                'Reject Stock: angka bulat minimal 0 (PCS). Nilai ini menjadi saldo reject akhir persis; angka 0 valid.',
                'Saldo reject hanya bisa bertambah dan tidak bisa dikembalikan ke stok bagus.',
                'Import membaca sheet Saldo Reject saja dan mengabaikan sheet riwayat. Tanggal transaksi otomatis tanggal import.',
                'Baris yang gagal divalidasi akan dilaporkan setelah import.',
            ]),
        ];
    }
}