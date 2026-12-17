<?php

namespace App\Services;

use App\Models\Espo\Opportunity;
use App\Models\OpportunitySalesOrder;
use App\Models\PurchaseOrder;
use App\Support\OpportunityProductPricing;
use Illuminate\Support\Collection;

/**
 * Laporan rekap PO:
 * - keseluruhan opportunity, atau
 * - per Sales Order (nilai jual dari item SO, modal dari PO terkait SO).
 */
class PurchaseOrderReportService
{
    /** Gross product margins before tax, shipping and order-level adjustments, keyed by PO item ID. */
    public function productMargins(OpportunitySalesOrder $salesOrder, Collection $purchaseOrders): array
    {
        $lines = $salesOrder->items ?: data_get($salesOrder->agc_payload, 'items', []);
        $sales = [];
        foreach ($lines as $line) {
            $key = mb_strtolower(trim((string) ($line['name'] ?? '')));
            $qty = (float) ($line['qty'] ?? $line['quantity'] ?? 1);
            if ($key === '' || $qty <= 0) {
                continue;
            }
            $price = $line['price'] ?? $line['sell_exclude'] ?? $line['price_display'] ?? null;
            $sales[$key] ??= ['amount' => 0, 'qty' => 0];
            $sales[$key]['qty'] += $qty;
            $sales[$key]['amount'] = is_numeric($price) && $sales[$key]['amount'] !== null
                ? $sales[$key]['amount'] + $qty * $price
                : null;
        }

        $groups = [];
        foreach ($purchaseOrders->where('sales_order_id', $salesOrder->id) as $po) {
            foreach ($po->items as $item) {
                $name = trim((string) $item->opportunity_product_name) ?: trim((string) $item->product_name);
                if ($name === '') {
                    continue;
                }
                $key = mb_strtolower($name);
                $unit = $item->selectedVendorQuote()?->unit_price ?? $item->unit_price;
                $groups[$key]['cost'] = ($groups[$key]['cost'] ?? 0) + round($item->quantity * $unit, 2);
                $groups[$key]['orders'][$po->id] = true;
                $groups[$key]['items'][] = $item->id;
            }
        }

        $result = [];
        foreach ($groups as $key => $group) {
            $amount = $sales[$key]['amount'] ?? null;
            $margin = $amount !== null ? round($amount - $group['cost'], 2) : null;
            foreach ($group['items'] as $id) {
                $result[$id] = [
                    'price' => $amount !== null ? $amount / $sales[$key]['qty'] : null,
                    'amount' => $amount,
                    'cost' => $group['cost'],
                    'margin' => $margin,
                    'percent' => $amount > 0 ? $margin / $amount * 100 : null,
                    'shared' => count($group['orders']) > 1,
                ];
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Opportunity $opportunity, ?OpportunitySalesOrder $salesOrder = null, bool $useSalesCostWhenNoPo = true): array
    {
        $opportunity->loadMissing([
            'account',
            'assignedUser',
            'purchaseOrders.vendor',
            'purchaseOrders.items',
            'purchaseOrders.salesOrder',
            'salesOrders',
        ]);

        if ($salesOrder && $salesOrder->opportunity_id !== $opportunity->id) {
            abort(404);
        }

        $currency = $opportunity->amount_currency ?: 'IDR';
        $isPerSo = $salesOrder !== null;
        $isWapu = $this->isWapuStyleOpportunity($opportunity);
        $isInaproc = $this->isInaprocOpportunity($opportunity);

        if ($isPerSo) {
            [$nilaiJualExcl, $nilaiJualIncl, $pph23] = $this->sumSalesFromSalesOrder($opportunity, $salesOrder);
            $purchaseOrders = $opportunity->purchaseOrders
                ->where('sales_order_id', $salesOrder->id)
                ->values();
            // Modal ongkir milik SO ini. Jual ongkir opportunity hanya ikut bila SO-nya satu.
            $modalOngkirExcl = $this->salesOrderModalShippingExclude($opportunity, $salesOrder);
            $modalOngkirIncl = $modalOngkirExcl !== null
                ? OpportunityProductPricing::includeFromExclude($modalOngkirExcl)
                : null;
            $jualOngkirExcl = $this->salesOrderSellShippingExclude($opportunity, $salesOrder);
            $jualOngkirIncl = $jualOngkirExcl !== null
                ? OpportunityProductPricing::includeFromExclude($jualOngkirExcl)
                : null;
            $diskonAmount = $this->allocateDiscountToSalesOrder($opportunity, $salesOrder);
        } else {
            $products = $opportunity->products;
            $nilaiJualExcl = round($products->sum(
                fn (array $p) => (float) ($p['quantity'] ?? 1) * (float) ($p['effective_sell_exclude'] ?? $p['sell_exclude'] ?? 0)
            ), 2);
            $nilaiJualIncl = round($products->sum(
                fn (array $p) => (float) ($p['quantity'] ?? 1) * (float) ($p['effective_sell_include'] ?? $p['sell_include'] ?? 0)
            ), 2);
            $pph23 = round($products->sum(
                fn (array $p) => (float) ($p['pph'] ?? 0)
            ), 2);
            $purchaseOrders = $opportunity->purchaseOrders;
            $modalOngkirExcl = $this->opportunityModalShippingExclude($opportunity);
            $modalOngkirIncl = $modalOngkirExcl !== null
                ? OpportunityProductPricing::includeFromExclude($modalOngkirExcl)
                : null;
            $diskonAmount = $this->opportunityDiscountAmount($opportunity);
            $jualOngkirExcl = null;
            $jualOngkirIncl = null;
            if ($opportunity->crm_has_shipping_charge && (float) ($opportunity->crm_shipping_sell ?? 0) > 0) {
                $jualOngkirExcl = round((float) $opportunity->crm_shipping_sell, 2);
                $jualOngkirIncl = OpportunityProductPricing::includeFromExclude($jualOngkirExcl);
            }
        }

        $poRows = $this->buildPoRows($purchaseOrders);
        $hasSurcharge = $poRows->contains(fn (array $row) => ($row['surcharge_percent'] ?? 0) > 0);
        $hasCash = $poRows->contains(fn (array $row) => $row['is_cash']);

        $modalExcl = round((float) $poRows->sum('jumlah_exclude'), 2);
        $modalIncl = round((float) $poRows->sum('jumlah_include'), 2);
        // Tabel PO di bawah tetap kosong bila belum ada PO. Modal di ringkasan memakai harga beli sales.
        if ($useSalesCostWhenNoPo && $poRows->isEmpty()) {
            $salesRows = $this->buildSalesCostRows($opportunity, $salesOrder);
            if ($salesRows->isNotEmpty()) {
                $modalExcl = round((float) $salesRows->sum('jumlah_exclude'), 2);
                $modalIncl = round((float) $salesRows->sum('jumlah_include'), 2);
            }
        }

        if ($isWapu) {
            // WAPU / Inaproc:
            // Terima Uang = Nilai Jual Excl PPN − PPh 22 (barang) / PPh 23 (jasa)
            // Profit Barang = Terima Uang − Modal Incl PPN − Diskon
            $terimaUang = round($nilaiJualExcl - $pph23, 2);
            $grossMarginBase = round($terimaUang - $modalIncl, 2);
            $profitBarang = round($grossMarginBase - $diskonAmount, 2);
            $netJualExclBeforeDiskon = $terimaUang;
            $netJualExcl = round($terimaUang - $diskonAmount, 2);
        } else {
            $terimaUang = round($nilaiJualIncl - $pph23, 2);
            $netJualExclBeforeDiskon = round($nilaiJualExcl - $pph23, 2);
            $grossMarginBase = round($nilaiJualExcl - $modalExcl - $pph23, 2);
            $profitBarang = round($grossMarginBase - $diskonAmount, 2);
            $netJualExcl = round($nilaiJualExcl - $diskonAmount - $pph23, 2);
        }

        $profitOngkir = round(
            (float) ($jualOngkirIncl ?? 0) - (float) ($modalOngkirIncl ?? 0),
            2
        );
        $totalProfit = round($profitBarang + $profitOngkir, 2);

        // Inaproc: potongan tambahan setelah Total Profit (basis rekap PO, bukan per-item).
        // PPh 29 = (Nilai Jual Excl − Modal Excl) × rate
        // PNBP = MIN(Nilai Jual Incl × rate, cap) berjenjang
        $pph29 = 0.0;
        $pnbp = 0.0;
        $netProfitAfterPph29 = null;
        $netProfit = null;
        if ($isInaproc) {
            $pph29Rate = OpportunityProductPricing::pph29Percent() / 100;
            $pph29Base = max(0.0, $nilaiJualExcl - $modalExcl);
            $pph29 = $pph29Rate > 0 ? round($pph29Base * $pph29Rate, 2) : 0.0;
            $pnbp = OpportunityProductPricing::pnbpFromInclude($nilaiJualIncl);
            $netProfitAfterPph29 = round($totalProfit - $pph29, 2);
            $netProfit = round($netProfitAfterPph29 - $pnbp, 2);
        }

        $modalRowPercent = $netJualExclBeforeDiskon > 0
            ? round(($grossMarginBase / $netJualExclBeforeDiskon) * 100, 2)
            : null;
        $diskonPercent = $grossMarginBase > 0 && $diskonAmount > 0
            ? round(($diskonAmount / $grossMarginBase) * 100, 2)
            : null;
        $totalProfitPercent = $grossMarginBase > 0
            ? round(($totalProfit / $grossMarginBase) * 100, 2)
            : null;
        $marginPercent = $netJualExcl > 0
            ? round(($totalProfit / $netJualExcl) * 100, 2)
            : null;

        return [
            'opportunity' => $opportunity,
            'sales_order' => $salesOrder,
            'scope' => $isPerSo ? 'sales_order' : 'overall',
            'scope_label' => $isPerSo
                ? ('Per SO · '.$salesOrder->displayNumber())
                : 'Keseluruhan',
            'currency' => $currency,
            'is_wapu' => $isWapu,
            'is_inaproc' => $isInaproc,
            'invoice_date' => null,
            'invoice_number' => null,
            'payment_term_label' => $this->resolvePaymentTermLabel($opportunity, $salesOrder),
            'settled_at' => null,
            'sales_name' => optional($opportunity->assignedUser)->display_name
                ?: optional($opportunity->assignedUser)->user_name
                ?: '—',
            'customer_name' => optional($opportunity->account)->name
                ?: ($opportunity->company ?: '—'),
            'has_cash' => $hasCash,
            'has_surcharge' => $hasSurcharge,
            'surcharge_cash_percent' => \App\Support\PurchaseOrderPricing::cashSurchargePercent(),
            'surcharge_top_percent' => \App\Support\PurchaseOrderPricing::topSurchargePercent(),
            'summary' => [
                'nilai_jual_label' => $isInaproc ? 'Nilai PKM' : 'Nilai Jual',
                'nilai_jual_incl' => $nilaiJualIncl,
                'nilai_jual_excl' => $nilaiJualExcl,
                'pph_23' => $pph23 > 0 ? $pph23 : null,
                'terima_uang' => $terimaUang,
                'modal_incl' => $modalIncl,
                'modal_excl' => $modalExcl,
                'modal_row_percent' => $modalRowPercent,
                'jual_ongkir_incl' => $jualOngkirIncl,
                'jual_ongkir_excl' => $jualOngkirExcl,
                'modal_ongkir_incl' => $modalOngkirIncl,
                'modal_ongkir_excl' => $modalOngkirExcl,
                'diskon_incl' => $diskonAmount > 0 ? $diskonAmount : null,
                'diskon_excl' => null,
                'diskon_percent' => $diskonPercent,
                'profit_barang' => $profitBarang,
                'profit_ongkir' => $profitOngkir,
                'total_profit' => $totalProfit,
                'total_profit_percent' => $totalProfitPercent,
                'margin_percent' => $marginPercent,
                'pph_29' => $isInaproc && $pph29 > 0 ? $pph29 : null,
                'pnbp' => $isInaproc && $pnbp > 0 ? $pnbp : null,
                'net_profit_after_pph29' => $netProfitAfterPph29,
                'net_profit' => $netProfit,
            ],
            'po_rows' => $poRows->all(),
            'po_total_exclude' => round((float) $poRows->sum('jumlah_exclude'), 2),
            'po_total_include' => round((float) $poRows->sum('jumlah_include'), 2),
        ];
    }

    /**
     * Opportunity memakai rumus Terima Uang ala Wapu
     * (Nilai Jual Excl PPN − PPh) jika kategori pajak dominan adalah Wapu, PaDi UMKM, atau Inaproc.
     */
    protected function isWapuStyleOpportunity(Opportunity $opportunity): bool
    {
        return $this->dominantTaxCategoriesCount(
            $opportunity,
            [OpportunityProductPricing::TAX_WAPU, OpportunityProductPricing::TAX_INAPROC, OpportunityProductPricing::TAX_PADI_UMKM]
        ) > 0;
    }

    /**
     * Opportunity Inaproc (mayoritas produk) — tampilkan PPh 29 + PNBP + Net Profit.
     */
    protected function isInaprocOpportunity(Opportunity $opportunity): bool
    {
        return $this->dominantTaxCategoriesCount(
            $opportunity,
            [OpportunityProductPricing::TAX_INAPROC]
        ) > 0;
    }

    /**
     * @param  list<string>  $categories
     */
    protected function dominantTaxCategoriesCount(Opportunity $opportunity, array $categories): int
    {
        $products = $opportunity->products;
        if ($products->isEmpty()) {
            return 0;
        }

        $matched = $products->filter(
            fn (array $p) => in_array($p['tax_category'] ?? '', $categories, true)
        )->count();

        if ($matched === 0) {
            return 0;
        }

        return $matched >= (int) ceil($products->count() / 2) ? $matched : 0;
    }

    /**
     * @deprecated Gunakan isWapuStyleOpportunity().
     */
    protected function isWapuOpportunity(Opportunity $opportunity): bool
    {
        return $this->isWapuStyleOpportunity($opportunity);
    }

    /**
     * Nominal diskon tambahan aktif di opportunity (dibaca live — ikut perubahan setelah PO dibuat).
     */
    protected function opportunityDiscountAmount(Opportunity $opportunity): float
    {
        if (! $opportunity->hasActiveDiscount()) {
            return 0.0;
        }

        return round((float) $opportunity->crm_discount_amount, 2);
    }

    /**
     * Modal ongkir exclude milik satu SO.
     * Nilai lama di opportunity (sebelum per-SO) menempel utuh ke SO terbaru.
     */
    public function salesOrderModalShippingExclude(Opportunity $opportunity, OpportunitySalesOrder $salesOrder): ?float
    {
        if ($salesOrder->shipping_cost !== null && (float) $salesOrder->shipping_cost > 0) {
            return round((float) $salesOrder->shipping_cost, 2);
        }

        if (! $this->usesLegacyOpportunityShipping($opportunity)) {
            return null;
        }

        $newest = $this->newestBillableSalesOrder($opportunity);

        if ($newest && (string) $newest->id === (string) $salesOrder->id) {
            return round((float) $opportunity->crm_shipping_cost, 2);
        }

        return null;
    }

    /**
     * Jumlah modal ongkir exclude seluruh SO. Fallback ke nilai opportunity bila belum ada yang diisi per SO.
     */
    public function opportunityModalShippingExclude(Opportunity $opportunity): ?float
    {
        $opportunity->loadMissing('salesOrders');
        $sum = 0.0;
        $any = false;
        foreach ($opportunity->salesOrders as $so) {
            if ($so->shipping_cost === null || (float) $so->shipping_cost <= 0) {
                continue;
            }
            $any = true;
            $sum += (float) $so->shipping_cost;
        }

        if ($any) {
            return round($sum, 2);
        }

        if ($opportunity->crm_shipping_cost !== null && (float) $opportunity->crm_shipping_cost > 0) {
            return round((float) $opportunity->crm_shipping_cost, 2);
        }

        return null;
    }

    /**
     * Profit ongkir opportunity (jual ongkir incl − jumlah modal ongkir incl).
     * Negatif bila hanya ada modal ongkir.
     */
    public function opportunityShippingProfit(Opportunity $opportunity): float
    {
        $modalExcl = $this->opportunityModalShippingExclude($opportunity);
        $modalOngkirIncl = $modalExcl !== null
            ? OpportunityProductPricing::includeFromExclude($modalExcl)
            : 0.0;

        $jualOngkirIncl = 0.0;
        if ($opportunity->crm_has_shipping_charge && (float) ($opportunity->crm_shipping_sell ?? 0) > 0) {
            $jualOngkirIncl = OpportunityProductPricing::includeFromExclude(
                round((float) $opportunity->crm_shipping_sell, 2)
            );
        }

        return round($jualOngkirIncl - $modalOngkirIncl, 2);
    }

    /**
     * Profit ongkir satu SO: hanya ongkir yang tercatat di SO itu.
     */
    public function allocatedShippingProfit(Opportunity $opportunity, OpportunitySalesOrder $salesOrder): float
    {
        $modalExcl = $this->salesOrderModalShippingExclude($opportunity, $salesOrder);
        $modalIncl = $modalExcl !== null
            ? OpportunityProductPricing::includeFromExclude($modalExcl)
            : 0.0;

        $jualExcl = $this->salesOrderSellShippingExclude($opportunity, $salesOrder);
        $jualIncl = $jualExcl !== null
            ? OpportunityProductPricing::includeFromExclude($jualExcl)
            : 0.0;

        return round($jualIncl - $modalIncl, 2);
    }

    /**
     * Jual ongkir ke customer tetap di opportunity. Ikut laporan per SO hanya bila opportunity punya satu SO aktif,
     * supaya tidak dibagi diam-diam ke beberapa SO.
     */
    protected function salesOrderSellShippingExclude(Opportunity $opportunity, OpportunitySalesOrder $salesOrder): ?float
    {
        if (! $opportunity->crm_has_shipping_charge || (float) ($opportunity->crm_shipping_sell ?? 0) <= 0) {
            return null;
        }

        $opportunity->loadMissing('salesOrders');
        $active = $opportunity->salesOrders
            ->filter(fn (OpportunitySalesOrder $so) => ! $so->isCancelled())
            ->values();

        if ($active->count() !== 1 || (string) $active->first()->id !== (string) $salesOrder->id) {
            return null;
        }

        return round((float) $opportunity->crm_shipping_sell, 2);
    }

    protected function usesLegacyOpportunityShipping(Opportunity $opportunity): bool
    {
        if ($opportunity->crm_shipping_cost === null || (float) $opportunity->crm_shipping_cost <= 0) {
            return false;
        }

        $opportunity->loadMissing('salesOrders');
        foreach ($opportunity->salesOrders as $so) {
            if ($so->shipping_cost !== null && (float) $so->shipping_cost > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * SO terbaru yang masih aktif. Bila semua batal, pakai SO terbaru yang ada.
     */
    public function newestBillableSalesOrder(Opportunity $opportunity): ?OpportunitySalesOrder
    {
        $opportunity->loadMissing('salesOrders');
        $orders = $opportunity->salesOrders->filter(fn (OpportunitySalesOrder $so) => ! $so->isCancelled());
        if ($orders->isEmpty()) {
            $orders = $opportunity->salesOrders;
        }

        return $orders
            ->sortByDesc(fn (OpportunitySalesOrder $so) => sprintf(
                '%s-%010d',
                optional($so->created_at)->format('Y-m-d H:i:s') ?? '',
                (int) $so->id
            ))
            ->first();
    }

    /**
     * Alokasi diskon tambahan opportunity ke satu Sales Order.
     * Proporsional terhadap nilai jual exclude tiap SO; sisa pembulatan ke SO terakhir
     * agar jumlah alokasi = total diskon (tidak menumpuk di SO pertama).
     */
    protected function allocateDiscountToSalesOrder(
        Opportunity $opportunity,
        OpportunitySalesOrder $salesOrder
    ): float {
        $totalDiscount = $this->opportunityDiscountAmount($opportunity);
        if ($totalDiscount <= 0) {
            return 0.0;
        }

        $salesOrders = $opportunity->salesOrders->values();
        if ($salesOrders->isEmpty()) {
            return $totalDiscount;
        }
        if ($salesOrders->count() === 1) {
            return $totalDiscount;
        }

        $weights = [];
        $totalWeight = 0.0;
        foreach ($salesOrders as $so) {
            [$excl] = $this->sumSalesFromSalesOrder($opportunity, $so);
            $weight = max(0.0, (float) $excl);
            $weights[(string) $so->id] = $weight;
            $totalWeight += $weight;
        }

        $shares = [];
        $allocated = 0.0;
        $lastIndex = $salesOrders->count() - 1;

        foreach ($salesOrders as $index => $so) {
            $id = (string) $so->id;
            if ($index === $lastIndex) {
                $share = round($totalDiscount - $allocated, 2);
            } elseif ($totalWeight > 0) {
                $share = round($totalDiscount * ($weights[$id] / $totalWeight), 2);
                $allocated += $share;
            } else {
                // Semua SO tanpa nilai jual — bagi rata; sisa ke SO terakhir.
                $share = round($totalDiscount / $salesOrders->count(), 2);
                $allocated += $share;
            }
            $shares[$id] = max(0.0, $share);
        }

        return $shares[(string) $salesOrder->id] ?? 0.0;
    }

    /**
     * Nilai jual & PPh dari item Sales Order (bukan seluruh produk opportunity).
     *
     * @return array{0:float,1:float,2:float}
     */
    protected function sumSalesFromSalesOrder(Opportunity $opportunity, OpportunitySalesOrder $salesOrder): array
    {
        $oppProducts = $opportunity->products->values();
        $items = is_array($salesOrder->items) ? $salesOrder->items : [];
        $payloadItems = data_get($salesOrder->agc_payload, 'items');
        if ((! is_array($items) || $items === []) && is_array($payloadItems)) {
            $items = $payloadItems;
        }

        $nilaiJualExcl = 0.0;
        $nilaiJualIncl = 0.0;
        $pph23 = 0.0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $qty = (float) ($item['qty'] ?? $item['quantity'] ?? 1);
            if ($qty <= 0) {
                continue;
            }

            $product = $this->matchOpportunityProduct($oppProducts, $item);
            $unitExcl = (float) (
                $item['price']
                ?? $item['sell_exclude']
                ?? $item['price_display']
                ?? ($product['effective_sell_exclude'] ?? $product['sell_exclude'] ?? 0)
            );
            $unitIncl = isset($product['effective_sell_include'])
                ? (float) $product['effective_sell_include']
                : (isset($product['sell_include'])
                    ? (float) $product['sell_include']
                    : OpportunityProductPricing::includeFromExclude($unitExcl));
            // Jika harga SO beda dari snapshot produk opp, include dihitung dari unit excl SO.
            if ($product && abs($unitExcl - (float) ($product['effective_sell_exclude'] ?? $product['sell_exclude'] ?? 0)) > 0.009) {
                $unitIncl = OpportunityProductPricing::includeFromExclude($unitExcl);
            } elseif (! $product) {
                $unitIncl = OpportunityProductPricing::includeFromExclude($unitExcl);
            }

            $pphTotal = (float) ($product['pph'] ?? 0);
            $oppQty = (float) ($product['quantity'] ?? 1);
            if ($oppQty <= 0) {
                $oppQty = 1;
            }

            $nilaiJualExcl += $qty * $unitExcl;
            $nilaiJualIncl += $qty * $unitIncl;
            // pph di produk sudah basis total baris opportunity → prorata ke qty SO
            $pph23 += ($pphTotal / $oppQty) * $qty;
        }

        return [
            round($nilaiJualExcl, 2),
            round($nilaiJualIncl, 2),
            round($pph23, 2),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $oppProducts
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    protected function matchOpportunityProduct(Collection $oppProducts, array $item): ?array
    {
        if (array_key_exists('index', $item) && $item['index'] !== null && $item['index'] !== '') {
            $byIndex = $oppProducts->get((int) $item['index']);
            if (is_array($byIndex)) {
                return $byIndex;
            }
        }

        $name = mb_strtolower(trim((string) ($item['name'] ?? '')));
        if ($name === '') {
            return null;
        }

        $matched = $oppProducts->first(
            fn ($p) => is_array($p) && mb_strtolower(trim((string) ($p['name'] ?? ''))) === $name
        );

        return is_array($matched) ? $matched : null;
    }

    /**
     * Belum ada PO: modal memakai harga beli (exclude) yang diisi sales, dikelompokkan per vendor.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildSalesCostRows(Opportunity $opportunity, ?OpportunitySalesOrder $salesOrder): Collection
    {
        $buckets = [];

        $add = function (string $vendor, float $qty, float $unitExclude) use (&$buckets): void {
            if ($qty <= 0 || $unitExclude <= 0) {
                return;
            }

            $vendor = trim($vendor);
            $key = mb_strtolower($vendor);
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'vendor' => $vendor,
                    'exclude' => 0.0,
                    'include' => 0.0,
                ];
            }

            $buckets[$key]['exclude'] += $qty * $unitExclude;
            $buckets[$key]['include'] += $qty * OpportunityProductPricing::includeFromExclude($unitExclude);
        };

        if ($salesOrder) {
            $oppProducts = $opportunity->products->values();
            $items = is_array($salesOrder->items) ? $salesOrder->items : [];
            $payloadItems = data_get($salesOrder->agc_payload, 'items');
            if ($items === [] && is_array($payloadItems)) {
                $items = $payloadItems;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $qty = (float) ($item['qty'] ?? $item['quantity'] ?? 1);
                $product = $this->matchOpportunityProduct($oppProducts, $item);
                $unitExclude = (float) ($product['cost_exclude'] ?? 0);
                $vendor = (string) ($product['vendor'] ?? $item['vendor'] ?? '');
                $add($vendor, $qty, $unitExclude);
            }
        } else {
            foreach ($opportunity->products as $product) {
                if (! is_array($product)) {
                    continue;
                }

                $qty = (float) ($product['quantity'] ?? 1);
                $add(
                    (string) ($product['vendor'] ?? ''),
                    $qty,
                    (float) ($product['cost_exclude'] ?? 0)
                );
            }
        }

        return collect($buckets)->values()->map(function (array $bucket, int $index) {
            $exclude = round((float) $bucket['exclude'], 2);
            $include = round((float) $bucket['include'], 2);

            return [
                'no' => $index + 1,
                'number' => '—',
                'vendor' => $bucket['vendor'] !== '' ? $bucket['vendor'] : '—',
                'payment_term' => null,
                'is_cash' => false,
                'surcharge_percent' => 0,
                'harga_exclude' => $exclude,
                'extra_exclude' => 0.0,
                'jumlah_exclude' => $exclude,
                'harga_include' => $include,
                'extra_include' => 0.0,
                'jumlah_include' => $include,
                'from_sales' => true,
            ];
        });
    }

    /**
     * @param  Collection<int, PurchaseOrder>  $purchaseOrders
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildPoRows(Collection $purchaseOrders): Collection
    {
        return $purchaseOrders->values()->map(function (PurchaseOrder $po, int $index) {
            $isCash = $po->isCash();
            $surchargePercent = \App\Support\PurchaseOrderPricing::surchargePercent($po->payment_term);
            $hargaExcl = 0.0;
            $extraExcl = 0.0;
            $jumlahExcl = 0.0;
            $hargaIncl = 0.0;
            $extraIncl = 0.0;
            $jumlahIncl = 0.0;

            foreach ($po->items as $item) {
                $b = $item->pricingBreakdown(null, $po->payment_term);
                $qty = (float) $item->quantity;
                $hargaExcl += $qty * $b['modal'];
                $extraExcl += $qty * $b['extra_exclude'];
                $jumlahExcl += $qty * $b['jumlah_exclude'];
                $hargaIncl += $qty * $b['harga_include'];
                $extraIncl += $qty * $b['extra_include'];
                $jumlahIncl += $qty * $b['jumlah_include'];
            }

            return [
                'no' => $index + 1,
                'number' => $po->number,
                'from_sales' => false,
                'vendor' => $po->displayVendorName(),
                'payment_term' => $po->payment_term,
                'is_cash' => $isCash,
                'surcharge_percent' => $surchargePercent,
                'harga_exclude' => round($hargaExcl, 2),
                'extra_exclude' => round($extraExcl, 2),
                'jumlah_exclude' => round($jumlahExcl, 2),
                'harga_include' => round($hargaIncl, 2),
                'extra_include' => round($extraIncl, 2),
                'jumlah_include' => round($jumlahIncl, 2),
            ];
        });
    }

    protected function resolvePaymentTermLabel(
        Opportunity $opportunity,
        ?OpportunitySalesOrder $salesOrder = null
    ): string {
        $purchaseOrders = $salesOrder
            ? $opportunity->purchaseOrders->where('sales_order_id', $salesOrder->id)
            : $opportunity->purchaseOrders;

        foreach ($purchaseOrders as $po) {
            $source = trim((string) ($po->report_top_source ?? ''));
            // 'so' atau data lama (null): ikut TOP Sales Order.
            // Hanya 'custom' yang memakai nilai snapshot di PO.
            $followsSo = $source === '' || $source === PurchaseOrder::REPORT_TOP_FROM_SO;
            if ($followsSo) {
                $linked = $salesOrder ?: $po->salesOrder;
                if ($linked) {
                    $fromSo = trim($linked->paymentLabel());
                    if ($fromSo !== '' && $fromSo !== '—') {
                        return $fromSo;
                    }
                }
            }

            if ($source === PurchaseOrder::REPORT_TOP_CUSTOM) {
                $fromPo = trim((string) ($po->report_top ?? ''));
                if ($fromPo !== '') {
                    return $fromPo;
                }
            }
        }

        if ($salesOrder) {
            $label = trim($salesOrder->paymentLabel());

            return $label !== '' && $label !== '—' ? $label : '—';
        }

        foreach ($opportunity->purchaseOrders as $po) {
            $linked = $po->salesOrder;
            if (! $linked) {
                continue;
            }
            $label = trim($linked->paymentLabel());
            if ($label !== '' && $label !== '—') {
                return $label;
            }
        }

        $firstSo = $opportunity->salesOrders->first();
        if (! $firstSo) {
            return '—';
        }

        $label = trim($firstSo->paymentLabel());

        return $label !== '' && $label !== '—' ? $label : '—';
    }
}
