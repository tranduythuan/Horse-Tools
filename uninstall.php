<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('horsetools_settings');
delete_option('horsetools_code_settings');
delete_option('horsetools_extend_settings');
delete_option('horsetools_fontset_settings');
delete_option('horsetools_redirects_settings');
delete_option('horsetools_gindex_settings');
delete_option('horsetools_toc_settings');
delete_option('horsetools_ads_settings');
delete_option('horsetools_notify_settings');
delete_option('horsetools_shortcode_settings');
delete_option('horsetools_search_settings');
delete_option('horsetools_debug_settings');
delete_option('horsetools_font_settings');
delete_option('horsetools_clean_settings');
// Internal bookkeeping, not user settings.
delete_option('horsetools_debug_applied');
delete_option('horsetools_adstxt_flushed');
delete_option('horsetools_clean_cron_last');
delete_option('horsetools_config_backup');
delete_option('horsetools_404_db');
delete_option('horsetools_slug_redirects');
delete_option('horsetools_gfont_local');
delete_option('horsetools_gfont_ver');
delete_option('horsetools_gfont_seen');
delete_option('horsetools_snippets');
delete_option('horsetools_snippets_legacy');
delete_option('horsetools_snip_index');
delete_option('horsetools_snip_migrated');
delete_option('horsetools_sc_disabled');
delete_option('horsetools_services');
delete_option('horsetools_search_index');
delete_option('horsetools_tables');
delete_option('horsetools_heartbeat');
delete_option('horsetools_contact_baseline');
delete_option('horsetools_contact_baseline_content');
delete_option('horsetools_contact_content');
delete_option('horsetools_contact_scan');
delete_option('horsetools_link_hosts');
delete_option('horsetools_link_approved');
delete_option('horsetools_link_full');
delete_option('horsetools_link_guard');
delete_option('horsetools_content_scan');
delete_option('horsetools_lla_index');
delete_option('horsetools_mail_proof');
delete_option('horsetools_php_guard');
delete_option('horsetools_php_crashed');
delete_option('horsetools_php_log');

// Snippets are one record each, with their tags in their own taxonomy. None of
// that is registered during an uninstall — the plugin's files are not loaded —
// so wp_delete_post() and wp_delete_term() would refuse to act on a post type
// and a taxonomy WordPress does not currently know about. These go out by hand.
global $wpdb;
$horsetools_snip_ids = $wpdb->get_col(
	$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'ht_snippet' )
);
foreach ( (array) $horsetools_snip_ids as $horsetools_snip_id ) {
	$horsetools_snip_id = (int) $horsetools_snip_id;
	$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $horsetools_snip_id ) );
	$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $horsetools_snip_id ) );
	$wpdb->delete( $wpdb->posts, array( 'ID' => $horsetools_snip_id ) );
}
// The tag terms themselves, which nothing points at any more.
$horsetools_snip_tt = $wpdb->get_results(
	$wpdb->prepare( "SELECT term_id, term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'ht_snippet_tag' )
);
foreach ( (array) $horsetools_snip_tt as $horsetools_snip_row ) {
	$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $horsetools_snip_row->term_taxonomy_id ) );
	$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $horsetools_snip_row->term_taxonomy_id ) );
	$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $horsetools_snip_row->term_id ) );
}

// Drop the scheduled cleanup and sync events too, in case the plugin is removed
// without being deactivated first.
wp_clear_scheduled_hook('horsetools_scheduled_clean');
wp_clear_scheduled_hook('horsetools_tables_sync');
wp_clear_scheduled_hook('horsetools_heartbeat_cron');

// Drop the 404 log table.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}horsetools_404" );

// Remove cached FAQ schema and TOC metadata.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s)",
		'_ht_faq_ld',
		'_ht_faq_stamp',
		'toc_status'
	)
);

// Remove usermeta written by custom avatar and 2FA modules.
$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'horsetoolspic' ) );
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_horsetools_2fa_' ) . '%'
	)
);

