<?php

declare(strict_types=1);

namespace Tests\Support\Traits;

use PHPUnit\Framework\Assert;
use Tests\Support\LedyerApi;

/** What a purchase left behind, in WooCommerce and in Ledyer. */
trait CanVerifyOrders
{
    /**
     * The WooCommerce statuses a new order can have, by Ledyer's payment status. Ledyer often
     * confirms just after the thank you page has asked, and then tells the store in a callback,
     * which cannot reach a local site. The order is still on hold then.
     */
    private array $orderStatuses = [
        'orderPending'     => [ 'wc-on-hold' ],
        'paymentPending'   => [ 'wc-on-hold' ],
        'paymentConfirmed' => [ 'wc-processing', 'wc-on-hold' ],
    ];

    public function grabOrderIdFromThankYouPage(): int
    {
        return (int) $this->grabFromCurrentUrl('~/order-received/(\d+)/~');
    }

    public function seeLedyerOrderWithTotal(int $orderId, string $total): void
    {
        Assert::assertSame('ledyer_payments', $this->grabOrderColumn($orderId, 'payment_method'));
        Assert::assertEqualsWithDelta((float) $total, (float) $this->grabOrderColumn($orderId, 'total_amount'), 0.001);
    }

    /** Checks the payment with Ledyer itself, and that WooCommerce agrees with the answer. */
    public function seePaymentAcceptedByLedyer(int $orderId): void
    {
        $ledyerOrderId = (string) $this->grabFromDatabase(
            $this->grabPrefixedTableNameFor('wc_orders_meta'),
            'meta_value',
            [ 'order_id' => $orderId, 'meta_key' => '_wc_ledyer_order_id' ]
        );
        Assert::assertNotSame('', $ledyerOrderId, "Order {$orderId} has no Ledyer order id.");

        $paymentStatus = LedyerApi::paymentStatus($ledyerOrderId);
        Assert::assertArrayHasKey($paymentStatus, $this->orderStatuses, "Ledyer says '{$paymentStatus}' about {$ledyerOrderId}.");
        Assert::assertContains(
            $this->grabOrderColumn($orderId, 'status'),
            $this->orderStatuses[$paymentStatus],
            "Ledyer says '{$paymentStatus}' about {$ledyerOrderId}."
        );
    }

    private function grabOrderColumn(int $orderId, string $column): string
    {
        return (string) $this->grabFromDatabase($this->grabPrefixedTableNameFor('wc_orders'), $column, [ 'id' => $orderId ]);
    }
}
