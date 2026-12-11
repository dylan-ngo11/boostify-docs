<?php
/**
 * Front end: templates, assets and shortcodes.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Frontend {

	/**
	 * Standby = weDocs still active; only register our own shortcode.
	 *
	 * @var bool
	 */
	private $standby;

	public function __construct( $standby = false ) {
		$this->standby = (bool) $standby;

		add_action( 'init', array( $this, 'register_shortcodes' ) );

		if ( $this->standby ) {
			return;
		}

		add_filter( 'template_include', array( $this, 'template_loader' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_single_assets' ), 20 );
		add_filter( 'comments_open', array( $this, 'comments_open' ), 20, 2 );
		add_action( 'pre_get_posts', array( $this, 'filter_search_by_theme' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );

		add_action( 'bdocs_before_main_content', array( $this, 'before_main_content' ) );
		add_action( 'bdocs_after_main_content', array( $this, 'after_main_content' ) );
	}

	public function register_shortcodes() {
		add_shortcode( 'boostify_docs', array( $this, 'shortcode' ) );

		// Keep pages built with weDocs' [wedocs] shortcode working after the switch.
		if ( ! $this->standby && ! shortcode_exists( 'wedocs' ) ) {
			add_shortcode( 'wedocs', array( $this, 'shortcode' ) );
		}
	}

	/**
	 * [boostify_docs col="2" include="any" exclude="" items="10" more="Explore More"]
	 *
	 * @param array|string $atts Attributes.
	 */
	public function shortcode( $atts ) {
		$this->register_assets();
		wp_enqueue_style( 'bdocs-frontend' );
		wp_enqueue_script( 'bdocs-frontend' );

		return bdocs_render_docs_list( (array) $atts );
	}

	/* ---------------------------------------------------------------------
	 * Templates
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $template Template path.
	 */
	public function template_loader( $template ) {
		if ( is_singular( BDOCS_POST_TYPE ) ) {
			$file = bdocs_locate_template( 'single-docs.php' );
			if ( file_exists( $file ) ) {
				return $file;
			}
		}
		return $template;
	}

	/**
	 * @param string[] $classes Body classes.
	 */
	public function body_class( $classes ) {
		if ( is_singular( BDOCS_POST_TYPE ) ) {
			$classes[] = 'bdocs-single-doc';
		}
		return $classes;
	}

	public function before_main_content() {
		echo '<div id="primary" class="content-area"><main id="main" class="site-main" role="main">';
	}

	public function after_main_content() {
		echo '</main></div>';
	}

	/**
	 * /?s=…&post_type=docs&bdocs_theme=ID → only that theme's docs.
	 *
	 * @param WP_Query $query Query.
	 */
	public function filter_search_by_theme( $query ) {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$theme = isset( $_GET['bdocs_theme'] ) ? absint( $_GET['bdocs_theme'] ) : 0;
		if ( ! $theme ) {
			return;
		}
		$ids = bdocs_get_theme_scope( $theme );
		$query->set( 'post_type', BDOCS_POST_TYPE );
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/**
	 * @param bool $open    Open.
	 * @param int  $post_id Post ID.
	 */
	public function comments_open( $open, $post_id ) {
		if ( BDOCS_POST_TYPE === get_post_type( $post_id ) && ! bdocs_is_on( 'comments' ) ) {
			return false;
		}
		return $open;
	}

	/* ---------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------ */

	public function register_assets() {
		if ( wp_style_is( 'bdocs-frontend', 'registered' ) ) {
			return;
		}

		$min = ''; // Files are small; no build step.

		wp_register_style( 'bdocs-frontend', BDOCS_URL . 'assets/css/frontend' . $min . '.css', array(), BDOCS_VERSION );
		wp_register_script( 'bdocs-frontend', BDOCS_URL . 'assets/js/frontend' . $min . '.js', array( 'jquery' ), BDOCS_VERSION, true );

		wp_localize_script( 'bdocs-frontend', 'bdocsVars', $this->script_vars() );
	}

	public function enqueue_single_assets() {
		/*
		 * Load the (small) stylesheet everywhere: the docs listing is
		 * usually placed through a page builder (Elementor) where the shortcode
		 * runs after <head> is printed, and a late stylesheet would flash.
		 */
		wp_enqueue_style( 'bdocs-frontend' );

		if ( is_singular( BDOCS_POST_TYPE ) ) {
			wp_enqueue_script( 'bdocs-frontend' );
		}
	}

	private function script_vars() {
		$is_single = is_singular( BDOCS_POST_TYPE );

		$search_modal = '';
		if ( $is_single && bdocs_is_on( 'search_modal' ) ) {
			ob_start();
			bdocs_get_template( 'search-modal.php' );
			$search_modal = ob_get_clean();
		}

		return array(
			'ajaxurl'         => admin_url( 'admin-ajax.php' ),
			'style'           => BDOCS_URL . 'assets/css/print.css?v=' . BDOCS_VERSION,
			'powered'         => sprintf(
				'&copy; %1$s, %2$s<br>%3$s',
				esc_html( get_bloginfo( 'name' ) ),
				esc_html( gmdate( 'Y' ) ),
				esc_url( home_url( '/' ) )
			),
			'isSingleDoc'     => $is_single ? '1' : '',
			'themeId'         => $is_single ? bdocs_get_top_parent( get_queried_object_id() ) : 0,
			'themeName'       => $is_single ? html_entity_decode( get_the_title( bdocs_get_top_parent( get_queried_object_id() ) ), ENT_QUOTES, 'UTF-8' ) : '',
			'searchInLabel'   => __( 'Search in', 'boostify-docs' ),
			'thanksMsg'       => __( 'Thanks for your feedback!', 'boostify-docs' ),
			'searchModal'     => $search_modal,
			'anchors'         => bdocs_is_on( 'anchors' ) ? '1' : '',
			'lightbox'        => bdocs_is_on( 'lightbox' ) ? '1' : '',
			'lightboxLabel'   => __( 'Image viewer', 'boostify-docs' ),
			'lightboxOpen'    => __( 'Open original image in a new tab', 'boostify-docs' ),
			'lightboxClose'   => __( 'Close', 'boostify-docs' ),
			'lightboxPrev'    => __( 'Previous image', 'boostify-docs' ),
			'lightboxNext'    => __( 'Next image', 'boostify-docs' ),
			'noResults'       => __( 'No results found', 'boostify-docs' ),
			'searching'       => __( 'Searching…', 'boostify-docs' ),
			'viewAll'         => __( 'View all results', 'boostify-docs' ),
			'docNavLabel'     => __( 'Doc:', 'boostify-docs' ) . ' ',
			'sectionNavLabel' => __( 'Section', 'boostify-docs' ),
			'searchBlankMsg'  => __( 'Type at least 2 characters to search', 'boostify-docs' ),
			'searchEmptyMsg'  => __( "Your search didn't match any documents", 'boostify-docs' ),
			'genericError'    => __( 'Something went wrong. Please try again.', 'boostify-docs' ),
			'colors'          => apply_filters(
				'bdocs_search_modal_colors',
				array(
					'primary' => '#3B82F6',
					'shade'   => '#D9EBFF',
				)
			),
		);
	}
}
