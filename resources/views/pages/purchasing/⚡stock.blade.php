<?php

use App\Enums\Direction;
use App\Models\InventoryLot;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Support\Kpi\PurchasingKpis;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Raw Material Stock')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $sort = '';

    public function mount(): void
    {
        Gate::authorize('purchasing.stock.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingSort(): void
    {
        $this->resetPage();
    }

    protected function filtered(): Collection
    {
        $rows = PurchasingKpis::materialStockStatus();

        $term = mb_strtolower(trim($this->search));

        if ($term !== '') {
            $rows = $rows->filter(function (array $row) use ($term) {
                return str_contains(mb_strtolower($row['product']->product_name), $term)
                    || str_contains(mb_strtolower($row['product']->product_code), $term);
            })->values();
        }

        return match ($this->sort) {
            'stock_desc' => $rows->sortByDesc(fn (array $row) => (float) $row['current_stock'])->values(),
            'stock_asc' => $rows->sortBy(fn (array $row) => (float) $row['current_stock'])->values(),
            default => $rows,
        };
    }

    #[Computed]
    public function materials(): LengthAwarePaginator
    {
        $rows = $this->filtered();
        $perPage = 20;
        $page = $this->getPage();

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }

    /**
     * Current, undrawn lots for the materials on this page, oldest first -
     * the order they'll actually be drawn in (FIFO) the next time stock
     * moves out.
     */
    #[Computed]
    public function lots(): Collection
    {
        $productIds = collect($this->materials->items())->map(fn (array $row) => $row['product']->id);

        return InventoryLot::whereIn('product_id', $productIds)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->groupBy('product_id');
    }

    /**
     * Stock movement history for the materials on this page, oldest first -
     * one row per economic event (not per lot), so a single consumption
     * that FIFO happened to split across several lots still shows as one
     * line with its true combined quantity and value.
     */
    #[Computed]
    public function movements(): Collection
    {
        $productIds = collect($this->materials->items())->map(fn (array $row) => $row['product']->id);

        return StockMovement::whereIn('product_id', $productIds)
            ->with('inventoryLot')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => $rows
                ->groupBy(fn (StockMovement $m) => $m->reference_type.'|'.$m->reference_id.'|'.$m->direction->value)
                ->map(fn (Collection $group) => [
                    'date' => $group->first()->created_at,
                    'type' => $group->first()->type,
                    'direction' => $group->first()->direction,
                    'quantity' => $group->reduce(fn (string $c, StockMovement $m) => bcadd($c, (string) $m->quantity, 2), '0'),
                    'value' => $group->reduce(fn (string $c, StockMovement $m) => bcadd($c, (string) $m->total_value, 2), '0'),
                    'lot_numbers' => $group->pluck('inventoryLot.lot_number')->filter()->unique()->implode(', '),
                ])
                ->sortBy('date')
                ->values());
    }

    public function formatQty(string|float $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '.');

        return str_ends_with($formatted, ',00') ? substr($formatted, 0, -3) : rtrim($formatted, '0');
    }

    public function formatRupiah(string|float $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}; ?>

