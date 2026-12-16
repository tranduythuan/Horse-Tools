<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_redirects_options;
# redirect 301 all
/**
 * Should this request be exempt from the site-wide redirect / maintenance mode?
 *
 * The old test compared $_SERVER['REQUEST_URI'] with !== against '/wp-admin/'
 * and '/wp-login.php', so any query string ('/wp-admin/?x=1') or trailing
 * segment defeated the exemption and locked the administrator out of their own
 * site while maintenance mode was on.
 */
/**
 * Carry the incoming query string across a redirect.
 *
 * A visitor arriving from an ad lands on /old-page/?gclid=… . Redirecting to
 * the bare new address drops that, so Analytics files the session under
 * organic or direct and Google Ads never learns the click converted — the
 * campaign looks worse than it is. Nothing errors and the visitor reaches the
 * right page, which is why it goes unnoticed.
 *
 * Parameters already on the target win: a redirect that deliberately sets one
 * means it.
 *
 * @param string $to Redirect target.
 * @return string
 */
function horsetools_redirect_keep_query( $to ) {
	$incoming = (string) ( $_SERVER['QUERY_STRING'] ?? '' );
	if ( '' === $incoming || '' === (string) $to ) {
		return $to;
	}
	parse_str( $incoming, $args );
	if ( ! $args ) {
		return $to;
	}
	$existing = array();
	$q = wp_parse_url( $to, PHP_URL_QUERY );
	if ( $q ) {
		parse_str( $q, $existing );
	}
	foreach ( array_keys( $existing ) as $k ) {
		unset( $args[ $k ] );
	}
	return $args ? add_query_arg( $args, $to ) : $to;
}

function horsetools_redirect_is_exempt() {
	global $horsetools_options;

	if ( current_user_can('manage_options') ) {
		return true;
	}
	if ( is_admin() || ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) ) {
		return true;
	}
	if ( wp_doing_ajax() || wp_doing_cron() || ( defined('WP_CLI') && WP_CLI ) ) {
		return true;
	}

	$uri = isset($_SERVER['REQUEST_URI']) ? rawurldecode( (string) $_SERVER['REQUEST_URI'] ) : '';
	if ( strpos( $uri, '/wp-login.php' ) !== false || strpos( $uri, '/wp-admin' ) !== false ) {
		return true;
	}
	$linklogin = (!empty($horsetools_options['custom-chan11']) && is_scalar($horsetools_options['custom-chan11'])) ? '/' . (string) $horsetools_options['custom-chan11'] : '';
	if ( '' !== $linklogin && strpos( $uri, $linklogin ) !== false ) {
		return true;
	}
	return false;
}

