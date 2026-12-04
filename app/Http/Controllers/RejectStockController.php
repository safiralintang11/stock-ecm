<?php

namespace App\Http\Controllers;

use App\Exports\RejectStocksExport;
use App\Exports\Templates\RejectStocksTemplate;
use App\Http\Controllers\Concerns\HandlesExcelImport;
use App\Http\Requests\StockRejectRequest;
use App\Imports\RejectStocksImport;
use App\Models\Product;
use App\Models\RejectStock;
use App\Models\StockReject;
use App\Services\Stock\StockRejectService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class RejectStockController extends Controller
{
    use HandlesExcelImport;

    public function __construct(protected StockRejectService $rejectService)
    {
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $rejects = RejectStock::query()->get()->groupBy('product_id');

        $products = Product::query()
            ->withBalances()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) use ($rejects) {
                $rows = $rejects->get($p->id);

                return [
                    'id' => $p->id,
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'unit' => $p->unit,
                    'main_qty' => (int) ($p->main_qty ?? 0),
                    'display_qty' => (int) ($p->display_qty ?? 0),
                    'reject_main' => (int) ($rows?->firstWhere('from_location', 'main')?->qty ?? 0),
                    'reject_display' => (int) ($rows?->firstWhere('from_location', 'display')?->qty ?? 0),
                    'reject_total' => (int) ($rows?->sum('qty') ?? 0),
                ];
            });

        $histories = StockReject::query()
            ->with(['product:id,sku,name,unit', 'user:id,name'])
            ->when($search !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->orderByDesc('reject_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $productOptions = Product::active()->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'carton_qty']);

        return Inertia::render('RejectStocks/Index', [
            'products' => $products,
            'histories' => $histories,
            'productOptions' => $productOptions,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(StockRejectRequest $request)
    {
        $product = Product::findOrFail($request->product_id);

        $reject = $this->rejectService->recordReject(
            $product,
            $request->from_location,
            (int) $request->qty,
            Carbon::parse($request->reject_date),
            $request->user(),
            $request->note
        );

        return back()->with('success', "Reject {$reject->trx_no} berhasil dicatat: {$reject->qty} {$product->unit} dipindahkan ke Stock Reject.");
    }

    public function export(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        return Excel::download(
            new RejectStocksExport($search),
            'stock-reject-'.now()->format('Ymd-His').'.xlsx'
        );
    }

    public function template()
    {
        return Excel::download(new RejectStocksTemplate(), 'template-stock-reject.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv']]);

        $import = new RejectStocksImport($request->user(), $this->rejectService);
        $error = $this->importFile($import, $request->file('file'));

        if ($error) {
            return redirect()->back()->with('error', $error);
        }

        return $this->importRedirect($import, "Import saldo Stock Reject selesai: {$import->successCount} baris berhasil disetel.");
    }
}