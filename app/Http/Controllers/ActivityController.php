<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToUser;
use App\Models\Activity;
use App\Models\Brand;
use App\Models\Espo\Account;
use App\Models\Espo\Contact;
use App\Models\Espo\EspoUser;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPic;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityController extends Controller
{
    use ScopesToUser;

    public function index(Request $request)
    {
        if (! auth()->user()?->isFinance()) {
            Activity::approvePastPendingEvents();
        }

        $filter = $request->get('filter', 'upcoming');
        $type = $request->get('type');
        $filters = $request->validate([
            'sales_id' => ['nullable', 'string'],
            'account_id' => ['nullable', 'string'],
            'vendor_id' => ['nullable', 'integer', 'exists:crm_vendors,id'],
            'brand_id' => ['nullable', 'integer', 'exists:crm_brands,id'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'sort' => ['nullable', Rule::in(['subject', 'type', 'starts_at', 'status', 'priority'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $salesId = trim((string) ($filters['sales_id'] ?? ''));
        $accountId = trim((string) ($filters['account_id'] ?? ''));
        $vendorId = (string) ($filters['vendor_id'] ?? '');
        $brandId = (string) ($filters['brand_id'] ?? '');
        $fromDate = $filters['from_date'] ?? '';
        $toDate = $filters['to_date'] ?? '';
        $sort = $filters['sort'] ?? 'starts_at';
        $direction = $filters['direction'] ?? 'asc';

        $query = Activity::with(['account', 'contact.emailAddresses', 'contact.phoneNumbers', 'lead', 'assignee', 'creator', 'participants', 'vendor', 'brand']);

        // Sales hanya melihat aktivitas miliknya.
        if (! $this->isAdmin() && ! auth()->user()?->isFinance()) {
            $query->where(function ($activityQuery) use ($filter) {
                $activityQuery
                    ->where('assigned_to', auth()->id())
                    ->orWhereHas('participants', fn ($participantQuery) => $participantQuery->whereKey(auth()->id()));

                if ($filter === 'all') {
                    $activityQuery->orWhere('created_by', auth()->id());
                }
            });
            $salesId = '';
        } elseif ($salesId !== '' && EspoUser::query()->activityUserFilter($request->boolean('include_inactive_sales'))->whereKey($salesId)->exists()) {
            $query->where('assigned_to', $salesId);
        } else {
            $salesId = '';
        }

        $filterVendors = Vendor::query()->active()->ordered()->get(['id', 'name']);
        if ($vendorId !== '' && $filterVendors->contains('id', (int) $vendorId)) {
            $query->where('vendor_id', $vendorId);
        } else {
            $vendorId = '';
        }

        $filterBrands = Brand::query()->active()->ordered()->get(['id', 'name']);
        if ($brandId !== '' && $filterBrands->contains('id', (int) $brandId)) {
            $query->where('brand_id', $brandId);
        } else {
            $brandId = '';
        }

        $filterAccounts = $this->scopeAssigned(Account::query())->orderBy('name')->get(['id', 'name']);
        if ($accountId !== '' && $filterAccounts->contains('id', $accountId)) {
            $query->where('account_id', $accountId);
        } else {
            $accountId = '';
        }

        if ($fromDate !== '') {
            $query->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('created_at', '<=', $toDate);
        }

        if ($type) {
            $query->where('type', $type);
        }

        match ($filter) {
            'overdue' => $query->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('due_at')->where('due_at', '<', now()),
            'completed' => $query->where('status', 'completed'),
            'pending' => $query->where('type', Activity::TYPE_EVENT_TRAINING)
                ->where('approval_status', Activity::APPROVAL_PENDING),
            'all' => null,
            default => $query->whereNotIn('status', ['completed', 'cancelled']),
        };

        $activities = $query->orderByRaw($sort.' IS NULL')
            ->orderBy($sort, $direction)
            ->paginate(20)->withQueryString();

        return view('activities.index', [
            'activities' => $activities,
            'filter' => $filter,
            'type' => $type,
            'types' => Activity::TYPES,
            'salesId' => $salesId,
            'salesUsers' => ($this->isAdmin() || auth()->user()?->isFinance())
                ? EspoUser::query()->activityUserFilter($request->boolean('include_inactive_sales'))->orderBy('name')->get(['id', 'name', 'first_name', 'last_name', 'user_name', 'is_active'])
                : collect(),
            'filterAccounts' => $filterAccounts,
            'accountId' => $accountId,
            'filterVendors' => $filterVendors,
            'vendorId' => $vendorId,
            'filterBrands' => $filterBrands,
            'brandId' => $brandId,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }

    public function create(Request $request)
    {
        $this->authorizeActivityManagement(true);

        $now = \Illuminate\Support\Carbon::now();
        $type = $request->string('type')->toString();
        if (! array_key_exists($type, Activity::TYPES)) {
            $type = 'followup';
        }

        return view('activities.create', $this->formData() + [
            'activity' => new Activity(['type' => $type, 'priority' => 'normal', 'status' => 'planned', 'starts_at' => $now, 'ends_at' => $now->copy()->addHours(2)]),
            'presetAccount' => $request->get('account_id'),
            'presetLead' => $request->get('lead_id'),
        ]);
    }

    public function show(Activity $activity)
    {
        $this->authorizeOwnership($activity, allowParticipant: true);
        $activity->load(['account', 'contact.emailAddresses', 'contact.phoneNumbers', 'lead', 'assignee', 'creator', 'approver', 'brand', 'vendor', 'vendorPic']);

        return view('activities.show', [
            'activity' => $activity,
            'mediaByCollection' => collect(Activity::MEDIA_COLLECTIONS)
                ->mapWithKeys(fn ($label, $key) => [$key => $activity->getMedia($key)]),
        ]);
    }

    public function storeVendorPic(Request $request)
    {
        $this->authorizeActivityManagement(true);
        $data = $request->validate([
            'vendor_id' => ['required', 'integer', Rule::exists('crm_vendors', 'id')->where('is_active', 1)],
            'name' => ['required', 'string', 'max:255'],
            'job_role' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        $vendor = Vendor::query()->active()->findOrFail($data['vendor_id']);
        $pic = $vendor->pics()->create($data);

        return response()->json($pic->only(['id', 'vendor_id', 'name', 'job_role']), 201);
    }

    public function store(Request $request)
    {
        $this->authorizeActivityManagement(true);

        $data = $this->validateData($request);
        $data['created_by'] = auth()->id();
        $data['assigned_to'] = $data['assigned_to'] ?? auth()->id();
        $participantIds = $data['join_with'] ?? [];
        unset($data['join_with']);
        $data['due_at'] = $data['ends_at'] ?? null;

        $activity = new Activity($data);
        $activity->syncEventApproval(auth()->user());
        $activity->save();
        $activity->participants()->sync($participantIds);
        $this->syncEventApprovalNotifications($activity);
        app(NotificationService::class)->notifyActivityAssigned($activity, $participantIds);

        $calendarUrl = $activity->googleCalendarUrl();
        $editUrl = route('activities.edit', $activity);
        $message = $activity->isEventApprovalPending()
            ? 'Event/Training tersimpan dan menunggu approval Superadmin.'
            : 'Activity berhasil dibuat.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'google_calendar_url' => $calendarUrl,
                'redirect' => $editUrl,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('activities.edit', $activity)
            ->with('success', $message.' Jika tab Calendar tidak terbuka, klik tombol di bawah.')
            ->with('google_calendar_url', $calendarUrl);
    }

    public function edit(Activity $activity)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);
        Activity::approvePastPendingEvents();
        $activity->refresh();
        $activity->loadMissing('approver');

        return view('activities.edit', $this->formData() + [
            'activity' => $activity,
            'mediaByCollection' => collect(Activity::MEDIA_COLLECTIONS)
                ->mapWithKeys(fn ($label, $key) => [$key => $activity->getMedia($key)]),
        ]);
    }

    public function update(Request $request, Activity $activity)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);

        $data = $this->validateData($request, $activity);
        $data['due_at'] = $data['ends_at'] ?? null;
        $participantIds = $data['join_with'] ?? [];
        unset($data['join_with']);
        $wasPending = $activity->isEventApprovalPending();
        $activity->fill($data);
        $activity->syncEventApproval(auth()->user());
        $activity->completeIfEvidenceSubmitted();
        $activity->save();
        $activity->participants()->sync($participantIds);
        $this->syncEventApprovalNotifications($activity, $wasPending);

        if (in_array($activity->status, ['completed', 'cancelled'], true)) {
            app(NotificationService::class)->markActivityDueActioned($activity);
        }

        $message = $activity->isEventApprovalPending()
            ? 'Activity diupdate. Event/Training masih menunggu approval Superadmin.'
            : 'Activity updated successfully.';

        return redirect()->route('activities.edit', $activity)->with('success', $message);
    }

    public function destroy(Activity $activity)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);
        $activity->delete();

        return back()->with('success', 'Activity deleted.');
    }

    public function complete(Activity $activity)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);

        if (in_array($activity->status, ['completed', 'cancelled'], true)) {
            return back()->with('error', 'Activity sudah selesai atau dibatalkan.');
        }
        if ($activity->completionEvidenceIsRequired() && ! $activity->completionEvidenceSubmitted()) {
            return back()->with('error', 'Isi Hasil dan unggah Bukti sebelum menyelesaikan Activity.');
        }

        $activity->update(['status' => 'completed', 'completed_at' => now()]);

        app(NotificationService::class)->markActivityDueActioned($activity);

        return back()->with('success', 'Activity marked as completed.');
    }

    public function approve(Request $request, Activity $activity)
    {
        $this->authorizeActivityManagement();
        if (! auth()->user()?->canApproveEventTraining()) {
            abort(403);
        }
        $this->authorizeOwnership($activity);
        Activity::approvePastPendingEvents();
        $activity->refresh();

        if (! $activity->isEventTraining()) {
            return back()->with('error', 'Hanya Event/Training yang memerlukan approval.');
        }

        if (! $activity->isEventApprovalPending()) {
            return back()->with('error', 'Event/Training tidak dalam status menunggu approval.');
        }

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $activity->approval_status = Activity::APPROVAL_APPROVED;
        $activity->approved_by = auth()->id();
        $activity->approved_at = now();
        $activity->approval_note = $data['note'] ?? null;
        $activity->save();

        $notifications = app(NotificationService::class);
        $notifications->notifyEventApproved($activity, $data['note'] ?? null);
        $notifications->markEventApprovalActioned($activity->id);

        return back()->with('success', 'Event/Training disetujui.');
    }

    public function reject(Request $request, Activity $activity)
    {
        $this->authorizeActivityManagement();
        if (! auth()->user()?->canApproveEventTraining()) {
            abort(403);
        }
        $this->authorizeOwnership($activity);

        if (! $activity->isEventTraining()) {
            return back()->with('error', 'Hanya Event/Training yang memerlukan approval.');
        }

        if (! $activity->isEventApprovalPending()) {
            return back()->with('error', 'Event/Training tidak dalam status menunggu approval.');
        }

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $activity->approval_status = Activity::APPROVAL_REJECTED;
        $activity->approved_by = auth()->id();
        $activity->approved_at = now();
        $activity->approval_note = $data['note'] ?? null;
        $activity->save();

        $notifications = app(NotificationService::class);
        $notifications->notifyEventRejected($activity, $data['note'] ?? null);
        $notifications->markEventApprovalActioned($activity->id);

        return back()->with('success', 'Event/Training ditolak.');
    }

    protected function validateData(Request $request, ?Activity $activity = null): array
    {
        $isEvent = $request->input('type') === Activity::TYPE_EVENT_TRAINING;
        $withVendor = $isEvent && $request->input('event_partner') === 'vendor';
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Activity::TYPES))],
            'event_partner' => [Rule::excludeIf(! $isEvent), 'required', Rule::in(['vendor', 'customer'])],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'result' => ['nullable', 'string'],
            'account_id' => [Rule::excludeIf($withVendor), 'required', 'string', Rule::exists('account', 'id')->where('deleted', 0)],
            'contact_id' => [
                Rule::excludeIf($withVendor), 'required', 'string',
                Rule::exists('contact', 'id')->where('deleted', 0)->where('account_id', $request->input('account_id')),
            ],
            'location' => ['required', 'string', 'max:255'],
            'lead_id' => ['nullable', 'string'],
            'status' => ['required', Rule::in(array_keys(Activity::STATUSES))],
            'priority' => ['required', Rule::in(['low', 'normal', 'high'])],
            'due_at' => ['nullable', 'date'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'reminder_at' => ['nullable', 'date'],
            'assigned_to' => ['nullable', Rule::exists('user', 'id')->where('deleted', 0)],
            'join_with' => ['nullable', 'array'],
            'join_with.*' => ['string', Rule::exists('user', 'id')->where('deleted', 0)],
            'brand_id' => [Rule::excludeIf(! $withVendor), 'required', 'integer', 'exists:crm_brands,id'],
            'vendor_id' => [Rule::excludeIf(! $withVendor), 'required', 'integer', 'exists:crm_vendors,id'],
            'vendor_pic_id' => [Rule::excludeIf(! $withVendor), 'required', 'integer', Rule::exists('crm_vendor_pics', 'id')->where('vendor_id', $request->input('vendor_id'))],
        ]);

        $completionWasDue = $activity?->ends_at?->lte(now()) ?? false;
        $completionWillBeDue = Carbon::parse($data['ends_at'])->lte(now());
        $completionEvidenceRequired = ! in_array($data['type'], Activity::COMPLETION_EVIDENCE_OPTIONAL_TYPES, true)
            && ($completionWasDue || $completionWillBeDue);
        if ($activity && $completionEvidenceRequired) {
            $errors = [];
            if (! filled(trim((string) ($data['result'] ?? '')))) {
                $errors['result'] = 'Hasil wajib diisi setelah waktu activity selesai.';
            }
            if ($activity->getMedia('proof')->isEmpty()) {
                $errors['proof'] = 'Bukti kegiatan wajib diunggah setelah waktu activity selesai.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $data['assigned_to'] = $data['assigned_to'] ?? auth()->id();

        unset($data['event_partner']);
        if ($withVendor) {
            $data['account_id'] = null;
            $data['contact_id'] = null;
            return $data;
        }

        $data['brand_id'] = $data['vendor_id'] = $data['vendor_pic_id'] = null;
        if (! $this->scopeAssigned(Account::query())->whereKey($data['account_id'])->exists()) {
            abort(403, 'Anda tidak memiliki akses ke customer ini.');
        }

        return $data;
    }

    protected function formData(): array
    {
        $accounts = $this->scopeAssigned(Account::query())->orderBy('name')->get(['id', 'name', 'assigned_user_id']);
        $contacts = Contact::query()
            ->whereIn('account_id', $accounts->pluck('id'))
            ->with(['emailAddresses', 'phoneNumbers'])
            ->orderBy('first_name')->get(['id', 'account_id', 'first_name', 'last_name', 'name', 'job_role']);

        $users = User::internalActive()->orderBy('name')->get(['id', 'name']);

        return [
            'accounts' => $accounts,
            'contacts' => $contacts,
            'brands' => Brand::query()->active()->ordered()->get(['id', 'name']),
            'vendors' => Vendor::query()->active()->ordered()->get(['id', 'name']),
            'vendorPics' => VendorPic::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'vendor_id', 'name', 'job_role']),
            'users' => $users,
            'filterAccountsByAssignee' => $this->isAdmin(),
            'types' => Activity::TYPES,
            'statuses' => Activity::STATUSES,
        ];
    }

    protected function authorizeOwnership(Activity $activity, bool $allowParticipant = false): void
    {
        $isParticipant = $allowParticipant && $activity->participants()
            ->whereKey(auth()->id())
            ->exists();

        if (! $this->isAdmin()
            && ! auth()->user()?->isFinance()
            && $activity->assigned_to !== auth()->id()
            && $activity->created_by !== auth()->id()
            && ! $isParticipant) {
            abort(403, 'You do not have access to this activity.');
        }
    }

    protected function authorizeActivityManagement(bool $creating = false): void
    {
        if ($creating) {
            return;
        }

        abort_if(auth()->user()?->isFinance(), 403, 'Finance hanya dapat melihat activity.');
    }

    protected function syncEventApprovalNotifications(Activity $activity, bool $wasPending = false): void
    {
        $notifications = app(NotificationService::class);

        if ($activity->isEventApprovalPending()) {
            $notifications->notifyEventApprovalRequested($activity);

            return;
        }

        if ($wasPending) {
            $notifications->markEventApprovalActioned($activity->id);
        }
    }
}
