<?php

declare(strict_types=1);

namespace Tests\Support\Traits;

use Codeception\Exception\ElementNotFound;
use Facebook\WebDriver\Exception\WebDriverException;
use PHPUnit\Framework\Assert;

/** A purchase through the shortcode checkout and Ledyer's popup. */
trait CanDriveCheckout
{
    /** A company and buyer that Ledyer's sandbox approves. */
    private array $buyer = [
        'billing_first_name' => 'Bodil',
        'billing_last_name'  => 'Andersson',
        'billing_company'    => 'Alfons kritor AB',
        'billing_address_1'  => 'Sveavägen 49',
        'billing_postcode'   => '11359',
        'billing_city'       => 'Stockholm',
        'billing_phone'      => '0700000000',
        'billing_email'      => 'bodil.andersson@alfonskritor.com',
    ];

    private string $companyNumber = '556158-7634';

    /** Opens the checkout with Ledyer's invoice selected, which takes a session created in Ledyer. */
    public function amOnCheckoutPageWithLedyer(): void
    {
        $this->amOnPage('/checkout/');
        $this->waitForElement('input[name=payment_method][value^=ledyer_payments]', 30);
        $this->waitForCheckoutToSettle();

        // Clicked with JS, since WooCommerce hides the radio when there is only one method.
        $methods = $this->executeJS(
            <<<'JS'
            const radios = [...document.querySelectorAll('input[name=payment_method][value^=ledyer_payments]')];
            const label = radio => (document.querySelector(`label[for="${radio.id}"]`)?.innerText ?? '').trim();
            const invoice = radios.find(radio => /faktura|invoice/i.test(radio.value + label(radio)));
            invoice?.click();
            return invoice ? '' : radios.map(radio => `${radio.value} (${label(radio)})`).join(', ');
            JS
        );
        Assert::assertSame('', $methods, "Ledyer offers no invoice. It offers: {$methods}");
    }

    /** Fills the billing form. An empty company number leaves that field empty. */
    public function fillCheckoutForm(?string $companyNumber = null): void
    {
        foreach ($this->buyer as $field => $value) {
            $this->fillField("#{$field}", $value);
        }

        // The address updates the checkout, which renders the payment fields anew.
        // WooCommerce starts the update from a timer, so wait for its own event first.
        $this->executeJS(
            <<<'JS'
            window.e2eCheckoutUpdated = false;
            jQuery(document.body)
                .one('updated_checkout', () => { window.e2eCheckoutUpdated = true; })
                .trigger('update_checkout');
            JS
        );
        $this->waitForJS('return window.e2eCheckoutUpdated === true;', 30);
        $this->waitForCheckoutToSettle();
        $this->fillField('#billing_company_number', $companyNumber ?? $this->companyNumber);
    }

    public function clickPlaceOrder(): void
    {
        $this->waitForCheckoutToSettle();
        $this->scrollTo('#place_order', 0, -200);
        $this->click('#place_order');
    }

    /**
     * Presses Ledyer's own buttons ("Fortsätt", then "Slutför köp") until the browser is on
     * the thank you page.
     */
    public function completePurchaseInLedyer(int $timeout = 90): void
    {
        $deadline = microtime(true) + $timeout;
        $pressed  = [];
        $screen   = [ 'pressed' => null, 'text' => 'Ledyer\'s popup never opened.' ];

        while (microtime(true) < $deadline) {
            try {
                $this->switchToIFrame();
                if (str_contains((string) $this->executeJS('return location.pathname;'), 'order-received')) {
                    return;
                }

                $this->switchToIFrame('iframe[id^="ledyer-payments-"]');
                $last   = $pressed === [] ? [ 'label' => '', 'at' => 0.0 ] : end($pressed);
                $screen = $this->pressLedyerButton(microtime(true) - $last['at'] < 5 ? $last['label'] : '');
                if ($screen['pressed'] !== null) {
                    $pressed[] = [ 'label' => $screen['pressed'], 'at' => microtime(true) ];
                }
            } catch (WebDriverException | ElementNotFound $e) {
                // The popup is not open yet, or is closing on its way to the thank you page.
            }

            usleep(300_000);
        }

        $this->switchToIFrame();
        Assert::fail(
            sprintf(
                "The purchase did not reach the thank you page within %ds.\nPressed: %s\nLedyer's last screen: %s\nCheckout notices: %s",
                $timeout,
                implode(' > ', array_column($pressed, 'label')) ?: 'nothing',
                $screen['text'],
                (string) $this->executeJS("return [...document.querySelectorAll('.woocommerce-error')].map(e => e.innerText).join(' ');")
            )
        );
    }

    /**
     * Presses the button that moves the purchase on, except the one just pressed, which
     * Ledyer may still be working on.
     *
     * @return array{pressed: ?string, text: string}
     */
    private function pressLedyerButton(string $justPressed): array
    {
        return $this->executeJS(
            <<<'JS'
            const onward = /^(fortsätt|slutför köp|continue|complete purchase)$/i;
            const label = button => button.innerText.replace(/\s+/g, ' ').trim();
            const button = [...document.querySelectorAll('button')].find(
                b => b.offsetParent && !b.disabled && onward.test(label(b)) && label(b) !== arguments[0]
            );
            const text = document.body.innerText.replace(/\s+/g, ' ').slice(0, 600);
            const pressed = button ? label(button) : null;
            button?.click();
            return { pressed, text };
            JS,
            [ $justPressed ]
        );
    }

    /** Waits out WooCommerce's order review update, which covers the form while it runs. */
    private function waitForCheckoutToSettle(): void
    {
        $this->waitForJS("return jQuery.active === 0 && document.querySelectorAll('.blockUI').length === 0;", 30);
    }
}
