<?php
/**
 * Plugin Name:       Nodwise Checkout Consent for WooCommerce
 * Plugin URI:        https://github.com/parth0180/checkout-consent-for-woocommerce
 * Description:       Require customers to review and sign a digital consent form before checkout. Capture signatures, enforce consent acceptance, customize consent templates, and manage customer consent records from a dedicated dashboard.
 * Version:           1.2.1
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Parth Odhvani
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nodwise-checkout-consent-for-woocommerce
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WCCA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCCA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WCCA_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'WCCA_VERSION', '1.2.1' );

// The plugin uses PHP 8 syntax in its implementation files. Check PHP before
// loading those files so older runtimes receive an actionable admin notice.
if ( PHP_VERSION_ID < 80000 ) {
    add_action( 'admin_notices', 'wcca_php_version_notice' );
    function wcca_php_version_notice(): void {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Nodwise Checkout Consent for WooCommerce requires PHP 8.0 or newer. Please upgrade PHP or contact your hosting provider.', 'nodwise-checkout-consent-for-woocommerce' ) . '</p></div>';
        }
    }
    return;
}

// Load classes only after the runtime check above.
require_once WCCA_PLUGIN_DIR . 'includes/class-database.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-pdf-generator.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-admin.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-order-page.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-ajax-handler.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-wcca-checkout-validation.php';
require_once WCCA_PLUGIN_DIR . 'includes/class-export-import.php';

// Activation creates only local database tables and deliberately emits no output.
register_activation_hook( __FILE__, array( 'WCCA_Database', 'create_tables' ) );

// Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

// Initialise plugin after WooCommerce is confirmed loaded. Keep activation
// independent of WooCommerce so missing dependencies never cause a fatal error.
add_action( 'plugins_loaded', static function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', 'wcca_woocommerce_missing_notice' );
        return;
    }
    WCCA_Admin::init();
    WCCA_Order_Page::init();
    WCCA_Ajax_Handler::init();
    WCCA_Checkout_Validation::init();
    WCCA_Export_Import::init();
} );

function wcca_woocommerce_missing_notice(): void {
    if ( current_user_can( 'activate_plugins' ) ) {
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Nodwise Checkout Consent for WooCommerce requires WooCommerce to be installed and active. Please install and activate WooCommerce to use this plugin.', 'nodwise-checkout-consent-for-woocommerce' ) . '</p></div>';
    }
}

/**
 * Show a "Download Signed Consent PDF" button on the WooCommerce order-received
 * (thank-you) page immediately after the customer signs.
 * Appears only when a PDF has been generated for the order.
 */
add_action( 'woocommerce_thankyou', 'wcca_thankyou_pdf_download_button', 20 );

function wcca_thankyou_pdf_download_button( int $order_id ): void {
    if ( ! $order_id ) {
        return;
    }

    $sig = WCCA_Database::get_by_order( $order_id );

    if ( ! $sig ) {
        return;
    }

    // Regenerate PDF if it was never created or file is missing
    if ( empty( $sig->pdf_path ) || ! file_exists( $sig->pdf_path ) ) {
        $sig->pdf_path = WCCA_PDF_Generator::generate( (int) $sig->id );
        if ( $sig->pdf_path ) {
            WCCA_Database::update_pdf_path( (int) $sig->id, $sig->pdf_path );
        }
    }

    if ( empty( $sig->pdf_path ) ) {
        return; // PDF unavailable — show nothing rather than a broken link
    }

    // Direct public URL — bypasses AJAX entirely, no browser security warnings
    $pdf_url = WCCA_PDF_Generator::path_to_url( $sig->pdf_path );

    ?>
    <div class="wcca-thankyou-pdf-wrap" style="
        margin: 24px 0;
        padding: 24px 28px;
        background: linear-gradient(135deg, #eef2ff 0%, #f0f9ff 100%);
        border: 1px solid #c7d8f9;
        border-left: 4px solid #405fe4;
        border-radius: 10px;
        display: flex;
        align-items: center;
        gap: 20px;
        flex-wrap: wrap;
    ">
        <div style="font-size: 36px; line-height: 1;">📄</div>
        <div style="flex: 1; min-width: 200px;">
            <strong style="display:block; font-size: 15px; color: #101827; margin-bottom: 4px;">
                Your Signed Consent is Ready
            </strong>
            <p style="margin: 0; font-size: 13px; color: #4b5563;">
                A legally binding PDF of your signed consent has been generated for Order #<?php echo esc_html( $order_id ); ?>.
                Click the button to view or save it for your records.
            </p>
        </div>
        <a href="<?php echo esc_url( $pdf_url ); ?>"
           class="wcca-btn-download"
           target="_blank"
           rel="noopener noreferrer"
           style="
               display: inline-flex;
               align-items: center;
               gap: 8px;
               background: #405fe4;
               color: #fff;
               font-weight: 600;
               font-size: 13px;
               padding: 10px 20px;
               border-radius: 6px;
               text-decoration: none;
               white-space: nowrap;
               transition: background 0.2s;
           "
           onmouseover="this.style.background='#2f4ecb'"
           onmouseout="this.style.background='#405fe4'"
        >
            📄 View / Download Signed PDF
        </a>
    </div>
    <?php
}

/**
 * Render the "Review & Sign Consent" button on the checkout page.
 * Respects the wcca_enable_consent setting and the "ask every time" option.
 * If the user has already consented this session (and ask_every_time is off),
 * the button is replaced with a "✓ Consent already on file" notice.
 */
add_action( 'woocommerce_review_order_before_submit', 'wcca_checkout_consent_button' );

function wcca_checkout_consent_button(): void {
    // FIX: respect the Enable Consent setting
    if ( ! get_option( 'wcca_enable_consent', 1 ) ) {
        return;
    }

    $ask_every_time  = (bool) get_option( 'wcca_ask_consent_every_time', 0 );
    $session_consent = WC()->session ? WC()->session->get( 'wcca_cart_consent' ) : null;
    $already_signed  = ! empty( $session_consent['signed'] );

    // FIX: if user already consented this session and we don't force re-sign,
    //      pre-set the hidden field and show a soft confirmation instead of the button.
    if ( $already_signed && ! $ask_every_time ) {
        ?>
        <div id="wcca-checkout-consent-wrap">
            <input type="hidden"
                   id="wcca_checkout_consent"
                   name="wcca_checkout_consent"
                   value="1">
            <p id="wcca-consent-success" class="wcca-already-consented">
                ✓ Consent already on file &nbsp;
                <a href="#" id="wcca-re-sign-link" style="font-size:0.85em;">Re-sign</a>
            </p>
        </div>
        <?php
        return;
    }

    ?>
    <div id="wcca-checkout-consent-wrap">
        <button type="button" id="wcca-open-consent">
            ✍ Review &amp; Sign Consent
        </button>
        <input type="hidden"
               id="wcca_checkout_consent"
               name="wcca_checkout_consent"
               value="0">
        <p id="wcca-consent-success" style="display:none;">
            ✓ Consent signed
        </p>
    </div>
    <?php
}
