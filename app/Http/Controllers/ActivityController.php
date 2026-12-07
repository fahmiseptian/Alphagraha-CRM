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
use Illuminate\Validation\Rule;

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
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ]);
        $salesId = trim((string) ($filters['sales_id'] ?? ''));
        $accountId = trim((string) ($filters['account_id'] ?? ''));
        $fromDate = $filters['from_date'] ?? '';
        $toDate = $filters['to_date'] ?? '';

        $query = Activity::with(['account', 'contact.emailAddresses', 'contact.phoneNumbers', 'lead', 'assignee', 'creator', 'participants']);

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
        } elseif ($salesId !== '' && EspoUser::query()->activeSales()->whereKey($salesId)->exists()) {
            $query->where('assigned_to', $salesId);
        } else {
            $salesId = '';
        }

        $filterAccounts = $this->scopeAssigned(Account::query())->orderBy('name')->get(['id', 'name']);
        if ($accountId !== '' && $filterAccounts->contains('id', $accountId)) {
            $query->where('account_id', $accountId);
        } else {
            $accountId = '';
        }

        if ($fromDate !== '') {
            $query->whereDate('starts_at', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('starts_at', '<=', $toDate);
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

        $activities = $query->orderByRaw('due_at IS NULL, due_at ASC')
            ->paginate(20)->withQueryString();

        return view('activities.index', [
            'activities' => $activities,
            'filter' => $filter,
            'type' => $type,
            'types' => Activity::TYPES,
            'salesId' => $salesId,
            'salesUsers' => ($this->isAdmin() || auth()->user()?->isFinance()) ? EspoUser::query()->activeSales()->orderBy('name')->get(['id', 'name', 'first_name', 'last_name', 'user_name']) : collect(),
            'filterAccounts' => $filterAccounts,
            'accountId' => $accountId,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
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
        $activity->load(['account', 'contact.emailAddresses', 'contact.phoneNumbers', 'lead', 'assignee', 'creator', 'approver']);

        return view('activities.show', [
            'activity' => $activity,
            'mediaByCollection' => collect(Activity::MEDIA_COLLECTIONS)
                ->mapWithKeys(fn ($label, $key) => [$key => $activity->getMedia($key)]),
        ]);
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

        $data = $this->validateData($request);
        $data['due_at'] = $data['ends_at'] ?? null;
        $participantIds = $data['join_with'] ?? [];
        unset($data['join_with']);
        $wasPending = $activity->isEventApprovalPending();
        $activity->fill($data);
        $activity->syncEventApproval(auth()->user());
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

    protected function validateData(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Activity::TYPES))],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'account_id' => [Rule::requiredIf($request->input('type') !== Activity::TYPE_EVENT_TRAINING), 'nullable', 'string', Rule::exists('account', 'id')->where('deleted', 0)],
            'contact_id' => [
                Rule::requiredIf($request->input('type') !== Activity::TYPE_EVENT_TRAINING), 'nullable', 'string',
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
            'brand_id' => [Rule::requiredIf($request->input('type') === Activity::TYPE_EVENT_TRAINING), 'nullable', 'integer', 'exists:crm_brands,id'],
            'vendor_id' => [Rule::requiredIf($request->input('type') === Activity::TYPE_EVENT_TRAINING), 'nullable', 'integer', 'exists:crm_vendors,id'],
            'vendor_pic_id' => [Rule::requiredIf($request->input('type') === Activity::TYPE_EVENT_TRAINING), 'nullable', 'integer', Rule::exists('crm_vendor_pics', 'id')->where('vendor_id', $request->input('vendor_id'))],
        ]);

        $data['assigned_to'] = $data['assigned_to'] ?? auth()->id();

        if ($data['type'] === Activity::TYPE_EVENT_TRAINING) {
            $data['account_id'] = null;
            $data['contact_id'] = null;
        } else {
            $data['brand_id'] = $data['vendor_id'] = $data['vendor_pic_id'] = null;
        }

        if ($data['type'] === Activity::TYPE_EVENT_TRAINING) {
            return $data;
        }

        // Customer selalu mengikuti pemilik/pembuat Activity, bukan user yang dipilih pada Assigned to.
        $accountQuery = Account::query()
            ->whereKey($request->input('account_id'))
            ->where('assigned_user_id', auth()->id());

        if (! $accountQuery->exists()) {
            abort(403, 'Anda tidak memiliki akses ke customer ini.');
        }

        return $data;
    }

    protected function formData(): array
    {
        // Daftar Customer tetap milik pembuat Activity walaupun Assigned to diarahkan ke sales lain.
        $accountQuery = Account::query()->where('assigned_user_id', auth()->id());
        $accounts = $accountQuery->orderBy('name')->get(['id', 'name', 'assigned_user_id']);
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