function horsetools_redirect_to_301() {
    global $horsetools_redirects_options, $horsetools_options;
	// 301 full site
	if (isset($horsetools_redirects_options['redi11']) && !empty($horsetools_redirects_options['redi12']) && is_scalar($horsetools_redirects_options['redi12']) && '' !== trim((string) $horsetools_redirects_options['redi12']) && ! horsetools_redirect_is_exempt()){
		$linkout = (string) $horsetools_redirects_options['redi12'];
		if ( ob_get_level() > 0 ) {
			ob_clean();
		}
		nocache_headers();
		// wp_redirect() applies wp_sanitize_redirect() and the wp_redirect
		// filters; a raw header("Location: …") applies neither.
		wp_redirect( $linkout, 301 );
		exit();
	}
	// 301 link line
	if (isset($horsetools_redirects_options['redi1']) && !isset($horsetools_redirects_options['redi11'])){
		if ( ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && (is_array($horsetools_redirects_options) || is_object($horsetools_redirects_options)) ) {
			$redirects = array();
			foreach ($horsetools_redirects_options as $key => $value) {
				if (preg_match('/^rechan1(\d+)$/', (string) $key, $matches)) {
					if ( ! is_scalar( $value ) ) {
						continue;
					}
					$n   = $matches[1];
					$src = trim((string) $value);
					if ('' === $src) {
						continue;
					}
					$dst = (isset($horsetools_redirects_options['rechan2' . $n]) && is_scalar($horsetools_redirects_options['rechan2' . $n])) ? (string) $horsetools_redirects_options['rechan2' . $n] : '';
					$redirects[$src] = $dst;
				}
			}
			if (!empty($redirects) && isset($_SERVER['REQUEST_URI'])) {
				$req_raw  = rawurldecode((string) wp_unslash($_SERVER['REQUEST_URI']));
				$req_path = wp_parse_url($req_raw, PHP_URL_PATH);
				$req_path = is_string($req_path) ? rtrim($req_path, '/') : '';
				foreach ($redirects as $uri => $new_location) {
					$uri_path = wp_parse_url((string) $uri, PHP_URL_PATH);
					if ( ! is_string( $uri_path ) || '' === $uri_path ) {
						continue;
					}
					$uri_trimmed = rtrim($uri_path, '/');
					if ('' !== $uri_trimmed && '/' !== $uri_trimmed[0]) {
						$uri_trimmed = '/' . $uri_trimmed;
					}
					if ($req_path === $uri_trimmed) {
						if ( ob_get_level() > 0 ) {
							ob_clean();
						}
						nocache_headers();
						wp_redirect( empty($new_location) ? home_url() : $new_location, 301 );
						exit();
					}
				}
			}
		}
	}
	// code chuyen den 503 khi bao tri
	if (isset($horsetools_redirects_options['redi3'])){
		if ( ! horsetools_redirect_is_exempt() ) {
			if ( ob_get_level() > 0 ) {
				ob_clean();
			}
			if ( function_exists( 'status_header' ) ) {
				status_header( 503 );
			}
			header("Cache-Control: no-cache, no-store, must-revalidate");
			header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");
			header("HTTP/1.1 503 Service Temporarily Unavailable");
			header("Status: 503 Service Temporarily Unavailable");
			header("Retry-After: 3600"); 
			include(HORSETOOLS_DIR . 'page/503.php');
			exit();
		}
	}
}
add_action('init', 'horsetools_redirect_to_301');
// chuyển link 404 về trang chủ
if (isset($horsetools_redirects_options['redi2'])){
function horsetools_redirect_404_to_home() {
	global $horsetools_redirects_options;
	// ltrim the stored value before prefixing the slash: a value of "/evil.com"
	// would otherwise build "//evil.com", a protocol-relative absolute URL that
	// wp_redirect() honours. wp_safe_redirect() then confines the destination
	// to this host regardless.
	$target = (!empty($horsetools_redirects_options['redi21']) && is_scalar($horsetools_redirects_options['redi21']))
		? '/' . ltrim( (string) $horsetools_redirects_options['redi21'], '/' )
		: home_url();
    if (is_404()) {
        wp_safe_redirect( horsetools_redirect_keep_query( $target ) );
        exit();
    }
}
add_action('template_redirect', 'horsetools_redirect_404_to_home', 20);
}

/* =========================================================================
 * Automatic 301 on permalink change
 *
 * WordPress core already handles the simplest case: change a published post's
 * slug and wp_old_slug_redirect() 301s the old leaf URL to the new one, via
 * the _wp_old_slug meta. It does NOT handle a changed parent/ancestor (the
 * whole path moves), a changed category/tag base, or a permalink-structure
 * change — and its history is per-post meta, not a manageable list.
 *
 * This records the full old->new path whenever a *published* post's permalink
 * actually changes, and applies it only as a fallback on template_redirect when
 * the request is already a 404 — i.e. only where core did not already fix it.
 * Core runs at priority 10; this runs at 11 gated on is_404(), so the two never
 * both fire. Opt-in via redi-autoslug.
 * ====================================================================== */

