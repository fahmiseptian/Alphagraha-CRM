<?php

namespace App\Models\Espo;

use App\Models\CustomerAddress;
use App\Models\Espo\Concerns\EspoEntity;
use App\Models\OpportunityEntertainment;
use App\Models\OpportunityLog;
use App\Models\OpportunityNote;
use App\Models\OpportunitySalesOrder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Support\CustomerTop;
use App\Support\OpportunityProductPricing;
use App\Support\PaymentLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Peluang penjualan / deal (EspoCRM: Opportunity).
 */
class Opportunity extends Model implements HasMedia
{
    use EspoEntity, InteractsWithMedia;

    protected $table = 'opportunity';

    protected $fillable = [
        'name', 'account_id', 'crm_top', 'company', 'stage', 'type', 'amount', 'amount_currency',
        'close_date', 'probability', 'lead_source', 'description', 'crm_lost_reason', 'assigned_user_id',
        'contact_id', 'vendor', 'crm_item_brand', 'crm_item_sku', 'crm_item_category', 'crm_item_image',
        'crm_tax_category', 'crm_wapu_pph_enabled', 'crm_item_kind', 'crm_has_royalty', 'crm_royalty_type', 'crm_sell_exclude', 'crm_cost_exclude',
        'crm_cost_in_usd', 'crm_cost_fx_code', 'crm_cost_usd', 'crm_cost_usd_rate',
        'crm_item_discount',
        'crm_item_shipping',
        'crm_won_margin',
        'crm_sales_order_id',
        'crm_sales_order_no',
        'crm_shipping_cost',
        'crm_has_shipping_charge', 'crm_shipping_sell',
        'crm_has_discount', 'crm_discount_amount', 'crm_discount_status',
        'crm_discount_requested_by', 'crm_discount_requested_at',
        'crm_discount_reviewed_by', 'crm_discount_reviewed_at', 'crm_discount_note',
        'crm_margin_status', 'crm_margin_percent', 'crm_margin_threshold',
        'crm_margin_nominal', 'crm_margin_nominal_threshold',
        'crm_margin_requested_at', 'crm_margin_reviewed_by', 'crm_margin_reviewed_at', 'crm_margin_note',
        'crm_top_status', 'crm_top_customer', 'crm_top_requested_by', 'crm_top_requested_at',
        'crm_top_reviewed_by', 'crm_top_reviewed_at', 'crm_top_note',
        'crm_shipping_address_id',
    ];

    protected $casts = [
        'item' => 'array',
        'quantity' => 'array',
        'price' => 'array',
        'cost' => 'array',
        'vendor' => 'array',
        'crm_item_brand' => 'array',
        'crm_item_sku' => 'array',
        'crm_item_category' => 'array',
        'crm_item_image' => 'array',
        'crm_tax_category' => 'array',
        'crm_wapu_pph_enabled' => 'boolean',
        'crm_item_kind' => 'array',
        'crm_has_royalty' => 'array',
        'crm_royalty_type' => 'array',
        'crm_sell_exclude' => 'array',
        'crm_cost_exclude' => 'array',
        'crm_cost_in_usd' => 'array',
        'crm_cost_fx_code' => 'array',
        'crm_cost_usd' => 'array',
        'crm_cost_usd_rate' => 'array',
        'crm_item_discount' => 'array',
        'crm_item_shipping' => 'array',
        'crm_won_margin' => 'float',
        'crm_sales_order_id' => 'integer',
        'crm_shipping_cost' => 'float',
        'crm_has_shipping_charge' => 'boolean',
        'crm_shipping_sell' => 'float',
        'crm_has_discount' => 'boolean',
        'crm_discount_amount' => 'float',
        'crm_discount_requested_at' => 'datetime',
        'crm_discount_reviewed_at' => 'datetime',
        'crm_top_requested_at' => 'datetime',
        'crm_top_reviewed_at' => 'datetime',
        'crm_margin_percent' => 'float',
        'crm_margin_threshold' => 'float',
        'crm_margin_nominal' => 'float',
        'crm_margin_nominal_threshold' => 'float',
        'crm_margin_requested_at' => 'datetime',
        'crm_margin_reviewed_at' => 'datetime',
        'crm_shipping_address_id' => 'integer',
    ];

    public const DISCOUNT_PENDING = 'pending';

    public const DISCOUNT_APPROVED = 'approved';

    public const DISCOUNT_REJECTED = 'rejected';

    public const TOP_PENDING = 'pending';

    public const TOP_APPROVED = 'approved';

    public const TOP_REJECTED = 'rejected';

    public const MARGIN_PENDING = 'pending';

    public const MARGIN_APPROVED = 'approved';

    public const MARGIN_REJECTED = 'rejected';

    public const OPEN_STAGES = ['Prospecting', 'Qualification', 'Proposal', 'Negotiation'];

    /** Stage awal — belum butuh approval margin / diskon tambahan. */
    public const NO_APPROVAL_STAGES = ['Prospecting', 'Qualification'];

    public const PROSPECTING_STAGE = 'Prospecting';

    public const QUALIFICATION_STAGE = 'Qualification';

    public const WON_STAGE = 'Closed Won';
    public const LOST_STAGE = 'Closed Lost';

    /** Kolom pipeline Kanban (tanpa Closed Lost). */
    public const KANBAN_STAGES = [
        'Prospecting', 'Qualification', 'Proposal', 'Negotiation', 'Closed Won',
    ];

    /** Daftar stage untuk dropdown edit. */
    public const STAGES = [
        'Prospecting', 'Qualification', 'Proposal', 'Negotiation', 'Closed Won', 'Closed Lost',
    ];

    /** Stage yang boleh dipilih saat create (maksimal Proposal). */
    public const CREATE_STAGES = [
        'Prospecting', 'Qualification', 'Proposal',
    ];

    /** Probabilitas default per stage saat move over. */
    public const STAGE_PROBABILITIES = [
        'Prospecting' => 10,
        'Qualification' => 20,
        'Proposal' => 50,
        'Negotiation' => 80,
        'Closed Won' => 100,
        'Closed Lost' => 0,
    ];

    public static function defaultProbabilityForStage(string $stage): int
    {
        return self::STAGE_PROBABILITIES[$stage] ?? 10;
    }

    public function nextStage(): ?string
    {
        $index = array_search($this->stage, self::OPEN_STAGES, true);

        if ($index === false || $index >= count(self::OPEN_STAGES) - 1) {
            return null;
        }

        return self::OPEN_STAGES[$index + 1];
    }

    /**
     * Opsi penutupan deal setelah tahap Negotiation.
     *
     * @return list<string>
     */
    public function closingStageOptions(): array
    {
        if ($this->stage !== 'Negotiation') {
            return [];
        }

        $options = [self::LOST_STAGE];
        if ($this->canMoveToClosedWon()) {
            array_unshift($options, self::WON_STAGE);
        }

        return $options;
    }

    /**
     * Masih ada approval margin/diskon yang belum selesai.
     */
    public function hasPendingApprovals(): bool
    {
        if ($this->skipsApproval()) {
            return false;
        }

        return $this->marginNeedsApproval() || $this->discountNeedsAttention();
    }

    public function canMoveToClosedWon(): bool
    {
        return ! $this->hasPendingApprovals();
    }

    /**
     * Produk tanpa brand atau category (wajib sebelum membuat Sales Order).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public function productsMissingBrandOrCategory()
    {
        return $this->products->values()->filter(function ($p) {
            return trim((string) ($p['brand'] ?? '')) === ''
                || trim((string) ($p['category'] ?? '')) === '';
        });
    }

    public function brandAndCategoryBlockReason(): ?string
    {
        $missing = $this->productsMissingBrandOrCategory();
        if ($missing->isEmpty()) {
            return null;
        }

        $names = $missing
            ->map(fn ($p) => trim((string) ($p['name'] ?? '')) ?: 'item tanpa nama')
            ->take(5)
            ->implode(', ');

        return 'Setiap produk wajib punya Brand dan Category sebelum membuat Sales Order. Lengkapi: '.$names.'.';
    }

    public function closedWonBlockReason(): ?string
    {
        if ($this->canMoveToClosedWon()) {
            return null;
        }

        $reasons = [];
        if ($this->marginNeedsApproval()) {
            $reasons[] = 'margin masih menunggu approval Superadmin';
        }
        if ($this->discountNeedsAttention()) {
            $reasons[] = 'diskon tambahan masih menunggu approval Superadmin';
        }

        return $reasons === []
            ? 'Opportunity belum bisa Closed Won.'
            : 'Closed Won terkunci: '.implode(' dan ', $reasons).'.';
    }

    /** Jenis pengadaan EspoCRM (kolom type). */
    public const TYPES = [
        'Quotation', 'PL', 'E-Purchasing', 'Tender', 'E-Auction',
        'Tender Cepat', 'Siplah', 'Bela Pengadaan', 'Simpel',
    ];

