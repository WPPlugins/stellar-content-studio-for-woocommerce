<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Polylang-specific half of translation support — the Polylang counterpart
 * to ECGB_WPML. Same job: given a source product and a target language,
 * return the ID of its translation, creating one if needed.
 *
 * Unlike WPML, Polylang's free version has no built-in "duplicate this post
 * into every active language" action for plugins to hook, so creating a new
 * translation here means cloning the product ourselves. That clone is only
 * implemented for simple products (name, images, price, categories,
 * attributes) — variable products need their translation created manually
 * first (Polylang's own "+" language column on the Products list), after
 * which this just fills in the existing translation like normal.
 */
class ECGB_Polylang {

	/**
	 * @return int|WP_Error|null
	 */
	public static function get_or_create_translation( $product_id, $lang ) {
		$existing = function_exists( 'pll_get_post' ) ? pll_get_post( $product_id, $lang ) : false;
		if ( $existing && (int) $existing !== (int) $product_id ) {
			return (int) $existing;
		}

		$source_lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $product_id ) : null;
		if ( $source_lang === $lang ) {
			/* translators: %s: language code, e.g. "ar" */
			return new WP_Error( 'ecgb_lang', sprintf( __( 'This product is already in the target language (%s). Run the generator from the default-language product.', 'stellar-content-studio-for-woocommerce' ), $lang ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'ecgb_no_product', __( 'Product not found.', 'stellar-content-studio-for-woocommerce' ) );
		}
		if ( ! $product->is_type( 'simple' ) ) {
			return new WP_Error(
				'ecgb_polylang_type',
				/* translators: %s: language code, e.g. "ar" */
				sprintf( __( 'Stellar Content Studio can only auto-create Polylang translations for simple products right now. Create the %s translation for this product manually first (Products list → "+" in the language column), then run the generator again — it will fill in the translation you already created instead of trying to make a new one.', 'stellar-content-studio-for-woocommerce' ), $lang )
			);
		}

		$new = new WC_Product_Simple();
		$new->set_name( $product->get_name() );
		$new->set_status( 'draft' );
		if ( $product->get_image_id() ) $new->set_image_id( $product->get_image_id() );
		$new->set_gallery_image_ids( $product->get_gallery_image_ids() );
		if ( '' !== $product->get_regular_price() ) $new->set_regular_price( $product->get_regular_price() );
		if ( '' !== $product->get_sale_price() ) $new->set_sale_price( $product->get_sale_price() );
		$new->set_category_ids( $product->get_category_ids() );
		$new->set_attributes( $product->get_attributes() );

		$new_id = $new->save();
		if ( ! $new_id ) {
			/* translators: %s: language code, e.g. "ar" */
			return new WP_Error( 'ecgb_polylang_clone', sprintf( __( 'Could not create the %s product.', 'stellar-content-studio-for-woocommerce' ), $lang ) );
		}

		if ( ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
			return new WP_Error( 'ecgb_polylang_api', __( 'Polylang language functions are unavailable — the product was created but not linked as a translation. Link it manually in Polylang.', 'stellar-content-studio-for-woocommerce' ) );
		}

		pll_set_post_language( $new_id, $lang );

		$translations             = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $product_id ) : array();
		$translations[ $lang ]    = $new_id;
		if ( $source_lang ) {
			$translations[ $source_lang ] = $product_id;
		}
		pll_save_post_translations( $translations );

		return (int) $new_id;
	}
}