if ( isset( $horsetools_redirects_options['redi-autoslug'] ) ) {

	function horsetools_path_of( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$path = is_string( $path ) ? rtrim( $path, '/' ) : '';
		return '' === $path ? '/' : $path;
	}

	// Capture the current (old) permalink before the row is written.
	function horsetools_autoslug_before( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== get_post_status( $post_id ) || ! get_option( 'permalink_structure' ) ) {
			return;
		}
		$GLOBALS['horsetools_autoslug_old'][ $post_id ] = horsetools_path_of( get_permalink( $post_id ) );
	}
	add_action( 'pre_post_update', 'horsetools_autoslug_before', 10, 1 );

	// After the update, if the published permalink changed, record old -> new.
	function horsetools_autoslug_after( $post_id, $after, $before ) {
		if ( empty( $GLOBALS['horsetools_autoslug_old'][ $post_id ] ) ) {
			return;
		}
		$old = $GLOBALS['horsetools_autoslug_old'][ $post_id ];
		unset( $GLOBALS['horsetools_autoslug_old'][ $post_id ] );

		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status ) {
			return;
		}
		$new = horsetools_path_of( get_permalink( $post_id ) );
		if ( '' === $old || '/' === $old || $old === $new ) {
			return;
		}

		$map = get_option( 'horsetools_slug_redirects', array() );
		if ( ! is_array( $map ) ) {
			$map = array();
		}
		// Repoint any existing rule that pointed at the old path (fix chains).
		foreach ( $map as $k => $e ) {
			if ( is_array( $e ) && isset( $e['to'] ) && $e['to'] === $old ) {
				$map[ $k ]['to'] = $new;
			}
		}
		// The new path is live, so drop any rule that redirected away from it.
		unset( $map[ md5( $new ) ] );
		$map[ md5( $old ) ] = array( 'from' => $old, 'to' => $new, 't' => time() );

		// Keep only the 500 most recent.
		if ( count( $map ) > 500 ) {
			uasort( $map, function ( $a, $b ) {
				$ta = ( is_array( $a ) && isset( $a['t'] ) && is_scalar( $a['t'] ) ) ? (int) $a['t'] : 0;
				$tb = ( is_array( $b ) && isset( $b['t'] ) && is_scalar( $b['t'] ) ) ? (int) $b['t'] : 0;
				return $ta <=> $tb;
			} );
			$map = array_slice( $map, -500, null, true );
		}
		update_option( 'horsetools_slug_redirects', $map, false );
	}
	add_action( 'post_updated', 'horsetools_autoslug_after', 10, 3 );

	// Fallback redirect, only on a 404 core did not already resolve.
	function horsetools_autoslug_redirect() {
		if ( ! is_404() ) {
			return;
		}
		$map = get_option( 'horsetools_slug_redirects', array() );
		if ( ! is_array( $map ) || empty( $map ) ) {
			return;
		}
		$path = horsetools_path_of( rawurldecode( (string) ( $_SERVER['REQUEST_URI'] ?? '' ) ) );
		if ( isset( $map[ md5( $path ) ]['to'] ) && is_scalar( $map[ md5( $path ) ]['to'] ) && '' !== (string) $map[ md5( $path ) ]['to'] ) {
			$to = (string) $map[ md5( $path ) ]['to'];
			// A stored target is a local path or a permalink on this site.
			wp_safe_redirect( horsetools_redirect_keep_query( $to ), 301 );
			exit;
		}
	}
	add_action( 'template_redirect', 'horsetools_autoslug_redirect', 11 );
}

/**
 * The stored automatic redirects, newest first, for the admin list.
 *
 * @return array
 */
function horsetools_autoslug_list() {
	$map = get_option( 'horsetools_slug_redirects', array() );
	if ( ! is_array( $map ) ) {
		return array();
	}
	$clean = array();
	foreach ( $map as $k => $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		$clean[ $k ] = array(
			'from' => ( isset( $e['from'] ) && is_scalar( $e['from'] ) ) ? (string) $e['from'] : '',
			'to'   => ( isset( $e['to'] ) && is_scalar( $e['to'] ) ) ? (string) $e['to'] : '',
			't'    => ( isset( $e['t'] ) && is_scalar( $e['t'] ) ) ? (int) $e['t'] : 0,
		);
	}
	uasort( $clean, function ( $a, $b ) {
		return $b['t'] <=> $a['t'];
	} );
	return $clean;
}

/**
 * Delete one automatic redirect (by hash key) or clear them all. Registered
 * unconditionally so the list stays manageable even after the feature is off.
 */
