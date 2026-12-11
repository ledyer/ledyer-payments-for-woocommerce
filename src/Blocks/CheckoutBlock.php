<?php
/**
 * Class CheckoutBlock.
 *
 * Integrates Ledyer Payments with the WooCommerce Checkout block.
 */

namespace Krokedil\Ledyer\Payments\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Krokedil\Ledyer\Payments\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CheckoutBlock.
 */
class CheckoutBlock extends AbstractPaymentMethodType {

	const SCRIPT_HANDLE = 'ledyer-payments-checkout-block';

	/**
	 * The payment method name. Must match the gateway ID.
	 *
	 * @var string
	 */
	protected $name = 'ledyer_payments';

	/**
	 * Initialize the payment method type.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_ledyer_payments_settings', array() );
	}

	/**
	 * The minimum WooCommerce version for the checkout block integration. It uses the @woocommerce/blocks-components package, which was added in WooCommerce 8.5 (Blocks 11.6). The shortcode checkout is not affected.
	 */
	const MIN_WC_VERSION = '8.5.0';

	/**
	 * Whether the WooCommerce version supports the checkout block integration.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, self::MIN_WC_VERSION, '>=' );
	}

	/**
	 * Whether the payment method is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return self::is_supported() && wc_string_to_bool( $this->get_setting( 'enabled', 'no' ) );
	}

	/**
	 * Register the block script, enqueue its stylesheet, and return the script handle.
	 *
	 * The Ledyer SDK is not a dependency, since WooCommerce loads this script on the cart block and in the block editor too. It is enqueued on the checkout block page only (see Assets::enqueue_scripts()).
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {
		$asset_path = LEDYER_PAYMENTS_PLUGIN_PATH . '/blocks/build/checkout.asset.php';
		if ( ! file_exists( $asset_path ) ) {
			return array();
		}

		$asset = require $asset_path;

		wp_register_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'blocks/build/checkout.js', LEDYER_PAYMENTS_MAIN_FILE ),
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// WooCommerce also calls this on the cart page, where the payment method is not shown.
		if ( ! is_cart() ) {
			wp_enqueue_style(
				self::SCRIPT_HANDLE,
				plugins_url( 'src/assets/css/checkout-block.css', LEDYER_PAYMENTS_MAIN_FILE ),
				array(),
				LEDYER_PAYMENTS_VERSION
			);
		}

		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * The data passed to the block script, available through `getSetting( 'ledyer_payments_data' )`.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$gateway = WC()->payment_gateways() ? ( WC()->payment_gateways()->payment_gateways()[ $this->name ] ?? null ) : null;

		// The Ledyer session is not created here, since this data is also output on the cart block and in the editor. It is created (or updated) in Gateway::process_payment() when the order is placed.
		return array(
			'title'          => $this->get_setting( 'title', __( 'Ledyer Payments', 'ledyer-payments-for-woocommerce' ) ),
			'description'    => $this->get_setting( 'redirect_description', '' ),
			'iconUrl'        => plugins_url( 'src/assets/img/ledyer-darkgray.svg', LEDYER_PAYMENTS_MAIN_FILE ),
			'features'       => $gateway ? array_values( $gateway->supports ) : array( 'products' ),
			'logToFile'      => array(
				'url'   => \WC_AJAX::get_endpoint( 'ledyer_payments_wc_log_js' ),
				'nonce' => wp_create_nonce( 'ledyer_payments_wc_log_js' ),
			),
			'createOrder'    => array(
				'url' => \WC_AJAX::get_endpoint( 'ledyer_payments_create_order' ),
			),
			'pending'        => array(
				'url' => \WC_AJAX::get_endpoint( 'ledyer_payments_pending_payment' ),
			),
			'canMakePayment' => array(
				'url'   => \WC_AJAX::get_endpoint( 'ledyer_payments_can_make_payment' ),
				'nonce' => wp_create_nonce( 'ledyer_payments_can_make_payment' ),
			),
			'i18n'           => array(
				'companyNumber'        => __( 'Company number', 'ledyer-payments-for-woocommerce' ),
				'reference1'           => __( 'Customer reference 1 (optional)', 'ledyer-payments-for-woocommerce' ),
				'reference1Help'       => __( 'For example, reference code or cost center', 'ledyer-payments-for-woocommerce' ),
				'reference2'           => __( 'Customer reference 2 (optional)', 'ledyer-payments-for-woocommerce' ),
				'reference2Help'       => __( 'For example, purchase order number', 'ledyer-payments-for-woocommerce' ),
				'companyNumberMissing' => __( 'Please enter your company number.', 'ledyer-payments-for-woocommerce' ),
				'placeOrder'           => __( 'Pay with Ledyer', 'ledyer-payments-for-woocommerce' ),
				'notAuthorized'        => __( 'The payment was not completed. Please try again or choose another payment method.', 'ledyer-payments-for-woocommerce' ),
				'genericError'         => __( 'Something went wrong. Please try again or contact the store.', 'ledyer-payments-for-woocommerce' ),
			),
		);
	}
}
