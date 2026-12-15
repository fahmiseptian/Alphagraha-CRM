<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Industry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CustomerCategoryAnalyticController extends Controller
{
    private const UNASSIGNED_SALES = '__unassigned__';

    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canViewCustomers(), 403);

        $salesUsers = User::query()
            ->internalActive()
            ->get()
            ->filter(fn (User $candidate) => $candidate->isSales())
            ->sortBy(fn (User $candidate) => mb_strtolower($candidate->display_name))
            ->values();

        $ownActiveSales = $salesUsers->firstWhere('id', (string) $user->getKey());
        $defaultSalesId = (string) ($ownActiveSales?->getKey() ?? $salesUsers->first()?->getKey() ?? '');
        $salesId = $user->isSales()
            ? (string) $user->getKey()
            : (string) $request->query('sales_id', $defaultSalesId);
        if ($salesId === '') {
            $salesId = $defaultSalesId;
        }
        $year = (int) $request->query('year', now()->year);
        $quarter = (string) $request->query('quarter', (string) (intdiv(now()->month - 1, 3) + 1));
        $selectedCategory = trim((string) $request->query('category', ''));
        $categoryOptions = Industry::query()->ordered()->pluck('name')
            ->merge(DB::table('account')->where('deleted', 0)->whereNotNull('industry')->where('industry', '<>', '')->distinct()->orderBy('industry')->pluck('industry'))
            ->push('Tidak dikategorikan')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values();

        $request->merge([
            'sales_id' => $salesId,
            'year' => $year,
            'quarter' => $quarter,
        ]);

        $request->validate([
            'sales_id' => ['nullable', 'string', Rule::in(array_merge(
                $salesUsers->pluck('id')->map(fn ($id) => (string) $id)->all(),
                $user->isSales() ? [] : [self::UNASSIGNED_SALES]
            ))],
            'year' => ['required', 'integer', 'between:2000,'.(now()->year + 1)],
            'quarter' => ['required', Rule::in(['all', '1', '2', '3', '4'])],
            'category' => ['nullable', 'string', 'max:255'],
        ]);

        $hasFilters = $salesId !== '';
        $topCategories = collect();
        $allCategories = collect();
        $topCustomers = collect();
        $selectedCustomers = collect();
        $totalCustomers = 0;
        $totalDeals = 0;

        if ($hasFilters) {
            $startMonth = $quarter === 'all' ? 1 : (((int) $quarter - 1) * 3) + 1;
            $endMonth = $quarter === 'all' ? 12 : $startMonth + 2;
            $periodStart = Carbon::create($year, $startMonth, 1)->startOfDay();
            $periodEnd = Carbon::create($year, $endMonth, 1)->endOfMonth();

            $dealCounts = DB::table('opportunity')
                ->select('account_id', DB::raw('COUNT(*) as deal_count'))
                ->where('deleted', 0)
                ->whereNotNull('account_id')
                ->whereBetween('close_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                ->groupBy('account_id');

            $salesOrderCounts = DB::table('crm_opportunity_sales_orders as sales_orders')
                ->join('opportunity as sales_order_opportunity', 'sales_order_opportunity.id', '=', 'sales_orders.opportunity_id')
                ->select('sales_order_opportunity.account_id', DB::raw('COUNT(*) as sales_order_count'))
                ->whereNull('sales_orders.deleted_at')
                ->where('sales_order_opportunity.deleted', 0)
                ->whereNotNull('sales_order_opportunity.account_id')
                ->whereBetween('sales_orders.created_at', [$periodStart, $periodEnd])
                ->groupBy('sales_order_opportunity.account_id');

            $activityCounts = DB::table('crm_activities')
                ->select('account_id', DB::raw('COUNT(*) as activity_count'))
                ->whereNotNull('account_id')
                ->whereBetween('created_at', [$periodStart, $periodEnd])
                ->groupBy('account_id');

            $customers = DB::table('account')
                ->leftJoinSub($dealCounts, 'period_deals', fn ($join) => $join->on('period_deals.account_id', '=', 'account.id'))
                ->leftJoinSub($salesOrderCounts, 'period_sales_orders', fn ($join) => $join->on('period_sales_orders.account_id', '=', 'account.id'))
                ->leftJoinSub($activityCounts, 'period_activities', fn ($join) => $join->on('period_activities.account_id', '=', 'account.id'))
                ->where('account.deleted', 0)
                ->when($salesId === self::UNASSIGNED_SALES, function ($query) {
                    $query->where(function ($assignment) {
                        $assignment->whereNull('account.assigned_user_id')->orWhere('account.assigned_user_id', '');
                    });
                }, fn ($query) => $query->where('account.assigned_user_id', $salesId));

            $rawCategories = (clone $customers)
                ->select('account.industry')
                ->selectRaw('COUNT(*) as customer_count')
                ->selectRaw('COALESCE(SUM(period_deals.deal_count), 0) as deal_count')
                ->selectRaw('COALESCE(SUM(period_sales_orders.sales_order_count), 0) as sales_order_count')
                ->selectRaw('COALESCE(SUM(period_activities.activity_count), 0) as activity_count')
                ->groupBy('account.industry')
                ->get();

            $allCategories = $rawCategories
                ->groupBy(fn ($row) => trim((string) $row->industry) ?: 'Tidak dikategorikan')
                ->map(fn ($rows, $categoryName) => (object) [
                    'category_name' => $categoryName,
                    'customer_count' => (int) $rows->sum('customer_count'),
                    'deal_count' => (int) $rows->sum('deal_count'),
                    'sales_order_count' => (int) $rows->sum('sales_order_count'),
                    'activity_count' => (int) $rows->sum('activity_count'),
                ])
                ->sort(function ($a, $b) {
                    return ($b->customer_count <=> $a->customer_count)
                        ?: strcasecmp($a->category_name, $b->category_name);
                })
                ->values();

            $topCategories = $allCategories->take(5)->values();
            $totalCustomers = (int) $allCategories->sum('customer_count');
            $totalDeals = (int) $allCategories->sum('deal_count');

            $topCustomers = (clone $customers)
                ->select('account.id', 'account.name', 'account.industry')
                ->selectRaw('COALESCE(period_deals.deal_count, 0) as deal_count')
                ->selectRaw('COALESCE(period_sales_orders.sales_order_count, 0) as sales_order_count')
                ->selectRaw('COALESCE(period_activities.activity_count, 0) as activity_count')
                ->whereNotNull('period_deals.deal_count')
                ->orderByDesc('period_deals.deal_count')
                ->orderBy('account.name')
                ->limit(5)
                ->get();

            foreach ($topCategories as $category) {
                $categoryQuery = clone $customers;
                if ($category->category_name === 'Tidak dikategorikan') {
                    $categoryQuery->where(function ($query) {
                        $query->whereNull('account.industry')->orWhereRaw("TRIM(account.industry) = ''");
                    });
                } else {
                    $categoryQuery->whereRaw('TRIM(account.industry) = ?', [$category->category_name]);
                }

                $category->customers = $categoryQuery
                    ->select('account.id', 'account.name', 'account.industry')
                    ->selectRaw('COALESCE(period_deals.deal_count, 0) as deal_count')
                    ->selectRaw('COALESCE(period_sales_orders.sales_order_count, 0) as sales_order_count')
                    ->selectRaw('COALESCE(period_activities.activity_count, 0) as activity_count')
                    ->orderByRaw('COALESCE(period_deals.deal_count, 0) DESC')
                    ->orderBy('account.name')
                    ->limit(10)
                    ->get();
            }

            if ($selectedCategory !== '') {
                $selectedQuery = clone $customers;
                if ($selectedCategory === 'Tidak dikategorikan') {
                    $selectedQuery->where(function ($query) {
                        $query->whereNull('account.industry')->orWhereRaw("TRIM(account.industry) = ''");
                    });
                } else {
                    $selectedQuery->whereRaw('TRIM(account.industry) = ?', [$selectedCategory]);
                }

                $selectedCustomers = $selectedQuery
                    ->select('account.id', 'account.name', 'account.industry')
                    ->selectRaw('COALESCE(period_deals.deal_count, 0) as deal_count')
                    ->selectRaw('COALESCE(period_sales_orders.sales_order_count, 0) as sales_order_count')
                    ->selectRaw('COALESCE(period_activities.activity_count, 0) as activity_count')
                    ->orderByRaw('COALESCE(period_deals.deal_count, 0) DESC')
                    ->orderBy('account.name')
                    ->get();
            }
        }

        return view('customers.category-analytic', compact(
            'salesUsers', 'salesId', 'year', 'quarter', 'selectedCategory', 'categoryOptions',
            'hasFilters', 'topCategories', 'allCategories', 'topCustomers', 'selectedCustomers',
            'totalCustomers', 'totalDeals'
        ));
    }
}
