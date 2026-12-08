<?php

namespace App\Support;

use App\Enums\Direction;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\PurchaseOrderReceipt;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;


class SafetyStockCalculator
{
    public function __construct(
        public readonly CarbonInterface $start,
        public readonly CarbonInterface $end,
    ) {}

    public function rows(): Collection
    {
        $products = Product::query()
            ->where('type', ProductType::RawMaterial->value)
            ->orderBy('product_code')
            ->get();
        $ids = $products->pluck('id');

        $usageByProduct = $this->dailyUsage($ids);
        $leadTimeByProduct = $this->leadTimeSamples($ids);

        return $products->map(function (Product $product) use ($usageByProduct, $leadTimeByProduct) {
            [$avgUsage, $maxUsage] = $this->usageStats($usageByProduct->get($product->id, collect()));
            $samples = $leadTimeByProduct->get($product->id, collect());
            $avgLeadTime = $samples->isNotEmpty() ? $samples->avg() : null;
            $maxLeadTime = $samples->isNotEmpty() ? $samples->max() : null;

            $sufficientData = $samples->isNotEmpty();

            $suggestedSafetyStock = null;
            $suggestedReorderPoint = null;
            if ($sufficientData) {
                $worstCase = bcmul($maxUsage, (string) $maxLeadTime, 2);
                $normalCase = bcmul($avgUsage, (string) $avgLeadTime, 2);
                $suggestedSafetyStock = bccomp($worstCase, $normalCase, 2) > 0 ? bcsub($worstCase, $normalCase, 2) : '0.00';
                $suggestedReorderPoint = bcadd($normalCase, $suggestedSafetyStock, 2);
                $suggestedSafetyStock = self::ceilToUnit($suggestedSafetyStock);
                $suggestedReorderPoint = self::ceilToUnit($suggestedReorderPoint);
            }

            return [
                'product' => $product,
                'avg_usage' => $avgUsage,
                'max_usage' => $maxUsage,
                'avg_lead_time' => $avgLeadTime,
                'max_lead_time' => $maxLeadTime,
                'lead_time_samples' => $samples->count(),
                'current_safety_stock' => (string) $product->safety_stock,
                'current_reorder_point' => (string) $product->reorder_point,
                'suggested_safety_stock' => $suggestedSafetyStock,
                'suggested_reorder_point' => $suggestedReorderPoint,
                'sufficient_data' => $sufficientData,
            ];
        });
    }

    protected static function ceilToUnit(string $value): string
    {
        $truncated = bcadd($value, '0', 0);

        return bccomp($value, $truncated, 2) > 0 ? bcadd($truncated, '1', 0) : $truncated;
    }

    protected function dailyUsage(Collection $productIds): Collection
    {
        $windowStart = $this->start->copy()->startOfDay();
        $windowEnd = $this->end->copy()->endOfDay();

        $movements = StockMovement::query()
            ->whereIn('product_id', $productIds)
            ->whereIn('type', [StockMovementType::ProductionInput->value, StockMovementType::MaterialReturn->value])
            ->whereBetween('created_at', [$windowStart, $windowEnd])
            ->selectRaw('product_id, DATE(created_at) as day, direction, SUM(quantity) as qty')
            ->groupBy('product_id', 'day', 'direction')
            ->get();

        return $movements->groupBy('product_id')->map(function (Collection $rows) {
            return $rows->groupBy('day')->map(function (Collection $dayRows) {
                $issued = (string) ($dayRows->firstWhere('direction', Direction::Out->value)->qty ?? '0');
                $returned = (string) ($dayRows->firstWhere('direction', Direction::In->value)->qty ?? '0');
                $net = bcsub($issued, $returned, 2);

                return bccomp($net, '0', 2) > 0 ? $net : '0.00';
            });
        });
    }

    protected function usageStats(Collection $usageByDay): array
    {
        $windowDays = max(1, $this->start->copy()->startOfDay()->diffInDays($this->end->copy()->endOfDay()) + 1);
        $total = $usageByDay->reduce(fn (string $carry, string $qty) => bcadd($carry, $qty, 2), '0.00');
        $avg = bcdiv($total, (string) $windowDays, 2);
        $max = $usageByDay->reduce(fn (string $carry, string $qty) => bccomp($qty, $carry, 2) > 0 ? $qty : $carry, '0.00');

        return [$avg, $max];
    }
    protected function leadTimeSamples(Collection $productIds): Collection
    {
        $windowStart = $this->start->copy()->startOfDay();
        $windowEnd = $this->end->copy()->endOfDay();

        $rows = PurchaseOrderReceipt::query()
            ->join('purchase_order_items', 'purchase_order_items.id', '=', 'purchase_order_receipts.purchase_order_item_id')
            ->join('purchase_order_receipt_batches', 'purchase_order_receipt_batches.id', '=', 'purchase_order_receipts.purchase_order_receipt_batch_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('purchase_order_items.product_id', $productIds)
            ->whereBetween('purchase_order_receipt_batches.received_at', [$windowStart, $windowEnd])
            ->selectRaw('purchase_order_items.product_id as product_id, purchase_order_receipt_batches.received_at as received_at, purchase_orders.order_date as order_date')
            ->get();

        return $rows->groupBy('product_id')->map(function (Collection $group) {
            return $group->map(function ($row) {
                $receivedAt = Carbon::parse($row->received_at)->startOfDay();
                $orderedAt = Carbon::parse($row->order_date)->startOfDay();

                return max(0, $orderedAt->diffInDays($receivedAt));
            })->values();
        });
    }
}
