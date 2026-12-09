<?php
/**
 * Front-end review box, shortcode, block and schema.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output of the review box and its structured data.
 */
class RVSR_Frontend {

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'rvsr_review_box', array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'auto_place' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_block' ), 30 );
		add_action( 'wp_head', array( __CLASS__, 'print_schema' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_style' ) );
	}

	/**
	 * Register (not enqueue) the stylesheet; it loads only when a box is printed.
	 *
	 * @return void
	 */
	public static function register_style() {
		wp_register_style( 'rvsr-box', plugins_url( 'assets/rvsr-box.css', RVSR_FILE ), array(), RVSR_VERSION );
	}

	/**
	 * Register the server-rendered block.
	 *
	 * @return void
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'rvsr-block-editor',
			plugins_url( 'assets/rvsr-block.js', RVSR_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n', 'wp-block-editor' ),
			RVSR_VERSION,
			true
		);
		register_block_type(
			RVSR_DIR . 'blocks/review-box',
			array(
				'editor_script'   => 'rvsr-block-editor',
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Block render callback.
	 *
	 * @return string
	 */
	public static function render_block() {
		return self::get_box( get_the_ID() );
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'part' => 'all',
			),
			$atts,
			'rvsr_review_box'
		);
		$id   = absint( $atts['id'] );
		$part = in_array( $atts['part'], array( 'all', 'review', 'sources', 'disclaimer' ), true ) ? $atts['part'] : 'all';
		return self::get_box( $id ? $id : get_the_ID(), $part );
	}

	/**
	 * Add the box before or after the content when chosen in settings.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function auto_place( $content ) {
		$settings = RVSR_Settings::get();
		if ( 'none' === $settings['placement'] || is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || has_shortcode( $post->post_content, 'rvsr_review_box' ) || has_block( 'reviewed-and-sourced/review-box', $post ) ) {
			return $content;
		}
		$box = self::get_box( $post->ID );
		if ( '' === $box ) {
			return $content;
		}
		return 'before' === $settings['placement'] ? $box . $content : $content . $box;
	}

	/**
	 * Reviewer data for a post, only for published reviewers.
	 *
	 * @param int $post_id Post ID.
	 * @return array[] Each item: name, credentials, specialty, regnumber, url, photo (html).
	 */
	public static function get_reviewers( $post_id ) {
		$ids  = array_map( 'absint', (array) get_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWERS, true ) );
		$list = array();
		foreach ( $ids as $id ) {
			$person = get_post( $id );
			if ( ! $person || RVSR_Reviewer::POST_TYPE !== $person->post_type || 'publish' !== $person->post_status ) {
				continue;
			}
			$list[] = array(
				'name'        => get_the_title( $person ),
				'credentials' => (string) get_post_meta( $id, 'rvsr_credentials', true ),
				'specialty'   => (string) get_post_meta( $id, 'rvsr_specialty', true ),
				'regnumber'   => (string) get_post_meta( $id, 'rvsr_regnumber', true ),
				'url'         => (string) get_post_meta( $id, 'rvsr_profile_url', true ),
				'photo'       => get_the_post_thumbnail(
					$id,
					'thumbnail',
					array(
						'alt'   => get_the_title( $person ),
						'class' => 'rvsr-photo',
					)
				),
			);
		}
		return $list;
	}

	/**
	 * Name shown as the writer.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_writer( $post_id ) {
		$writer = (string) get_post_meta( $post_id, RVSR_Post_Panel::META_WRITTEN, true );
		if ( '' !== $writer ) {
			return $writer;
		}
		$post = get_post( $post_id );
		return $post ? get_the_author_meta( 'display_name', (int) $post->post_author ) : '';
	}

	/**
	 * May the visitor see review data for this post? Not for drafts, private or password-protected posts
	 * unless the visitor can read them anyway.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function can_show( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		if ( 'publish' === $post->post_status && ! post_password_required( $post ) ) {
			return true;
		}
		return current_user_can( 'read_post', $post->ID ) && ! post_password_required( $post );
	}

	/**
	 * Build everything for a post: review box, references, disclaimer.
	 * Empty string when there is nothing to show.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $part    all, review, sources or disclaimer.
	 * @return string
	 */
	public static function get_box( $post_id, $part = 'all' ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! in_array( get_post_type( $post_id ), RVSR_Settings::post_types(), true ) || ! self::can_show( $post_id ) ) {
			return '';
		}
		$html = '';
		if ( in_array( $part, array( 'all', 'review' ), true ) ) {
			$html .= self::get_review_box( $post_id );
		}
		if ( in_array( $part, array( 'all', 'sources' ), true ) ) {
			$html .= RVSR_Sources::render( $post_id );
		}
		if ( in_array( $part, array( 'all', 'disclaimer' ), true ) ) {
			$html .= RVSR_Disclaimer::render( $post_id );
		}
		if ( '' === $html ) {
			return '';
		}
		if ( ! wp_style_is( 'rvsr-box', 'registered' ) ) {
			self::register_style();
		}
		wp_enqueue_style( 'rvsr-box' );
		return $html;
	}

	/**
	 * Build the review box HTML (reviewers, writer, date).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_review_box( $post_id ) {
		$reviewers = self::get_reviewers( $post_id );
		if ( empty( $reviewers ) ) {
			return '';
		}

		$reviewed = (string) get_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWED, true );
		$writer   = self::get_writer( $post_id );

		ob_start();
		?>
		<aside class="rvsr-box" aria-label="<?php esc_attr_e( 'Review information', 'reviewed-and-sourced' ); ?>">
			<?php foreach ( $reviewers as $person ) : ?>
				<div class="rvsr-person">
					<?php
					if ( '' !== $person['photo'] ) {
						echo wp_kses_post( $person['photo'] );
					}
					?>
					<p class="rvsr-line">
						<span class="rvsr-label"><?php esc_html_e( 'Reviewed by', 'reviewed-and-sourced' ); ?></span>
						<?php if ( '' !== $person['url'] ) : ?>
							<a class="rvsr-name" href="<?php echo esc_url( $person['url'] ); ?>" rel="noopener"><?php echo esc_html( $person['name'] ); ?></a>
						<?php else : ?>
							<strong class="rvsr-name"><?php echo esc_html( $person['name'] ); ?></strong>
						<?php endif; ?>
						<?php if ( '' !== $person['credentials'] ) : ?>
							<span class="rvsr-cred">, <?php echo esc_html( $person['credentials'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $person['specialty'] ) : ?>
							<span class="rvsr-spec"><?php echo esc_html( $person['specialty'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $person['regnumber'] ) : ?>
							<span class="rvsr-reg"><?php echo esc_html( $person['regnumber'] ); ?></span>
						<?php endif; ?>
					</p>
				</div>
			<?php endforeach; ?>
			<p class="rvsr-meta">
				<?php if ( '' !== $writer ) : ?>
					<span class="rvsr-written">
						<?php
						/* translators: %s: author name. */
						echo esc_html( sprintf( __( 'Written by %s.', 'reviewed-and-sourced' ), $writer ) );
						?>
					</span>
				<?php endif; ?>
				<?php if ( '' !== $reviewed ) : ?>
					<span class="rvsr-date">
						<?php esc_html_e( 'Last reviewed:', 'reviewed-and-sourced' ); ?>
						<time datetime="<?php echo esc_attr( $reviewed ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $reviewed ) ) ); ?></time>
					</span>
				<?php endif; ?>
			</p>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Is a known SEO plugin printing its own structured data?
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * Build the schema array for a post, or an empty array.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function build_schema( $post_id ) {
		$reviewers = self::get_reviewers( $post_id );
		if ( empty( $reviewers ) ) {
			return array();
		}
		$people = array();
		foreach ( $reviewers as $person ) {
			$item = array(
				'@type' => 'Person',
				'name'  => $person['name'],
			);
			if ( '' !== $person['specialty'] ) {
				$item['jobTitle'] = $person['specialty'];
			}
			if ( '' !== $person['credentials'] ) {
				$item['honorificSuffix'] = $person['credentials'];
			}
			if ( '' !== $person['url'] ) {
				$item['url'] = $person['url'];
			}
			$people[] = $item;
		}
		$data     = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'MedicalWebPage',
			'name'       => get_the_title( $post_id ),
			'url'        => get_permalink( $post_id ),
			'reviewedBy' => $people,
		);
		$reviewed = (string) get_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWED, true );
		if ( '' !== $reviewed ) {
			$data['lastReviewed'] = $reviewed;
		}
		$citations = array();
		foreach ( RVSR_Sources::get( $post_id ) as $source ) {
			$citation = array(
				'@type' => 'CreativeWork',
				'name'  => $source['title'],
			);
			if ( '' !== $source['url'] ) {
				$citation['url'] = $source['url'];
			}
			$citations[] = $citation;
		}
		if ( ! empty( $citations ) ) {
			$data['citation'] = $citations;
		}
		$writer = self::get_writer( $post_id );
		if ( '' !== $writer ) {
			$data['author'] = array(
				'@type' => 'Person',
				'name'  => $writer,
			);
		}
		/**
		 * Filter the structured data before it is printed.
		 *
		 * @param array $data    Schema array.
		 * @param int   $post_id Post ID.
		 */
		return (array) apply_filters( 'rvsr_schema_data', $data, $post_id );
	}

	/**
	 * Print JSON-LD in the head of a single post.
	 *
	 * @return void
	 */
	public static function print_schema() {
		if ( ! is_singular() ) {
			return;
		}
		$mode = RVSR_Settings::get()['schema'];
		$skip = 'off' === $mode || ( 'auto' === $mode && self::seo_plugin_active() );
		/**
		 * Filter to turn the structured data off.
		 *
		 * @param bool $output Whether to print the schema.
		 */
		if ( $skip || ! apply_filters( 'rvsr_output_schema', true ) ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! in_array( get_post_type( $post_id ), RVSR_Settings::post_types(), true ) || ! self::can_show( $post_id ) ) {
			return;
		}
		$data = self::build_schema( $post_id );
		if ( empty( $data ) ) {
			return;
		}
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return;
		}
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with HEX_TAG and HEX_AMP.
	}
}
