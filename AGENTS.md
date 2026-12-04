# StockECM — Stock Management Gudang

Aplikasi manajemen stok gudang: Stock Utama → Stock Display → OUT → Sisa Display (carry-over harian).

## Tech Stack
- Laravel 12 + Inertia.js (Vue 3) + Tailwind CSS
- MySQL (Laragon, root tanpa password, DB: `stockecm`)
- Chart.js untuk grafik dashboard
- **Excel**: `maatwebsite/excel` — export semua modul (`app/Exports/`), import + template (`app/Imports/`, `app/Exports/Templates/`). Template punya sheet "Petunjuk" berisi aturan kolom valid.

## Perintah Penting
```bash
php artisan serve                 # jalankan server dev (port 8000)
php artisan migrate --force       # migrasi database
php artisan db:seed --force       # seed akun demo semua role
php artisan db:seed --class=DemoDataSeeder --force  # data demo produk + transaksi (Gudang Surabaya)
npm run build                     # build frontend (pakai `cmd /c "npm ..."` di PowerShell)
php artisan test                  # jalankan test suite (86 test)
php -d extension=pdo_sqlite vendor/bin/phpunit   # alternatif bila `artisan test` gagal "could not find driver" (pdo_sqlite tidak ikut ke subprocess)
```

## Akun Demo (password: `password`)
- monica@stockecm.test — Super Admin (semua gudang, pilih gudang di header)
- admin.bali@ / admin.jakarta@ / admin.surabaya@stockecm.test — Admin lokasi
- gudang.bali@ / gudang.jakarta@ / gudang.surabaya@stockecm.test — Gudang lokasi
- novan@stockecm.test, fan@stockecm.test — Gudang Surabaya

## Arsitektur
- **Stock engine** (`app/Services/Stock/`): `StockEngine` (saldo, daily row, recalc, trx number, history, audit) + `StockInService`, `StockTransferService`, `StockOutService`, `StockAdjustmentService`, `StockRejectService`. Semua operasi stok dibungkus `DB::transaction` + `lockForUpdate` — atomic.
- **Saldo display harian**: tabel `display_stocks` per (product, tanggal): `opening + in - out + adjust = closing`. Opening hari baru = closing hari sebelumnya. `recalcForward()` menjaga konsistensi untuk entry backdated.
- **OUT tidak mengurangi Stock Utama langsung** — hanya display.
- **Stock Reject**: `reject_stocks` (saldo per produk + from_location main/display) + `stock_rejects` (histori, trx `RJ-YYYYMMDD-NNN`). Reject dari display mengurangi closing harian display; tidak bisa dikembalikan ke stok bagus. Import reject membaca sheet `Saldo Reject` (format export: kolom `Reject dari Utama`/`Reject dari Display`).
- **Multi gudang** (`warehouses`: BALI, JKT, SBY): Master Produk dipakai bersama; saldo & transaksi stok per gudang (kolom `warehouse_id` di semua tabel stok + `audit_logs`). Model stok pakai trait `App\Models\Concerns\BelongsToWarehouse` → global scope `warehouse` memfilter query ke gudang aktif dan mengisi `warehouse_id` saat create. Gudang aktif = `App\Support\WarehouseContext`, diset middleware `SetWarehouseContext` (admin/gudang: gudang miliknya; Super Admin: pilihan di header via `POST /warehouse/switch`, disimpan di session). Pengecekan lintas gudang wajib `withoutGlobalScope('warehouse')` (mis. hapus produk). Seeder/console: bungkus dengan `app(WarehouseContext::class)->using($id, fn () => ...)`. Nomor trx tetap global lintas gudang.
- **Role**: `users.role` = `super_admin` | `admin` | `gudang` + `users.warehouse_id` (null untuk Super Admin). Middleware `admin` (Super Admin + Admin lokasi) untuk Administration + Adjustment + CRUD produk. Admin lokasi hanya mengelola user & melihat audit log gudangnya (`User::scopeVisibleTo`, `AuditLog::scopeVisibleTo`, `User::canManageUser`). Minimal satu Super Admin.
- **Histori**: `stock_histories` (ledger semua perubahan, before/after main & display; kolom type string, termasuk `REJECT`) + `audit_logs` (read-only, jangan diubah).

## Konvensi
- Validasi via Form Request (`app/Http/Requests`).
- Error domain dilempar sebagai `ValidationException::withMessages` agar tampil di form Inertia.
- Nomor transaksi: `OUT-YYYYMMDD-NNN`, `ST-YYYYMMDD-NNN`, `RJ-YYYYMMDD-NNN` (auto).
- Produk yang sudah punya transaksi tidak boleh dihapus — gunakan status inactive.
- Frontend: pages di `resources/js/Pages`, komponen shared di `resources/js/Components` (StockFormModal reusable untuk input stok; BarcodeScanModal untuk scan barcode karton via kamera dengan `html5-qrcode` — kode barcode = SKU produk, 1 scan = transfer 1 karton sesuai `carton_qty`).
- php.ini Laragon: extension `pdo_sqlite` diaktifkan untuk test suite.
