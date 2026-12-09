<?php
/**
 * Disclaimer text: default, per category, per post.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chooses and prints the disclaimer.
 */
class RVSR_Disclaimer {

	const META = '_rvsr_disclaimer';

	/**
	 * Default wording. Editable in the settings.
	 *
	 * @return string
	 */
	public static function default_text() {
		return __( 'This article is for general information only and is not medical advice. Talk to a qualified health professional about your own situation.', 'reviewed-and-sourced' );
	}

	/**
	 * Pick the text for a post: post override, then category template, then the default
	 * (the default only appears on posts that show a reviewer).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function resolve( $post_id ) {
		$own = trim( (string) get_post_meta( $post_id, self::META, true ) );
		if ( '' !== $own ) {
			return $own;
		}
		$settings = RVSR_Settings::get();
		$by_cat   = (array) $settings['disclaimer_cats'];
		foreach ( (array) get_the_category( $post_id ) as $term ) {
			if ( ! empty( $by_cat[ $term->term_id ] ) ) {
				return trim( (string) $by_cat[ $term->term_id ] );
			}
		}
		if ( empty( RVSR_Frontend::get_reviewers( $post_id ) ) ) {
			return '';
		}
		return trim( (string) $settings['disclaimer_default'] );
	}

	/**
	 * Front-end HTML.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function render( $post_id ) {
		$text = self::resolve( $post_id );
		if ( '' === $text ) {
			return '';
		}
		return '<aside class="rvsr-disclaimer" role="note"><p>' . nl2br( esc_html( $text ) ) . '</p></aside>';
	}
}
