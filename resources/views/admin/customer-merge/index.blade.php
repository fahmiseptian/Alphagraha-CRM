@extends('layouts.app')
@section('title', 'Customer Merge')

@section('content')
<div class="mx-auto max-w-6xl space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-slate-800">Customer Merge</h2>
            <p class="mt-1 text-sm text-slate-500">Kandidat duplikat berdasarkan nama perusahaan. Tidak ada data yang berubah sampai admin mengonfirmasi merge.</p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">{{ $groups->count() }} kelompok ditemukan</span>
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <form method="GET" action="{{ route('customer-merge.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="min-w-[16rem] flex-1">
            <label for="q" class="mb-1 block text-xs font-medium text-slate-600">Cari nama customer</label>
            <input id="q" name="q" value="{{ $search }}" placeholder="Contoh: Accenture" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100">
        </div>
        <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Cari duplikat</button>
        @if ($search !== '')<a href="{{ route('customer-merge.index') }}" class="px-2 py-2 text-sm text-slate-500 hover:text-slate-800">Reset</a>@endif
    </form>

    @forelse ($groups as $group)
        @php $representative = $group->first(); @endphp
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 class="font-semibold text-slate-800">{{ $representative->name }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $group->count() }} record customer dengan nama serupa</p>
                </div>
                <a href="{{ route('customer-merge.show', $representative) }}" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    Tinjau &amp; pilih tujuan <i class="bi bi-arrow-right"></i>
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500">
                        <th class="px-5 py-2.5 font-semibold">Customer</th><th class="px-4 py-2.5 font-semibold">Sales assignment</th><th class="px-4 py-2.5 text-right font-semibold">Deal</th><th class="px-4 py-2.5 text-right font-semibold">Kontak</th><th class="px-4 py-2.5 text-right font-semibold">Alamat</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($group as $account)
                            @php $owner = $account->assignedUser; @endphp
                            <tr>
                                <td class="px-5 py-3"><span class="font-medium text-slate-800">{{ $account->name }}</span><span class="mt-0.5 block text-xs text-slate-400">ID {{ $account->id }}</span></td>
                                <td class="px-4 py-3">
                                    @if ($account->assigned_user_id && $owner)
                                        <span class="text-slate-700">{{ $owner->display_name }}</span>
                                        <span class="ml-1 rounded-full px-2 py-0.5 text-[10px] font-semibold {{ (int) $owner->is_active === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ (int) $owner->is_active === 1 ? 'Aktif' : 'Nonaktif' }}</span>
                                    @elseif ($account->assigned_user_id)
                                        <span class="text-amber-700">User tidak ditemukan / sudah dihapus</span>
                                    @else
                                        <span class="text-slate-400">Belum ditugaskan</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format($account->opportunities_count) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format($account->contacts_count) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format($account->addresses_count) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <i class="bi bi-check2-circle text-2xl text-emerald-500"></i>
            <p class="mt-2 font-medium text-slate-700">Tidak ada kandidat duplikat</p>
            <p class="mt-1 text-sm text-slate-500">Coba kata pencarian lain atau periksa kembali setelah ada data customer baru.</p>
        </div>
    @endforelse

    @if ($recentMerges->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-semibold text-slate-800">Riwayat merge terakhir</h3>
                <p class="mt-1 text-xs text-slate-500">Audit perubahan customer yang dilakukan dari menu ini.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($recentMerges as $mergeLog)
                    <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-3 text-sm">
                        <div>
                            <div class="font-medium text-slate-800">{{ $mergeLog->target_account_name }} <span class="font-normal text-slate-400">dipertahankan</span></div>
                            <div class="mt-1 text-xs text-slate-500">Sumber: {{ collect($mergeLog->source_accounts)->pluck('name')->filter()->implode(', ') }}</div>
                            <div class="mt-1 text-xs text-slate-400">Oleh {{ $mergeLog->merger_name }} · {{ \Illuminate\Support\Carbon::parse($mergeLog->created_at)->format('d M Y H:i') }}</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($mergeLog->moved_counts as $label => $count)
                                @if ($count > 0)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-600">{{ str($label)->replace('_', ' ') }}: {{ $count }}</span>@endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
