<?php
/**
 * Helper and template functions.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Environment
 * ---------------------------------------------------------------------- */

/**
 * Is the weDocs plugin active right now?
 */
function bdocs_legacy_active() {
	if ( class_exists( 'WeDocs' ) || defined( 'WEDOCS_VERSION' ) ) {
		return true;
	}

	$active = (array) get_option( 'active_plugins', array() );
	foreach ( $active as $plugin ) {
		if ( 0 === strpos( $plugin, 'wedocs/' ) ) {
			return true;
		}
	}

	if ( is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		foreach ( array_keys( $network ) as $plugin ) {
			if ( 0 === strpos( $plugin, 'wedocs/' ) ) {
				return true;
			}
		}
	}

	return false;
}

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

function bdocs_default_settings() {
	return array(
		'docs_home'    => 0,     // Page that holds the docs listing shortcode (used in breadcrumbs).
		'email'        => 'on',  // "Still stuck? How can we help?" box (links to the contact page).
		'helpful'      => 'on',  // "Was this article helpful to you?" voting.
		'print'        => 'on',  // Print button.
		'comments'     => 'off', // Comments on articles.
		'search_modal' => 'on',  // Quick search (⌘K) modal on single docs.
		'anchors'      => 'on',  // "#" anchor links on h2/h3 headings.
		'lightbox'     => 'on',  // Click an image in the article to see it full size.
		'accent_color' => '#c8412f', // Docs listing buttons / highlights.
		'contact_page' => 0,      // "How can we help?" target page…
		'contact_url'  => '',     // …or a custom URL (wins over the page).
		'toc'          => 'on',   // "In This Documentation" outline.
		'toc_levels'   => '2,3,4', // Heading levels used for the outline.
		'toc_bold'     => 'on',   // Bold-only paragraphs count as outline items.
		'share'        => 'on',   // Share buttons.
	);
}

/**
 * Get one setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback.
 */
