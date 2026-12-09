<?php
/**
 * Opt-in email digest of posts that need a review.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daily check that sends a weekly or monthly summary when the owner asked for it.
 */
class RVSR_Digest {

	const HOOK      = 'rvsr_daily_digest';
	const LAST_SENT = 'rvsr_digest_last';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'scheduled_run' ) );
		add_action( 'init', array( __CLASS__, 'sync_cron' ), 30 );
		add_action( 'update_option_' . RVSR_OPTION, array( __CLASS__, 'sync_cron' ) );
		add_action( 'add_option_' . RVSR_OPTION, array( __CLASS__, 'sync_cron' ) );
	}

	/**
	 * Schedule the daily check only while the digest is on.
	 *
	 * @return void
	 */
	public static function sync_cron() {
		$on = 'off' !== RVSR_Settings::get()['digest'];
		if ( $on && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
		if ( ! $on ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Recipient: the saved address or the site admin.
	 *
	 * @return string
	 */
	public static function recipient() {
		$to = (string) RVSR_Settings::get()['digest_email'];
		return is_email( $to ) ? $to : (string) get_option( 'admin_email' );
	}

	/**
	 * Build subject and body, or null when nothing is due.
	 *
	 * @return array|null Keys: subject, body.
	 */
	public static function build_message() {
		$rows    = RVSR_Queue::get_items();
		$overdue = RVSR_Queue::filter_items( $rows, 'overdue', 0 );
		$soon    = RVSR_Queue::filter_items( $rows, 'soon', 0 );
		if ( empty( $overdue ) && empty( $soon ) ) {
			return null;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Articles waiting for a review', 'reviewed-and-sourced' ), $site );
		$lines   = array( __( 'These articles need a medical review.', 'reviewed-and-sourced' ), '' );
		foreach ( array(
			'overdue' => $overdue,
			'soon'    => $soon,
		) as $key => $list ) {
			if ( empty( $list ) ) {
				continue;
			}
			$lines[] = RVSR_Queue::label( $key ) . ' (' . count( $list ) . '):';
			foreach ( array_slice( $list, 0, 20 ) as $row ) {
				$lines[] = '- ' . wp_specialchars_decode( $row['title'], ENT_QUOTES ) . ' (' . $row['next'] . ') ' . admin_url( 'post.php?post=' . $row['id'] . '&action=edit' );
			}
			$lines[] = '';
		}
		$lines[] = __( 'Review queue:', 'reviewed-and-sourced' ) . ' ' . admin_url( 'edit.php?post_type=' . RVSR_Reviewer::POST_TYPE . '&page=rvsr-queue' );
		$lines[] = __( 'You get this email because the digest is switched on in Reviewed and Sourced settings.', 'reviewed-and-sourced' );
		return array(
			'subject' => $subject,
			'body'    => implode( "\n", $lines ),
		);
	}

	/**
	 * Cron callback: run the daily check and ignore the result.
	 *
	 * @return void
	 */
	public static function scheduled_run() {
		self::run();
	}

	/**
	 * Daily callback: send when the interval has passed.
	 *
	 * @return bool True when an email was sent.
	 */
	public static function run() {
		$mode = RVSR_Settings::get()['digest'];
		if ( ! in_array( $mode, array( 'weekly', 'monthly' ), true ) ) {
			return false;
		}
		$gap  = 'weekly' === $mode ? 7 * DAY_IN_SECONDS : 30 * DAY_IN_SECONDS;
		$last = (int) get_option( self::LAST_SENT, 0 );
		if ( $last && ( time() - $last ) < $gap - HOUR_IN_SECONDS ) {
			return false;
		}
		$message = self::build_message();
		if ( null === $message ) {
			return false;
		}
		$sent = wp_mail( self::recipient(), $message['subject'], $message['body'] );
		if ( $sent ) {
			update_option( self::LAST_SENT, time(), false );
		}
		return (bool) $sent;
	}
}
