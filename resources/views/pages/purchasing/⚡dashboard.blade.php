<?php

use App\Support\Kpi\PurchasingKpis;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Purchasing Dashboard')] class extends Component {
    #[Url]
    public string $period = '';

    public function mount(): void
    {
        $this->normalize();
    }

    public function updated(): void
    {
        $this->normalize();
    }

    protected function normalize(): void
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->period) !== 1) {
            $this->period = now()->format('Y-m');
        }
    }

    public function shiftPeriod(int $months): void
    {
        $this->period = $this->periodStart()->addMonthsNoOverflow($months)->format('Y-m');
    }

    protected function periodStart(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->period.'-01')->startOfDay();
    }

    #[Computed]
    public function kpis(): PurchasingKpis
    {
        $start = $this->periodStart();

        return new PurchasingKpis($start, $start->copy()->endOfMonth());
    }

    #[Computed]
    public function periodLabel(): string
    {
        return $this->periodStart()->translatedFormat('F Y');
    }

    #[Computed]
    public function attention(): array
    {
        return PurchasingKpis::attention(now());
    }

    #[Computed]
    public function materialStockStatus(): Collection
    {
        return PurchasingKpis::materialStockStatus();
    }

    #[Computed]
    public function spend(): string
    {
        return $this->kpis->spend();
    }

    #[Computed]
    public function totalOrders(): int
    {
        return $this->kpis->totalOrders();
    }

    #[Computed]
    public function supplierTotals(): Collection
    {
        return $this->kpis->supplierTotals();
    }

    public function formatRupiah(string|float $amount): string
    {
        $prefix = (float) $amount < 0 ? '−Rp ' : 'Rp ';

        return $prefix.number_format(abs((float) $amount), 0, ',', '.');
    }

    public function formatQuantity(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    public function formatQty(string|float $value): string
    {
        $formatted = number_format((float) $value, 2, ',', '.');

        return str_ends_with($formatted, ',00') ? substr($formatted, 0, -3) : rtrim($formatted, '0');
    }

    public function formatPercent(?float $value): string
    {
        return $value === null ? '—' : number_format($value, 1, ',', '.').'%';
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

@php($cardSub = 'mt-0.5 text-xs text-zinc-500 dark:text-zinc-400')
@php($tileLabel = 'min-h-8 text-xs font-medium leading-4 text-zinc-500 dark:text-zinc-400')
@php($tileNote = 'mt-1 text-xs leading-4 text-zinc-500 dark:text-zinc-400')

<section class="viz-root w-full max-w-6xl mx-auto">
    <div class="flex flex-wrap items-start justify-between gap-4 motion-safe:animate-fade-slide-up">
        <div>
            <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-zinc-900 dark:text-white leading-tight">{{ __('Purchasing Dashboard') }}</h1>
            <div class="w-10 h-0.5 mt-2 rounded-full bg-accent"></div>
        </div>
        @can('reports.purchasing')
            <a href="{{ route('purchasing.reports.index') }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs font-medium text-accent hover:underline underline-offset-2">
                {{ __('Open reports') }} <flux:icon.arrow-right variant="micro" class="size-3.5" />
            </a>
        @endcan
    </div>

    <div class="mt-5 flex flex-wrap items-center gap-2 motion-safe:animate-fade-slide-up" style="animation-delay: 20ms;">
        <span class="text-xs font-medium text-zinc-600 dark:text-zinc-400 me-1">{{ __('Period') }}</span>
        <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="shiftPeriod(-1)" :aria-label="__('Previous month')" class="active:scale-[0.95]" />
        <div class="w-44">
            <flux:input size="sm" type="month" wire:model.live="period" :aria-label="__('Period')" />
        </div>
        <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="shiftPeriod(1)" :aria-label="__('Next month')" class="active:scale-[0.95]" />
        @if ($period !== now()->format('Y-m'))
            <flux:button size="sm" variant="ghost" wire:click="$set('period', '{{ now()->format('Y-m') }}')" class="active:scale-[0.95]">{{ __('This month') }}</flux:button>
        @endif
    </div>

    <div wire:loading.class="opacity-50" wire:target="period,shiftPeriod" class="transition-opacity">
        @php($a = $this->attention)
        @php($overdueCount = $a['overdue']->count())
        @php($lowStockCount = $this->materialStockStatus->whereIn('status', ['below', 'near'])->count())
        <div class="mt-6 grid grid-cols-2 sm:grid-cols-3 rounded-xl border border-zinc-200 dark:border-white/10 bg-white dark:bg-zinc-900 divide-x divide-y sm:divide-y-0 divide-zinc-100 dark:divide-white/5 motion-safe:animate-fade-slide-up" style="animation-delay: 40ms;">
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Total PO') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $this->formatQuantity($this->totalOrders) }}</p>
                <p class="{{ $tileNote }}">{{ __('Purchase orders created this period.') }}</p>
            </div>
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Pending approval') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $this->formatQuantity($a['pending_approval']) }}</p>
                <p class="{{ $tileNote }}">{{ __('Purchase orders waiting on Manager.') }}</p>
            </div>
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Overdue deliveries') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold {{ $overdueCount > 0 ? 'text-red-700 dark:text-red-400' : 'text-zinc-900 dark:text-white' }}">{{ $this->formatQuantity($overdueCount) }}</p>
                <p class="{{ $tileNote }}">{{ __('Past their expected delivery date.') }}</p>
            </div>
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Requisitions awaiting purchase') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $this->formatQuantity($a['requisitions_submitted']) }}</p>
                <p class="{{ $tileNote }}">{{ __('Submitted, not yet turned into a PO.') }}</p>
            </div>
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Spend this period') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $this->formatRupiah($this->spend) }}</p>
                <p class="{{ $tileNote }}">{{ __(':count invoiced suppliers', ['count' => $this->supplierTotals->count()]) }}</p>
            </div>
            <div class="px-4 sm:px-5 py-4">
                <p class="{{ $tileLabel }}">{{ __('Materials needing attention') }}</p>
                <p class="mt-1.5 font-display text-2xl font-semibold {{ $lowStockCount > 0 ? 'text-red-700 dark:text-red-400' : 'text-zinc-900 dark:text-white' }}">{{ $this->formatQuantity($lowStockCount) }}</p>
                <p class="{{ $tileNote }}">{{ __('At or nearing their reorder point.') }}</p>
            </div>
        </div>

        @php($attentionItems = array_filter([
            ['count' => $a['pending_approval'], 'label' => __('purchase orders waiting for approval'), 'href' => route('purchasing.orders.list', ['status' => 'pending_approval']), 'tone' => 'amber'],
            ['count' => $a['overdue']->count(), 'label' => __('purchase orders past their expected delivery date'), 'href' => route('purchasing.orders.list'), 'tone' => 'red'],
            ['count' => $a['rejected'], 'label' => __('rejected purchase orders still sitting unresolved'), 'href' => route('purchasing.orders.list', ['status' => 'rejected']), 'tone' => 'amber'],
            ['count' => $a['requisitions_submitted'], 'label' => __('purchase requisitions submitted, not yet purchased'), 'href' => route('purchasing.requisitions.list'), 'tone' => 'amber'],
            ['count' => $a['draft_invoices'], 'label' => __('purchase invoices still in draft'), 'href' => Gate::allows('purchasing.invoice') ? route('accounting.purchase-invoices.list', ['status' => 'draft']) : null, 'tone' => 'zinc'],
            ['count' => $a['draft_returns'], 'label' => __('purchase returns still in draft'), 'href' => route('purchasing.returns.list'), 'tone' => 'zinc'],
        ], fn ($item) => $item['count'] > 0))

        <div class="mt-6 motion-safe:animate-fade-slide-up" style="animation-delay: 60ms;">
            <h2 class="text-xs font-bold uppercase tracking-widest text-zinc-700 dark:text-zinc-300">{{ __('Needs attention') }}</h2>
            <p class="{{ $cardSub }}">{{ __('Right now, across all suppliers.') }}</p>
            <div class="mt-3 rounded-xl border border-zinc-200 dark:border-white/10 bg-white dark:bg-zinc-900 divide-y divide-zinc-100 dark:divide-white/5">
                @forelse ($attentionItems as $item)
                    @php($dot = ['red' => 'bg-red-500', 'amber' => 'bg-amber-500', 'zinc' => 'bg-zinc-400'][$item['tone']])
                    <div class="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                        <span class="flex items-center gap-2.5 text-zinc-700 dark:text-zinc-300">
                            <span class="size-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                            <span><span class="font-semibold text-zinc-900 dark:text-white">{{ $item['count'] }}</span> {{ $item['label'] }}</span>
                        </span>
                        @if ($item['href'])
                            <a href="{{ $item['href'] }}" wire:navigate class="shrink-0 text-xs font-medium text-accent hover:underline underline-offset-2">{{ __('Open') }}</a>
                        @endif
                    </div>
                    @if ($item['tone'] === 'red')
                        <div class="px-4 pb-3 -mt-1 flex flex-wrap gap-1.5">
                            @foreach ($a['overdue']->take(6) as $po)
                                <a href="{{ route('purchasing.orders.show', $po) }}" wire:navigate class="inline-flex items-center gap-1 rounded-full border border-red-200 dark:border-red-500/20 bg-red-50 dark:bg-red-500/10 px-2 py-0.5 text-[11px] text-red-700 dark:text-red-400 hover:underline">
                                    <span class="font-data">{{ $po->po_number }}</span> · {{ $po->supplier->supplier_name }} · {{ $po->expected_delivery_date->format('d/m') }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                @empty
                    <div class="flex items-center gap-2 px-4 py-3 text-sm text-zinc-500 dark:text-zinc-400">
                        <flux:icon.check-circle variant="micro" class="size-4 text-green-600 dark:text-green-400" />{{ __('Nothing needs attention right now.') }}
                    </div>
                @endforelse
            </div>
        </div>

        @php($statusMeta = [
            'below' => ['label' => __('Below reorder point'), 'badge' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-500/10 dark:text-red-400 dark:border-red-500/20', 'row' => 'bg-red-50/40 dark:bg-red-500/[0.04]'],
            'near' => ['label' => __('Nearing reorder point'), 'badge' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/20', 'row' => ''],
            'ok' => ['label' => __('OK'), 'badge' => 'bg-green-50 text-green-700 border-green-200 dark:bg-green-500/10 dark:text-green-400 dark:border-green-500/20', 'row' => ''],
        ])
        <div class="mt-6 motion-safe:animate-fade-slide-up" style="animation-delay: 70ms;">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-widest text-zinc-700 dark:text-zinc-300">{{ __('Raw material stock status') }}</h2>
                    <p class="{{ $cardSub }}">{{ __('Current stock vs. reorder point, right now. "Nearing" = within one safety-stock buffer of the trigger.') }}</p>
                </div>
                <div class="flex items-center gap-3">
                    @can('viewAny', \App\Models\Product::class)
                        <a href="{{ route('management.products.safety-stock') }}" wire:navigate class="text-xs font-medium text-accent hover:underline underline-offset-2">{{ __('Calculate safety stock & reorder point') }}</a>
                    @endcan
                    @can('purchasing.stock.view')
                        <flux:button size="sm" variant="filled" icon="arrow-top-right-on-square" :href="route('purchasing.stock.list')" wire:navigate class="active:scale-[0.95]">{{ __('View full catalog') }}</flux:button>
                    @endcan
                </div>
            </div>
            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @forelse ($this->materialStockStatus->take(6) as $row)
                    @php($meta = $statusMeta[$row['status']])
                    @php($p = $row['product'])
                    <div wire:key="stock-{{ $p->id }}" class="rounded-xl bg-white dark:bg-zinc-900 shadow-lg shadow-zinc-900/10 dark:shadow-black/40 p-4 flex flex-col gap-3">
                        <div class="min-w-0">
                            <p class="font-data text-[11px] text-accent">{{ $p->product_code }}</p>
                            <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200 leading-snug truncate" title="{{ $p->product_name }}">{{ $p->product_name }}</p>
                        </div>
                        <div class="flex items-end justify-between gap-2">
                            <div>
                                <p class="text-[10px] uppercase tracking-wide text-zinc-400 dark:text-zinc-500">{{ __('Current stock') }}</p>
                                <p class="font-data text-lg font-semibold tabular-nums whitespace-nowrap {{ $row['status'] === 'below' ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-white' }}">{{ $this->formatQty($row['current_stock']) }} <span class="text-xs font-normal text-zinc-400 dark:text-zinc-500">{{ $p->unit_of_measure }}</span></p>
                            </div>
                            <div class="text-right">
                                <p class="text-[10px] uppercase tracking-wide text-zinc-400 dark:text-zinc-500">{{ __('Reorder point') }}</p>
                                <p class="font-data text-xs tabular-nums text-zinc-500 dark:text-zinc-400 whitespace-nowrap">{{ $this->formatQty($row['reorder_point']) }} {{ $p->unit_of_measure }}</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-full border px-2 py-0.5 text-[11px] {{ $meta['badge'] }}">{{ $meta['label'] }}</span>
                            @if ($row['status'] === 'below')
                                @can('create', \App\Models\PurchaseOrder::class)
                                    <a href="{{ route('purchasing.orders.create', $row['single_supplier_id'] ? ['supplier' => $row['single_supplier_id'], 'product' => $p->id] : []) }}" wire:navigate class="shrink-0 text-xs font-medium text-accent hover:underline underline-offset-2">{{ __('Create PO') }}</a>
                                @endcan
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="col-span-full py-12 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ __('No active raw materials.') }}</div>
                @endforelse
            </div>
        </div>

    </div>
</section>