function bdocs_get_option( $key, $default = null ) {
	$settings = wp_parse_args( (array) get_option( 'bdocs_settings', array() ), bdocs_default_settings() );

	if ( isset( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
		return $settings[ $key ];
	}

	if ( null !== $default ) {
		return $default;
	}

	return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
}

function bdocs_is_on( $key ) {
	return 'on' === bdocs_get_option( $key );
}

/* -------------------------------------------------------------------------
 * Templates
 * ---------------------------------------------------------------------- */

/**
 * Locate a template. A theme may override any file by copying it to
 * {theme}/boostify-docs/{name}.
 *
 * @param string $name File name inside /templates.
 */
function bdocs_locate_template( $name ) {
	$theme_file = locate_template( array( 'boostify-docs/' . $name ) );
	if ( $theme_file ) {
		return $theme_file;
	}
	return BDOCS_PATH . 'templates/' . $name;
}

/**
 * Include a template with variables.
 *
 * @param string $name Template file.
 * @param array  $args Variables to extract.
 */
function bdocs_get_template( $name, $args = array() ) {
	$file = bdocs_locate_template( $name );
	if ( ! file_exists( $file ) ) {
		return;
	}
	if ( $args ) {
		extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
	}
	include $file;
}

/* -------------------------------------------------------------------------
 * Doc tree helpers
 * ---------------------------------------------------------------------- */

/**
 * Get the top-level doc of any doc/section/article.
 *
 * @param int $post_id Post ID.
 */
function bdocs_get_top_parent( $post_id ) {
	$ancestors = get_post_ancestors( $post_id );
	return $ancestors ? (int) end( $ancestors ) : (int) $post_id;
}

/**
 * Published children of a doc, ordered by menu_order, then title.
 *
 * @param int $parent_id Parent ID.
 * @param int $limit     -1 for all.
 */
function bdocs_get_children( $parent_id, $limit = -1 ) {
	return get_posts(
		array(
			'post_type'        => BDOCS_POST_TYPE,
			'post_status'      => 'publish',
			'post_parent'      => (int) $parent_id,
			'posts_per_page'   => (int) $limit,
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'suppress_filters' => false,
		)
	);
}

/* -------------------------------------------------------------------------
 * Template tags
 * ---------------------------------------------------------------------- */

/**
 * Breadcrumbs: Home › [Docs home] › ancestors (the current title is the page heading).
 */
function bdocs_breadcrumbs() {
	global $post;

	$delimiter = '<li class="delimiter"><i class="boostifydoc-icon boostifydoc-icon-angle-right"></i></li>';
	$position  = 1;

	$item = static function ( $url, $label, $pos ) {
		return sprintf(
			'<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem"><a itemprop="item" href="%1$s"><span itemprop="name">%2$s</span></a><meta itemprop="position" content="%3$d" /></li>',
			esc_url( $url ),
			esc_html( $label ),
			(int) $pos
		);
	};

	$html  = '<ol class="boostifydoc-breadcrumb" itemscope itemtype="http://schema.org/BreadcrumbList">';
	$html .= '<li><i class="boostifydoc-icon boostifydoc-icon-home"></i></li>';
	$html .= $item( home_url( '/' ), __( 'Home', 'boostify-docs' ), $position++ );
	$html .= $delimiter;

	$docs_home = (int) bdocs_get_option( 'docs_home' );
	if ( $docs_home && get_post_status( $docs_home ) ) {
		$html .= $item( get_permalink( $docs_home ), get_the_title( $docs_home ), $position++ );
		$html .= $delimiter;
	}

	if ( $post && $post->post_parent ) {
		$ancestors = array_reverse( get_post_ancestors( $post->ID ) );
		foreach ( $ancestors as $ancestor_id ) {
			$html .= $item( get_permalink( $ancestor_id ), get_the_title( $ancestor_id ), $position++ );
			$html .= $delimiter;
		}
	}

	// The article title is already the page heading, so the trail stops at the parent.
	if ( substr( $html, -strlen( $delimiter ) ) === $delimiter ) {
		$html = substr( $html, 0, -strlen( $delimiter ) );
	}
	$html .= '</ol>';

	echo apply_filters( 'bdocs_breadcrumbs_html', $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Number of votes stored for a doc.
 *
 * @param int    $post_id Post ID.
 * @param string $type    positive|negative.
 */
function bdocs_get_votes( $post_id, $type ) {
	$type = 'negative' === $type ? 'negative' : 'positive';
	return (int) get_post_meta( $post_id, '_bdocs_' . $type, true );
}

/**
 * Has the current visitor already voted on this doc (in weDocs or here)?
 *
 * @param int $post_id Post ID.
 */
function bdocs_visitor_has_voted( $post_id ) {
	foreach ( array( 'bdocs_response', 'wedocs_response' ) as $cookie ) {
		if ( empty( $_COOKIE[ $cookie ] ) ) {
			continue;
		}
		$ids = array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) ) );
		if ( in_array( (int) $post_id, $ids, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * All published docs in one query, grouped by parent ID.
 *
 * @return array<int, WP_Post[]>
 */
function bdocs_get_tree() {
	static $tree = null;
	if ( null !== $tree ) {
		return $tree;
	}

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

	$tree = array();
	foreach ( $posts as $p ) {
		$tree[ (int) $p->post_parent ][] = $p;
	}

	// Themes (top-level docs): newest first, same as the Docs Manager.
	// Sections and articles keep their manual (drag & drop) order.
	if ( ! empty( $tree[0] ) ) {
		usort(
			$tree[0],
			static function ( $a, $b ) {
				return strcmp( $b->post_date, $a->post_date ) ?: ( $b->ID - $a->ID );
			}
		);
	}

	return $tree;
}

/**
 * IDs of every published descendant of a doc.
 *
 * @param int  $parent_id Doc ID.
 * @param bool $leaves    Only items without children (= articles).
 */
function bdocs_get_descendant_ids( $parent_id, $leaves = false ) {
	$tree  = bdocs_get_tree();
	$ids   = array();
	$stack = isset( $tree[ $parent_id ] ) ? $tree[ $parent_id ] : array();

	while ( $stack ) {
		$post = array_shift( $stack );
		$has  = ! empty( $tree[ $post->ID ] );
		if ( ! $leaves || ! $has ) {
			$ids[] = (int) $post->ID;
		}
		if ( $has ) {
			$stack = array_merge( $stack, $tree[ $post->ID ] );
		}
	}
	return $ids;
}

/**
 * IDs a search is limited to when a theme is picked: the theme itself and
 * everything below it.
 *
 * @param int $theme_id Top-level doc ID.
 * @return int[]
 */
function bdocs_get_theme_scope( $theme_id ) {
	$theme_id = (int) $theme_id;
	if ( ! $theme_id || BDOCS_POST_TYPE !== get_post_type( $theme_id ) ) {
		return array();
	}
	return array_merge( array( $theme_id ), bdocs_get_descendant_ids( $theme_id ) );
}

/**
 * Top-level docs (= themes) used by the listing and the search filter.
 *
 * @param string $include "any" or comma separated IDs.
 * @param string $exclude Comma separated IDs.
 * @return WP_Post[]
 */
function bdocs_get_top_docs( $include = 'any', $exclude = '' ) {
	$tree = bdocs_get_tree();
	$docs = isset( $tree[0] ) ? $tree[0] : array();

	if ( 'any' !== $include && '' !== trim( (string) $include ) ) {
		$wanted = wp_parse_id_list( $include );
		$by_id  = array();
		foreach ( $docs as $d ) {
			$by_id[ (int) $d->ID ] = $d;
		}
		$docs = array();
		foreach ( $wanted as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$docs[] = $by_id[ $id ];
			}
		}
	}

	if ( '' !== trim( (string) $exclude ) ) {
		$skip = wp_parse_id_list( $exclude );
		$docs = array_values(
			array_filter(
				$docs,
				static function ( $d ) use ( $skip ) {
					return ! in_array( (int) $d->ID, $skip, true );
				}
			)
		);
	}

	return apply_filters( 'bdocs_top_docs', $docs );
}

/**
 * Get the doc-listing block (used by the [boostify_docs] / [wedocs] shortcode).
 *
 * @param array $atts Shortcode attributes.
 */
function bdocs_render_docs_list( $atts ) {
	$atts = shortcode_atts(
		array(
			'col'          => 2,
			'include'      => 'any',
			'exclude'      => '',
			'items'        => 10,
			'more'         => '',
			'search'       => 'yes',
			'theme_filter' => 'yes',
			'placeholder'  => __( 'Search for a topic or question', 'boostify-docs' ),
			'all_label'    => __( 'All Themes', 'boostify-docs' ),
			'target'       => '_blank',
		),
		$atts,
		'boostify_docs'
	);

	if ( '' === $atts['more'] ) {
		$atts['more'] = __( 'Explore More', 'boostify-docs' );
	}

	$tree    = bdocs_get_tree();
	$limit   = (int) $atts['items'];
	$parents = bdocs_get_top_docs( $atts['include'], $atts['exclude'] );
	$docs    = array();

	foreach ( $parents as $parent ) {
		$sections = isset( $tree[ $parent->ID ] ) ? $tree[ $parent->ID ] : array();
		$total    = count( $sections );
		if ( $limit > 0 ) {
			$sections = array_slice( $sections, 0, $limit );
		}

		$items = array();
		foreach ( $sections as $section ) {
			$items[] = array(
				'post'     => $section,
				'articles' => isset( $tree[ $section->ID ] ) ? $tree[ $section->ID ] : array(),
			);
		}

		$docs[] = array(
			'doc'            => $parent,
			'sections'       => $items,
			'sections_total' => $total,
			'article_count'  => count( bdocs_get_descendant_ids( $parent->ID, true ) ),
		);
	}

	$col    = max( 1, min( 3, (int) $atts['col'] ) );
	$target = in_array( $atts['target'], array( '_blank', '_self' ), true ) ? $atts['target'] : '_blank';

	ob_start();
	bdocs_get_template(
		'shortcode-grid.php',
		array(
			'docs'         => $docs,
			'col'          => $col,
			'more'         => $atts['more'],
			'search'       => 'no' !== $atts['search'],
			'theme_filter' => 'no' !== $atts['theme_filter'],
			'themes'       => bdocs_get_top_docs( $atts['include'], $atts['exclude'] ),
			'placeholder'  => $atts['placeholder'],
			'all_label'    => $atts['all_label'],
			'target'       => $target,
		)
	);
	return ob_get_clean();
}

/* -------------------------------------------------------------------------
 * Modern single layout helpers
 * ---------------------------------------------------------------------- */

/**
 * Where "Still stuck? How can we help?" links to.
 * Custom URL > selected page > /contact/.
 */
function bdocs_contact_url() {
	$url = trim( (string) bdocs_get_option( 'contact_url', '' ) );
	if ( '' !== $url ) {
		return $url;
	}
	$page = (int) bdocs_get_option( 'contact_page' );
	if ( $page && 'publish' === get_post_status( $page ) ) {
		return get_permalink( $page );
	}
	return home_url( '/contact/' );
}

/**
 * Estimated reading time in minutes.
 *
 * @param string $content Post content.
 */
function bdocs_reading_time( $content ) {
	$words = str_word_count( wp_strip_all_tags( strip_shortcodes( $content ) ) );
	return max( 1, (int) ceil( $words / 200 ) );
}

/**
 * Previous / next item in reading order across the whole theme
 * (depth-first: Doc → Section 1 → its articles → Section 2 → …).
 *
 * @param int $post_id Current doc.
 * @return array{prev: WP_Post|null, next: WP_Post|null}
 */
function bdocs_reading_nav( $post_id ) {
	$top  = bdocs_get_top_parent( $post_id );
	$tree = bdocs_get_tree();
	$flat = array();

	$walk = static function ( $parent ) use ( &$walk, &$flat, $tree ) {
		if ( empty( $tree[ $parent ] ) ) {
			return;
		}
		foreach ( $tree[ $parent ] as $p ) {
			$flat[] = $p;
			$walk( (int) $p->ID );
		}
	};
	$walk( $top );

	$out = array(
		'prev' => null,
		'next' => null,
	);
	foreach ( $flat as $i => $p ) {
		if ( (int) $p->ID === (int) $post_id ) {
			$out['prev'] = $i > 0 ? $flat[ $i - 1 ] : null;
			$out['next'] = isset( $flat[ $i + 1 ] ) ? $flat[ $i + 1 ] : null;
			break;
		}
	}
	if ( (int) $post_id !== $top && ! $out['prev'] ) {
		$out['prev'] = get_post( $top ); // First section/article → back to the theme overview.
	}
	return $out;
}

/**
 * Add ids to headings and return the outline ("In This Documentation").
 *
 * Short paragraphs that contain only bold text (<p><strong>Logo</strong></p>)
 * are used as outline items too when $bold is true – that is how most
 * existing articles mark their sub-titles. Text inside blockquotes is skipped.
 *
 * @param string $html   Rendered content.
 * @param array  $levels Heading levels, e.g. [2, 3].
 * @param bool   $bold   Also use bold-only paragraphs.
 * @return array{0: string, 1: array} [ content with ids, [ ['level'=>2,'id'=>'..','text'=>'..'], … ] ]
 */
function bdocs_build_toc( $html, $levels = array( 2, 3 ), $bold = false ) {
	$levels = array_values( array_filter( array_map( 'intval', (array) $levels ), static function ( $l ) {
		return $l >= 2 && $l <= 6;
	} ) );
	if ( ! $levels || '' === trim( $html ) ) {
		return array( $html, array() );
	}

	$items = array();
	$used  = array();
	$tags  = implode( '', $levels );
	$bold_level = max( $levels ) + 1;

	// Keep blockquotes (tips, "Steps" boxes…) out of the outline.
	$stash = array();
	$html  = preg_replace_callback(
		'/<blockquote\b.*?<\/blockquote>/is',
		static function ( $m ) use ( &$stash ) {
			$stash[] = $m[0];
			return '<!--bdocs-stash-' . ( count( $stash ) - 1 ) . '-->';
		},
		$html
	);

	$make_id = static function ( $text, $attrs ) use ( &$used ) {
		if ( preg_match( '/\sid=["\']([^"\']+)["\']/i', $attrs, $idm ) ) {
			$used[ $idm[1] ] = true;
			return array( $idm[1], $attrs );
		}
		$base = sanitize_title( remove_accents( $text ) );
		$base = '' !== $base ? $base : 'section';
		$id   = $base;
		$n    = 2;
		while ( isset( $used[ $id ] ) ) {
			$id = $base . '-' . $n++;
		}
		$used[ $id ] = true;
		return array( $id, $attrs . ' id="' . esc_attr( $id ) . '"' );
	};

	$pattern = '/<h([' . $tags . '])(\s[^>]*)?>(.*?)<\/h\1>';
	if ( $bold ) {
		// <p …> <strong>…</strong> [<strong>…</strong>] </p>  (nothing else inside)
		$pattern .= '|<p(\s[^>]*)?>\s*((?:<(?:strong|b)\b[^>]*>(?:(?!<\/?p\b).)*?<\/(?:strong|b)>\s*(?:&nbsp;|\s)*)+)<\/p>';
	}
	$pattern .= '/is';

	$html = preg_replace_callback(
		$pattern,
		static function ( $m ) use ( &$items, $make_id, $bold_level ) {
			$is_heading = isset( $m[1] ) && '' !== $m[1];

			if ( $is_heading ) {
				$level = (int) $m[1];
				$attrs = isset( $m[2] ) ? $m[2] : '';
				$inner = $m[3];
			} else {
				$level = $bold_level;
				$attrs = isset( $m[4] ) ? $m[4] : '';
				$inner = $m[5];
			}

			$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES, 'UTF-8' ) ) );
			$text = trim( $text, " \t\n\r\0\x0B\xC2\xA0:" );

			// Skip empty items and bold "sentences" that are not sub-titles.
			if ( '' === $text || ( ! $is_heading && ( mb_strlen( $text ) > 80 || preg_match( '/[.!?]$/u', $text ) ) ) ) {
				return $m[0];
			}

			list( $id, $attrs ) = $make_id( $text, $attrs );

			$items[] = array(
				'level' => $level,
				'id'    => $id,
				'text'  => $text,
			);

			if ( $is_heading ) {
				return '<h' . $level . $attrs . '>' . $inner . '</h' . $level . '>';
			}
			if ( false === stripos( $attrs, 'class=' ) ) {
				$attrs .= ' class="bdocs-toc-anchor"';
			} else {
				$attrs = preg_replace( '/class=(["\'])/i', 'class=$1bdocs-toc-anchor ', $attrs, 1 );
			}
			return '<p' . $attrs . '>' . $inner . '</p>';
		},
		$html
	);

	if ( $stash ) {
		$html = preg_replace_callback(
			'/<!--bdocs-stash-(\d+)-->/',
			static function ( $m ) use ( $stash ) {
				return $stash[ (int) $m[1] ];
			},
			$html
		);
	}

	return array( $html, $items );
}

