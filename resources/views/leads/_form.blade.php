<form method="POST" action="{{ $action }}" class="space-y-5">
    @csrf
    @if (($method ?? 'POST') === 'PUT')@method('PUT')@endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        @if (($method ?? 'POST') === 'POST')
            <div class="sm:col-span-2">
                <label class="crm-label">Customer <span class="font-normal text-slate-400">(opsional)</span></label>
                <select id="lead-customer-select" class="select2 w-full" data-placeholder="— Pilih customer (opsional) —">
                    <option value="">— Tidak memilih customer —</option>
                    @foreach ($accounts ?? [] as $acc)
                        <option value="{{ $acc->id }}"
                                data-name="{{ $acc->name }}"
                                data-assigned-user-id="{{ $acc->assigned_user_id ?? '' }}"
                                data-assigned-user-name="{{ $acc->assignedUser?->display_name ?? 'Belum di-assign' }}"
                                data-industry="{{ $acc->industry ?? '' }}"
                                data-website="{{ $acc->website ?? '' }}"
                                data-street="{{ $acc->billing_address_street ?? '' }}"
                                data-city="{{ $acc->billing_address_city ?? '' }}"
                                data-state="{{ $acc->billing_address_state ?? '' }}"
                                data-postal="{{ $acc->billing_address_postal_code ?? '' }}"
                                data-country="{{ $acc->billing_address_country ?? '' }}">
                            {{ $acc->name }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-400">Jika dipilih, data Company, Industry, Website, dan Alamat otomatis diisi dari Customer.</p>
                <div id="lead-customer-owner-alert"
                     class="mt-2 hidden items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                    <div class="flex items-center gap-2">
                        <i class="bi bi-exclamation-triangle-fill text-amber-500"></i>
                        <span id="lead-customer-owner-alert-text"></span>
                    </div>
                    <button type="button" id="lead-reassign-customer-btn"
                            class="shrink-0 rounded-md bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700 disabled:opacity-50">
                        Pindahkan Customer ke Sales Ini
                    </button>
                </div>
            </div>
        @endif
        <div>
            <label class="crm-label">First Name <span class="text-red-500">*</span></label>
            <input type="text" name="first_name" value="{{ old('first_name', $lead->first_name) }}" required
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Last Name</label>
            <input type="text" name="last_name" value="{{ old('last_name', $lead->last_name) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Title</label>
            <input type="text" name="title" value="{{ old('title', $lead->title) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Company</label>
            <input type="text" name="account_name" value="{{ old('account_name', $lead->account_name) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Status <span class="text-red-500">*</span></label>
            <select name="status" class="select2 w-full">
                @foreach ($statuses as $st)
                    <option value="{{ $st }}" @selected(old('status', $lead->status) === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="crm-label">Source</label>
            <input type="text" name="source" value="{{ old('source', $lead->source) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Industry</label>
            <select name="industry" class="select2 w-full" data-placeholder="— Pilih industri —">
                <option value="">— None —</option>
                @foreach ($industries ?? [] as $industry)
                    <option value="{{ $industry->name }}" @selected(old('industry', $lead->industry) === $industry->name)>{{ $industry->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="crm-label">Website</label>
            <input type="text" name="website" value="{{ old('website', $lead->website) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Email</label>
            <input type="email" name="email" value="{{ old('email', $lead->email ?? '') }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Phone</label>
            <input type="text" name="phone" value="{{ old('phone', $lead->phone ?? '') }}"
                   class="crm-field">
        </div>
        <div class="sm:col-span-2">
            <label class="crm-label">Street Address</label>
            <input type="text" name="address_street" value="{{ old('address_street', $lead->address_street) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">City</label>
            <input type="text" name="address_city" value="{{ old('address_city', $lead->address_city) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">State</label>
            <input type="text" name="address_state" value="{{ old('address_state', $lead->address_state) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Postal Code</label>
            <input type="text" name="address_postal_code" value="{{ old('address_postal_code', $lead->address_postal_code) }}"
                   class="crm-field">
        </div>
        <div>
            <label class="crm-label">Country</label>
            <input type="text" name="address_country" value="{{ old('address_country', $lead->address_country) }}"
                   class="crm-field">
        </div>
        @if (auth()->user()->isAdmin())
            <div class="sm:col-span-2">
                <label class="crm-label">Assign to Sales</label>
                <select name="assigned_user_id" class="select2 w-full" data-placeholder="— Unassigned —">
                    <option value="">— Unassigned —</option>
                    @foreach ($salesUsers as $u)
                        <option value="{{ $u->id }}" @selected(old('assigned_user_id', $lead->assigned_user_id) === $u->id)>{{ $u->display_name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="sm:col-span-2">
            <label class="crm-label">Description</label>
            <textarea name="description" rows="3" class="crm-field">{{ old('description', $lead->description) }}</textarea>
        </div>
    </div>

    <div class="flex items-center gap-2 border-t border-slate-100 pt-4">
        <x-btn type="submit" icon="bi-save">Save</x-btn>
        <x-btn href="{{ $cancelUrl }}" variant="secondary">Cancel</x-btn>
    </div>
</form>

@if (($method ?? 'POST') === 'POST')
<script>
(function () {
    const initLeadCustomer = function () {
        const customerSelect = document.getElementById('lead-customer-select');
        const alertBox = document.getElementById('lead-customer-owner-alert');
        const alertText = document.getElementById('lead-customer-owner-alert-text');
        const reassignBtn = document.getElementById('lead-reassign-customer-btn');
        const assignedSelect = document.querySelector('select[name="assigned_user_id"]');
        if (!customerSelect || !alertBox || !alertText || !reassignBtn) return;

        const currentUserId = @json(auth()->id());
        const isAdmin = @json(auth()->user()->isAdmin());
        const reassignUrl = @json(route('leads.reassign-customer'));
        const csrfToken = @json(csrf_token());

        const getTargetSales = function () {
            if (isAdmin && assignedSelect) {
                const opt = assignedSelect.options[assignedSelect.selectedIndex];
                return {
                    id: assignedSelect.value || '',
                    name: opt ? opt.textContent.trim() : '',
                };
            }
            return {
                id: currentUserId || '',
                name: @json(auth()->user()->display_name ?? auth()->user()->name ?? 'Sales'),
            };
        };

        const setFieldValue = function (name, value) {
            const el = document.querySelector('[name="' + name + '"]');
            if (!el || value === undefined || value === null || value === '') return;
            el.value = value;
            if (el.tagName === 'SELECT' && window.jQuery) {
                window.jQuery(el).trigger('change');
            }
        };

        const fillFromCustomer = function () {
            const opt = customerSelect.options[customerSelect.selectedIndex];
            if (!opt || !opt.value) return;

            setFieldValue('account_name', opt.dataset.name || '');
            setFieldValue('industry', opt.dataset.industry || '');
            setFieldValue('website', opt.dataset.website || '');
            setFieldValue('address_street', opt.dataset.street || '');
            setFieldValue('address_city', opt.dataset.city || '');
            setFieldValue('address_state', opt.dataset.state || '');
            setFieldValue('address_postal_code', opt.dataset.postal || '');
            setFieldValue('address_country', opt.dataset.country || '');
        };

        const syncOwnerAlert = function () {
            const opt = customerSelect.options[customerSelect.selectedIndex];
            const targetSales = getTargetSales();

            if (!opt || !opt.value || !targetSales.id) {
                alertBox.classList.add('hidden');
                alertBox.classList.remove('flex');
                return;
            }

            const ownerId = opt.dataset.assignedUserId || '';
            const ownerName = opt.dataset.assignedUserName || 'Belum di-assign';

            if (ownerId !== targetSales.id) {
                alertText.textContent = 'Customer ini saat ini dimiliki oleh ' + ownerName + ', bukan ' + targetSales.name + '.';
                alertBox.classList.remove('hidden');
                alertBox.classList.add('flex');
            } else {
                alertBox.classList.add('hidden');
                alertBox.classList.remove('flex');
            }
        };

        reassignBtn.addEventListener('click', async function () {
            const opt = customerSelect.options[customerSelect.selectedIndex];
            const targetSales = getTargetSales();
            if (!opt || !opt.value || !targetSales.id) return;

            reassignBtn.disabled = true;
            const originalText = reassignBtn.textContent;
            reassignBtn.textContent = 'Memindahkan...';

            try {
                const res = await fetch(reassignUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        account_id: opt.value,
                        assigned_user_id: targetSales.id,
                    }),
                    credentials: 'same-origin',
                });

                if (!res.ok) {
                    const err = await res.json().catch(() => null);
                    alert(err?.message || 'Gagal memindahkan kepemilikan customer.');
                    return;
                }

                const data = await res.json();
                opt.dataset.assignedUserId = data.assigned_user_id || targetSales.id;
                opt.dataset.assignedUserName = data.assigned_user_name || targetSales.name;
                syncOwnerAlert();
            } finally {
                reassignBtn.disabled = false;
                reassignBtn.textContent = originalText;
            }
        });

        const onCustomerChange = function () {
            fillFromCustomer();
            syncOwnerAlert();
        };

        if (window.jQuery) {
            window.jQuery(customerSelect).on('change', onCustomerChange);
            if (assignedSelect) {
                window.jQuery(assignedSelect).on('change', syncOwnerAlert);
            }
        } else {
            customerSelect.addEventListener('change', onCustomerChange);
            if (assignedSelect) {
                assignedSelect.addEventListener('change', syncOwnerAlert);
            }
        }

        syncOwnerAlert();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLeadCustomer);
    } else {
        initLeadCustomer();
    }
})();
</script>
@endif
