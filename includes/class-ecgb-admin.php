<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ECGB_Admin {

	const CAP      = 'manage_woocommerce';
	const PER_PAGE = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_activation_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		add_action( 'wp_ajax_ecgb_generate', array( $this, 'ajax_generate' ) );
		add_action( 'wp_ajax_ecgb_get_draft', array( $this, 'ajax_get_draft' ) );
		add_action( 'wp_ajax_ecgb_save_draft', array( $this, 'ajax_save_draft' ) );
		add_action( 'wp_ajax_ecgb_apply', array( $this, 'ajax_apply' ) );
		add_action( 'wp_ajax_ecgb_create_product', array( $this, 'ajax_create_product' ) );
		add_action( 'wp_ajax_ecgb_activate_license', array( $this, 'ajax_activate_license' ) );
	}

	/* ---------------------------------- Menu ---------------------------------- */

	public function menu() {
		add_menu_page(
			'Stellar Content Studio', 'Stellar Content Studio', self::CAP,
			'ecgb-welcome', array( $this, 'render_welcome' ), 'dashicons-translation', 56
		);
		add_submenu_page( 'ecgb-welcome', esc_html__( 'Welcome', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'Welcome', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-welcome', array( $this, 'render_welcome' ) );
		add_submenu_page( 'ecgb-welcome', esc_html__( 'Generate Descriptions', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'Generate Descriptions', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-generator', array( $this, 'render_generator' ) );
		add_submenu_page( 'ecgb-welcome', esc_html__( 'Add Products', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'Add Products', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-add', array( $this, 'render_add' ) );
		add_submenu_page( 'ecgb-welcome', esc_html__( 'Word Preferences', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'Word Preferences', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-word-prefs', array( $this, 'render_word_prefs' ) );
		add_submenu_page( 'ecgb-welcome', esc_html__( 'Settings', 'stellar-content-studio-for-woocommerce' ), esc_html__( 'Settings', 'stellar-content-studio-for-woocommerce' ), self::CAP, 'ecgb-settings', array( $this, 'render_settings' ) );
	}

	/**
	 * Jump straight to the new "Welcome" screen right after activation, so the
	 * user lands somewhere useful (and visually onboarded) instead of the
	 * plugins list. Uses the standard transient-flag pattern (set on
	 * activation, consumed here) rather than redirecting on every admin_init.
	 */
	public function maybe_activation_redirect() {
		if ( ! get_transient( 'ecgb_activation_redirect' ) ) return;
		delete_transient( 'ecgb_activation_redirect' );

		// Don't hijack bulk-activate or a normal admin_init that isn't a plain page load.
		if ( ! is_admin() || wp_doing_ajax() || ( isset( $_GET['activate-multi'] ) ) ) return;
		if ( ! current_user_can( self::CAP ) ) return;

		wp_safe_redirect( admin_url( 'admin.php?page=ecgb-welcome' ) );
		exit;
	}

	public function register_settings() {
		register_setting( 'ecgb_settings', 'ecgb_model', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'claude-sonnet-4-6' ) );
		register_setting( 'ecgb_settings', 'ecgb_brand_voice', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
		register_setting( 'ecgb_settings', 'ecgb_word_prefs', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
		register_setting( 'ecgb_settings', 'ecgb_max_images', array( 'sanitize_callback' => 'absint', 'default' => 3 ) );
		register_setting( 'ecgb_settings', 'ecgb_secondary_lang', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'ar' ) );
		register_setting( 'ecgb_settings', 'ecgb_tone', array( 'sanitize_callback' => 'sanitize_key', 'default' => 'formal' ) );
		register_setting( 'ecgb_settings', 'ecgb_ar_register', array( 'sanitize_callback' => 'sanitize_key', 'default' => 'ammiya' ) );
		register_setting( 'ecgb_settings', 'ecgb_ar_dialect', array( 'sanitize_callback' => 'sanitize_key', 'default' => 'egyptian' ) );
		register_setting( 'ecgb_settings', 'ecgb_seo_ai_enabled', array( 'sanitize_callback' => 'absint', 'default' => 1 ) );
	}

	public function assets( $hook ) {
		$is_add        = ( false !== strpos( $hook, 'ecgb-add' ) );
		$is_settings   = ( false !== strpos( $hook, 'ecgb-settings' ) );
		$is_word_prefs = ( false !== strpos( $hook, 'ecgb-word-prefs' ) );
		$is_welcome    = ( false !== strpos( $hook, 'ecgb-welcome' ) );
		if ( false === strpos( $hook, 'ecgb-generator' ) && ! $is_add && ! $is_settings && ! $is_word_prefs && ! $is_welcome ) return;

		wp_enqueue_style( 'ecgb-admin', ECGB_URL . 'assets/admin.css', array(), ECGB_VERSION );

		if ( $is_welcome ) return; // Static page, no AJAX — the stylesheet above is all it needs.

		if ( $is_add ) {
			wp_enqueue_media(); // Media library picker for featured/gallery selection.
		}

		wp_enqueue_script( 'ecgb-admin', ECGB_URL . 'assets/admin.js', array( 'jquery', 'wp-i18n' ), ECGB_VERSION, true );
		// Lets admin.js's own wp.i18n.__() calls (status text, alerts, badges)
		// pick up translations once this plugin is hosted on WordPress.org —
		// no local languages/ path needed, WP resolves it from wp.org's own
		// translation packs the same way it does for readme.txt/PHP strings.
		wp_set_script_translations( 'ecgb-admin', 'stellar-content-studio-for-woocommerce' );
		$sec_lang = get_option( 'ecgb_secondary_lang', 'ar' );
		wp_localize_script( 'ecgb-admin', 'ECGB', array(
			'ajax'              => admin_url( 'admin-ajax.php' ),
			'nonce'             => wp_create_nonce( 'ecgb_nonce' ),
			'isPro'             => ECGB_License::is_pro(),
			'maxFree'           => ECGB_License::FREE_MAX_IMAGES,
			'translationActive' => ECGB_Translation::is_active(),
			'secLang'           => $sec_lang,
			'secLangName'       => ECGB_Translation::language_name( $sec_lang ),
			'secLangRtl'        => ECGB_Translation::is_rtl( $sec_lang ),
		) );
	}

	/* ----------------------------- Add Products page ----------------------------- */

	public function render_add() {
		if ( ! current_user_can( self::CAP ) ) return;

		$cat_dropdown = wp_dropdown_categories( array(
			'taxonomy'          => 'product_cat',
			'hide_empty'        => false,
			'echo'              => false,
			'name'              => 'ecgb_cat',
			'id'                => '',
			'class'             => 'ecgb-cat',
			'hierarchical'      => true,
			'show_option_none'  => esc_html__( '— Category (optional) —', 'stellar-content-studio-for-woocommerce' ),
			'option_none_value' => '0',
		) );
		?>
		<div class="wrap ecgb-wrap">
			<h1><?php esc_html_e( 'Stellar Content Studio — Add Products', 'stellar-content-studio-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php
				if ( ECGB_Translation::is_active() ) {
					/* translators: %s: secondary language name (e.g. Arabic) */
					printf(
						wp_kses(
							/* translators: 1: opening/closing <strong>/<em> tags are literal HTML, 2: secondary language name */
							__( 'One row per new product: name + images from the media library (price and category optional). <strong>Create products &amp; write descriptions</strong> creates each product as a <em>draft</em>, attaches the images, and generates its description, short description, and SEO keyword in English &amp; %s. Then review and publish from the Generate Descriptions page.', 'stellar-content-studio-for-woocommerce' ),
							array( 'strong' => array(), 'em' => array() )
						),
						esc_html( ECGB_Translation::language_name( get_option( 'ecgb_secondary_lang', 'ar' ) ) )
					);
				} else {
					echo wp_kses(
						__( 'One row per new product: name + images from the media library (price and category optional). <strong>Create products &amp; write descriptions</strong> creates each product as a <em>draft</em>, attaches the images, and generates its description, short description, and SEO keyword in English. Then review and publish from the Generate Descriptions page.', 'stellar-content-studio-for-woocommerce' ),
						array( 'strong' => array(), 'em' => array() )
					);
				}
				?>
			</p>
			<?php
			$remaining = ECGB_License::remaining();
			$quota     = ECGB_License::quota();
			$left_note = ( null !== $remaining && null !== $quota )
				/* translators: 1: generations remaining, 2: total monthly generation quota */
				? ' — ' . sprintf( '<strong>' . esc_html__( '%1$s of %2$s', 'stellar-content-studio-for-woocommerce' ) . '</strong> ' . esc_html__( 'generations left this month', 'stellar-content-studio-for-woocommerce' ), (int) $remaining, (int) $quota )
				: '';
			?>
			<?php if ( ! ECGB_License::is_pro() ) : ?>
				<p class="notice notice-info ecgb-plan-notice"><strong><?php esc_html_e( 'Free plan:', 'stellar-content-studio-for-woocommerce' ); ?></strong> <?php esc_html_e( 'generation uses the featured image only (resized automatically to keep it fast and free)', 'stellar-content-studio-for-woocommerce' ); ?><?php echo $left_note; // phpcs:ignore WordPress.Security.EscapeOutput ?>. <strong><?php esc_html_e( 'Upgrade to Pro', 'stellar-content-studio-for-woocommerce' ); ?></strong> <?php esc_html_e( 'to also use gallery images for more accurate descriptions.', 'stellar-content-studio-for-woocommerce' ); ?></p>
			<?php elseif ( null !== $remaining ) : ?>
				<p class="notice notice-info ecgb-plan-notice">
					<strong>
					<?php
					/* translators: %s: plan name (e.g. Subscription, Credits) */
					printf( esc_html__( '%s plan:', 'stellar-content-studio-for-woocommerce' ), esc_html( ucfirst( ECGB_License::plan_type() ) ) );
					?>
					</strong>
					<strong><?php echo (int) $remaining; ?></strong><?php echo ( 'subscription' === ECGB_License::plan_type() && $quota ) ? ' ' . sprintf( /* translators: %d: total monthly generation quota */ esc_html__( 'of %d', 'stellar-content-studio-for-woocommerce' ), (int) $quota ) : ''; ?> <?php esc_html_e( 'generations remaining.', 'stellar-content-studio-for-woocommerce' ); ?>
				</p>
			<?php endif; ?>

			<table class="widefat fixed ecgb-add-table" id="ecgb-add-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product name', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-media"><?php esc_html_e( 'Featured image', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-media-wide"><?php esc_html_e( 'Gallery', 'stellar-content-studio-for-woocommerce' ); ?> <?php if ( ! ECGB_License::is_pro() ) echo '<span class="ecgb-pro-tag">' . esc_html__( 'Pro', 'stellar-content-studio-for-woocommerce' ) . '</span>'; ?></th>
						<th class="ecgb-col-price"><?php /* translators: %s: currency code */ printf( esc_html__( 'Price (%s)', 'stellar-content-studio-for-woocommerce' ), esc_html( get_woocommerce_currency() ) ); ?></th>
						<th class="ecgb-col-cat"><?php esc_html_e( 'Category', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-status"><?php esc_html_e( 'Status', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-remove"></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>

			<p class="ecgb-add-actions">
				<button type="button" class="button" id="ecgb-add-row">+ <?php esc_html_e( 'Add row', 'stellar-content-studio-for-woocommerce' ); ?></button>
				<button type="button" class="button button-primary" id="ecgb-create-generate"><?php esc_html_e( 'Create products &amp; write descriptions', 'stellar-content-studio-for-woocommerce' ); ?></button>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-generator&ecgb_filter=pending' ) ); ?>" class="button" id="ecgb-goto-review" hidden><?php esc_html_e( 'Go to review queue →', 'stellar-content-studio-for-woocommerce' ); ?></a>
				<span id="ecgb-add-progress" class="ecgb-progress"></span>
			</p>

			<script type="text/template" id="ecgb-row-tpl">
				<tr class="ecgb-add-row">
					<td><input type="text" class="ecgb-name" placeholder="<?php echo esc_attr__( 'e.g. Layla Pleated Maxi Dress', 'stellar-content-studio-for-woocommerce' ); ?>"></td>
					<td class="ecgb-col-media">
						<button type="button" class="button ecgb-pick-featured"><?php esc_html_e( 'Choose', 'stellar-content-studio-for-woocommerce' ); ?></button>
						<input type="hidden" class="ecgb-featured-id" value="">
						<span class="ecgb-thumbs ecgb-featured-thumb"></span>
					</td>
					<td class="ecgb-col-media-wide">
						<button type="button" class="button ecgb-pick-gallery"><?php esc_html_e( 'Choose', 'stellar-content-studio-for-woocommerce' ); ?></button>
						<input type="hidden" class="ecgb-gallery-ids" value="">
						<span class="ecgb-thumbs ecgb-gallery-thumbs"></span>
					</td>
					<td class="ecgb-col-price"><input type="number" class="ecgb-price" min="0" step="0.01" placeholder="<?php echo esc_attr__( 'optional', 'stellar-content-studio-for-woocommerce' ); ?>"></td>
					<td class="ecgb-col-cat"><?php echo $cat_dropdown; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td class="ecgb-col-status ecgb-add-status">—</td>
					<td class="ecgb-col-remove"><button type="button" class="button-link-delete ecgb-remove-row" title="<?php echo esc_attr__( 'Remove row', 'stellar-content-studio-for-woocommerce' ); ?>">&times;</button></td>
				</tr>
			</script>
		</div>
		<?php
	}

	/* ------------------------------- Settings page ------------------------------- */

	public function render_settings() {
		if ( ! current_user_can( self::CAP ) ) return;
		$voice       = get_option( 'ecgb_brand_voice' );
		if ( '' === trim( (string) $voice ) ) $voice = ECGB_Claude::default_brand_voice();
		$sec_lang    = get_option( 'ecgb_secondary_lang', 'ar' );
		$tone        = get_option( 'ecgb_tone', 'formal' );
		$ar_register = get_option( 'ecgb_ar_register', 'ammiya' );
		$ar_dialect  = get_option( 'ecgb_ar_dialect', 'egyptian' );

		$status    = ECGB_Backend::status();
		$plan      = isset( $status['plan_type'] ) ? $status['plan_type'] : 'free';
		$remaining = isset( $status['remaining'] ) ? $status['remaining'] : null;
		$quota     = isset( $status['quota'] ) ? $status['quota'] : null;
		$blocked   = ! empty( $status['blocked'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Stellar Content Studio — Settings', 'stellar-content-studio-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php
				echo wp_kses(
					__( 'These settings apply across both <strong>Generate Descriptions</strong> and <strong>SEO Tuning</strong>.', 'stellar-content-studio-for-woocommerce' ),
					array( 'strong' => array() )
				);
				?>
			</p>

			<div class="card ecgb-license-box" style="max-width:640px;margin:1em 0;padding:0 1.5em 1em;">
				<h2><?php esc_html_e( 'License', 'stellar-content-studio-for-woocommerce' ); ?></h2>
				<?php if ( $blocked ) : ?>
					<div class="notice notice-error inline" style="padding:8px 12px;">
						<p><?php esc_html_e( "Your license isn't currently active. If a subscription payment failed or was cancelled, renew or resubscribe from your Lemon Squeezy customer portal, then activate the key again below.", 'stellar-content-studio-for-woocommerce' ); ?></p>
					</div>
				<?php elseif ( 'free' === $plan ) : ?>
					<p>
						<?php
						echo wp_kses( __( "You're on the <strong>Free plan</strong>", 'stellar-content-studio-for-woocommerce' ), array( 'strong' => array() ) );
						if ( null !== $remaining && null !== $quota ) {
							echo ' — ';
							/* translators: 1: generations remaining, 2: total monthly generation quota */
							printf( '<strong>' . esc_html__( '%1$s of %2$s', 'stellar-content-studio-for-woocommerce' ) . '</strong> ' . esc_html__( 'generations left this month', 'stellar-content-studio-for-woocommerce' ), (int) $remaining, (int) $quota );
						}
						?>
						<br><?php esc_html_e( "No API key needed — Stellar Content Studio's backend handles the AI connection for you.", 'stellar-content-studio-for-woocommerce' ); ?>
					</p>
				<?php else : ?>
					<p>
						<strong><?php echo ( 'subscription' === $plan ) ? esc_html__( 'Subscription plan active.', 'stellar-content-studio-for-woocommerce' ) : esc_html__( 'Credits plan active.', 'stellar-content-studio-for-woocommerce' ); ?></strong>
						<?php if ( null !== $remaining ) : ?>
							<strong><?php echo (int) $remaining; ?></strong><?php echo ( 'subscription' === $plan && $quota ) ? ' ' . sprintf( /* translators: %d: total monthly generation quota */ esc_html__( 'of %d', 'stellar-content-studio-for-woocommerce' ), (int) $quota ) : ''; ?> <?php echo ( 'subscription' === $plan ) ? esc_html__( 'generations remaining this period.', 'stellar-content-studio-for-woocommerce' ) : esc_html__( 'generations remaining.', 'stellar-content-studio-for-woocommerce' ); ?>
						<?php endif; ?>
					</p>
				<?php endif; ?>

				<p>
					<input type="text" id="ecgb-license-key" class="regular-text" placeholder="<?php echo esc_attr__( 'Paste your Stellar Content Studio license key', 'stellar-content-studio-for-woocommerce' ); ?>" value="<?php echo esc_attr( get_option( ECGB_Backend::OPT_LICENSE, '' ) ); ?>">
					<button type="button" class="button button-primary" id="ecgb-activate-license"><?php esc_html_e( 'Activate', 'stellar-content-studio-for-woocommerce' ); ?></button>
					<span id="ecgb-license-status" class="ecgb-license-status"></span>
				</p>
				<p class="description"><?php esc_html_e( 'Paste the license key from your Stellar Content Studio purchase confirmation email to unlock your paid plan.', 'stellar-content-studio-for-woocommerce' ); ?></p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'ecgb_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ecgb_brand_voice"><?php esc_html_e( 'Brand voice / context', 'stellar-content-studio-for-woocommerce' ); ?></label></th>
						<td>
							<textarea id="ecgb_brand_voice" name="ecgb_brand_voice" rows="5" class="large-text"><?php echo esc_textarea( $voice ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Sent with every generation. Describe the brand, tone, and audience.', 'stellar-content-studio-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Word preferences', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<td>
							<p class="description">
								<?php
								printf(
									wp_kses(
										/* translators: %s: URL to the Word Preferences settings page */
										__( 'Manage which words the AI should use (or avoid) in <a href="%s"><strong>Stellar Content Studio &rarr; Word Preferences</strong></a> — a simple "use this / instead of that" editor, no need to write any text rules by hand.', 'stellar-content-studio-for-woocommerce' ),
										array( 'a' => array( 'href' => array() ), 'strong' => array() )
									),
									esc_url( admin_url( 'admin.php?page=ecgb-word-prefs' ) )
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ecgb_max_images"><?php esc_html_e( 'Max images per product', 'stellar-content-studio-for-woocommerce' ); ?></label></th>
						<td>
							<?php if ( ECGB_License::is_pro() ) : ?>
								<input type="number" id="ecgb_max_images" name="ecgb_max_images" min="1" max="<?php echo (int) ECGB_License::PRO_MAX_IMAGES; ?>" value="<?php echo esc_attr( get_option( 'ecgb_max_images', 3 ) ); ?>">
								<p class="description"><?php esc_html_e( 'Featured image + gallery, in order. More images = better accuracy, higher cost per product.', 'stellar-content-studio-for-woocommerce' ); ?></p>
							<?php else : ?>
								<input type="number" value="1" disabled>
								<input type="hidden" name="ecgb_max_images" value="1">
								<p class="description">
									<?php esc_html_e( "Free plan: 1 photo per product, resized down before it's sent to keep generations fast and free.", 'stellar-content-studio-for-woocommerce' ); ?>
									<strong><?php esc_html_e( 'Upgrade to Pro', 'stellar-content-studio-for-woocommerce' ); ?></strong>
									<?php /* translators: %d: max number of photos on the Pro plan */ printf( esc_html__( 'to send up to %d full-size photos for more accurate results.', 'stellar-content-studio-for-woocommerce' ), (int) ECGB_License::PRO_MAX_IMAGES ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th colspan="2">
							<h2 style="margin:1.5em 0 0;"><?php esc_html_e( 'Translation', 'stellar-content-studio-for-woocommerce' ); ?></h2>
							<p class="description" style="font-weight:normal;">
								<?php
								printf(
									wp_kses(
										/* translators: %s: active translation plugin name, or a note that none is active */
										__( 'Every generation writes English <strong>and</strong> this language together — this is also what gets pushed into the translation (via %s) when you click Apply.', 'stellar-content-studio-for-woocommerce' ),
										array( 'strong' => array() )
									),
									ECGB_Translation::is_active() ? esc_html( ECGB_Translation::label() ) : esc_html__( 'WPML, Polylang, or TranslatePress — none is currently active', 'stellar-content-studio-for-woocommerce' )
								);
								?>
							</p>
						</th>
					</tr>
					<?php if ( ! ECGB_Translation::is_active() ) : ?>
					<tr>
						<td colspan="2">
							<div class="notice notice-info inline" style="margin:0 0 1em;padding:8px 12px;">
								<p>
									<?php
									echo wp_kses(
										__( '<strong>Single-language store:</strong> no multilingual plugin (WPML, Polylang, or TranslatePress) is active, so Stellar Content Studio generates and applies <strong>English content only</strong> — it doesn\'t spend on or ask you to review a translation that has nowhere to go. The Tone setting below still shapes that English content. Install and activate one of those three plugins to unlock the language/register options below.', 'stellar-content-studio-for-woocommerce' ),
										array( 'strong' => array() )
									);
									?>
								</p>
							</div>
						</td>
					</tr>
					<?php endif; ?>
					<?php if ( 'translatepress' === ECGB_Translation::active_provider() ) : ?>
					<tr>
						<td colspan="2">
							<div class="notice notice-info inline" style="margin:0 0 1em;padding:8px 12px;">
								<p>
									<?php
									printf(
										wp_kses(
											/* translators: 1 & 2: secondary language name (e.g. Arabic), repeated */
											__( '<strong>TranslatePress works differently:</strong> it translates your existing product page on the fly instead of creating a separate product, so Apply only writes the English content — there\'s no translated product for Stellar Content Studio to push the %1$s text into automatically. Either turn on TranslatePress\'s own <strong>Automatic Translation</strong> (Settings &rarr; Automatic Translation, needs a Google/DeepL key) so it translates the English content for you, or open the product in TranslatePress\'s <strong>Translate Page</strong> editor and paste in the %2$s text Stellar Content Studio generated in the Review screen.', 'stellar-content-studio-for-woocommerce' ),
											array( 'strong' => array() )
										),
										esc_html( ECGB_Translation::language_name( $sec_lang ) ),
										esc_html( ECGB_Translation::language_name( $sec_lang ) )
									);
									?>
								</p>
							</div>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tone', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<td>
							<label><input type="radio" name="ecgb_tone" value="formal" <?php checked( $tone, 'formal' ); ?>> <?php esc_html_e( 'Formal — polished, professional retail copy', 'stellar-content-studio-for-woocommerce' ); ?></label><br>
							<label><input type="radio" name="ecgb_tone" value="casual" <?php checked( $tone, 'casual' ); ?>> <?php esc_html_e( 'Casual — friendly, conversational', 'stellar-content-studio-for-woocommerce' ); ?></label>
							<p class="description"><?php echo ECGB_Translation::is_active() ? esc_html__( 'Applies to both English and the translated language.', 'stellar-content-studio-for-woocommerce' ) : esc_html__( 'Applies to the English content (no translation is active — see above).', 'stellar-content-studio-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<?php if ( ECGB_Translation::is_active() ) : ?>
					<tr>
						<th scope="row"><label for="ecgb_secondary_lang"><?php esc_html_e( 'Translate into', 'stellar-content-studio-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" id="ecgb_secondary_lang" name="ecgb_secondary_lang" class="small-text" value="<?php echo esc_attr( $sec_lang ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: 1: example language codes, literal <code> tags, 2: resolved language name shown throughout the plugin */
									wp_kses( __( 'Language code as WPML/Polylang/TranslatePress defines it (e.g. <code>ar</code>, <code>fr</code>, <code>de</code>). Default <code>ar</code>. Shown as "%s" throughout the plugin.', 'stellar-content-studio-for-woocommerce' ), array( 'code' => array() ) ),
									esc_html( ECGB_Translation::language_name( $sec_lang ) )
								);
								?>
							</p>
						</td>
					</tr>
					<?php endif; ?>
					<?php if ( ECGB_Translation::is_active() && 'ar' === $sec_lang ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Arabic style', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<td>
							<label><input type="radio" name="ecgb_ar_register" value="fusha" <?php checked( $ar_register, 'fusha' ); ?>> <?php esc_html_e( 'فصحى — Modern Standard Arabic', 'stellar-content-studio-for-woocommerce' ); ?></label><br>
							<label><input type="radio" name="ecgb_ar_register" value="ammiya" <?php checked( $ar_register, 'ammiya' ); ?>> <?php esc_html_e( 'عامية — Colloquial', 'stellar-content-studio-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( "Only shown when translating into Arabic — most languages don't have this distinction.", 'stellar-content-studio-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ecgb_ar_dialect"><?php esc_html_e( 'Arabic dialect', 'stellar-content-studio-for-woocommerce' ); ?></label></th>
						<td>
							<select id="ecgb_ar_dialect" name="ecgb_ar_dialect">
								<option value="egyptian" <?php selected( $ar_dialect, 'egyptian' ); ?>><?php esc_html_e( 'Egyptian', 'stellar-content-studio-for-woocommerce' ); ?></option>
								<option value="gulf" <?php selected( $ar_dialect, 'gulf' ); ?>><?php esc_html_e( 'Gulf (Khaleeji)', 'stellar-content-studio-for-woocommerce' ); ?></option>
								<option value="levantine" <?php selected( $ar_dialect, 'levantine' ); ?>><?php esc_html_e( 'Levantine', 'stellar-content-studio-for-woocommerce' ); ?></option>
								<option value="maghrebi" <?php selected( $ar_dialect, 'maghrebi' ); ?>><?php esc_html_e( 'Maghrebi (North African)', 'stellar-content-studio-for-woocommerce' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Flavors word choice whether فصحى or عامية is selected. Default: Egyptian.', 'stellar-content-studio-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'SEO Tuning — AI suggestions', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<td>
							<?php if ( ECGB_License::is_pro() ) : ?>
								<label><input type="checkbox" id="ecgb_seo_ai_enabled" name="ecgb_seo_ai_enabled" value="1" <?php checked( get_option( 'ecgb_seo_ai_enabled', 1 ), 1 ); ?>> <?php esc_html_e( 'Use AI to write SEO Tuning suggestions (uses the API key above)', 'stellar-content-studio-for-woocommerce' ); ?></label>
								<p class="description"><?php esc_html_e( 'Off = the free built-in suggestion mode (no API call) is used instead.', 'stellar-content-studio-for-woocommerce' ); ?></p>
							<?php else : ?>
								<label><input type="checkbox" disabled> <?php esc_html_e( 'Use AI to write SEO Tuning suggestions', 'stellar-content-studio-for-woocommerce' ); ?></label>
								<p class="description"><?php esc_html_e( 'Free plan uses built-in suggestions only (no API cost).', 'stellar-content-studio-for-woocommerce' ); ?> <strong><?php esc_html_e( 'Upgrade to Pro', 'stellar-content-studio-for-woocommerce' ); ?></strong> <?php esc_html_e( 'to turn on AI-written SEO suggestions.', 'stellar-content-studio-for-woocommerce' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* --------------------------- Word Preferences page --------------------------- */

	/**
	 * A friendlier editor for `ecgb_word_prefs` — the same freeform, one-rule-
	 * per-line, any-language text this option has always stored (still what
	 * ECGB_Claude / ECGB_SEO read, and still what the backend's admin
	 * dashboard tallies line-by-line for its "most common word-preference
	 * rules" analytics) — nothing about storage or consumption changes here,
	 * only how the store owner edits it.
	 *
	 * Most rules already follow a "use X instead of Y[, Z…]" shape, so this
	 * page renders those as structured rows (a "use this" field and an
	 * "instead of" field) via JS, which then serializes back into the exact
	 * same text format on save. Any existing line that doesn't fit that
	 * shape (e.g. "avoid the word … — say … instead") is preserved verbatim
	 * in a small "Other rules" text box underneath, so nothing a store owner
	 * already typed is ever lost by switching to this editor.
	 */
	public function render_word_prefs() {
		if ( ! current_user_can( self::CAP ) ) return;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Stellar Content Studio — Word Preferences', 'stellar-content-studio-for-woocommerce' ); ?></h1>
			<p class="description">
				<?php
				echo wp_kses(
					__( 'Tell the AI which word to use instead of which alternatives — for example, which Arabic word for "skirt" your shoppers actually search for. Applies to both <strong>Generate Descriptions</strong> and <strong>SEO Tuning</strong>\'s AI suggestions. Leave empty for no preference.', 'stellar-content-studio-for-woocommerce' ),
					array( 'strong' => array() )
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'ecgb_settings' ); ?>

				<table class="wp-list-table widefat fixed striped ecgb-wp-table" id="ecgb-wp-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Use this word / phrase', 'stellar-content-studio-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Instead of (comma-separated if more than one)', 'stellar-content-studio-for-woocommerce' ); ?></th>
							<th class="ecgb-col-remove"></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
				<p><button type="button" class="button" id="ecgb-wp-add-row">+ <?php esc_html_e( 'Add rule', 'stellar-content-studio-for-woocommerce' ); ?></button></p>

				<h2><?php esc_html_e( 'Other rules', 'stellar-content-studio-for-woocommerce' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Anything that doesn\'t fit the "use this instead of that" shape — freeform, one rule per line, any language.', 'stellar-content-studio-for-woocommerce' ); ?></p>
				<textarea id="ecgb-wp-other" rows="4" class="large-text" placeholder="<?php echo esc_attr__( 'avoid the word "cheap" — say "affordable" instead', 'stellar-content-studio-for-woocommerce' ); ?>"></textarea>

				<!-- The actual saved option — kept in sync with the rows/textarea above by admin.js, submitted as-is. -->
				<textarea id="ecgb_word_prefs" name="ecgb_word_prefs" style="display:none"><?php echo esc_textarea( get_option( 'ecgb_word_prefs', '' ) ); ?></textarea>

				<script type="text/html" id="ecgb-wp-row-tpl">
					<tr class="ecgb-wp-row">
						<td><input type="text" class="ecgb-wp-use" placeholder="<?php echo esc_attr__( 'e.g. جيبة', 'stellar-content-studio-for-woocommerce' ); ?>"></td>
						<td><input type="text" class="ecgb-wp-instead" placeholder="<?php echo esc_attr__( 'e.g. سكيرت, جونلة', 'stellar-content-studio-for-woocommerce' ); ?>"></td>
						<td class="ecgb-col-remove"><button type="button" class="button-link-delete ecgb-wp-remove-row" title="<?php echo esc_attr__( 'Remove rule', 'stellar-content-studio-for-woocommerce' ); ?>">&times;</button></td>
					</tr>
				</script>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* -------------------------------- Welcome page -------------------------------- */

	public function render_welcome() {
		if ( ! current_user_can( self::CAP ) ) return;

		$remaining = ECGB_License::remaining();
		$quota     = ECGB_License::quota();
		?>
		<div class="wrap ecgb-wrap ecgb-welcome-page">
			<?php
			// A plain <h1> here (same convention as every other screen in this
			// plugin) matters for more than consistency: other plugins' own admin
			// notices (e.g. the Freemius SDK used by our RTL Layout Fixer plugin)
			// locate the page's first heading via JS and insert themselves right
			// after it. Without a real <h1>, that script fell back to the <h2>
			// inside the hero box below and rendered its notice nested inside it.
			?>
			<h1><?php esc_html_e( 'Stellar Content Studio', 'stellar-content-studio-for-woocommerce' ); ?></h1>

			<div class="ecgb-welcome-hero">
				<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
				<div>
					<p class="ecgb-welcome-title"><?php esc_html_e( 'Welcome! Let\'s generate your first AI product description.', 'stellar-content-studio-for-woocommerce' ); ?></p>
					<p><?php esc_html_e( 'AI product descriptions and SEO content for your WooCommerce store — free, no AI API key, nothing to configure.', 'stellar-content-studio-for-woocommerce' ); ?></p>
				</div>
			</div>

			<div class="ecgb-welcome-steps">
				<div class="ecgb-welcome-step">
					<span class="ecgb-step-num">1</span>
					<h3><?php esc_html_e( 'Select products', 'stellar-content-studio-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Pick existing products on the Generate Descriptions page, or add new ones with just a name and a photo.', 'stellar-content-studio-for-woocommerce' ); ?></p>
				</div>
				<div class="ecgb-welcome-step">
					<span class="ecgb-step-num">2</span>
					<h3><?php esc_html_e( 'Write Description', 'stellar-content-studio-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'One click generates the long description, short description, and an SEO focus keyword.', 'stellar-content-studio-for-woocommerce' ); ?></p>
				</div>
				<div class="ecgb-welcome-step">
					<span class="ecgb-step-num">3</span>
					<h3><?php esc_html_e( 'Review & Apply', 'stellar-content-studio-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Edit the draft if you like, then Apply to save it to the product.', 'stellar-content-studio-for-woocommerce' ); ?></p>
				</div>
			</div>

			<?php if ( null !== $remaining && null !== $quota && ! ECGB_License::is_pro() ) : ?>
				<p class="notice notice-info ecgb-plan-notice">
					<strong>
					<?php
					/* translators: 1: generations remaining, 2: total monthly generation quota */
					printf( esc_html__( '%1$s of %2$s', 'stellar-content-studio-for-woocommerce' ), (int) $remaining, (int) $quota );
					?>
					</strong>
					<?php esc_html_e( 'free generations left this month.', 'stellar-content-studio-for-woocommerce' ); ?>
				</p>
			<?php else : ?>
				<p class="notice notice-info ecgb-plan-notice">
					<?php esc_html_e( 'Your free plan is ready to use right now — no sign-up, no API key.', 'stellar-content-studio-for-woocommerce' ); ?>
				</p>
			<?php endif; ?>

			<p class="ecgb-welcome-cta">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-generator' ) ); ?>" class="button button-primary button-hero">
					<?php esc_html_e( 'Get Started', 'stellar-content-studio-for-woocommerce' ); ?> &rarr;
				</a>
			</p>

			<p class="ecgb-welcome-links">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-add' ) ); ?>"><?php esc_html_e( 'Add Products', 'stellar-content-studio-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-word-prefs' ) ); ?>"><?php esc_html_e( 'Word Preferences', 'stellar-content-studio-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'stellar-content-studio-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/* ------------------------------- Generator page ------------------------------- */

	public function render_generator() {
		if ( ! current_user_can( self::CAP ) ) return;

		$filter = isset( $_GET['ecgb_filter'] ) ? sanitize_key( $_GET['ecgb_filter'] ) : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;

		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $search ) $args['s'] = $search;

		if ( 'pending' === $filter ) {
			$args['meta_query'] = array( array( 'key' => '_ecgb_status', 'value' => 'pending' ) );
		} elseif ( 'applied' === $filter ) {
			$args['meta_query'] = array( array( 'key' => '_ecgb_status', 'value' => 'applied' ) );
		} elseif ( 'missing' === $filter ) {
			add_filter( 'posts_where', array( $this, 'where_empty_content' ) );
		}

		$query = new WP_Query( $args );

		if ( 'missing' === $filter ) {
			remove_filter( 'posts_where', array( $this, 'where_empty_content' ) );
		}

		$base_url   = admin_url( 'admin.php?page=ecgb-generator' );
		$translates = ECGB_Translation::is_active();
		$sec_name   = ECGB_Translation::language_name( get_option( 'ecgb_secondary_lang', 'ar' ) );
		?>
		<div class="wrap ecgb-wrap">
			<h1><?php esc_html_e( 'Stellar Content Studio — Generate Descriptions', 'stellar-content-studio-for-woocommerce' ); ?></h1>

			<?php
			// Quota is only known once this site has registered with the backend,
			// which only happens on its first real generation — so a brand-new
			// site (exactly who needs this guidance most) will see $gen_remaining
			// as null. The "Start here" line must not be hidden behind that; only
			// the quota sentence at the end is conditional on knowing it.
			$gen_remaining = ECGB_License::remaining();
			$gen_quota     = ECGB_License::quota();
			?>
			<p class="notice notice-info ecgb-plan-notice">
				<strong><?php esc_html_e( 'Start here:', 'stellar-content-studio-for-woocommerce' ); ?></strong>
				<?php esc_html_e( 'tick one or more products in the table below, then click "Write Descriptions for Selected" — free, no setup or API key needed.', 'stellar-content-studio-for-woocommerce' ); ?>
				<?php if ( ! ECGB_License::is_pro() && null !== $gen_remaining && null !== $gen_quota ) : ?>
					<strong>
					<?php
					/* translators: 1: generations remaining, 2: total monthly generation quota */
					printf( esc_html__( '%1$s of %2$s', 'stellar-content-studio-for-woocommerce' ), (int) $gen_remaining, (int) $gen_quota );
					?>
					</strong>
					<?php esc_html_e( 'free generations left this month.', 'stellar-content-studio-for-woocommerce' ); ?>
				<?php endif; ?>
			</p>

			<?php if ( $translates ) : ?>
			<p class="description">
				<?php
				printf(
					wp_kses(
						/* translators: 1 & 2: secondary language name (e.g. Arabic), 3: active translation plugin name */
						__( 'This writes each product\'s <strong>long description, short description, and SEO focus keyword</strong> (Rank Math) — in English and %1$s — from its name and photos. Select products &rarr; <strong>Write Description</strong> &rarr; review &amp; edit the English and %2$s drafts &rarr; <strong>Apply</strong>. Applying saves the English content to the product, creates/updates the translation via %3$s, and sets the Rank Math focus keyword on both.', 'stellar-content-studio-for-woocommerce' ),
						array( 'strong' => array() )
					),
					esc_html( $sec_name ),
					esc_html( $sec_name ),
					esc_html( ECGB_Translation::label() )
				);
				?>
			</p>
			<?php else : ?>
			<p class="description">
				<?php
				echo wp_kses(
					__( 'This writes each product\'s <strong>long description, short description, and SEO focus keyword</strong> (Rank Math) — in English only, since no multilingual plugin (WPML, Polylang, or TranslatePress) is active — from its name and photos. Select products &rarr; <strong>Write Description</strong> &rarr; review &amp; edit the draft &rarr; <strong>Apply</strong>. Applying saves the content to the product and sets the Rank Math focus keyword.', 'stellar-content-studio-for-woocommerce' ),
					array( 'strong' => array() )
				);
				?>
			</p>
			<?php endif; ?>

			<form method="get" class="ecgb-toolbar">
				<input type="hidden" name="page" value="ecgb-generator">
				<select name="ecgb_filter">
					<option value="all" <?php selected( $filter, 'all' ); ?>><?php esc_html_e( 'All products', 'stellar-content-studio-for-woocommerce' ); ?></option>
					<option value="missing" <?php selected( $filter, 'missing' ); ?>><?php esc_html_e( 'Missing long description', 'stellar-content-studio-for-woocommerce' ); ?></option>
					<option value="pending" <?php selected( $filter, 'pending' ); ?>><?php esc_html_e( 'Pending review', 'stellar-content-studio-for-woocommerce' ); ?></option>
					<option value="applied" <?php selected( $filter, 'applied' ); ?>><?php esc_html_e( 'Applied', 'stellar-content-studio-for-woocommerce' ); ?></option>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo esc_attr__( 'Search products…', 'stellar-content-studio-for-woocommerce' ); ?>">
				<button class="button"><?php esc_html_e( 'Filter', 'stellar-content-studio-for-woocommerce' ); ?></button>
				<span class="ecgb-toolbar-right">
					<button type="button" class="button button-primary" id="ecgb-generate-selected"><?php esc_html_e( 'Write Descriptions for Selected', 'stellar-content-studio-for-woocommerce' ); ?></button>
					<span id="ecgb-progress" class="ecgb-progress"></span>
				</span>
			</form>

			<table class="wp-list-table widefat fixed striped ecgb-table">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="ecgb-check-all"></td>
						<th class="ecgb-col-thumb"><?php esc_html_e( 'Image', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Product', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-status"><?php esc_html_e( 'Post status', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-status"><?php esc_html_e( 'Content status', 'stellar-content-studio-for-woocommerce' ); ?></th>
						<th class="ecgb-col-actions"><?php esc_html_e( 'Actions', 'stellar-content-studio-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( $query->have_posts() ) : while ( $query->have_posts() ) : $query->the_post();
					$pid     = get_the_ID();
					$product = wc_get_product( $pid );
					if ( ! $product ) continue;
					$status    = get_post_meta( $pid, '_ecgb_status', true );
					$has_draft = (bool) get_post_meta( $pid, '_ecgb_draft', true );
					?>
					<tr data-id="<?php echo esc_attr( $pid ); ?>">
						<th class="check-column"><input type="checkbox" class="ecgb-check" value="<?php echo esc_attr( $pid ); ?>"></th>
						<td class="ecgb-col-thumb"><?php echo $product->get_image( array( 48, 48 ) ); ?></td>
						<td>
							<strong><?php echo esc_html( $product->get_name() ); ?></strong><br>
							<a href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>" target="_blank"><?php esc_html_e( 'Edit', 'stellar-content-studio-for-woocommerce' ); ?></a> ·
							<a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'stellar-content-studio-for-woocommerce' ); ?></a>
						</td>
						<td><?php echo esc_html( get_post_status( $pid ) ); ?></td>
						<td class="ecgb-status-cell">
							<?php
							if ( 'applied' === $status )      echo '<span class="ecgb-badge ecgb-badge-applied">' . esc_html__( 'Applied', 'stellar-content-studio-for-woocommerce' ) . '</span>';
							elseif ( 'pending' === $status )  echo '<span class="ecgb-badge ecgb-badge-pending">' . esc_html__( 'Pending review', 'stellar-content-studio-for-woocommerce' ) . '</span>';
							else                              echo '<span class="ecgb-badge">' . esc_html__( 'No draft', 'stellar-content-studio-for-woocommerce' ) . '</span>';
							?>
						</td>
						<td class="ecgb-col-actions">
							<button type="button" class="button ecgb-generate-one"><?php echo $has_draft ? esc_html__( 'Rewrite Description', 'stellar-content-studio-for-woocommerce' ) : esc_html__( 'Write Description', 'stellar-content-studio-for-woocommerce' ); ?></button>
							<button type="button" class="button ecgb-review-btn" <?php disabled( ! $has_draft ); ?>><?php esc_html_e( 'Review', 'stellar-content-studio-for-woocommerce' ); ?></button>
						</td>
					</tr>
					<tr class="ecgb-review-row" data-id="<?php echo esc_attr( $pid ); ?>" hidden>
						<td colspan="6"><div class="ecgb-review-panel"></div></td>
					</tr>
				<?php endwhile; wp_reset_postdata(); else : ?>
					<tr><td colspan="6">
						<?php if ( 'all' === $filter && '' === $search ) : ?>
							<p style="margin:1em 0;">
								<?php esc_html_e( "You don't have any products yet.", 'stellar-content-studio-for-woocommerce' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=ecgb-add' ) ); ?>"><?php esc_html_e( 'Add your first product', 'stellar-content-studio-for-woocommerce' ); ?></a>
								<?php esc_html_e( 'and Stellar Content Studio will write its description for you automatically.', 'stellar-content-studio-for-woocommerce' ); ?>
							</p>
						<?php else : ?>
							<?php esc_html_e( 'No products found for this filter.', 'stellar-content-studio-for-woocommerce' ); ?>
						<?php endif; ?>
					</td></tr>
				<?php endif; ?>
				</tbody>
			</table>

			<?php
			$total_pages = (int) $query->max_num_pages;
			if ( $total_pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo paginate_links( array(
					'base'    => add_query_arg( array( 'paged' => '%#%', 'ecgb_filter' => $filter, 's' => $search ), $base_url ),
					'format'  => '',
					'current' => $paged,
					'total'   => $total_pages,
				) );
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	public function where_empty_content( $where ) {
		global $wpdb;
		return $where . " AND TRIM({$wpdb->posts}.post_content) = '' ";
	}

	/* ---------------------------------- AJAX ---------------------------------- */

	private function guard() {
		check_ajax_referer( 'ecgb_nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'stellar-content-studio-for-woocommerce' ) ), 403 );
		}
	}

	public function ajax_generate() {
		$this->guard();
		$pid = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;

		$data = ECGB_Claude::generate( $pid );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}

		update_post_meta( $pid, '_ecgb_draft', wp_slash( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) );
		update_post_meta( $pid, '_ecgb_status', 'pending' );
		update_post_meta( $pid, '_ecgb_generated_at', current_time( 'mysql' ) );

		wp_send_json_success( array( 'draft' => $data ) );
	}

	public function ajax_create_product() {
		$this->guard();

		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce is not active.', 'stellar-content-studio-for-woocommerce' ) ) );
		}

		$name     = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$featured = isset( $_POST['featured_id'] ) ? (int) $_POST['featured_id'] : 0;
		$price    = isset( $_POST['price'] ) ? trim( (string) wp_unslash( $_POST['price'] ) ) : '';
		$cat_id   = isset( $_POST['cat_id'] ) ? (int) $_POST['cat_id'] : 0;

		$gallery = array();
		if ( isset( $_POST['gallery_ids'] ) ) {
			$gallery = array_filter( array_map( 'intval', explode( ',', (string) wp_unslash( $_POST['gallery_ids'] ) ) ) );
		}

		if ( '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Product name is required.', 'stellar-content-studio-for-woocommerce' ) ) );
		}
		if ( ! $featured && $gallery ) {
			$featured = array_shift( $gallery ); // First gallery image becomes featured.
		}
		if ( ! $featured ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one image (featured or gallery).', 'stellar-content-studio-for-woocommerce' ) ) );
		}

		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'draft' );
		$product->set_image_id( $featured );
		if ( $gallery ) {
			$product->set_gallery_image_ids( $gallery );
		}
		if ( '' !== $price && is_numeric( $price ) ) {
			$product->set_regular_price( wc_format_decimal( $price ) );
		}
		if ( $cat_id > 0 ) {
			$product->set_category_ids( array( $cat_id ) );
		}

		$pid = $product->save();
		if ( ! $pid ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce could not create the product.', 'stellar-content-studio-for-woocommerce' ) ) );
		}

		// Make sure the new product is registered in the site's default language,
		// so the translation is created against the right source — whichever
		// multilingual plugin (WPML or Polylang) is actually active.
		switch ( ECGB_Translation::active_provider() ) {
			case 'wpml':
				$default = apply_filters( 'wpml_default_language', null );
				if ( $default ) {
					do_action( 'wpml_set_element_language_details', array(
						'element_id'    => $pid,
						'element_type'  => 'post_product',
						'trid'          => false,
						'language_code' => $default,
					) );
				}
				break;
			case 'polylang':
				if ( function_exists( 'pll_default_language' ) && function_exists( 'pll_set_post_language' ) ) {
					$default = pll_default_language();
					if ( $default ) {
						pll_set_post_language( $pid, $default );
					}
				}
				break;
		}

		wp_send_json_success( array(
			'product_id' => $pid,
			'edit_link'  => get_edit_post_link( $pid, 'raw' ),
		) );
	}

	public function ajax_activate_license() {
		$this->guard();
		$key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';

		$result = ECGB_Backend::activate_license( $key );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array(
			'message'   => __( 'License activated.', 'stellar-content-studio-for-woocommerce' ),
			'plan_type' => $result['plan_type'],
			'remaining' => $result['remaining'],
		) );
	}

	public function ajax_get_draft() {
		$this->guard();
		$pid   = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$draft = json_decode( (string) get_post_meta( $pid, '_ecgb_draft', true ), true );
		if ( ! $draft ) {
			wp_send_json_error( array( 'message' => __( 'No draft stored for this product.', 'stellar-content-studio-for-woocommerce' ) ) );
		}
		wp_send_json_success( array( 'draft' => $draft, 'status' => get_post_meta( $pid, '_ecgb_status', true ) ) );
	}

	private function collect_fields() {
		$f = array();
		$f['en_long']  = isset( $_POST['en_long'] ) ? wp_kses_post( wp_unslash( $_POST['en_long'] ) ) : '';
		$f['en_short'] = isset( $_POST['en_short'] ) ? wp_kses_post( wp_unslash( $_POST['en_short'] ) ) : '';
		$f['en_kw']    = isset( $_POST['en_kw'] ) ? sanitize_text_field( wp_unslash( $_POST['en_kw'] ) ) : '';
		$f['ar_title'] = isset( $_POST['ar_title'] ) ? sanitize_text_field( wp_unslash( $_POST['ar_title'] ) ) : '';
		$f['ar_long']  = isset( $_POST['ar_long'] ) ? wp_kses_post( wp_unslash( $_POST['ar_long'] ) ) : '';
		$f['ar_short'] = isset( $_POST['ar_short'] ) ? wp_kses_post( wp_unslash( $_POST['ar_short'] ) ) : '';
		$f['ar_kw']    = isset( $_POST['ar_kw'] ) ? sanitize_text_field( wp_unslash( $_POST['ar_kw'] ) ) : '';
		return $f;
	}

	public function ajax_save_draft() {
		$this->guard();
		$pid = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$f   = $this->collect_fields();

		$draft = array(
			'en' => array(
				'long_description'  => $f['en_long'],
				'short_description' => $f['en_short'],
				'focus_keyword'     => $f['en_kw'],
			),
			'ar' => array(
				'title'             => $f['ar_title'],
				'long_description'  => $f['ar_long'],
				'short_description' => $f['ar_short'],
				'focus_keyword'     => $f['ar_kw'],
			),
		);
		update_post_meta( $pid, '_ecgb_draft', wp_slash( wp_json_encode( $draft, JSON_UNESCAPED_UNICODE ) ) );
		update_post_meta( $pid, '_ecgb_status', 'pending' );

		wp_send_json_success( array( 'message' => __( 'Draft saved.', 'stellar-content-studio-for-woocommerce' ) ) );
	}

	public function ajax_apply() {
		$this->guard();
		$pid     = isset( $_POST['product_id'] ) ? (int) $_POST['product_id'] : 0;
		$publish = ! empty( $_POST['publish'] ) && '1' === $_POST['publish'];
		$f       = $this->collect_fields();

		// Single-language stores (no WPML/Polylang/TranslatePress active) only
		// ever get an English draft — don't demand a translated field that was
		// never generated and has nowhere to go.
		if ( ECGB_Translation::is_active() ) {
			if ( '' === trim( $f['en_long'] ) || '' === trim( $f['ar_long'] ) ) {
				$sec_name = ECGB_Translation::language_name( get_option( 'ecgb_secondary_lang', 'ar' ) );
				/* translators: %s: secondary language name (e.g. Arabic) */
				wp_send_json_error( array( 'message' => sprintf( __( 'Both English and %s long descriptions are required before applying.', 'stellar-content-studio-for-woocommerce' ), $sec_name ) ) );
			}
		} elseif ( '' === trim( $f['en_long'] ) ) {
			wp_send_json_error( array( 'message' => __( 'An English long description is required before applying.', 'stellar-content-studio-for-woocommerce' ) ) );
		}

		// Persist amended version as the draft of record first.
		$_POST['en_long'] = $f['en_long']; // already collected; save below.
		$draft = array(
			'en' => array( 'long_description' => $f['en_long'], 'short_description' => $f['en_short'], 'focus_keyword' => $f['en_kw'] ),
			'ar' => array( 'title' => $f['ar_title'], 'long_description' => $f['ar_long'], 'short_description' => $f['ar_short'], 'focus_keyword' => $f['ar_kw'] ),
		);
		update_post_meta( $pid, '_ecgb_draft', wp_slash( wp_json_encode( $draft, JSON_UNESCAPED_UNICODE ) ) );

		$result = ECGB_Translation::apply( $pid, $f, $publish );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( $result['ar_id'] ) {
			$message = $publish ? __( 'Applied & published (EN + translation).', 'stellar-content-studio-for-woocommerce' ) : __( 'Applied to drafts (EN + translation).', 'stellar-content-studio-for-woocommerce' );
		} else {
			$message = $publish
				? __( 'Applied & published (English only — no separate translated product was created; see Settings → Translation).', 'stellar-content-studio-for-woocommerce' )
				: __( 'Applied to drafts (English only — no separate translated product was created; see Settings → Translation).', 'stellar-content-studio-for-woocommerce' );
		}

		wp_send_json_success( array(
			'message' => $message,
			'ar_id'   => $result['ar_id'],
		) );
	}
}
