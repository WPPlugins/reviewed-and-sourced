<?php
/**
 * Reviewer profiles (custom post type).
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reviewer post type and its fields.
 */
class RVSR_Reviewer {

	const POST_TYPE = 'rvsr_reviewer';

	/**
	 * Field keys and labels.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			'rvsr_credentials' => __( 'Credentials (for example MD, RN, PhD)', 'reviewed-and-sourced' ),
			'rvsr_specialty'   => __( 'Specialty', 'reviewed-and-sourced' ),
			'rvsr_regnumber'   => __( 'Registration or licence text (optional)', 'reviewed-and-sourced' ),
			'rvsr_profile_url' => __( 'Profile or verification link (optional)', 'reviewed-and-sourced' ),
		);
	}

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ) );
	}

	/**
	 * Register the post type and its meta.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Reviewers', 'reviewed-and-sourced' ),
					'singular_name' => __( 'Reviewer', 'reviewed-and-sourced' ),
					'add_new_item'  => __( 'Add new reviewer', 'reviewed-and-sourced' ),
					'edit_item'     => __( 'Edit reviewer', 'reviewed-and-sourced' ),
					'menu_name'     => __( 'Reviewers', 'reviewed-and-sourced' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'exclude_from_search' => true,
				'menu_icon'           => 'dashicons-yes-alt',
				'supports'            => array( 'title', 'thumbnail', 'editor', 'custom-fields' ),
				'capability_type'     => 'page',
			)
		);
		foreach ( array_keys( self::fields() ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'rvsr_profile_url' === $key ? 'esc_url_raw' : 'sanitize_text_field',
					'auth_callback'     => array( __CLASS__, 'can_edit' ),
				)
			);
		}
	}

	/**
	 * Meta auth callback.
	 *
	 * @param bool   $allowed  Unused.
	 * @param string $meta_key Unused.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ) {
		unset( $allowed, $meta_key );
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Capability needed to set who reviewed an article and when. Editors and above by default.
	 *
	 * @return string
	 */
	public static function review_capability() {
		/**
		 * Filter the capability needed to mark articles as reviewed.
		 *
		 * @param string $capability Capability name.
		 */
		return (string) apply_filters( 'rvsr_review_capability', 'edit_others_posts' );
	}

	/**
	 * Can the current user record a review on this article?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function can_review( $post_id ) {
		return current_user_can( 'edit_post', $post_id ) && current_user_can( self::review_capability() );
	}

	/**
	 * Meta auth callback for the review fields (reviewers, dates, disclaimer, writer).
	 *
	 * @param bool   $allowed  Unused.
	 * @param string $meta_key Unused.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public static function can_review_meta( $allowed, $meta_key, $post_id ) {
		unset( $allowed, $meta_key );
		return self::can_review( $post_id );
	}

	/**
	 * Add the details box.
	 *
	 * @return void
	 */
	public static function add_box() {
		add_meta_box( 'rvsr_reviewer_details', __( 'Reviewer details', 'reviewed-and-sourced' ), array( __CLASS__, 'render_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Render the details box.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'rvsr_save_reviewer', 'rvsr_reviewer_nonce' );
		echo '<p><strong>' . esc_html__( 'Publish only real, verifiable information. Do not invent credentials.', 'reviewed-and-sourced' ) . '</strong></p>';
		foreach ( self::fields() as $key => $label ) {
			$value = get_post_meta( $post->ID, $key, true );
			$type  = 'rvsr_profile_url' === $key ? 'url' : 'text';
			echo '<p><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br />';
			echo '<input type="' . esc_attr( $type ) . '" class="widefat" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" /></p>';
		}
		echo '<p class="description">' . esc_html__( 'Use the Featured image box for the photo and the editor above for a short bio.', 'reviewed-and-sourced' ) . '</p>';
	}

	/**
	 * Save the details.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['rvsr_reviewer_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rvsr_reviewer_nonce'] ) ), 'rvsr_save_reviewer' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::fields() ) as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line.
			update_post_meta( $post_id, $key, 'rvsr_profile_url' === $key ? esc_url_raw( $raw ) : sanitize_text_field( $raw ) );
		}
	}
}
