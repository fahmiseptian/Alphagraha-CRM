@extends('layouts.app')
@section('title', 'Purchase Orders — ' . $opportunity->name)

@push('styles')
<style>
    .po-detail { container: purchase-orders / inline-size; }
    .po-detail .po-row { padding: 1rem; gap: .75rem; overflow-wrap: anywhere; }
    .po-detail .po-facts { align-items: center; row-gap: .4rem; }
    .po-detail .po-facts + p { margin-top: .4rem; color: #64748b; }
    .po-detail .po-value {
        margin-left: auto;
        color: #0f172a;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }
    .po-detail .po-value small { color: #64748b; font-weight: 400; }
    .po-detail .po-row > div:last-child { border-left: 1px solid #e2e8f0; padding-left: .5rem; }
    .po-detail .po-approval {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr));
        gap: 1rem;
        margin-top: .75rem;
        padding: .75rem;
        background: #f8fafc;
        border-color: #e2e8f0;
    }
    .po-approval form { min-width: 0; flex-wrap: wrap; }
    .po-approval form > div, .po-approval form > input { min-width: 0; flex: 1 1 9rem; }
    .po-approval button { min-height: 2.5rem; justify-content: center; }
    @container purchase-orders (max-width: 680px) {
        .po-detail .po-row { flex-wrap: wrap; padding: .75rem; gap: .5rem; }
        .po-detail .po-row > div:last-child {
            width: 100%;
            justify-content: flex-end;
            border: 0;
            border-top: 1px solid #f1f5f9;
            padding: .5rem 0 0;
        }
        .po-detail .po-value { margin-left: 0; flex-basis: 100%; }
        .po-approval button { flex-grow: 1; }
    }
</style>
@endpush

@section('content')
    @php
        $poCount = $opportunity->purchaseOrders->count();
        $currency = $opportunity->amount_currency ?: 'IDR';
        $customerName = $opportunity->account?->name;
        $salesName = $opportunity->assignedUser?->display_name;
        $totalTransaksi = 0.0;
        $totalDiskonTambahan = 0.0;
        foreach ($opportunity->salesOrders as $so) {
            $payload = is_string($so->agc_payload)
                ? json_decode($so->agc_payload, true)
                : ($so->agc_payload ?? []);

            $totalTransaksi += (float) ($payload['grand_total'] ?? 0);
            $totalDiskonTambahan += (float) ($payload['discount_price'] ?? 0);
        }

        if ($poCount > 0) {
            $statusPayment = $opportunity->salesOrders
                ->map(function ($so) {
                    $payment = $so->payment;
                    $lower = mb_strtolower($payment);

                    if (in_array($lower, ['cash', 'cbd'], true) || preg_match('/^top0$/i', $payment)) {
                        $paymentLabel = 'CBD';
                    } elseif ($lower === 'cod') {
                        $paymentLabel = 'COD';
                    } elseif (preg_match('/^top(\d+)$/i', $payment, $m)) {
                        $paymentLabel = 'TOP ' . $m[1];
                    } else {
                        $paymentLabel = strtoupper($payment);
                    }

                    return $so->number . ' - ' . $paymentLabel;
                });
        }
    @endphp

    <x-page-header title="Purchase Orders" class="flex-wrap">
        <x-slot:actions>
            @if (auth()->user()?->canViewPurchaseOrderLogs())
                <x-btn href="{{ route('purchase-order-logs.index') }}" variant="secondary" icon="bi-journal-check">Log
                    PO</x-btn>
            @endif
            @if ($backUrl ?? null)
                <x-btn :href="$backUrl" variant="secondary" icon="bi-arrow-left">Kembali ke SO</x-btn>
            @else
                <x-btn href="{{ route('purchase-orders.index') }}" variant="secondary" icon="bi-arrow-left">Daftar PO</x-btn>
            @endif
            <x-btn href="{{ route('opportunities.show', $opportunity) }}" variant="ghost"
                icon="bi-briefcase">Opportunity</x-btn>
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button" @click="open = !open"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    <i class="bi bi-eye"></i> Laporan
                    <i class="bi bi-chevron-down text-xs"></i>
                </button>
                <div x-show="open" x-cloak
                    class="absolute right-0 z-30 mt-1 w-72 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
                    <p
                        class="border-b border-slate-100 px-3 py-2 text-[11px] font-medium uppercase tracking-wider text-slate-400">
                        Preview / PDF
                    </p>
                    <div class="flex items-center gap-1 px-2 py-1.5 hover:bg-slate-50">
                        <a href="{{ route('opportunities.purchase-orders.preview', $opportunity) }}" target="_blank"
                            class="flex min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-slate-700">
                            <i class="bi bi-collection text-slate-400"></i>
                            <span class="truncate">Keseluruhan</span>
                        </a>
                        <a href="{{ route('opportunities.purchase-orders.pdf', $opportunity) }}"
                            class="rounded p-1.5 text-red-500 hover:bg-red-50" title="PDF keseluruhan">
                            <i class="bi bi-file-earmark-pdf"></i>
                        </a>
                    </div>
                    @foreach (($opportunity->salesOrders ?? collect()) as $soOpt)
                        <div class="flex items-center gap-1 border-t border-slate-50 px-2 py-1.5 hover:bg-slate-50">
                            <a href="{{ route('opportunities.purchase-orders.preview', ['opportunity' => $opportunity, 'sales_order_id' => $soOpt->id]) }}"
                                target="_blank"
                                class="flex min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-slate-700">
                                <i class="bi bi-receipt text-slate-400"></i>
                                <span class="truncate">Per SO · {{ $soOpt->displayNumber() }}</span>
                            </a>
                            <a href="{{ route('opportunities.purchase-orders.pdf', ['opportunity' => $opportunity, 'sales_order_id' => $soOpt->id]) }}"
                                class="rounded p-1.5 text-red-500 hover:bg-red-50" title="PDF {{ $soOpt->displayNumber() }}">
                                <i class="bi bi-file-earmark-pdf"></i>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-slot:actions>
    </x-page-header>

    <section class="mb-5 rounded-xl border border-slate-200 bg-white shadow-sm" aria-label="Ringkasan transaksi">
        <div class="flex flex-wrap items-center gap-x-8 gap-y-4 p-5">
            <div class="min-w-0 flex-auto [overflow-wrap:anywhere]">
                <h3 class="font-semibold text-slate-900">{{ $opportunity->name }}</h3>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600">
                    @if ($customerName)<span><i class="bi bi-building mr-1"></i> {{ $customerName }}</span>@endif
                    @if ($salesName)<span><i class="bi bi-person mr-1"></i> Sales: {{ $salesName }}</span>@endif
                </div>
            </div>
            @if ($poCount)
                <div>
                    <p class="text-xs text-slate-500">Jumlah PO</p>
                    <p class="font-semibold text-slate-900">{{ $poCount }}</p>
                </div>
                @if ($totalDiskonTambahan > 0)
                    <div>
                        <p class="text-xs text-slate-500">Diskon tambahan</p>
                        <p class="font-semibold tabular-nums">{{ money($totalDiskonTambahan, $currency) }}</p>
                    </div>
                @endif
                <div>
                    <p class="text-xs text-slate-500">Total Sales Order</p>
                    <p class="text-lg font-semibold tabular-nums text-brand-700">{{ money($totalTransaksi, $currency) }}</p>
                </div>
            @endif
        </div>
        @if ($poCount && $statusPayment->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-5 py-3 text-xs text-slate-600">
                <span class="mr-1 font-medium">Pembayaran</span>
                @foreach ($statusPayment as $payment)
                    <span class="rounded-md bg-slate-100 px-2 py-1">{{ $payment }}</span>
                @endforeach
            </div>
        @endif
    </section>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="po-detail">
        @include('opportunities._purchase_orders', ['poStandalone' => true])
    </div>
@endsection
