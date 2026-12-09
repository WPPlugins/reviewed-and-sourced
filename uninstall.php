<?php
/**
 * Remove plugin data on uninstall, only if the owner ticked "delete data".
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean the current site. The schedule is always removed; data only when the owner asked for it.
 *
 * @return void
 */
function rvsr_uninstall_site() {
	wp_clear_scheduled_hook( 'rvsr_daily_digest' );

	$rvsr_settings = get_option( 'rvsr_settings', array() );

	if ( is_array( $rvsr_settings ) && ! empty( $rvsr_settings['delete_data'] ) ) {
		$rvsr_reviewers = get_posts(
			array(
				'post_type'      => 'rvsr_reviewer',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $rvsr_reviewers as $rvsr_id ) {
			wp_delete_post( $rvsr_id, true );
		}
		foreach ( array( '_rvsr_reviewer_ids', '_rvsr_reviewed_date', '_rvsr_next_review', '_rvsr_written_by', '_rvsr_sources', '_rvsr_disclaimer' ) as $rvsr_key ) {
			delete_post_meta_by_key( $rvsr_key );
		}
		delete_option( 'rvsr_settings' );
		delete_option( 'rvsr_digest_last' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $rvsr_site_id ) {
		switch_to_blog( (int) $rvsr_site_id );
		rvsr_uninstall_site();
		restore_current_blog();
	}
} else {
	rvsr_uninstall_site();
}
