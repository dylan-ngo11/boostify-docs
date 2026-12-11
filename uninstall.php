<?php
/**
 * Uninstall: remove only this plugin's own options.
 *
 * Docs, tags and votes are content (shared with weDocs) and are never deleted.
 *
 * @package Boostify_Docs
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bdocs_settings' );
delete_option( 'bdocs_migration' );
delete_option( 'bdocs_version' );
delete_option( 'bdocs_flush_rewrite' );
delete_transient( 'bdocs_search_index' );
