@extends('layouts.app')
@section('title', 'Customers')

@php
    $filterQuery = array_filter([
        'q' => ($search ?? '') !== '' ? $search : null,
        'assigned_user_id' => ($assignedUserId ?? '') !== '' ? $assignedUserId : null,
        'level' => ($levelFilter ?? '') !== '' ? $levelFilter : null,
        'type' => ($type ?? '') !== '' ? $type : null,
        'industry' => ($industryFilter ?? '') !== '' ? $industryFilter : null,
        'missing_industry' => ($missingIndustry ?? false) ? 1 : null,
    ], fn ($v) => $v !== null && $v !== '');
    $hasFilters = ($search ?? '') !== ''
        || ($assignedUserId ?? '') !== ''
        || ($levelFilter ?? '') !== ''
        || ($type ?? '') !== ''
        || ($industryFilter ?? '') !== ''
        || ($missingIndustry ?? false);
    $sortHref = fn (string $column) => route('customers.index', array_merge($filterQuery, [
        'sort' => $column,
        'direction' => ($sort ?? '') === $column && ($direction ?? '') === 'asc' ? 'desc' : 'asc',
    ]));
@endphp

@section('content')
<div data-live-region="header">
    <x-page-header title="Customers" :description="number_format($accounts->total()) . ' customers'">
        <x-slot:actions>
            <x-btn href="{{ route('customers.export', $filterQuery) }}" variant="secondary" icon="bi-download" title="Ekspor customer sesuai filter yang sedang aktif">Export Excel</x-btn>
            <x-btn href="{{ route('customers.create') }}" icon="bi-plus-lg">New Customer</x-btn>
        </x-slot:actions>
    </x-page-header>
</div>

