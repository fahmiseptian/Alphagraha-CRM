<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmNotification extends Model
{
    protected $table = 'crm_notifications';

    public const TYPE_DISCOUNT_APPROVED = 'discount_approved';

    public const TYPE_DISCOUNT_REVISED = 'discount_revised';

    public const TYPE_DISCOUNT_REJECTED = 'discount_rejected';

    public const TYPE_DISCOUNT_REVERTED = 'discount_reverted';

    public const TYPE_DISCOUNT_REQUESTED = 'discount_requested';

    public const TYPE_MARGIN_REQUESTED = 'margin_requested';

    public const TYPE_MARGIN_APPROVED = 'margin_approved';

    public const TYPE_MARGIN_REJECTED = 'margin_rejected';

    public const TYPE_ACTIVITY_DUE = 'activity_due';

    public const TYPE_ACTIVITY_ASSIGNED = 'activity_assigned';

    public const TYPE_EVENT_APPROVAL_REQUESTED = 'event_approval_requested';

    public const TYPE_EVENT_APPROVED = 'event_approved';

    public const TYPE_EVENT_REJECTED = 'event_rejected';

    public const TYPE_OPPORTUNITY_DEADLINE = 'opportunity_deadline';

    public const TYPE_SALES_ORDER_CREATED = 'sales_order_created';

    public const TYPE_SALES_ORDER_UPDATED = 'sales_order_updated';

    public const TYPE_SALES_ORDER_CANCEL_REQUESTED = 'sales_order_cancel_requested';

    public const TYPE_SALES_ORDER_CANCEL_APPROVED = 'sales_order_cancel_approved';

    public const TYPE_SALES_ORDER_CANCEL_REJECTED = 'sales_order_cancel_rejected';

    public const TYPE_PURCHASE_ORDER_APPROVAL_REQUESTED = 'purchase_order_approval_requested';

    public const TYPE_PURCHASE_ORDER_APPROVED = 'purchase_order_approved';

    public const TYPE_PURCHASE_ORDER_REJECTED = 'purchase_order_rejected';

    public const TYPE_OPPORTUNITY_ASSIGNED = 'opportunity_assigned';

    public const TYPE_CUSTOMER_INDUSTRY_UPDATE = 'customer_industry_update';

    public const TYPE_CUSTOMER_CREATED = 'customer_created';

    public const TYPE_ENTERTAINMENT_APPROVAL_REQUESTED = 'entertainment_approval_requested';

    public const TYPE_TOP_APPROVAL_REQUESTED = 'top_approval_requested';

    public const TYPE_TOP_APPROVED = 'top_approved';

    public const TYPE_TOP_REJECTED = 'top_rejected';

    public const TYPE_GENERAL = 'general';

    protected $fillable = [
        'user_id', 'type', 'title', 'body', 'link', 'unique_key',
        'data', 'show_popup', 'read_at',
    ];

    protected $casts = [
        'data' => 'array',
        'show_popup' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    /**
     * Tipe notifikasi yang butuh aksi bisnis — tidak boleh ditandai dibaca hanya karena dibuka/ditutup.
     *
     * @return list<string>
     */
    public static function actionTypes(): array
    {
        return [
            self::TYPE_DISCOUNT_REQUESTED,
            self::TYPE_MARGIN_REQUESTED,
            self::TYPE_ACTIVITY_DUE,
            self::TYPE_EVENT_APPROVAL_REQUESTED,
            self::TYPE_OPPORTUNITY_DEADLINE,
            self::TYPE_SALES_ORDER_CREATED,
            self::TYPE_SALES_ORDER_CANCEL_REQUESTED,
            self::TYPE_PURCHASE_ORDER_APPROVAL_REQUESTED,
            self::TYPE_CUSTOMER_INDUSTRY_UPDATE,
            self::TYPE_ENTERTAINMENT_APPROVAL_REQUESTED,
            self::TYPE_TOP_APPROVAL_REQUESTED,
        ];
    }

    /**
     * Notifikasi yang butuh aksi bisnis — tidak boleh ditandai dibaca hanya karena dibuka/ditutup.
     */
    public function requiresAction(): bool
    {
        return in_array($this->type, self::actionTypes(), true);
    }

    public function markAsRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill([
                'read_at' => now(),
                'show_popup' => false,
            ])->save();
        }
    }

    public function icon(): string
    {
        return match ($this->type) {
            self::TYPE_DISCOUNT_APPROVED, self::TYPE_DISCOUNT_REVISED, self::TYPE_DISCOUNT_REJECTED,
            self::TYPE_DISCOUNT_REVERTED, self::TYPE_DISCOUNT_REQUESTED => 'bi-percent',
            self::TYPE_MARGIN_REQUESTED, self::TYPE_MARGIN_APPROVED, self::TYPE_MARGIN_REJECTED => 'bi-graph-up-arrow',
            self::TYPE_ACTIVITY_DUE, self::TYPE_ACTIVITY_ASSIGNED => 'bi-calendar-event',
            self::TYPE_EVENT_APPROVAL_REQUESTED, self::TYPE_EVENT_APPROVED, self::TYPE_EVENT_REJECTED => 'bi-calendar-event',
            self::TYPE_OPPORTUNITY_DEADLINE => 'bi-briefcase',
            self::TYPE_SALES_ORDER_CREATED, self::TYPE_SALES_ORDER_UPDATED => 'bi-receipt',
            self::TYPE_SALES_ORDER_CANCEL_REQUESTED, self::TYPE_SALES_ORDER_CANCEL_APPROVED, self::TYPE_SALES_ORDER_CANCEL_REJECTED => 'bi-x-octagon',
            self::TYPE_PURCHASE_ORDER_APPROVAL_REQUESTED, self::TYPE_PURCHASE_ORDER_APPROVED, self::TYPE_PURCHASE_ORDER_REJECTED => 'bi-cart-check',
            self::TYPE_OPPORTUNITY_ASSIGNED => 'bi-person-check',
            self::TYPE_CUSTOMER_INDUSTRY_UPDATE => 'bi-buildings',
            self::TYPE_CUSTOMER_CREATED => 'bi-person-plus',
            self::TYPE_ENTERTAINMENT_APPROVAL_REQUESTED => 'bi-cup-hot',
            self::TYPE_TOP_APPROVAL_REQUESTED, self::TYPE_TOP_APPROVED, self::TYPE_TOP_REJECTED => 'bi-calendar2-check',
            default => 'bi-bell',
        };
    }

    public function colorClass(): string
    {
        return match ($this->type) {
            self::TYPE_DISCOUNT_APPROVED => 'bg-green-50 text-green-600',
            self::TYPE_DISCOUNT_REVISED => 'bg-amber-50 text-amber-600',
            self::TYPE_DISCOUNT_REJECTED => 'bg-red-50 text-red-600',
            self::TYPE_DISCOUNT_REVERTED => 'bg-slate-100 text-slate-600',
            self::TYPE_DISCOUNT_REQUESTED => 'bg-rose-50 text-rose-600',
            self::TYPE_MARGIN_APPROVED => 'bg-green-50 text-green-600',
            self::TYPE_MARGIN_REJECTED => 'bg-red-50 text-red-600',
            self::TYPE_MARGIN_REQUESTED => 'bg-amber-50 text-amber-600',
            self::TYPE_ACTIVITY_DUE => 'bg-blue-50 text-blue-600',
            self::TYPE_ACTIVITY_ASSIGNED => 'bg-indigo-50 text-indigo-600',
            self::TYPE_EVENT_APPROVED => 'bg-green-50 text-green-600',
            self::TYPE_EVENT_REJECTED => 'bg-red-50 text-red-600',
            self::TYPE_EVENT_APPROVAL_REQUESTED => 'bg-amber-50 text-amber-600',
            self::TYPE_OPPORTUNITY_DEADLINE => 'bg-rose-50 text-rose-600',
            self::TYPE_SALES_ORDER_CREATED => 'bg-indigo-50 text-indigo-600',
            self::TYPE_SALES_ORDER_UPDATED => 'bg-blue-50 text-blue-600',
            self::TYPE_SALES_ORDER_CANCEL_REQUESTED => 'bg-rose-50 text-rose-600',
            self::TYPE_SALES_ORDER_CANCEL_APPROVED => 'bg-red-50 text-red-600',
            self::TYPE_SALES_ORDER_CANCEL_REJECTED => 'bg-amber-50 text-amber-600',
            self::TYPE_PURCHASE_ORDER_APPROVAL_REQUESTED => 'bg-amber-50 text-amber-600',
            self::TYPE_PURCHASE_ORDER_APPROVED => 'bg-green-50 text-green-600',
            self::TYPE_PURCHASE_ORDER_REJECTED => 'bg-red-50 text-red-600',
            self::TYPE_OPPORTUNITY_ASSIGNED => 'bg-brand-50 text-brand-600',
            self::TYPE_CUSTOMER_INDUSTRY_UPDATE => 'bg-amber-50 text-amber-600',
            self::TYPE_CUSTOMER_CREATED => 'bg-teal-50 text-teal-600',
            self::TYPE_ENTERTAINMENT_APPROVAL_REQUESTED => 'bg-amber-50 text-amber-600',
            self::TYPE_TOP_APPROVAL_REQUESTED => 'bg-amber-50 text-amber-600',
            self::TYPE_TOP_APPROVED => 'bg-green-50 text-green-600',
            self::TYPE_TOP_REJECTED => 'bg-red-50 text-red-600',
            default => 'bg-slate-100 text-slate-600',
        };
    }
}
