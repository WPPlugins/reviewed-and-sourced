<?php
/**
 * Plugin settings.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage and admin page.
 */
class RVSR_Settings {

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'         => array( 'post' ),
			'delete_data'        => 0,
			'placement'          => 'after',
			'schema'             => 'auto',
			'disclaimer_default' => RVSR_Disclaimer::default_text(),
			'disclaimer_cats'    => array(),
			'review_interval'    => 12,
			'digest'             => 'off',
			'digest_email'       => '',
			'agent_access'       => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( RVSR_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Post types the review panel works on.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$settings = self::get();
		return array_values( array_filter( (array) $settings['post_types'], 'post_type_exists' ) );
	}

	/**
	 * Register the setting.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'rvsr_settings_group',
			RVSR_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$types = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();
		$types = array_values( array_filter( $types, 'post_type_exists' ) );
		return array(
			'post_types'         => $types,
			'delete_data'        => empty( $input['delete_data'] ) ? 0 : 1,
			'placement'          => ( isset( $input['placement'] ) && in_array( $input['placement'], array( 'none', 'before', 'after' ), true ) ) ? $input['placement'] : 'after',
			'schema'             => ( isset( $input['schema'] ) && in_array( $input['schema'], array( 'auto', 'on', 'off' ), true ) ) ? $input['schema'] : 'auto',
			'disclaimer_default' => isset( $input['disclaimer_default'] ) ? sanitize_textarea_field( (string) $input['disclaimer_default'] ) : '',
			'disclaimer_cats'    => self::sanitize_cat_texts( isset( $input['disclaimer_cats'] ) ? $input['disclaimer_cats'] : array() ),
			'agent_access'       => empty( $input['agent_access'] ) ? 0 : 1,
			'review_interval'    => isset( $input['review_interval'] ) ? max( 1, min( 60, absint( $input['review_interval'] ) ) ) : 12,
			'digest'             => ( isset( $input['digest'] ) && in_array( $input['digest'], array( 'off', 'weekly', 'monthly' ), true ) ) ? $input['digest'] : 'off',
			'digest_email'       => ( isset( $input['digest_email'] ) && is_email( (string) $input['digest_email'] ) ) ? sanitize_email( (string) $input['digest_email'] ) : '',
		);
	}

	/**
	 * Keep only non-empty texts for real category IDs.
	 *
	 * @param mixed $input Raw map of term ID to text.
	 * @return array
	 */
	public static function sanitize_cat_texts( $input ) {
		$out = array();
		foreach ( (array) $input as $term_id => $text ) {
			$term_id = absint( $term_id );
			$text    = sanitize_textarea_field( (string) $text );
			if ( $term_id && '' !== $text && term_exists( $term_id, 'category' ) ) {
				$out[ $term_id ] = $text;
			}
		}
		return $out;
	}

