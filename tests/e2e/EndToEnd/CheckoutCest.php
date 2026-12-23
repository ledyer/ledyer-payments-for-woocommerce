<?php

declare(strict_types=1);

namespace Tests\EndToEnd;

use Codeception\Example;
use Tests\Support\Data\TestProducts;
use Tests\Support\EndToEndTester;

/** Buying with Ledyer's invoice in the shortcode checkout. */
class CheckoutCest
{
    /**
     * @dataProvider provide_purchases
     */
    public function can_purchase(EndToEndTester $I, Example $case): void
    {
        $I->havePricesIncludingTax($case['prices_include_tax']);
        $I->haveCartWith($case['cart']);

        $I->amOnCheckoutPageWithLedyer();
        $I->fillCheckoutForm();
        $I->clickPlaceOrder();
        $I->completePurchaseInLedyer();

        $orderId = $I->grabOrderIdFromThankYouPage();
        $I->seeLedyerOrderWithTotal($orderId, $case['total']);
        $I->seePaymentAcceptedByLedyer($orderId);
    }

    public function needs_a_company_number(EndToEndTester $I): void
    {
        $I->haveCartWith([ TestProducts::SIMPLE_25 ]);

        $I->amOnCheckoutPageWithLedyer();
        $I->fillCheckoutForm('');
        $I->clickPlaceOrder();

        $I->waitForText('Please enter a company number.', 10, '#ledyer_payments-error-notice');
        $I->dontSeeInDatabase($I->grabPrefixedTableNameFor('wc_orders'), [ 'type' => 'shop_order' ]);
    }

    protected function provide_purchases(): array
    {
        return [
            'prices include VAT'    => [
                'prices_include_tax' => true,
                'cart'               => [ TestProducts::SIMPLE_25 ],
                'total'              => '99.99',
            ],
            'VAT added at checkout' => [
                'prices_include_tax' => false,
                'cart'               => [ TestProducts::SIMPLE_25 ],
                'total'              => '124.99',
            ],
            'four VAT rates'        => [
                'prices_include_tax' => false,
                'cart'               => [ TestProducts::SIMPLE_25, TestProducts::SIMPLE_12, TestProducts::SIMPLE_06, TestProducts::SIMPLE_00 ],
                'total'              => '401.94',
            ],
        ];
    }
}
