<?php
/**
 * Plugin Name: Ledyer E2E, security level
 * Description: Asks Ledyer for the lowest security level. At the plugin's own level (200) the popup wants a real BankID, which a test cannot give.
 */

defined('ABSPATH') || exit;

add_filter(
    'ledyer_payments_request_args',
    static function (array $body): array {
        if (isset($body['settings']['security']['level'])) {
            $body['settings']['security']['level'] = 100;
        }

        return $body;
    }
);
