@extends('layouts.app')
@section('title', 'Pilih Tujuan Customer Merge')

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <div>
        <a href="{{ route('customer-merge.index') }}" class="text-sm text-brand-600 hover:text-brand-700"><i class="bi bi-arrow-left"></i> Kembali ke kandidat</a>
        <h2 class="mt-2 text-lg font-semibold text-slate-800">Pilih customer tujuan</h2>
        <p class="mt-1 text-sm text-slate-500">Pilih satu record untuk dipertahankan. Record lainnya dalam kelompok ini akan menjadi sumber dan diarsipkan setelah merge.</p>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('customer-merge.preview') }}" x-data="{ targetId: @js((string) $defaultTarget->id), accountIds: @js($accounts->pluck('id')->map(fn ($id) => (string) $id)->values()) }" class="space-y-5">
        @csrf
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <label for="target_id" class="mb-2 block text-sm font-semibold text-slate-700">Customer yang dipertahankan</label>
            <select id="target_id" name="target_id" x-model="targetId" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100">
                @foreach ($accounts as $account)
                    @php
                        $owner = $account->assignedUser;
                        $ownerLabel = $owner
                            ? $owner->display_name.' · '.((int) $owner->is_active === 1 ? 'sales aktif' : 'sales nonaktif')
                            : ($account->assigned_user_id ? 'sales tidak ditemukan/dihapus' : 'belum ada sales');
                    @endphp
                    <option value="{{ $account->id }}">{{ $account->name }} — {{ $account->opportunities_count }} deal · {{ $ownerLabel }} ({{ $account->id }})</option>
                @endforeach
            </select>
            <p class="mt-2 text-xs text-slate-500">Record dengan deal terbanyak dipilih sebagai saran awal. Admin tetap dapat menggantinya.</p>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-semibold text-slate-800">Dampak yang akan dipreview</h3>
                <p class="mt-1 text-xs text-slate-500">Semua record selain tujuan terpilih akan digabungkan sebagai sumber.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($accounts as $account)
                    @php $owner = $account->assignedUser; @endphp
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4" :class="targetId === @js((string) $account->id) ? 'bg-brand-50/60' : ''">
                        <div>
                            <div class="font-medium text-slate-800">{{ $account->name }}</div>
                            <div class="mt-1 text-xs text-slate-500">{{ $account->opportunities_count }} deal · {{ $account->contacts_count }} kontak · {{ $account->addresses_count }} alamat · ID {{ $account->id }}</div>
                            <div class="mt-1 text-xs">
                                @if ($account->assigned_user_id && $owner)
                                    Sales: <span class="font-medium text-slate-700">{{ $owner->display_name }}</span>
                                    <span class="ml-1 rounded-full px-2 py-0.5 text-[10px] font-semibold {{ (int) $owner->is_active === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ (int) $owner->is_active === 1 ? 'Aktif' : 'Nonaktif' }}</span>
                                @elseif ($account->assigned_user_id)
                                    <span class="font-medium text-amber-700">Sales tidak ditemukan / sudah dihapus</span>
                                @else
                                    <span class="text-slate-400">Belum ada sales</span>
                                @endif
                            </div>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="targetId === @js((string) $account->id) ? 'bg-brand-100 text-brand-700' : 'bg-amber-50 text-amber-700'" x-text="targetId === @js((string) $account->id) ? 'Tujuan' : 'Sumber — akan diarsipkan'"></span>
                    </div>
                @endforeach
            </div>
        </section>

        <template x-for="id in accountIds.filter(id => id !== targetId)" :key="id">
            <input type="hidden" name="source_ids[]" :value="id">
        </template>
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('customer-merge.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700"><i class="bi bi-eye mr-1"></i> Lanjut ke review</button>
        </div>
    </form>
</div>
@endsection