function horsetools_autoslug_action_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'forbidden', 403 );
	}
	if ( ! check_ajax_referer( 'horsetools_autoslug_action', 'security', false ) ) {
		wp_send_json_error( 'Invalid security token.', 403 );
	}
	$do  = ( isset( $_POST['do'] ) && is_string( $_POST['do'] ) ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$key = ( isset( $_POST['key'] ) && is_string( $_POST['key'] ) ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';

	if ( 'clear' === $do ) {
		delete_option( 'horsetools_slug_redirects' );
		wp_send_json_success();
	}
	if ( 'delete' === $do && '' !== $key ) {
		$map = get_option( 'horsetools_slug_redirects', array() );
		if ( is_array( $map ) && isset( $map[ $key ] ) ) {
			unset( $map[ $key ] );
			update_option( 'horsetools_slug_redirects', $map, false );
		}
		wp_send_json_success();
	}
	wp_send_json_error( 'bad action', 400 );
}
add_action( 'wp_ajax_horsetools_autoslug_action', 'horsetools_autoslug_action_ajax' );

/* =========================================================================
 * 404 log
 *
 * Feeds the redirect manager: instead of typing redirect rules blind, the
 * admin sees which dead URLs are actually being hit and turns the busy ones
 * into redirects. Off by default; records only anonymous GET page requests,
 * deduplicated by URL, capped so a scanner cannot fill the table.
 * ====================================================================== */

/**
 * @return string Fully-qualified log table name.
 */
function horsetools_404_table() {
	global $wpdb;
	return $wpdb->prefix . 'horsetools_404';
}

/**
 * Create the table once, via dbDelta. Guarded by a stored schema version so it
 * is a no-op on every admin load after the first.
 */
function horsetools_404_install() {
	if ( '1' === get_option( 'horsetools_404_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = horsetools_404_table();
	$charset = $wpdb->get_charset_collate();
	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		url_hash char(32) NOT NULL,
		url varchar(255) NOT NULL,
		referrer varchar(255) NOT NULL DEFAULT '',
		hits bigint(20) unsigned NOT NULL DEFAULT 1,
		last_seen datetime NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'new',
		PRIMARY KEY  (id),
		UNIQUE KEY url_hash (url_hash),
		KEY status (status),
		KEY hits (hits)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'horsetools_404_db', '1', false );
}
add_action( 'admin_init', 'horsetools_404_install' );

/**
 * Is 404 logging switched on?
 */
function horsetools_404_logging_on() {
	global $horsetools_redirects_options;
	return ! empty( $horsetools_redirects_options['redi-404log'] );
}

/**
 * Record a 404, if it is the kind worth recording.
 *
 * Deliberately narrow: anonymous GET requests for real pages only. Logged-in
 * users, POSTs, obvious crawlers, and asset-looking paths (.css/.js/images/
 * fonts) are skipped so the log stays about content URLs a redirect could fix.
 */
function horsetools_404_record() {
	if ( ! is_404() || ! horsetools_404_logging_on() ) {
		return;
	}
	if ( '1' !== get_option( 'horsetools_404_db' ) ) {
		return; // table not created yet — next admin load builds it
	}
	if ( is_user_logged_in() ) {
		return;
	}
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
		return;
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|bing|google|yandex|baidu|facebookexternalhit|preview|monitor|curl|wget/i', $ua ) ) {
		return;
	}

	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$path = wp_parse_url( $uri, PHP_URL_PATH );
	if ( ! is_string( $path ) || '' === $path ) {
		return;
	}
	if ( preg_match( '/\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|map|bmp|mp4|webm|pdf)$/i', $path ) ) {
		return;
	}
	$path = substr( $path, 0, 255 );
	$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';

	global $wpdb;
	$table = horsetools_404_table();
	$hash  = md5( $path );

	$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name
	if ( $id ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_seen = %s WHERE id = %d", current_time( 'mysql' ), $id ) ); // phpcs:ignore WordPress.DB
		return;
	}

	// Hard cap on distinct URLs: bump existing rows forever, but stop inserting
	// new ones once the table is large, so a URL-fuzzing scanner cannot grow it
	// without bound.
	$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
	if ( $rows >= 2000 ) {
		return;
	}
	$wpdb->insert(
		$table,
		array(
			'url_hash'  => $hash,
			'url'       => $path,
			'referrer'  => $ref,
			'hits'      => 1,
			'last_seen' => current_time( 'mysql' ),
			'status'    => 'new',
		),
		array( '%s', '%s', '%s', '%d', '%s', '%s' )
	);
}
add_action( 'template_redirect', 'horsetools_404_record', 1 );

/**
 * The most-hit unresolved 404s, for the admin table.
 *
 * @param int $limit
 * @return array
 */
function horsetools_404_recent( $limit = 100 ) {
	if ( '1' !== get_option( 'horsetools_404_db' ) ) {
		return array();
	}
	global $wpdb;
	$table = horsetools_404_table();
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'new' ORDER BY hits DESC, last_seen DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB
}

/**
 * Ignore / mark-redirected / delete / clear, from the log table.
 */
function horsetools_404_action_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'forbidden', 403 );
	}
	if ( ! check_ajax_referer( 'horsetools_404_action', 'security', false ) ) {
		wp_send_json_error( 'Invalid security token.', 403 );
	}
	global $wpdb;
	$table = horsetools_404_table();
	$do    = ( isset( $_POST['do'] ) && is_string( $_POST['do'] ) ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$id    = ( isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ) ? absint( $_POST['id'] ) : 0;

	if ( in_array( $do, array( 'ignore', 'redirected', 'delete' ), true ) && $id <= 0 ) {
		wp_send_json_error( 'bad id', 400 );
	}

	switch ( $do ) {
		case 'ignore':
			$wpdb->update( $table, array( 'status' => 'ignored' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
			break;
		case 'redirected':
			$wpdb->update( $table, array( 'status' => 'redirected' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
			break;
		case 'delete':
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
			break;
		case 'clear':
			$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB
			break;
		default:
			wp_send_json_error( 'bad action', 400 );
	}
	wp_send_json_success();
}
add_action( 'wp_ajax_horsetools_404_log_action', 'horsetools_404_action_ajax' );