    /** Perusahaan internal (kolom company). */
    public const COMPANIES = [
        'Alpha Graha Computindo',
        'Elite Proxy Sistem',
        'Power Sistem Integrasi',
    ];

    /** Sumber lead standar EspoCRM. */
    public const LEAD_SOURCES = [
        'WhatsApp', 'Call', 'Email', 'Existing Customer', 'Partner', 'Public Relations',
        'Web Site', 'Campaign', 'Other', 'Social Media', 'Referral', 'Other',
    ];

    public function espoEntityType(): string
    {
        return 'Opportunity';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(EspoUser::class, 'assigned_user_id');
    }

    public function discountRequestedByUser(): BelongsTo
    {
        return $this->belongsTo(EspoUser::class, 'crm_discount_requested_by');
    }

    public function discountReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(EspoUser::class, 'crm_discount_reviewed_by');
    }

    public function marginReviewedByUser(): BelongsTo
    {
        return $this->belongsTo(EspoUser::class, 'crm_margin_reviewed_by');
    }

    public function discountRequesterName(): ?string
    {
        if (! $this->crm_discount_requested_by) {
            return null;
        }

        $this->loadMissing('discountRequestedByUser');

        return $this->discountRequestedByUser?->display_name;
    }

    public function discountReviewerName(): ?string
    {
        if (! $this->crm_discount_reviewed_by) {
            return null;
        }

        $this->loadMissing('discountReviewedByUser');

        return $this->discountReviewedByUser?->display_name;
    }

    public function marginReviewerName(): ?string
    {
        if (! $this->crm_margin_reviewed_by) {
            return null;
        }

        $this->loadMissing('marginReviewedByUser');

        return $this->marginReviewedByUser?->display_name;
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'crm_shipping_address_id');
    }

    /**
     * Email pelanggan untuk API AGC: Account, Contact opportunity, lalu PIC account.
     */
    public function customerEmail(): ?string
    {
        $this->loadMissing(['account.emailAddresses', 'contact.emailAddresses', 'account.contacts.emailAddresses']);

        $candidates = [];
        $account = $this->account;
        if ($account) {
            $candidates[] = $account->email;
            $candidates[] = $this->entityPrimaryEmail('Account', (string) $account->id);
        }
        if ($this->contact) {
            $candidates[] = $this->contact->email;
            $candidates[] = $this->entityPrimaryEmail('Contact', (string) $this->contact->id);
        }
        if ($account) {
            foreach ($account->contacts as $contact) {
                $candidates[] = $contact->email;
            }
        }

        foreach ($candidates as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }

    public function customerPhone(): ?string
    {
        $this->loadMissing(['account.phoneNumbers', 'contact.phoneNumbers', 'account.contacts.phoneNumbers']);

        $candidates = [];
        if ($this->account) {
            $candidates[] = $this->account->phone;
        }
        if ($this->contact) {
            $candidates[] = $this->contact->phone;
        }
        if ($this->account) {
            foreach ($this->account->contacts as $contact) {
                $candidates[] = $contact->phone;
            }
        }

        foreach ($candidates as $phone) {
            $phone = trim((string) $phone);
            if ($phone !== '') {
                return $phone;
            }
        }

        return null;
    }

    protected function entityPrimaryEmail(string $entityType, string $entityId): ?string
    {
        $emailId = \Illuminate\Support\Facades\DB::table('entity_email_address')
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('deleted', 0)
            ->orderByDesc('primary')
            ->value('email_address_id');

        if (! $emailId) {
            return null;
        }

        $name = \Illuminate\Support\Facades\DB::table('email_address')
            ->where('id', $emailId)
            ->value('name');

        return is_string($name) ? $name : null;
    }

    /**
     * Terapkan hasil lookup SKU ke baris produk opportunity (nama, brand, harga, kategori).
     *
     * @param  array{sku?: string, name?: string, brand?: string, category?: string, sell_exclude?: float|null}  $catalog
     * @return array<string, mixed>|null
     */
    public function applyCatalogSkuToProduct(int $index, array $catalog): ?array
    {
        $rows = $this->products->values();
        if (! $rows->has($index)) {
            return null;
        }

        $row = $rows->get($index);
        $row['sku'] = trim((string) ($catalog['sku'] ?? $row['sku'] ?? ''));
        if (! empty($catalog['name'])) {
            $row['name'] = trim((string) $catalog['name']);
        }
        if (array_key_exists('brand', $catalog) && trim((string) $catalog['brand']) !== '') {
            $row['brand'] = trim((string) $catalog['brand']);
        }
        if (array_key_exists('category', $catalog)) {
            $row['category'] = trim((string) ($catalog['category'] ?? ''));
        }
        if (isset($catalog['sell_exclude']) && $catalog['sell_exclude'] !== null && $catalog['sell_exclude'] !== '') {
            $row['sell_exclude'] = (float) $catalog['sell_exclude'];
        }

        $row = OpportunityProductPricing::enrichRow($row);
        $rows->put($index, $row);
        $this->applyProductRows($rows->values());

        $this->amount = $rows->isNotEmpty()
            ? $rows->sum(fn ($p) => (float) ($p['subtotal'] ?? ((float) ($p['quantity'] ?? 1) * (float) ($p['price'] ?? 0))))
            : $this->amount;
        $this->syncWonMargin();

        return $row;
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'entity_team', 'entity_id', 'team_id')
            ->where('entity_team.entity_type', 'Opportunity')
            ->where('entity_team.deleted', 0);
    }

    /**
     * Penawaran yang ditautkan (1 opportunity : 1 penawaran).
     */
    public function quotation(): HasOne
    {
        return $this->hasOne(Quotation::class, 'opportunity_id');
    }

    /**
     * Dokumen lama dari EspoCRM (via pivot document_opportunity).
     */
    public function legacyDocuments(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'document_opportunity', 'opportunity_id', 'document_id')
            ->withPivot('deleted')
            ->wherePivot('deleted', 0)
            ->orderByDesc('document.created_at');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(OpportunityNote::class, 'opportunity_id')->latest();
    }

    public function entertainments(): HasMany
    {
        return $this->hasMany(OpportunityEntertainment::class, 'opportunity_id')->latest();
    }

    /**
     * Purchase Order (PO) — 1 opportunity : banyak PO.
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'opportunity_id')->latest();
    }

    /**
     * Sales Order AGC — 1 opportunity : banyak SO (histori).
     */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(OpportunitySalesOrder::class, 'opportunity_id')->latest();
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(OpportunityLog::class, 'opportunity_id')->orderByDesc('id');
    }

    /**
     * Snapshot ringkas untuk audit trail (bukan dump seluruh kolom JSON).
     *
     * @return array<string, mixed>
     */
    public function toLogSnapshot(): array
    {
        if ($this->isDirty('assigned_user_id')) {
            $this->unsetRelation('assignedUser');
        }
        if ($this->isDirty('account_id')) {
            $this->unsetRelation('account');
        }
        if ($this->isDirty('contact_id')) {
            $this->unsetRelation('contact');
        }

        $this->loadMissing(['account', 'assignedUser', 'contact', 'shippingAddress']);

        $products = $this->products->values()->map(function (array $p) {
            return [
                'name' => (string) ($p['name'] ?? ''),
                'sku' => (string) ($p['sku'] ?? ''),
                'brand' => (string) ($p['brand'] ?? ''),
                'category' => (string) ($p['category'] ?? ''),
                'quantity' => round((float) ($p['quantity'] ?? 1), 4),
                'sell_exclude' => round((float) ($p['sell_exclude'] ?? 0), 2),
                'cost_exclude' => round((float) ($p['cost_exclude'] ?? 0), 2),
                'discount_exclude' => round((float) ($p['discount_exclude'] ?? 0), 2),
                'shipping_exclude' => round((float) ($p['shipping_exclude'] ?? 0), 2),
                'vendor' => (string) ($p['vendor'] ?? ''),
                'tax_category' => (string) ($p['tax_category'] ?? ''),
                'item_kind' => (string) ($p['item_kind'] ?? ''),
                'royalty_type' => (string) ($p['royalty_type'] ?? ''),
            ];
        })->all();

        $closeDate = $this->close_date;
        if ($closeDate instanceof \DateTimeInterface) {
            $closeDate = $closeDate->format('Y-m-d');
        }

        return [
            'id' => $this->id,
            'name' => (string) $this->name,
            'company' => (string) ($this->company ?? ''),
            'stage' => (string) ($this->stage ?? ''),
            'type' => (string) ($this->type ?? ''),
            'amount' => $this->amount !== null ? round((float) $this->amount, 2) : null,
            'amount_currency' => (string) ($this->amount_currency ?: 'IDR'),
            'crm_top' => (string) ($this->crm_top ?? ''),
            'close_date' => $closeDate ? (string) $closeDate : null,
            'probability' => $this->probability !== null ? (float) $this->probability : null,
            'lead_source' => (string) ($this->lead_source ?? ''),
            'description' => (string) ($this->description ?? ''),
            'assigned_user_id' => $this->assigned_user_id,
            'assigned_user_name' => $this->assignedUser?->display_name,
            'account_id' => $this->account_id,
            'account_name' => $this->account?->name,
            'contact_id' => $this->contact_id,
            'contact_name' => $this->contact?->full_name ?? $this->contact?->name,
            'crm_shipping_address_id' => $this->crm_shipping_address_id,
            'shipping_address_label' => $this->shippingAddress?->label,
            'crm_lost_reason' => (string) ($this->crm_lost_reason ?? ''),
            'crm_has_discount' => (bool) $this->crm_has_discount,
            'crm_discount_amount' => $this->crm_discount_amount !== null ? round((float) $this->crm_discount_amount, 2) : null,
            'crm_discount_status' => $this->crm_discount_status,
            'crm_discount_note' => (string) ($this->crm_discount_note ?? ''),
            'crm_margin_status' => $this->crm_margin_status,
            'crm_margin_percent' => $this->crm_margin_percent !== null ? round((float) $this->crm_margin_percent, 2) : null,
            'crm_margin_nominal' => $this->crm_margin_nominal !== null ? round((float) $this->crm_margin_nominal, 2) : null,
            'crm_margin_note' => (string) ($this->crm_margin_note ?? ''),
            'crm_has_shipping_charge' => (bool) $this->crm_has_shipping_charge,
            'crm_shipping_sell' => $this->crm_shipping_sell !== null ? round((float) $this->crm_shipping_sell, 2) : null,
            'crm_shipping_cost' => $this->crm_shipping_cost !== null ? round((float) $this->crm_shipping_cost, 2) : null,
            'crm_won_margin' => $this->crm_won_margin !== null ? round((float) $this->crm_won_margin, 2) : null,
            'crm_sales_order_no' => (string) ($this->crm_sales_order_no ?? ''),
            'products' => $products,
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents')->useDisk('public');
    }

    /**
     * Daftar produk dari kolom paralel EspoCRM (item/quantity/price/cost,
     * masing-masing berupa JSON array). Mengembalikan koleksi baris produk.
     */
    public function getProductsAttribute(): Collection
    {
        $names = array_values((array) ($this->item ?? []));
        $qtys = array_values((array) ($this->quantity ?? []));
        $prices = array_values((array) ($this->price ?? []));
        $costs = array_values((array) ($this->cost ?? []));
        $vendors = array_values((array) ($this->vendor ?? []));
        $brands = array_values((array) ($this->crm_item_brand ?? []));
        $skus = array_values((array) ($this->crm_item_sku ?? []));
        $categories = array_values((array) ($this->crm_item_category ?? []));
        $images = array_values((array) ($this->crm_item_image ?? []));
        $taxCategories = array_values((array) ($this->crm_tax_category ?? []));
        $itemKinds = array_values((array) ($this->crm_item_kind ?? []));
        $hasRoyaltyFlags = array_values((array) ($this->crm_has_royalty ?? []));
        $royaltyTypes = array_values((array) ($this->crm_royalty_type ?? []));
        $sellExcludes = array_values((array) ($this->crm_sell_exclude ?? []));
        $costExcludes = array_values((array) ($this->crm_cost_exclude ?? []));
        $costInUsdFlags = array_values((array) ($this->crm_cost_in_usd ?? []));
        $costFxCodes = array_values((array) ($this->crm_cost_fx_code ?? []));
        $costUsds = array_values((array) ($this->crm_cost_usd ?? []));
        $costUsdRates = array_values((array) ($this->crm_cost_usd_rate ?? []));
        $itemDiscounts = array_values((array) ($this->crm_item_discount ?? []));
        $itemShippings = array_values((array) ($this->crm_item_shipping ?? []));
        $pphEnabled = $this->getAttribute('crm_wapu_pph_enabled') === null
            ? true
            : (bool) $this->getAttribute('crm_wapu_pph_enabled');

        $count = max(
            count($names), count($qtys), count($prices), count($costs), count($vendors), count($brands), count($skus), count($categories), count($images),
            count($taxCategories), count($itemKinds), count($hasRoyaltyFlags), count($royaltyTypes),
            count($sellExcludes), count($costExcludes),
            count($itemDiscounts), count($itemShippings), count($costInUsdFlags), count($costFxCodes), count($costUsds), count($costUsdRates)
        );

        if ($count === 0) {
            return collect();
        }

        return collect(range(0, $count - 1))
            ->map(function ($i) use (
                $names, $qtys, $prices, $costs, $vendors, $brands, $skus, $categories, $images, $taxCategories, $itemKinds, $hasRoyaltyFlags, $royaltyTypes,
                $sellExcludes, $costExcludes, $itemDiscounts, $itemShippings, $costInUsdFlags, $costFxCodes, $costUsds, $costUsdRates,
                $pphEnabled
            ) {
                $priceInclude = (float) ($prices[$i] ?? 0);
                $costInclude = (float) ($costs[$i] ?? 0);
                $sellExclude = isset($sellExcludes[$i]) && $sellExcludes[$i] !== ''
                    ? (float) $sellExcludes[$i]
                    : OpportunityProductPricing::excludeFromInclude($priceInclude);
                $costExclude = isset($costExcludes[$i]) && $costExcludes[$i] !== ''
                    ? (float) $costExcludes[$i]
                    : OpportunityProductPricing::excludeFromInclude($costInclude);
                $itemDiscount = isset($itemDiscounts[$i]) && $itemDiscounts[$i] !== ''
                    ? (float) $itemDiscounts[$i]
                    : 0;
                $itemShipping = isset($itemShippings[$i]) && $itemShippings[$i] !== ''
                    ? (float) $itemShippings[$i]
                    : 0;
                $taxCategory = (string) ($taxCategories[$i] ?? OpportunityProductPricing::TAX_NON_WAPU);
                $itemKind = (string) ($itemKinds[$i] ?? OpportunityProductPricing::KIND_BARANG);
                $royaltyType = OpportunityProductPricing::normalizeRoyaltyType(
                    $royaltyTypes[$i] ?? (($hasRoyaltyFlags[$i] ?? false) ? OpportunityProductPricing::ROYALTY_LUAR : '')
                );
                $costForeign = in_array((string) ($costInUsdFlags[$i] ?? '0'), ['1', 'true', 'yes'], true);
                $fxCode = strtoupper(trim((string) ($costFxCodes[$i] ?? '')));
                if ($costForeign && $fxCode === '') {
                    $fxCode = 'USD';
                }
                $costFx = isset($costUsds[$i]) && $costUsds[$i] !== '' ? (float) $costUsds[$i] : 0.0;
                $fxRate = isset($costUsdRates[$i]) && $costUsdRates[$i] !== '' ? (float) $costUsdRates[$i] : 0.0;
                $image = trim((string) ($images[$i] ?? ''));

                $row = OpportunityProductPricing::enrichRow([
                    'name' => (string) ($names[$i] ?? ''),
                    'quantity' => (float) ($qtys[$i] ?? 1),
                    'vendor' => (string) ($vendors[$i] ?? ''),
                    'brand' => (string) ($brands[$i] ?? ''),
                    'sku' => (string) ($skus[$i] ?? ''),
                    'category' => (string) ($categories[$i] ?? ''),
                    'image' => $image,
                    'tax_category' => $taxCategory,
                    'pph_enabled' => $pphEnabled,
                    'item_kind' => $itemKind,
                    'royalty_type' => $royaltyType,
                    'has_royalty' => $royaltyType !== '',
                    'sell_exclude' => $sellExclude,
                    'cost_exclude' => $costExclude,
                    'discount_exclude' => $itemDiscount,
                    'shipping_exclude' => $itemShipping,
                    'cost_foreign' => $costForeign,
                    'cost_in_usd' => $costForeign, // alias legacy
                    'cost_fx_code' => $fxCode,
                    'cost_fx' => $costFx,
                    'cost_usd' => $costFx, // alias legacy
                    'fx_rate' => $fxRate,
                    'usd_rate' => $fxRate, // alias legacy
                ]);
                $row['image_url'] = self::productImageUrl($image);

                return $row;
            })
            ->filter(fn ($row) => $row['name'] !== '' || $row['sell_exclude'] > 0 || $row['price'] > 0)
            ->values();

        // Fee Zinit sekali dari grand total include (K52), tempel ke setiap baris Zinit untuk tampilan.
        $hasZinit = $rows->contains(
            fn (array $row) => ($row['tax_category'] ?? '') === OpportunityProductPricing::TAX_ZINIT
        );
        if ($hasZinit) {
            $volume = round($rows->sum(function (array $row) {
                if (($row['tax_category'] ?? '') !== OpportunityProductPricing::TAX_ZINIT) {
                    return 0;
                }

                return (float) ($row['quantity'] ?? 1) * (float) ($row['effective_sell_include'] ?? $row['sell_include'] ?? 0);
            }), 2);
            $fees = OpportunityProductPricing::zinitFeesFromVolume($volume);
            $jualExcl = round($rows->sum(function (array $row) {
                if (($row['tax_category'] ?? '') !== OpportunityProductPricing::TAX_ZINIT) {
                    return 0;
                }

                return (float) ($row['quantity'] ?? 1) * (float) ($row['effective_sell_exclude'] ?? $row['sell_exclude'] ?? 0);
            }), 2);
            $potFee = round($jualExcl - (float) $fees['success_fee'], 2);

            $rows = $rows->map(function (array $row) use ($fees, $potFee) {
                if (($row['tax_category'] ?? '') !== OpportunityProductPricing::TAX_ZINIT) {
                    return $row;
                }

                $row['zinit_volume'] = $fees['volume'];
                $row['zinit_platform_fee'] = $fees['platform_fee'];
                $row['zinit_service_fee'] = $fees['service_fee'];
                $row['zinit_success_fee'] = $fees['success_fee'];
                $row['zinit_rate_percent'] = $fees['rate_percent'];
                $row['zinit_pot_fee'] = $potFee;

                return $row;
            })->values();
        }

        return $rows;
    }

    /**
     * Tulis ulang kolom paralel Product List dari kumpulan row yang sudah di-enrich.
     *
     * @param  \Illuminate\Support\Collection|array  $rows
     */
    public function applyProductRows($rows): void
    {
        $rows = collect($rows)->values();

        $this->item = $rows->pluck('name')->map(fn ($v) => (string) $v)->all();
        $this->quantity = $rows->map(fn ($p) => (string) ($p['quantity'] ?? 1))->all();
        $this->price = $rows->map(fn ($p) => (string) ($p['price'] ?? 0))->all();
        $this->cost = $rows->map(fn ($p) => (string) ($p['cost'] ?? 0))->all();
        $this->vendor = $rows->map(fn ($p) => (string) ($p['vendor'] ?? ''))->all();
        $this->crm_item_brand = $rows->map(fn ($p) => (string) ($p['brand'] ?? ''))->all();
        $this->crm_item_sku = $rows->map(fn ($p) => trim((string) ($p['sku'] ?? '')))->all();
        $this->crm_item_category = $rows->map(fn ($p) => trim((string) ($p['category'] ?? '')))->all();
        $this->crm_item_image = $rows->map(fn ($p) => trim((string) ($p['image'] ?? '')))->all();
        $this->crm_tax_category = $rows->pluck('tax_category')->all();
        $this->crm_item_kind = $rows->pluck('item_kind')->all();
        $this->crm_has_royalty = $rows->map(function ($p) {
            $type = OpportunityProductPricing::normalizeRoyaltyType(
                $p['royalty_type'] ?? (($p['has_royalty'] ?? false) ? OpportunityProductPricing::ROYALTY_LUAR : '')
            );

            return $type !== '' ? '1' : '0';
        })->all();
        $this->crm_royalty_type = $rows->map(function ($p) {
            return OpportunityProductPricing::normalizeRoyaltyType(
                $p['royalty_type'] ?? (($p['has_royalty'] ?? false) ? OpportunityProductPricing::ROYALTY_LUAR : '')
            );
        })->all();
        $this->crm_sell_exclude = $rows->map(fn ($p) => (string) ($p['sell_exclude'] ?? 0))->all();
        $this->crm_cost_exclude = $rows->map(fn ($p) => (string) ($p['cost_exclude'] ?? 0))->all();
        $this->crm_item_discount = $rows->map(fn ($p) => (string) ($p['discount_exclude'] ?? 0))->all();
        $this->crm_item_shipping = $rows->map(fn ($p) => (string) ($p['shipping_exclude'] ?? 0))->all();
        $this->crm_cost_in_usd = $rows->map(fn ($p) => (! empty($p['cost_foreign']) || ! empty($p['cost_in_usd'])) ? '1' : '0')->all();
        $this->crm_cost_fx_code = $rows->map(function ($p) {
            $foreign = ! empty($p['cost_foreign']) || ! empty($p['cost_in_usd']);
            $code = strtoupper(trim((string) ($p['cost_fx_code'] ?? '')));

            return $foreign ? ($code !== '' ? $code : 'USD') : '';
        })->all();
        $this->crm_cost_usd = $rows->map(fn ($p) => (string) ($p['cost_fx'] ?? $p['cost_usd'] ?? 0))->all();
        $this->crm_cost_usd_rate = $rows->map(fn ($p) => (string) ($p['fx_rate'] ?? $p['usd_rate'] ?? 0))->all();

        $this->promoteToQualificationWhenHasProducts($rows);
    }

    /**
     * URL publik untuk image produk (path relatif di disk public).
     */
    public static function productImageUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Hapus file image produk yang tidak lagi dipakai.
     *
     * @param  list<string>  $keepPaths
     */
    public function purgeUnusedProductImages(array $keepPaths): void
    {
        $keep = collect($keepPaths)
            ->map(fn ($p) => trim((string) $p))
            ->filter()
            ->unique()
            ->all();

        $dir = 'opportunity-products/'.$this->id;
        if (! Storage::disk('public')->exists($dir)) {
            return;
        }

        foreach (Storage::disk('public')->files($dir) as $file) {
            if (! in_array($file, $keep, true)) {
                Storage::disk('public')->delete($file);
            }
        }
    }

    /**
     * Bila ada produk terisi dan stage masih Prospecting → naikkan ke Qualification.
     *
     * @param  \Illuminate\Support\Collection|array|null  $rows
     */
    public function promoteToQualificationWhenHasProducts($rows = null): bool
    {
        if ((string) $this->stage !== self::PROSPECTING_STAGE) {
            return false;
        }

        $rows = $rows !== null ? collect($rows) : $this->products;
        $hasProducts = $rows->contains(fn ($p) => filled(is_array($p) ? ($p['name'] ?? '') : ''));

        if (! $hasProducts) {
            return false;
        }

        $this->stage = self::QUALIFICATION_STAGE;
        $this->probability = self::defaultProbabilityForStage(self::QUALIFICATION_STAGE);

        return true;
    }

    /**
     * Normalisasi input produk form: bila mode asing, cost_exclude = harga_asing × rate.
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    public static function normalizeProductInput(array $p): array
    {
        $costForeign = in_array(
            strtolower((string) ($p['cost_foreign'] ?? $p['cost_in_usd'] ?? '0')),
            ['1', 'true', 'yes', 'on'],
            true
        );
        $fxCode = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($p['cost_fx_code'] ?? '')) ?? '');
        $costFx = (float) ($p['cost_fx'] ?? $p['cost_usd'] ?? 0);
        $fxRate = (float) ($p['fx_rate'] ?? $p['usd_rate'] ?? 0);
        $costExclude = (float) ($p['cost_exclude'] ?? 0);

        if ($costForeign && $costFx > 0 && $fxRate > 0) {
            $costExclude = round($costFx * $fxRate, 2);
            if ($fxCode === '') {
                $fxCode = 'USD';
            }
        } else {
            $costForeign = false;
            $fxCode = '';
            $costFx = 0.0;
            $fxRate = 0.0;
        }

        $p['cost_foreign'] = $costForeign;
        $p['cost_in_usd'] = $costForeign;
        $p['cost_fx_code'] = $fxCode;
        $p['cost_fx'] = $costFx;
        $p['cost_usd'] = $costFx;
        $p['fx_rate'] = $fxRate;
        $p['usd_rate'] = $fxRate;
        $p['cost_exclude'] = $costExclude;
        $p['royalty_type'] = OpportunityProductPricing::normalizeRoyaltyType(
            $p['royalty_type'] ?? (($p['has_royalty'] ?? false) ? OpportunityProductPricing::ROYALTY_LUAR : '')
        );
        $p['has_royalty'] = $p['royalty_type'] !== '';

        return $p;
    }

    /**
     * Grand total include untuk kategori Zinit (basis K52 rumus Fee Zinit).
     */
    public function zinitGrandTotalInclude(): float
    {
        return round(
            $this->products->sum(function (array $row) {
                if (($row['tax_category'] ?? '') !== OpportunityProductPricing::TAX_ZINIT) {
                    return 0;
                }

                $qty = (float) ($row['quantity'] ?? 1);
                $include = (float) ($row['effective_sell_include'] ?? $row['sell_include'] ?? 0);

                return $qty * $include;
            }),
            2
        );
    }

    /**
     * Fee Zinit sekali dari grand total include.
     *
     * @return array{volume: float, platform_fee: float, service_fee: float, success_fee: float, rate_percent: float, cap: ?float, tier_max: ?float}
     */
    public function zinitDealFees(): array
    {
        return OpportunityProductPricing::zinitFeesFromVolume($this->zinitGrandTotalInclude());
    }

    public function padiUmkmGrandTotalInclude(): float
    {
        return round($this->products->sum(function (array $row) {
            if (($row['tax_category'] ?? '') !== OpportunityProductPricing::TAX_PADI_UMKM) {
                return 0;
            }

            return (float) ($row['quantity'] ?? 1) * (float) ($row['effective_sell_include'] ?? 0);
        }), 2);
    }

    public function padiUmkmDealFee(): float
    {
        return OpportunityProductPricing::padiUmkmFee($this->padiUmkmGrandTotalInclude());
    }

    /**
     * Total margin semua produk (pph/pnbp/margin sudah basis total baris).
     * Zinit: Fix GP = Total GP − Fee Zinit.
     */
    public function totalProductsMargin(): float
    {
        $sum = round(
            $this->products->sum(fn (array $row) => (float) ($row['margin'] ?? 0)),
            2
        );

        if ($this->products->contains(
            fn (array $row) => ($row['tax_category'] ?? '') === OpportunityProductPricing::TAX_ZINIT
        )) {
            $sum = round($sum - (float) ($this->zinitDealFees()['success_fee'] ?? 0), 2);
        }
        if ($this->products->contains(
            fn (array $row) => ($row['tax_category'] ?? '') === OpportunityProductPricing::TAX_PADI_UMKM
        )) {
            $sum = round($sum - $this->padiUmkmDealFee(), 2);
        }

        return $sum;
    }

    /**
     * Basis margin untuk % diskon tambahan.
     * Inaproc: margin kotor (sebelum PNBP & PPH 29); lainnya: margin bersih.
     */
    public function totalDiscountBasisMargin(): float
    {
        return round(
            $this->products->sum(function (array $row) {
                $taxCategory = (string) ($row['tax_category'] ?? OpportunityProductPricing::TAX_NON_WAPU);

                if ($taxCategory === OpportunityProductPricing::TAX_INAPROC) {
                    return (float) ($row['gross_margin'] ?? $row['margin'] ?? 0);
                }

                return (float) ($row['margin'] ?? 0);
            }),
            2
        );
    }

    /**
     * Total jual exclude (qty × effective_sell_exclude).
     */
    public function totalSellExclude(): float
    {
        return round(
            $this->products->sum(function (array $row) {
                $qty = (float) ($row['quantity'] ?? 1);
                $sell = (float) ($row['effective_sell_exclude'] ?? $row['sell_exclude'] ?? 0);

                return $qty * $sell;
            }),
            2
        );
    }

    /**
     * Denominator untuk perhitungan margin %.
     *
     * Historis: untuk Wapu, margin% dibandingkan terhadap harga setelah PPH.
     * Untuk kategori lain, tetap dibandingkan dengan effective sell exclude.
     */
    public function totalMarginPercentDenominator(): float
    {
        $denom = round(
            $this->products->sum(function (array $row) {
                $qty = (float) ($row['quantity'] ?? 1);
                $taxCategory = (string) ($row['tax_category'] ?? OpportunityProductPricing::TAX_NON_WAPU);
                $effectiveSell = (float) ($row['effective_sell_exclude'] ?? $row['sell_exclude'] ?? 0);
                $sellTotal = $qty * $effectiveSell;

                if ($taxCategory === OpportunityProductPricing::TAX_ZINIT) {
                    return $sellTotal;
                }

                if (in_array($taxCategory, [OpportunityProductPricing::TAX_WAPU, OpportunityProductPricing::TAX_INAPROC, OpportunityProductPricing::TAX_PADI_UMKM], true)) {
                    // pph sudah basis total baris
                    $pph = (float) ($row['pph'] ?? 0);

                    return $sellTotal - $pph;
                }

                return $sellTotal;
            }),
            2
        );

        if ($this->products->contains(
            fn (array $row) => ($row['tax_category'] ?? '') === OpportunityProductPricing::TAX_ZINIT
        )) {
            // Pot Fee = total jual excl − Fee Zinit (basis Fix GP%).
            $denom = round($denom - (float) ($this->zinitDealFees()['success_fee'] ?? 0), 2);
        }
        if ($this->products->contains(
            fn (array $row) => ($row['tax_category'] ?? '') === OpportunityProductPricing::TAX_PADI_UMKM
        )) {
            $denom = round($denom - $this->padiUmkmDealFee(), 2);
        }

        return $denom;
    }

    /**
     * Margin keseluruhan opportunity (%): total margin / total jual exclude.
     */
    public function overallMarginPercent(): ?float
    {
        $denom = $this->totalMarginPercentDenominator();
        if ($denom <= 0) {
            return null;
        }

        return round(($this->totalProductsMargin() / $denom) * 100, 2);
    }

    /**
     * Persentase Won Margin (margin setelah diskon) terhadap jual exclude.
     */
    public function wonMarginPercent(): ?float
    {
        if ($this->stage !== self::WON_STAGE || $this->crm_won_margin === null) {
            return null;
        }

        $denom = $this->totalMarginPercentDenominator();
        if ($denom <= 0) {
            return null;
        }

        return round(((float) $this->crm_won_margin / $denom) * 100, 2);
    }

    /**
     * Margin yang masuk ke sales: margin produk − diskon tambahan (min 0).
     */
    public function salesMargin(): float
    {
        $margin = $this->totalProductsMargin();
        $discount = $this->hasActiveDiscount()
            ? (float) $this->crm_discount_amount
            : 0.0;

        return round(max(0, $margin - $discount), 2);
    }

    /**
     * Persentase margin setelah diskon tambahan terhadap basis penjualan.
     */
    public function salesMarginPercent(): ?float
    {
        $denom = $this->totalMarginPercentDenominator();
        if ($denom <= 0) {
            return null;
        }

        return round(($this->salesMargin() / $denom) * 100, 2);
    }

    /**
     * Sudah dipotong diskon tambahan.
     */
    public function syncWonMargin(): void
    {
        $this->crm_won_margin = $this->stage === self::WON_STAGE
            ? $this->salesMargin()
            : null;
    }

    public function hasActiveDiscount(): bool
    {
        return (bool) $this->crm_has_discount && (float) $this->crm_discount_amount > 0;
    }

    public function discountPercent(): ?float
    {
        $margin = $this->totalDiscountBasisMargin();
        $discount = (float) $this->crm_discount_amount;
        if ($margin <= 0 || $discount <= 0) {
            return null;
        }

        return round(($discount / $margin) * 100, 2);
    }

    public function discountStatusLabel(): string
    {
        return match ($this->crm_discount_status) {
            self::DISCOUNT_PENDING => 'Menunggu Approval',
            self::DISCOUNT_APPROVED => 'Disetujui',
            self::DISCOUNT_REJECTED => 'Ditolak',
            default => '—',
        };
    }

    public function discountNeedsAttention(): bool
    {
        if ($this->skipsApproval()) {
            return false;
        }

        return $this->hasActiveDiscount()
            && $this->crm_discount_status === self::DISCOUNT_PENDING;
    }

    /**
     * Prospecting / Qualification: tidak perlu approval margin maupun diskon.
     */
    public function skipsApproval(): bool
    {
        return in_array((string) $this->stage, self::NO_APPROVAL_STAGES, true);
    }

    /**
     * Stage awal (Prospecting / Qualification) tidak boleh membuat Quotation.
     */
    public function canCreateQuotation(): bool
    {
        return ! $this->skipsApproval() && ! $this->topNeedsApproval();
    }

    /**
     * Membuka / mengakses QO yang sudah ada — sama syaratnya dengan membuat QO.
     */
    public function canOpenQuotation(): bool
    {
        return $this->canCreateQuotation();
    }

    public function quotationBlockedReason(): ?string
    {
        if ($this->canCreateQuotation()) {
            return null;
        }

        if ($this->topNeedsApproval()) {
            return 'TOP Opportunity masih menunggu approval. QO terkunci sampai approval TOP selesai.';
        }

        return 'Quotation hanya bisa dibuat mulai stage Proposal. Stage Prospecting dan Qualification belum diizinkan.';
    }

    /** Pesan saat QO sudah ada tetapi stage masih Prospecting / Qualification. */
    public function quotationLockedReason(): ?string
    {
        if ($this->canOpenQuotation()) {
            return null;
        }

        if ($this->topNeedsApproval()) {
            return 'QO terkunci karena TOP Opportunity masih menunggu approval.';
        }

        return 'Quotation terkunci. Pindahkan / lanjutkan opportunity ke tahap Proposal untuk membuka QO.';
    }

    public function isCustomerFreeShipping(): bool
    {
        $this->loadMissing('account');

        return \App\Support\FreeShippingZone::isFreeForAccount($this->account);
    }

    public function requiredMarginNominalThreshold(): float
    {
        return PaymentLevel::requiredMarginNominal(
            $this->isCustomerFreeShipping(),
            (bool) $this->crm_has_shipping_charge
        );
    }

    public function top(): string
    {
        if (CustomerTop::isValid($this->crm_top)) {
            return CustomerTop::normalize($this->crm_top);
        }

        $this->loadMissing('account');

        return $this->account?->top() ?? CustomerTop::DEFAULT;
    }

    public function topLabel(): string
    {
        return CustomerTop::label($this->top());
    }

    public function customerTop(): string
    {
        if ($this->relationLoaded('account') && $this->getRelation('account')?->getKey() !== $this->account_id) {
            $this->unsetRelation('account');
        }
        $this->loadMissing('account');

        return $this->account?->top() ?? CustomerTop::DEFAULT;
    }

    /**
     * TOP deal lebih longgar dari TOP customer (mis. customer CBD, deal TOP 30) — wajib approval.
     */
    public function topExceedsCustomer(): bool
    {
        return CustomerTop::rank($this->top()) > CustomerTop::rank($this->customerTop());
    }

    public function topNeedsApproval(): bool
    {
        return $this->crm_top_status === self::TOP_PENDING && $this->topExceedsCustomer();
    }

    public function topIsApproved(): bool
    {
        return $this->crm_top_status === self::TOP_APPROVED && $this->topExceedsCustomer();
    }

    public function topIsRejected(): bool
    {
        return $this->crm_top_status === self::TOP_REJECTED && $this->topExceedsCustomer();
    }

    /**
     * Batas TOP untuk SO: TOP deal bila sudah di-approve, selain itu TOP customer.
     */
    public function salesOrderMaxTop(): string
    {
        return $this->topIsApproved() ? $this->top() : $this->customerTop();
    }

    /**
     * Set / reset status approval TOP setelah data form diisi.
     * True = request baru (perlu notifikasi approver).
     */
    public function refreshTopApprovalState(): bool
    {
        $customerTop = $this->customerTop();

        if ($this->stage === self::LOST_STAGE) {
            if ($this->crm_top_status === self::TOP_PENDING) {
                $this->resetTopApproval();
            }

            return false;
        }

        if (! $this->topExceedsCustomer()) {
            if ($this->crm_top_status !== null) {
                $this->resetTopApproval();
            }

            return false;
        }

        $changed = $this->crm_top_status === null
            || $this->isDirty('crm_top')
            || (string) $this->crm_top_customer !== $customerTop;

        if (! $changed) {
            return false;
        }

        $this->crm_top_status = self::TOP_PENDING;
        $this->crm_top_customer = $customerTop;
        $this->crm_top_requested_by = auth()->id() ?: $this->assigned_user_id;
        $this->crm_top_requested_at = now();
        $this->crm_top_reviewed_by = null;
        $this->crm_top_reviewed_at = null;
        $this->crm_top_note = null;

        return true;
    }

    public function resetTopApproval(): void
    {
        $this->crm_top_status = null;
        $this->crm_top_customer = null;
        $this->crm_top_requested_by = null;
        $this->crm_top_requested_at = null;
        $this->crm_top_reviewed_by = null;
        $this->crm_top_reviewed_at = null;
        $this->crm_top_note = null;
    }

    public function topRequesterName(): ?string
    {
        return $this->crm_top_requested_by
            ? \App\Models\User::query()->whereKey($this->crm_top_requested_by)->first()?->display_name
            : null;
    }

    public function topReviewerName(): ?string
    {
        return $this->crm_top_reviewed_by
            ? \App\Models\User::query()->whereKey($this->crm_top_reviewed_by)->first()?->display_name
            : null;
    }

    /**
     * Minimal margin (%) efektif: max(level pembayaran customer, TOP opportunity).
     * Null bila customer Suspend (tidak boleh quote).
     */
    public function minMarginPercent(): ?float
    {
        $this->loadMissing('account');
        $account = $this->account;

        if ($account?->isPaymentSuspended()) {
            return null;
        }

        $fromLevel = $account
            ? (PaymentLevel::minMarginPercent($account->paymentLevel()) ?? 0.0)
            : 0.0;
        $fromTop = CustomerTop::minMarginPercent($this->top());

        return max($fromLevel, $fromTop);
    }

    public function marginNeedsApproval(): bool
    {
        if ($this->skipsApproval()) {
            return false;
        }

        return $this->crm_margin_status === self::MARGIN_PENDING;
    }

    public function isMarginLocked(): bool
    {
        if ($this->skipsApproval()) {
            return false;
        }

        return in_array($this->crm_margin_status, [self::MARGIN_PENDING, self::MARGIN_REJECTED], true);
    }

    public function marginStatusLabel(): string
    {
        return match ($this->crm_margin_status) {
            self::MARGIN_PENDING => 'Menunggu approval margin',
            self::MARGIN_APPROVED => 'Margin disetujui',
            self::MARGIN_REJECTED => 'Margin ditolak',
            default => '—',
        };
    }

    /**
     * Evaluasi % + nominal vs threshold. Return true jika baru masuk pending.
     *
     * Harga yang diedit di Proposal ke atas (termasuk Closed Won) dan hasilnya
     * masih di bawah / di luar threshold wajib approval ulang, meski sebelumnya
     * sudah disetujui. Tanpa perubahan harga, approval yang sudah ada tetap.
     */
    public function refreshMarginApprovalState(bool $isNew = false, bool $pricingChanged = false): bool
    {
        $this->loadMissing('account');

        $marginPct = $this->overallMarginPercent();
        $marginNominal = $this->totalProductsMargin();
        $pctThreshold = $this->minMarginPercent();
        $maxPctThreshold = PaymentLevel::maxMarginPercent();
        $nominalThreshold = $this->requiredMarginNominalThreshold();

        $this->crm_margin_percent = $marginPct;
        $this->crm_margin_threshold = $pctThreshold;
        $this->crm_margin_nominal = $marginNominal;
        $this->crm_margin_nominal_threshold = $nominalThreshold;

        // Stage awal: catat metrik saja, tidak pernah minta approval.
        if ($this->skipsApproval()) {
            $this->crm_margin_status = null;
            $this->crm_margin_requested_at = null;
            $this->crm_margin_reviewed_by = null;
            $this->crm_margin_reviewed_at = null;
            $this->crm_margin_note = null;

            return false;
        }

        // Closed Lost: batalkan pending — deal sudah ditutup, tidak perlu approval.
        if ($this->stage === self::LOST_STAGE) {
            if ($this->crm_margin_status === self::MARGIN_PENDING) {
                $this->crm_margin_status = null;
                $this->crm_margin_requested_at = null;
                $this->crm_margin_reviewed_by = null;
                $this->crm_margin_reviewed_at = null;
                $this->crm_margin_note = null;
            }

            return false;
        }

        $belowPct = $pctThreshold !== null && ($marginPct === null || $marginPct < $pctThreshold);
        $abovePct = $maxPctThreshold > 0 && $marginPct !== null && $marginPct > $maxPctThreshold;
        $belowNominal = $nominalThreshold > 0 && $marginNominal < $nominalThreshold;
        $outOfRange = $belowPct || $abovePct || $belowNominal;

        $wasPending = $this->crm_margin_status === self::MARGIN_PENDING;
        $wasApproved = $this->crm_margin_status === self::MARGIN_APPROVED;

        if (! $outOfRange) {
            $this->crm_margin_status = null;
            $this->crm_margin_requested_at = null;
            $this->crm_margin_reviewed_by = null;
            $this->crm_margin_reviewed_at = null;
            $this->crm_margin_note = null;

            return false;
        }

        $reopened = ! $isNew && $wasApproved && $pricingChanged;
        if (! $isNew && $wasApproved && ! $pricingChanged) {
            return false;
        }

        $this->crm_margin_status = self::MARGIN_PENDING;
        if (! $this->crm_margin_requested_at || ! $wasPending || $reopened) {
            $this->crm_margin_requested_at = now();
        }
        if ($reopened) {
            $this->crm_margin_note = null;
        }
        $this->crm_margin_reviewed_by = null;
        $this->crm_margin_reviewed_at = null;

        return ! $wasPending;
    }

    /**
     * Timpa Product List dari Quotation Items (1:1).
     * Return false jika isi produk sudah sama (tidak perlu tulis ulang).
     *
     * @param  \Illuminate\Support\Collection|array  $items
     */
    public function replaceProductsFromQuotationItems($items): bool
    {
        $rows = collect($items)->values()
            ->filter(function ($item) {
                $name = is_object($item) ? ($item->name ?? null) : ($item['name'] ?? null);

                return filled($name);
            })
            ->map(function ($item) {
                $get = function (string $key, $default = null) use ($item) {
                    if (is_object($item)) {
                        return $item->{$key} ?? $default;
                    }

                    return $item[$key] ?? $default;
                };

                $list = (float) ($get('sell_exclude', 0) ?: 0);
                $discount = (float) ($get('discount_exclude', 0) ?: 0);
                $unitPrice = (float) ($get('unit_price', 0) ?: 0);

                // Item baru di form QO sering hanya isi unit_price.
                if ($list <= 0) {
                    $list = $unitPrice;
                }
                if ($discount <= 0 && $unitPrice > 0 && abs($unitPrice - $list) > 0.009) {
                    $discount = $unitPrice;
                    if ($list < $discount) {
                        $list = $discount;
                    }
                }

                $tax = (string) ($get('tax_category', '') ?? '');
                $kind = (string) ($get('item_kind', '') ?? '');

                return OpportunityProductPricing::enrichRow([
                    'name' => (string) $get('name', ''),
                    'quantity' => (float) ($get('quantity', 1) ?: 1),
                    'vendor' => (string) ($get('vendor', '') ?? ''),
                    'brand' => (string) ($get('brand', '') ?? ''),
                    'image' => (string) ($get('image', '') ?? ''),
                    'tax_category' => $tax !== '' ? $tax : OpportunityProductPricing::TAX_NON_WAPU,
                    'item_kind' => $kind !== '' ? $kind : OpportunityProductPricing::KIND_BARANG,
                    'royalty_type' => OpportunityProductPricing::normalizeRoyaltyType(
                        $get('royalty_type', ($get('has_royalty', false) ? OpportunityProductPricing::ROYALTY_LUAR : ''))
                    ),
                    'has_royalty' => OpportunityProductPricing::hasRoyaltyFlag($get('has_royalty', false))
                        || OpportunityProductPricing::normalizeRoyaltyType($get('royalty_type', '')) !== '',
                    'sell_exclude' => $list,
                    'cost_exclude' => (float) ($get('cost_exclude', 0) ?: 0),
                    'discount_exclude' => $discount,
                    'shipping_exclude' => (float) ($get('shipping_exclude', 0) ?: 0),
                ]);
            })
            ->values();

        $desiredFp = Quotation::itemsSyncFingerprint(
            Quotation::itemsPayloadFromOpportunityProducts($rows)
        );
        $currentFp = Quotation::itemsSyncFingerprint(
            Quotation::itemsPayloadFromOpportunityProducts($this->products)
        );

        if ($desiredFp === $currentFp) {
            return false;
        }

        // Pertahankan meta modal USD per index; brand/image ikut dari QO.
        $existing = $this->products->values();
        $rows = $rows->map(function ($row, $i) use ($existing) {
            $prev = $existing->get($i, []);
            $row['brand'] = trim((string) ($row['brand'] ?? ''));
            $row['image'] = trim((string) ($row['image'] ?? ''));
            $row['cost_foreign'] = ! empty($prev['cost_foreign']) || ! empty($prev['cost_in_usd']);
            $row['cost_in_usd'] = $row['cost_foreign'];
            $row['cost_fx_code'] = (string) ($prev['cost_fx_code'] ?? '');
            $row['cost_fx'] = (float) ($prev['cost_fx'] ?? $prev['cost_usd'] ?? 0);
            $row['cost_usd'] = $row['cost_fx'];
            $row['fx_rate'] = (float) ($prev['fx_rate'] ?? $prev['usd_rate'] ?? 0);
            $row['usd_rate'] = $row['fx_rate'];
            if ((float) ($row['shipping_exclude'] ?? 0) <= 0 && (float) ($prev['shipping_exclude'] ?? 0) > 0) {
                $row['shipping_exclude'] = (float) $prev['shipping_exclude'];
                $row = OpportunityProductPricing::enrichRow($row);
            }

            return $row;
        });

        $this->applyProductRows($rows);

        $keepImages = $rows->map(fn ($p) => trim((string) ($p['image'] ?? '')))->filter()->values()->all();
        $this->purgeUnusedProductImages($keepImages);

        $this->amount = $rows->isNotEmpty()
            ? $rows->sum(fn ($p) => (float) ($p['subtotal'] ?? ((float) ($p['quantity'] ?? 1) * (float) ($p['price'] ?? 0))))
            : $this->amount;

        $this->syncWonMargin();

        return true;
    }

    /**
     * Sinkronkan Product List → Quotation Items (1:1).
     * Bila isi berubah: status QO jadi draft; jika sebelumnya Sent, naikkan revisi dokumen.
     */
    public function syncProductsToLinkedQuotation(): bool
    {
        $quotation = $this->relationLoaded('quotation')
            ? $this->quotation
            : $this->quotation()->with('items')->first();

        if (! $quotation) {
            return false;
        }

        $quotation->loadMissing('items');

        $desiredPayload = \App\Models\Quotation::itemsPayloadFromOpportunityProducts(
            $this->products,
            $quotation->items
        );
        $desiredFp = \App\Models\Quotation::itemsSyncFingerprint($desiredPayload);
        $currentFp = $quotation->currentItemsSyncFingerprint();

        if ($desiredFp === $currentFp) {
            return false;
        }

        $wasSent = $quotation->status === 'sent';

        $quotation->syncItemsFromOpportunityProducts($this);
        $quotation->load('items');
        $quotation->recalculateTotals();

        if ($wasSent) {
            $service = app(\App\Services\QuotationService::class);
            $quotation->document_revision = (int) $quotation->document_revision + 1;
            $base = $quotation->base_number ?: $service->stripDocumentRevision($quotation->number);
            $quotation->base_number = $base;
            $quotation->number = $service->withDocumentRevision($base, (int) $quotation->document_revision);
            $quotation->revision = (int) $quotation->revision + 1;
            if (! $quotation->sent_at) {
                $quotation->sent_at = now();
            }
        }

        $quotation->status = 'draft';
        $quotation->save();

        return true;
    }

    /**
     * Samakan status approval margin Quotation terhubung dengan Opportunity.
     * Mencegah QO tetap terkunci setelah margin opportunity sudah di atas threshold / di-approve.
     */
    public function syncLinkedQuotationMarginApproval(): bool
    {
        $quotation = $this->relationLoaded('quotation')
            ? $this->quotation
            : $this->quotation()->first();

        if (! $quotation) {
            return false;
        }

        $fields = [
            'crm_margin_percent' => $this->crm_margin_percent,
            'crm_margin_threshold' => $this->crm_margin_threshold,
            'crm_margin_nominal' => $this->crm_margin_nominal,
            'crm_margin_nominal_threshold' => $this->crm_margin_nominal_threshold,
            'crm_margin_status' => $this->crm_margin_status,
            'crm_margin_requested_at' => $this->crm_margin_requested_at,
            'crm_margin_reviewed_by' => $this->crm_margin_reviewed_by,
            'crm_margin_reviewed_at' => $this->crm_margin_reviewed_at,
            'crm_margin_note' => $this->crm_margin_note,
        ];

        foreach ($fields as $key => $value) {
            $quotation->{$key} = $value;
        }

        if (! $quotation->isDirty()) {
            return false;
        }

        $quotation->save();

        return true;
    }

    /**
     * Saat naik dari Prospecting/Qualification: aktifkan approval diskon jika belum disetujui.
     * Return true jika baru masuk pending (untuk notifikasi).
     */
    public function activateDiscountApprovalIfNeeded(): bool
    {
        if ($this->skipsApproval() || ! $this->hasActiveDiscount()) {
            return false;
        }

        if ($this->stage === self::LOST_STAGE) {
            return false;
        }

        if ($this->crm_discount_status === self::DISCOUNT_APPROVED) {
            return false;
        }

        if ($this->crm_discount_status === self::DISCOUNT_PENDING) {
            return false;
        }

        $this->crm_discount_status = self::DISCOUNT_PENDING;
        $this->crm_discount_requested_by = $this->crm_discount_requested_by ?: auth()->id();
        $this->crm_discount_requested_at = now();
        $this->crm_discount_reviewed_by = null;
        $this->crm_discount_reviewed_at = null;
        $this->crm_discount_note = null;

        return true;
    }

    /**
     * Fingerprint nama barang + harga jual/modal — untuk deteksi perubahan yang memicu notif/re-approval diskon.
     */
    public function productsPricingFingerprint(): string
    {
        return md5(json_encode(
            $this->products->map(fn (array $p) => [
                'name' => (string) ($p['name'] ?? ''),
                'sell_exclude' => round((float) ($p['sell_exclude'] ?? 0), 2),
                'discount_exclude' => round((float) ($p['discount_exclude'] ?? 0), 2),
                'cost_exclude' => round((float) ($p['cost_exclude'] ?? 0), 2),
                'shipping_exclude' => round((float) ($p['shipping_exclude'] ?? 0), 2),
            ])->values()->all()
        ));
    }

    /**
     * Bila ada diskon tambahan dan nama barang / harga jual / harga modal berubah
     * → approval diskon kembali pending.
     * Return true jika status baru menjadi pending (perlu notifikasi).
     */
    public function reopenDiscountApprovalIfPricingChanged(bool $pricingChanged): bool
    {
        if (! $pricingChanged || $this->skipsApproval() || ! $this->hasActiveDiscount()) {
            return false;
        }

        if ($this->stage === self::LOST_STAGE) {
            return false;
        }

        $wasPending = $this->crm_discount_status === self::DISCOUNT_PENDING;

        $this->crm_discount_status = self::DISCOUNT_PENDING;
        $this->crm_discount_requested_by = auth()->id() ?: $this->crm_discount_requested_by;
        $this->crm_discount_requested_at = now();
        $this->crm_discount_reviewed_by = null;
        $this->crm_discount_reviewed_at = null;
        $this->crm_discount_note = null;

        return ! $wasPending;
    }

    /**
     * Batalkan status pending diskon/margin saat deal Closed Lost.
     */
    public function clearPendingApprovalsForLost(): void
    {
        if ($this->stage !== self::LOST_STAGE) {
            return;
        }

        if ($this->crm_discount_status === self::DISCOUNT_PENDING) {
            $this->crm_discount_status = null;
        }

        if ($this->crm_top_status === self::TOP_PENDING) {
            $this->resetTopApproval();
        }

        if ($this->crm_margin_status === self::MARGIN_PENDING) {
            $this->crm_margin_status = null;
            $this->crm_margin_requested_at = null;
            $this->crm_margin_reviewed_by = null;
            $this->crm_margin_reviewed_at = null;
            $this->crm_margin_note = null;
        }
    }

    public function stageColor(): string
    {
        return match ($this->stage) {
            self::WON_STAGE => 'green',
            self::LOST_STAGE => 'red',
            default => 'blue',
        };
    }

    /**
     * Kunci untuk mendeteksi deal duplikat (nama + akun + nilai sama).
     */
    public function duplicateKey(): string
    {
        return mb_strtolower(trim($this->name))
            .'|'.($this->account_id ?? '')
            .'|'.number_format((float) $this->amount, 2, '.', '');
    }

    /**
     * @return array<string, list<string>> opportunity_id => [other duplicate ids]
     */
    public static function duplicateMap(Collection $opportunities): array
    {
        $groups = $opportunities->groupBy(fn (self $o) => $o->duplicateKey());

        $map = [];
        foreach ($groups as $group) {
            if ($group->count() < 2) {
                continue;
            }
            $ids = $group->pluck('id')->all();
            foreach ($ids as $id) {
                $map[$id] = array_values(array_filter($ids, fn ($other) => $other !== $id));
            }
        }

        return $map;
    }

    public function potentialDuplicates(): Collection
    {
        if ($this->name === '') {
            return collect();
        }

        return static::query()
            ->with('quotation')
            ->where('id', '!=', $this->id)
            ->where('name', $this->name)
            ->where('account_id', $this->account_id)
            ->where('amount', $this->amount)
            ->orderByDesc('modified_at')
            ->get();
    }
}