<x-card class="mb-4" :padding="false">
    <form method="GET" action="{{ route('customers.index') }}" class="crm-opp-filters" id="customer-filter-form">
        @if ($type ?? null)
            <input type="hidden" name="type" value="{{ $type }}">
        @endif

        <div @class([
            'crm-opp-filters__grid',
            'crm-opp-filters__grid--admin' => ($canFilterSales ?? false),
        ])>
            <div class="crm-opp-filters__field">
                <label class="crm-label">Nama Customer</label>
                <div class="crm-search">
                    <i class="bi bi-search"></i>
                    <input type="text" name="q" value="{{ $search }}" id="customer-search-input"
                           placeholder="Ketik nama customer, email, kota, sales..."
                           class="crm-field" autocomplete="off">
                </div>
            </div>

            @if ($canFilterSales ?? false)
                <div class="crm-opp-filters__field">
                    <label class="crm-label">Sales</label>
                    <select name="assigned_user_id" class="select2 select2-search w-full" data-placeholder="Semua sales">
                        <option value="">Semua sales</option>
                        <option value="__no_sales__" @selected(($assignedUserId ?? '') === '__no_sales__')>No Sales</option>
                        @foreach ($salesUsers as $user)
                            <option value="{{ $user->id }}" @selected(($assignedUserId ?? '') === $user->id)>
                                {{ $user->display_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="crm-opp-filters__field">
                <label class="crm-label">Level pembayaran</label>
                <select name="level" class="select2 select2-compact w-full" data-placeholder="Semua level">
                    <option value="">Semua level</option>
                    @foreach ($paymentLevels as $lv)
                        <option value="{{ $lv }}" @selected(($levelFilter ?? '') === $lv)>
                            {{ \App\Support\PaymentLevel::label($lv) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="crm-opp-filters__field">
                <label class="crm-label">Industri</label>
                <select name="industry" class="select2 select2-search w-full" data-placeholder="Semua industri">
                    <option value="">Semua industri</option>
                    @foreach ($industries ?? [] as $industry)
                        <option value="{{ $industry->name }}" @selected(($industryFilter ?? '') === $industry->name)>
                            {{ $industry->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="crm-opp-filters__actions">
            <div class="crm-opp-filters__buttons">
                <x-btn type="submit" variant="primary" icon="bi-search">Cari</x-btn>
                <span data-live-region="reset">
                    @if ($hasFilters)
                        <x-btn href="{{ route('customers.index') }}" variant="ghost">Reset</x-btn>
                    @endif
                </span>
                <span id="customer-search-loading" class="hidden text-xs text-slate-400">
                    <i class="bi bi-arrow-repeat inline-block animate-spin"></i> Mencari...
                </span>
            </div>
            <p class="crm-opp-filters__total" data-live-region="total">
                Total: <strong>{{ number_format($accounts->total()) }}</strong>
            </p>
        </div>
    </form>
</x-card>

<div data-live-region="links">
    <div class="mb-4">
        <a href="{{ route('customers.index', collect($filterQuery)->except('industry')->put('missing_industry', 1)->all()) }}"
           @class([
               'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition',
               'border-amber-300 bg-amber-50 text-amber-800' => $missingIndustry ?? false,
               'border-slate-200 bg-white text-slate-600 hover:border-slate-300' => ! ($missingIndustry ?? false),
           ])>
            <i class="bi bi-exclamation-circle"></i> Belum ada industri
        </a>
        @if ($missingIndustry ?? false)
            <a href="{{ route('customers.index', collect($filterQuery)->except('missing_industry')->all()) }}"
               class="ml-2 text-xs font-medium text-slate-500 underline hover:text-slate-700">Tampilkan semua</a>
        @endif
    </div>

@if ($types->isNotEmpty())
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-xs font-medium uppercase tracking-wide text-slate-400">Kategori:</span>
        <a href="{{ route('customers.index', collect($filterQuery)->except('type')->all()) }}"
           @class([
               'rounded-full border px-3 py-1 text-xs font-medium transition',
               'border-brand-300 bg-brand-50 text-brand-700' => ! ($type ?? null),
               'border-slate-200 bg-white text-slate-600 hover:border-slate-300' => ($type ?? null),
           ])>
            Semua
        </a>
        @foreach ($types as $t)
            <a href="{{ route('customers.index', collect($filterQuery)->put('type', $t)->all()) }}"
               @class([
                   'rounded-full border px-3 py-1 text-xs font-medium transition',
                   'border-brand-300 bg-brand-50 text-brand-700' => ($type ?? null) === $t,
                   'border-slate-200 bg-white text-slate-600 hover:border-slate-300' => ($type ?? null) !== $t,
               ])>
                {{ $t }}
            </a>
        @endforeach
    </div>
@endif
</div>

<div data-live-region="results">
<x-card :padding="false">
    @if ($accounts->count())
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead>
                    <tr>
                        @foreach (['name' => 'Customer', 'contact' => 'Contact', 'type' => 'Type', 'industry' => 'Industry', 'level' => 'Level', 'sales' => 'Sales', 'deal' => 'Deal'] as $column => $label)
                            <th @if ($column === 'deal') class="text-center" @endif aria-sort="{{ ($sort ?? '') === $column ? (($direction ?? 'asc') === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <a href="{{ $sortHref($column) }}" class="inline-flex items-center gap-1.5 whitespace-nowrap transition hover:text-brand-700">
                                    {{ $label }}
                                    @if (($sort ?? '') === $column)
                                        <i class="bi bi-sort-{{ ($direction ?? 'asc') === 'asc' ? 'down-alt' : 'up' }} text-brand-600" aria-hidden="true"></i>
                                    @else
                                        <i class="bi bi-arrow-down-up text-slate-300" aria-hidden="true"></i>
                                    @endif
                                </a>
                            </th>
                        @endforeach
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td>
                                <a href="{{ route('customers.show', $account->id) }}" class="flex items-center gap-3">
                                    <span class="crm-avatar">{{ initials($account->name) }}</span>
                                    <span class="min-w-0">
                                        <span class="block font-medium text-slate-800">{{ $account->name }}</span>
                                        <span class="block truncate text-xs text-slate-400">{{ $account->billing_address_city ?: ($account->website ?: '—') }}</span>
                                    </span>
                                </a>
                            </td>
                            <td>
                                <span class="block text-slate-600">{{ $account->email ?: '—' }}</span>
                                @if ($account->phone)<span class="block text-xs text-slate-400">{{ $account->phone }}</span>@endif
                            </td>
                            <td>
                                @if ($account->type)
                                    <x-badge color="slate">{{ $account->type }}</x-badge>
                                @else <span class="text-slate-300">—</span> @endif
                            </td>
                            <td>
                                @if ($account->industry)
                                    <span class="text-slate-600">{{ $account->industry }}</span>
                                @else
                                    <x-badge color="amber">Belum diisi</x-badge>
                                @endif
                            </td>
                            <td>
                                @php
                                    $levelColor = match ($account->paymentLevel()) {
                                        'lancar' => 'green',
                                        'mandek' => 'amber',
                                        'jelek' => 'rose',
                                        'suspend' => 'red',
                                        default => 'slate',
                                    };
                                @endphp
                                <x-badge :color="$levelColor">{{ $account->paymentLevelLabel() }}</x-badge>
                            </td>
                            <td class="text-slate-600">{{ optional($account->assignedUser)->display_name ?: '—' }}</td>
                            <td class="text-center">
                                <span class="inline-flex h-6 min-w-[1.5rem] items-center justify-center rounded-full bg-slate-100 px-2 text-xs font-medium text-slate-600">{{ $account->opportunities_count }}</span>
                            </td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('customers.edit', $account->id) }}" class="crm-icon-btn" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <a href="{{ route('customers.show', $account->id) }}" class="crm-icon-btn crm-icon-btn--brand"><i class="bi bi-arrow-right"></i></a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="crm-table-footer">{{ $accounts->links() }}</div>
    @else
        <x-empty-state icon="bi-people" title="No customers found" message="Coba ubah kata kunci atau filter pencarian." />
    @endif
</x-card>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('customer-filter-form');
    const input = document.getElementById('customer-search-input');
    const loading = document.getElementById('customer-search-loading');
    if (!form || !input) return;

    let timer = null;
    let controller = null;
    let lastQuery = null;

    const buildUrl = () => {
        const params = new URLSearchParams();
        for (const [key, value] of new FormData(form)) {
            const text = String(value).trim();
            if (text !== '') params.append(key, text);
        }
        const query = params.toString();

        return { query, url: form.action + (query ? '?' + query : '') };
    };

    const refresh = async () => {
        const { query, url } = buildUrl();
        if (query === lastQuery) return;
        lastQuery = query;

        controller?.abort();
        const current = new AbortController();
        controller = current;
        loading?.classList.remove('hidden');

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                signal: current.signal,
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);

            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            document.querySelectorAll('[data-live-region]').forEach((region) => {
                const fresh = doc.querySelector(`[data-live-region="${region.dataset.liveRegion}"]`);
                region.innerHTML = fresh ? fresh.innerHTML : '';
            });
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name === 'AbortError') return;
            lastQuery = null;
            console.error('Live search customer gagal:', error);
        } finally {
            if (controller === current) loading?.classList.add('hidden');
        }
    };

    lastQuery = buildUrl().query;

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(refresh, 350);
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        clearTimeout(timer);
        lastQuery = null;
        refresh();
    });
})();
</script>
@endpush
