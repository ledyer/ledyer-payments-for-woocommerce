<?php

declare(strict_types=1);

namespace Tests\Support\Traits;

use Tests\Support\Data\TestProducts;

/** The store and the cart a test starts from. */
trait CanSetUpStore
{
    public function havePricesIncludingTax(bool $included): void
    {
        $this->haveOptionInDatabase('woocommerce_prices_include_tax', $included ? 'yes' : 'no');
    }

    /** Creates one of each product, with its VAT rate, and adds them to the cart. */
    public function haveCartWith(array $skus): void
    {
        foreach ($skus as $sku) {
            $product  = TestProducts::PRODUCTS[$sku];
            $taxClass = "vat-{$product['vat']}";

            $this->haveInDatabase($this->grabPrefixedTableNameFor('wc_tax_rate_classes'), [ 'name' => "VAT {$product['vat']}", 'slug' => $taxClass ]);
            $this->haveInDatabase(
                $this->grabPrefixedTableNameFor('woocommerce_tax_rates'),
                [
                    'tax_rate_country'  => '',
                    'tax_rate_state'    => '',
                    'tax_rate'          => $product['vat'],
                    'tax_rate_name'     => 'VAT',
                    'tax_rate_priority' => 1,
                    'tax_rate_compound' => 0,
                    'tax_rate_shipping' => 1,
                    'tax_rate_order'    => 0,
                    'tax_rate_class'    => $taxClass,
                ]
            );

            $productId = $this->havePostInDatabase(
                [
                    'post_title'  => $product['name'],
                    'post_type'   => 'product',
                    'post_status' => 'publish',
                    'meta_input'  => [
                        '_sku'           => $sku,
                        '_price'         => $product['price'],
                        '_regular_price' => $product['price'],
                        '_tax_class'     => $taxClass,
                        '_stock_status'  => 'instock',
                    ],
                ]
            );

            $this->amOnPage("/?add-to-cart={$productId}");
        }
    }
}