// Remove site and DB transients created by plugin modules.
delete_site_transient( 'horsetools_github_release' );
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_horsetools_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_horsetools_' ) . '%',
		$wpdb->esc_like( '_transient_ht_dns_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ht_dns_' ) . '%'
	)
);

// Remove uploaded Google Fonts, custom fonts, and search index JSON.
$horsetools_up = wp_upload_dir();
if ( ! empty( $horsetools_up['basedir'] ) ) {
	$horsetools_up_base = rtrim( $horsetools_up['basedir'], '/\\' );
	foreach ( array( 'horsetools-gfonts', 'horsetools-fonts' ) as $horsetools_up_sub ) {
		$horsetools_gdir = $horsetools_up_base . '/' . $horsetools_up_sub;
		if ( is_dir( $horsetools_gdir ) ) {
			foreach ( (array) glob( $horsetools_gdir . '/*' ) as $horsetools_gfile ) {
				if ( is_file( $horsetools_gfile ) ) {
					@unlink( $horsetools_gfile );
				}
			}
			if ( file_exists( $horsetools_gdir . '/.htaccess' ) ) {
				@unlink( $horsetools_gdir . '/.htaccess' );
			}
			@rmdir( $horsetools_gdir );
		}
	}
	$horsetools_jsondir = $horsetools_up_base . '/json';
	if ( file_exists( $horsetools_jsondir . '/data-search.json' ) ) {
		@unlink( $horsetools_jsondir . '/data-search.json' );
	}
	if ( is_dir( $horsetools_jsondir ) ) {
		$horsetools_json_entries = @scandir( $horsetools_jsondir );
		if ( is_array( $horsetools_json_entries ) ) {
			$horsetools_remaining = array_values( array_diff( $horsetools_json_entries, array( '.', '..' ) ) );
			if ( empty( $horsetools_remaining ) ) {
				@rmdir( $horsetools_jsondir );
			} elseif ( array( 'index.php' ) === $horsetools_remaining ) {
				@unlink( $horsetools_jsondir . '/index.php' );
				@rmdir( $horsetools_jsondir );
			}
		}
	}
}

// NOTE: the debug feature writes WP_DEBUG / WP_DEBUG_LOG / WP_DEBUG_DISPLAY
// into wp-config.php. Those constants are deliberately NOT touched here —
// editing wp-config.php from an uninstall routine is riskier than leaving it.
// If you enabled WP_DEBUG_DISPLAY, turn it off in wp-config.php by hand after
// uninstalling, or the site keeps printing PHP warnings to visitors.
//
// Versions up to 1.3.12 also left a copy of wp-config.php beside itself, named
// wp-config.php.horsetools.bak. Updating to 1.3.13 deletes it; if one is still
// on the server, delete it — a web server hands that file over as plain text,
// database password and salts included.
delete_option('horsetools_debug_log_name');
delete_option('horsetools_housekeeping');
// Which web server was in front of PHP, remembered so cron could answer the
// question too. See inc/server.php.
delete_option('horsetools_server_software');

// The debug log and integrity anchor folders. glob() does not return dot-files,
// so .htaccess has to be named: without it the unlink loop leaves one file
// behind, the rmdir fails, and uninstalling leaves the folder on the server.
foreach ( array( 'horsetools-logs', 'horsetools-anchor' ) as $horsetools_content_sub ) {
	$horsetools_content_dir = WP_CONTENT_DIR . '/' . $horsetools_content_sub;
	if ( is_dir( $horsetools_content_dir ) ) {
		foreach ( (array) glob( $horsetools_content_dir . '/*' ) as $horsetools_cfile ) {
			if ( is_file( $horsetools_cfile ) ) {
				@unlink( $horsetools_cfile );
			}
		}
		@unlink( $horsetools_content_dir . '/.htaccess' );
		@rmdir( $horsetools_content_dir );
	}
}
foreach ( array( ABSPATH, trailingslashit( dirname( ABSPATH ) ) ) as $horsetools_dir ) {
	if ( file_exists( $horsetools_dir . 'wp-config.php.horsetools.bak' ) ) {
		@unlink( $horsetools_dir . 'wp-config.php.horsetools.bak' );
	}
}
