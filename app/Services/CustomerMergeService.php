<?php

namespace App\Services;

use App\Models\Espo\Account;
use App\Models\Espo\EspoUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerMergeService
{
    /** @return Collection<int, Collection<int, Account>> */
    public function duplicateGroups(?string $search = null): Collection
    {
        $groups = collect();
        $query = Account::query()
            ->with(['assignedUser'])
            ->withCount(['opportunities', 'contacts', 'addresses', 'documents', 'quotations', 'activities'])
            ->orderBy('id');

        $query->chunkById(300, function ($accounts) use (&$groups) {
            foreach ($accounts as $account) {
                $key = self::normalizedName((string) $account->name);
                if ($key === '') {
                    continue;
                }
                $groups->put($key, ($groups->get($key, collect()))->push($account));
            }
        }, 'id');

        return $groups
            ->map(fn (Collection $accounts) => $accounts->unique('id')->sortBy('name')->values())
            ->filter(fn (Collection $accounts) => $accounts->count() > 1)
            ->filter(fn (Collection $accounts) => ! filled($search) || $accounts->contains(
                fn (Account $account) => str_contains(mb_strtolower((string) $account->name), mb_strtolower(trim((string) $search)))
            ))
            ->sortBy(fn (Collection $accounts) => mb_strtolower((string) $accounts->first()->name))
            ->values();
    }

    public function duplicateGroupFor(Account $account): Collection
    {
        $key = self::normalizedName((string) $account->name);
        if ($key === '') {
            return collect();
        }

        return $this->duplicateGroups()
            ->first(fn (Collection $group) => self::normalizedName((string) $group->first()->name) === $key)
            ?? collect();
    }

    /** @param list<string> $sourceIds
     *  @return array<string, mixed>
     */
    public function preview(string $targetId, array $sourceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $sourceIds))));
        if ($ids === [] || in_array($targetId, $ids, true)) {
            throw ValidationException::withMessages(['source_ids' => 'Pilih minimal satu customer sumber yang berbeda dari tujuan.']);
        }

        $accounts = Account::query()
            ->with(['assignedUser'])
            ->withCount(['opportunities', 'contacts', 'addresses', 'documents', 'quotations', 'activities'])
            ->whereIn('id', array_merge([$targetId], $ids))
            ->get()
            ->keyBy('id');

        if ($accounts->count() !== count($ids) + 1) {
            throw ValidationException::withMessages(['source_ids' => 'Ada customer yang tidak ditemukan atau sudah diarsipkan. Muat ulang halaman.']);
        }

        $target = $accounts->get($targetId);
        $normalized = self::normalizedName((string) $target->name);
        foreach ($accounts as $account) {
            if (self::normalizedName((string) $account->name) !== $normalized) {
                throw ValidationException::withMessages(['source_ids' => 'Customer yang dipilih bukan dalam kelompok nama yang sama.']);
            }
        }

        $sources = $accounts->except([$targetId])->values();
        $sourceKeys = $sources->pluck('id')->all();
        $movedCounts = $this->relatedCounts($sourceKeys);
        $accountOwnerIds = $accounts->pluck('assigned_user_id')->filter()->unique()->values();
        $activeAssignedUsers = $accountOwnerIds->isEmpty()
            ? collect()
            : EspoUser::query()->activeSales()->whereIn('id', $accountOwnerIds)->orderBy('name')->get();
        $opportunityAssignments = DB::table('opportunity as o')
            ->leftJoin('user as u', 'u.id', '=', 'o.assigned_user_id')
            ->whereIn('o.account_id', $sourceKeys)
            ->where('o.deleted', 0)
            ->selectRaw('o.assigned_user_id, u.name as user_name, u.is_active, u.deleted as user_deleted, COUNT(*) as opportunity_count')
            ->groupBy('o.assigned_user_id', 'u.name', 'u.is_active', 'u.deleted')
            ->orderBy('u.name')
            ->get();

        return compact('target', 'sources', 'movedCounts', 'activeAssignedUsers', 'opportunityAssignments');
    }

    /** @param list<string> $sourceIds
     *  @return array<string, int>
     */
    public function merge(string $targetId, array $sourceIds, ?string $assignedUserId, int $mergedBy): array
    {
        $preview = $this->preview($targetId, $sourceIds);
        if ($assignedUserId !== null && ! EspoUser::query()->activeSales()->whereKey($assignedUserId)->exists()) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Pilih sales aktif atau kosongkan assignment.']);
        }

        $sourceIds = $preview['sources']->pluck('id')->map(fn ($id) => (string) $id)->all();
        $sourceAccounts = $preview['sources']->map(fn (Account $account) => [
            'id' => (string) $account->id,
            'name' => (string) $account->name,
        ])->all();

        return DB::transaction(function () use ($targetId, $sourceIds, $assignedUserId, $mergedBy, $sourceAccounts) {
            $locked = Account::query()
                ->whereIn('id', array_merge([$targetId], $sourceIds))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($locked->count() !== count($sourceIds) + 1) {
                throw ValidationException::withMessages(['source_ids' => 'Data customer berubah. Muat ulang sebelum merge.']);
            }

            $target = $locked->get($targetId);
            $sources = $locked->except([$targetId]);
            $normalizedTargetName = self::normalizedName((string) $target->name);
            if ($sources->contains(fn (Account $source) => self::normalizedName((string) $source->name) !== $normalizedTargetName)) {
                throw ValidationException::withMessages(['source_ids' => 'Nama customer berubah. Ulangi proses deteksi dan review.']);
            }
            if ($assignedUserId !== null && ! EspoUser::query()->activeSales()->whereKey($assignedUserId)->exists()) {
                throw ValidationException::withMessages(['assigned_user_id' => 'Sales yang dipilih sudah tidak aktif. Pilih sales aktif atau kosongkan assignment.']);
            }
            $movedCounts = $this->relatedCounts($sourceIds);

            $this->moveEmailAndPhoneLinks($sourceIds, (string) $target->id);
            $this->preserveSingleDefaultAddress((string) $target->id, $sourceIds);
            foreach ([
                'opportunity' => 'account_id',
                'contact' => 'account_id',
                'crm_customer_addresses' => 'account_id',
                'crm_customer_documents' => 'account_id',
                'crm_quotations' => 'account_id',
                'crm_activities' => 'account_id',
                'crm_commission_expenses' => 'account_id',
            ] as $table => $column) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    $updates = [$column => $target->id];
                    if (Schema::hasColumn($table, 'updated_at')) {
                        $updates['updated_at'] = now();
                    }
                    if (Schema::hasColumn($table, 'modified_at')) {
                        $updates['modified_at'] = now();
                    }
                    DB::table($table)->whereIn($column, $sourceIds)->update($updates);
                }
            }

            $this->fillBlankTargetFields($target, $sources);
            $target->assigned_user_id = $assignedUserId;
            $target->modified_at = now();
            $target->save();

            Account::query()->whereIn('id', $sourceIds)->update([
                'deleted' => 1,
                'modified_at' => now(),
            ]);

            DB::table('crm_customer_merge_logs')->insert([
                'target_account_id' => $target->id,
                'target_account_name' => $target->name,
                'source_accounts' => json_encode($sourceAccounts, JSON_THROW_ON_ERROR),
                'moved_counts' => json_encode($movedCounts, JSON_THROW_ON_ERROR),
                'assigned_user_id' => $assignedUserId,
                'merged_by' => $mergedBy,
                'created_at' => now(),
            ]);

            return $movedCounts;
        });
    }

    public static function normalizedName(string $name): string
    {
        $name = Str::lower(Str::ascii(trim($name)));
        $name = preg_replace('/\b(perseroan terbatas|pt|cv|tbk|persero|ud|firma)\b/u', ' ', $name) ?? $name;
        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name) ?? $name;

        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    /** @param list<string> $sourceIds
     *  @return array<string, int>
     */
    protected function relatedCounts(array $sourceIds): array
    {
        $counts = [];
        foreach ([
            'opportunities' => ['opportunity', 'account_id'],
            'contacts' => ['contact', 'account_id'],
            'addresses' => ['crm_customer_addresses', 'account_id'],
            'documents' => ['crm_customer_documents', 'account_id'],
            'quotations' => ['crm_quotations', 'account_id'],
            'activities' => ['crm_activities', 'account_id'],
            'commission_expenses' => ['crm_commission_expenses', 'account_id'],
        ] as $label => [$table, $column]) {
            $counts[$label] = Schema::hasTable($table) && Schema::hasColumn($table, $column)
                ? (int) DB::table($table)->whereIn($column, $sourceIds)->count()
                : 0;
        }
        foreach ([
            'email_links' => ['entity_email_address', 'email_address_id'],
            'phone_links' => ['entity_phone_number', 'phone_number_id'],
        ] as $label => [$table, $valueColumn]) {
            $counts[$label] = Schema::hasTable($table)
                ? (int) DB::table($table)->where('entity_type', 'Account')->whereIn('entity_id', $sourceIds)->where('deleted', 0)->count()
                : 0;
        }

        return $counts;
    }

    protected function fillBlankTargetFields(Account $target, Collection $sources): void
    {
        $fields = [
            'type', 'industry', 'website', 'description',
            'billing_address_street', 'billing_address_city', 'billing_address_state',
            'billing_address_country', 'billing_address_postal_code',
            'crm_payment_level', 'crm_top', 'crm_province_code', 'crm_regency_code',
            'crm_district_code', 'crm_billing_district',
        ];

        foreach ($fields as $field) {
            if (filled($target->{$field})) {
                continue;
            }
            $value = $sources->first(fn (Account $source) => filled($source->{$field}))?->{$field};
            if (filled($value)) {
                $target->{$field} = $value;
            }
        }
    }

    /** @param list<string> $sourceIds */
    protected function moveEmailAndPhoneLinks(array $sourceIds, string $targetId): void
    {
        foreach ([
            ['entity_email_address', 'email_address_id'],
            ['entity_phone_number', 'phone_number_id'],
        ] as [$table, $valueColumn]) {
            $sourceLinks = DB::table($table)
                ->where('entity_type', 'Account')
                ->whereIn('entity_id', $sourceIds)
                ->where('deleted', 0)
                ->orderByDesc('primary')
                ->get();
            $targetLinks = DB::table($table)
                ->where('entity_type', 'Account')
                ->where('entity_id', $targetId)
                ->where('deleted', 0)
                ->get()
                ->keyBy($valueColumn);
            $hasPrimary = $targetLinks->contains(fn ($link) => (int) $link->primary === 1);

            foreach ($sourceLinks as $link) {
                if ($targetLinks->has($link->{$valueColumn})) {
                    DB::table($table)->where('id', $link->id)->update(['deleted' => 1, 'primary' => 0]);
                    continue;
                }

                $makePrimary = ! $hasPrimary && (int) $link->primary === 1;
                DB::table($table)->where('id', $link->id)->update([
                    'entity_id' => $targetId,
                    'primary' => $makePrimary ? 1 : 0,
                ]);
                if ($makePrimary) {
                    $hasPrimary = true;
                }
                $targetLinks->put($link->{$valueColumn}, $link);
            }
        }
    }

    /** @param list<string> $sourceIds */
    protected function preserveSingleDefaultAddress(string $targetId, array $sourceIds): void
    {
        $table = 'crm_customer_addresses';
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach (['is_default_billing', 'is_default_shipping'] as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            $defaultSourceIds = DB::table($table)
                ->whereIn('account_id', $sourceIds)
                ->where($column, 1)
                ->orderBy('id')
                ->pluck('id');
            if ($defaultSourceIds->isEmpty()) {
                continue;
            }

            $targetHasDefault = DB::table($table)
                ->where('account_id', $targetId)
                ->where($column, 1)
                ->exists();
            $keepId = $targetHasDefault ? null : $defaultSourceIds->first();
            $demoteIds = $defaultSourceIds->reject(fn ($id) => $keepId !== null && (string) $id === (string) $keepId)->all();

            if ($demoteIds !== []) {
                $updates = [$column => 0];
                if (Schema::hasColumn($table, 'updated_at')) {
                    $updates['updated_at'] = now();
                }
                DB::table($table)->whereIn('id', $demoteIds)->update($updates);
            }
        }
    }
}
