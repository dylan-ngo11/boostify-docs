<?php
/**
 * AJAX handlers (front end + admin sorting).
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Ajax {

	const DOCS_CACHE_KEY = 'bdocs_search_index';

	public function __construct() {
		foreach ( array( 'feedback', 'get_docs', 'search' ) as $action ) {
			add_action( 'wp_ajax_bdocs_' . $action, array( $this, $action ) );
			add_action( 'wp_ajax_nopriv_bdocs_' . $action, array( $this, $action ) );
		}

		add_action( 'wp_ajax_bdocs_sort', array( $this, 'sort' ) );

		// Invalidate the search index whenever a doc changes.
		add_action( 'save_post_' . BDOCS_POST_TYPE, array( __CLASS__, 'flush_index' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_index' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush_index' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'flush_index' ) );
	}

	public static function flush_index() {
		delete_transient( self::DOCS_CACHE_KEY );
	}

	/**
	 * Helpful / not helpful vote.
	 *
	 * No nonce on purpose: doc pages are served from the page cache, where a
	 * nonce goes stale. Votes are de-duplicated per visitor by cookie and
	 * throttled per IP.
	 */
	public function feedback() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$type    = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$thanks = '<div class="boostifydoc-feedback-wrap voted boostifydoc-hide-print">' . esc_html__( 'Thanks for your feedback!', 'boostify-docs' ) . '</div>';

		if ( ! $post_id || ! in_array( $type, array( 'positive', 'negative' ), true ) || BDOCS_POST_TYPE !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
			wp_send_json_error( '<div class="boostifydoc-alert boostifydoc-alert-danger">' . esc_html__( 'Invalid request.', 'boostify-docs' ) . '</div>' );
		}

		if ( bdocs_visitor_has_voted( $post_id ) ) {
			wp_send_json_success( $thanks );
		}

		// Simple per-IP throttle: max 30 votes per hour.
		$ip_key = 'bdocs_votes_' . md5( $this->client_ip() );
		$count  = (int) get_transient( $ip_key );
		if ( $count >= 30 ) {
			wp_send_json_success( $thanks );
		}
		set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

		$meta_key = '_bdocs_' . $type;
		update_post_meta( $post_id, $meta_key, bdocs_get_votes( $post_id, $type ) + 1 );

		$voted   = array();
		$current = isset( $_COOKIE['bdocs_response'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['bdocs_response'] ) ) : '';
		if ( $current ) {
			$voted = array_filter( array_map( 'absint', explode( ',', $current ) ) );
		}
		$voted[] = $post_id;
		$voted   = array_slice( array_unique( $voted ), -200 );

		setcookie( 'bdocs_response', implode( ',', $voted ), time() + YEAR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );

		do_action( 'bdocs_feedback_recorded', $post_id, $type );

		wp_send_json_success( $thanks );
	}

	/**
	 * Light-weight index for the quick-search modal:
	 * items: [ {i: id, t: title, u: url, p: parent} ], byId: { id: item }
	 */
	public function get_docs() {
		$data = get_transient( self::DOCS_CACHE_KEY );

		if ( false === $data ) {
			$posts = get_posts(
				array(
					'post_type'        => BDOCS_POST_TYPE,
					'post_status'      => 'publish',
					'posts_per_page'   => -1,
					'orderby'          => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'suppress_filters' => false,
					'no_found_rows'    => true,
				)
			);

			$items = array();
			$by_id = array();
			foreach ( $posts as $p ) {
				$item = array(
					'i' => (int) $p->ID,
					't' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
					'u' => get_permalink( $p ),
					'p' => (int) $p->post_parent,
				);

				$items[]              = $item;
				$by_id[ (int) $p->ID ] = $item;
			}

			$data = array(
				'items' => $items,
				'byId'  => (object) $by_id,
			);
			set_transient( self::DOCS_CACHE_KEY, $data, DAY_IN_SECONDS );
		}

		wp_send_json_success( $data );
	}

	/**
	 * Live search for the docs listing: title + content, optionally limited to
	 * one theme (top-level doc and everything below it).
	 */
	public function search() {
		$q     = isset( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$theme = isset( $_REQUEST['theme'] ) ? absint( $_REQUEST['theme'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$q = trim( $q );
		if ( mb_strlen( $q ) < 2 ) {
			wp_send_json_success( array( 'items' => array() ) );
		}
		$q = mb_substr( $q, 0, 100 );

		$args = array(
			'post_type'           => BDOCS_POST_TYPE,
			'post_status'         => 'publish',
			's'                   => $q,
			'posts_per_page'      => (int) apply_filters( 'bdocs_live_search_limit', 10 ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'has_password'        => false,
		);

		if ( $theme ) {
			$ids = bdocs_get_theme_scope( $theme );
			if ( ! $ids ) {
				wp_send_json_success( array( 'items' => array() ) );
			}
			$args['post__in'] = $ids;
		}

		$query = new WP_Query( apply_filters( 'bdocs_live_search_args', $args, $q, $theme ) );
		$items = array();

		foreach ( $query->posts as $post ) {
			$ancestors = array_reverse( get_post_ancestors( $post ) );
			$path      = array();
			foreach ( $ancestors as $ancestor_id ) {
				$path[] = html_entity_decode( get_the_title( $ancestor_id ), ENT_QUOTES, 'UTF-8' );
			}

			$items[] = array(
				'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'     => get_permalink( $post ),
				'path'    => $path,
				'snippet' => $this->snippet( $post, $q ),
			);
		}

		wp_send_json_success(
			array(
				'items' => $items,
				'more'  => add_query_arg(
					array_filter(
						array(
							's'           => $q,
							'post_type'   => BDOCS_POST_TYPE,
							'bdocs_theme' => $theme ? $theme : null,
						)
					),
					home_url( '/' )
				),
			)
		);
	}

	/**
	 * Short plain-text excerpt around the first match.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $q    Query.
	 */
	private function snippet( $post, $q ) {
		$text = $post->post_excerpt ? $post->post_excerpt : $post->post_content;
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $text ) ) ) ) );
		// Some imported content stores quotes as \' or \" – show them as plain quotes.
		$text = preg_replace( '/\\\\+([\'"])/', '$1', $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		if ( '' === $text ) {
			return '';
		}

		$pos   = mb_stripos( $text, $q );
		$start = false === $pos ? 0 : max( 0, $pos - 50 );
		$out   = mb_substr( $text, $start, 140 );

		return ( $start > 0 ? '…' : '' ) . $out . ( mb_strlen( $text ) > $start + 140 ? '…' : '' );
	}


	/**
	 * Admin: save order from the Docs manager.
	 */
	public function sort() {
		check_ajax_referer( 'bdocs-admin', 'nonce' );

		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$ids = array_values( array_filter( $ids ) );

		if ( ! $ids ) {
			wp_send_json_error();
		}

		global $wpdb;

		foreach ( $ids as $order => $id ) {
			if ( ! in_array( get_post_type( $id ), array( BDOCS_POST_TYPE, 'bdocs_template' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			// Direct update: reordering must not bump the "Updated on" date.
			$wpdb->update( $wpdb->posts, array( 'menu_order' => (int) $order ), array( 'ID' => $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $id );
		}

		self::flush_index();
		wp_send_json_success();
	}

	private function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