<style>
    @keyframes fade-slide-up {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .motion-safe\:animate-fade-slide-up {
        animation: fade-slide-up .5s cubic-bezier(.16,1,.3,1) backwards;
    }
    @media (prefers-reduced-motion: reduce) {
        .motion-safe\:animate-fade-slide-up { animation: none; }
    }
</style>

@php($statusMeta = [
    'below' => ['label' => __('Below reorder point'), 'badge' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-500/10 dark:text-red-400 dark:border-red-500/20'],
    'near' => ['label' => __('Nearing reorder point'), 'badge' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/20'],
    'ok' => ['label' => __('OK'), 'badge' => 'bg-green-50 text-green-700 border-green-200 dark:bg-green-500/10 dark:text-green-400 dark:border-green-500/20'],
])

<section class="w-full max-w-6xl mx-auto">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('purchasing.dashboard')" wire:navigate>{{ __('Purchasing') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ __('Stock') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="mt-3 motion-safe:animate-fade-slide-up">
        <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-zinc-900 dark:text-white leading-tight">{{ __('Raw Material Stock') }}</h1>
        <div class="w-10 h-0.5 mt-2 rounded-full bg-accent"></div>
        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1.5">{{ __('Current stock vs. reorder point, right now. "Nearing" = within one safety-stock buffer of the trigger.') }}</p>
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-3 motion-safe:animate-fade-slide-up" style="animation-delay: 40ms;">
        <div class="flex-1 min-w-48">
            <flux:input size="sm" icon="magnifying-glass" wire:model.live.debounce.400ms="search" :placeholder="__('Search name or code...')" />
        </div>
        <div class="w-48 sm:w-64">
            <flux:select size="sm" wire:model.live="sort" :placeholder="__('Sort by')">
                <option value="stock_desc">{{ __('Highest stock first') }}</option>
                <option value="stock_asc">{{ __('Lowest stock first') }}</option>
            </flux:select>
        </div>
    </div>

    <div wire:loading.class="opacity-50" wire:target="search,sort,gotoPage,previousPage,nextPage" class="mt-4 transition-opacity motion-safe:animate-fade-slide-up" style="animation-delay: 70ms;">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
            @forelse ($this->materials as $row)
                @php($p = $row['product'])
                @php($meta = $statusMeta[$row['status']])
                <div wire:key="material-{{ $p->id }}" class="rounded-xl bg-white dark:bg-zinc-900 shadow-lg shadow-zinc-900/10 dark:shadow-black/40 p-4 flex flex-col gap-3">
                    <div class="min-w-0">
                        <p class="font-data text-[11px] text-accent">{{ $p->product_code }}</p>
                        <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200 leading-snug truncate" title="{{ $p->product_name }}">{{ $p->product_name }}</p>
                    </div>
                    <div class="flex items-end justify-between gap-2">
                        <div>
                            <p class="text-[10px] uppercase tracking-wide text-zinc-400 dark:text-zinc-500">{{ __('In Stock') }}</p>
                            <p class="font-data text-lg font-semibold tabular-nums whitespace-nowrap {{ $row['status'] === 'below' ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-white' }}">{{ $this->formatQty($row['current_stock']) }} <span class="text-xs font-normal text-zinc-400 dark:text-zinc-500">{{ $p->unit_of_measure }}</span></p>
                        </div>
                        <div class="text-right">
                            <p class="text-[10px] uppercase tracking-wide text-zinc-400 dark:text-zinc-500">{{ __('Reorder point') }}</p>
                            <p class="font-data text-xs tabular-nums text-zinc-500 dark:text-zinc-400 whitespace-nowrap">{{ $this->formatQty($row['reorder_point']) }} {{ $p->unit_of_measure }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                        <div class="flex flex-wrap items-center justify-end gap-x-2 gap-y-1">
                            @if ($row['status'] === 'below')
                                @can('create', PurchaseOrder::class)
                                    <a href="{{ route('purchasing.orders.create', $row['single_supplier_id'] ? ['supplier' => $row['single_supplier_id'], 'product' => $p->id] : []) }}" wire:navigate class="shrink-0 text-xs font-medium text-accent hover:underline underline-offset-2">{{ __('Create PO') }}</a>
                                @endcan
                            @endif
                            @if (($this->lots[$p->id] ?? collect())->isNotEmpty())
                                <flux:modal.trigger name="lots-{{ $p->id }}">
                                    <button type="button" class="shrink-0 text-[11px] font-medium text-accent hover:underline underline-offset-2 cursor-pointer">{{ __('Lots') }} ({{ $this->lots[$p->id]->count() }})</button>
                                </flux:modal.trigger>
                            @endif
                            @if (($this->movements[$p->id] ?? collect())->isNotEmpty())
                                <flux:modal.trigger name="movements-{{ $p->id }}">
                                    <button type="button" class="shrink-0 text-[11px] font-medium text-accent hover:underline underline-offset-2 cursor-pointer">{{ __('History') }} ({{ $this->movements[$p->id]->count() }})</button>
                                </flux:modal.trigger>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ __('No active raw materials.') }}</div>
            @endforelse
        </div>
        <div class="mt-4">{{ $this->materials->links() }}</div>
    </div>

    @foreach ($this->materials as $row)
        @php($p = $row['product'])
        @continue(($this->lots[$p->id] ?? collect())->isEmpty())
        <flux:modal name="lots-{{ $p->id }}" class="max-w-lg">
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Lots') }} · {{ $p->product_name }}</flux:heading>
                    <flux:subheading>{{ __('Oldest first — drawn in this order (FIFO) the next time stock moves out.') }}</flux:subheading>
                </div>
                <div class="rounded-md border border-zinc-200 dark:border-white/10 divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->lots[$p->id] as $lot)
                        <div class="flex items-center justify-between gap-3 px-3 py-2.5 text-xs">
                            <div>
                                <p class="font-data text-zinc-800 dark:text-zinc-200">{{ $lot->lot_number }}</p>
                                <p class="text-zinc-500 dark:text-zinc-400">{{ $lot->received_at->translatedFormat('d M Y') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-data font-medium tabular-nums text-zinc-900 dark:text-white">{{ $this->formatQty($lot->quantity_remaining) }} {{ $p->unit_of_measure }}</p>
                                @can('costs.view')
                                    <p class="font-data text-[11px] tabular-nums text-zinc-500 dark:text-zinc-400">{{ $this->formatRupiah($lot->unit_cost) }}/{{ $p->unit_of_measure }}</p>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </flux:modal>
    @endforeach

    @foreach ($this->materials as $row)
        @php($p = $row['product'])
        @continue(($this->movements[$p->id] ?? collect())->isEmpty())
        <flux:modal name="movements-{{ $p->id }}" class="max-w-lg">
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ __('Stock Movements') }} · {{ $p->product_name }}</flux:heading>
                    <flux:subheading>{{ __('Every inbound and outbound movement, oldest first.') }}</flux:subheading>
                </div>
                <div class="rounded-md border border-zinc-200 dark:border-white/10 divide-y divide-zinc-100 dark:divide-white/5">
                    @foreach ($this->movements[$p->id] as $movement)
                        <div class="flex items-center justify-between gap-3 px-3 py-2.5 text-xs">
                            <div>
                                <p class="text-zinc-800 dark:text-zinc-200">
                                    <span @class(['font-medium', 'text-green-700 dark:text-green-400' => $movement['direction'] === Direction::In, 'text-red-700 dark:text-red-400' => $movement['direction'] === Direction::Out])>{{ $movement['direction'] === Direction::In ? __('In') : __('Out') }}</span>
                                    · {{ $movement['type']->label() }}
                                </p>
                                <p class="text-zinc-500 dark:text-zinc-400">{{ $movement['date']->translatedFormat('d M Y') }} · {{ __('Lot') }} {{ $movement['lot_numbers'] }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-data font-medium tabular-nums text-zinc-900 dark:text-white">{{ $this->formatQty($movement['quantity']) }} {{ $p->unit_of_measure }}</p>
                                @can('costs.view')
                                    <p class="font-data text-[11px] tabular-nums text-zinc-500 dark:text-zinc-400">{{ $this->formatRupiah($movement['value']) }}</p>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </flux:modal>
    @endforeach
</section>
