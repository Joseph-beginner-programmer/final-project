<?php

namespace App\Support\Kpi;

use App\Enums\DocumentStatus;
use App\Enums\ProductType;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequisitionStatus;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseReturn;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PurchasingKpis
{
    public function __construct(
        public readonly CarbonInterface $start,
        public readonly CarbonInterface $end,
    ) {}

    public static function attention(CarbonInterface $today): array
    {
        return [
            'pending_approval' => PurchaseOrder::where('status', PurchaseOrderStatus::PendingApproval->value)->count(),
            'overdue' => PurchaseOrder::query()
                ->whereIn('status', [PurchaseOrderStatus::Approved->value, PurchaseOrderStatus::PartiallyReceived->value])
                ->whereDate('expected_delivery_date', '<', $today->toDateString())
                ->with('supplier')
                ->orderBy('expected_delivery_date')
                ->get(),
            'rejected' => PurchaseOrder::where('status', PurchaseOrderStatus::Rejected->value)->count(),
            'requisitions_submitted' => PurchaseRequisition::where('status', PurchaseRequisitionStatus::Submitted->value)->count(),
            'draft_invoices' => PurchaseInvoice::where('status', PurchaseInvoiceStatus::Draft->value)->count(),
            'draft_returns' => PurchaseReturn::where('status', DocumentStatus::Draft->value)->count(),
        ];
    }

    public static function materialStockStatus(): Collection
    {
        return Product::query()
            ->where('type', ProductType::RawMaterial->value)
            ->where('is_active', true)
            ->with('suppliers')
            ->orderBy('product_code')
            ->get()
            ->map(function (Product $product) {
                $nearCeiling = bcadd((string) $product->reorder_point, (string) $product->safety_stock, 2);
                $hasReorderPoint = bccomp((string) $product->reorder_point, '0', 2) > 0;

                $status = match (true) {
                    $hasReorderPoint && $product->isBelowReorderPoint() => 'below',
                    $hasReorderPoint && bccomp((string) $product->current_stock, $nearCeiling, 2) <= 0 => 'near',
                    default => 'ok',
                };

                return [
                    'product' => $product,
                    'current_stock' => (string) $product->current_stock,
                    'safety_stock' => (string) $product->safety_stock,
                    'reorder_point' => (string) $product->reorder_point,
                    'status' => $status,
                    'single_supplier_id' => $product->suppliers->count() === 1 ? $product->suppliers->first()->id : null,
                ];
            })
            ->sortBy(fn (array $row) => match ($row['status']) {
                'below' => 0,
                'near' => 1,
                default => 2,
            })
            ->values();
    }

    public function spend(): string
    {
        return bcadd((string) $this->postedInvoices()->sum('subtotal'), '0', 2);
    }

    public function totalOrders(): int
    {
        return PurchaseOrder::query()
            ->whereBetween('order_date', [$this->start->toDateString(), $this->end->toDateString()])
            ->count();
    }

    public function supplierTotals(): Collection
    {
        return $this->postedInvoices()
            ->join('suppliers', 'suppliers.id', '=', 'purchase_invoices.supplier_id')
            ->groupBy('suppliers.id', 'suppliers.supplier_name')
            ->selectRaw('suppliers.id as id, suppliers.supplier_name as name, SUM(purchase_invoices.subtotal) as amount, COUNT(*) as count')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'amount' => bcadd((string) $row->amount, '0', 2), 'count' => (int) $row->count]);
    }

    protected function postedInvoices(): Builder
    {
        return PurchaseInvoice::query()
            ->where('purchase_invoices.status', '!=', PurchaseInvoiceStatus::Draft->value)
            ->where('purchase_invoices.status', '!=', PurchaseInvoiceStatus::Cancelled->value)
            ->whereBetween('purchase_invoices.invoice_date', [$this->start->toDateString(), $this->end->toDateString()]);
    }
}
