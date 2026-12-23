<?php
/**
 * Sets up the store the tests start from: a Swedish shortcode checkout with Ledyer Payments
 * in test mode. Exported to Support/Data/dump.sql, which is restored before every test.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$env = Dotenv\Dotenv::createArrayBacked($root)->load();

$_SERVER['HTTP_HOST']   = (string) preg_replace('#^https?://#', '', $env['WORDPRESS_URL']);
$_SERVER['REQUEST_URI'] = '/';
define('DISABLE_WP_CRON', true);

require $root . '/_wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

foreach ([ 'woocommerce/woocommerce.php', 'ledyer-payments-for-woocommerce/ledyer-payments-for-woocommerce.php' ] as $plugin) {
    $result = activate_plugin($plugin);
    if (is_wp_error($result)) {
        fwrite(STDERR, "Could not activate {$plugin}: {$result->get_error_message()}\n");
        exit(1);
    }
}
switch_theme('storefront');

$options = [
    'permalink_structure'                => '/%postname%/',
    'woocommerce_default_country'        => 'SE',
    'woocommerce_currency'               => 'SEK',
    'woocommerce_calc_taxes'             => 'yes',
    // A new store is hidden behind "coming soon" until launched.
    'woocommerce_coming_soon'            => 'no',
    // Ledyer is B2B, so the checkout has to ask for the company name.
    'woocommerce_checkout_company_field' => 'optional',
];
foreach ($options as $name => $value) {
    update_option($name, $value);
}

// A fresh install uses the checkout block; these tests cover the shortcode checkout.
WC_Install::create_pages();
wp_update_post([ 'ID' => wc_get_page_id('checkout'), 'post_content' => '[woocommerce_checkout]' ]);

$settings = [];
foreach (Krokedil\Ledyer\Payments\Settings::setting_fields() as $key => $field) {
    if ('title' !== $field['type']) {
        $settings[$key] = $field['default'] ?? '';
    }
}
update_option(
    'woocommerce_ledyer_payments_settings',
    array_merge(
        $settings,
        [
            'enabled'       => 'yes',
            'test_mode'     => 'yes',
            'client_id'     => $env['LEDYER_TEST_CLIENT_ID'],
            'client_secret' => $env['LEDYER_TEST_CLIENT_SECRET'],
            'store_id'      => $env['LEDYER_TEST_STORE_ID'] ?? '',
        ]
    )
);

// WooCommerce creates the order tables in a deferred job, which would miss the export.
wc_get_container()->get(Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class)->create_database_tables();
update_option('woocommerce_custom_orders_table_enabled', 'yes');

flush_rewrite_rules();

echo "The store is seeded.\n";
