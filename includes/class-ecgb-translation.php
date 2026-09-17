<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Applies approved content: English to the source product, the translated
 * language to its translation (created if missing), Rank Math focus
 * keywords on both.
 *
 * This is the multilingual-plugin-agnostic entry point — it does the shared
 * "update English, then update the translation" work itself, and only
 * dispatches the plugin-specific "find or create the translated post" step
 * to whichever provider is actually active (WPML, Polylang, TranslatePress).
 * Adding support for another multilingual plugin means adding one more
 * provider class with a get_or_create_translation() method, not touching
 * this file.
 *
 * Note on TranslatePress: it works fundamentally differently from WPML and
 * Polylang. Those two keep one WordPress post per language and link them —
 * that's what get_or_create_translation() returns, a post ID to write
 * content into. TranslatePress keeps a SINGLE post and translates it
 * dynamically at render time (via its own string dictionary), so there is
 * no "translated post" to create or return. Its provider class always
 * returns null (see class-ecgb-translatepress.php) — English still applies
 * normally, and the Settings page explains the manual/automatic options for
 * getting the translated text in front of shoppers.
 */
class ECGB_Translation {

	/**
	 * Not initialized inline — language names must be run through __() at
	 * call time (see language_name()) so they can be translated, but a
	 * class-level property initializer can't call gettext functions.
	 */
	private static $language_names = null;

	private static function language_names() {
		if ( null === self::$language_names ) {
			self::$language_names = array(
				'ar' => __( 'Arabic', 'stellar-content-studio-for-woocommerce' ), 'en' => __( 'English', 'stellar-content-studio-for-woocommerce' ), 'fr' => __( 'French', 'stellar-content-studio-for-woocommerce' ), 'de' => __( 'German', 'stellar-content-studio-for-woocommerce' ),
				'es' => __( 'Spanish', 'stellar-content-studio-for-woocommerce' ), 'it' => __( 'Italian', 'stellar-content-studio-for-woocommerce' ), 'pt' => __( 'Portuguese', 'stellar-content-studio-for-woocommerce' ), 'nl' => __( 'Dutch', 'stellar-content-studio-for-woocommerce' ),
				'tr' => __( 'Turkish', 'stellar-content-studio-for-woocommerce' ), 'ru' => __( 'Russian', 'stellar-content-studio-for-woocommerce' ), 'zh' => __( 'Chinese', 'stellar-content-studio-for-woocommerce' ), 'ja' => __( 'Japanese', 'stellar-content-studio-for-woocommerce' ),
				'ko' => __( 'Korean', 'stellar-content-studio-for-woocommerce' ), 'he' => __( 'Hebrew', 'stellar-content-studio-for-woocommerce' ), 'fa' => __( 'Persian', 'stellar-content-studio-for-woocommerce' ), 'ur' => __( 'Urdu', 'stellar-content-studio-for-woocommerce' ),
				'hi' => __( 'Hindi', 'stellar-content-studio-for-woocommerce' ), 'id' => __( 'Indonesian', 'stellar-content-studio-for-woocommerce' ), 'ms' => __( 'Malay', 'stellar-content-studio-for-woocommerce' ), 'th' => __( 'Thai', 'stellar-content-studio-for-woocommerce' ),
				'vi' => __( 'Vietnamese', 'stellar-content-studio-for-woocommerce' ), 'pl' => __( 'Polish', 'stellar-content-studio-for-woocommerce' ), 'sv' => __( 'Swedish', 'stellar-content-studio-for-woocommerce' ), 'da' => __( 'Danish', 'stellar-content-studio-for-woocommerce' ),
				'no' => __( 'Norwegian', 'stellar-content-studio-for-woocommerce' ), 'fi' => __( 'Finnish', 'stellar-content-studio-for-woocommerce' ), 'el' => __( 'Greek', 'stellar-content-studio-for-woocommerce' ), 'cs' => __( 'Czech', 'stellar-content-studio-for-woocommerce' ),
				'ro' => __( 'Romanian', 'stellar-content-studio-for-woocommerce' ), 'hu' => __( 'Hungarian', 'stellar-content-studio-for-woocommerce' ), 'uk' => __( 'Ukrainian', 'stellar-content-studio-for-woocommerce' ), 'bg' => __( 'Bulgarian', 'stellar-content-studio-for-woocommerce' ),
				'sr' => __( 'Serbian', 'stellar-content-studio-for-woocommerce' ), 'hr' => __( 'Croatian', 'stellar-content-studio-for-woocommerce' ), 'sk' => __( 'Slovak', 'stellar-content-studio-for-woocommerce' ), 'sq' => __( 'Albanian', 'stellar-content-studio-for-woocommerce' ),
				'ps' => __( 'Pashto', 'stellar-content-studio-for-woocommerce' ), 'ku' => __( 'Kurdish', 'stellar-content-studio-for-woocommerce' ), 'sd' => __( 'Sindhi', 'stellar-content-studio-for-woocommerce' ),
			);
		}
		return self::$language_names;
	}

