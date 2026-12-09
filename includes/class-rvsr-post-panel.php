<?php
/**
 * Per-post review panel (who reviewed, when, next review).
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta box and meta registration for reviewed posts.
 */
class RVSR_Post_Panel {

	const META_REVIEWERS = '_rvsr_reviewer_ids';
	const META_REVIEWED  = '_rvsr_reviewed_date';
	const META_NEXT      = '_rvsr_next_review';
	const META_WRITTEN   = '_rvsr_written_by';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Sanitize a Y-m-d date; empty string when invalid.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$date = date_create_from_format( '!Y-m-d', $value );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			return '';
		}
		return $value;
	}

	/**
	 * Sanitize a list of reviewer IDs, keeping only real reviewers.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	public static function sanitize_ids( $value ) {
		$ids = array_unique( array_filter( array_map( 'absint', (array) $value ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			if ( RVSR_Reviewer::POST_TYPE === get_post_type( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Register post meta for the chosen post types.
	 *
	 * @return void
	 */
	public static function register_meta() {
		$auth = array( 'RVSR_Reviewer', 'can_review_meta' );
		foreach ( RVSR_Settings::post_types() as $type ) {
			register_post_meta(
				$type,
				self::META_REVIEWERS,
				array(
					'type'              => 'array',
					'single'            => true,
					'show_in_rest'      => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
					'sanitize_callback' => array( __CLASS__, 'sanitize_ids' ),
					'auth_callback'     => $auth,
				)
			);
			foreach ( array( self::META_REVIEWED, self::META_NEXT ) as $key ) {
				register_post_meta(
					$type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => array( __CLASS__, 'sanitize_date' ),
						'auth_callback'     => $auth,
					)
				);
			}
			register_post_meta(
				$type,
				RVSR_Disclaimer::META,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => $auth,
				)
			);
			register_post_meta(
				$type,
				self::META_WRITTEN,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Add the panel to the chosen post types.
	 *
	 * @return void
	 */
	public static function add_box() {
		if ( ! current_user_can( RVSR_Reviewer::review_capability() ) ) {
			return;
		}
		foreach ( RVSR_Settings::post_types() as $type ) {
			add_meta_box( 'rvsr_review_panel', __( 'Medical review and sources', 'reviewed-and-sourced' ), array( __CLASS__, 'render_box' ), $type, 'side', 'default' );
		}
	}

	/**
	 * Render the panel.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'rvsr_save_review', 'rvsr_review_nonce' );
		$selected = (array) get_post_meta( $post->ID, self::META_REVIEWERS, true );
		$selected = array_map( 'absint', $selected );
		$people   = get_posts(
			array(
				'post_type'      => RVSR_Reviewer::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		echo '<p><strong>' . esc_html__( 'Reviewed by', 'reviewed-and-sourced' ) . '</strong></p>';
		if ( empty( $people ) ) {
			$url = admin_url( 'post-new.php?post_type=' . RVSR_Reviewer::POST_TYPE );
			echo '<p>' . esc_html__( 'No reviewers yet.', 'reviewed-and-sourced' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Add one', 'reviewed-and-sourced' ) . '</a></p>';
		}
		foreach ( $people as $person ) {
			echo '<label style="display:block"><input type="checkbox" name="rvsr_reviewer_ids[]" value="' . absint( $person->ID ) . '"' . checked( in_array( (int) $person->ID, $selected, true ), true, false ) . ' /> ' . esc_html( get_the_title( $person ) ) . '</label>';
		}
		$fields = array(
			'rvsr_reviewed_date' => array( __( 'Reviewed on', 'reviewed-and-sourced' ), self::META_REVIEWED, 'date' ),
			'rvsr_next_review'   => array( __( 'Next review due', 'reviewed-and-sourced' ), self::META_NEXT, 'date' ),
			'rvsr_written_by'    => array( __( 'Written by (if not the post author)', 'reviewed-and-sourced' ), self::META_WRITTEN, 'text' ),
		);
		echo '<p><label for="rvsr_disclaimer">' . esc_html__( 'Disclaimer for this post (empty = use the default)', 'reviewed-and-sourced' ) . '</label><br />';
		echo '<textarea class="widefat" rows="3" id="rvsr_disclaimer" name="rvsr_disclaimer">' . esc_textarea( get_post_meta( $post->ID, RVSR_Disclaimer::META, true ) ) . '</textarea></p>';
		foreach ( $fields as $name => $def ) {
			echo '<p><label for="' . esc_attr( $name ) . '">' . esc_html( $def[0] ) . '</label><br />';
			echo '<input type="' . esc_attr( $def[2] ) . '" class="widefat" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( get_post_meta( $post->ID, $def[1], true ) ) . '" /></p>';
		}
	}

	/**
	 * Save the panel.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['rvsr_review_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rvsr_review_nonce'] ) ), 'rvsr_save_review' ) ) {
			return;
		}
		if ( ! RVSR_Reviewer::can_review( $post_id ) || ! in_array( $post->post_type, RVSR_Settings::post_types(), true ) ) {
			return;
		}
		$ids = isset( $_POST['rvsr_reviewer_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['rvsr_reviewer_ids'] ) ) : array();
		update_post_meta( $post_id, self::META_REVIEWERS, self::sanitize_ids( $ids ) );
		$disc = isset( $_POST['rvsr_disclaimer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rvsr_disclaimer'] ) ) : '';
		update_post_meta( $post_id, RVSR_Disclaimer::META, $disc );
		$map = array(
			'rvsr_reviewed_date' => array( self::META_REVIEWED, array( __CLASS__, 'sanitize_date' ) ),
			'rvsr_next_review'   => array( self::META_NEXT, array( __CLASS__, 'sanitize_date' ) ),
			'rvsr_written_by'    => array( self::META_WRITTEN, 'sanitize_text_field' ),
		);
		foreach ( $map as $field => $def ) {
			$raw = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			update_post_meta( $post_id, $def[0], call_user_func( $def[1], $raw ) );
		}
	}
}
