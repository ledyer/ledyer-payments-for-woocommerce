<?php

namespace Tests\Support\Data;

/** The products the tests buy. Each one's tax class is its VAT rate, created along with it. */
class TestProducts
{
    public const SIMPLE_25 = 'simple-25';
    public const SIMPLE_12 = 'simple-12';
    public const SIMPLE_06 = 'simple-06';
    public const SIMPLE_00 = 'simple-00';

    public const PRODUCTS = [
        self::SIMPLE_25 => [ 'name' => 'Simple 25%', 'price' => '99.99', 'vat' => '25' ],
        self::SIMPLE_12 => [ 'name' => 'Simple 12%', 'price' => '158.39', 'vat' => '12' ],
        self::SIMPLE_06 => [ 'name' => 'Simple 6%', 'price' => '84.49', 'vat' => '6' ],
        self::SIMPLE_00 => [ 'name' => 'Simple 0%', 'price' => '9.99', 'vat' => '0' ],
    ];
}
