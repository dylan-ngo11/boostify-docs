<?php
/**
 * Docs listing – grid layout (default).
 *
 * Override by copying to {your-theme}/boostify-docs/shortcode-grid.php
 *
 * @package Boostify_Docs
 *
 * @var array     $docs         [ [ 'doc' => WP_Post, 'sections' => [...], 'sections_total' => int, 'article_count' => int ] ]
 * @var int       $col          Columns (1-3).
 * @var string    $more         Footer button label (empty hides it).
 * @var bool      $search       Show the search box.
 * @var bool      $theme_filter Show the theme dropdown in the search box.
 * @var WP_Post[] $themes       Themes for the dropdown.
 * @var string    $placeholder  Search placeholder.
 * @var string    $all_label    "All Themes" label.
 * @var string    $target       Link target.
 */

defined( 'ABSPATH' ) || exit;

$bdocs_target = '_blank' === $target ? ' target="_blank" rel="noopener noreferrer"' : '';
$bdocs_uid    = wp_unique_id( 'bdocs-kb-' );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$bdocs_current_theme = isset( $_GET['bdocs_theme'] ) ? absint( $_GET['bdocs_theme'] ) : 0;

$bdocs_icon_folder = '<svg class="bdocs-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H9l2 2.5h7.5A2.5 2.5 0 0 1 21 10v6.5A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"/></svg>';
$bdocs_icon_file   = '<svg class="bdocs-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>';
$bdocs_icon_chev   = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
$bdocs_icon_book   = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 20.5A2.5 2.5 0 0 0 6.5 23H20v-5"/></svg>';
?>
<div class="bdocs-kb" id="<?php echo esc_attr( $bdocs_uid ); ?>" style="--bdocs-cols:<?php echo (int) $col; ?>;--bdocs-accent:<?php echo esc_attr( sanitize_hex_color( bdocs_get_option( 'accent_color' ) ) ? bdocs_get_option( 'accent_color' ) : '#c8412f' ); ?>">

	<?php if ( $search ) : ?>
		<form class="bdocs-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" autocomplete="off">
			<div class="bdocs-search-bar">
				<svg class="bdocs-search-icon" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M14.463 13.641l3.376 3.375-1.115 1.116-3.376-3.377a7.09 7.09 0 0 1-4.427 1.553c-3.917 0-7.095-3.179-7.095-7.095S5.004 2.118 8.92 2.118s7.095 3.178 7.095 7.095a7.06 7.06 0 0 1-1.552 4.428zm-1.581-.585a5.5 5.5 0 0 0 1.557-3.843c0-3.049-2.47-5.518-5.518-5.518S3.403 6.164 3.403 9.213s2.469 5.518 5.518 5.518a5.5 5.5 0 0 0 3.843-1.557z" fill="currentColor"/></svg>

				<label class="screen-reader-text" for="<?php echo esc_attr( $bdocs_uid ); ?>-q"><?php esc_html_e( 'Search the documentation', 'boostify-docs' ); ?></label>
				<input type="search" id="<?php echo esc_attr( $bdocs_uid ); ?>-q" class="bdocs-search-input" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" role="combobox" aria-expanded="false" aria-controls="<?php echo esc_attr( $bdocs_uid ); ?>-results" aria-autocomplete="list" />

				<button type="button" class="bdocs-search-clear" aria-label="<?php esc_attr_e( 'Clear search', 'boostify-docs' ); ?>" hidden>&times;</button>

				<?php if ( $theme_filter && count( $themes ) > 1 ) : ?>
					<span class="bdocs-search-sep" aria-hidden="true"></span>
					<div class="bdocs-search-select">
						<label class="screen-reader-text" for="<?php echo esc_attr( $bdocs_uid ); ?>-theme"><?php esc_html_e( 'Theme', 'boostify-docs' ); ?></label>
						<select id="<?php echo esc_attr( $bdocs_uid ); ?>-theme" name="bdocs_theme" class="bdocs-search-theme">
							<option value=""><?php echo esc_html( $all_label ); ?></option>
							<?php foreach ( $themes as $bdocs_theme ) : ?>
								<option value="<?php echo (int) $bdocs_theme->ID; ?>" <?php selected( $bdocs_current_theme, (int) $bdocs_theme->ID ); ?>><?php echo esc_html( get_the_title( $bdocs_theme ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php echo $bdocs_icon_chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>

				<input type="hidden" name="post_type" value="<?php echo esc_attr( BDOCS_POST_TYPE ); ?>" />
				<button type="submit" class="bdocs-search-btn"><?php esc_html_e( 'Search', 'boostify-docs' ); ?></button>
			</div>

			<div class="bdocs-search-results" id="<?php echo esc_attr( $bdocs_uid ); ?>-results" role="listbox" hidden></div>
		</form>
	<?php endif; ?>

	<?php if ( $docs ) : ?>
		<div class="bdocs-grid">
			<?php foreach ( $docs as $bdocs_item ) : ?>
				<?php
				$bdocs_doc  = $bdocs_item['doc'];
				$bdocs_link = get_permalink( $bdocs_doc );
				?>
				<article class="bdocs-card" data-theme="<?php echo (int) $bdocs_doc->ID; ?>">
					<header class="bdocs-card-header">
						<span class="bdocs-card-icon">
							<?php
							if ( has_post_thumbnail( $bdocs_doc ) ) {
								echo get_the_post_thumbnail( $bdocs_doc, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) );
							} else {
								echo $bdocs_icon_book; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							?>
						</span>
						<h3 class="bdocs-card-title">
							<a href="<?php echo esc_url( $bdocs_link ); ?>"<?php echo $bdocs_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( get_the_title( $bdocs_doc ) ); ?></a>
						</h3>
						<span class="bdocs-card-count" title="<?php esc_attr_e( 'Articles', 'boostify-docs' ); ?>"><?php echo (int) $bdocs_item['article_count']; ?></span>
					</header>

					<?php if ( $bdocs_item['sections'] ) : ?>
						<ul class="bdocs-card-list">
							<?php foreach ( $bdocs_item['sections'] as $bdocs_section ) : ?>
								<?php
								$bdocs_has  = ! empty( $bdocs_section['articles'] );
								$bdocs_sub  = $bdocs_uid . '-s' . (int) $bdocs_section['post']->ID;
								?>
								<li class="bdocs-card-item<?php echo $bdocs_has ? ' has-children' : ''; ?>">
									<div class="bdocs-card-row">
										<?php echo $bdocs_has ? $bdocs_icon_folder : $bdocs_icon_file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<a href="<?php echo esc_url( get_permalink( $bdocs_section['post'] ) ); ?>"<?php echo $bdocs_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( get_the_title( $bdocs_section['post'] ) ); ?></a>
										<?php if ( $bdocs_has ) : ?>
											<button type="button" class="bdocs-card-toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $bdocs_sub ); ?>">
												<span class="bdocs-card-subcount"><?php echo (int) count( $bdocs_section['articles'] ); ?></span>
												<?php echo $bdocs_icon_chev; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<span class="screen-reader-text"><?php esc_html_e( 'Show articles', 'boostify-docs' ); ?></span>
											</button>
										<?php endif; ?>
									</div>

									<?php if ( $bdocs_has ) : ?>
										<ul class="bdocs-card-sub" id="<?php echo esc_attr( $bdocs_sub ); ?>" hidden>
											<?php foreach ( $bdocs_section['articles'] as $bdocs_article ) : ?>
												<li>
													<?php echo $bdocs_icon_file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<a href="<?php echo esc_url( get_permalink( $bdocs_article ) ); ?>"<?php echo $bdocs_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( get_the_title( $bdocs_article ) ); ?></a>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<?php if ( $more ) : ?>
						<div class="bdocs-card-footer">
							<a class="bdocs-card-more" href="<?php echo esc_url( $bdocs_link ); ?>"<?php echo $bdocs_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<?php echo esc_html( $more ); ?>
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
							</a>
							<?php if ( $bdocs_item['sections_total'] > count( $bdocs_item['sections'] ) ) : ?>
								<span class="bdocs-card-hidden">
									<?php
									/* translators: %d: number of hidden sections */
									printf( esc_html__( '+%d more sections', 'boostify-docs' ), (int) ( $bdocs_item['sections_total'] - count( $bdocs_item['sections'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
