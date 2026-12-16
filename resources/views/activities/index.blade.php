@extends('layouts.app')
@section('title', 'Activities')

@section('content')
<x-page-header title="Activities & Tasks" description="Follow-up schedule, reminders, and sales notes">
    <x-slot:actions>
        <x-btn href="{{ route('activities.create') }}" icon="bi-plus-lg">New Activity</x-btn>
    </x-slot:actions>
</x-page-header>

<div class="mb-4 flex flex-wrap items-center gap-2">
    @php $filters = ['upcoming'=>'Upcoming','overdue'=>'Overdue','pending'=>'Menunggu approval','completed'=>'Completed','all'=>'All']; @endphp
    @foreach ($filters as $key => $label)
        <a href="{{ route('activities.index', request()->except('filter', 'page') + ['filter' => $key]) }}"
           class="rounded-full px-4 py-1.5 text-sm font-medium transition {{ $filter === $key ? 'bg-brand-600 text-white shadow-sm' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
            {{ $label }}
        </a>
    @endforeach
</div>

<x-card class="mb-4">
    <form method="GET" action="{{ route('activities.index') }}" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-8">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <div>
            <label class="crm-label">Jenis Activity</label>
            <select name="type" class="select2 select2-compact w-full" data-placeholder="Semua jenis">
                <option value="">Semua jenis</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        @if (auth()->user()->isAdmin() || auth()->user()->isFinance())
            <div>
                <label class="crm-label">User</label>
                <select name="sales_id" class="select2 select2-search w-full" data-placeholder="Semua user aktif">
                    <option value="">Semua user aktif</option>
                    @foreach ($salesUsers as $user)
                        <option value="{{ $user->id }}" @selected($salesId === $user->id)>{{ $user->display_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <label class="crm-label">Customer</label>
            <select name="account_id" class="select2 select2-search w-full" data-placeholder="Semua customer">
                <option value="">Semua customer</option>
                @foreach ($filterAccounts as $account)
                    <option value="{{ $account->id }}" @selected($accountId === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="crm-label">Vendor</label>
            <select name="vendor_id" class="select2 select2-search w-full" data-placeholder="Semua vendor">
                <option value="">Semua vendor</option>
                @foreach ($filterVendors as $vendor)
                    <option value="{{ $vendor->id }}" @selected((string) $vendorId === (string) $vendor->id)>{{ $vendor->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="crm-label">Brand</label>
            <select name="brand_id" class="select2 select2-search w-full" data-placeholder="Semua brand">
                <option value="">Semua brand</option>
                @foreach ($filterBrands as $brand)
                    <option value="{{ $brand->id }}" @selected((string) $brandId === (string) $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="crm-label">Created from</label>
            <input type="date" name="from_date" value="{{ $fromDate }}" class="crm-field">
        </div>
        <div>
            <label class="crm-label">Created to</label>
            <input type="date" name="to_date" value="{{ $toDate }}" min="{{ $fromDate }}" class="crm-field">
        </div>
        <div class="flex items-center gap-2">
            <x-btn type="submit" variant="primary" icon="bi-funnel">Filter</x-btn>
            <x-btn href="{{ route('activities.index', ['filter' => $filter]) }}" variant="ghost">Reset</x-btn>
        </div>
    </form>
</x-card>

<x-card :padding="false">
    @if ($activities->count())
        @php
            $sortUrl = function (string $column) use ($sort, $direction) {
                $nextDirection = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';
                return route('activities.index', array_merge(request()->except('page'), ['sort' => $column, 'direction' => $nextDirection]));
            };
            $sortIcon = fn (string $column) => $sort !== $column ? 'bi-arrow-down-up' : ($direction === 'asc' ? 'bi-sort-up' : 'bi-sort-down');
        @endphp
        <div class="crm-table-wrap">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th><a href="{{ $sortUrl('subject') }}" class="inline-flex items-center gap-1 hover:text-brand-600">Acara <i class="bi {{ $sortIcon('subject') }}"></i></a></th>
                        <th><a href="{{ $sortUrl('type') }}" class="inline-flex items-center gap-1 hover:text-brand-600">Jenis <i class="bi {{ $sortIcon('type') }}"></i></a></th>
                        <th>Customer / Brand / Vendor</th>
                        <th>PIC Internal</th>
                        <th><a href="{{ $sortUrl('starts_at') }}" class="inline-flex items-center gap-1 hover:text-brand-600">Tanggal Mulai <i class="bi {{ $sortIcon('starts_at') }}"></i></a></th>
                        <th><a href="{{ $sortUrl('status') }}" class="inline-flex items-center gap-1 hover:text-brand-600">Status <i class="bi {{ $sortIcon('status') }}"></i></a></th>
                        <th><a href="{{ $sortUrl('priority') }}" class="inline-flex items-center gap-1 hover:text-brand-600">Prioritas <i class="bi {{ $sortIcon('priority') }}"></i></a></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($activities as $activity)
                        <tr>
                            <td>
                                <a href="{{ route('activities.show', $activity) }}" class="font-medium text-brand-600 hover:text-brand-700">{{ $activity->subject }}</a>
                                @if ($activity->lead)<div class="text-xs text-slate-400">Lead: {{ $activity->lead->full_name }}</div>@endif
                            </td>
                            <td>{{ $activity->typeLabel() }}</td>
                            <td class="text-slate-600">
                                @if ($activity->isEventTraining())
                                    {{ $activity->brand?->name ?? '—' }}
                                    @if ($activity->vendor) <div class="text-xs text-slate-400">{{ $activity->vendor->name }}</div> @endif
                                @else
                                    {{ $activity->account?->name ?? '—' }}
                                @endif
                            </td>
                            <td>{{ $activity->assignee?->display_name ?? $activity->assignee?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ $activity->starts_at?->translatedFormat('d M Y, H:i') ?? '—' }}</td>
                            <td><x-badge :color="$activity->status === 'completed' ? 'green' : ($activity->status === 'cancelled' ? 'red' : 'slate')">{{ $activity->statusLabel() }}</x-badge></td>
                            <td><x-badge :color="$activity->priority === 'high' ? 'red' : ($activity->priority === 'low' ? 'slate' : 'amber')">{{ ucfirst($activity->priority) }}</x-badge></td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-0.5">
                                    @unless (auth()->user()->isFinance())
                                        @if (in_array($activity->status, ['planned', 'in_progress'], true))
                                            <form method="POST" action="{{ route('activities.complete', $activity) }}">@csrf @method('PATCH')
                                                <button class="crm-icon-btn text-green-600 hover:bg-green-50" title="Complete"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                        @elseif ($activity->status === 'completed')
                                            <span class="crm-icon-btn text-green-500" title="Completed"><i class="bi bi-check-circle-fill"></i></span>
                                        @endif
                                        <a href="{{ route('activities.edit', $activity) }}" class="crm-icon-btn" title="Edit"><i class="bi bi-pencil"></i></a>
                                    @endunless
                                    <a href="{{ route('activities.show', $activity) }}" class="crm-icon-btn text-brand-600" title="Detail"><i class="bi bi-eye"></i></a>
                                    @unless (auth()->user()->isFinance())
                                        <form method="POST" action="{{ route('activities.destroy', $activity) }}" onsubmit="return confirm('Delete this activity?')">@csrf @method('DELETE')
                                            <button class="crm-icon-btn text-red-500 hover:bg-red-50" title="Delete"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="crm-table-footer">{{ $activities->links() }}</div>
    @else
        <x-empty-state icon="bi-calendar-check" title="No activities found" message="Create a new activity or follow-up.">
            <x-slot:action>
                        <x-btn href="{{ route('activities.create') }}" icon="bi-plus-lg">New Activity</x-btn>
            </x-slot:action>
        </x-empty-state>
    @endif
</x-card>
@endsection
