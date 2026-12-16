@php
    $isCreate = ($method ?? 'POST') === 'POST';
    $isEventTraining = old('type', $activity->type) === \App\Models\Activity::TYPE_EVENT_TRAINING;
    $completionIsDue = $activity->exists && $activity->completionEvidenceIsRequired();
@endphp
<x-card>
    <form method="POST" action="{{ $action }}" class="space-y-5" @if ($isCreate) id="activity-create-form" @endif>
        @csrf
        @if (! $isCreate)@method('PUT')@endif

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
                <label class="crm-label">Activity Type <span class="text-red-500">*</span></label>
                <select name="type" class="select2 w-full" id="activity-type">
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', $activity->type) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <p id="event-approval-hint" class="mt-1 hidden text-xs text-amber-600">
                    Event/Training memerlukan approval Superadmin. Jika tanggal sudah lewat, status otomatis Approved.
                </p>
            </div>
            <div>
                <label class="crm-label">Priority</label>
                <select name="priority" class="select2 w-full">
                    @foreach (['low'=>'Low','normal'=>'Normal','high'=>'High'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('priority', $activity->priority) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="crm-label">Subject <span class="text-red-500">*</span></label>
            <input type="text" name="subject" value="{{ old('subject', $activity->subject) }}" required
                   class="crm-field">
        </div>

        <div>
            <label class="crm-label">Notes</label>
            <textarea name="description" rows="3" class="crm-field">{{ old('description', $activity->description) }}</textarea>
        </div>

        <div>
            <label class="crm-label">Hasil @if ($completionIsDue)<span class="text-red-500">*</span>@endif</label>
            <textarea name="result" rows="3" class="crm-field" placeholder="Isi dengan Hasil acara" @required($completionIsDue)>{{ old('result', $activity->result) }}</textarea>
            @if ($completionIsDue)
                <p class="mt-1 text-xs text-amber-700">Waktu activity sudah lewat. Hasil dan bukti kegiatan wajib dilengkapi sebelum disimpan. <a href="{{ route('activities.show', $activity) }}" class="font-medium underline">Unggah bukti di halaman detail</a>.</p>
            @endif
            @error('proof')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="{{ $isEventTraining ? 'hidden' : '' }}">
                <label class="crm-label" id="activity-account-label">{{ $isEventTraining ? '' : 'Customer' }} @unless ($isEventTraining)<span class="text-red-500">*</span>@endunless</label>
                <select name="account_id" id="activity-account" {{ $isEventTraining ? '' : 'required' }} class="select2 w-full" data-placeholder="Pilih customer">
                    <option value="">Pilih customer dahulu</option>
                    @foreach ($accounts as $acc)
                        <option value="{{ $acc->id }}" data-assigned-sales="{{ $acc->assigned_user_id }}" @selected(old('account_id', $activity->account_id ?? ($presetAccount ?? null)) === $acc->id)>{{ $acc->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="{{ $isEventTraining ? 'hidden' : '' }}">
                <div class="mb-1 flex items-center justify-between gap-2">
                    <label class="crm-label mb-0" id="activity-contact-label">{{ $isEventTraining ? '' : 'PIC Customer' }} @unless ($isEventTraining)<span class="text-red-500">*</span>@endunless</label>
                    @if (auth()->user()?->canCreateCustomerContact())
                        <button type="button" id="activity-add-contact" aria-haspopup="dialog"
                           class="hidden whitespace-nowrap text-xs font-medium text-brand-600 hover:underline">
                            <i class="bi bi-person-plus"></i> Tambah PIC
                        </button>
                    @endif
                </div>
                <select name="contact_id" id="activity-contact" {{ $isEventTraining ? '' : 'required' }} class="select2 w-full" data-placeholder="Pilih customer terlebih dahulu">
                    <option value="">Pilih customer terlebih dahulu</option>
                    @foreach ($contacts as $contact)
                        <option value="{{ $contact->id }}" data-account="{{ $contact->account_id }}"
                            @selected(old('contact_id', $activity->contact_id) === $contact->id)>
                            {{ $contact->full_name }}{{ $contact->job_role ? ' · '.$contact->job_role : '' }}
                        </option>
                    @endforeach
                </select>
                <p id="activity-contact-help" class="mt-1 text-xs text-slate-400 {{ $isEventTraining ? 'hidden' : '' }}">PIC mengikuti daftar Contact pada customer yang dipilih.</p>
            </div>
            <div>
                <label class="crm-label">Assigned to</label>
                <select name="assigned_to" id="activity-assigned-to" class="select2 w-full">
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" data-user-role="{{ $u->role }}" @selected(old('assigned_to', $activity->assigned_to ?? auth()->id()) == $u->id)>{{ $u->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="crm-label">Join With</label>
                <select name="join_with[]" id="activity-join-with" class="select2 w-full" multiple data-placeholder="Pilih user yang ikut">
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}" @selected(in_array($u->id, old('join_with', $activity->exists ? $activity->participants->pluck('id')->all() : []), true))>{{ $u->display_name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-400">Bisa memilih lebih dari satu user.</p>
            </div>
        </div>

        <div id="activity-event-partners" class="{{ $isEventTraining ? '' : 'hidden' }} grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
                <label class="crm-label">Brand <span class="text-red-500">*</span></label>
                <select name="brand_id" id="activity-brand" class="select2 w-full" data-placeholder="Pilih brand">
                    <option value="">Pilih brand</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected((string) old('brand_id', $activity->brand_id) === (string) $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="crm-label">Vendor <span class="text-red-500">*</span></label>
                <select name="vendor_id" id="activity-vendor" class="select2 w-full" data-placeholder="Pilih vendor">
                    <option value="">Pilih vendor</option>
                    @foreach ($vendors as $vendor)
                        <option value="{{ $vendor->id }}" @selected((string) old('vendor_id', $activity->vendor_id) === (string) $vendor->id)>{{ $vendor->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <div class="mb-1 flex items-center justify-between gap-2">
                    <label class="crm-label mb-0" for="activity-vendor-pic">PIC Vendor <span class="text-red-500">*</span></label>
                    <button type="button" id="activity-add-vendor-pic" aria-haspopup="dialog"
                            class="hidden whitespace-nowrap text-xs font-medium text-brand-600 hover:underline">
                        <i class="bi bi-person-plus"></i> Tambah PIC
                    </button>
                </div>
                <select name="vendor_pic_id" id="activity-vendor-pic" class="select2 w-full" data-placeholder="Pilih vendor terlebih dahulu">
                    <option value="">Pilih vendor terlebih dahulu</option>
                    @foreach ($vendorPics as $pic)
                        <option value="{{ $pic->id }}" data-vendor="{{ $pic->vendor_id }}" @selected((string) old('vendor_pic_id', $activity->vendor_pic_id) === (string) $pic->id)>{{ $pic->name }}{{ $pic->job_role ? ' · '.$pic->job_role : '' }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="crm-label">Lokasi Activity <span class="text-red-500">*</span></label>
            <input type="text" name="location" value="{{ old('location', $activity->location) }}" required maxlength="255" class="crm-field" placeholder="Nama tempat / alamat">
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
                <label class="crm-label">From <span class="text-red-500">*</span></label>
                <input type="datetime-local" name="starts_at" required
                       value="{{ old('starts_at', optional($activity->starts_at ?? $activity->due_at)->format('Y-m-d\TH:i')) }}"
                       class="crm-field">
            </div>
            <div>
                <label class="crm-label">To <span class="text-red-500">*</span></label>
                <input type="datetime-local" name="ends_at" required
                       value="{{ old('ends_at', optional($activity->ends_at ?? $activity->due_at)->format('Y-m-d\TH:i')) }}"
                       class="crm-field">
            </div>
            <div>
                <label class="crm-label">Reminder</label>
                <input type="datetime-local" name="reminder_at"
                       value="{{ old('reminder_at', optional($activity->reminder_at)->format('Y-m-d\TH:i')) }}"
                       class="crm-field">
            </div>
            <div>
                <label class="crm-label">Status</label>
                <select name="status" class="select2 w-full">
                    @foreach ($statuses as $key => $label)
                        <option value="{{ $key }}" @selected(old('status', $activity->status) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <input type="hidden" name="lead_id" value="{{ old('lead_id', $activity->lead_id ?? ($presetLead ?? '')) }}">

        <div class="flex items-center gap-3 border-t border-slate-100 pt-4">
            <x-btn type="submit" icon="bi-save">Save</x-btn>
            <x-btn href="{{ route('activities.index') }}" variant="secondary">Cancel</x-btn>
        </div>
    </form>
</x-card>

@auth
    <dialog id="activity-vendor-pic-dialog" aria-labelledby="vendor-pic-title" class="m-auto w-full max-w-xl rounded-xl p-6 shadow-xl backdrop:bg-slate-900/40">
        <h2 id="vendor-pic-title" class="mb-4 text-lg font-semibold text-slate-900">Tambah PIC Vendor</h2>
        <form method="POST" action="{{ route('activities.vendor-pics.store') }}" class="space-y-5">
            @csrf
            <p role="alert" class="hidden whitespace-pre-line text-sm text-red-700"></p>
            <input type="hidden" name="vendor_id">
            <div>
                <span class="crm-label">Vendor</span>
                <p data-vendor-name class="text-sm font-medium text-slate-800"></p>
            </div>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label class="crm-label" for="vendor-pic-name">Nama <span class="text-red-500">*</span></label>
                    <input id="vendor-pic-name" name="name" required maxlength="255" class="crm-field">
                </div>
                <div>
                    <label class="crm-label" for="vendor-pic-role">Job Role</label>
                    <input id="vendor-pic-role" name="job_role" maxlength="150" class="crm-field">
                </div>
                <div>
                    <label class="crm-label" for="vendor-pic-email">Email</label>
                    <input id="vendor-pic-email" type="email" name="email" maxlength="150" class="crm-field">
                </div>
                <div>
                    <label class="crm-label" for="vendor-pic-phone">Phone</label>
                    <input id="vendor-pic-phone" type="tel" name="phone" maxlength="50" class="crm-field">
                </div>
            </div>
            <div class="flex gap-2 border-t border-slate-100 pt-5">
                <x-btn type="submit" icon="bi-save">Simpan PIC</x-btn>
                <x-btn variant="secondary" data-cancel>Batal</x-btn>
            </div>
        </form>
    </dialog>
@endauth

@if (auth()->user()?->canCreateCustomerContact())
    <dialog id="activity-pic-dialog" aria-labelledby="activity-pic-title" class="m-auto w-full max-w-xl rounded-xl p-6 shadow-xl backdrop:bg-slate-900/40">
        <h2 id="activity-pic-title" class="mb-4 text-lg font-semibold text-slate-900">Tambah PIC Customer</h2>
        @include('contacts._form', [
            'isPicDialog' => true,
            'action' => route('contacts.store'),
            'method' => 'POST',
            'contact' => new \App\Models\Espo\Contact(),
        ])
    </dialog>
@endif

<script>
(function () {
    const select = document.getElementById('activity-type');
    const hint = document.getElementById('event-approval-hint');
    if (!select || !hint) return;

    const sync = function () {
        hint.classList.toggle('hidden', select.value !== 'event_training');
    };

    sync();
    if (window.jQuery) {
        window.jQuery(select).on('change', sync);
    } else {
        select.addEventListener('change', sync);
    }
})();
</script>

<script>
(function () {
    const initActivityTypeSwitcher = function () {
    const type = document.getElementById('activity-type');
    const partners = document.getElementById('activity-event-partners');
    const accountLabel = document.getElementById('activity-account-label');
    const contactLabel = document.getElementById('activity-contact-label');
    const contactHelp = document.getElementById('activity-contact-help');
    const account = document.getElementById('activity-account');
    const contact = document.getElementById('activity-contact');
    const vendor = document.getElementById('activity-vendor');
    const vendorPic = document.getElementById('activity-vendor-pic');
    const assigned = document.getElementById('activity-assigned-to');
    if (!type || !partners || !account || !contact || !vendor || !vendorPic || !assigned) return;
    const accountOptions = Array.from(account.options).slice(1).map(option => option.cloneNode(true));
    const vendorPicOptions = Array.from(vendorPic.options).slice(1).map(option => option.cloneNode(true));
    const reloadOnTypeChange = function () {
        const url = new URL(window.location.href);
        url.searchParams.set('type', type.value);
        window.location.assign(url.toString());
    };
    const sync = function (newPicId) {
        const event = type.value === 'event_training'
            || type.options[type.selectedIndex]?.textContent.trim() === 'Event/Training';
        partners.classList.toggle('hidden', !event);
        account.closest('div').classList.toggle('hidden', event);
        contact.closest('div').classList.toggle('hidden', event);
        account.required = !event;
        contact.required = !event;
        vendor.required = event;
        vendorPic.required = event;
        if (accountLabel) accountLabel.innerHTML = event ? '' : 'Customer <span class="text-red-500">*</span>';
        if (contactLabel) contactLabel.innerHTML = event ? '' : 'PIC Customer <span class="text-red-500">*</span>';
        if (contactHelp) contactHelp.classList.toggle('hidden', event);
        const vendorId = vendor.value;
        document.getElementById('activity-add-vendor-pic')?.classList.toggle('hidden', !vendorId);
        const options = vendorPicOptions.filter(o => o.dataset.vendor === vendorId);
        const picId = typeof newPicId === 'string' ? newPicId : vendorPic.value;
        const selected = options.some(o => o.value === picId) ? picId : '';
        const placeholder = vendorId ? 'Pilih PIC vendor' : 'Pilih vendor terlebih dahulu';
        if (window.CrmSelect2) {
            window.CrmSelect2.setOptions(vendorPic, options.map(o => ({id: o.value, text: o.textContent.trim()})), selected, placeholder);
        } else {
            vendorPic.replaceChildren(new Option(placeholder, ''), ...options.map(o => o.cloneNode(true)));
            vendorPic.value = selected;
        }
    };
    bindActivityPicDialog('vendor', vendor, vendorPicOptions, sync);
    const syncAccounts = function () {
        const selectedAccount = account.value;
        // Customer access follows the signed-in user's role, not the selected assignee.
        const available = accountOptions;
        const selected = available.some(option => option.value === selectedAccount) ? selectedAccount : '';
        if (window.CrmSelect2) {
            window.CrmSelect2.setOptions(account, available.map(option => ({
                id: option.value,
                text: option.textContent.trim(),
            })), selected, 'Pilih customer');
        } else {
            account.replaceChildren(new Option('Pilih customer', '', false, false), ...available.map(option => option.cloneNode(true)));
            account.value = selected;
            account.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };
    if (window.jQuery) {
        window.jQuery(type).on('change', sync);
        window.jQuery(type).on('change', reloadOnTypeChange);
        window.jQuery(vendor).on('change', sync);
        window.jQuery(assigned).on('change', syncAccounts);
    } else {
        type.addEventListener('change', sync);
        type.addEventListener('change', reloadOnTypeChange);
        vendor.addEventListener('change', sync);
        assigned.addEventListener('change', syncAccounts);
    }
    syncAccounts();
    sync();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initActivityTypeSwitcher);
    } else {
        initActivityTypeSwitcher();
    }

    const initContactSwitcher = function () {
    const account = document.getElementById('activity-account');
    const contact = document.getElementById('activity-contact');
    const addContact = document.getElementById('activity-add-contact');
    if (!account || !contact) return;
    const contactOptions = Array.from(contact.options).slice(1).map(option => option.cloneNode(true));

    const syncContacts = function (newContactId) {
        const accountId = account.value;
        const selectedContactId = typeof newContactId === 'string' ? newContactId : contact.value;
        const availableContacts = contactOptions.filter(option => !!accountId && option.dataset.account === accountId);
        contact.disabled = false;
        const placeholder = !accountId ? 'Pilih customer terlebih dahulu' : (availableContacts.length ? 'Pilih PIC customer' : 'Belum ada PIC untuk customer ini');
        const selected = availableContacts.some(option => option.value === selectedContactId) ? selectedContactId : '';
        if (addContact) {
            addContact.classList.toggle('hidden', !accountId);
        }
        if (window.CrmSelect2) {
            window.CrmSelect2.setOptions(contact, availableContacts.map(option => ({
                id: option.value,
                text: option.textContent.trim(),
            })), selected, placeholder);
        } else {
            const placeholderOption = new Option(placeholder, '', false, false);
            contact.replaceChildren(placeholderOption, ...availableContacts.map(option => option.cloneNode(true)));
            contact.value = selected;
        }
    };

    bindActivityPicDialog('account', account, contactOptions, syncContacts);

    if (window.jQuery) {
        window.jQuery(account).on('change', syncContacts);
    } else {
        account.addEventListener('change', syncContacts);
    }
    syncContacts();
    };

    function bindActivityPicDialog(key, parent, options, sync) {
        const isVendor = key === 'vendor';
        const addContact = document.getElementById(isVendor ? 'activity-add-vendor-pic' : 'activity-add-contact');
        if (!addContact) return;
        const dialog = document.getElementById(isVendor ? 'activity-vendor-pic-dialog' : 'activity-pic-dialog');
        const form = dialog.querySelector('form');
        const error = form.querySelector('[role="alert"]');
        const save = form.querySelector('[type="submit"]');
        const cancel = form.querySelector('[data-cancel]');

        addContact.addEventListener('click', () => {
            if (!parent.value) return;
            form.reset();
            form.elements[key + '_id'].value = parent.value;
            form.querySelector('[data-customer-name], [data-vendor-name]').textContent = parent.selectedOptions[0].textContent.trim();
            error.classList.add('hidden');
            dialog.showModal();
            form.elements[isVendor ? 'name' : 'first_name'].focus();
        });
        cancel.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', event => {
            if (save.disabled) event.preventDefault();
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (save.disabled) return;
            save.disabled = cancel.disabled = true;
            error.classList.add('hidden');
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });
                const data = await response.json().catch(() => null);
                if (!response.ok || !data?.id) {
                    throw new Error(data?.errors ? Object.values(data.errors).flat().join('\n') : 'Gagal menyimpan PIC. Silakan coba lagi.');
                }
                const option = new Option(data.name + (data.job_role ? ' · ' + data.job_role : ''), data.id);
                option.dataset[key] = data[key + '_id'];
                options.push(option);
                if (parent.value === option.dataset[key]) sync(option.value);
                dialog.close();
            } catch (err) {
                error.textContent = err.message;
                error.classList.remove('hidden');
            } finally {
                save.disabled = cancel.disabled = false;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initContactSwitcher);
    } else {
        initContactSwitcher();
    }
})();
</script>

@if ($isCreate)
<script>
(function () {
    const form = document.getElementById('activity-create-form');
    if (!form) return;

    form.addEventListener('submit', async function (e) {
        e.preventDefault();

        const submitBtn = form.querySelector('[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        // Buka tab baru saat klik Save (agar tidak diblokir popup blocker).
        const calendarTab = window.open('about:blank', '_blank');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (response.status === 422) {
                if (calendarTab) calendarTab.close();
                if (submitBtn) submitBtn.disabled = false;
                const errors = await response.json();
                const messages = errors.errors
                    ? Object.values(errors.errors).flat().join('\n')
                    : 'Validasi gagal.';
                alert(messages);
                return;
            }

            if (!response.ok) {
                if (calendarTab) calendarTab.close();
                if (submitBtn) submitBtn.disabled = false;
                const err = await response.json().catch(() => null);
                alert(err?.message || 'Gagal menyimpan activity.');
                return;
            }

            const data = await response.json();
            const calendarUrl = data.google_calendar_url || '';
            const redirectUrl = data.redirect || @json(route('activities.index'));

            if (calendarUrl) {
                if (calendarTab && !calendarTab.closed) {
                    calendarTab.location.href = calendarUrl;
                    // Tunggu sebentar agar tab Calendar sempat load sebelum halaman utama pindah.
                    setTimeout(function () {
                        window.location.href = redirectUrl;
                    }, 400);
                    return;
                }

                // Popup diblokir — buka di tab ini sebagai fallback, atau tampilkan link.
                const opened = window.open(calendarUrl, '_blank', 'noopener');
                if (!opened) {
                    alert('Activity tersimpan. Izinkan popup browser, atau buka Google Calendar dari tombol di halaman berikutnya.');
                }
            }

            window.location.href = redirectUrl;
        } catch (err) {
            if (calendarTab) calendarTab.close();
            if (submitBtn) submitBtn.disabled = false;
            alert('Terjadi kesalahan. Coba lagi.');
        }
    });
})();
</script>
@endif
