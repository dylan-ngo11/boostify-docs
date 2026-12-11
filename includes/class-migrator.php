<?php
/**
 * weDocs → Boostify Docs migration.
 *
 * What lives where:
 *  - Docs / sections / articles : wp_posts, post_type "docs"   → shared, nothing to copy
 *  - Tags                       : taxonomy "doc_tag"           → shared, nothing to copy
 *  - Order                      : menu_order                   → shared, nothing to copy
 *  - Helpful votes              : post meta "positive"/"negative" → copied to "_bdocs_positive"/"_bdocs_negative"
 *  - Settings                   : option "wedocs_settings"     → copied to "bdocs_settings"
 *  - Listing shortcode [wedocs] : page content / Elementor data → keeps working (alias); can optionally be rewritten
 *
 * Every step is idempotent (safe to run twice) and the optional content
 * rewrite keeps a backup that can be rolled back from the same screen.
 *
 * @package Boostify_Docs
 */

defined( 'ABSPATH' ) || exit;

class BDocs_Migrator {

	const LOG_OPTION = 'bdocs_migration';

	public function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'menu' ), 11 );
			add_action( 'admin_post_bdocs_migrate', array( $this, 'handle_migrate' ) );
			add_action( 'admin_post_bdocs_rollback', array( $this, 'handle_rollback' ) );
			add_action( 'admin_post_bdocs_deactivate_legacy', array( $this, 'handle_deactivate_legacy' ) );
			add_action( 'admin_notices', array( $this, 'first_run_notice' ) );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'boostify-docs migrate', array( $this, 'cli_migrate' ) );
		}
	}

	public function menu() {
		add_submenu_page(
			'bdocs',
			__( 'Migrate from weDocs', 'boostify-docs' ),
			__( 'Migrate from weDocs', 'boostify-docs' ),
			'manage_options',
			'bdocs-migrate',
			array( $this, 'page' )
		);
	}

	public function first_run_notice() {
		if ( ! current_user_can( 'manage_options' ) || get_option( self::LOG_OPTION ) || bdocs_legacy_active() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, 'bdocs-migrate' ) ) {
			return;
		}
		if ( ! get_option( 'wedocs_settings' ) && ! $this->count_legacy_votes() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>Boostify Docs</strong>: %s <a href="%s">%s</a></p></div>',
			esc_html__( 'weDocs data was found. Import its settings and helpful votes in one click.', 'boostify-docs' ),
			esc_url( admin_url( 'admin.php?page=bdocs-migrate' ) ),
			esc_html__( 'Open migration tool', 'boostify-docs' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Analysis
	 * ------------------------------------------------------------------ */

	/**
	 * Read a weDocs setting (supports the flat 1.x and the grouped 2.x format).
	 *
	 * @param array  $settings wedocs_settings.
	 * @param string $key      Key.
	 */
	private function legacy_setting( $settings, $key ) {
		if ( isset( $settings['general'] ) && is_array( $settings['general'] ) && array_key_exists( $key, $settings['general'] ) ) {
			return $settings['general'][ $key ];
		}
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : null;
	}

	private function count_legacy_votes() {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key IN ('positive','negative')",
				BDOCS_POST_TYPE
			)
		);
	}

	/**
	 * Everything the migration screen shows.
	 */
	public function analyze() {
		global $wpdb;

		$report = array();

		// Docs per level.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID, post_parent, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('auto-draft','inherit')",
				BDOCS_POST_TYPE
			)
		);
		$parents = array();
		foreach ( $rows as $r ) {
			$parents[ (int) $r->ID ] = (int) $r->post_parent;
		}
		$levels = array( 0 => 0, 1 => 0, 2 => 0 );
		$status = array();
		foreach ( $rows as $r ) {
			$depth = 0;
			$id    = (int) $r->ID;
			$guard = 0;
			while ( ! empty( $parents[ $id ] ) && $guard++ < 20 ) {
				$id = $parents[ $id ];
				$depth++;
			}
			$levels[ min( 2, $depth ) ]++;
			$status[ $r->post_status ] = isset( $status[ $r->post_status ] ) ? $status[ $r->post_status ] + 1 : 1;
		}
		$report['docs_total'] = count( $rows );
		$report['docs_level'] = $levels;
		$report['docs_status'] = $status;

		// Tags.
		$report['tags'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", BDOCS_TAXONOMY )
		);

		// Votes.
		$votes = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT
					COUNT(DISTINCT pm.post_id) AS docs,
					SUM(CASE WHEN pm.meta_key = 'positive' THEN CAST(pm.meta_value AS UNSIGNED) ELSE 0 END) AS positive,
					SUM(CASE WHEN pm.meta_key = 'negative' THEN CAST(pm.meta_value AS UNSIGNED) ELSE 0 END) AS negative
				FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_type = %s AND pm.meta_key IN ('positive','negative')",
				BDOCS_POST_TYPE
			)
		);
		$report['votes_docs']     = $votes ? (int) $votes->docs : 0;
		$report['votes_positive'] = $votes ? (int) $votes->positive : 0;
		$report['votes_negative'] = $votes ? (int) $votes->negative : 0;
		$report['votes_migrated'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_bdocs_votes_migrated'"
		);

		// Settings.
		$settings              = get_option( 'wedocs_settings' );
		$report['settings']    = is_array( $settings ) ? $settings : null;
		$report['settings_map'] = is_array( $settings ) ? $this->map_settings( $settings ) : array();

		// Shortcodes in content.
		$report['shortcode_posts'] = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ID, post_title, post_type, post_status FROM {$wpdb->posts}
			 WHERE post_status NOT IN ('inherit','auto-draft','trash')
			 AND ( post_content LIKE '%[wedocs]%' OR post_content LIKE '%[wedocs %' )"
		);
		$report['shortcode_elementor'] = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT p.ID, p.post_title, p.post_type, p.post_status FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = '_elementor_data' AND p.post_status NOT IN ('inherit','auto-draft','trash')
			 AND ( pm.meta_value LIKE '%[wedocs]%' OR pm.meta_value LIKE '%[wedocs %' )"
		);
		$report['legacy_blocks'] = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ID, post_title, post_type FROM {$wpdb->posts}
			 WHERE post_status NOT IN ('inherit','auto-draft','trash') AND post_content LIKE '%<!-- wp:wedocs/%'"
		);

		// Theme overrides of weDocs templates (they do not apply to this plugin).
		$report['theme_overrides'] = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			if ( is_dir( $dir . '/wedocs' ) ) {
				$report['theme_overrides'][] = $dir . '/wedocs';
			}
		}

		$report['backups'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ('_bdocs_backup_content','_bdocs_backup_elementor_data')"
		);

		$report['legacy_active'] = bdocs_legacy_active();

		return $report;
	}

	/**
	 * @param array $settings wedocs_settings.
	 */
	private function map_settings( $settings ) {
		$map = array();

		$home = $this->legacy_setting( $settings, 'docs_home' );
		if ( null !== $home ) {
			$map['docs_home'] = absint( $home );
		}

		foreach ( array( 'email', 'helpful', 'comments', 'print' ) as $key ) {
			$val = $this->legacy_setting( $settings, $key );
			if ( null !== $val ) {
				$map[ $key ] = ( 'on' === $val || true === $val || '1' === (string) $val ) ? 'on' : 'off';
			}
		}

		return $map;
	}

	/* ---------------------------------------------------------------------
	 * Steps
	 * ------------------------------------------------------------------ */

	/**
	 * Copy wedocs_settings → bdocs_settings (keeps anything not set by weDocs).
	 *
	 * @param array $log Log lines.
	 */
	public function migrate_settings( &$log ) {
		$settings = get_option( 'wedocs_settings' );
		if ( ! is_array( $settings ) ) {
			$log[] = __( 'Settings: no weDocs settings found, defaults kept.', 'boostify-docs' );
			return;
		}

		$current = wp_parse_args( (array) get_option( 'bdocs_settings', array() ), bdocs_default_settings() );
		$mapped  = $this->map_settings( $settings );
		update_option( 'bdocs_settings', array_merge( $current, $mapped ) );

		/* translators: %s: list of keys */
		$log[] = sprintf( __( 'Settings: imported %s.', 'boostify-docs' ), $mapped ? implode( ', ', array_keys( $mapped ) ) : '-' );
	}

	/**
	 * Copy votes. Adds weDocs counts on top of anything collected by Boostify
	 * Docs while in standby, once per doc (flagged with _bdocs_votes_migrated).
	 *
	 * @param array $log Log lines.
	 */
	public function migrate_votes( &$log ) {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_key, pm.meta_value FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE p.post_type = %s AND pm.meta_key IN ('positive','negative')",
				BDOCS_POST_TYPE
			)
		);

		$per_post = array();
		foreach ( $rows as $row ) {
			$per_post[ (int) $row->post_id ][ $row->meta_key ] = (int) $row->meta_value;
		}

		$done    = 0;
		$skipped = 0;
		foreach ( $per_post as $post_id => $votes ) {
			if ( get_post_meta( $post_id, '_bdocs_votes_migrated', true ) ) {
				$skipped++;
				continue;
			}
			foreach ( array( 'positive', 'negative' ) as $type ) {
				if ( ! empty( $votes[ $type ] ) ) {
					update_post_meta( $post_id, '_bdocs_' . $type, bdocs_get_votes( $post_id, $type ) + (int) $votes[ $type ] );
				}
			}
			update_post_meta( $post_id, '_bdocs_votes_migrated', time() );
			$done++;
		}

		/* translators: 1: number of docs, 2: number skipped */
		$log[] = sprintf( __( 'Votes: copied for %1$d docs (%2$d already done before).', 'boostify-docs' ), $done, $skipped );
	}

	/**
	 * Rewrite [wedocs ...] → [boostify_docs ...] in post content and Elementor
	 * data. Optional: [wedocs] keeps working without it.
	 *
	 * @param array $log Log lines.
	 */
	public function migrate_shortcodes( &$log ) {
		global $wpdb;

		$pattern = '/\[wedocs(?=[\s\]])/';
		$changed = 0;

		$posts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT ID, post_content FROM {$wpdb->posts}
			 WHERE post_status NOT IN ('inherit','auto-draft','trash')
			 AND ( post_content LIKE '%[wedocs]%' OR post_content LIKE '%[wedocs %' )"
		);
		foreach ( $posts as $p ) {
			$new = preg_replace( $pattern, '[boostify_docs', $p->post_content );
			if ( null === $new || $new === $p->post_content ) {
				continue;
			}
			if ( '' === get_post_meta( $p->ID, '_bdocs_backup_content', true ) ) {
				add_post_meta( $p->ID, '_bdocs_backup_content', wp_slash( $p->post_content ), true );
			}
			// Direct update: no new revision and no change of the modified date.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $p->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $p->ID );
			$changed++;
			/* translators: 1: post title, 2: ID */
			$log[] = sprintf( __( 'Shortcode: updated content of "%1$s" (#%2$d).', 'boostify-docs' ), get_the_title( $p->ID ), $p->ID );
		}

		$metas = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = '_elementor_data' AND p.post_status NOT IN ('inherit','auto-draft','trash')
			 AND ( pm.meta_value LIKE '%[wedocs]%' OR pm.meta_value LIKE '%[wedocs %' )"
		);
		foreach ( $metas as $m ) {
			$post_id = (int) $m->post_id;
			$data    = get_post_meta( $post_id, '_elementor_data', true );
			if ( ! is_string( $data ) ) {
				continue;
			}
			$new = preg_replace( $pattern, '[boostify_docs', $data );
			if ( null === $new || $new === $data ) {
				continue;
			}
			if ( '' === get_post_meta( $post_id, '_bdocs_backup_elementor_data', true ) ) {
				add_post_meta( $post_id, '_bdocs_backup_elementor_data', wp_slash( $data ), true );
			}
			update_post_meta( $post_id, '_elementor_data', wp_slash( $new ) );
			delete_post_meta( $post_id, '_elementor_element_cache' );
			$changed++;
			/* translators: 1: post title, 2: ID */
			$log[] = sprintf( __( 'Shortcode: updated Elementor data of "%1$s" (#%2$d).', 'boostify-docs' ), get_the_title( $post_id ), $post_id );
		}

		if ( $changed ) {
			$this->clear_caches();
		}

		/* translators: %d: number of items */
		$log[] = sprintf( __( 'Shortcode: %d item(s) rewritten to [boostify_docs].', 'boostify-docs' ), $changed );
	}

	/**
	 * Restore content/Elementor data from the backups made above.
	 *
	 * @param array $log Log lines.
	 */
	public function rollback_shortcodes( &$log ) {
		global $wpdb;

		$restored = 0;

		$rows = $wpdb->get_results( "SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_key IN ('_bdocs_backup_content','_bdocs_backup_elementor_data')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$post_id = (int) $row->post_id;
			$backup  = get_post_meta( $post_id, $row->meta_key, true );
			if ( ! is_string( $backup ) ) {
				continue;
			}
			if ( '_bdocs_backup_content' === $row->meta_key ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $backup ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_post_cache( $post_id );
			} else {
				update_post_meta( $post_id, '_elementor_data', wp_slash( $backup ) );
				delete_post_meta( $post_id, '_elementor_element_cache' );
			}
			delete_post_meta( $post_id, $row->meta_key );
			$restored++;
		}

		$this->clear_caches();

		/* translators: %d: number of items */
		$log[] = sprintf( __( 'Rollback: %d item(s) restored.', 'boostify-docs' ), $restored );
	}

	private function clear_caches() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		do_action( 'litespeed_purge_all' );
		BDocs_Ajax::flush_index();
	}

	/**
	 * Run the selected steps.
	 *
	 * @param array $steps settings|votes|shortcodes.
	 */
	public function run( $steps ) {
		$log = array();

		if ( in_array( 'settings', $steps, true ) ) {
			$this->migrate_settings( $log );
		}
		if ( in_array( 'votes', $steps, true ) ) {
			$this->migrate_votes( $log );
		}
		if ( in_array( 'shortcodes', $steps, true ) ) {
			$this->migrate_shortcodes( $log );
		}

		BDocs_Ajax::flush_index();
		update_option( 'bdocs_flush_rewrite', 1 );

		update_option(
			self::LOG_OPTION,
			array(
				'time'  => time(),
				'steps' => $steps,
				'log'   => $log,
			),
			false
		);

		return $log;
	}

	/* ---------------------------------------------------------------------
	 * Handlers
	 * ------------------------------------------------------------------ */

	public function handle_migrate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'boostify-docs' ) );
		}
		check_admin_referer( 'bdocs_migrate' );

		$steps = isset( $_POST['steps'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['steps'] ) ) : array();
		$steps = array_values( array_intersect( $steps, array( 'settings', 'votes', 'shortcodes' ) ) );

		$this->run( $steps );

		wp_safe_redirect( admin_url( 'admin.php?page=bdocs-migrate&bdocs_done=1' ) );
		exit;
	}

	public function handle_rollback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'boostify-docs' ) );
		}
		check_admin_referer( 'bdocs_rollback' );

		$log = array();
		$this->rollback_shortcodes( $log );

		$saved        = (array) get_option( self::LOG_OPTION, array() );
		$saved['log'] = array_merge( isset( $saved['log'] ) ? (array) $saved['log'] : array(), $log );
		update_option( self::LOG_OPTION, $saved, false );

		wp_safe_redirect( admin_url( 'admin.php?page=bdocs-migrate&bdocs_rolled_back=1' ) );
		exit;
	}

	public function handle_deactivate_legacy() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'boostify-docs' ) );
		}
		check_admin_referer( 'bdocs_deactivate_legacy' );

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$targets = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( 0 === strpos( $file, 'wedocs/' ) || 0 === strpos( $file, 'wedocs-pro/' ) ) {
				$targets[] = $file;
			}
		}
		if ( $targets ) {
			deactivate_plugins( $targets );
		}
		update_option( 'bdocs_flush_rewrite', 1 );

		wp_safe_redirect( admin_url( 'admin.php?page=bdocs-migrate&bdocs_switched=1' ) );
		exit;
	}

	/**
	 * WP-CLI: wp boostify-docs migrate [--shortcodes]
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public function cli_migrate( $args, $assoc_args ) {
		$steps = array( 'settings', 'votes' );
		if ( ! empty( $assoc_args['shortcodes'] ) ) {
			$steps[] = 'shortcodes';
		}
		foreach ( $this->run( $steps ) as $line ) {
			WP_CLI::log( $line );
		}
		WP_CLI::success( 'Migration finished.' );
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------ */

	public function page() {
		$r    = $this->analyze();
		$last = get_option( self::LOG_OPTION );

		$ok   = '<span class="bdocs-ok">&#10003;</span> ';
		$warn = '<span class="bdocs-warn">!</span> ';
		?>
		<div class="wrap bdocs-wrap bdocs-migrate">
			<h1><?php esc_html_e( 'Migrate from weDocs', 'boostify-docs' ); ?></h1>

			<?php if ( isset( $_GET['bdocs_done'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Migration finished. See the log below.', 'boostify-docs' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['bdocs_rolled_back'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Shortcode changes were rolled back.', 'boostify-docs' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['bdocs_switched'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'weDocs is deactivated. Boostify Docs now serves your documentation — open a doc on the site to check it.', 'boostify-docs' ); ?></p></div>
			<?php endif; ?>

			<div class="card">
				<h2><?php esc_html_e( 'How the switch works', 'boostify-docs' ); ?></h2>
				<p><?php esc_html_e( 'Boostify Docs reads the same "docs" posts, "doc_tag" tags and ordering that weDocs created, so your articles, sections, images and URLs (/docs/…) stay exactly where they are. Only the helpful votes and settings need copying.', 'boostify-docs' ); ?></p>
				<ol class="bdocs-steps">
					<li><?php esc_html_e( 'Back up the database (recommended).', 'boostify-docs' ); ?></li>
					<li><?php esc_html_e( 'Run the migration below (weDocs can still be active).', 'boostify-docs' ); ?></li>
					<li><?php esc_html_e( 'Deactivate weDocs (button below). Do not delete it until you have checked the site.', 'boostify-docs' ); ?></li>
					<li><?php esc_html_e( 'Purge the page cache (LiteSpeed) and check the documentation page and a few articles.', 'boostify-docs' ); ?></li>
				</ol>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'What was found', 'boostify-docs' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<tr>
							<th><?php esc_html_e( 'weDocs plugin', 'boostify-docs' ); ?></th>
							<td>
								<?php
								if ( $r['legacy_active'] ) {
									echo $warn . esc_html__( 'Active — Boostify Docs runs in standby until it is deactivated.', 'boostify-docs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								} else {
									echo $ok . esc_html__( 'Not active — Boostify Docs is serving the docs.', 'boostify-docs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
								?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Docs (shared, no copy needed)', 'boostify-docs' ); ?></th>
							<td>
								<?php
								echo $ok; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								printf(
									/* translators: 1: total, 2: docs, 3: sections, 4: articles */
									esc_html__( '%1$d items: %2$d docs, %3$d sections, %4$d articles', 'boostify-docs' ),
									(int) $r['docs_total'],
									(int) $r['docs_level'][0],
									(int) $r['docs_level'][1],
									(int) $r['docs_level'][2]
								);
								if ( $r['docs_status'] ) {
									$parts = array();
									foreach ( $r['docs_status'] as $st => $n ) {
										$parts[] = $st . ': ' . (int) $n;
									}
									echo ' <span class="description">(' . esc_html( implode( ', ', $parts ) ) . ')</span>';
								}
								?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Tags (shared, no copy needed)', 'boostify-docs' ); ?></th>
							<td><?php echo $ok . (int) $r['tags']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Helpful votes', 'boostify-docs' ); ?></th>
							<td>
								<?php
								printf(
									/* translators: 1: docs, 2: yes, 3: no, 4: migrated */
									esc_html__( '%1$d docs have votes (%2$d yes / %3$d no). Already copied: %4$d docs.', 'boostify-docs' ),
									(int) $r['votes_docs'],
									(int) $r['votes_positive'],
									(int) $r['votes_negative'],
									(int) $r['votes_migrated']
								);
								?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Settings', 'boostify-docs' ); ?></th>
							<td>
								<?php if ( $r['settings'] ) : ?>
									<?php
									$pairs = array();
									foreach ( $r['settings_map'] as $k => $v ) {
										if ( 'docs_home' === $k ) {
											$v = $v ? get_the_title( $v ) . ' (#' . $v . ')' : '-';
										}
										$pairs[] = $k . ' = ' . $v;
									}
									echo esc_html( $pairs ? implode( ' · ', $pairs ) : __( 'found, nothing to map', 'boostify-docs' ) );
									?>
								<?php else : ?>
									<?php esc_html_e( 'Not found (defaults will be used).', 'boostify-docs' ); ?>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( '[wedocs] shortcode used in', 'boostify-docs' ); ?></th>
							<td>
								<?php
								$uses = array_merge( (array) $r['shortcode_posts'], (array) $r['shortcode_elementor'] );
								if ( $uses ) {
									$links = array();
									foreach ( $uses as $u ) {
										$links[] = '<a href="' . esc_url( (string) get_permalink( $u->ID ) ) . '" target="_blank">' . esc_html( $u->post_title ? $u->post_title : '#' . $u->ID ) . '</a> <span class="description">(' . esc_html( $u->post_type ) . ')</span>';
									}
									echo $ok . implode( ', ', array_unique( $links ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo '<br><span class="description">' . esc_html__( 'Keeps working as-is: Boostify Docs answers to [wedocs] too.', 'boostify-docs' ) . '</span>';
								} else {
									esc_html_e( 'None.', 'boostify-docs' );
								}
								?>
							</td>
						</tr>
						<?php if ( $r['legacy_blocks'] ) : ?>
							<tr>
								<th><?php esc_html_e( 'weDocs Gutenberg blocks', 'boostify-docs' ); ?></th>
								<td>
									<?php
									echo $warn . esc_html__( 'These blocks will not render without weDocs. Replace them manually:', 'boostify-docs' ) . '<br>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									foreach ( $r['legacy_blocks'] as $b ) {
										echo '<a href="' . esc_url( (string) get_edit_post_link( $b->ID ) ) . '">' . esc_html( $b->post_title ? $b->post_title : '#' . $b->ID ) . '</a> ';
									}
									?>
								</td>
							</tr>
						<?php endif; ?>
						<?php if ( $r['theme_overrides'] ) : ?>
							<tr>
								<th><?php esc_html_e( 'Theme template overrides', 'boostify-docs' ); ?></th>
								<td>
									<?php
									echo $warn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									printf(
										/* translators: %s: folder */
										esc_html__( 'Your theme has a weDocs template folder (%s). Those files are not used by Boostify Docs; copy the changes into {theme}/boostify-docs/ if you need them.', 'boostify-docs' ),
										'<code>' . esc_html( implode( ', ', $r['theme_overrides'] ) ) . '</code>'
									);
									?>
								</td>
							</tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div class="card">
				<h2><?php esc_html_e( 'Run migration', 'boostify-docs' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bdocs-migrate-form">
					<input type="hidden" name="action" value="bdocs_migrate">
					<?php wp_nonce_field( 'bdocs_migrate' ); ?>
					<p><label><input type="checkbox" name="steps[]" value="settings" checked> <?php esc_html_e( 'Import weDocs settings (docs home page, contact e-mail, feature switches)', 'boostify-docs' ); ?></label></p>
					<p><label><input type="checkbox" name="steps[]" value="votes" checked> <?php esc_html_e( 'Copy helpful votes (safe to run again; each doc is copied once)', 'boostify-docs' ); ?></label></p>
					<p>
						<label><input type="checkbox" name="steps[]" value="shortcodes"> <?php esc_html_e( 'Also rewrite [wedocs] to [boostify_docs] in pages and Elementor (optional, a backup is kept)', 'boostify-docs' ); ?></label>
					</p>
					<?php submit_button( __( 'Run migration', 'boostify-docs' ), 'primary', 'submit', false ); ?>
				</form>

				<?php if ( $r['backups'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bdocs-migrate-form" style="margin-top:12px" data-confirm="<?php esc_attr_e( 'Restore the original [wedocs] content from the backup?', 'boostify-docs' ); ?>">
						<input type="hidden" name="action" value="bdocs_rollback">
						<?php wp_nonce_field( 'bdocs_rollback' ); ?>
						<?php submit_button( __( 'Roll back shortcode changes', 'boostify-docs' ), 'secondary', 'submit', false ); ?>
						<span class="description">
							<?php
							/* translators: %d: number of backups */
							printf( esc_html__( '%d backup(s) stored.', 'boostify-docs' ), (int) $r['backups'] );
							?>
						</span>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( $r['legacy_active'] && current_user_can( 'activate_plugins' ) ) : ?>
				<div class="card">
					<h2><?php esc_html_e( 'Switch over', 'boostify-docs' ); ?></h2>
					<p><?php esc_html_e( 'After the migration, deactivate weDocs so Boostify Docs takes over the front end. You can re-activate weDocs at any time to go back.', 'boostify-docs' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bdocs-migrate-form" data-confirm="<?php esc_attr_e( 'Deactivate weDocs now?', 'boostify-docs' ); ?>">
						<input type="hidden" name="action" value="bdocs_deactivate_legacy">
						<?php wp_nonce_field( 'bdocs_deactivate_legacy' ); ?>
						<?php submit_button( __( 'Deactivate weDocs', 'boostify-docs' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>
			<?php endif; ?>

			<?php if ( is_array( $last ) && ! empty( $last['log'] ) ) : ?>
				<div class="card">
					<h2>
						<?php
						/* translators: %s: date */
						printf( esc_html__( 'Last run: %s', 'boostify-docs' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ) ) );
						?>
					</h2>
					<div class="bdocs-log">
						<?php foreach ( (array) $last['log'] as $line ) : ?>
							<div><?php echo esc_html( $line ); ?></div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
