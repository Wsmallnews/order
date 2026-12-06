<?php

namespace Wsmallnews\Order;

use Carbon\Carbon;
use Wsmallnews\Order\Models\Order as OrderModel;
use Wsmallnews\Order\Models\OrderAction as OrderActionModel;
use Wsmallnews\Pay\Data\RefundApplied;

class OrderOperate
{
    /**
     * 订单信息
     *
     * @var OrderModel
     */
    protected $order = null;

    // /**
    //  * 当前关系
    //  *
    //  * @var string
    //  */
    // protected $current_relate = null;

    // /**
    //  * 订单关联项 (products items 等)
    //  *
    //  * @var null|\think\Collection
    //  */
    // protected $relates = null;

    public function __construct(OrderModel $order)
    {
        $this->order = $order;
    }

    /**
     * 订单创建成功
     *
     * @return Order
     */
    public function created()
    {
        // if (!$this->orderManager->isPaid()) {
        //     // 订单未支付成功，添加订单自动关闭队列
        //     $close_minue = estore_setting('estore_order.auto_close');
        //     $close_minue = $close_minue > 0 ? $close_minue : 0;

        //     if ($close_minue) {
        //         // 更新订单，将过期时间存入订单，前台展示支付倒计时
        //         $order_ext['expired_time'] = time() + ($close_minue * 60);

        //         \think\Queue::later(($close_minue * 60), '\addons\estore\package\order\job\OrderAutoOper@autoClose', ['order' => $this->order], 'estore');
        //     } else {
        //         $order_ext['expired_time'] = 0;
        //     }

        //     $this->order->ext = array_merge($this->order->ext, $order_ext);      // 关闭时间
        //     $this->order->save();
        // }

        // return $this->order;
    }

    /**
     * 订单已支付：剩余应付清零，订单与明细流转支付状态
     *
     * 由 Order::acceptPayment() 在支付结算事务内调用（订单行已加锁），重复调用直接返回。
     */
    public function checkAndPaid(): OrderModel
    {
        if ($this->order->isPaid()) {
            return $this->order;
        }

        // 剩余应支付金额（金额赋值走 Money 对象，防 cast 标量按元解析错账）
        $this->order->remain_pay_fee = sn_money()->fromMinor(0, $this->order->getPayCurrency());
        $this->order->paid_at = Carbon::now();
        $this->order->pay_status = Enums\Order\PayStatus::Paid;
        $this->order->status = Enums\Order\Status::Paid;
        $this->order->save();

        // 更新关联表的支付状态
        $this->order->orderItems->each(function ($item) {
            $item->pay_status = Enums\Item\PayStatus::Paid;
            $item->save();
        });

        // 添加 action 记录，订单支付只需要记录一条 action 即可
        OrderActionModel::add(order: $this->order, message: '用户支付成功');

        // @sn todo 支付成功后续使用异步队列处理
        // \think\Queue::push('\addons\estore\package\order\job\OrderPaid@paid', ['order' => $this->order], 'estore-high');

        return $this->order;
    }

    /**
     * 退款成功：按订单全部已收款的退款进度判定部分/全额，联动订单与明细退款状态
     *
     * 由 Order::acceptRefund() 在退款结算事务内调用；$refundState 的金额是订单维度的累计。
     */
    public function refunded(RefundApplied $refundState): OrderModel
    {
        $isFullRefund = $refundState->isFullyRefunded();

        $this->order->refund_status = $isFullRefund
            ? Enums\Order\RefundStatus::Refunded
            : Enums\Order\RefundStatus::Hasrefund;
        $this->order->save();

        if ($isFullRefund) {
            // 全额退款：明细同步退款状态；部分退款不动明细
            $this->order->orderItems->each(function ($item) {
                $item->refund_status = Enums\Item\RefundStatus::Refunded;
                $item->save();
            });
        }

        OrderActionModel::add(
            order: $this->order,
            message: $isFullRefund ? '订单全额退款' : '订单部分退款',
        );

        return $this->order;
    }
}
