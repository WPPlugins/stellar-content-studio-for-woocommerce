<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Builds the Anthropic Messages request and sends it through Stellar Content Studio's own
 * backend (ECGB_Backend) rather than calling Anthropic directly.
 * Sends product name, categories, attributes + product images (base64),
 * receives strict JSON with English content, plus a second language when a
 * multilingual plugin is active to actually use it for (see ECGB_Translation).
 */
class ECGB_Claude {

	/** Temp files created for resized images during the current generate() call. */
	private static $tmp_files = array();

	/**
	 * Generate content for a product. Returns array|WP_Error.
	 */
	public static function generate( $product_id ) {
		self::$tmp_files = array();
		try {
			return self::do_generate( $product_id );
		} finally {
			self::cleanup_tmp();
		}
	}

	private static function do_generate( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'ecgb_no_product', __( 'Product not found.', 'stellar-content-studio-for-woocommerce' ) );
		}

		$model       = get_option( 'ecgb_model', 'claude-sonnet-4-6' );
		$brand_voice = get_option( 'ecgb_brand_voice', self::default_brand_voice() );
		$word_prefs  = trim( (string) get_option( 'ecgb_word_prefs', '' ) );
		$max_images  = ECGB_License::max_images();
		$image_dim   = ECGB_License::image_max_dimension();
		$sec_lang    = get_option( 'ecgb_secondary_lang', 'ar' );
		$tone        = get_option( 'ecgb_tone', 'formal' );
		$ar_register = get_option( 'ecgb_ar_register', 'ammiya' );
		$ar_dialect  = get_option( 'ecgb_ar_dialect', 'egyptian' );

		// No WPML/Polylang/TranslatePress active = single-language store: don't
		// spend tokens generating a second language nobody can apply anywhere,
		// and don't force the reviewer to fill in a translation field that has
		// nowhere to go. See ECGB_Translation::is_active().
		$want_translation = ECGB_Translation::is_active();

		// ----- Build user content blocks -----
		$content = array();

		$lines   = array();
		$lines[] = 'Product name: ' . $product->get_name();

		$cats = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $cats ) && $cats ) {
			$lines[] = 'Categories: ' . implode( ', ', $cats );
		}

		$attr_lines = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( is_object( $attribute ) ) {
				$label = wc_attribute_label( $attribute->get_name() );
				if ( $attribute->is_taxonomy() ) {
					$terms = wc_get_product_terms( $product_id, $attribute->get_name(), array( 'fields' => 'names' ) );
					$vals  = implode( ', ', $terms );
				} else {
					$vals = implode( ', ', $attribute->get_options() );
				}
				if ( $vals ) $attr_lines[] = $label . ': ' . $vals;
			}
		}
		if ( $attr_lines ) {
			$lines[] = 'Attributes: ' . implode( ' | ', $attr_lines );
		}

		if ( $product->get_price() ) {
			$lines[] = 'Price: ' . $product->get_price() . ' ' . get_woocommerce_currency();
		}

		$lines[]   = 'Write the content based on the attached product photos. Describe only what is actually visible (color, cut, fabric texture, details).';
		$content[] = array( 'type' => 'text', 'text' => implode( "\n", $lines ) );

		// ----- Images: featured + gallery -----
		$image_ids = array();
		if ( $product->get_image_id() ) $image_ids[] = (int) $product->get_image_id();
		foreach ( $product->get_gallery_image_ids() as $gid ) $image_ids[] = (int) $gid;
		$image_ids = array_slice( array_unique( $image_ids ), 0, $max_images );

		$attached = 0;
		foreach ( $image_ids as $att_id ) {
			$block = self::encode_image( $att_id, $image_dim );
			if ( $block ) {
				$content[] = $block;
				$attached++;
			}
		}
		if ( 0 === $attached ) {
			return new WP_Error( 'ecgb_no_images', __( 'No usable product images found (featured image or gallery). Add images first.', 'stellar-content-studio-for-woocommerce' ) );
		}

		// ----- Request -----
		$body = array(
			'model'      => $model,
			'max_tokens' => 4096,
			'system'     => self::system_prompt( $brand_voice, $sec_lang, $tone, $ar_register, $ar_dialect, $want_translation, $word_prefs ),
			'messages'   => array(
				array( 'role' => 'user', 'content' => $content ),
			),
		);

		// Sent through Stellar Content Studio's own backend, never straight to Anthropic —
		// this is what lets the free/Pro plans work without the store owner
		// ever needing their own AI API key. See ECGB_Backend.
		$json = ECGB_Backend::generate( $body, 'vision', $word_prefs );
		if ( is_wp_error( $json ) ) {
			return $json;
		}

		$text = '';
		if ( ! empty( $json['content'] ) && is_array( $json['content'] ) ) {
			foreach ( $json['content'] as $block ) {
				if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
		}

		$data = self::parse_json( $text );
		if ( is_wp_error( $data ) ) return $data;

		// Minimal validation. Only expect a second language when there's
		// somewhere for it to go (see $want_translation above).
		$expected_langs = $want_translation ? array( 'en', 'ar' ) : array( 'en' );
		foreach ( $expected_langs as $lang ) {
			foreach ( array( 'long_description', 'short_description', 'focus_keyword' ) as $field ) {
				if ( empty( $data[ $lang ][ $field ] ) ) {
					return new WP_Error( 'ecgb_schema', "Response missing {$lang}.{$field} — try regenerating." );
				}
			}
		}
		if ( $want_translation && empty( $data['ar']['title'] ) ) {
			$data['ar']['title'] = $product->get_name();
		}

		return $data;
	}

	private static function system_prompt( $brand_voice, $sec_lang, $tone = 'formal', $ar_register = 'ammiya', $ar_dialect = 'egyptian', $want_translation = true, $word_prefs = '' ) {
		$tone_desc = ( 'casual' === $tone )
			? 'Casual and conversational — like a friendly, knowledgeable shop assistant. Contractions and everyday words are fine.'
			: 'Formal and polished — professional retail copy, no slang, no contractions.';

		// Store-specific wording (e.g. "use جيبة instead of سكيرت or جونلة") —
		// set in Settings → Word preferences. Empty by default; only appears in
		// the prompt when the store owner has actually filled it in.
		$word_block = '';
		if ( '' !== trim( (string) $word_prefs ) ) {
			$word_block = "\n\nWord preferences — follow these exactly, they override your own default word choice:\n{$word_prefs}\n";
		}

		if ( ! $want_translation ) {
			return 'You are a senior e-commerce copywriter and SEO specialist.

Brand context:
' . $brand_voice . '

Tone: ' . $tone_desc . '
' . $word_block . '
Write English-only product content (this store has no translation set up).

Return ONLY valid JSON — no markdown fences, no commentary — exactly matching this schema:
{"en":{"long_description":"...","short_description":"...","focus_keyword":"..."}}

Rules:
- long_description: 250–400 words of clean HTML using <h2>, <h3>, <p>, <ul><li>. Structure: an opening paragraph, then sections such as "Design & Details", "Fabric & Feel", "How to Style It", "Care". Naturally include the focus keyword 2–3 times, including once in a heading. No inline styles, no <h1>.
- short_description: 1–2 sentences, maximum 160 characters, benefit-led.
- focus_keyword: a realistic 2–4 word commercial search phrase a shopper would type (lowercase).
- Describe only what is visible in the product photos: color, silhouette, fabric, details. Never invent embellishments, fabrics, or features that contradict the images.
- Escape all JSON strings correctly (quotes, newlines).';
		}

		if ( 'ar' === $sec_lang ) {
			$dialect_names = array(
				'egyptian'  => 'Egyptian',
				'gulf'      => 'Gulf (Khaleeji)',
				'levantine' => 'Levantine',
				'maghrebi'  => 'Maghrebi (North African)',
			);
			$dialect_name = isset( $dialect_names[ $ar_dialect ] ) ? $dialect_names[ $ar_dialect ] : 'Egyptian';

			$arabic_label = ( 'fusha' === $ar_register )
				? "Modern Standard Arabic (فصحى), with word choices and phrasing that read naturally to a {$dialect_name} audience — formal, grammatically correct, no slang. Written natively, never machine-translated phrasing."
				: "{$dialect_name} colloquial Arabic (عامية) — natural spoken-style phrasing a {$dialect_name} shopper actually uses, not literary/formal Arabic. Written natively, never machine-translated phrasing.";
		} else {
			$arabic_label = ECGB_Translation::language_name( $sec_lang ) . ' (written natively, never machine-translated phrasing)';
		}

		return 'You are a senior e-commerce copywriter and SEO specialist.

Brand context:
' . $brand_voice . '

Tone (applies to both languages): ' . $tone_desc . '
' . $word_block . '
You write product content in two languages: English and ' . $arabic_label . '.

Return ONLY valid JSON — no markdown fences, no commentary — exactly matching this schema:
{"en":{"long_description":"...","short_description":"...","focus_keyword":"..."},"ar":{"title":"...","long_description":"...","short_description":"...","focus_keyword":"..."}}

Rules:
- long_description: 250–400 words of clean HTML using <h2>, <h3>, <p>, <ul><li>. Structure: an opening paragraph, then sections such as "Design & Details", "Fabric & Feel", "How to Style It", "Care". Naturally include the focus keyword 2–3 times, including once in a heading. No inline styles, no <h1>.
- short_description: 1–2 sentences, maximum 160 characters, benefit-led.
- focus_keyword: a realistic 2–4 word commercial search phrase a shopper would type (lowercase for English).
- ar.title: a natural product title in the second language (not a transliteration of the English unless the name is a brand/style name).
- The second-language content must be original copy with its own focus keyword in that language, equivalent in structure and quality to the English — not a literal translation. (JSON key stays "ar" regardless of which language this actually is.)
- Describe only what is visible in the product photos: color, silhouette, fabric, details. Never invent embellishments, fabrics, or features that contradict the images.
- Escape all JSON strings correctly (quotes, newlines).';
	}

	public static function default_brand_voice() {
		// Generic, usable fallback for a brand-new install where the store owner
		// hasn't filled in Settings → Brand voice yet. Not tied to any one store —
		// each site is expected to replace this with its own brand/tone/audience.
		return 'An online store. Tone: friendly, clear, and trustworthy. Write for shoppers who want to know exactly what they are buying.';
	}

	/**
	 * Encode an attachment as a Claude image content block, resized to fit
	 * within $max_dim x $max_dim. Claude bills images by pixel area
	 * (tokens = ceil(w/28) * ceil(h/28)), so this is the real cost lever —
	 * the free plan uses a small $max_dim (ECGB_License::FREE_IMAGE_DIM) to
	 * keep every generation cheap; Pro uses a much larger one for accuracy.
	 */
	private static function encode_image( $attachment_id, $max_dim ) {
		$path = self::get_resized_path( $attachment_id, $max_dim );
		if ( ! $path ) return null;

		// Read the MIME from the file we are actually about to send, not from the
		// attachment record. Optimizer plugins rewrite intermediate sizes to WebP
		// while the post record still reports the original upload's type, which
		// makes the API reject the payload for a media_type mismatch.
		$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $path ) : false;
		if ( ! $mime ) $mime = get_post_mime_type( $attachment_id );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) return null;

		if ( filesize( $path ) > 4.5 * MB_IN_BYTES ) return null; // API limit ~5MB per image.

		$raw = file_get_contents( $path );
		if ( false === $raw ) return null;

		return array(
			'type'   => 'image',
			'source' => array(
				'type'       => 'base64',
				'media_type' => $mime,
				'data'       => base64_encode( $raw ),
			),
		);
	}

	/**
	 * Returns a filesystem path to the image sized so its longest edge is
	 * <= $max_dim. Reuses an existing intermediate size when one is already
	 * small enough (cheap — no extra disk I/O); otherwise generates a
	 * temporary resized copy from the original file, which is deleted after
	 * the request in cleanup_tmp(). Falls back to the original file if
	 * resizing isn't available for some reason, rather than failing the
	 * whole generation over it.
	 */
	private static function get_resized_path( $attachment_id, $max_dim ) {
		$uploads = wp_get_upload_dir();

		$best = null;
		foreach ( array( 'thumbnail', 'medium', 'medium_large', 'large' ) as $size ) {
			$meta = image_get_intermediate_size( $attachment_id, $size );
			if ( ! $meta || empty( $meta['path'] ) ) continue;

			$long_edge = max( (int) $meta['width'], (int) $meta['height'] );
			if ( $long_edge > $max_dim ) continue; // still too big for this tier

			$candidate = trailingslashit( $uploads['basedir'] ) . $meta['path'];
			if ( file_exists( $candidate ) && ( ! $best || $long_edge > $best['edge'] ) ) {
				$best = array( 'path' => $candidate, 'edge' => $long_edge );
			}
		}
		if ( $best ) return $best['path'];

		// Nothing already on disk is small enough — resize the original.
		$full = get_attached_file( $attachment_id );
		if ( ! $full || ! file_exists( $full ) ) return null;

		$editor = wp_get_image_editor( $full );
		if ( is_wp_error( $editor ) ) return $full; // best effort — send the original rather than failing outright

		$editor->resize( $max_dim, $max_dim, false ); // false = fit within box, don't crop

		$tmp_dir = trailingslashit( get_temp_dir() ) . 'ecgb-tmp';
		if ( ! file_exists( $tmp_dir ) ) wp_mkdir_p( $tmp_dir );

		$target = trailingslashit( $tmp_dir ) . 'ecgb-' . $attachment_id . '-' . $max_dim . '-' . wp_generate_password( 6, false, false ) . '.jpg';
		$saved  = $editor->save( $target, 'image/jpeg' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) return $full;

		self::$tmp_files[] = $saved['path'];
		return $saved['path'];
	}

	private static function cleanup_tmp() {
		foreach ( self::$tmp_files as $file ) {
			if ( file_exists( $file ) ) @unlink( $file );
		}
		self::$tmp_files = array();
	}

	private static function parse_json( $text ) {
		$text = trim( $text );
		// Strip accidental code fences.
		$text = preg_replace( '/^```(?:json)?\s*/i', '', $text );
		$text = preg_replace( '/\s*```$/', '', $text );

		$data = json_decode( $text, true );
		if ( null === $data ) {
			// Try to salvage the outermost JSON object.
			$start = strpos( $text, '{' );
			$end   = strrpos( $text, '}' );
			if ( false !== $start && false !== $end && $end > $start ) {
				$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
			}
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'ecgb_parse', __( 'Could not parse the model response as JSON. Try regenerating.', 'stellar-content-studio-for-woocommerce' ) );
		}
		return $data;
	}
}
