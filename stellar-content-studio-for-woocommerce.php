<?php
/**
 * Plugin Name: Stellar Content Studio for WooCommerce
 * Description: Generates bilingual product descriptions, short descriptions and SEO focus keywords from product name and photos using AI, plus bulk SEO title/meta/alt-text tuning for every product. Review, amend, then apply via WPML, Polylang, or TranslatePress.
 * Version: 2.0.1
 * Author: Stellar Media Labs
 * Author URI: https://stellarmedialabs.com
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: stellar-content-studio-for-woocommerce
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'ECGB_VERSION', '2.0.1' );
define( 'ECGB_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECGB_URL', plugin_dir_url( __FILE__ ) );

require_once ECGB_DIR . 'includes/class-ecgb-backend.php';
require_once ECGB_DIR . 'includes/class-ecgb-license.php';
require_once ECGB_DIR . 'includes/class-ecgb-claude.php';
require_once ECGB_DIR . 'includes/class-ecgb-wpml.php';
require_once ECGB_DIR . 'includes/class-ecgb-polylang.php';
require_once ECGB_DIR . 'includes/class-ecgb-translatepress.php';
require_once ECGB_DIR . 'includes/class-ecgb-translation.php';
require_once ECGB_DIR . 'includes/class-ecgb-admin.php';
require_once ECGB_DIR . 'includes/class-ecgb-seo.php';

// Flag a one-time redirect to the main screen right after activation
// (consumed in ECGB_Admin::maybe_activation_redirect()).
register_activation_hook( __FILE__, function () {
	set_transient( 'ecgb_activation_redirect', 1, 30 );
} );

add_action( 'plugins_loaded', function () {
	// Dependency checks (soft — plugin still loads, shows notices).
	add_action( 'admin_notices', function () {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) return;
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Stellar Content Studio:', 'stellar-content-studio-for-woocommerce' ) . '</strong> ' . esc_html__( 'WooCommerce is not active.', 'stellar-content-studio-for-woocommerce' ) . '</p></div>';
		}

		// The two notices below are informational (not a problem to fix), so
		// only show them on the plugin's own screens — not sitewide on every
		// admin page, which just reads as a scary, unrelated warning to a
		// brand-new user who hasn't even tried the free feature yet.
		if ( ! isset( $_GET['page'] ) || 0 !== strpos( (string) $_GET['page'], 'ecgb-' ) ) return;

		if ( ! ECGB_Translation::is_active() ) {
			echo '<div class="notice notice-info is-dismissible"><p><strong>' . esc_html__( 'Stellar Content Studio:', 'stellar-content-studio-for-woocommerce' ) . '</strong> ' . esc_html__( 'Descriptions are generated in English for now. Install WPML, Polylang, or TranslatePress any time if you also want an Arabic version created automatically.', 'stellar-content-studio-for-woocommerce' ) . '</p></div>';
		} elseif ( ! ECGB_Translation::creates_translated_post() ) {
			/* translators: 1: multilingual plugin name (WPML/Polylang/TranslatePress), 2: secondary language name */
			$notice = sprintf(
				esc_html__( '%1$s detected — it translates pages dynamically rather than creating a separate product, so Stellar Content Studio applies the English content only. See Settings → Translation for how to get the %2$s version in front of shoppers.', 'stellar-content-studio-for-woocommerce' ),
				esc_html( ECGB_Translation::label() ),
				esc_html( ECGB_Translation::language_name( get_option( 'ecgb_secondary_lang', 'ar' ) ) )
			);
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Stellar Content Studio:', 'stellar-content-studio-for-woocommerce' ) . '</strong> ' . $notice . '</p></div>';
		}
	} );

	new ECGB_Admin();
	new ECGB_SEO();
} );
