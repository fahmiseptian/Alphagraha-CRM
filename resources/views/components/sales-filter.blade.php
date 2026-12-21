@props([
    'users', 'selected' => '', 'name' => 'assigned_user_id', 'label' => 'Sales',
    'placeholder' => 'Semua sales', 'locked' => false,
])
<div class="mb-1.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
    <label for="{{ $name }}" class="text-sm font-medium text-slate-700">{{ $label }}</label>
    @unless ($locked)
        <label class="inline-flex cursor-pointer items-center gap-1 text-xs text-slate-600">
            <input type="checkbox" name="include_inactive_sales" value="1"
                   @checked(request()->boolean('include_inactive_sales'))
                   onchange="const sales = this.form.elements['{{ $name }}'];
                       if (!this.checked && sales.selectedOptions[0]?.hasAttribute('data-inactive')) sales.disabled = true;
                       this.form.submit()">
            Sales nonaktif
        </label>
    @endunless
</div>
<select id="{{ $name }}" name="{{ $name }}" class="select2 select2-search w-full"
        data-placeholder="{{ $placeholder }}" @disabled($locked) {{ $attributes }}>
    <option value="">{{ $placeholder }}</option>
    {{ $slot }}
    @foreach ($users as $salesUser)
        <option value="{{ $salesUser->id }}" @selected((string) $selected === (string) $salesUser->id)
                @if (! $salesUser->is_active) data-inactive @endif>
            {{ $salesUser->display_name }}{{ $salesUser->is_active ? '' : ' (Nonaktif)' }}
        </option>
    @endforeach
</select>
