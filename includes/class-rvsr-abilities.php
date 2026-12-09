<?php
/**
 * Abilities for AI agents (WordPress Abilities API, WordPress 6.9+).
 *
 * @package ReviewedAndSourced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers three abilities. Nothing happens on WordPress versions without the Abilities API.
 */
class RVSR_Abilities {

	const CATEGORY = 'reviewed-and-sourced';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the category.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Reviewed and Sourced', 'reviewed-and-sourced' ),
				'description' => __( 'Article review dates and reviewers.', 'reviewed-and-sourced' ),
			)
		);
	}

	/**
	 * Meta for an ability. MCP exposure is off unless the owner switched it on.
	 *
	 * @param bool $read_only Whether the ability only reads.
	 * @return array
	 */
	private static function meta( $read_only ) {
		return array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => $read_only,
				'destructive' => false,
				'idempotent'  => true,
			),
			'mcp'          => array(
				'public' => ! empty( RVSR_Settings::get()['agent_access'] ),
			),
		);
	}

	/**
	 * Register the abilities.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$item = array(
			'type'       => 'object',
			'properties' => array(
				'id'        => array( 'type' => 'integer' ),
				'title'     => array( 'type' => 'string' ),
				'status'    => array( 'type' => 'string' ),
				'reviewed'  => array( 'type' => 'string' ),
				'next'      => array( 'type' => 'string' ),
				'reviewers' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);

		wp_register_ability(
			'reviewed-and-sourced/list-due-reviews',
			array(
				'label'               => __( 'List articles that need a review', 'reviewed-and-sourced' ),
				'description'         => __( 'Lists published articles by review status: overdue, due in 30 days, or never reviewed.', 'reviewed-and-sourced' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'status' => array(
							'type'    => 'string',
							'enum'    => array( 'overdue', 'soon', 'never' ),
							'default' => 'overdue',
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total' => array( 'type' => 'integer' ),
						'items' => array(
							'type'  => 'array',
							'items' => $item,
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'list_due' ),
				'permission_callback' => array( __CLASS__, 'can_list' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'reviewed-and-sourced/get-review-status',
			array(
				'label'               => __( 'Get the review status of an article', 'reviewed-and-sourced' ),
				'description'         => __( 'Returns the reviewers, last review date, next due date and status of one article.', 'reviewed-and-sourced' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $item,
				'execute_callback'    => array( __CLASS__, 'get_status' ),
				'permission_callback' => array( __CLASS__, 'can_edit_input_post' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'reviewed-and-sourced/set-reviewed',
			array(
				'label'               => __( 'Mark an article as reviewed', 'reviewed-and-sourced' ),
				'description'         => __( 'Sets the last review date (today by default) and the next due date. It does not change reviewers or content.', 'reviewed-and-sourced' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'reviewed_date' => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}-\d{2}$',
						),
						'next_review'   => array(
							'type'    => 'string',
							'pattern' => '^\d{4}-\d{2}-\d{2}$',
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $item,
				'execute_callback'    => array( __CLASS__, 'set_reviewed' ),
				'permission_callback' => array( __CLASS__, 'can_review_input_post' ),
				'meta'                => self::meta( false ),
			)
		);
	}

	/**
	 * Permission for the list: editors and above. The list itself is then limited to posts the user can edit.
	 *
	 * @return bool
	 */
	public static function can_list() {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Permission: the user can edit the post named in the input.
	 *
	 * @param mixed $input Ability input.
	 * @return bool
	 */
	public static function can_edit_input_post( $input = null ) {
		$post_id = is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		return $post_id && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Permission: the user may record a review on the article named in the input.
	 *
	 * @param mixed $input Ability input.
	 * @return bool
	 */
	public static function can_review_input_post( $input = null ) {
		$post_id = is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		return $post_id && RVSR_Reviewer::can_review( $post_id );
	}

	/**
	 * Names of reviewers who are published. Drafts and private reviewers are never returned.
	 *
	 * @param array $reviewer_ids Reviewer post IDs.
	 * @return string[]
	 */
	private static function public_reviewer_names( $reviewer_ids ) {
		$names = array();
		foreach ( array_map( 'absint', (array) $reviewer_ids ) as $rid ) {
			if ( RVSR_Reviewer::POST_TYPE === get_post_type( $rid ) && 'publish' === get_post_status( $rid ) ) {
				$names[] = get_the_title( $rid );
			}
		}
		return $names;
	}

	/**
	 * One row for a post, in the shared output shape.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error
	 */
	private static function row_for( $post_id ) {
		if ( ! in_array( get_post_type( $post_id ), RVSR_Settings::post_types(), true ) ) {
			return new WP_Error( 'rvsr_not_enabled', __( 'The review panel is not enabled for this content.', 'reviewed-and-sourced' ) );
		}
		$reviewed = (string) get_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWED, true );
		$next     = (string) get_post_meta( $post_id, RVSR_Post_Panel::META_NEXT, true );
		$names    = self::public_reviewer_names( (array) get_post_meta( $post_id, RVSR_Post_Panel::META_REVIEWERS, true ) );
		return array(
			'id'        => (int) $post_id,
			'title'     => get_the_title( $post_id ),
			'status'    => RVSR_Queue::status_for( $reviewed, $next, RVSR_Queue::today() ),
			'reviewed'  => $reviewed,
			'next'      => $next,
			'reviewers' => $names,
		);
	}

	/**
	 * Ability: list due reviews.
	 *
	 * @param mixed $input Ability input.
	 * @return array
	 */
	public static function list_due( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$status = isset( $input['status'] ) ? $input['status'] : 'overdue';
		$limit  = isset( $input['limit'] ) ? max( 1, min( 100, absint( $input['limit'] ) ) ) : 20;
		$rows   = array();
		// Only articles this user may edit, and only published reviewers' names.
		foreach ( RVSR_Queue::filter_items( RVSR_Queue::get_items( true ), $status, 0 ) as $row ) {
			$row['reviewers'] = self::public_reviewer_names( $row['reviewer_ids'] );
			$rows[]           = $row;
		}
		$items = array();
		foreach ( array_slice( $rows, 0, $limit ) as $row ) {
			$items[] = array(
				'id'        => $row['id'],
				'title'     => $row['title'],
				'status'    => $row['status'],
				'reviewed'  => $row['reviewed'],
				'next'      => $row['next'],
				'reviewers' => $row['reviewers'],
			);
		}
		return array(
			'total' => count( $rows ),
			'items' => $items,
		);
	}

	/**
	 * Ability: get one post's status.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_status( $input = null ) {
		return self::row_for( is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0 );
	}

	/**
	 * Ability: mark reviewed.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function set_reviewed( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		$check   = self::row_for( $post_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		RVSR_Queue::set_reviewed( $post_id );
		foreach ( array(
			'reviewed_date' => RVSR_Post_Panel::META_REVIEWED,
			'next_review'   => RVSR_Post_Panel::META_NEXT,
		) as $field => $meta_key ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}
			$date = RVSR_Post_Panel::sanitize_date( $input[ $field ] );
			if ( '' === $date ) {
				return new WP_Error( 'rvsr_bad_date', __( 'Dates must be real dates in the form YYYY-MM-DD.', 'reviewed-and-sourced' ) );
			}
			update_post_meta( $post_id, $meta_key, $date );
		}
		return self::row_for( $post_id );
	}
}
