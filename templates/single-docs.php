<?php
/**
 * Single doc – modern 3-column layout (sidebar · article · outline).
 *
 * Override by copying to {your-theme}/boostify-docs/single-docs.php
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

get_header();

do_action( 'bdocs_before_main_content' );

while ( have_posts() ) :
	the_post();

	$bdocs_id      = get_the_ID();
	$bdocs_top_id  = bdocs_get_top_parent( $bdocs_id );
	$bdocs_tree    = bdocs_get_tree();
	$bdocs_parents = array_map( 'intval', get_post_ancestors( $bdocs_id ) );

	// Content + outline (ids are added to the headings on the server).
	$bdocs_content = apply_filters( 'the_content', get_the_content() );
	$bdocs_content = str_replace( ']]>', ']]&gt;', $bdocs_content );
	$bdocs_toc     = array();
	if ( bdocs_is_on( 'toc' ) ) {
		list( $bdocs_content, $bdocs_toc ) = bdocs_build_toc( $bdocs_content, wp_parse_id_list( bdocs_get_option( 'toc_levels' ) ), bdocs_is_on( 'toc_bold' ) );
	}
	$bdocs_has_toc  = count( $bdocs_toc ) > 0;
	$bdocs_children = isset( $bdocs_tree[ $bdocs_id ] ) ? $bdocs_tree[ $bdocs_id ] : array();
	$bdocs_nav      = bdocs_reading_nav( $bdocs_id );
	$bdocs_minutes  = bdocs_reading_time( get_post_field( 'post_content', $bdocs_id ) );

	$bdocs_icon = array(
		'folder' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H9l2 2.5h7.5A2.5 2.5 0 0 1 21 10v6.5A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"/></svg>',
		'file'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>',
		'chev'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>',
		'search' => '<svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M14.463 13.641l3.376 3.375-1.115 1.116-3.376-3.377a7.09 7.09 0 0 1-4.427 1.553c-3.917 0-7.095-3.179-7.095-7.095S5.004 2.118 8.92 2.118s7.095 3.178 7.095 7.095a7.06 7.06 0 0 1-1.552 4.428zm-1.581-.585a5.5 5.5 0 0 0 1.557-3.843c0-3.049-2.47-5.518-5.518-5.518S3.403 6.164 3.403 9.213s2.469 5.518 5.518 5.518a5.5 5.5 0 0 0 3.843-1.557z" fill="currentColor"/></svg>',
		'clock'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
		'cal'    => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>',
		'print'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/></svg>',
		'menu'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg>',
		'list'   => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/></svg>',
		'left'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>',
		'right'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>',
		'help'   => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3.6-7.2L21 4v5h-5"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.5h.01"/></svg>',
	);

	$bdocs_accent = sanitize_hex_color( bdocs_get_option( 'accent_color' ) );
	?>
	<div class="bdocs-single<?php echo $bdocs_has_toc ? ' has-toc' : ''; ?>" style="<?php echo $bdocs_accent ? '--bdocs-accent:' . esc_attr( $bdocs_accent ) : ''; ?>">

		<button type="button" class="bdocs-mobile-nav-toggle" aria-expanded="false" aria-controls="bdocs-sidebar">
			<?php echo $bdocs_icon['menu']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php echo esc_html( get_the_title( $bdocs_top_id ) ); ?></span>
			<?php echo $bdocs_icon['chev']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>

		<!-- Left: theme navigation -->
		<aside class="bdocs-sidebar" id="bdocs-sidebar" aria-label="<?php esc_attr_e( 'Documentation navigation', 'boostify-docs' ); ?>">
			<div class="bdocs-sidebar-inner">
				<a class="bdocs-sidebar-theme" href="<?php echo esc_url( get_permalink( $bdocs_top_id ) ); ?>"><?php echo esc_html( get_the_title( $bdocs_top_id ) ); ?></a>

				<?php if ( bdocs_is_on( 'search_modal' ) ) : ?>
					<button type="button" class="bdocs-sidebar-search" aria-haspopup="dialog">
						<?php echo $bdocs_icon['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="bdocs-sidebar-search-text"><?php esc_html_e( 'Search...', 'boostify-docs' ); ?></span>
						<kbd class="bdocs-kbd" data-mac="&#8984;K" data-other="Ctrl K">&#8984;K</kbd>
					</button>
				<?php endif; ?>

				<nav class="bdocs-nav">
					<ul class="bdocs-nav-list">
						<?php
						$bdocs_sections = isset( $bdocs_tree[ $bdocs_top_id ] ) ? $bdocs_tree[ $bdocs_top_id ] : array();
						foreach ( $bdocs_sections as $bdocs_section ) :
							$bdocs_sid      = (int) $bdocs_section->ID;
							$bdocs_articles = isset( $bdocs_tree[ $bdocs_sid ] ) ? $bdocs_tree[ $bdocs_sid ] : array();
							$bdocs_is_cur   = $bdocs_sid === $bdocs_id;
							$bdocs_is_open  = $bdocs_is_cur || in_array( $bdocs_sid, $bdocs_parents, true );
							$bdocs_sub_id   = 'bdocs-nav-' . $bdocs_sid;
							?>
							<li class="bdocs-nav-section<?php echo $bdocs_is_open ? ' is-open' : ''; ?><?php echo $bdocs_is_cur ? ' is-current' : ''; ?>">
								<div class="bdocs-nav-row">
									<span class="bdocs-nav-icon"><?php echo $bdocs_articles ? $bdocs_icon['folder'] : $bdocs_icon['file']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<a href="<?php echo esc_url( get_permalink( $bdocs_section ) ); ?>"<?php echo $bdocs_is_cur ? ' aria-current="page"' : ''; ?>><?php echo esc_html( get_the_title( $bdocs_section ) ); ?></a>
									<?php if ( $bdocs_articles ) : ?>
										<button type="button" class="bdocs-nav-toggle" aria-expanded="<?php echo $bdocs_is_open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $bdocs_sub_id ); ?>">
											<span class="bdocs-nav-count"><?php echo (int) count( $bdocs_articles ); ?></span>
											<?php echo $bdocs_icon['chev']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<span class="screen-reader-text"><?php esc_html_e( 'Toggle articles', 'boostify-docs' ); ?></span>
										</button>
									<?php endif; ?>
								</div>
								<?php if ( $bdocs_articles ) : ?>
									<ul class="bdocs-nav-sub" id="<?php echo esc_attr( $bdocs_sub_id ); ?>"<?php echo $bdocs_is_open ? '' : ' hidden'; ?>>
										<?php foreach ( $bdocs_articles as $bdocs_article ) : ?>
											<?php $bdocs_a_cur = (int) $bdocs_article->ID === $bdocs_id || in_array( (int) $bdocs_article->ID, $bdocs_parents, true ); ?>
											<li<?php echo $bdocs_a_cur ? ' class="is-current"' : ''; ?>>
												<a href="<?php echo esc_url( get_permalink( $bdocs_article ) ); ?>"<?php echo (int) $bdocs_article->ID === $bdocs_id ? ' aria-current="page"' : ''; ?>><?php echo esc_html( get_the_title( $bdocs_article ) ); ?></a>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			</div>
		</aside>

		<!-- Middle: article -->
		<div class="bdocs-main">
			<?php bdocs_breadcrumbs(); ?>

			<article id="post-<?php the_ID(); ?>" <?php post_class( 'bdocs-article' ); ?> itemscope itemtype="http://schema.org/Article">
				<header class="bdocs-article-header">
					<?php the_title( '<h1 class="bdocs-article-title entry-title" itemprop="headline">', '</h1>' ); ?>

					<div class="bdocs-article-meta">
						<span class="bdocs-meta-item">
							<?php echo $bdocs_icon['clock']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php
							/* translators: %d: minutes */
							printf( esc_html( _n( '%d min read', '%d min read', $bdocs_minutes, 'boostify-docs' ) ), (int) $bdocs_minutes );
							?>
						</span>
						<span class="bdocs-meta-item">
							<?php echo $bdocs_icon['cal']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<time itemprop="dateModified" datetime="<?php echo esc_attr( get_the_modified_time( 'c' ) ); ?>">
								<?php
								/* translators: %s: date */
								printf( esc_html__( 'Updated %s', 'boostify-docs' ), esc_html( get_the_modified_date() ) );
								?>
							</time>
						</span>
						<meta itemprop="datePublished" content="<?php echo esc_attr( get_the_time( 'c' ) ); ?>"/>
						<?php if ( bdocs_is_on( 'print' ) ) : ?>
							<a href="#" class="bdocs-meta-item bdocs-meta-btn boostifydoc-print-article boostifydoc-hide-print"><?php echo $bdocs_icon['print']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Print', 'boostify-docs' ); ?></a>
						<?php endif; ?>
					</div>
				</header>

				<?php if ( $bdocs_has_toc ) : ?>
					<details class="bdocs-toc-inline">
						<summary><?php echo $bdocs_icon['list']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'In This Documentation', 'boostify-docs' ); ?> <?php echo $bdocs_icon['chev']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></summary>
						<?php echo bdocs_render_toc( $bdocs_toc ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</details>
				<?php endif; ?>

				<div class="bdocs-content entry-content" itemprop="articleBody">
					<?php
					echo $bdocs_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					wp_link_pages(
						array(
							'before' => '<div class="page-links">' . esc_html__( 'Pages:', 'boostify-docs' ),
							'after'  => '</div>',
						)
					);
					?>
				</div>

				<?php if ( $bdocs_children ) : ?>
					<section class="bdocs-children">
						<h2 class="bdocs-children-title"><?php esc_html_e( 'In this section', 'boostify-docs' ); ?></h2>
						<ul class="bdocs-children-list">
							<?php foreach ( $bdocs_children as $bdocs_child ) : ?>
								<?php $bdocs_grand = isset( $bdocs_tree[ $bdocs_child->ID ] ) ? count( $bdocs_tree[ $bdocs_child->ID ] ) : 0; ?>
								<li>
									<a href="<?php echo esc_url( get_permalink( $bdocs_child ) ); ?>">
										<span class="bdocs-children-icon"><?php echo $bdocs_grand ? $bdocs_icon['folder'] : $bdocs_icon['file']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<span class="bdocs-children-name"><?php echo esc_html( get_the_title( $bdocs_child ) ); ?></span>
										<?php if ( $bdocs_grand ) : ?>
											<span class="bdocs-children-count">
												<?php
												/* translators: %d: number of articles */
												printf( esc_html( _n( '%d article', '%d articles', $bdocs_grand, 'boostify-docs' ) ), (int) $bdocs_grand );
												?>
											</span>
										<?php endif; ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>

				<?php
				$bdocs_tags = get_the_term_list( $bdocs_id, BDOCS_TAXONOMY, '<div class="bdocs-tags">', '', '</div>' );
				if ( $bdocs_tags && ! is_wp_error( $bdocs_tags ) ) {
					echo $bdocs_tags; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>

				<?php if ( bdocs_is_on( 'helpful' ) ) : ?>
					<section class="bdocs-feedback boostifydoc-hide-print" data-id="<?php echo (int) $bdocs_id; ?>">
						<?php if ( bdocs_visitor_has_voted( $bdocs_id ) ) : ?>
							<p class="bdocs-feedback-done"><?php esc_html_e( 'Thanks for your feedback!', 'boostify-docs' ); ?></p>
						<?php else : ?>
							<h2 class="bdocs-feedback-title"><?php esc_html_e( 'Was this helpful?', 'boostify-docs' ); ?></h2>
							<div class="bdocs-feedback-box">
								<span><?php esc_html_e( 'We value your feedback', 'boostify-docs' ); ?></span>
								<div class="bdocs-feedback-actions">
									<button type="button" class="bdocs-vote" data-type="positive" aria-label="<?php esc_attr_e( 'Yes, it was helpful', 'boostify-docs' ); ?>"><span aria-hidden="true">&#128522;</span> <?php esc_html_e( 'Yes', 'boostify-docs' ); ?></button>
									<button type="button" class="bdocs-vote" data-type="negative" aria-label="<?php esc_attr_e( 'No, it was not helpful', 'boostify-docs' ); ?>"><span aria-hidden="true">&#128542;</span> <?php esc_html_e( 'No', 'boostify-docs' ); ?></button>
								</div>
							</div>
						<?php endif; ?>
					</section>
				<?php endif; ?>

				<?php if ( $bdocs_nav['prev'] || $bdocs_nav['next'] ) : ?>
					<nav class="bdocs-pager boostifydoc-hide-print" aria-label="<?php esc_attr_e( 'Doc navigation', 'boostify-docs' ); ?>">
						<?php if ( $bdocs_nav['prev'] ) : ?>
							<a class="bdocs-pager-link is-prev" href="<?php echo esc_url( get_permalink( $bdocs_nav['prev'] ) ); ?>" rel="prev">
								<span class="bdocs-pager-label"><?php echo $bdocs_icon['left']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Previous', 'boostify-docs' ); ?></span>
								<span class="bdocs-pager-title"><?php echo esc_html( get_the_title( $bdocs_nav['prev'] ) ); ?></span>
							</a>
						<?php else : ?>
							<span></span>
						<?php endif; ?>
						<?php if ( $bdocs_nav['next'] ) : ?>
							<a class="bdocs-pager-link is-next" href="<?php echo esc_url( get_permalink( $bdocs_nav['next'] ) ); ?>" rel="next">
								<span class="bdocs-pager-label"><?php esc_html_e( 'Next', 'boostify-docs' ); ?> <?php echo $bdocs_icon['right']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="bdocs-pager-title"><?php echo esc_html( get_the_title( $bdocs_nav['next'] ) ); ?></span>
							</a>
						<?php endif; ?>
					</nav>
				<?php endif; ?>

				<?php if ( bdocs_is_on( 'email' ) ) : ?>
					<div class="bdocs-help boostifydoc-hide-print">
						<span class="bdocs-help-icon"><?php echo $bdocs_icon['help']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div class="bdocs-help-text">
							<strong><?php esc_html_e( 'Still stuck?', 'boostify-docs' ); ?></strong>
							<span><?php esc_html_e( 'Our support team is happy to help you.', 'boostify-docs' ); ?></span>
						</div>
						<a class="bdocs-help-btn" href="<?php echo esc_url( bdocs_contact_url() ); ?>"><?php esc_html_e( 'How can we help?', 'boostify-docs' ); ?></a>
					</div>
				<?php endif; ?>

				<div class="boostifydoc-article-author" itemprop="author" itemscope itemtype="https://schema.org/Person" hidden>
					<meta itemprop="name" content="<?php echo esc_attr( get_the_author() ); ?>" />
				</div>

				<?php
				if ( bdocs_is_on( 'comments' ) && ( comments_open() || get_comments_number() ) ) {
					echo '<div class="bdocs-comments">';
					comments_template();
					echo '</div>';
				}
				?>
			</article>
		</div>

		<!-- Right: outline + share -->
		<?php if ( $bdocs_has_toc || bdocs_is_on( 'share' ) ) : ?>
			<aside class="bdocs-aside" aria-label="<?php esc_attr_e( 'On this page', 'boostify-docs' ); ?>">
				<div class="bdocs-aside-inner">
					<?php if ( $bdocs_has_toc ) : ?>
						<nav class="bdocs-toc">
							<p class="bdocs-toc-title"><?php esc_html_e( 'In This Documentation', 'boostify-docs' ); ?></p>
							<?php echo bdocs_render_toc( $bdocs_toc ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</nav>
					<?php endif; ?>

					<?php if ( bdocs_is_on( 'share' ) ) : ?>
						<div class="bdocs-share">
							<p class="bdocs-share-title"><?php esc_html_e( 'Share This Document', 'boostify-docs' ); ?></p>
							<div class="bdocs-share-links">
								<?php
								$bdocs_share_icons = array(
									'facebook'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="#1877F2" aria-hidden="true"><path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07"/></svg>',
									'x'         => '<svg width="16" height="16" viewBox="0 0 24 24" fill="#111" aria-hidden="true"><path d="M18.9 1.15h3.68l-8.04 9.19L24 22.85h-7.4l-5.8-7.58-6.63 7.58H.48l8.6-9.83L0 1.15h7.59l5.24 6.93zm-1.29 19.5h2.04L6.48 3.24H4.3z"/></svg>',
									'linkedin'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="#0A66C2" aria-hidden="true"><path d="M20.45 20.45h-3.56v-5.57c0-1.33-.02-3.04-1.85-3.04-1.85 0-2.14 1.45-2.14 2.94v5.67H9.35V9h3.41v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46zM5.34 7.43a2.06 2.06 0 1 1 0-4.13 2.06 2.06 0 0 1 0 4.13M7.12 20.45H3.56V9h3.56zM22.22 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.73V1.73C24 .77 23.2 0 22.22 0"/></svg>',
									'pinterest' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="#E60023" aria-hidden="true"><path d="M12 0a12 12 0 0 0-4.37 23.17c-.1-.94-.2-2.4.04-3.43l1.4-5.96s-.35-.72-.35-1.78c0-1.66.96-2.9 2.16-2.9 1.02 0 1.51.77 1.51 1.68 0 1.03-.65 2.56-.99 3.98-.28 1.19.6 2.16 1.77 2.16 2.13 0 3.76-2.24 3.76-5.48 0-2.86-2.06-4.86-5-4.86-3.4 0-5.4 2.55-5.4 5.2 0 1.03.4 2.13.9 2.73.1.12.11.22.08.34l-.33 1.37c-.05.22-.18.27-.41.16-1.5-.7-2.43-2.89-2.43-4.65 0-3.78 2.75-7.26 7.92-7.26 4.16 0 7.39 2.96 7.39 6.93 0 4.14-2.6 7.46-6.22 7.46-1.21 0-2.36-.63-2.75-1.38l-.75 2.85c-.27 1.04-1 2.35-1.49 3.15A12 12 0 1 0 12 0"/></svg>',
								);
								foreach ( bdocs_share_links() as $bdocs_key => $bdocs_link ) :
									?>
									<a class="bdocs-share-link is-<?php echo esc_attr( $bdocs_key ); ?>" href="<?php echo esc_url( $bdocs_link['url'] ); ?>" target="_blank" rel="noopener noreferrer nofollow" aria-label="<?php echo esc_attr( $bdocs_link['label'] ); ?>">
										<?php echo isset( $bdocs_share_icons[ $bdocs_key ] ) ? $bdocs_share_icons[ $bdocs_key ] : esc_html( $bdocs_link['label'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</a>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</aside>
		<?php endif; ?>
	</div>
	<?php
endwhile;

do_action( 'bdocs_after_main_content' );

get_footer();
