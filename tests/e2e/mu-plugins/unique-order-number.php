<?php
/**
 * Plugin Name: Ledyer E2E, unique order numbers
 * Description: Every test starts from the same database, so order ids repeat from run to run. The order number is the reference Ledyer gets, and part of the order key keeps each purchase apart in the Ledyer portal.
 */

defined('ABSPATH') || exit;

add_filter(
    'woocommerce_order_number',
    static fn ($number, $order) => $number . '-' . substr((string) $order->get_order_key(), -6),
    10,
    2
);
