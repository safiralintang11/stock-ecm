<?php

namespace App\Services\Stock;

use App\Models\Product;
use App\Models\RejectStock;
use App\Models\StockReject;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockRejectService
{
    public function __construct(protected StockEngine $engine)
    {
    }

    /**
     * Current reject balance for a product & location.
     */
    public function rejectBalance(Product $product, string $fromLocation, bool $lock = false): int
    {
        $query = RejectStock::where('product_id', $product->id)
            ->where('from_location', $fromLocation);

        if ($lock) {
            $query->lockForUpdate();
        }

        return (int) ($query->value('qty') ?? 0);
    }

    /**
     * Move good stock to the REJECT pool.
     * From main: main decreases. From display: daily display closing decreases.
     */
    public function recordReject(
        Product $product,
        string $fromLocation,
        int $qty,
        Carbon $date,
        User $user,
        ?string $note = null,
    ): StockReject {
        if (! in_array($fromLocation, ['main', 'display'])) {
            throw ValidationException::withMessages(['from_location' => 'Lokasi harus "main" atau "display".']);
        }

        if ($qty <= 0) {
            throw ValidationException::withMessages(['qty' => 'Qty harus lebih besar dari 0.']);
        }

        return DB::transaction(function () use ($product, $fromLocation, $qty, $date, $user, $note) {
            $mainBefore = $this->engine->mainBalance($product, lock: true);
            $displayBefore = $this->engine->displayBalance($product, lock: true);

            if ($fromLocation === 'main') {
                if ($qty > $mainBefore) {
                    throw ValidationException::withMessages([
                        'qty' => "Stock Utama tidak cukup. Tersedia {$mainBefore} {$product->unit}.",
                    ]);
                }

                $main = $this->engine->setMain($product, $mainBefore - $qty);
                $display = ['before' => $displayBefore, 'after' => $displayBefore];
            } else {
                $day = $this->engine->ensureDisplayDay($product, $date);
                $dayDisplayBefore = (int) $day->closing_qty;

                if ($qty > $dayDisplayBefore) {
                    throw ValidationException::withMessages([
                        'qty' => "Stock Display tidak cukup. Tersedia {$dayDisplayBefore} {$product->unit}.",
                    ]);
                }

                $day->out_qty += $qty;
                $day->closing_qty -= $qty;
                $day->save();

                $this->engine->recalcForward($product, $date->copy()->addDay());

                $main = ['before' => $mainBefore, 'after' => $mainBefore];
                $display = ['before' => $dayDisplayBefore, 'after' => $day->closing_qty];
            }

            $this->addReject($product, $fromLocation, $qty);

            $trxNo = $this->engine->nextTrxNo('RJ', 'stock_rejects', 'reject_date', $date);

            $reject = StockReject::create([
                'trx_no' => $trxNo,
                'product_id' => $product->id,
                'qty' => $qty,
                'from_location' => $fromLocation,
                'reject_date' => $date->toDateString(),
                'user_id' => $user->id,
                'note' => $note,
            ]);

            $this->engine->writeHistory(
                $product,
                'REJECT',
                $qty,
                $main,
                $display,
                $date,
                $user,
                $trxNo,
                $note ?: "Reject dari ".($fromLocation === 'main' ? 'Stock Utama' : 'Stock Display')
            );

            $this->engine->writeAudit(
                'Stock Reject',
                'Reject',
                $product->sku,
                ['from_location' => $fromLocation, 'qty' => $qty, 'stock_before' => $fromLocation === 'main' ? $main['before'] : $display['before']],
                ['from_location' => $fromLocation, 'qty' => $qty, 'stock_after' => $fromLocation === 'main' ? $main['after'] : $display['after']],
                $note,
                $user
            );

            return $reject;
        });
    }

    /**
     * Set an exact reject balance (only grows; reject cannot return to good stock).
     */
    public function setBalance(Product $product, string $fromLocation, int $target, Carbon $date, User $user): void
    {
        if ($target < 0) {
            throw ValidationException::withMessages(['qty' => 'Saldo reject tidak boleh minus.']);
        }

        DB::transaction(function () use ($product, $fromLocation, $target, $date, $user) {
            $current = $this->rejectBalance($product, $fromLocation, lock: true);

            $delta = $target - $current;

            if ($delta > 0) {
                $this->recordReject($product, $fromLocation, $delta, $date, $user, 'Set saldo Reject melalui import Excel');
            }
        });
    }

    protected function addReject(Product $product, string $fromLocation, int $qty): void
    {
        $row = RejectStock::where('product_id', $product->id)
            ->where('from_location', $fromLocation)
            ->lockForUpdate()
            ->first();

        if ($row) {
            $row->qty += $qty;
            $row->save();
        } else {
            RejectStock::create([
                'product_id' => $product->id,
                'from_location' => $fromLocation,
                'qty' => $qty,
            ]);
        }
    }
}