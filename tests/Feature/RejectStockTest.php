<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RejectStockTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $gudang;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Monica', 'email' => 'monica@stockecm.test',
            'password' => 'password', 'role' => 'admin', 'warehouse_id' => $this->warehouseId(), 'is_active' => true,
        ]);

        $this->gudang = User::create([
            'name' => 'Novan', 'email' => 'novan@stockecm.test',
            'password' => 'password', 'role' => 'gudang', 'warehouse_id' => $this->warehouseId(), 'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Produk A', 'sku' => 'PRD001', 'carton_qty' => 24,
            'unit' => 'PCS', 'min_stock' => 20, 'status' => 'active',
        ]);
    }

    protected function seedMain(int $qty = 100): void
    {
        $this->actingAs($this->gudang)->post(route('main-stocks.store'), [
            'product_id' => $this->product->id,
            'qty' => $qty,
            'trx_date' => today()->toDateString(),
        ]);
    }

    protected function seedDisplay(int $mainQty = 100, int $transferQty = 50): void
    {
        $this->seedMain($mainQty);
        $this->actingAs($this->gudang)->post(route('stock-transfers.store'), [
            'product_id' => $this->product->id,
            'qty' => $transferQty,
            'trx_date' => today()->toDateString(),
        ]);
    }

    protected function makeXlsx(array $headings, array $rows, string $name = 'import.xlsx'): UploadedFile
    {
        Storage::fake('local');

        Excel::store(new class($headings, $rows) implements FromCollection, WithHeadings, WithStrictNullComparison
        {
            public function __construct(private array $headings, private array $rows)
            {
            }

            public function headings(): array
            {
                return $this->headings;
            }

            public function collection(): Collection
            {
                return collect($this->rows);
            }
        }, $name);

        return UploadedFile::fake()->createWithContent($name, Storage::disk('local')->get($name));
    }

    public function test_reject_index_renders_when_no_rejects_exist(): void
    {
        $this->seedMain(100);

        $this->actingAs($this->gudang)
            ->get(route('reject-stocks.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('RejectStocks/Index')
                ->has('products', 1)
                ->where('products.0.reject_main', 0)
                ->where('products.0.reject_display', 0)
                ->where('products.0.reject_total', 0));
    }

    public function test_reject_from_main_decreases_main_and_adds_reject_balance(): void
    {
        $this->seedMain(100);

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.store'), [
                'product_id' => $this->product->id,
                'from_location' => 'main',
                'qty' => 10,
                'reject_date' => today()->toDateString(),
                'note' => 'Rusak saat unboxing',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'qty' => 90]);
        $this->assertDatabaseHas('reject_stocks', ['product_id' => $this->product->id, 'from_location' => 'main', 'qty' => 10]);
        $this->assertDatabaseHas('stock_rejects', [
            'product_id' => $this->product->id,
            'from_location' => 'main',
            'qty' => 10,
            'trx_no' => 'RJ-'.today()->format('Ymd').'-001',
        ]);
        $this->assertDatabaseHas('stock_histories', [
            'product_id' => $this->product->id,
            'type' => 'REJECT',
            'qty' => 10,
            'main_before' => 100,
            'main_after' => 90,
        ]);
    }

    public function test_reject_from_display_decreases_display_and_adds_reject_balance(): void
    {
        $this->seedDisplay(100, 50);

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.store'), [
                'product_id' => $this->product->id,
                'from_location' => 'display',
                'qty' => 20,
                'reject_date' => today()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'qty' => 50]);
        $this->assertDatabaseHas('reject_stocks', ['product_id' => $this->product->id, 'from_location' => 'display', 'qty' => 20]);
        $this->assertDatabaseHas('display_stocks', [
            'product_id' => $this->product->id,
            'out_qty' => 20,
            'closing_qty' => 30,
        ]);
        $this->assertDatabaseHas('stock_histories', [
            'product_id' => $this->product->id,
            'type' => 'REJECT',
            'qty' => 20,
            'display_before' => 50,
            'display_after' => 30,
        ]);
    }

    public function test_cannot_reject_more_than_available_stock(): void
    {
        $this->seedDisplay(20, 10);

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.store'), [
                'product_id' => $this->product->id,
                'from_location' => 'display',
                'qty' => 999,
                'reject_date' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('qty');

        $this->assertDatabaseHas('display_stocks', ['product_id' => $this->product->id, 'closing_qty' => 10]);
        $this->assertDatabaseCount('stock_rejects', 0);
    }

    public function test_reject_export_can_be_edited_and_reimported(): void
    {
        $this->seedDisplay(100, 50);

        $file = UploadedFile::fake()->createWithContent(
            'stock-reject.xlsx',
            Excel::raw(new \App\Exports\RejectStocksExport(), \Maatwebsite\Excel\Excel::XLSX)
        );

        $spreadsheet = IOFactory::load($file->getPathname());
        $sheet = $spreadsheet->getSheetByName('Saldo Reject');
        $this->assertNotNull($sheet);
        $sheet->setCellValue('F2', 5); // Reject dari Utama
        $sheet->setCellValue('G2', 3); // Reject dari Display
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($file->getPathname());
        $spreadsheet->disconnectWorksheets();

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.import'), ['file' => $file])
            ->assertSessionHas('success', fn ($message) => str_contains($message, '1 baris berhasil disetel')
                && ! str_contains($message, 'baris gagal'));

        $this->assertDatabaseHas('reject_stocks', ['product_id' => $this->product->id, 'from_location' => 'main', 'qty' => 5]);
        $this->assertDatabaseHas('reject_stocks', ['product_id' => $this->product->id, 'from_location' => 'display', 'qty' => 3]);
        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'qty' => 45]);
        $this->assertDatabaseHas('display_stocks', ['product_id' => $this->product->id, 'closing_qty' => 47]);
    }

    public function test_reject_template_imports_balance_sheet(): void
    {
        $productB = Product::create([
            'name' => 'Produk B', 'sku' => 'PRD002', 'carton_qty' => 12,
            'unit' => 'PCS', 'min_stock' => 5, 'status' => 'active',
        ]);

        $this->seedMain(100);

        $file = UploadedFile::fake()->createWithContent(
            'template-stock-reject.xlsx',
            Excel::raw(new \App\Exports\Templates\RejectStocksTemplate(), \Maatwebsite\Excel\Excel::XLSX)
        );

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.import'), ['file' => $file])
            ->assertSessionHas('success', fn ($message) => str_contains($message, '2 baris berhasil disetel')
                && ! str_contains($message, 'baris gagal'));

        $this->assertDatabaseHas('reject_stocks', ['product_id' => $this->product->id, 'from_location' => 'main', 'qty' => 5]);
        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'qty' => 95]);
        $this->assertDatabaseMissing('reject_stocks', ['product_id' => $productB->id]);
    }

    public function test_reject_rejects_invalid_rows_without_changing_balances(): void
    {
        $this->seedMain(10);

        $file = $this->makeXlsx(
            ['Produk', 'SKU', 'Lokasi', 'Reject Stock'],
            [['Produk A', 'PRD001', 'display', 'bukan angka']]
        );

        $this->actingAs($this->gudang)
            ->post(route('reject-stocks.import'), ['file' => $file])
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Saldo Reject wajib berupa angka bulat'));

        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'qty' => 10]);
        $this->assertDatabaseCount('stock_rejects', 0);
        $this->assertDatabaseCount('reject_stocks', 0);
    }
}