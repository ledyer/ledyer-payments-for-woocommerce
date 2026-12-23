# End-to-end tests

Real purchases through the shortcode checkout and Ledyer's popup, against Ledyer's sandbox.
Built on wp-browser, like the Qliro plugin's suite. Each run gets its own WordPress, WooCommerce
and MySQL, so your development site is never touched.

## Setup

You need PHP 8.2+, Composer and Chrome. From the plugin's root folder:

```bash
composer install       # the plugin's own dependencies, which it does not load without
cd tests/e2e
composer install
cp .env.example .env   # then fill in the Ledyer sandbox client ID and secret
```

## Running

```bash
composer test:e2e                                               # everything
vendor/bin/codecept run EndToEnd CheckoutCest:can_purchase      # one test, after a full run
composer test:stop                                              # stop MySQL, PHP and ChromeDriver
```

The first run downloads WordPress and MySQL. The servers keep running afterwards. A failed
test leaves a screenshot and the page's HTML in `_output/`. The plugin's own log is in
`_wordpress/wp-content/uploads/wc-logs/`.

## What is covered

`EndToEnd/CheckoutCest.php`:

- A purchase with prices including VAT, with VAT added at checkout, and with four VAT rates.
  Each checks the order total, then asks Ledyer's API for the payment status and checks that
  the WooCommerce order status fits it.
- Placing an order without a company number is stopped, and no order is created.

Not covered: the BankID step, the checkout block, payments awaiting a signatory, and Ledyer's callbacks, which
cannot reach a local site. The order is confirmed on the thank you page instead.

## Good to know

- The buyer is in `Support/Traits/CanDriveCheckout.php`. Ledyer's sandbox has to approve the company.
- The plugin asks Ledyer for security level 200, where the popup wants a real BankID.
  `mu-plugins/security-level.php` lowers it to 100 in the test store only.
- An order may stay on hold although Ledyer says `paymentConfirmed`: Ledyer confirms just after
  the thank you page has asked, and the callback that would update the order cannot arrive.
- `test:setup` starts the servers with `dev:start`. When `codecept run` starts the PHP server itself,
  nothing reads the server's log output, and page loads hang once that buffer is full.
- The tests expect the sandbox merchant to offer an invoice as its only payment category.
- This folder has its own `composer.json`, since the test tools need PHP 8.2 and the plugin pins 7.4.
