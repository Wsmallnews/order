<?php

namespace Wsmallnews\Order\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;
use Wsmallnews\Order\Enums;
use Wsmallnews\Order\OrderOperate;
use Wsmallnews\Pay\Contracts\Payable;
use Wsmallnews\Pay\Data\PaymentApplied;
use Wsmallnews\Pay\Data\RefundApplied;
use Wsmallnews\Pay\Enums\PayableStatus;
use Wsmallnews\Pay\Models\Concerns\HasPayments;
use Wsmallnews\Pay\Models\PayRecord;
use Wsmallnews\Pay\Models\Refund;
use Wsmallnews\Support\Casts\MoneyCast;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;

/** An order: what the buyer ordered, and the document pay collects money for. */
class Order extends SupportModel implements Payable
{
    use HasPayments;
    use SoftDeletes;

    protected $table = 'sn_orders';

    protected $casts = [
        // json
        'original_amount_fields' => 'array',
        'amount_fields' => 'array',
        'discount_fields' => 'array',
        'fields_infos' => 'array',
        'options' => 'array',

        // 金额（币种读行内 currency 列，空回落站点默认）
        'relate_original_amount' => MoneyCast::class . ':currency',
        'relate_amount' => MoneyCast::class . ':currency',
        'order_amount' => MoneyCast::class . ':currency',
        'score_amount' => MoneyCast::class,
        'discount_amount' => MoneyCast::class . ':currency',
        'pay_fee' => MoneyCast::class . ':currency',
        'original_pay_fee' => MoneyCast::class . ':currency',
        'remain_pay_fee' => MoneyCast::class . ':currency',

        // Enum
        'status' => Enums\Order\Status::class,
        'pay_status' => Enums\Order\PayStatus::class,
        'refund_status' => Enums\Order\RefundStatus::class,
        'delivery_status' => Enums\Order\DeliveryStatus::class,

        'paid_at' => 'timestamp',
    ];

    /**
     * 记录操作日志时，将下面字段计入 json 中
     *
     * @param  self  $order
     */
    public function getStatusFields($order): array
    {
        return [
            'pay_status' => $order->pay_status,
            'delivery_status' => $order->delivery_status,
            'refund_status' => $order->refund_status,
        ];
    }

    public function getPayableNo(): string
    {
        return (string) $this->order_sn;
    }

    public function getPayableTitle(): string
    {
        return (string) __('sn-order::order.payable.title', ['sn' => $this->order_sn]);
    }

    public function getPayableAmount(): Money
    {
        return $this->pay_fee;
    }

    public function getPayableExpiredAt(): ?CarbonImmutable
    {
        return null;
    }

    /** A closed order takes no money whatever its pay status says; every paid order takes none. */
    public function getPayableStatus(): PayableStatus
    {
        return match (true) {
            $this->status === Enums\Order\Status::Closed => PayableStatus::Closed,
            $this->pay_status === Enums\Order\PayStatus::Unpaid => PayableStatus::Pending,
            default => PayableStatus::Paid,
        };
    }

    /** pay already summed the accepted payments while this row was locked, so the remainder is a subtraction. */
    public function acceptPayment(PayRecord $record, PaymentApplied $payment): void
    {
        $this->remain_pay_fee = $this->pay_fee->subtract($payment->received);
        $this->save();

        if ($payment->fulfilled && ! $this->isPaid()) {
            (new OrderOperate($this))->checkAndPaid();
        }
    }

    /** Money stranded on this order never entered it, so its return changes nothing here. */
    public function acceptRefund(Refund $refund, RefundApplied $refundState): void
    {
        if (! $refundState->stranded) {
            (new OrderOperate($this))->refunded($refundState);
        }
    }

    /**
     * 是否已支付（含已退款订单）
     */
    public function isPaid(): bool
    {
        return $this->pay_status === Enums\Order\PayStatus::Paid;
    }

    /**
     * 交易币种（ISO 4217，创建订单时快照；空值回落站点默认币种）
     */
    public function getPayCurrency(): string
    {
        return $this->currency ?: sn_money()->defaultCurrency();
    }

    /**
     * buyer 购买人信息
     */
    public function buyer(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * items
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * 收货地址快照（1:1，下单时从地址簿复制，独立演化）
     */
    public function address(): HasOne
    {
        return $this->hasOne(OrderAddress::class, 'order_id');
    }

    /**
     * 租户
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
