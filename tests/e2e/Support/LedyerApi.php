<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Asks Ledyer's sandbox directly, so an order is not checked with the plugin's own requests. */
class LedyerApi
{
    /** Ledyer's payment status for an order, e.g. `paymentConfirmed`. */
    public static function paymentStatus(string $ledyerOrderId): string
    {
        $order = self::request(
            'https://api.sandbox.ledyer.com/v1/orders/' . rawurlencode($ledyerOrderId) . '/paymentstatus',
            self::authorization()
        );

        return (string) ($order['status'] ?? '');
    }

    /** Logs in with the credentials in .env. Throws when Ledyer refuses them. */
    public static function authorization(): string
    {
        $token = self::request(
            'https://auth.sandbox.ledyer.com/oauth/token',
            'Basic ' . base64_encode($_ENV['LEDYER_TEST_CLIENT_ID'] . ':' . $_ENV['LEDYER_TEST_CLIENT_SECRET']),
            'grant_type=client_credentials'
        );

        return "{$token['token_type']} {$token['access_token']}";
    }

    private static function request(string $url, string $authorization, ?string $form = null): array
    {
        $curl = curl_init($url);
        curl_setopt_array(
            $curl,
            [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_HTTPHEADER     => [ "Authorization: {$authorization}", 'Accept: application/json' ],
            ] + ($form === null ? [] : [ CURLOPT_POSTFIELDS => $form ])
        );
        $body   = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("Ledyer answered {$status} on {$url}: " . (string) $body);
        }

        return (array) json_decode((string) $body, true);
    }
}