/**
 * Nested <ul> for the outline.
 *
 * @param array $items From bdocs_build_toc().
 */
function bdocs_render_toc( $items ) {
	if ( ! $items ) {
		return '';
	}
	$min   = min( wp_list_pluck( $items, 'level' ) );
	$depth = 0;
	$html  = '';

	foreach ( $items as $i => $item ) {
		$level = $item['level'] - $min;
		if ( 0 === $i ) {
			$html .= '<ul class="bdocs-toc-list">';
		} elseif ( $level > $depth ) {
			$html .= str_repeat( '<ul class="bdocs-toc-sub">', $level - $depth );
		} else {
			$html .= '</li>' . str_repeat( '</ul></li>', $depth - $level );
		}
		$depth = max( 0, $level );
		$html .= '<li><a href="#' . esc_attr( $item['id'] ) . '" data-target="' . esc_attr( $item['id'] ) . '">' . esc_html( $item['text'] ) . '</a>';
	}
	$html .= '</li>' . str_repeat( '</ul></li>', $depth ) . '</ul>';

	return $html;
}

/**
 * Share links for the current doc.
 */
function bdocs_share_links() {
	$url   = rawurlencode( get_permalink() );
	$title = rawurlencode( html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ) );
	$image = rawurlencode( (string) get_the_post_thumbnail_url( null, 'large' ) );

	return apply_filters(
		'bdocs_share_links',
		array(
			'facebook'  => array( 'label' => 'Facebook', 'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . $url ),
			'x'         => array( 'label' => 'X', 'url' => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title ),
			'linkedin'  => array( 'label' => 'LinkedIn', 'url' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url ),
			'pinterest' => array( 'label' => 'Pinterest', 'url' => 'https://pinterest.com/pin/create/button/?url=' . $url . '&description=' . $title . ( $image ? '&media=' . $image : '' ) ),
		)
	);
}
