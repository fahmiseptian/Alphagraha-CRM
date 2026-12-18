@extends('layouts.app')
@section('title', 'Customer Category Analytic')

@section('content')
<div data-live-region="header">
    <x-page-header title="Customer Category Analytic" description="Analisis kategori customer dan jumlah deal berdasarkan sales, tahun, dan kuartal." />
</div>

<x-card class="mb-5">
    <form method="GET" action="{{ route('customers.category-analytic') }}" class="grid grid-cols-1 items-end gap-4 md:grid-cols-4">
        <div>
            <label for="sales_id" class="crm-label">Sales</label>
            <select id="sales_id" name="sales_id" class="select2 select2-search w-full" data-placeholder="Pilih sales" @required(!auth()->user()->isSales()) @disabled(auth()->user()->isSales())>
                <option value="">Pilih sales dahulu</option>
                @unless (auth()->user()->isSales())
                    <option value="__unassigned__" @selected($salesId === '__unassigned__')>Belum di-assign</option>
                @endunless
                @foreach ($salesUsers as $salesUser)
                    <option value="{{ $salesUser->id }}" @selected($salesId === (string) $salesUser->id)>{{ $salesUser->display_name }}</option>
                @endforeach
            </select>
            @if (auth()->user()->isSales())
                <input type="hidden" name="sales_id" value="{{ $salesId }}">
            @endif
        </div>
        <div>
            <label for="year" class="crm-label">Tahun</label>
            <select id="year" name="year" class="select2 select2-compact w-full">
                @for ($optionYear = now()->year + 1; $optionYear >= 2015; $optionYear--)
                    <option value="{{ $optionYear }}" @selected($year === $optionYear)>{{ $optionYear }}</option>
                @endfor
            </select>
        </div>
        <div>
            <label for="quarter" class="crm-label">Kuartal</label>
            <select id="quarter" name="quarter" class="select2 select2-compact w-full">
                <option value="all" @selected($quarter === 'all')>All (Q1–Q4)</option>
                @foreach (['1' => 'Q1 · Jan–Mar', '2' => 'Q2 · Apr–Jun', '3' => 'Q3 · Jul–Sep', '4' => 'Q4 · Okt–Des'] as $value => $label)
                    <option value="{{ $value }}" @selected($quarter === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                <i class="bi bi-search"></i> Tampilkan Analitik
            </button>
        </div>
    </form>
</x-card>

@if (!$hasFilters)
    <x-card>
        <div class="py-10 text-center">
            <i class="bi bi-person-lines-fill text-3xl text-slate-300"></i>
            <h2 class="mt-3 font-semibold text-slate-800">Pilih sales untuk memulai</h2>
            <p class="mt-1 text-sm text-slate-500">Pilih sales, tahun, dan kuartal untuk melihat kategori customer teratas.</p>
        </div>
    </x-card>
@else
    @php
        $selectedSales = $salesUsers->firstWhere('id', $salesId);
        $periodLabel = $quarter === 'all' ? 'Q1–Q4' : 'Q'.$quarter;
        $maxTopDeals = max(1, (int) $topCustomers->max('deal_count'));
        $metrics = ['open_count' => 'Opportunity', 'won_count' => 'Close Won', 'lost_count' => 'Close Lost', 'activity_count' => 'Activity'];
        $categoryCounts = $allCategories->keyBy('category_name');
        $chartColors = ['#2563eb', '#06b6d4', '#8b5cf6', '#f59e0b', '#10b981', '#f43f5e', '#64748b', '#84cc16'];
        $pieStops = [];
        $pieLegend = [];
        $angle = 0.0;
        foreach ($allCategories as $index => $category) {
            $share = $totalCustomers > 0 ? ((int) $category->customer_count / $totalCustomers) * 100 : 0;
            $endAngle = $angle + $share;
            $color = $chartColors[$index % count($chartColors)];
            $pieStops[] = $color.' '.$angle.'% '.$endAngle.'%';
            $pieLegend[] = ['name' => $category->category_name, 'count' => (int) $category->customer_count, 'share' => $share, 'color' => $color];
            $angle = $endAngle;
        }
        $pieStyle = $pieStops ? 'conic-gradient('.implode(', ', $pieStops).')' : 'conic-gradient(#e2e8f0 0% 100%)';
    @endphp

    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-card class="bg-gradient-to-br from-brand-50 to-white"><div class="text-xs font-semibold uppercase tracking-wide text-brand-700">Sales</div><div class="mt-2 text-lg font-bold text-slate-900">{{ $selectedSales?->display_name ?? ($salesId === '__unassigned__' ? 'Belum di-assign' : '—') }}</div><div class="mt-1 text-xs text-slate-500">{{ $year }} · {{ $periodLabel }}</div></x-card>
        <x-card><div class="flex items-center justify-between"><div><div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Customer dipegang</div><div class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($totalCustomers) }}</div></div><span class="flex h-12 w-12 items-center justify-center rounded-xl bg-sky-50 text-sky-700"><i class="bi bi-buildings text-xl"></i></span></div><div class="mt-2 text-xs text-slate-500">Termasuk customer tanpa deal</div></x-card>
        <x-card><div class="flex items-center justify-between"><div><div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total deal</div><div class="mt-2 text-3xl font-bold text-slate-900">{{ number_format($totalDeals) }}</div></div><span class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><i class="bi bi-briefcase text-xl"></i></span></div><div class="mt-2 text-xs text-slate-500">Deal dengan tanggal pada periode terpilih</div></x-card>
    </div>

    <div class="mb-5 grid grid-cols-1 gap-5 xl:grid-cols-2">
        <x-card>
            <div class="mb-5"><h2 class="text-base font-bold text-slate-900">Sebaran kategori customer</h2><p class="mt-1 text-sm text-slate-500">Persentase berdasarkan seluruh customer yang dipegang sales.</p></div>
            @if ($totalCustomers > 0)
                <div class="flex flex-col items-center gap-6 sm:flex-row sm:items-start">
                    <div class="relative h-48 w-48 shrink-0 rounded-full shadow-inner" style="background: {{ $pieStyle }}" role="img" aria-label="Diagram lingkaran sebaran customer berdasarkan kategori">
                        <div class="absolute inset-[28%] flex flex-col items-center justify-center rounded-full bg-white text-center shadow-sm"><span class="text-2xl font-bold text-slate-900">{{ number_format($totalCustomers) }}</span><span class="text-[10px] uppercase tracking-wide text-slate-500">customer</span></div>
                    </div>
                    <div class="max-h-64 w-full flex-1 space-y-2 overflow-y-auto pr-1">
                        @foreach ($pieLegend as $item)
                            <div class="flex items-center gap-2 text-sm"><span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $item['color'] }}"></span><span class="min-w-0 flex-1 truncate text-slate-700" title="{{ $item['name'] }}">{{ $item['name'] }}</span><span class="shrink-0 tabular-nums text-slate-500">{{ number_format($item['count']) }}</span><span class="w-12 shrink-0 text-right font-semibold tabular-nums text-slate-800">{{ number_format($item['share'], 1) }}%</span></div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="py-12 text-center text-sm text-slate-500">Sales ini belum memegang customer.</div>
            @endif
        </x-card>

        <x-card>
            <div class="mb-5"><h2 class="text-base font-bold text-slate-900">Top 5 customer berdasarkan deal</h2><p class="mt-1 text-sm text-slate-500">Jumlah deal pada {{ $year }} · {{ $periodLabel }}.</p></div>
            @if ($topCustomers->isEmpty())
                <div class="py-12 text-center text-sm text-slate-500">Belum ada deal pada periode ini.</div>
            @else
                <div class="space-y-4">
                    @foreach ($topCustomers as $index => $customer)
                        @php $share = $totalDeals > 0 ? ($customer->deal_count / $totalDeals) * 100 : 0; @endphp
                        <div class="grid grid-cols-[2rem_minmax(0,1fr)_4rem] items-center gap-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg {{ $index === 0 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }} text-sm font-bold">{{ $index + 1 }}</span>
                            <div class="min-w-0"><div class="truncate text-sm font-semibold text-slate-800" title="{{ $customer->name }}">{{ $customer->name }}</div><div class="mt-1 flex items-center gap-2"><div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ min(100, ($customer->deal_count / $maxTopDeals) * 100) }}%"></div></div><span class="w-10 text-right text-[11px] tabular-nums text-slate-500">{{ number_format($share, 1) }}%</span></div><div class="mt-0.5 text-xs text-slate-500">{{ $customer->industry ?: 'Tidak dikategorikan' }}</div></div>
                            <div class="text-right"><div class="text-xl font-bold tabular-nums text-slate-900">{{ number_format($customer->deal_count) }}</div><div class="text-[11px] text-slate-500">deal</div></div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>

    <section class="mb-5">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div><h2 class="text-lg font-bold text-slate-900">Customer per kategori teratas</h2><p class="mt-1 text-sm text-slate-500">Opportunity mencakup Prospecting hingga Negotiation. Opportunity, Close Won, dan Close Lost mengikuti tanggal penutupan, sedangkan Activity mengikuti tanggal dibuat.</p></div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $allCategories->count() }} kategori</span>
        </div>

        @if ($topCategories->isEmpty())
            <x-card><div class="py-10 text-center text-sm text-slate-500">Belum ada customer untuk sales ini.</div></x-card>
        @else
            <div class="grid grid-cols-1 items-start gap-4 2xl:grid-cols-2">
                @foreach ($topCategories as $index => $category)
                    <x-card :padding="false" class="overflow-hidden">
                        <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                            <div class="flex min-w-0 items-center gap-3"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg {{ $index === 0 ? 'bg-amber-100 text-amber-800' : 'bg-brand-50 text-brand-700' }} text-sm font-bold">{{ $index + 1 }}</span><div class="min-w-0"><h3 class="truncate text-sm font-bold text-slate-900" title="{{ $category->category_name }}">{{ $category->category_name }}</h3>
                                <p class="flex flex-wrap gap-x-2 text-xs text-slate-500">
                                    <span>{{ number_format($category->customer_count) }} customer</span>
                                    @foreach ($metrics as $field => $label)
                                        <span>{{ number_format($category->$field) }} {{ $label }}</span>
                                    @endforeach
                                </p>
                            </div></div>
                            <div class="shrink-0 text-right"><div class="text-[10px] text-slate-400">Menampilkan {{ number_format(min(10, $category->customer_count)) }} dari {{ number_format($category->customer_count) }}</div><a href="{{ route('customers.category-analytic', ['sales_id' => $salesId, 'year' => $year, 'quarter' => $quarter, 'category' => $category->category_name]) }}" class="text-xs font-semibold text-brand-700 hover:underline">Lihat semua</a></div>
                        </div>
                        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-white text-left text-[10px] uppercase tracking-wide text-slate-400">
                            <tr><th class="px-3 py-2">No</th><th class="min-w-[9rem] px-3 py-2">Nama</th>
                                @foreach ($metrics as $label)
                                    <th class="whitespace-nowrap px-2 py-2 text-right">{{ $label }}</th>
                                @endforeach
                            </tr></thead><tbody class="divide-y divide-slate-100">
                            @foreach ($category->customers as $customerIndex => $customer)
                                <tr class="hover:bg-slate-50"><td class="px-3 py-2.5 text-slate-400">{{ $customerIndex + 1 }}</td><td class="max-w-0 px-3 py-2.5"><a href="{{ route('customers.show', $customer->id) }}" class="block truncate font-medium text-slate-700 hover:text-brand-700 hover:underline" title="{{ $customer->name }}">{{ $customer->name }}</a></td>
                                    @foreach ($metrics as $field => $label)
                                        <td class="px-2 py-2.5 text-right font-semibold tabular-nums text-slate-700">{{ number_format($customer->$field) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody></table></div>
                    </x-card>
                @endforeach
            </div>
        @endif
    </section>

    <x-card>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-slate-900">Cari kategori lain</h2>
                <p class="mt-1 text-sm text-slate-500">Daftar mencakup seluruh kategori customer, meskipun sales terpilih belum memilikinya.</p>
            </div>
            @if ($categoryOptions->isNotEmpty())
                <form method="GET" action="{{ route('customers.category-analytic') }}" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    <input type="hidden" name="sales_id" value="{{ $salesId }}">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="hidden" name="quarter" value="{{ $quarter }}">
                    <select name="category" class="select2 select2-search w-full sm:min-w-72" data-placeholder="Cari semua kategori..." required>
                        <option value="">Pilih kategori</option>
                        @foreach ($categoryOptions as $categoryName)
                            @php $categoryCount = (int) ($categoryCounts->get($categoryName)?->customer_count ?? 0); @endphp
                            <option value="{{ $categoryName }}" @selected($selectedCategory === $categoryName)>{{ $categoryName }} · {{ number_format($categoryCount) }} customer</option>
                        @endforeach
                    </select>
                    <button class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cari</button>
                </form>
            @endif
        </div>

        @if ($selectedCategory !== '')
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-4 py-3">
                <div class="text-sm text-slate-600">Kategori: <strong class="text-slate-900">{{ $selectedCategory }}</strong></div>
                <div class="flex flex-wrap gap-x-3 text-sm font-semibold text-slate-700">
                    <span>{{ number_format($selectedCustomers->count()) }} customer</span>
                    @foreach ($metrics as $field => $label)
                        <span>{{ number_format($selectedCustomers->sum($field)) }} {{ $label }}</span>
                    @endforeach
                </div>
            </div>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">No</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Kategori</th>
                            @foreach ($metrics as $label)
                                <th class="whitespace-nowrap px-4 py-3 text-right">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($selectedCustomers as $index => $customer)
                            <tr class="hover:bg-slate-50"><td class="px-4 py-3 text-slate-400">{{ $index + 1 }}</td><td class="px-4 py-3 font-medium text-slate-800"><a href="{{ route('customers.show', $customer->id) }}" class="hover:text-brand-700 hover:underline">{{ $customer->name }}</a></td><td class="px-4 py-3 text-slate-600">{{ $customer->industry ?: 'Tidak dikategorikan' }}</td>
                                @foreach ($metrics as $field => $label)
                                    <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-800">{{ number_format($customer->$field) }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Tidak ada customer pada kategori ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="rounded-lg border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500">Pilih kategori untuk melihat seluruh customer di dalamnya.</div>
        @endif
    </x-card>
@endif
@endsection
