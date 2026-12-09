<?php
/**
 * Review queue: which posts need a review.
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue screen and the data behind it.
 */
class RVSR_Queue {

	const PER_PAGE = 25;
	const LIMIT    = 1000;

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_rvsr_mark_reviewed', array( __CLASS__, 'mark_reviewed' ) );
	}

	/**
	 * Add the queue screen under the Reviewers menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . RVSR_Reviewer::POST_TYPE,
			__( 'Review queue', 'reviewed-and-sourced' ),
			__( 'Review queue', 'reviewed-and-sourced' ),
			'edit_others_posts',
			'rvsr-queue',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Today in the site's time zone (Y-m-d).
	 *
	 * @return string
	 */
	public static function today() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Status of one post: never, overdue, soon or ok.
	 *
	 * @param string $reviewed Last reviewed date or empty.
	 * @param string $next     Next review date or empty.
	 * @param string $today    Today (Y-m-d).
	 * @return string
	 */
	public static function status_for( $reviewed, $next, $today ) {
		if ( '' === $reviewed ) {
			return 'never';
		}
		if ( '' === $next ) {
			return 'ok';
		}
		if ( $next < $today ) {
			return 'overdue';
		}
		$limit = gmdate( 'Y-m-d', strtotime( $today . ' +30 days' ) );
		return $next <= $limit ? 'soon' : 'ok';
	}

	/**
	 * All queue rows (up to LIMIT posts), with status and reviewers.
	 * Reviewer names are only those of published reviewers. With $visible_only, only articles the current user can edit.
	 *
	 * @param bool $visible_only Leave out articles the current user cannot edit.
	 * @return array[] Each: id, title, type, reviewer_ids, reviewers, reviewed, next, status.
	 */
	public static function get_items( $visible_only = false ) {
		$types = RVSR_Settings::post_types();
		if ( empty( $types ) ) {
			return array();
		}
		$ids   = get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'posts_per_page'         => self::LIMIT,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
			)
		);
		$today = self::today();
		$rows  = array();
		foreach ( $ids as $id ) {
			if ( $visible_only && ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$reviewed = (string) get_post_meta( $id, RVSR_Post_Panel::META_REVIEWED, true );
			$next     = (string) get_post_meta( $id, RVSR_Post_Panel::META_NEXT, true );
			$rids     = array_map( 'absint', (array) get_post_meta( $id, RVSR_Post_Panel::META_REVIEWERS, true ) );
			$names    = array();
			foreach ( $rids as $rid ) {
				if ( RVSR_Reviewer::POST_TYPE === get_post_type( $rid ) && 'publish' === get_post_status( $rid ) ) {
					$names[] = get_the_title( $rid );
				}
			}
			$rows[] = array(
				'id'           => (int) $id,
				'title'        => get_the_title( $id ),
				'type'         => get_post_type( $id ),
				'reviewer_ids' => $rids,
				'reviewers'    => $names,
				'reviewed'     => $reviewed,
				'next'         => $next,
				'status'       => self::status_for( $reviewed, $next, $today ),
			);
		}
		return $rows;
	}

	/**
	 * Keep rows matching a status and optionally a reviewer; sort by urgency.
	 *
	 * @param array[] $rows        Rows from get_items().
	 * @param string  $status      never, overdue, soon, ok or all.
	 * @param int     $reviewer_id Reviewer post ID or 0.
	 * @return array[]
	 */
	public static function filter_items( $rows, $status, $reviewer_id ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( 'all' !== $status && $row['status'] !== $status ) {
				continue;
			}
			if ( $reviewer_id && ! in_array( $reviewer_id, $row['reviewer_ids'], true ) ) {
				continue;
			}
			$out[] = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$da = '' === $a['next'] ? '9999-12-31' : $a['next'];
				$db = '' === $b['next'] ? '9999-12-31' : $b['next'];
				return strcmp( $da, $db );
			}
		);
		return $out;
	}

	/**
	 * Count rows per status.
	 *
	 * @param array[] $rows Rows.
	 * @return int[]
	 */
	public static function counts( $rows ) {
		$counts = array(
			'overdue' => 0,
			'soon'    => 0,
			'never'   => 0,
			'ok'      => 0,
		);
		foreach ( $rows as $row ) {
			++$counts[ $row['status'] ];
		}
		return $counts;
	}

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function label( $status ) {
		$labels = array(
			'overdue' => __( 'Overdue', 'reviewed-and-sourced' ),
			'soon'    => __( 'Due in 30 days', 'reviewed-and-sourced' ),
			'never'   => __( 'Never reviewed', 'reviewed-and-sourced' ),
			'ok'      => __( 'Up to date', 'reviewed-and-sourced' ),
			'all'     => __( 'All', 'reviewed-and-sourced' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Mark one post as reviewed today and set the next date.
	 *
	 * @return void
	 */
	public static function mark_reviewed() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'rvsr_mark_' . $post_id );
		if ( ! $post_id || ! RVSR_Reviewer::can_review( $post_id ) || ! in_array( get_post_type( $post_id ), RVSR_Settings::post_types(), true ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'reviewed-and-sourced' ), '', array( 'response' => 403 ) );
		}
		self::set_reviewed( $post_id );
		wp_safe_redirect( add_query_arg( 'rvsr_done', 1, admin_url( 'edit.php?post_type=' . RVSR_Reviewer::POST_TYPE . '&page=rvsr-queue' ) ) );
		exit;
	}

	/**
	 * Set last reviewed = today and next review = today + interval.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function set_reviewed( $post_id ) {
		$today  = self::today();
		$months = max( 1, min( 60, (int) RVSR_Settings::get()['review_interval'] ) );
		update_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWED, $today );
		update_post_meta( $post_id, RVSR_Post_Panel::META_NEXT, gmdate( 'Y-m-d', strtotime( $today . ' +' . $months . ' months' ) ) );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$allowed = array( 'overdue', 'soon', 'never', 'ok', 'all' );
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'overdue'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status  = in_array( $status, $allowed, true ) ? $status : 'overdue';
		$rev     = isset( $_GET['reviewer'] ) ? absint( $_GET['reviewer'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$all     = self::get_items( true );
		$counts  = self::counts( $all );
		$rows    = self::filter_items( $all, $status, $rev );
		$total   = count( $rows );
		$rows    = array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$base    = admin_url( 'edit.php?post_type=' . RVSR_Reviewer::POST_TYPE . '&page=rvsr-queue' );
		$people  = get_posts(
			array(
				'post_type'      => RVSR_Reviewer::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Review queue', 'reviewed-and-sourced' ); ?></h1>
			<?php if ( isset( $_GET['rvsr_done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Marked as reviewed today.', 'reviewed-and-sourced' ); ?></p></div>
			<?php endif; ?>
			<ul class="subsubsub">
				<?php
				$links = array();
				foreach ( array( 'overdue', 'soon', 'never', 'ok' ) as $key ) {
					$url     = add_query_arg(
						array(
							'status'   => $key,
							'reviewer' => $rev,
						),
						$base
					);
					$links[] = '<li><a href="' . esc_url( $url ) . '"' . ( $status === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( self::label( $key ) ) . ' <span class="count">(' . (int) $counts[ $key ] . ')</span></a>';
				}
				echo wp_kses_post( implode( ' | </li>', $links ) . '</li>' );
				?>
			</ul>
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" style="clear:both;margin:1em 0">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( RVSR_Reviewer::POST_TYPE ); ?>" />
				<input type="hidden" name="page" value="rvsr-queue" />
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
				<label for="rvsr-q-reviewer" class="screen-reader-text"><?php esc_html_e( 'Filter by reviewer', 'reviewed-and-sourced' ); ?></label>
				<select id="rvsr-q-reviewer" name="reviewer">
					<option value="0"><?php esc_html_e( 'All reviewers', 'reviewed-and-sourced' ); ?></option>
					<?php foreach ( $people as $person ) : ?>
						<option value="<?php echo absint( $person->ID ); ?>" <?php selected( $rev, $person->ID ); ?>><?php echo esc_html( get_the_title( $person ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Filter', 'reviewed-and-sourced' ), 'secondary', '', false ); ?>
			</form>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Title', 'reviewed-and-sourced' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reviewed by', 'reviewed-and-sourced' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last reviewed', 'reviewed-and-sourced' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Next review due', 'reviewed-and-sourced' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'reviewed-and-sourced' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'reviewed-and-sourced' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'Nothing here.', 'reviewed-and-sourced' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( get_edit_post_link( $row['id'] ) ); ?>"><?php echo esc_html( $row['title'] ); ?></a></td>
						<td><?php echo esc_html( implode( ', ', $row['reviewers'] ) ); ?></td>
						<td><?php echo esc_html( '' === $row['reviewed'] ? '-' : date_i18n( get_option( 'date_format' ), strtotime( $row['reviewed'] ) ) ); ?></td>
						<td><?php echo esc_html( '' === $row['next'] ? '-' : date_i18n( get_option( 'date_format' ), strtotime( $row['next'] ) ) ); ?></td>
						<td><?php echo esc_html( self::label( $row['status'] ) ); ?></td>
						<td>
							<?php if ( RVSR_Reviewer::can_review( $row['id'] ) ) : ?>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rvsr_mark_reviewed&post=' . $row['id'] ), 'rvsr_mark_' . $row['id'] ) ); ?>"><?php esc_html_e( 'Mark reviewed today', 'reviewed-and-sourced' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $total / self::PER_PAGE );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg(
								'paged',
								'%#%',
								add_query_arg(
									array(
										'status'   => $status,
										'reviewer' => $rev,
									),
									$base
								)
							),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				echo '</div></div>';
			}
			if ( count( $all ) >= self::LIMIT ) {
				echo '<p class="description">' . esc_html(
					/* translators: %d: number of posts. */
					sprintf( __( 'Only the first %d posts are checked.', 'reviewed-and-sourced' ), self::LIMIT )
				) . '</p>';
			}
			?>
		</div>
		<?php
	}
}
