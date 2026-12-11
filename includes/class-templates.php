<?php
/**
 * Doc templates: a reusable Doc > Section > Article tree with placeholders
 * ({{theme_name}}, {{theme_slug}}, {{THEME_NAME}}) that generates the docs
 * of a new theme in one go.
 *
 * Templates live in their own non-public post type, so they never show up in
 * the docs listing, search, sitemap or front end.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Templates {

	const POST_TYPE = 'bdocs_template';
	const SLUG_META  = '_bdocs_tpl_slug';
	const LABEL_META = '_bdocs_tpl_label';
	const PAGE      = 'bdocs-templates';

	/**
	 * Meta keys never copied between templates and docs.
	 *
	 * @var string[]
	 */
	private static $skip_meta = array(
		'_edit_lock',
		'_edit_last',
		'_wp_old_slug',
		'_wp_old_date',
		'_wp_trash_meta_status',
		'_wp_trash_meta_time',
		'_wp_desired_post_slug',
		'_bdocs_positive',
		'_bdocs_negative',
		'positive',
		'negative',
		self::SLUG_META,
		self::LABEL_META,
	);

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register' ), 6 );
		add_filter( 'wp_insert_post_data', array( $this, 'preset_parent' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'menu' ), 10 );
			add_filter( 'parent_file', array( $this, 'parent_file' ) );
			add_filter( 'submenu_file', array( $this, 'submenu_file' ) );
			add_action( 'admin_post_bdocs_generate', array( $this, 'handle_generate' ) );
			add_action( 'admin_post_bdocs_make_template', array( $this, 'handle_make_template' ) );
			add_action( 'edit_form_after_title', array( $this, 'editor_hint' ) );
			add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'add_meta_box' ) );
			add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_label' ) );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'boostify-docs generate', array( $this, 'cli_generate' ) );
		}
	}

	public static function register() {
		if ( post_type_exists( self::POST_TYPE ) ) {
			return;
		}

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Doc Templates', 'boostify-docs' ),
					'singular_name'      => __( 'Doc Template', 'boostify-docs' ),
					'add_new'            => __( 'Add New', 'boostify-docs' ),
					'add_new_item'       => __( 'Add New Template Item', 'boostify-docs' ),
					'edit_item'          => __( 'Edit Template Item', 'boostify-docs' ),
					'new_item'           => __( 'New Template Item', 'boostify-docs' ),
					'search_items'       => __( 'Search Templates', 'boostify-docs' ),
					'not_found'          => __( 'No templates found', 'boostify-docs' ),
					'not_found_in_trash' => __( 'No templates found in Trash', 'boostify-docs' ),
					'parent_item_colon'  => __( 'Parent:', 'boostify-docs' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false, // Reached from Docs → Templates.
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,  // Block editor.
				'hierarchical'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'editor', 'thumbnail', 'revisions', 'page-attributes', 'excerpt', 'custom-fields' ),
				'taxonomies'          => array( BDOCS_TAXONOMY ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Placeholders
	 * ------------------------------------------------------------------ */

	/**
	 * Placeholder => description, shown in the admin.
	 */
	public static function placeholders() {
		return array(
			'{{theme_name}}' => __( 'Theme name as typed, e.g. Woostify', 'boostify-docs' ),
			'{{THEME_NAME}}' => __( 'Theme name in capitals, e.g. WOOSTIFY', 'boostify-docs' ),
			'{{theme_slug}}' => __( 'Theme slug, e.g. woostify', 'boostify-docs' ),
		);
	}

	/**
	 * Values used to fill the placeholders.
	 *
	 * @param string $name Theme name.
	 * @param string $slug Theme slug (derived from the name when empty).
	 */
	public static function make_vars( $name, $slug = '' ) {
		$name = trim( wp_strip_all_tags( (string) $name ) );
		$slug = sanitize_title( '' !== trim( (string) $slug ) ? $slug : $name );

		return array(
			'{{theme_name}}' => $name,
			'{{THEME_NAME}}' => function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $name ) : strtoupper( $name ),
			'{{theme_slug}}' => $slug,
		);
	}

	/**
	 * Fill placeholders in a string, or recursively in an array.
	 *
	 * @param mixed $value Value.
	 * @param array $vars  Placeholder => value.
	 */
	public static function fill( $value, $vars ) {
		if ( is_string( $value ) ) {
			return strtr( $value, $vars );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::fill( $v, $vars );
			}
		}
		return $value;
	}

	/**
	 * The reverse of fill(): turn a real theme's name/slug back into
	 * placeholders. URLs are left untouched so image and link addresses keep
	 * pointing at existing files.
	 *
	 * @param mixed $value Value.
	 * @param array $map   Real text => placeholder (longest first).
	 */
	public static function unfill( $value, $map ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::unfill( $v, $map );
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value || ! $map ) {
			return $value;
		}

		// Split around URLs (also JSON-escaped ones: https:\/\/...).
		$parts = preg_split( '#((?:https?:)?(?:\\\\?/){2}[^\s"\'<>()\[\]]+)#i', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return strtr( $value, $map );
		}
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) { // Odd indexes are the captured URLs.
				$parts[ $i ] = strtr( $part, $map );
			}
		}
		return implode( '', $parts );
	}

	/* ---------------------------------------------------------------------
	 * Copying trees
	 * ------------------------------------------------------------------ */

	/**
	 * Every item of a tree, parents before children.
	 *
	 * @param int    $root_id   Root post.
	 * @param string $post_type Post type.
	 * @return WP_Post[]
	 */
	public static function get_branch( $root_id, $post_type ) {
		$root = get_post( $root_id );
		if ( ! $root || $post_type !== $root->post_type ) {
			return array();
		}

		$all = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		);

		$by_parent = array();
		foreach ( $all as $p ) {
			$by_parent[ (int) $p->post_parent ][] = $p;
		}

		$out  = array( $root );
		$walk = static function ( $parent ) use ( &$walk, &$out, $by_parent ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $child ) {
				$out[] = $child;
				$walk( (int) $child->ID );
			}
		};
		$walk( (int) $root->ID );

		return $out;
	}

	/**
	 * Copy a tree into another post type, transforming the texts.
	 *
	 * @param int      $root_id   Source root.
	 * @param string   $from_type Source post type.
	 * @param string   $to_type   Target post type.
	 * @param callable $transform function( $value ) for titles, content, excerpts, meta.
	 * @param array    $args {
	 *     @type string   $status     Status of the new posts ('' keeps the source status).
	 *     @type string   $root_title Title of the new root ('' = transformed source title).
	 *     @type string   $root_slug  Slug of the new root.
	 *     @type callable $slug       function( WP_Post $source, string $new_title ) returning post_name.
	 *     @type bool     $thumbnail  Copy featured images.
	 * }
	 * @return int|WP_Error New root ID.
	 */
	public static function copy_tree( $root_id, $from_type, $to_type, $transform, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'status'     => '',
				'root_title' => '',
				'root_slug'  => '',
				'slug'       => null,
				'thumbnail'  => true,
			)
		);

		$items = self::get_branch( $root_id, $from_type );
		if ( ! $items ) {
			return new WP_Error( 'bdocs_no_source', __( 'The selected source was not found.', 'boostify-docs' ) );
		}

		$map     = array(); // Old ID => new ID.
		$root_id = (int) $items[0]->ID;
		$new_ids = array();

		// Many inserts: do not refresh the search index for every single one.
		remove_action( 'save_post_' . BDOCS_POST_TYPE, array( 'BDocs_Ajax', 'flush_index' ) );
		wp_defer_term_counting( true );

		foreach ( $items as $src ) {
			$is_root = (int) $src->ID === $root_id;
			$title   = $is_root && '' !== $args['root_title'] ? $args['root_title'] : call_user_func( $transform, $src->post_title );

			if ( $is_root && '' !== $args['root_slug'] ) {
				$slug = $args['root_slug'];
			} elseif ( is_callable( $args['slug'] ) ) {
				$slug = call_user_func( $args['slug'], $src, $title );
			} else {
				$slug = '';
			}

			$parent = $is_root ? 0 : ( isset( $map[ (int) $src->post_parent ] ) ? $map[ (int) $src->post_parent ] : 0 );
			$status = '' !== $args['status'] ? $args['status'] : $src->post_status;
			if ( 'future' === $status ) {
				$status = 'draft';
			}

			$new_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'      => $to_type,
						'post_status'    => $status,
						'post_title'     => $title,
						'post_name'      => $slug,
						'post_content'   => call_user_func( $transform, $src->post_content ),
						'post_excerpt'   => call_user_func( $transform, $src->post_excerpt ),
						'post_parent'    => $parent,
						'menu_order'     => (int) $src->menu_order,
						'post_author'    => get_current_user_id() ? get_current_user_id() : (int) $src->post_author,
						'comment_status' => $src->comment_status,
						'ping_status'    => $src->ping_status,
					)
				),
				true
			);

			if ( is_wp_error( $new_id ) ) {
				self::after_copy();
				return $new_id;
			}

			$map[ (int) $src->ID ] = (int) $new_id;
			$new_ids[]             = (int) $new_id;

			// Meta (featured image, page builder data, ...).
			foreach ( get_post_meta( $src->ID ) as $key => $values ) {
				if ( in_array( $key, self::$skip_meta, true ) || ( '_thumbnail_id' === $key && ! $args['thumbnail'] ) ) {
					continue;
				}
				foreach ( $values as $raw ) {
					$value = call_user_func( $transform, maybe_unserialize( $raw ) );
					add_post_meta( $new_id, $key, wp_slash( $value ) );
				}
			}

			// Template slug with placeholders, so slugs survive the round trip.
			if ( self::POST_TYPE === $to_type && '' !== $src->post_name && ! $is_root ) {
				update_post_meta( $new_id, self::SLUG_META, call_user_func( $transform, $src->post_name ) );
			}

			// Tags.
			$tags = wp_get_object_terms( $src->ID, BDOCS_TAXONOMY, array( 'fields' => 'ids' ) );
			if ( $tags && ! is_wp_error( $tags ) ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $tags ), BDOCS_TAXONOMY );
			}
		}

		self::after_copy();

		return $map[ $root_id ];
	}

	private static function after_copy() {
		wp_defer_term_counting( false );
		add_action( 'save_post_' . BDOCS_POST_TYPE, array( 'BDocs_Ajax', 'flush_index' ) );
		if ( class_exists( 'BDocs_Ajax' ) ) {
			BDocs_Ajax::flush_index();
		}
	}

	/**
	 * Generate the docs of a theme from a template.
	 *
	 * @param int   $template_id Top-level template ID.
	 * @param array $args        name (required), slug, status, thumbnail.
	 * @return int|WP_Error New top-level doc ID.
	 */
	public static function generate( $template_id, $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'name'      => '',
				'slug'      => '',
				'status'    => 'draft',
				'thumbnail' => false,
			)
		);

		$vars = self::make_vars( $args['name'], $args['slug'] );
		if ( '' === $vars['{{theme_name}}'] || '' === $vars['{{theme_slug}}'] ) {
			return new WP_Error( 'bdocs_no_name', __( 'Enter the theme name.', 'boostify-docs' ) );
		}

		if ( ! in_array( $args['status'], array( 'draft', 'pending', 'publish', 'private' ), true ) ) {
			$args['status'] = 'draft';
		}

		$template = get_post( $template_id );
		if ( ! $template || self::POST_TYPE !== $template->post_type || $template->post_parent ) {
			return new WP_Error( 'bdocs_no_template', __( 'Choose a template.', 'boostify-docs' ) );
		}

		$existing = get_posts(
			array(
				'post_type'      => BDOCS_POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'post_parent'    => 0,
				'name'           => $vars['{{theme_slug}}'],
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return new WP_Error(
				'bdocs_exists',
				sprintf(
					/* translators: 1: slug, 2: doc title */
					__( 'A doc with the slug "%1$s" already exists (%2$s). Choose another slug or delete that doc first.', 'boostify-docs' ),
					$vars['{{theme_slug}}'],
					get_the_title( $existing[0] )
				)
			);
		}

		$transform = static function ( $value ) use ( $vars ) {
			return self::fill( $value, $vars );
		};

		return self::copy_tree(
			$template_id,
			self::POST_TYPE,
			BDOCS_POST_TYPE,
			$transform,
			array(
				'status'    => $args['status'],
				'root_slug' => $vars['{{theme_slug}}'],
				'thumbnail' => (bool) $args['thumbnail'],
				'slug'      => static function ( $src ) use ( $vars ) {
					$tpl = (string) get_post_meta( $src->ID, self::SLUG_META, true );
					return '' !== $tpl ? sanitize_title( self::fill( $tpl, $vars ) ) : '';
				},
			)
		);
	}

	/**
	 * Turn an existing theme's docs into a new template.
	 *
	 * @param int    $doc_id Top-level doc.
	 * @param string $name   The theme name used in that doc (replaced by placeholders).
	 * @param string $title  Template title.
	 * @return int|WP_Error New template root ID.
	 */
	public static function make_template( $doc_id, $name, $title ) {
		$doc = get_post( $doc_id );
		if ( ! $doc || BDOCS_POST_TYPE !== $doc->post_type || $doc->post_parent ) {
			return new WP_Error( 'bdocs_no_doc', __( 'Choose a doc.', 'boostify-docs' ) );
		}

		$name = trim( wp_strip_all_tags( (string) $name ) );
		if ( '' === $name ) {
			$name = $doc->post_title;
		}

		$real = self::make_vars( $name, $doc->post_name );
		$map  = array_filter( array_flip( $real ), 'strlen', ARRAY_FILTER_USE_KEY );
		// Longest first, so "Woostify Pro" wins over "Woostify".
		uksort(
			$map,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		$transform = static function ( $value ) use ( $map ) {
			return self::unfill( $value, $map );
		};

		$title = trim( wp_strip_all_tags( (string) $title ) );

		$new_id = self::copy_tree(
			$doc_id,
			BDOCS_POST_TYPE,
			self::POST_TYPE,
			$transform,
			array(
				'status'     => 'publish',
				'root_title' => '{{theme_name}}',
				'thumbnail'  => false,
				'slug'       => static function ( $src, $new_title ) {
					return sanitize_title( $new_title );
				},
			)
		);

		if ( ! is_wp_error( $new_id ) ) {
			update_post_meta( $new_id, self::LABEL_META, '' !== $title ? $title : sprintf( /* translators: %s: doc title */ __( 'From %s', 'boostify-docs' ), $doc->post_title ) );
		}

		return $new_id;
	}

	/**
	 * Display name of a template (label, else its title).
	 *
	 * @param WP_Post $post Template root.
	 */
	public static function label( $post ) {
		$label = (string) get_post_meta( $post->ID, self::LABEL_META, true );
		if ( '' !== $label ) {
			return $label;
		}
		/* translators: %d: template ID */
		return sprintf( __( 'Unnamed template #%d', 'boostify-docs' ), $post->ID );
	}

	/**
	 * "Template name" box, only on the top item of a template.
	 *
	 * @param WP_Post $post Post.
	 */
	public function add_meta_box( $post ) {
		if ( $post->post_parent ) {
			return;
		}
		add_meta_box( 'bdocs-tpl-label', __( 'Template name', 'boostify-docs' ), array( $this, 'render_meta_box' ), self::POST_TYPE, 'side', 'high' );
	}

	/**
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'bdocs_tpl_label', 'bdocs_tpl_label_nonce' );
		printf(
			'<input type="text" name="bdocs_tpl_label" value="%1$s" class="widefat" placeholder="%2$s"><p class="description">%3$s</p>',
			esc_attr( (string) get_post_meta( $post->ID, self::LABEL_META, true ) ),
			esc_attr__( 'e.g. WooCommerce theme', 'boostify-docs' ),
			esc_html__( 'Shown in the template list. The title stays {{theme_name}}.', 'boostify-docs' )
		);
	}

	/**
	 * @param int $post_id Post ID.
	 */
	public function save_label( $post_id ) {
		if (
			! isset( $_POST['bdocs_tpl_label_nonce'], $_POST['bdocs_tpl_label'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['bdocs_tpl_label_nonce'] ), 'bdocs_tpl_label' )
			|| ! current_user_can( 'edit_post', $post_id )
			|| wp_is_post_revision( $post_id )
		) {
			return;
		}
		$label = sanitize_text_field( wp_unslash( $_POST['bdocs_tpl_label'] ) );
		if ( '' === $label ) {
			delete_post_meta( $post_id, self::LABEL_META );
		} else {
			update_post_meta( $post_id, self::LABEL_META, $label );
		}
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	public function menu() {
		add_submenu_page(
			'bdocs',
			__( 'Doc Templates', 'boostify-docs' ),
			__( 'Templates', 'boostify-docs' ),
			'edit_posts',
			self::PAGE,
			array( $this, 'page' )
		);
	}

	private function is_template_screen() {
		global $current_screen;
		return $current_screen && self::POST_TYPE === $current_screen->post_type;
	}

	public function parent_file( $parent_file ) {
		return $this->is_template_screen() ? 'bdocs' : $parent_file;
	}

	public function submenu_file( $submenu_file ) {
		return $this->is_template_screen() ? self::PAGE : $submenu_file;
	}

	/**
	 * "Add section / article" in a template pre-sets the parent.
	 *
	 * @param array $data    Post data.
	 * @param array $postarr Raw post array.
	 */
	public function preset_parent( $data, $postarr ) {
		if (
			is_admin()
			&& self::POST_TYPE === $data['post_type']
			&& 'auto-draft' === $data['post_status']
			&& ! empty( $_GET['bdocs_parent'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			$parent = absint( $_GET['bdocs_parent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $parent && self::POST_TYPE === get_post_type( $parent ) && current_user_can( 'edit_post', $parent ) ) {
				$data['post_parent'] = $parent;
				$data['menu_order']  = count( get_children( array( 'post_parent' => $parent, 'post_type' => self::POST_TYPE ) ) );
			}
		}
		return $data;
	}

	/**
	 * Reminder of the placeholders above the template editor (classic editor).
	 *
	 * @param WP_Post $post Post.
	 */
	public function editor_hint( $post ) {
		if ( self::POST_TYPE !== $post->post_type ) {
			return;
		}
		echo '<p class="description" style="margin:10px 0">' . esc_html__( 'Placeholders:', 'boostify-docs' ) . ' ';
		foreach ( array_keys( self::placeholders() ) as $ph ) {
			echo '<code>' . esc_html( $ph ) . '</code> ';
		}
		echo '</p>';
	}

	/**
	 * Top-level templates.
	 *
	 * @return WP_Post[]
	 */
	public static function get_templates() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'post_parent'    => 0,
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
	}

	private function redirect( $notice ) {
		set_transient( 'bdocs_tpl_notice_' . get_current_user_id(), $notice, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public function handle_generate() {
		check_admin_referer( 'bdocs_generate' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'boostify-docs' ) );
		}

		$status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'draft';
		if ( 'publish' === $status && ! current_user_can( 'publish_posts' ) ) {
			$status = 'pending';
		}

		$result = self::generate(
			isset( $_POST['template'] ) ? absint( $_POST['template'] ) : 0,
			array(
				'name'      => isset( $_POST['theme_name'] ) ? sanitize_text_field( wp_unslash( $_POST['theme_name'] ) ) : '',
				'slug'      => isset( $_POST['theme_slug'] ) ? sanitize_title( wp_unslash( $_POST['theme_slug'] ) ) : '',
				'status'    => $status,
				'thumbnail' => ! empty( $_POST['thumbnail'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->redirect( array( 'type' => 'error', 'text' => $result->get_error_message() ) );
		}

		$this->redirect(
			array(
				'type'  => 'success',
				'text'  => sprintf(
					/* translators: 1: number of items, 2: doc title */
					__( 'Created %1$d items for "%2$s".', 'boostify-docs' ),
					count( self::get_branch( $result, BDOCS_POST_TYPE ) ),
					get_the_title( $result )
				),
				'links' => array(
					array( get_edit_post_link( $result, 'raw' ), __( 'Edit the doc', 'boostify-docs' ) ),
					array( admin_url( 'admin.php?page=bdocs' ), __( 'Open Docs Manager', 'boostify-docs' ) ),
				),
			)
		);
	}

	public function handle_make_template() {
		check_admin_referer( 'bdocs_make_template' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'boostify-docs' ) );
		}

		$result = self::make_template(
			isset( $_POST['doc'] ) ? absint( $_POST['doc'] ) : 0,
			isset( $_POST['source_name'] ) ? sanitize_text_field( wp_unslash( $_POST['source_name'] ) ) : '',
			isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : ''
		);

		if ( is_wp_error( $result ) ) {
			$this->redirect( array( 'type' => 'error', 'text' => $result->get_error_message() ) );
		}

		$this->redirect(
			array(
				'type' => 'success',
				'text' => sprintf(
					/* translators: %d: number of items */
					__( 'Template created with %d items. Check the texts below: every occurrence of the theme name was replaced by {{theme_name}}.', 'boostify-docs' ),
					count( self::get_branch( $result, self::POST_TYPE ) )
				),
			)
		);
	}

	public function page() {
		$templates = self::get_templates();
		$notice    = get_transient( 'bdocs_tpl_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'bdocs_tpl_notice_' . get_current_user_id() );
		}

		$docs = get_posts(
			array(
				'post_type'      => BDOCS_POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'post_parent'    => 0,
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$tree = BDocs_Admin::get_tree( self::POST_TYPE );
		?>
		<div class="wrap bdocs-wrap bdocs-templates">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Doc Templates', 'boostify-docs' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . self::POST_TYPE ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New Template', 'boostify-docs' ); ?></a>
			<hr class="wp-header-end">

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible">
					<p>
						<?php echo esc_html( $notice['text'] ); ?>
						<?php foreach ( ! empty( $notice['links'] ) ? $notice['links'] : array() as $link ) : ?>
							&nbsp;<a href="<?php echo esc_url( $link[0] ); ?>"><?php echo esc_html( $link[1] ); ?></a>
						<?php endforeach; ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="bdocs-tpl-cards">
				<div class="card">
					<h2><?php esc_html_e( 'Create docs for a new theme', 'boostify-docs' ); ?></h2>
					<?php if ( ! $templates ) : ?>
						<p><?php esc_html_e( 'No template yet. Create one from an existing theme\'s docs (on the right), or add a blank template.', 'boostify-docs' ); ?></p>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="bdocs_generate">
							<?php wp_nonce_field( 'bdocs_generate' ); ?>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><label for="bdocs-tpl"><?php esc_html_e( 'Template', 'boostify-docs' ); ?></label></th>
									<td>
										<select name="template" id="bdocs-tpl" required>
											<?php foreach ( $templates as $tpl ) : ?>
												<option value="<?php echo (int) $tpl->ID; ?>"><?php echo esc_html( self::label( $tpl ) ); ?> (<?php echo (int) ( count( self::get_branch( $tpl->ID, self::POST_TYPE ) ) ); ?>)</option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="bdocs-theme-name"><?php esc_html_e( 'Theme name', 'boostify-docs' ); ?></label></th>
									<td><input type="text" class="regular-text" name="theme_name" id="bdocs-theme-name" required placeholder="Woostify"></td>
								</tr>
								<tr>
									<th scope="row"><label for="bdocs-theme-slug"><?php esc_html_e( 'Theme slug', 'boostify-docs' ); ?></label></th>
									<td>
										<input type="text" class="regular-text" name="theme_slug" id="bdocs-theme-slug" placeholder="<?php esc_attr_e( 'auto from the name', 'boostify-docs' ); ?>">
										<p class="description"><?php esc_html_e( 'Used for the URL /docs/{slug}/ and {{theme_slug}}.', 'boostify-docs' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="bdocs-status"><?php esc_html_e( 'Status', 'boostify-docs' ); ?></label></th>
									<td>
										<select name="status" id="bdocs-status">
											<option value="draft"><?php esc_html_e( 'Draft', 'boostify-docs' ); ?></option>
											<option value="pending"><?php esc_html_e( 'Pending review', 'boostify-docs' ); ?></option>
											<option value="private"><?php esc_html_e( 'Private', 'boostify-docs' ); ?></option>
											<option value="publish"><?php esc_html_e( 'Published', 'boostify-docs' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Featured images', 'boostify-docs' ); ?></th>
									<td><label><input type="checkbox" name="thumbnail" value="1"> <?php esc_html_e( 'Copy featured images from the template', 'boostify-docs' ); ?></label></td>
								</tr>
							</table>
							<?php submit_button( __( 'Generate docs', 'boostify-docs' ), 'primary', 'submit', false ); ?>
						</form>
					<?php endif; ?>
				</div>

				<div class="card">
					<h2><?php esc_html_e( 'Create a template from existing docs', 'boostify-docs' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Copies a theme\'s whole doc tree into a new template and replaces its name (and slug, in capitals too) with placeholders. Links and image URLs are kept as they are.', 'boostify-docs' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="bdocs_make_template">
						<?php wp_nonce_field( 'bdocs_make_template' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="bdocs-src-doc"><?php esc_html_e( 'Doc', 'boostify-docs' ); ?></label></th>
								<td>
									<select name="doc" id="bdocs-src-doc" required>
										<?php foreach ( $docs as $d ) : ?>
											<option value="<?php echo (int) $d->ID; ?>" data-name="<?php echo esc_attr( $d->post_title ); ?>"><?php echo esc_html( $d->post_title ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="bdocs-src-name"><?php esc_html_e( 'Theme name in that doc', 'boostify-docs' ); ?></label></th>
								<td>
									<input type="text" class="regular-text" name="source_name" id="bdocs-src-name" placeholder="<?php esc_attr_e( 'defaults to the doc title', 'boostify-docs' ); ?>">
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="bdocs-tpl-label"><?php esc_html_e( 'Template name', 'boostify-docs' ); ?></label></th>
								<td><input type="text" class="regular-text" name="label" id="bdocs-tpl-label" placeholder="<?php esc_attr_e( 'e.g. WooCommerce theme', 'boostify-docs' ); ?>"></td>
							</tr>
						</table>
						<?php submit_button( __( 'Create template', 'boostify-docs' ), 'secondary', 'submit', false, $docs ? array() : array( 'disabled' => 'disabled' ) ); ?>
					</form>
				</div>
			</div>

			<h2><?php esc_html_e( 'Templates', 'boostify-docs' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Edit them like normal docs. These placeholders are replaced when docs are generated (in titles, content, excerpts and custom fields):', 'boostify-docs' ); ?>
			</p>
			<ul class="bdocs-placeholders">
				<?php foreach ( self::placeholders() as $ph => $desc ) : ?>
					<li><code><?php echo esc_html( $ph ); ?></code> – <?php echo esc_html( $desc ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php esc_html_e( 'The top item of a template becomes the theme doc; its title is normally just {{theme_name}}. Templates are never shown on the site.', 'boostify-docs' ); ?>
				<span class="bdocs-save-status" aria-live="polite"></span>
			</p>

			<?php if ( empty( $tree[0] ) ) : ?>
				<div class="bdocs-empty"><p><?php esc_html_e( 'No templates yet.', 'boostify-docs' ); ?></p></div>
			<?php else : ?>
				<div class="bdocs-tree">
					<?php BDocs_Admin::render_branch( $tree, 0, 0, self::POST_TYPE ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * WP-CLI
	 * ------------------------------------------------------------------ */

	/**
	 * Generate a theme's docs from a doc template.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : ID of the top-level template.
	 *
	 * --name=<name>
	 * : Theme name.
	 *
	 * [--slug=<slug>]
	 * : Theme slug (default: from the name).
	 *
	 * [--status=<status>]
	 * : draft, pending, private or publish.
	 * ---
	 * default: draft
	 * ---
	 *
	 * [--thumbnail]
	 * : Copy featured images from the template.
	 *
	 * ## EXAMPLES
	 *
	 *     wp boostify-docs generate 123 --name="Woostify" --status=publish
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Named.
	 */
	public function cli_generate( $args, $assoc_args ) {
		$result = self::generate(
			absint( $args[0] ),
			array(
				'name'      => isset( $assoc_args['name'] ) ? $assoc_args['name'] : '',
				'slug'      => isset( $assoc_args['slug'] ) ? $assoc_args['slug'] : '',
				'status'    => isset( $assoc_args['status'] ) ? $assoc_args['status'] : 'draft',
				'thumbnail' => ! empty( $assoc_args['thumbnail'] ),
			)
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Created doc #%d "%s" with %d items.', $result, get_the_title( $result ), count( self::get_branch( $result, BDOCS_POST_TYPE ) ) ) );
	}
}
