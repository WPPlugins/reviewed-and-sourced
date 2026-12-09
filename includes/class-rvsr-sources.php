<?php
/**
 * Sources (references) per post.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sources meta box, storage and front-end list.
 */
class RVSR_Sources {

	const META = '_rvsr_sources';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
	}

	/**
	 * Sanitize a list of sources; rows without a title are dropped.
	 *
	 * @param mixed $value Raw list.
	 * @return array[]
	 */
	public static function sanitize( $value ) {
		$out = array();
		foreach ( (array) $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? sanitize_text_field( (string) $row['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}
			$out[] = array(
				'title'    => $title,
				'url'      => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'], array( 'http', 'https' ) ) : '',
				'ref'      => isset( $row['ref'] ) ? sanitize_text_field( (string) $row['ref'] ) : '',
				'accessed' => isset( $row['accessed'] ) ? RVSR_Post_Panel::sanitize_date( $row['accessed'] ) : '',
			);
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Saved sources for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array[]
	 */
	public static function get( $post_id ) {
		return self::sanitize( get_post_meta( $post_id, self::META, true ) );
	}

	/**
	 * Register the meta for REST.
	 *
	 * @return void
	 */
	public static function register_meta() {
		foreach ( RVSR_Settings::post_types() as $type ) {
			register_post_meta(
				$type,
				self::META,
				array(
					'type'              => 'array',
					'single'            => true,
					'show_in_rest'      => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'title'    => array( 'type' => 'string' ),
									'url'      => array( 'type' => 'string' ),
									'ref'      => array( 'type' => 'string' ),
									'accessed' => array( 'type' => 'string' ),
								),
							),
						),
					),
					'sanitize_callback' => array( __CLASS__, 'sanitize' ),
					'auth_callback'     => array( 'RVSR_Reviewer', 'can_edit' ),
				)
			);
		}
	}

	/**
	 * Add the sources box.
	 *
	 * @return void
	 */
	public static function add_box() {
		foreach ( RVSR_Settings::post_types() as $type ) {
			add_meta_box( 'rvsr_sources_box', __( 'Sources', 'reviewed-and-sourced' ), array( __CLASS__, 'render_box' ), $type, 'normal', 'default' );
		}
	}

	/**
	 * Load the small "add row" script on the edit screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, RVSR_Settings::post_types(), true ) ) {
			return;
		}
		wp_enqueue_script( 'rvsr-sources-admin', plugins_url( 'assets/rvsr-sources-admin.js', RVSR_FILE ), array(), RVSR_VERSION, true );
	}

	/**
	 * Render one editable row.
	 *
	 * @param int   $i   Row index.
	 * @param array $row Row values.
	 * @return string
	 */
	private static function row_html( $i, $row ) {
		$row  = array_merge(
			array(
				'title'    => '',
				'url'      => '',
				'ref'      => '',
				'accessed' => '',
			),
			$row
		);
		$n    = 'rvsr_sources[' . (int) $i . ']';
		$out  = '<div class="rvsr-src-row" style="display:grid;grid-template-columns:2fr 2fr 1fr 1fr;gap:6px;margin-bottom:6px">';
		$out .= '<input type="text" name="' . esc_attr( $n ) . '[title]" value="' . esc_attr( $row['title'] ) . '" placeholder="' . esc_attr__( 'Title', 'reviewed-and-sourced' ) . '" />';
		$out .= '<input type="url" name="' . esc_attr( $n ) . '[url]" value="' . esc_attr( $row['url'] ) . '" placeholder="https://" />';
		$out .= '<input type="text" name="' . esc_attr( $n ) . '[ref]" value="' . esc_attr( $row['ref'] ) . '" placeholder="' . esc_attr__( 'DOI or PMID', 'reviewed-and-sourced' ) . '" />';
		$out .= '<input type="date" name="' . esc_attr( $n ) . '[accessed]" value="' . esc_attr( $row['accessed'] ) . '" title="' . esc_attr__( 'Date you read it', 'reviewed-and-sourced' ) . '" />';
		$out .= '</div>';
		return $out;
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_box( $post ) {
		wp_nonce_field( 'rvsr_save_sources', 'rvsr_sources_nonce' );
		$rows = self::get( $post->ID );
		$rows = array_merge( $rows, array_fill( 0, 3, array() ) );
		echo '<p class="description">' . esc_html__( 'One source per row: title, link, DOI or PMID, and the date you read it. Empty rows are ignored.', 'reviewed-and-sourced' ) . '</p>';
		echo '<div id="rvsr-src-rows">';
		foreach ( $rows as $i => $row ) {
			echo self::row_html( $i, $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in row_html().
		}
		echo '</div>';
		echo '<p><button type="button" class="button" id="rvsr-src-add">' . esc_html__( 'Add another source', 'reviewed-and-sourced' ) . '</button></p>';
	}

	/**
	 * Save the sources.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['rvsr_sources_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rvsr_sources_nonce'] ) ), 'rvsr_save_sources' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! in_array( $post->post_type, RVSR_Settings::post_types(), true ) ) {
			return;
		}
		$raw = isset( $_POST['rvsr_sources'] ) ? (array) wp_unslash( $_POST['rvsr_sources'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize().
		update_post_meta( $post_id, self::META, self::sanitize( $raw ) );
	}

	/**
	 * Front-end references list.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function render( $post_id ) {
		$sources = self::get( $post_id );
		if ( empty( $sources ) ) {
			return '';
		}
		/**
		 * Filter the heading above the sources list.
		 *
		 * @param string $heading Heading text.
		 */
		$heading = (string) apply_filters( 'rvsr_sources_heading', __( 'Sources', 'reviewed-and-sourced' ) );
		ob_start();
		?>
		<section class="rvsr-sources" aria-labelledby="rvsr-sources-title">
			<h2 id="rvsr-sources-title" class="rvsr-sources-title"><?php echo esc_html( $heading ); ?></h2>
			<ol>
				<?php foreach ( $sources as $source ) : ?>
					<li>
						<?php if ( '' !== $source['url'] ) : ?>
							<a href="<?php echo esc_url( $source['url'] ); ?>" rel="noopener nofollow"><?php echo esc_html( $source['title'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $source['title'] ); ?>
						<?php endif; ?>
						<?php if ( '' !== $source['ref'] ) : ?>
							<span class="rvsr-src-ref"><?php echo esc_html( $source['ref'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $source['accessed'] ) : ?>
							<span class="rvsr-src-date">
								<?php
								/* translators: %s: date. */
								echo esc_html( sprintf( __( 'Accessed %s', 'reviewed-and-sourced' ), date_i18n( get_option( 'date_format' ), strtotime( $source['accessed'] ) ) ) );
								?>
							</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
