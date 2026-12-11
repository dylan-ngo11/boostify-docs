<?php
/**
 * Registers the "docs" post type and the "doc_tag" taxonomy.
 *
 * The names, rewrite slugs and supports match weDocs, so every existing
 * doc, URL and tag keeps working the moment weDocs is switched off.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Post_Types {

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'wp_insert_post_data', array( $this, 'preset_parent' ), 10, 2 );
	}

	public static function register() {
		if ( post_type_exists( BDOCS_POST_TYPE ) ) {
			return;
		}

		$labels = array(
			'name'               => _x( 'Docs', 'post type general name', 'boostify-docs' ),
			'singular_name'      => _x( 'Doc', 'post type singular name', 'boostify-docs' ),
			'menu_name'          => __( 'Docs', 'boostify-docs' ),
			'all_items'          => __( 'All Docs', 'boostify-docs' ),
			'add_new'            => __( 'Add New', 'boostify-docs' ),
			'add_new_item'       => __( 'Add New Doc', 'boostify-docs' ),
			'edit_item'          => __( 'Edit Doc', 'boostify-docs' ),
			'new_item'           => __( 'New Doc', 'boostify-docs' ),
			'view_item'          => __( 'View Doc', 'boostify-docs' ),
			'search_items'       => __( 'Search Docs', 'boostify-docs' ),
			'not_found'          => __( 'No docs found', 'boostify-docs' ),
			'not_found_in_trash' => __( 'No docs found in Trash', 'boostify-docs' ),
			'parent_item_colon'  => __( 'Parent Doc:', 'boostify-docs' ),
		);

		register_post_type(
			BDOCS_POST_TYPE,
			apply_filters(
				'bdocs_post_type_args',
				array(
					'labels'              => $labels,
					'public'              => true,
					'publicly_queryable'  => true,
					'exclude_from_search' => false,
					'show_ui'             => true,
					'show_in_menu'        => 'bdocs', // Our own top-level menu (see BDocs_Admin).
					'show_in_nav_menus'   => true,
					'show_in_admin_bar'   => true,
					'show_in_rest'        => true,    // Block editor + REST API.
					'hierarchical'        => true,
					'has_archive'         => false,
					'query_var'           => true,
					'capability_type'     => 'post',
					'map_meta_cap'        => true,
					'menu_icon'           => 'dashicons-media-document',
					'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'page-attributes', 'comments', 'author', 'excerpt', 'custom-fields' ),
					'taxonomies'          => array( BDOCS_TAXONOMY ),
					'rewrite'             => array(
						'slug'       => 'docs',
						'with_front' => true,
						'pages'      => true,
						'feeds'      => true,
					),
				)
			)
		);

		register_taxonomy(
			BDOCS_TAXONOMY,
			array( BDOCS_POST_TYPE ),
			apply_filters(
				'bdocs_taxonomy_args',
				array(
					'labels'            => array(
						'name'          => _x( 'Tags', 'taxonomy general name', 'boostify-docs' ),
						'singular_name' => _x( 'Tag', 'taxonomy singular name', 'boostify-docs' ),
						'menu_name'     => __( 'Tags', 'boostify-docs' ),
						'all_items'     => __( 'All Tags', 'boostify-docs' ),
						'edit_item'     => __( 'Edit Tag', 'boostify-docs' ),
						'add_new_item'  => __( 'Add New Tag', 'boostify-docs' ),
						'search_items'  => __( 'Search Tags', 'boostify-docs' ),
					),
					'hierarchical'      => false,
					'public'            => true,
					'show_ui'           => true,
					'show_admin_column' => true,
					'show_in_nav_menus' => true,
					'show_tagcloud'     => true,
					'show_in_rest'      => true,
					'rewrite'           => array(
						'slug'         => 'doc-tag',
						'with_front'   => true,
						'hierarchical' => false,
					),
				)
			)
		);
	}

	/**
	 * Rebuild rewrite rules once after weDocs has been deactivated.
	 */
	public function maybe_flush() {
		if ( get_option( 'bdocs_flush_rewrite' ) ) {
			delete_option( 'bdocs_flush_rewrite' );
			flush_rewrite_rules();
		}
	}

	/**
	 * "Add section / Add article" links in the Docs manager open
	 * post-new.php?post_type=docs&bdocs_parent=ID. Pre-set the parent on the
	 * auto-draft so both the classic and the block editor start with it.
	 *
	 * @param array $data    Post data.
	 * @param array $postarr Raw post array.
	 */
	public function preset_parent( $data, $postarr ) {
		if (
			is_admin()
			&& BDOCS_POST_TYPE === $data['post_type']
			&& 'auto-draft' === $data['post_status']
			&& ! empty( $_GET['bdocs_parent'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			$parent = absint( $_GET['bdocs_parent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $parent && BDOCS_POST_TYPE === get_post_type( $parent ) && current_user_can( 'edit_post', $parent ) ) {
				$data['post_parent'] = $parent;
				$data['menu_order']  = count( get_children( array( 'post_parent' => $parent, 'post_type' => BDOCS_POST_TYPE ) ) );
			}
		}
		return $data;
	}
}
