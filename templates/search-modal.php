<?php
/**
 * Quick search (⌘K / Ctrl+K) modal – searches only the theme being read.
 * Injected by frontend.js into <div id="bdocs-quick-search">.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bdocs-qs-panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Search documentation', 'boostify-docs' ); ?>">
	<div class="bdocs-qs-header">
		<span class="bdocs-qs-icon" aria-hidden="true">
			<svg class="bdocs-qs-magnifier" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
			<span class="bdocs-qs-spinner"></span>
		</span>
		<input type="search" class="bdocs-qs-input" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Search documentation', 'boostify-docs' ); ?>" aria-controls="bdocs-qs-list" aria-autocomplete="list" />
		<button type="button" class="bdocs-qs-clear" hidden aria-label="<?php esc_attr_e( 'Clear search', 'boostify-docs' ); ?>">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
		</button>
		<button type="button" class="bdocs-qs-esc" aria-label="<?php esc_attr_e( 'Close search', 'boostify-docs' ); ?>"><?php esc_html_e( 'Esc', 'boostify-docs' ); ?></button>
	</div>
	<div class="bdocs-qs-body">
		<div class="bdocs-qs-hits" aria-live="polite">
			<p class="bdocs-qs-empty"><?php esc_html_e( 'Type at least 2 characters to search', 'boostify-docs' ); ?></p>
		</div>
	</div>
	<div class="bdocs-qs-footer" aria-hidden="true">
		<span><kbd>↑</kbd><kbd>↓</kbd> <?php esc_html_e( 'to navigate', 'boostify-docs' ); ?></span>
		<span><kbd>↵</kbd> <?php esc_html_e( 'to select', 'boostify-docs' ); ?></span>
		<span><kbd>Esc</kbd> <?php esc_html_e( 'to close', 'boostify-docs' ); ?></span>
	</div>
</div>
