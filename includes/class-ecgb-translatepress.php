<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * TranslatePress support — architecturally different from WPML and Polylang,
 * so this class does NOT work like ECGB_WPML / ECGB_Polylang.
 *
 * WPML and Polylang keep one WordPress post per language, linked together —
 * that model is what get_or_create_translation() exists to serve for them:
 * find or create the linked post, hand back its ID, and the caller writes
 * translated content straight into it.
 *
 * TranslatePress keeps a SINGLE post and translates it dynamically at
 * render time, either via its own automatic machine-translation (Google/
 * DeepL, cached in its own dictionary tables) or via strings entered in its
 * visual "Translate Page" editor. There is no separate post to create, and
 * TranslatePress does not publish a documented, stable PHP API for
 * third-party plugins to write translated strings into that dictionary the
 * way WPML and Polylang do for post translations — its dictionary/editor
 * are treated as TranslatePress's own internal implementation, not a public
 * integration point. Writing into it directly would mean depending on
 * undocumented internals that can change without notice between
 * TranslatePress versions, which is a bad trade for a "push once and
 * forget" plugin integration.
 *
 * So: get_or_create_translation() always returns null here — the caller
 * (ECGB_Translation::apply()) treats that exactly like "no translation
 * needed to be created," applies the English content normally, and leaves
 * the {$lang} version to whichever of these you use:
 *
 *  - TranslatePress's own Automatic Translation (Settings → Automatic
 *    Translation, needs a Google Translate or DeepL API key) — translates
 *    the English content on the fly, no action needed here.
 *  - TranslatePress's visual "Translate Page" editor — open the product
 *    page in the target language and paste in the AI-written text from
 *    Stellar Content Studio's Review screen by hand.
 */
class ECGB_TranslatePress {

	/**
	 * @return null Always — see class doc comment above.
	 */
	public static function get_or_create_translation( $product_id, $lang ) {
		return null;
	}
}