	/**
	 * Add the settings submenu under the Reviewers menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . RVSR_Reviewer::POST_TYPE,
			__( 'Reviewed and Sourced settings', 'reviewed-and-sourced' ),
			__( 'Settings', 'reviewed-and-sourced' ),
			'manage_options',
			'rvsr-settings',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::get();
		$types    = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Reviewed and Sourced', 'reviewed-and-sourced' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'rvsr_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Show the review panel on', 'reviewed-and-sourced' ); ?></th>
						<td>
							<?php foreach ( $types as $type ) : ?>
								<label style="display:block">
									<input type="checkbox" name="<?php echo esc_attr( RVSR_OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $settings['post_types'], true ) ); ?> />
									<?php echo esc_html( $type->labels->name ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Review box position', 'reviewed-and-sourced' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( RVSR_OPTION ); ?>[placement]">
								<option value="after" <?php selected( $settings['placement'], 'after' ); ?>><?php esc_html_e( 'After the content', 'reviewed-and-sourced' ); ?></option>
								<option value="before" <?php selected( $settings['placement'], 'before' ); ?>><?php esc_html_e( 'Before the content', 'reviewed-and-sourced' ); ?></option>
								<option value="none" <?php selected( $settings['placement'], 'none' ); ?>><?php esc_html_e( 'Do not add automatically (use the block or shortcode)', 'reviewed-and-sourced' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Shortcode: [rvsr_review_box]. A block named Review box is also available.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Structured data (JSON-LD)', 'reviewed-and-sourced' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( RVSR_OPTION ); ?>[schema]">
								<option value="auto" <?php selected( $settings['schema'], 'auto' ); ?>><?php esc_html_e( 'Automatic: off when an SEO plugin is active', 'reviewed-and-sourced' ); ?></option>
								<option value="on" <?php selected( $settings['schema'], 'on' ); ?>><?php esc_html_e( 'Always on', 'reviewed-and-sourced' ); ?></option>
								<option value="off" <?php selected( $settings['schema'], 'off' ); ?>><?php esc_html_e( 'Off', 'reviewed-and-sourced' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Printed only for posts that show a reviewer, and only data that is visible on the page.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rvsr-disc-default"><?php esc_html_e( 'Default disclaimer', 'reviewed-and-sourced' ); ?></label></th>
						<td>
							<textarea id="rvsr-disc-default" class="large-text" rows="3" name="<?php echo esc_attr( RVSR_OPTION ); ?>[disclaimer_default]"><?php echo esc_textarea( $settings['disclaimer_default'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown under the review box on posts that have a reviewer. Edit it to fit your site. This plugin does not give legal or medical advice and cannot promise compliance with any rule.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Disclaimer by category', 'reviewed-and-sourced' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Optional. A post in one of these categories uses this text instead of the default (the first matching category wins).', 'reviewed-and-sourced' ); ?></p>
							<?php
							foreach ( get_categories(
								array(
									'hide_empty' => false,
									'number'     => 50,
								)
							) as $cat ) :
								?>
								<p>
									<label for="rvsr-cat-<?php echo absint( $cat->term_id ); ?>"><strong><?php echo esc_html( $cat->name ); ?></strong></label><br />
									<textarea id="rvsr-cat-<?php echo absint( $cat->term_id ); ?>" class="large-text" rows="2" name="<?php echo esc_attr( RVSR_OPTION ); ?>[disclaimer_cats][<?php echo absint( $cat->term_id ); ?>]"><?php echo esc_textarea( isset( $settings['disclaimer_cats'][ $cat->term_id ] ) ? $settings['disclaimer_cats'][ $cat->term_id ] : '' ); ?></textarea>
								</p>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rvsr-interval"><?php esc_html_e( 'Review every (months)', 'reviewed-and-sourced' ); ?></label></th>
						<td>
							<input type="number" min="1" max="60" id="rvsr-interval" name="<?php echo esc_attr( RVSR_OPTION ); ?>[review_interval]" value="<?php echo absint( $settings['review_interval'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used by "Mark reviewed today" in the review queue to set the next due date.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Email digest', 'reviewed-and-sourced' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( RVSR_OPTION ); ?>[digest]">
								<option value="off" <?php selected( $settings['digest'], 'off' ); ?>><?php esc_html_e( 'Off', 'reviewed-and-sourced' ); ?></option>
								<option value="weekly" <?php selected( $settings['digest'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'reviewed-and-sourced' ); ?></option>
								<option value="monthly" <?php selected( $settings['digest'], 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'reviewed-and-sourced' ); ?></option>
							</select>
							<label for="rvsr-digest-email" class="screen-reader-text"><?php esc_html_e( 'Send the digest to', 'reviewed-and-sourced' ); ?></label>
							<input type="email" id="rvsr-digest-email" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" name="<?php echo esc_attr( RVSR_OPTION ); ?>[digest_email]" value="<?php echo esc_attr( $settings['digest_email'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Off by default. When on, one plain email lists overdue articles and those due in 30 days (nothing is sent when nothing is due). It goes to this address, or the site admin address when empty.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AI agents', 'reviewed-and-sourced' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( RVSR_OPTION ); ?>[agent_access]" value="1" <?php checked( 1, (int) $settings['agent_access'] ); ?> />
								<?php esc_html_e( 'Let AI agents connected through the MCP Adapter use the review abilities', 'reviewed-and-sourced' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. The abilities are: list articles that need a review, get the review status of an article, and mark an article as reviewed. Every call still needs a signed-in user who is allowed to edit that article. Nothing is sent anywhere by this plugin.', 'reviewed-and-sourced' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'reviewed-and-sourced' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( RVSR_OPTION ); ?>[delete_data]" value="1" <?php checked( 1, (int) $settings['delete_data'] ); ?> />
								<?php esc_html_e( 'Also delete all reviewers, review dates and settings', 'reviewed-and-sourced' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
