@extends('layouts.app')
@section('title', 'New Customer')

@section('content')
<x-page-header title="Create Customer" :back="route('customers.index')" backLabel="Back to list" />

<div class="max-w-3xl">
    <x-card>
        @include('customers._form', [
            'action' => route('customers.store'),
            'method' => 'POST',
            'cancelUrl' => route('customers.index'),
        ])
    </x-card>
</div>
@endsection

@push('scripts')
<script>
    jQuery(function ($) {
        $('#customer-name').select2({
            width: '100%',
            placeholder: 'Ketik nama customer',
            minimumInputLength: 1,
            maximumInputLength: 255,
            ajax: {
                url: @json(route('customers.name-options')),
                dataType: 'json',
                delay: 250,
                data: params => ({ q: params.term.trim() }),
            },
            language: {
                inputTooShort: () => 'Ketik nama customer untuk mencari.',
                inputTooLong: () => 'Nama customer maksimal 255 karakter.',
                searching: () => 'Memeriksa nama customer…',
                errorLoading: () => 'Nama belum dapat diperiksa. Silakan coba lagi.',
            },
            templateResult(item) {
                if (item.loading) return item.text;
                const row = $('<span class="flex items-center justify-between gap-3"></span>');
                const label = $('<span class="shrink-0 rounded px-2 py-1 text-xs font-semibold"></span>');
                if (item.isNew) {
                    label.addClass('bg-brand-600 text-white').text('+ Add New');
                } else {
                    row.addClass('text-slate-400 cursor-not-allowed');
                    label.addClass('bg-slate-100 text-slate-500').text('Already owned');
                }
                return row.append($('<span class="break-words"></span>').text(item.text), label);
            },
        });
    });
</script>
@endpush
