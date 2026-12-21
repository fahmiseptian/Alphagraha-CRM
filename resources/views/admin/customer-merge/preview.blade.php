@extends('layouts.app')
@section('title', 'Review Customer Merge')

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <div>
        <a href="{{ route('customer-merge.show', $target) }}" class="text-sm text-brand-600 hover:text-brand-700"><i class="bi bi-arrow-left"></i> Ubah pilihan</a>
        <h2 class="mt-2 text-lg font-semibold text-slate-800">Review sebelum merge</h2>
        <p class="mt-1 text-sm text-slate-500">Periksa tujuan, data sumber, dan status assignment. Belum ada data yang dipindahkan.</p>
    </div>

    <section class="rounded-xl border border-emerald-200 bg-emerald-50 p-5">
        <div class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Customer tujuan — tetap aktif</div>
        <h3 class="mt-1 text-lg font-semibold text-emerald-950">{{ $target->name }}</h3>
        <p class="mt-1 text-xs text-emerald-800">ID {{ $target->id }} · {{ $target->opportunities_count }} deal saat ini ·
            @if ($target->assigned_user_id && $target->assignedUser)
                Assigned to {{ $target->assignedUser->display_name }} ({{ (int) $target->assignedUser->is_active === 1 ? 'Aktif' : 'Nonaktif' }})
            @elseif ($target->assigned_user_id)
                Assignment user tidak ditemukan / sudah dihapus
            @else
                Belum ada sales
            @endif
        </p>
    </section>

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold text-slate-800">Customer sumber — akan diarsipkan</h3></div>
        <div class="divide-y divide-slate-100">
            @foreach ($sources as $source)
                <div class="px-5 py-4">
                    <div class="font-medium text-slate-800">{{ $source->name }}</div>
                    <div class="mt-1 text-xs text-slate-500">ID {{ $source->id }} · {{ $source->opportunities_count }} deal · {{ $source->contacts_count }} kontak · {{ $source->addresses_count }} alamat · {{ $source->quotations_count }} quotation</div>
                    <div class="mt-2 text-xs">
                        @if ($source->assigned_user_id && $source->assignedUser)
                            Assigned to {{ $source->assignedUser->display_name }} —
                            <span class="font-semibold {{ (int) $source->assignedUser->is_active === 1 ? 'text-emerald-700' : 'text-amber-700' }}">{{ (int) $source->assignedUser->is_active === 1 ? 'Aktif' : 'Nonaktif' }}</span>
                        @elseif ($source->assigned_user_id)
                            <span class="font-semibold text-amber-700">Assignment mengarah ke user yang dihapus/tidak ditemukan</span>
                        @else
                            <span class="text-slate-400">Belum ada sales yang ditugaskan</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h3 class="font-semibold text-slate-800">Relasi yang akan dipindahkan</h3>
        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($movedCounts as $label => $count)
                <div class="flex justify-between rounded-lg bg-slate-50 px-3 py-2 text-sm"><span class="text-slate-600">{{ str($label)->replace('_', ' ')->title() }}</span><span class="font-semibold tabular-nums text-slate-800">{{ number_format($count) }}</span></div>
            @endforeach
        </div>
    </section>

    @if ($opportunityAssignments->isNotEmpty())
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-semibold text-slate-800">Status assignment sales pada deal sumber</h3>
                <p class="mt-1 text-xs text-slate-500">Pemilik deal tetap dipertahankan. Assignment nonaktif perlu ditinjau setelah merge.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($opportunityAssignments as $assignment)
                    @php
                        $assignmentActive = $assignment->assigned_user_id && (int) $assignment->user_deleted === 0 && (int) $assignment->is_active === 1;
                        $assignmentLabel = ! $assignment->assigned_user_id
                            ? 'Belum ditugaskan'
                            : ($assignment->user_name ?: 'User tidak ditemukan');
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                        <span class="text-slate-700">{{ $assignmentLabel }} · {{ $assignment->opportunity_count }} deal</span>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ ! $assignment->assigned_user_id ? 'bg-slate-100 text-slate-600' : ($assignmentActive ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700') }}">{{ ! $assignment->assigned_user_id ? 'Kosong' : ($assignmentActive ? 'Aktif' : 'Nonaktif / tidak ditemukan') }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <form method="POST" action="{{ route('customer-merge.merge') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        @csrf
        <input type="hidden" name="target_id" value="{{ $target->id }}">
        @foreach ($sources as $source)<input type="hidden" name="source_ids[]" value="{{ $source->id }}">@endforeach
        <div>
            <label for="assigned_user_id" class="mb-1.5 block text-sm font-semibold text-slate-700">Sales untuk customer tujuan</label>
            <select id="assigned_user_id" name="assigned_user_id" class="select2 select2-search w-full" data-placeholder="Tanpa assignment sales">
                <option value="">Tanpa assignment sales</option>
                @foreach ($salesUsers as $salesUser)
                    <option value="{{ $salesUser->id }}" @selected((string) $salesUser->id === $suggestedOwnerId)>{{ $salesUser->display_name }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Pilihan sales hanya berlaku untuk Customer tujuan. Opportunities, Quotations, dan Activities tetap milik sales masing-masing, termasuk jika kolom ini dikosongkan.</p>
        </div>
        <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <input type="checkbox" name="confirm_merge" value="1" required class="mt-0.5 rounded border-amber-400 text-brand-600 focus:ring-brand-500">
            <span>Saya sudah meninjau data. Pindahkan relasi sumber ke customer tujuan dan arsipkan customer sumber.</span>
        </label>
        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('customer-merge.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
            <button class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"><i class="bi bi-arrow-left-right mr-1"></i> Konfirmasi merge</button>
        </div>
    </form>
</div>
@endsection
