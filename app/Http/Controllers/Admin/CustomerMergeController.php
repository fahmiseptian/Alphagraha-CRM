<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Espo\Account;
use App\Models\Espo\EspoUser;
use App\Models\User;
use App\Services\CustomerMergeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerMergeController extends Controller
{
    public function index(Request $request, CustomerMergeService $merger)
    {
        $recentMerges = DB::table('crm_customer_merge_logs')->orderByDesc('id')->limit(10)->get();
        $mergerIds = $recentMerges->pluck('merged_by')->unique()->all();
        $mergerNames = User::query()->whereIn('id', $mergerIds)->pluck('name', 'id');

        $recentMerges->transform(function ($log) use ($mergerNames) {
            $log->source_accounts = is_array($log->source_accounts)
                ? $log->source_accounts
                : (json_decode((string) $log->source_accounts, true) ?: []);
            $log->moved_counts = is_array($log->moved_counts)
                ? $log->moved_counts
                : (json_decode((string) $log->moved_counts, true) ?: []);
            $log->merger_name = $mergerNames->get($log->merged_by, 'User #'.$log->merged_by);

            return $log;
        });

        return view('admin.customer-merge.index', [
            'groups' => $merger->duplicateGroups(trim((string) $request->query('q', ''))),
            'search' => trim((string) $request->query('q', '')),
            'recentMerges' => $recentMerges,
        ]);
    }

    public function show(Account $account, CustomerMergeService $merger)
    {
        $accounts = $merger->duplicateGroupFor($account);
        abort_unless($accounts->count() > 1, 404);

        $defaultTarget = $accounts->sortByDesc('opportunities_count')->first();

        return view('admin.customer-merge.show', compact('accounts', 'defaultTarget'));
    }

    public function preview(Request $request, CustomerMergeService $merger)
    {
        $data = $request->validate([
            'target_id' => ['required', 'string', Rule::exists('account', 'id')->where('deleted', 0)],
            'source_ids' => ['required', 'array', 'min:1'],
            'source_ids.*' => ['required', 'string', 'distinct', Rule::exists('account', 'id')->where('deleted', 0)],
        ]);

        $preview = $merger->preview($data['target_id'], $data['source_ids']);
        $salesUsers = EspoUser::query()->activeSales()->orderBy('name')->get([
            'id', 'name', 'first_name', 'last_name', 'user_name',
        ]);
        $currentOwnerId = (string) ($preview['target']->assigned_user_id ?? '');
        $suggestedOwnerId = $salesUsers->contains(fn ($user) => (string) $user->id === $currentOwnerId)
            ? $currentOwnerId
            : (string) ($preview['activeAssignedUsers']->first()?->id ?? '');

        return view('admin.customer-merge.preview', $preview + [
            'salesUsers' => $salesUsers,
            'suggestedOwnerId' => $suggestedOwnerId,
        ]);
    }

    public function merge(Request $request, CustomerMergeService $merger)
    {
        $data = $request->validate([
            'target_id' => ['required', 'string', Rule::exists('account', 'id')->where('deleted', 0)],
            'source_ids' => ['required', 'array', 'min:1'],
            'source_ids.*' => ['required', 'string', 'distinct', Rule::exists('account', 'id')->where('deleted', 0)],
            'assigned_user_id' => ['nullable', 'string'],
            'confirm_merge' => ['accepted'],
        ]);

        $movedCounts = $merger->merge(
            (string) $data['target_id'],
            $data['source_ids'],
            filled($data['assigned_user_id'] ?? null) ? (string) $data['assigned_user_id'] : null,
            (int) $request->user()->id,
        );

        return redirect()->route('customer-merge.index')
            ->with('success', 'Customer berhasil digabung. Relasi yang dipindahkan: '.collect($movedCounts)
                ->filter(fn ($count) => $count > 0)
                ->map(fn ($count, $label) => str_replace('_', ' ', $label).': '.$count)
                ->implode(', '));
    }
}
