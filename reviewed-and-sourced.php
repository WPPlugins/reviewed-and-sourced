<?php
/**
 * Plugin Name:       Reviewed and Sourced
 * Description:       Show who reviewed each article, when, with their credentials, plus sources and a disclaimer. Keeps a review schedule so older articles are not forgotten.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Navneet Kumar Kashyap
 * Author URI:        https://navneet.cloud
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       reviewed-and-sourced
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RVSR_VERSION', '1.0.0' );
define( 'RVSR_FILE', __FILE__ );
define( 'RVSR_DIR', plugin_dir_path( __FILE__ ) );
define( 'RVSR_OPTION', 'rvsr_settings' );

require_once RVSR_DIR . 'includes/class-rvsr-settings.php';
require_once RVSR_DIR . 'includes/class-rvsr-reviewer.php';
require_once RVSR_DIR . 'includes/class-rvsr-post-panel.php';
require_once RVSR_DIR . 'includes/class-rvsr-sources.php';
require_once RVSR_DIR . 'includes/class-rvsr-disclaimer.php';
require_once RVSR_DIR . 'includes/class-rvsr-frontend.php';
require_once RVSR_DIR . 'includes/class-rvsr-queue.php';
require_once RVSR_DIR . 'includes/class-rvsr-digest.php';
require_once RVSR_DIR . 'includes/class-rvsr-abilities.php';

/**
 * Boot the plugin.
 *
 * @return void
 */
function rvsr_boot() {
	RVSR_Settings::init();
	RVSR_Reviewer::init();
	RVSR_Post_Panel::init();
	RVSR_Sources::init();
	RVSR_Frontend::init();
	RVSR_Queue::init();
	RVSR_Digest::init();
	RVSR_Abilities::init();
}
add_action( 'plugins_loaded', 'rvsr_boot' );

/**
 * Flush rewrite rules once on activation.
 *
 * @return void
 */
function rvsr_activate() {
	RVSR_Reviewer::register_post_type();
	RVSR_Digest::sync_cron();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'rvsr_activate' );

/**
 * Flush rewrite rules on deactivation.
 *
 * @return void
 */
function rvsr_deactivate() {
	wp_clear_scheduled_hook( 'rvsr_daily_digest' );
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'rvsr_deactivate' );