	private static $rtl_languages = array( 'ar', 'he', 'fa', 'ur', 'ps', 'ku', 'sd', 'yi', 'dv' );

	/**
	 * @return string One of 'wpml', 'polylang', 'translatepress', or '' if none are active.
	 */
	public static function active_provider() {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		if ( function_exists( 'pll_languages_list' ) || defined( 'POLYLANG_VERSION' ) ) {
			return 'polylang';
		}
		if ( defined( 'TRP_PLUGIN_VERSION' ) || class_exists( 'TRP_Translate_Press' ) || function_exists( 'trp_x' ) ) {
			return 'translatepress';
		}
		return '';
	}

	public static function is_active() {
		return '' !== self::active_provider();
	}

	/** Whether the active provider can create/apply a separate translated post (WPML, Polylang) — false for TranslatePress. */
	public static function creates_translated_post() {
		return in_array( self::active_provider(), array( 'wpml', 'polylang' ), true );
	}

	public static function label() {
		// Third-party product names — not translated.
		$map = array( 'wpml' => 'WPML', 'polylang' => 'Polylang', 'translatepress' => 'TranslatePress' );
		$p   = self::active_provider();
		return isset( $map[ $p ] ) ? $map[ $p ] : '';
	}

	public static function language_name( $code ) {
		$code  = strtolower( trim( (string) $code ) );
		$names = self::language_names();
		return isset( $names[ $code ] ) ? $names[ $code ] : strtoupper( $code );
	}

	public static function is_rtl( $code ) {
		return in_array( strtolower( trim( (string) $code ) ), self::$rtl_languages, true );
	}

	/**
	 * @param int   $product_id Source (default-language) product ID.
	 * @param array $fields     en_long, en_short, en_kw, ar_title, ar_long, ar_short, ar_kw
	 *                          (field names kept as-is for backward compatibility — "ar" here
	 *                          just means "the translated language", whatever it actually is).
	 * @param bool  $publish    Publish products after applying.
	 * @return array|WP_Error   array( 'en_id' => ..., 'ar_id' => int|null )
	 */
	public static function apply( $product_id, $fields, $publish ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'ecgb_no_product', __( 'Product not found.', 'stellar-content-studio-for-woocommerce' ) );
		}

		// ---------- English (source product) ----------
		$en_args = array(
			'ID'           => $product_id,
			'post_content' => wp_kses_post( $fields['en_long'] ),
			'post_excerpt' => wp_kses_post( $fields['en_short'] ),
		);
		if ( $publish ) $en_args['post_status'] = 'publish';

		$result = wp_update_post( $en_args, true );
		if ( is_wp_error( $result ) ) return $result;

		if ( ! empty( $fields['en_kw'] ) ) {
			update_post_meta( $product_id, 'rank_math_focus_keyword', sanitize_text_field( $fields['en_kw'] ) );
		}

		// ---------- Translation, via whichever multilingual plugin is active ----------
		$translated_id = null;
		$provider      = self::active_provider();

		if ( '' !== $provider ) {
			$sec_lang = get_option( 'ecgb_secondary_lang', 'ar' );

			switch ( $provider ) {
				case 'wpml':
					$translated_id = ECGB_WPML::get_or_create_translation( $product_id, $sec_lang );
					break;
				case 'polylang':
					$translated_id = ECGB_Polylang::get_or_create_translation( $product_id, $sec_lang );
					break;
				case 'translatepress':
					// Always null by design — see the class doc comment above and class-ecgb-translatepress.php.
					$translated_id = ECGB_TranslatePress::get_or_create_translation( $product_id, $sec_lang );
					break;
			}

			if ( is_wp_error( $translated_id ) ) return $translated_id;

			if ( $translated_id ) {
				$ar_args = array(
					'ID'           => $translated_id,
					'post_content' => wp_kses_post( $fields['ar_long'] ),
					'post_excerpt' => wp_kses_post( $fields['ar_short'] ),
				);
				if ( ! empty( $fields['ar_title'] ) ) {
					$ar_args['post_title'] = sanitize_text_field( $fields['ar_title'] );
					$ar_args['post_name']  = sanitize_title( $fields['ar_title'] );
				}
				if ( $publish ) $ar_args['post_status'] = 'publish';

				$result = wp_update_post( $ar_args, true );
				if ( is_wp_error( $result ) ) return $result;

				if ( ! empty( $fields['ar_kw'] ) ) {
					update_post_meta( $translated_id, 'rank_math_focus_keyword', sanitize_text_field( $fields['ar_kw'] ) );
				}
			}
		}

		// Mark draft as applied.
		update_post_meta( $product_id, '_ecgb_status', 'applied' );
		update_post_meta( $product_id, '_ecgb_applied_at', current_time( 'mysql' ) );

		return array( 'en_id' => $product_id, 'ar_id' => $translated_id );
	}
}
