<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SEO Tuning tab — merged in from the standalone "Estringo SEO Studio" plugin.
 *
 * Bulk-edits Rank Math SEO title, meta description and focus keyword for
 * every product on one screen. Two suggestion modes:
 * - Built-in (default, free, no API call): derives a suggestion from the
 *   product's own existing description/category/name. Zero cost, always on.
 * - AI-powered (Pro): uses Claude, via the SAME API key configured on the
 *   Stellar Content Studio Settings page (no separate key to manage).
 *
 * Nothing is written until "Save changes" is clicked — Suggest only fills
 * the inputs for review.
 */
class ECGB_SEO {

	const CAP      = 'manage_woocommerce';
	const PER_PAGE = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_ecgb_seo_suggest', array( $this, 'ajax_suggest' ) );
		add_action( 'wp_ajax_ecgb_seo_save', array( $this, 'ajax_save' ) );
	}

	/* ============================ Menu ============================ */

	public function menu() {
		add_submenu_page( 'ecgb-generator', esc_html__( 'SEO Tuning', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'SEO Tuning', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-seo', array( $this, 'render_editor' ) );
	}

	/**
	 * Enqueues the SEO Tuning screen's JS as a proper registered script
	 * (assets/seo.js) instead of an inline <script> block, only on that one
	 * admin screen. Dynamic values (AJAX URL, nonce, translated strings) are
	 * passed via wp_localize_script() as the `ECGB_SEO` JS global.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'ecgb-seo' ) ) {
			return;
		}

		wp_enqueue_script( 'ecgb-seo', ECGB_URL . 'assets/seo.js', array(), ECGB_VERSION, true );
		wp_localize_script( 'ecgb-seo', 'ECGB_SEO', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'ecgb_seo_nonce' ),
			'i18n'  => array(
				'thinking'      => __( 'Thinking…', 'stellar-content-studio-for-woocommerce' ),
				'error'         => __( 'Error', 'stellar-content-studio-for-woocommerce' ),
				'suggested'     => __( 'Suggested — review & save', 'stellar-content-studio-for-woocommerce' ),
				'requestFailed' => __( 'Request failed', 'stellar-content-studio-for-woocommerce' ),
				/* translators: 1: current item number, 2: total number of items */
				'suggestingOf'  => __( 'Suggesting %1$d/%2$d…', 'stellar-content-studio-for-woocommerce' ),
				'doneReview'    => __( 'Done. Review, then Save changes.', 'stellar-content-studio-for-woocommerce' ),
				'saving'        => __( 'Saving…', 'stellar-content-studio-for-woocommerce' ),
				/* translators: %d: number of products saved */
				'productsSaved' => __( '%d product(s) saved.', 'stellar-content-studio-for-woocommerce' ),
				'saveFailed'    => __( 'Save failed', 'stellar-content-studio-for-woocommerce' ),
				'saveReqFailed' => __( 'Save request failed', 'stellar-content-studio-for-woocommerce' ),
			),
		) );
	}

	/**
	 * AI suggestions go through the same Stellar Content Studio backend as Generate
	 * Descriptions (see ECGB_Backend) — no separate API key to manage.
	 * Whether AI suggestions are offered at all is a Pro-plan feature; the
	 * built-in (no-API) mode is always available for free.
	 */
	private function ai_enabled() {
		return ECGB_License::is_pro() && get_option( 'ecgb_seo_ai_enabled', 1 );
	}

	private function brand_name() {
		$voice = trim( (string) get_option( 'ecgb_brand_voice', '' ) );
		if ( '' !== $voice ) {
			// Brand voice usually starts "BrandName — description...". Take the
			// part before the dash/em-dash as a short brand name; fall back to
			// the site name if that doesn't look right.
			$first = trim( preg_split( '/[—–-]/', $voice, 2 )[0] );
			if ( '' !== $first && mb_strlen( $first ) <= 40 ) return $first;
		}
		return get_bloginfo( 'name' ) ?: 'the store';
	}

	private function default_system_prompt() {
		$brand = $this->brand_name();

		// Store-specific wording (e.g. "use جيبة instead of سكيرت or جونلة") —
		// set in Stellar Content Studio → Settings → Word preferences. Shared with the
		// Generate Descriptions prompt (see ECGB_Claude::system_prompt()).
		// Empty by default; only appears here when the store owner filled it in.
		$word_prefs = trim( (string) get_option( 'ecgb_word_prefs', '' ) );
		$word_block = '';
		if ( '' !== $word_prefs ) {
			$word_block = "\n\nWord preferences — follow these exactly, they override your own default word choice, and apply to name, seo_title, meta_description, focus_keyword and alt_text alike:\n{$word_prefs}\n";
		}

		return "You are an SEO copywriter for {$brand}, an e-commerce store (prices in " . get_woocommerce_currency() . ").\n" .
			$word_block . "\n" .
			"For the product you are given, write:\n" .
			"1. seo_title — a descriptive, buyer-intent SEO title, max ~60 characters, ending with \" | {$brand}\". Describe the actual product (type, key attribute) rather than repeating an invented product name.\n" .
			"2. meta_description — max ~155 characters, specific, mentions the product and a reason to buy. No discount or price claims.\n" .
			"3. focus_keyword — a short, descriptive buyer-intent phrase (2-4 words) a shopper would actually search for.\n" .
			"4. name — an optional cleaner, more descriptive product name (leave empty if the current one is already fine).\n" .
			"5. alt_text — descriptive image alt text for the product photo, max ~125 characters: what the product actually is (type, color, key attribute), for accessibility and image search. Not keyword-stuffed, no \"image of\" / \"picture of\".\n\n" .
			"CRITICAL for scoring: the focus_keyword phrase MUST appear word-for-word inside seo_title (ideally at the very start) and word-for-word inside meta_description. If it doesn't fit naturally, choose a simpler keyword that does.\n" .
			"Rules: never invent attributes, sizes or claims not present in the product data. Respond with ONLY a JSON object with keys name, seo_title, meta_description, focus_keyword, alt_text and no other text.";
	}

	/* ========================= Editor page ========================= */

	public function render_editor() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Permission denied.', 'stellar-content-studio-for-woocommerce' ) );
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Stellar Content Studio — SEO Tuning', 'stellar-content-studio-for-woocommerce' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'WooCommerce is not active.', 'stellar-content-studio-for-woocommerce' ) . '</p></div></div>';
			return;
		}

		$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$cat     = isset( $_GET['cat'] ) ? (int) $_GET['cat'] : 0;
		$missing = ! empty( $_GET['missing'] );

		$args = array(
			'post_type'         => 'product',
			'post_status'       => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'    => self::PER_PAGE,
			'paged'             => $paged,
			'orderby'           => 'title',
			'order'             => 'ASC',
			's'                 => $search,
			'fields'            => 'ids',
			'suppress_filters'  => false,
		);
		if ( $cat ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $cat ) );
		}
		if ( $missing ) {
			$args['meta_query'] = array(
				'relation' => 'OR',
				array( 'key' => 'rank_math_title', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'rank_math_title', 'value' => '', 'compare' => '=' ),
				array( 'key' => 'rank_math_description', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'rank_math_description', 'value' => '', 'compare' => '=' ),
				array( 'key' => 'rank_math_focus_keyword', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'rank_math_focus_keyword', 'value' => '', 'compare' => '=' ),
			);
		}

		$q     = new WP_Query( $args );
		$ids   = $q->posts;
		$total = (int) $q->found_posts;
		$pages = (int) $q->max_num_pages;

		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$mode = $this->ai_enabled() ? __( 'AI (Pro)', 'stellar-content-studio-for-woocommerce' ) : __( 'built-in (free)', 'stellar-content-studio-for-woocommerce' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Stellar Content Studio — SEO Tuning', 'stellar-content-studio-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php
				echo wp_kses(
					__( 'Bulk-edit the SEO title, meta description and focus keyword every product shows in Google (via Rank Math). <strong>Suggest</strong> only fills the boxes below for your review — nothing is written until you click <strong>Save changes</strong>.', 'stellar-content-studio-for-woocommerce' ),
					array( 'strong' => array() )
				);
				?>
			</p>
			<p>
				<?php /* translators: %s: suggestion mode, "AI (Pro)" or "built-in (free)" */ printf( esc_html__( 'Suggestion mode: %s', 'stellar-content-studio-for-woocommerce' ), '<strong>' . esc_html( $mode ) . '</strong>' ); ?>
			<?php if ( ! $this->ai_enabled() ) : ?>
				— <?php esc_html_e( "built-in suggestions are generated from each product's own description and category, no API cost.", 'stellar-content-studio-for-woocommerce' ); ?>
				<?php if ( ! ECGB_License::is_pro() ) : ?><strong><?php esc_html_e( 'Upgrade to Pro', 'stellar-content-studio-for-woocommerce' ); ?></strong> <?php esc_html_e( 'to use AI-written suggestions instead.', 'stellar-content-studio-for-woocommerce' ); ?><?php endif; ?>
			<?php endif; ?>
			</p>

			<form method="get" style="margin:12px 0;">
				<input type="hidden" name="page" value="ecgb-seo">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search products', 'stellar-content-studio-for-woocommerce' ); ?>">
				<select name="cat">
					<option value="0"><?php esc_html_e( 'All categories', 'stellar-content-studio-for-woocommerce' ); ?></option>
					<?php foreach ( $cats as $c ) : ?>
						<option value="<?php echo (int) $c->term_id; ?>" <?php selected( $cat, $c->term_id ); ?>><?php echo esc_html( $c->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label style="margin:0 8px;"><input type="checkbox" name="missing" value="1" <?php checked( $missing ); ?>> <?php esc_html_e( 'Missing SEO only', 'stellar-content-studio-for-woocommerce' ); ?></label>
				<button class="button"><?php esc_html_e( 'Filter', 'stellar-content-studio-for-woocommerce' ); ?></button>
			</form>

			<div id="ecgb-seo-bar" style="position:sticky;top:32px;z-index:10;background:#fff;padding:8px 0;border-bottom:1px solid #dcdcde;">
				<button type="button" class="button" id="ecgb-seo-suggest-all"><?php esc_html_e( 'Suggest for all on this page', 'stellar-content-studio-for-woocommerce' ); ?></button>
				<button type="button" class="button button-primary" id="ecgb-seo-save-all"><?php esc_html_e( 'Save changes', 'stellar-content-studio-for-woocommerce' ); ?></button>
				<span id="ecgb-seo-status" style="margin-left:10px;color:#787c82;"></span>
			</div>

			<p style="color:#787c82;">
				<?php
				/* translators: %d: number of products found */
				printf( esc_html( _n( '%d product.', '%d products.', $total, 'stellar-content-studio-for-woocommerce' ) ), (int) $total );
				echo ' ';
				/* translators: 1: current page number, 2: total number of pages */
				printf( esc_html__( 'Editing page %1$d of %2$d.', 'stellar-content-studio-for-woocommerce' ), (int) $paged, (int) max( 1, $pages ) );
				echo ' ';
				echo wp_kses(
					__( 'Changing the <em>Product name</em> updates the title shown on the product but does <strong>not</strong> change its URL.', 'stellar-content-studio-for-woocommerce' ),
					array( 'em' => array(), 'strong' => array() )
				);
				?>
			</p>

			<table class="widefat striped" id="ecgb-seo-table">
				<thead>
					<tr>
						<th style="width:230px;"><?php esc_html_e( 'Product', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'SEO fields', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th style="width:110px;"><?php esc_html_e( 'Actions', 'stellar-content-studio-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $ids as $pid ) :
					$product = wc_get_product( $pid );
					if ( ! $product ) { continue; }
					$title  = get_post_meta( $pid, 'rank_math_title', true );
					$desc   = get_post_meta( $pid, 'rank_math_description', true );
					$kw     = get_post_meta( $pid, 'rank_math_focus_keyword', true );
					$img_id = (int) $product->get_image_id();
					$alt    = $img_id ? get_post_meta( $img_id, '_wp_attachment_image_alt', true ) : '';
					$thumb  = get_the_post_thumbnail( $pid, array( 60, 60 ) );
					?>
					<tr data-id="<?php echo (int) $pid; ?>" data-img-id="<?php echo (int) $img_id; ?>">
						<td>
							<div style="display:flex;gap:8px;align-items:flex-start;">
								<div><?php echo $thumb ? $thumb : ''; ?></div>
								<div>
									<a href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $pid ) ); ?></a>
									<div style="color:#787c82;font-size:11px;">#<?php echo (int) $pid; ?></div>
								</div>
							</div>
							<label style="display:block;margin-top:8px;font-size:11px;color:#787c82;"><?php esc_html_e( 'Product name', 'stellar-content-studio-for-woocommerce' ); ?></label>
							<input type="text" class="widefat es-name" value="<?php echo esc_attr( get_the_title( $pid ) ); ?>">
						</td>
						<td>
							<label style="font-size:11px;color:#787c82;"><?php esc_html_e( 'SEO title', 'stellar-content-studio-for-woocommerce' ); ?> <span class="es-count" data-max="60"></span></label>
							<input type="text" class="widefat es-title" value="<?php echo esc_attr( $title ); ?>">
							<label style="font-size:11px;color:#787c82;margin-top:6px;display:block;"><?php esc_html_e( 'Meta description', 'stellar-content-studio-for-woocommerce' ); ?> <span class="es-count" data-max="160"></span></label>
							<textarea class="widefat es-desc" rows="2"><?php echo esc_textarea( $desc ); ?></textarea>
							<label style="font-size:11px;color:#787c82;margin-top:6px;display:block;"><?php esc_html_e( 'Focus keyword', 'stellar-content-studio-for-woocommerce' ); ?></label>
							<input type="text" class="widefat es-kw" value="<?php echo esc_attr( $kw ); ?>">
							<label style="font-size:11px;color:#787c82;margin-top:6px;display:block;"><?php esc_html_e( 'Image alt text', 'stellar-content-studio-for-woocommerce' ); ?> <?php if ( ! $img_id ) echo '<em>' . esc_html__( '(no featured image)', 'stellar-content-studio-for-woocommerce' ) . '</em>'; ?></label>
							<input type="text" class="widefat es-alt" value="<?php echo esc_attr( $alt ); ?>" <?php disabled( ! $img_id ); ?>>
						</td>
						<td>
							<button type="button" class="button es-suggest"><?php esc_html_e( 'Suggest', 'stellar-content-studio-for-woocommerce' ); ?></button>
							<div class="es-row-status" style="font-size:11px;margin-top:6px;color:#787c82;"></div>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$base = add_query_arg( array( 'paged' => '%#%' ) );
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post( paginate_links( array(
				'base'    => $base,
				'format'  => '',
				'current' => $paged,
				'total'   => max( 1, $pages ),
			) ) );
			echo '</div></div>';
			?>
		</div>
		<?php
	}

	/* =========================== AJAX =========================== */

	public function ajax_suggest() {
		if ( ! current_user_can( self::CAP ) ) { wp_send_json_error( __( 'Permission denied.', 'stellar-content-studio-for-woocommerce' ) ); }
		check_ajax_referer( 'ecgb_seo_nonce', '_nonce' );

		$pid = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		if ( ! $pid || 'product' !== get_post_type( $pid ) ) { wp_send_json_error( __( 'Invalid product.', 'stellar-content-studio-for-woocommerce' ) ); }

		$product = wc_get_product( $pid );
		if ( ! $product ) { wp_send_json_error( __( 'Product not found.', 'stellar-content-studio-for-woocommerce' ) ); }

		if ( $this->ai_enabled() ) {
			$out = $this->ai_suggest( $product );
			if ( is_wp_error( $out ) ) { wp_send_json_error( $out->get_error_message() ); }
			wp_send_json_success( $out );
		}
		wp_send_json_success( $this->builtin_suggest( $product ) );
	}

	public function ajax_save() {
		if ( ! current_user_can( self::CAP ) ) { wp_send_json_error( __( 'Permission denied.', 'stellar-content-studio-for-woocommerce' ) ); }
		check_ajax_referer( 'ecgb_seo_nonce', '_nonce' );

		$raw  = isset( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : '';
		$rows = json_decode( $raw, true );
		if ( ! is_array( $rows ) ) { wp_send_json_error( __( 'No data.', 'stellar-content-studio-for-woocommerce' ) ); }

		$saved = 0;
		foreach ( $rows as $r ) {
			$pid = isset( $r['id'] ) ? (int) $r['id'] : 0;
			if ( ! $pid || 'product' !== get_post_type( $pid ) ) { continue; }

			$title = isset( $r['seo_title'] ) ? sanitize_text_field( $r['seo_title'] ) : '';
			$desc  = isset( $r['meta_description'] ) ? sanitize_text_field( $r['meta_description'] ) : '';
			$kw    = isset( $r['focus_keyword'] ) ? sanitize_text_field( $r['focus_keyword'] ) : '';
			$name  = isset( $r['name'] ) ? sanitize_text_field( $r['name'] ) : '';
			$alt   = isset( $r['alt_text'] ) ? sanitize_text_field( $r['alt_text'] ) : '';
			$img_id = isset( $r['img_id'] ) ? (int) $r['img_id'] : 0;

			update_post_meta( $pid, 'rank_math_title', $title );
			update_post_meta( $pid, 'rank_math_description', $desc );
			update_post_meta( $pid, 'rank_math_focus_keyword', $kw );

			// Alt text lives on the image attachment itself, not the product —
			// only touch it when we actually have a featured image id, and never
			// touch the image file/filename (renaming uploaded files breaks
			// cached URLs, CDNs and anything already hotlinking the old name).
			if ( $img_id && 'attachment' === get_post_type( $img_id ) ) {
				update_post_meta( $img_id, '_wp_attachment_image_alt', $alt );
			}

			if ( '' !== $name && get_the_title( $pid ) !== $name ) {
				$existing_slug = get_post_field( 'post_name', $pid );
				wp_update_post( array(
					'ID'         => $pid,
					'post_title' => $name,
					'post_name'  => $existing_slug, // preserve URL
				) );
			}
			$saved++;
		}
		wp_send_json_success( array( 'saved' => $saved ) );
	}

	/* ====================== Suggestion engines ====================== */

	private function product_context( $product ) {
		$pid   = $product->get_id();
		$cats  = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
		$short = wp_strip_all_tags( $product->get_short_description() );
		$long  = wp_strip_all_tags( $product->get_description() );
		return array(
			'name'     => $product->get_name(),
			'category' => is_array( $cats ) ? implode( ', ', $cats ) : '',
			'price'    => $product->get_price(),
			'short'    => $short,
			'long'     => mb_substr( $long, 0, 800 ),
		);
	}

	/**
	 * Built-in, no-API suggestion — always available, free. Pulls from the
	 * product's own description, category and name to build a descriptive
	 * title/keyword/snippet. No AI call, no cost.
	 */
	private function builtin_suggest( $product ) {
		$brand = $this->brand_name();
		$c     = $this->product_context( $product );
		$cat   = trim( explode( ',', $c['category'] )[0] );
		$cat_sing = rtrim( $cat, 's' );

		$desc_source = $c['short'] ? $c['short'] : $c['long'];
		$desc_source = trim( preg_replace( '/\s+/', ' ', $desc_source ) );
		$meta = $desc_source ? mb_substr( $desc_source, 0, 155 ) : sprintf( '%s from %s — a %s worth checking out.', $c['name'], $brand, strtolower( $cat_sing ?: 'product' ) );
		if ( mb_strlen( $desc_source ) > 155 ) { $meta = rtrim( mb_substr( $meta, 0, 152 ) ) . '…'; }

		$kw_core = strtolower( trim( $cat_sing ?: $c['name'] ) );

		$kw_title = ucwords( $kw_core );
		$title    = $kw_title . ' | ' . $brand;
		if ( mb_strlen( $title ) > 60 ) {
			$title = mb_substr( $kw_title, 0, 60 - mb_strlen( $brand ) - 3 ) . ' | ' . $brand;
		}

		if ( stripos( $meta, $kw_core ) === false ) {
			$meta = ucfirst( $kw_core ) . ' from ' . $brand . ' — ' . lcfirst( $meta );
			if ( mb_strlen( $meta ) > 155 ) { $meta = rtrim( mb_substr( $meta, 0, 152 ) ) . '…'; }
		}

		// Descriptive alt text: "<product name> - <category> | <brand>", trimmed
		// to a sane length. No AI call needed — this is just the product's own name/category.
		$alt = trim( $c['name'] );
		if ( $cat_sing && stripos( $alt, $cat_sing ) === false ) {
			$alt .= ' - ' . $cat_sing;
		}
		$alt = trim( $alt );
		if ( mb_strlen( $alt ) > 125 ) { $alt = rtrim( mb_substr( $alt, 0, 122 ) ) . '…'; }

		return array(
			'name'             => '',
			'seo_title'        => $title,
			'meta_description' => $meta,
			'focus_keyword'    => $kw_core,
			'alt_text'         => $alt,
		);
	}

	/**
	 * AI suggestion via Stellar Content Studio's backend (see ECGB_Backend), text-only —
	 * no images — so this is a cheap call regardless of plan.
	 */
	private function ai_suggest( $product ) {
		$c = $this->product_context( $product );

		$user = "Product name: {$c['name']}\nCategory: {$c['category']}\nPrice ({$this->currency_code()}): {$c['price']}\n";
		if ( $c['short'] ) { $user .= "Short description: {$c['short']}\n"; }
		if ( $c['long'] )  { $user .= "Description: {$c['long']}\n"; }

		$model = get_option( 'ecgb_model', 'claude-sonnet-4-6' );

		// Same store-wide setting used by Generate Descriptions (see
		// ECGB_Claude) — sent along so the backend's word-analytics view
		// reflects SEO Tuning's AI suggestions too, regardless of whether
		// the (optional) custom system-prompt override below repeats it.
		$word_prefs = trim( (string) get_option( 'ecgb_word_prefs', '' ) );

		$body = ECGB_Backend::generate( array(
			'model'      => $model,
			'max_tokens' => 500,
			'system'     => get_option( 'ecgb_seo_system_prompt', $this->default_system_prompt() ),
			'messages'   => array( array( 'role' => 'user', 'content' => $user ) ),
		), 'text', $word_prefs );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$text = '';
		if ( ! empty( $body['content'] ) && is_array( $body['content'] ) ) {
			foreach ( $body['content'] as $block ) {
				if ( isset( $block['type'] ) && 'text' === $block['type'] ) { $text .= $block['text']; }
			}
		}
		$text = trim( preg_replace( '/^```(json)?|```$/m', '', trim( $text ) ) );
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'parse', __( 'Could not read the AI response.', 'stellar-content-studio-for-woocommerce' ) );
		}
		return array(
			'name'             => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'seo_title'        => isset( $data['seo_title'] ) ? sanitize_text_field( $data['seo_title'] ) : '',
			'meta_description' => isset( $data['meta_description'] ) ? sanitize_text_field( $data['meta_description'] ) : '',
			'focus_keyword'    => isset( $data['focus_keyword'] ) ? sanitize_text_field( $data['focus_keyword'] ) : '',
			'alt_text'         => isset( $data['alt_text'] ) ? sanitize_text_field( $data['alt_text'] ) : '',
		);
	}

	private function currency_code() {
		return function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
	}
}
