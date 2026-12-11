<?php
/**
 * Admin: Docs manager (tree with drag & drop ordering) and settings.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'parent_file', array( $this, 'highlight_menu' ) );
		add_filter( 'display_post_states', array( $this, 'post_states' ), 10, 2 );

		// Votes column in the list table.
		add_filter( 'manage_' . BDOCS_POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . BDOCS_POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
	}

	public function menu() {
		$cap = 'edit_posts';

		add_menu_page(
			__( 'Docs', 'boostify-docs' ),
			__( 'Docs', 'boostify-docs' ),
			$cap,
			'bdocs',
			array( $this, 'manager_page' ),
			'dashicons-media-document',
			21
		);

		add_submenu_page( 'bdocs', __( 'Docs Manager', 'boostify-docs' ), __( 'Docs Manager', 'boostify-docs' ), $cap, 'bdocs', array( $this, 'manager_page' ) );

		if ( ! bdocs_legacy_active() ) {
			add_submenu_page( 'bdocs', __( 'Add New Doc', 'boostify-docs' ), __( 'Add New', 'boostify-docs' ), $cap, 'post-new.php?post_type=' . BDOCS_POST_TYPE );
			add_submenu_page( 'bdocs', __( 'Tags', 'boostify-docs' ), __( 'Tags', 'boostify-docs' ), 'manage_categories', 'edit-tags.php?taxonomy=' . BDOCS_TAXONOMY . '&post_type=' . BDOCS_POST_TYPE );
		}

		add_submenu_page( 'bdocs', __( 'Settings', 'boostify-docs' ), __( 'Settings', 'boostify-docs' ), 'manage_options', 'bdocs-settings', array( $this, 'settings_page' ) );
	}

	/**
	 * Keep "Docs" open when editing tags.
	 *
	 * @param string $parent_file Parent file.
	 */
	public function highlight_menu( $parent_file ) {
		global $current_screen;
		if ( $current_screen && BDOCS_TAXONOMY === $current_screen->taxonomy ) {
			return 'bdocs';
		}
		return $parent_file;
	}

	/**
	 * Mark the docs home page in the Pages list.
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Post.
	 */
	public function post_states( $states, $post ) {
		if ( (int) bdocs_get_option( 'docs_home' ) === (int) $post->ID ) {
			$states['bdocs_home'] = __( 'Docs Home', 'boostify-docs' );
		}
		return $states;
	}

	public function columns( $columns ) {
		$columns['bdocs_votes'] = __( 'Votes', 'boostify-docs' );
		return $columns;
	}

	public function column_content( $column, $post_id ) {
		if ( 'bdocs_votes' === $column ) {
			printf(
				'<span title="%1$s" style="color:#3BB67B">&#9650; %2$d</span> &nbsp; <span title="%3$s" style="color:#ef4444">&#9660; %4$d</span>',
				esc_attr__( 'Helpful', 'boostify-docs' ),
				(int) bdocs_get_votes( $post_id, 'positive' ),
				esc_attr__( 'Not helpful', 'boostify-docs' ),
				(int) bdocs_get_votes( $post_id, 'negative' )
			);
		}
	}

	/**
	 * @param string $hook Current admin page.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'bdocs' ) ) {
			return;
		}

		wp_enqueue_style( 'bdocs-admin', BDOCS_URL . 'assets/css/admin.css', array(), BDOCS_VERSION );
		wp_enqueue_script( 'bdocs-admin', BDOCS_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable' ), BDOCS_VERSION, true );
		wp_localize_script(
			'bdocs-admin',
			'bdocsAdmin',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'bdocs-admin' ),
				'saved'   => __( 'Order saved', 'boostify-docs' ),
				'error'   => __( 'Could not save the order', 'boostify-docs' ),
				'confirmMigrate' => __( 'Run the migration now? A backup of every changed item is kept so it can be rolled back.', 'boostify-docs' ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Docs manager
	 * ------------------------------------------------------------------ */

	/**
	 * All docs (any status but trash) grouped by parent.
	 *
	 * @param string $post_type Post type (docs or doc templates).
	 */
	public static function get_tree( $post_type = BDOCS_POST_TYPE ) {
		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);

		$by_parent = array();
		foreach ( $posts as $p ) {
			$by_parent[ (int) $p->post_parent ][] = $p;
		}
		return $by_parent;
	}

	/**
	 * @param array $by_parent Docs grouped by parent.
	 * @param int   $parent    Parent ID.
	 * @param int    $depth     Depth (0 doc, 1 section, 2+ article).
	 * @param string $post_type Post type.
	 */
	public static function render_branch( $by_parent, $parent, $depth, $post_type = BDOCS_POST_TYPE ) {
		if ( empty( $by_parent[ $parent ] ) ) {
			return;
		}

		$labels = array(
			0 => __( 'Add section', 'boostify-docs' ),
			1 => __( 'Add article', 'boostify-docs' ),
		);

		// Themes in the Docs Manager are listed newest first, so they are not drag-sortable.
		$sortable = ! ( 0 === $depth && BDOCS_POST_TYPE === $post_type );

		echo '<ul class="' . ( $sortable ? 'bdocs-sortable' : 'bdocs-newest-first' ) . ' bdocs-depth-' . (int) $depth . '" data-parent="' . (int) $parent . '">';

		foreach ( $by_parent[ $parent ] as $post ) {
			$children = isset( $by_parent[ $post->ID ] ) ? count( $by_parent[ $post->ID ] ) : 0;
			$add_new  = add_query_arg(
				array(
					'post_type'    => $post_type,
					'bdocs_parent' => $post->ID,
				),
				admin_url( 'post-new.php' )
			);

			echo '<li class="bdocs-item" data-id="' . (int) $post->ID . '">';
			echo '<div class="bdocs-row">';
			if ( $sortable ) {
				echo '<span class="bdocs-handle dashicons dashicons-menu" title="' . esc_attr__( 'Drag to reorder', 'boostify-docs' ) . '"></span>';
			}

			if ( $children ) {
				echo '<button type="button" class="bdocs-toggle" aria-expanded="' . ( 0 === $depth ? 'true' : 'false' ) . '"><span class="dashicons dashicons-arrow-down-alt2"></span></button>';
			} else {
				echo '<span class="bdocs-toggle-spacer"></span>';
			}

			printf(
				'<a class="bdocs-title" href="%1$s">%2$s</a>',
				esc_url( (string) get_edit_post_link( $post->ID ) ),
				esc_html( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'boostify-docs' ) )
			);

			// Template roots: their title is just {{theme_name}}, so show the template name.
			if ( 0 === $depth && BDOCS_POST_TYPE !== $post_type && class_exists( 'BDocs_Templates' ) ) {
				$tpl_label = (string) get_post_meta( $post->ID, BDocs_Templates::LABEL_META, true );
				printf(
					'<span class="bdocs-tpl-label">%s</span>',
					'' !== $tpl_label ? esc_html( $tpl_label ) : '<em>' . esc_html__( 'Unnamed template', 'boostify-docs' ) . '</em>'
				);
			}

			if ( 'publish' !== $post->post_status ) {
				$status = get_post_status_object( $post->post_status );
				echo '<span class="bdocs-status">' . esc_html( $status ? $status->label : $post->post_status ) . '</span>';
			}

			if ( $children ) {
				/* translators: %d: number of child docs */
				echo '<span class="bdocs-count">' . esc_html( sprintf( _n( '%d item', '%d items', $children, 'boostify-docs' ), $children ) ) . '</span>';
			}

			echo '<span class="bdocs-actions">';
			if ( isset( $labels[ $depth ] ) ) {
				printf( '<a href="%s">+ %s</a>', esc_url( $add_new ), esc_html( $labels[ $depth ] ) );
			} else {
				printf( '<a href="%s">+ %s</a>', esc_url( $add_new ), esc_html__( 'Add child', 'boostify-docs' ) );
			}
			printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $post->ID ) ), esc_html__( 'Edit', 'boostify-docs' ) );
			if ( BDOCS_POST_TYPE === $post_type ) {
				printf( '<a href="%s" target="_blank">%s</a>', esc_url( (string) get_permalink( $post->ID ) ), esc_html__( 'View', 'boostify-docs' ) );
			}
			if ( current_user_can( 'delete_post', $post->ID ) ) {
				printf( '<a class="bdocs-trash" href="%s">%s</a>', esc_url( (string) get_delete_post_link( $post->ID ) ), esc_html__( 'Trash', 'boostify-docs' ) );
			}
			echo '</span>';
			echo '</div>';

			self::render_branch( $by_parent, (int) $post->ID, $depth + 1, $post_type );

			echo '</li>';
		}

		echo '</ul>';
	}

	public function manager_page() {
		$tree = self::get_tree();

		// Themes (top-level docs): newest first. Sections and articles keep their manual order.
		if ( ! empty( $tree[0] ) ) {
			usort(
				$tree[0],
				function ( $a, $b ) {
					return strcmp( $b->post_date, $a->post_date ) ?: ( $b->ID - $a->ID );
				}
			);
		}
		?>
		<div class="wrap bdocs-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Docs Manager', 'boostify-docs' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . BDOCS_POST_TYPE ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New Doc', 'boostify-docs' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=bdocs-templates' ) ); ?>" class="page-title-action"><?php esc_html_e( 'New theme from template', 'boostify-docs' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . BDOCS_POST_TYPE ) ); ?>" class="page-title-action"><?php esc_html_e( 'List view', 'boostify-docs' ); ?></a>
			<hr class="wp-header-end">

			<p class="description">
				<?php esc_html_e( 'Structure: Doc → Section → Article. Themes are listed newest first. Drag the ☰ handle to reorder sections and articles inside the same level; the order is saved automatically.', 'boostify-docs' ); ?>
				<span class="bdocs-save-status" aria-live="polite"></span>
			</p>

			<?php if ( empty( $tree[0] ) ) : ?>
				<div class="bdocs-empty">
					<p><?php esc_html_e( 'No docs yet.', 'boostify-docs' ); ?></p>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=bdocs-migrate' ) ); ?>"><?php esc_html_e( 'Coming from weDocs? Open the migration tool', 'boostify-docs' ); ?></a></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="bdocs-tree">
					<?php self::render_branch( $tree, 0, 0 ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public function register_settings() {
		register_setting(
			'bdocs_settings',
			'bdocs_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => bdocs_default_settings(),
			)
		);
	}

	/**
	 * @param array $input Raw input.
	 */
	public function sanitize_settings( $input ) {
		$input    = (array) $input;
		$defaults = bdocs_default_settings();
		$clean    = array();

		$clean['docs_home'] = isset( $input['docs_home'] ) ? absint( $input['docs_home'] ) : 0;
		$clean['accent_color'] = isset( $input['accent_color'] ) && sanitize_hex_color( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : $defaults['accent_color'];

		$clean['contact_page']  = isset( $input['contact_page'] ) ? absint( $input['contact_page'] ) : 0;
		$clean['contact_url']   = isset( $input['contact_url'] ) ? esc_url_raw( trim( $input['contact_url'] ) ) : '';
		$levels                 = isset( $input['toc_levels'] ) ? array_intersect( array_map( 'intval', (array) $input['toc_levels'] ), array( 2, 3, 4 ) ) : array();
		$clean['toc_levels']    = $levels ? implode( ',', $levels ) : '2';

		foreach ( array( 'email', 'helpful', 'print', 'comments', 'search_modal', 'anchors', 'lightbox', 'toc', 'toc_bold', 'share' ) as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] ) && 'off' !== $input[ $key ] ? 'on' : 'off';
		}

		return wp_parse_args( $clean, $defaults );
	}

	public function settings_page() {
		$toggles = array(
			'helpful'      => __( 'Show "Was this article helpful to you?" voting', 'boostify-docs' ),
			'email'        => __( 'Show the "Still stuck? How can we help?" box', 'boostify-docs' ),
			'toc'          => __( 'Show the "In This Documentation" outline (built from the headings)', 'boostify-docs' ),
			'toc_bold'     => __( 'Outline: also use short bold-only paragraphs (e.g. a line with just "Logo" in bold) as items', 'boostify-docs' ),
			'share'        => __( 'Show "Share This Document" buttons', 'boostify-docs' ),
			'print'        => __( 'Show the print button', 'boostify-docs' ),
			'search_modal' => __( 'Show quick search (Ctrl/⌘ + K) in the sidebar – searches only the current theme', 'boostify-docs' ),
			'anchors'      => __( 'Add "#" anchor links to H2/H3 headings', 'boostify-docs' ),
			'lightbox'     => __( 'Open images in the article full size when clicked (lightbox)', 'boostify-docs' ),
			'comments'     => __( 'Allow comments on docs', 'boostify-docs' ),
		);
		?>
		<div class="wrap bdocs-wrap">
			<h1><?php esc_html_e( 'Docs Settings', 'boostify-docs' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'bdocs_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bdocs-docs-home"><?php esc_html_e( 'Docs home page', 'boostify-docs' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'bdocs_settings[docs_home]',
									'id'                => 'bdocs-docs-home',
									'selected'          => (int) bdocs_get_option( 'docs_home' ),
									'show_option_none'  => __( '— None —', 'boostify-docs' ),
									'option_none_value' => 0,
								)
							);
							?>
							<p class="description">
								<?php esc_html_e( 'The page that lists all docs. When set, it is added to the breadcrumbs.', 'boostify-docs' ); ?><br>
								<?php
								printf(
									/* translators: %s: shortcode */
									esc_html__( 'Put %s on that page to show the docs listing.', 'boostify-docs' ),
									'<code>[boostify_docs col="2"]</code>'
								);
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Features', 'boostify-docs' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $toggles as $key => $label ) : ?>
									<label style="display:block;margin-bottom:6px">
										<input type="hidden" name="bdocs_settings[<?php echo esc_attr( $key ); ?>]" value="off">
										<input type="checkbox" name="bdocs_settings[<?php echo esc_attr( $key ); ?>]" value="on" <?php checked( bdocs_is_on( $key ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="bdocs-accent"><?php esc_html_e( 'Accent color', 'boostify-docs' ); ?></label></th>
						<td>
							<input type="color" id="bdocs-accent" name="bdocs_settings[accent_color]" value="<?php echo esc_attr( bdocs_get_option( 'accent_color' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Search button, hover and highlight color of the docs listing.', 'boostify-docs' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="bdocs-contact-page"><?php esc_html_e( '"How can we help?" link', 'boostify-docs' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'bdocs_settings[contact_page]',
									'id'                => 'bdocs-contact-page',
									'selected'          => (int) bdocs_get_option( 'contact_page' ),
									'show_option_none'  => __( '— Select the contact page —', 'boostify-docs' ),
									'option_none_value' => 0,
								)
							);
							?>
							<p style="margin:8px 0 4px"><?php esc_html_e( 'or a custom URL (used instead of the page when filled):', 'boostify-docs' ); ?></p>
							<input type="url" class="regular-text" name="bdocs_settings[contact_url]" value="<?php echo esc_attr( bdocs_get_option( 'contact_url', '' ) ); ?>" placeholder="https://boostifythemes.com/contact/">
							<p class="description">
								<?php
								/* translators: %s: current URL */
								printf( esc_html__( 'Currently links to: %s', 'boostify-docs' ), '<code>' . esc_html( bdocs_contact_url() ) . '</code>' );
								?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Outline headings', 'boostify-docs' ); ?></th>
						<td>
							<?php $bdocs_levels = wp_parse_id_list( bdocs_get_option( 'toc_levels' ) ); ?>
							<?php foreach ( array( 2, 3, 4 ) as $bdocs_level ) : ?>
								<label style="margin-right:14px"><input type="checkbox" name="bdocs_settings[toc_levels][]" value="<?php echo (int) $bdocs_level; ?>" <?php checked( in_array( $bdocs_level, $bdocs_levels, true ) ); ?>> H<?php echo (int) $bdocs_level; ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Headings of these levels inside the article become the "In This Documentation" outline.', 'boostify-docs' ); ?></p>
						</td>
					</tr>

				</table>

				<h2><?php esc_html_e( 'Shortcode', 'boostify-docs' ); ?></h2>
				<p><code>[boostify_docs col="2" include="any" exclude="" items="10" more="Explore More" search="yes" theme_filter="yes" target="_blank"]</code></p>
				<ul class="ul-disc">
					<li><code>theme_filter</code> – <?php esc_html_e( 'yes / no: theme dropdown in the search box', 'boostify-docs' ); ?></li>
					<li><code>placeholder</code>, <code>all_label</code> – <?php esc_html_e( 'search texts', 'boostify-docs' ); ?></li>
					<li><code>col</code> – <?php esc_html_e( 'columns, 1 to 3', 'boostify-docs' ); ?></li>
					<li><code>include</code> / <code>exclude</code> – <?php esc_html_e( 'comma separated doc IDs', 'boostify-docs' ); ?></li>
					<li><code>items</code> – <?php esc_html_e( 'max sections per doc', 'boostify-docs' ); ?></li>
					<li><code>more</code> – <?php esc_html_e( 'button label (empty hides the button)', 'boostify-docs' ); ?></li>
					<li><code>search</code> – <?php esc_html_e( 'yes / no', 'boostify-docs' ); ?></li>
					<li><code>target</code> – <code>_blank</code> / <code>_self</code></li>
				</ul>
				<p class="description"><?php esc_html_e( 'The old [wedocs] shortcode keeps working too, so existing pages need no change.', 'boostify-docs' ); ?></p>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
