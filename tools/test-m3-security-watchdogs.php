<?php
/**
 * Comprehensive unit/regression suite for Milestone 3 (Security, 2FA, Google Auth/reCAPTCHA & Watchdogs).
 *
 * Usage: php tools/test-m3-security-watchdogs.php
 */

$ht_tmp_root = sys_get_temp_dir() . '/ht-m3-test-' . bin2hex( random_bytes( 4 ) ) . '/';
mkdir( $ht_tmp_root . 'wp-content/uploads', 0777, true );
register_shutdown_function(
	function () use ( $ht_tmp_root ) {
		if ( ! is_dir( $ht_tmp_root ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $ht_tmp_root, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $item ) {
			$item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
		}
		@rmdir( $ht_tmp_root );
	}
);

define( 'ABSPATH', $ht_tmp_root );
define( 'HORSETOOLS_DIR', dirname( __DIR__ ) . '/' );
define( 'HORSETOOLS_URL', 'https://example.test/wp-content/plugins/horse-tools/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'COOKIEPATH', '/' );
define( 'COOKIE_DOMAIN', '' );
if ( ! defined( 'ENT_QUOTES' ) ) {
	define( 'ENT_QUOTES', 3 );
}

define( 'WP_CONTENT_DIR', $ht_tmp_root . 'wp-content' );

/* -------------------------------------------------------------------------
 * Minimal WordPress & Google API shims
 * ---------------------------------------------------------------------- */

$GLOBALS['ht_opts']        = array( 'admin_email' => 'admin@example.test', 'date_format' => 'Y-m-d', 'users_can_register' => 1 );
$GLOBALS['ht_trans']       = array();
$GLOBALS['ht_meta']        = array();
$GLOBALS['ht_actions']     = array();
$GLOBALS['ht_filters']     = array();
$GLOBALS['ht_cookies']     = array();
$GLOBALS['ht_mails']       = array();
$GLOBALS['ht_redirects']   = array();
$GLOBALS['ht_redirect_throws'] = false;
$GLOBALS['ht_scheduled']   = array();
$GLOBALS['ht_cleared']     = array();
$GLOBALS['ht_users']       = array();
$GLOBALS['ht_usernames']   = array();
$GLOBALS['ht_is_admin']    = false;
$GLOBALS['ht_cap']         = true;
$GLOBALS['ht_logged_in']   = true;
$GLOBALS['ht_uid']         = 1;
$GLOBALS['ht_nonce_ok']    = true;
$GLOBALS['ht_nonce_calls'] = array();
$GLOBALS['ht_remote_get']  = null;
$GLOBALS['ht_remote_post'] = null;
$GLOBALS['ht_get_users_calls'] = 0;
$GLOBALS['ht_on_screen']   = true;
$GLOBALS['ht_now']         = 1780000000;
$GLOBALS['ht_clock']       = '2026-08-07 10:00:00';

class WP_Error {
	public $code;
	public $msg;
	public function __construct( $code = '', $msg = '' ) {
		$this->code = $code;
		$this->msg  = $msg;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->msg; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }

class WP_User {
	public $ID = 0;
	public $user_login = '';
	public $user_email = '';
	public $user_pass  = 'hash';
	public function __construct( $id = 1, $login = 'user', $email = 'u@example.test' ) {
		$this->ID         = $id;
		$this->user_login = $login;
		$this->user_email = $email;
	}
}

class HT_Exit_Exception extends Exception {}
class HT_Json_Exception extends Exception {
	public $success;
	public $data;
	public $status;
	public function __construct( $success, $data, $status ) {
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}

function __( $s, $d = '' ) { return $s; }
function _e( $s, $d = '' ) { echo $s; }
function _n( $a, $b, $n, $d = '' ) { return 1 === (int) $n ? $a : $b; }
function esc_html__( $s, $d = '' ) { return $s; }
function esc_html_e( $s, $d = '' ) { echo htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $s, $d = '' ) { return $s; }
function esc_attr_e( $s, $d = '' ) { echo htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_js( $s ) { return addslashes( (string) $s ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_unslash( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ); }
function sanitize_email( $s ) { return filter_var( trim( (string) $s ), FILTER_SANITIZE_EMAIL ); }
function sanitize_user( $s, $strict = false ) { return preg_replace( $strict ? '/[^a-z0-9_.\-@]/i' : '/[^a-z0-9_.\-@ ]/i', '', (string) $s ); }
function is_email( $e ) { return (bool) filter_var( (string) $e, FILTER_VALIDATE_EMAIL ); }
function checked( $a, $b = true, $e = true ) { $r = ( (string) $a === (string) $b ) ? 'checked="checked"' : ''; if ( $e ) { echo $r; } return $r; }
function selected( $a, $b = true, $e = true ) { $r = ( (string) $a === (string) $b ) ? 'selected="selected"' : ''; if ( $e ) { echo $r; } return $r; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) ); }
function wp_specialchars_decode( $s, $q = null ) { return htmlspecialchars_decode( (string) $s, ENT_QUOTES ); }
function number_format_i18n( $n ) { return (string) $n; }
function translate_user_role( $r ) { return $r; }
function get_editable_roles() { return array( 'subscriber' => array( 'name' => 'Subscriber' ), 'contributor' => array( 'name' => 'Contributor' ) ); }
function is_admin() { return (bool) $GLOBALS['ht_is_admin']; }
function is_ssl() { return true; }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function current_user_can( $c ) { return (bool) $GLOBALS['ht_cap']; }
function is_user_logged_in() { return (bool) $GLOBALS['ht_logged_in']; }
function get_current_user_id() { return (int) $GLOBALS['ht_uid']; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function wp_verify_nonce( $n, $a ) { return true; }
function wp_nonce_field( $a, $b = '_wpnonce', $ref = true, $echo = true ) {
	$h = '<input type="hidden" id="' . esc_attr( $b ) . '" name="' . esc_attr( $b ) . '" value="n" />';
	if ( $echo ) { echo $h; }
	return $h;
}
function check_ajax_referer( $action, $arg = -1, $die = true ) {
	$GLOBALS['ht_nonce_calls'][] = array( 'action' => $action, 'arg' => $arg, 'die' => $die );
	if ( ! $GLOBALS['ht_nonce_ok'] ) {
		if ( $die ) {
			throw new HT_Exit_Exception( 'wp_die_nonce' );
		}
		return false;
	}
	return 1;
}
function wp_send_json_error( $data = null, $status_code = null ) {
	throw new HT_Json_Exception( false, $data, $status_code );
}
function wp_send_json_success( $data = null, $status_code = null ) {
	throw new HT_Json_Exception( true, $data, $status_code );
}
function wp_die( $msg = '' ) { throw new HT_Exit_Exception( (string) $msg ); }
function add_action( $h, $f, $p = 10, $a = 1 ) { $GLOBALS['ht_actions'][ $h ][] = $f; }
function add_filter( $h, $f, $p = 10, $a = 1 ) { $GLOBALS['ht_filters'][ $h ][] = $f; }
function remove_filter( $h, $f, $p = 10 ) {}
function apply_filters( $h, $v ) {
	foreach ( $GLOBALS['ht_filters'][ $h ] ?? array() as $f ) { $v = $f( $v ); }
	return $v;
}
function do_action( $h, ...$args ) {}
function add_shortcode( $t, $cb ) {}
function get_option( $k, $default = false ) { return array_key_exists( $k, $GLOBALS['ht_opts'] ) ? $GLOBALS['ht_opts'][ $k ] : $default; }
function update_option( $k, $v, $a = null ) { $GLOBALS['ht_opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['ht_opts'][ $k ] ); return true; }
function get_transient( $k ) {
	if ( ! isset( $GLOBALS['ht_trans'][ $k ] ) ) { return false; }
	$t = $GLOBALS['ht_trans'][ $k ];
	if ( $t['exp'] > 0 && $t['exp'] <= time() ) { unset( $GLOBALS['ht_trans'][ $k ] ); return false; }
	return $t['val'];
}
function set_transient( $k, $v, $ttl = 0 ) {
	$GLOBALS['ht_trans'][ $k ] = array( 'val' => $v, 'exp' => $ttl ? time() + $ttl : 0 );
	return true;
}
function delete_transient( $k ) { unset( $GLOBALS['ht_trans'][ $k ] ); return true; }
function get_user_meta( $uid, $k, $single = false ) { return $GLOBALS['ht_meta'][ $uid ][ $k ] ?? ''; }
function update_user_meta( $uid, $k, $v ) { $GLOBALS['ht_meta'][ $uid ][ $k ] = $v; return true; }
function delete_user_meta( $uid, $k ) { unset( $GLOBALS['ht_meta'][ $uid ][ $k ] ); return true; }
function get_userdata( $uid ) { return $GLOBALS['ht_users'][ $uid ] ?? new WP_User( $uid, 'u' . $uid ); }
function get_user_by( $field, $val ) {
	if ( 'id' === $field ) { return $GLOBALS['ht_users'][ $val ] ?? new WP_User( (int) $val, 'u' . $val ); }
	return false;
}
function get_users( $a = array() ) { $GLOBALS['ht_get_users_calls']++; return array( 9 ); }
function email_exists( $e ) { return false; }
function username_exists( $u ) { return in_array( $u, $GLOBALS['ht_usernames'], true ) ? 99 : false; }
function wp_insert_user( $data ) { $GLOBALS['ht_inserted_user'] = $data; return 55; }
function wp_generate_password( $len = 12, $s = true, $es = false ) { return bin2hex( random_bytes( (int) ceil( $len / 2 ) ) ); }
function wp_hash_password( $p ) { return password_hash( (string) $p, PASSWORD_DEFAULT ); }
function wp_check_password( $p, $h ) { return password_verify( (string) $p, (string) $h ); }
function wp_salt( $scheme = 'auth' ) { return 'test-salt-' . $scheme; }
function wp_set_current_user( $id ) {}
function wp_set_auth_cookie( $id, $r = false ) {}
function wp_clear_auth_cookie() {}
function wp_safe_redirect( $url, $status = 302 ) {
	$GLOBALS['ht_redirects'][] = $url;
	if ( ! empty( $GLOBALS['ht_redirect_throws'] ) ) {
		throw new HT_Exit_Exception( 'redirect:' . $url );
	}
}
function wp_login_url() { return 'https://example.test/wp-login.php'; }
function wp_logout_url() { return 'https://example.test/wp-login.php?action=logout'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function site_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_bloginfo( $k = '' ) { return 'Example Shop'; }
function wp_upload_dir() { return array( 'basedir' => WP_CONTENT_DIR . '/uploads', 'baseurl' => 'https://example.test/wp-content/uploads' ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function wp_is_writable( $d ) { return is_dir( $d ) && is_writable( $d ); }
function add_query_arg( $args, $url ) {
	if ( ! is_array( $args ) ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $args ) . '=' . rawurlencode( func_get_arg( 1 ) );
	}
	// Mimic WordPress add_query_arg() -> urlencode_deep().
	$pairs = array();
	foreach ( $args as $k => $v ) {
		$pairs[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $pairs );
}
function wp_mail( $to, $sub, $msg ) { $GLOBALS['ht_mails'][] = array( 'to' => $to, 'sub' => $sub, 'msg' => $msg ); return true; }
function wp_remote_post( $url, $args = array() ) { return $GLOBALS['ht_remote_post']; }
function wp_safe_remote_post( $url, $args = array() ) { return $GLOBALS['ht_remote_post']; }
function wp_remote_get( $url, $args = array() ) { return $GLOBALS['ht_remote_get']; }
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['code'] ?? 0 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_event( $ts, $rec, $hook ) { $GLOBALS['ht_scheduled'][] = $hook; return true; }
function wp_clear_scheduled_hook( $hook ) { $GLOBALS['ht_cleared'][] = $hook; return 1; }
function wp_date( $f, $t = null ) { return gmdate( 'Y-m-d', null === $t ? $GLOBALS['ht_now'] : $t ); }
function date_i18n( $f, $t = null ) { return gmdate( 'Y-m-d', null === $t ? $GLOBALS['ht_now'] : $t ); }
function human_time_diff( $from, $to = 0 ) { return '1 hour'; }
function current_time( $t ) { return $GLOBALS['ht_clock']; }
function get_post_types( $a = array(), $b = 'names' ) { return array( 'post' => 'post', 'page' => 'page', 'attachment' => 'attachment' ); }
function post_type_exists( $t ) { return false; }
function get_the_title( $id ) { return 'Post ' . $id; }
function get_edit_post_link( $id ) { return 'edit.php?post=' . $id; }
function _prime_post_caches( $ids, $a = true, $b = true ) {}
function horsetools_field_id( $m, $k ) { return 'ht-' . $m . '-' . $k; }
function horsetools_toggle( $k, $l, $a = array() ) {}
function horsetools_input( $k, $l, $a = array() ) {}
function horsetools_option_names() { return array( 'horsetools_settings' ); }
function horsetools_is_plugin_screen() { return (bool) $GLOBALS['ht_on_screen']; }
function horsetools_current_admin_page() { return ''; }
function horsetools_admin_banner( $tone, $html ) { echo '<div class="ht-banner ht-banner-' . esc_attr( $tone ) . '">' . $html . '</div>'; }
function horsetools_group_menu( $s, $t, $i, $c, $p ) {}
function horsetools_safe_fetch( $u, $a = array() ) { return new WP_Error( 'stub', 'stub' ); }

// Fake Google autoload + client for inc/goo.php tests.
$fake_autoload = $ht_tmp_root . 'google-autoload.php';
file_put_contents( $fake_autoload, "<?php\nnamespace Google;\nclass Client {\n\tprivate \$state = '';\n\tpublic function setClientId(\$v){}\n\tpublic function setClientSecret(\$v){}\n\tpublic function setApplicationName(\$v){}\n\tpublic function setRedirectUri(\$v){}\n\tpublic function setScopes(\$v){}\n\tpublic function setState(\$v){ \$this->state = \$v; }\n\tpublic function createAuthUrl(){ return 'https://accounts.google.com/o/oauth2/auth?state=' . rawurlencode(\$this->state); }\n\tpublic function fetchAccessTokenWithAuthCode(\$c){ if ('throw' === \$c) { throw new \\RuntimeException('revoked'); } return array('access_token' => 'ok'); }\n}\nnamespace Google\\Service;\nclass Oauth2 {\n\tpublic \$userinfo_v2_me;\n\tpublic function __construct(\$c){\n\t\t\$this->userinfo_v2_me = new class {\n\t\t\tpublic function get(){\n\t\t\t\treturn new class {\n\t\t\t\t\tpublic function getEmail(){ return 'alex@example.test'; }\n\t\t\t\t\tpublic function getVerifiedEmail(){ return true; }\n\t\t\t\t\tpublic function getGivenName(){ return null; }\n\t\t\t\t\tpublic function getFamilyName(){ return null; }\n\t\t\t\t};\n\t\t\t}\n\t\t};\n\t}\n}\n" );
function horsetools_google_autoload_path() { global $fake_autoload; return $fake_autoload; }

class M3_Wpdb {
	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $posts   = 'wp_posts';
	public $rows    = array();
	public $prepared = array();
	public $queries  = array();
	public $probe_rows = array();
	public $has_404 = false;

	public function esc_like( $s ) { return addcslashes( (string) $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepared[] = array( 'sql' => $sql, 'args' => $args );
		return array( $sql, $args );
	}
	public function query( $q ) { $this->queries[] = $q; return 1; }
	public function get_var( $q ) {
		$sql = is_array( $q ) ? $q[0] : (string) $q;
		if ( false !== strpos( $sql, 'SHOW TABLES' ) ) {
			return $this->has_404 ? 'wp_horsetools_404' : null;
		}
		return count( $this->rows );
	}
	public function get_results( $q ) {
		list( $sql, $args ) = is_array( $q ) ? $q : array( (string) $q, array() );
		if ( false !== strpos( $sql, 'horsetools_404' ) ) {
			return $this->probe_rows;
		}
		if ( false !== strpos( $sql, 'post_modified = %s AND ID > %d' ) ) {
			$tie_ts = (string) $args[ count( $args ) - 4 ];
			$tie_id = (int) $args[ count( $args ) - 3 ];
			$since  = (string) $args[ count( $args ) - 2 ];
			$limit  = (int) $args[ count( $args ) - 1 ];
			$out    = array();
			foreach ( $this->rows as $row ) {
				if ( ( $row->post_modified === $tie_ts && (int) $row->ID > $tie_id ) || $row->post_modified > $since ) {
					$out[] = $row;
				}
			}
			usort(
				$out,
				function ( $a, $b ) {
					$cmp = strcmp( $a->post_modified, $b->post_modified );
					return 0 !== $cmp ? $cmp : ( (int) $a->ID <=> (int) $b->ID );
				}
			);
			return array_slice( $out, 0, $limit );
		}
		if ( false !== strpos( $sql, 'post_modified >' ) ) {
			$since = $args[ count( $args ) - 2 ];
			$limit = (int) $args[ count( $args ) - 1 ];
			$out   = array();
			foreach ( $this->rows as $row ) {
				if ( $row->post_modified > $since ) { $out[] = $row; }
			}
			usort(
				$out,
				function ( $a, $b ) {
					$cmp = strcmp( $a->post_modified, $b->post_modified );
					return 0 !== $cmp ? $cmp : ( (int) $a->ID <=> (int) $b->ID );
				}
			);
			return array_slice( $out, 0, $limit );
		}
		$limit  = (int) $args[ count( $args ) - 2 ];
		$offset = (int) $args[ count( $args ) - 1 ];
		return array_slice( $this->rows, $offset, $limit );
	}
}
$wpdb = new M3_Wpdb();

$horsetools_options = array(
	'scuri'           => 1,
	'scuri-login1'    => 1,
	'scuri-login-max' => 2,
	'scuri-login-mins'=> 15,
	'scuri-login-mail'=> 1,
	'scuri-lq1'       => 1,
	'scuri-lq-q'      => 'Mascot?',
	'scuri-lq-a'      => 'Horse',
	'scuri-2fa1'      => 1,
	'scuri-2fa-tg'    => 1,
	'woo-tele11'      => 'BOTTOKEN123',
	'goo-log1'        => 1,
	'goo-cap1'        => 'V3',
	'goo-cap11'       => 'SITE_KEY',
	'goo-cap12'       => 'SECRET_KEY',
);

require_once HORSETOOLS_DIR . 'inc/server.php';
require_once HORSETOOLS_DIR . 'inc/scuri.php';
require_once HORSETOOLS_DIR . 'inc/goo.php';
require_once HORSETOOLS_DIR . 'inc/anchor.php';
require_once HORSETOOLS_DIR . 'inc/alert.php';
require_once HORSETOOLS_DIR . 'inc/watch-heartbeat.php';
require_once HORSETOOLS_DIR . 'inc/watch-scan.php';
require_once HORSETOOLS_DIR . 'inc/watch-contact.php';
require_once HORSETOOLS_DIR . 'inc/link-list.php';
require_once HORSETOOLS_DIR . 'inc/watch-links.php';
require_once HORSETOOLS_DIR . 'inc/link-guard.php';
require_once HORSETOOLS_DIR . 'inc/watch-exposure.php';
require_once HORSETOOLS_DIR . 'inc/health.php';

$pass = 0;
$fail = 0;
function m3_eq( $got, $want, $what ) {
	global $pass, $fail;
	if ( $got === $want ) { $pass++; echo "  ok    $what\n"; }
	else { $fail++; echo "  FAIL  $what — got " . var_export( $got, true ) . ", want " . var_export( $want, true ) . "\n"; }
}
function m3_ok( $c, $what ) { m3_eq( (bool) $c, true, $what ); }

function call_ajax_json( callable $fn ) {
	try {
		$fn();
		return array( 'returned' => true );
	} catch ( HT_Json_Exception $e ) {
		return array( 'success' => $e->success, 'data' => $e->data, 'status' => $e->status );
	} catch ( HT_Exit_Exception $e ) {
		return array( 'died' => $e->getMessage() );
	}
}

/* =========================================================================
 * 1. 2FA Handoff URL Round-Trip & Telegram Recovery Validation
 * ========================================================================= */
echo "\n1. 2FA Handoff URL & Recovery validation\n";
$handoff = horsetools_2fa_handoff_url( 42, 'https://example.test/wp-admin/?tab=1' );
$q_str   = parse_url( $handoff, PHP_URL_QUERY );
parse_str( (string) $q_str, $qs );
m3_eq( horsetools_2fa_read_pending( $qs['ht2fa'] ?? '' ), 42, 'handoff ht2fa decodes cleanly without double-encoding' );
m3_eq( $qs['redirect_to'] ?? '', 'https://example.test/wp-admin/?tab=1', 'handoff redirect_to round-trips cleanly' );

$u = new WP_User( 7, 'alice', 'alice@example.test' );
$GLOBALS['ht_meta'][7]['_horsetools_2fa_tg_chat'] = '123456';
$GLOBALS['ht_remote_post'] = array( 'code' => 400, 'body' => '{"ok":false,"description":"Bad Request"}' );
m3_eq( horsetools_2fa_send_recovery( $u, 'tg' ), false, '2FA TG recovery rejects HTTP 400 ok:false' );
$GLOBALS['ht_remote_post'] = array( 'code' => 200, 'body' => '{"ok":false}' );
m3_eq( horsetools_2fa_send_recovery( $u, 'tg' ), false, '2FA TG recovery rejects HTTP 200 ok:false' );
$GLOBALS['ht_remote_post'] = array( 'code' => 200, 'body' => '{"ok":true,"result":{}}' );
m3_eq( horsetools_2fa_send_recovery( $u, 'tg' ), true, '2FA TG recovery accepts HTTP 200 ok:true' );

/* =========================================================================
 * 2. All 9 M3 wp_ajax_* Security Contracts
 * ========================================================================= */
echo "\n2. AJAX Security Contract (all 9 handlers)\n";
$ajax_handlers = array(
	'horsetools_lla_reset_ajax',
	'horsetools_privacy_scan_ajax',
	'horsetools_gfonts_localise_ajax',
	'horsetools_2fa_getchat_ajax',
	'horsetools_recaptcha_check_ajax',
	'horsetools_anchor_ok_ajax',
	'horsetools_hb_test_ajax',
	'horsetools_contact_confirm_ajax',
	'horsetools_scan_rescan_ajax',
);
foreach ( $ajax_handlers as $fn ) {
	// Case A: unprivileged -> 403 JSON BEFORE nonce check
	$GLOBALS['ht_cap']         = false;
	$GLOBALS['ht_logged_in']   = false;
	$GLOBALS['ht_nonce_ok']    = false;
	$GLOBALS['ht_nonce_calls'] = array();
	$res = call_ajax_json( $fn );
	m3_eq( $res['success'] ?? null, false, "$fn unprivileged returns JSON error" );
	m3_eq( $res['status'] ?? null, 403, "$fn unprivileged returns HTTP 403" );
	m3_eq( count( $GLOBALS['ht_nonce_calls'] ), 0, "$fn checks capability before nonce" );

	// Case B: privileged + bad nonce -> 403 JSON via check_ajax_referer(..., false)
	$GLOBALS['ht_cap']         = true;
	$GLOBALS['ht_logged_in']   = true;
	$GLOBALS['ht_nonce_ok']    = false;
	$GLOBALS['ht_nonce_calls'] = array();
	$res = call_ajax_json( $fn );
	m3_eq( $res['success'] ?? null, false, "$fn bad nonce returns JSON error (not wp_die)" );
	m3_eq( $res['status'] ?? null, 403, "$fn bad nonce returns HTTP 403" );
	m3_eq( $GLOBALS['ht_nonce_calls'][0]['die'] ?? null, false, "$fn passes die=false to check_ajax_referer" );
}

// Anchor write failure returns 500 JSON error.
$GLOBALS['ht_cap']      = true;
$GLOBALS['ht_nonce_ok'] = true;
file_put_contents( WP_CONTENT_DIR . '/horsetools-anchor', 'occupied-file' );
$res = call_ajax_json( 'horsetools_anchor_ok_ajax' );
m3_eq( $res['success'] ?? null, false, 'horsetools_anchor_ok_ajax returns JSON error when write fails' );
m3_eq( $res['status'] ?? null, 500, 'horsetools_anchor_ok_ajax returns HTTP 500 on write failure' );
@unlink( WP_CONTENT_DIR . '/horsetools-anchor' );

// LLA reset uses prepared SQL & is registered even if scuri-login1 starts OFF.
$wpdb->prepared = array();
$wpdb->queries  = array();
$res = call_ajax_json( 'horsetools_lla_reset_ajax' );
m3_eq( $res['success'] ?? null, true, 'horsetools_lla_reset_ajax succeeds for admin with valid nonce' );
m3_ok( ! empty( $wpdb->prepared ), 'horsetools_lla_reset_ajax uses $wpdb->prepare()' );

/* =========================================================================
 * 3. Google OAuth State, Shortcode, Start Endpoint & Deduplication
 * ========================================================================= */
echo "\n3. Google OAuth state, start endpoint & user deduplication\n";
$GLOBALS['ht_logged_in'] = false;
$GLOBALS['ht_opts']['horsetools_oauth_test'] = null;
$sc_html = horsetools_login_shortcode_google();
m3_ok( false !== strpos( $sc_html, 'action=horsetools_google_start' ), '[google-login] points to pre-output start handler' );
m3_ok( false === strpos( $sc_html, 'Gooogle' ), '[google-login] alt typo fixed' );

$st = horsetools_issue_oauth_state();
$_COOKIE['horsetools_oauth_state'] = $st;
m3_eq( horsetools_consume_oauth_state( $st ), true, 'valid OAuth state consumes once' );
m3_eq( horsetools_consume_oauth_state( $st ), false, 'replayed OAuth state fails' );
$_COOKIE['horsetools_oauth_state'] = 'other';
m3_eq( horsetools_consume_oauth_state( $st ), false, 'mismatched OAuth cookie fails' );
unset( $_COOKIE['horsetools_oauth_state'] );

$GLOBALS['ht_redirects'] = array();
$GLOBALS['ht_redirect_throws'] = true;
try { horsetools_google_start_ajax(); } catch ( HT_Exit_Exception $e ) {}
m3_ok( ! empty( $GLOBALS['ht_redirects'][0] ) && false !== strpos( $GLOBALS['ht_redirects'][0], 'accounts.google.com' ), 'horsetools_google_start_ajax redirects to Google auth URL' );

// Deduplicate username on insert + handle revocations safely.
$st2 = horsetools_issue_oauth_state();
$_COOKIE['horsetools_oauth_state'] = $st2;
$_GET['state'] = $st2;
$_GET['code']  = 'valid-code';
$GLOBALS['ht_usernames'] = array( 'alex', 'alex1' );
$GLOBALS['ht_inserted_user'] = null;
try { horsetools_login_google(); } catch ( HT_Exit_Exception $e ) {}
m3_eq( $GLOBALS['ht_inserted_user']['user_login'] ?? '', 'alex2', 'Google registration deduplicates existing username' );

$st3 = horsetools_issue_oauth_state();
$_COOKIE['horsetools_oauth_state'] = $st3;
$_GET['state'] = $st3;
$_GET['code']  = 'throw';
$GLOBALS['ht_redirects'] = array();
try { horsetools_login_google(); } catch ( HT_Exit_Exception $e ) {}
$GLOBALS['ht_redirect_throws'] = false;
m3_eq( $GLOBALS['ht_redirects'][0] ?? '', 'https://example.test', 'Google OAuth catches Throwable and redirects home' );
unset( $_GET['state'], $_GET['code'], $_COOKIE['horsetools_oauth_state'] );

// Check goo-log14 is gated on goo-log1 (isolated subprocess via temp file).
$php_bin  = PHP_BINARY;
$goo_subf = $ht_tmp_root . 'sub-goo-gate.php';
file_put_contents(
	$goo_subf,
	"<?php\n"
	. 'define("ABSPATH", ' . var_export( $ht_tmp_root, true ) . ");\n"
	. '$horsetools_options = array("goo-log14" => 1); $hooks = array();' . "\n"
	. 'function add_action($h,$f,$p=10,$a=1){ global $hooks; $hooks[] = $h; }' . "\n"
	. 'function add_filter($h,$f,$p=10,$a=1){}' . "\n"
	. 'function add_shortcode($t,$c){}' . "\n"
	. 'require ' . var_export( HORSETOOLS_DIR . 'inc/goo.php', true ) . ";\n"
	. 'echo in_array("woocommerce_login_form", $hooks, true) ? "LEAK" : "OK";' . "\n"
);
$out_goo_gate = trim( (string) shell_exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( $goo_subf ) ) );
m3_eq( $out_goo_gate, 'OK', 'goo-log14 does not hook WooCommerce when goo-log1 is off' );

/* =========================================================================
 * 4. Login Limiter Lockout Guard, Index Pruning & Array Input Safety
 * ========================================================================= */
echo "\n4. Login limiter lockout guard & index pruning\n";
$_SERVER['REMOTE_ADDR'] = '198.51.100.10';
$GLOBALS['ht_trans'] = array();
$GLOBALS['ht_mails'] = array();
$GLOBALS['ht_opts']['horsetools_lla_index'] = array( '203.0.113.5' => time() - 100 );
horsetools_login_record_fail();
horsetools_login_record_fail(); // locks at max=2
m3_eq( count( $GLOBALS['ht_mails'] ), 1, 'sends lockout email once when threshold reached' );
$idx = get_option( 'horsetools_lla_index', array() );
m3_eq( isset( $idx['203.0.113.5'] ), false, 'prunes expired horsetools_lla_index entries' );
m3_eq( isset( $idx['198.51.100.10'] ), true, 'records newly locked IP' );
$locked_until = $idx['198.51.100.10'];

// Subsequent blocked hit must NOT increment, re-mail, or extend lock.
horsetools_login_record_fail();
horsetools_login_record_fail();
m3_eq( count( $GLOBALS['ht_mails'] ), 1, 'already-locked IP does not re-send lockout email' );
$tval = get_transient( horsetools_login_key( '198.51.100.10' ) );
m3_eq( $tval['locked'] ?? 0, $locked_until, 'already-locked IP keeps original lockout expiry' );

// Array-shaped $_POST['horsetools_lq'] guard.
$GLOBALS['pagenow'] = 'wp-login.php';
$_POST['horsetools_lq'] = array( 'Horse' );
$lq_res = horsetools_login_question_check( new WP_User( 1, 'a' ), 'a' );
m3_ok( is_wp_error( $lq_res ), 'array-shaped horsetools_lq fails safely without TypeError' );
unset( $_POST['horsetools_lq'] );

/* =========================================================================
 * 5. reCAPTCHA v3 Unique Hidden Input IDs
 * ========================================================================= */
echo "\n5. reCAPTCHA v3 duplicate-form markup\n";
ob_start();
horsetools_recaptcha_v3_markup( 'SITE_KEY', 'login' );
horsetools_recaptcha_v3_markup( 'SITE_KEY', 'register' );
$cap3_html = ob_get_clean();
preg_match_all( '/<input[^>]+name="g-recaptcha-response"[^>]*id="([^"]+)"/', $cap3_html, $id_m );
m3_eq( count( $id_m[1] ), 2, 'renders two hidden inputs for login and register' );
m3_ok( $id_m[1][0] !== $id_m[1][1], 'hidden input IDs are unique across forms on the same page' );

/* =========================================================================
 * 6. Admin UI Secret Masking, Escaping & JS DOM Safety
 * ========================================================================= */
echo "\n6. Admin UI secret masking, escaping & DOM safety\n";
ob_start();
include HORSETOOLS_DIR . 'main/section/sec-recaptcha.php';
$recap_ui = ob_get_clean();
m3_ok( (bool) preg_match( '/<input[^>]+name="horsetools_settings\[goo-cap12\]"[^>]+type="password"/', $recap_ui ), 'sec-recaptcha masks goo-cap12 as password' );
m3_ok( false !== strpos( $recap_ui, 'value="SECRET_KEY"' ), 'sec-recaptcha preserves goo-cap12 value for scope merge' );
m3_ok( false !== strpos( $recap_ui, 'ht-secret-toggle' ), 'sec-recaptcha includes secret show/hide toggle' );
m3_ok( false !== strpos( $recap_ui, 'id="ht-cap-check" style="width:auto;"' ), 'sec-recaptcha fixes #ht-cap-check width' );
m3_ok( false !== strpos( $recap_ui, 'rel="noopener noreferrer"' ), 'sec-recaptcha adds rel=noopener noreferrer' );

$horsetools_options['goo-log11'] = 'CID';
$horsetools_options['goo-log12'] = 'CSECRET';
ob_start();
include HORSETOOLS_DIR . 'main/page/11google.php';
$goo_ui = ob_get_clean();
m3_ok( (bool) preg_match( '/<input[^>]+name="horsetools_settings\[goo-log12\]"[^>]+type="password"/', $goo_ui ), '11google masks goo-log12 as password' );
m3_ok( false !== strpos( $goo_ui, 'value="CSECRET"' ), '11google preserves goo-log12 value for scope merge' );
m3_ok( false !== strpos( $goo_ui, 'admin-ajax.php?action=horsetools_login_google' ), '11google uses admin_url Redirect URI' );
m3_ok( false !== strpos( $goo_ui, 'readonly="readonly"' ), '11google marks redirect URI and shortcode readonly' );
m3_eq( substr_count( $goo_ui, '<p' ), substr_count( $goo_ui, '</p>' ), '11google has balanced <p> / </p> tags' );

ob_start();
include HORSETOOLS_DIR . 'main/page/2scuri.php';
$scuri_ui = ob_get_clean();
m3_eq( false === strpos( $scuri_ui, 'innerHTML' ), true, '2scuri contains zero innerHTML usage' );
m3_ok( false !== strpos( $scuri_ui, '.ht-priv-btn{width:auto;' ), '2scuri sets width:auto on .ht-priv-btn' );
m3_ok( false !== strpos( $scuri_ui, 'for="ht-main-scuri-login-unit"' ), '2scuri associates label with scuri-login-unit select' );

ob_start();
include HORSETOOLS_DIR . 'main/section/sec-heartbeat.php';
$hb_ui = ob_get_clean();
m3_ok( false !== strpos( $hb_ui, 'for="ht-watch-tg"' ), 'sec-heartbeat includes accessible label for #ht-watch-tg' );
m3_ok( false !== strpos( $hb_ui, 'ok: r.ok' ), 'sec-heartbeat checks r.ok on fetch' );

/* =========================================================================
 * 7. Heartbeat Cron Unschedule & Truncated Compose
 * ========================================================================= */
echo "\n7. Heartbeat cron lifecycle & truncated compose\n";
$GLOBALS['ht_scheduled'] = array();
$GLOBALS['ht_cleared']   = array();
$horsetools_options['watch-hb'] = 0;
horsetools_hb_schedule();
m3_eq( $GLOBALS['ht_scheduled'], array(), 'disabled watch-hb does not schedule cron' );
m3_eq( $GLOBALS['ht_cleared'], array( 'horsetools_heartbeat_cron' ), 'disabled watch-hb clears scheduled cron' );

// Verify truncated link status produces [!] warning in horsetools_hb_compose().
$GLOBALS['ht_opts'][ HORSETOOLS_SCAN_STATE ] = array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 1, 'since' => '2026-01-01 00:00:00', 'total' => 1 );
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_OK ]    = array( 'ok.test' => 1770000000 );
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_HOSTS ] = array( 'ok.test' => array( 'host' => 'ok.test', 'count' => 1, 'posts' => array( 1 ) ) );
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_FULL ]  = 1;
$hb_msg = horsetools_hb_compose( 5 );
m3_ok( false !== strpos( $hb_msg, '[!] Where your content links to' ), 'horsetools_hb_compose warns [!] when links list is truncated' );
delete_option( HORSETOOLS_LINK_FULL );

/* =========================================================================
 * 8. Alert Token Scrubbing & Redundant Query Avoidance
 * ========================================================================= */
echo "\n8. Alert token scrubbing & query avoidance\n";
$horsetools_options['woo-tele11'] = 'SUPER/SECRET+TOKEN';
$horsetools_options['watch-tg']   = '987654';
$GLOBALS['ht_remote_post'] = new WP_Error( 'http_request_failed', 'cURL error 28 fetching https://api.telegram.org/bot' . rawurlencode( 'SUPER/SECRET+TOKEN' ) . '/sendMessage' );
$alert_err = horsetools_alert_send_via( 'telegram', 'hello' );
m3_ok( is_wp_error( $alert_err ), 'alert returns WP_Error on transport failure' );
m3_eq( false === strpos( $alert_err->get_error_message(), 'SECRET' ), true, 'alert scrubs bot token from WP_Error message' );
m3_ok( false !== strpos( $alert_err->get_error_message(), '***' ), 'alert replaces scrubbed token with ***' );

$GLOBALS['ht_get_users_calls'] = 0;
$tgt = horsetools_alert_target();
m3_eq( $GLOBALS['ht_get_users_calls'], 0, 'horsetools_alert_target skips get_users() when explicit chat ID is set' );
m3_ok( false !== strpos( $tgt, '987654' ), 'horsetools_alert_target displays explicit chat ID' );

/* =========================================================================
 * 9. Link Guard & Link Extract HTML/Attribute Edge Cases
 * ========================================================================= */
echo "\n9. Link Guard & Link Extract HTML/attribute edge cases\n";
$GLOBALS['ht_is_admin'] = false;
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_OK ]    = array( 'doitac.vn' => 1770000000 );
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_GUARD ] = 'nofollow';

$gt_html = '<a class="btn" href="https://nhacai.xyz/x" title="a > b">x</a>';
$gt_nf   = horsetools_link_guard_apply( $gt_html );
m3_eq( $gt_nf, '<a class="btn" href="https://nhacai.xyz/x" title="a > b" rel="nofollow">x</a>', 'nofollow preserves quoted > in title attribute' );

$GLOBALS['ht_opts'][ HORSETOOLS_LINK_GUARD ] = 'strip';
m3_eq( horsetools_link_guard_apply( $gt_html ), 'x', 'strip removes entire tag with quoted > without leaking fragment' );

$GLOBALS['ht_opts'][ HORSETOOLS_LINK_GUARD ] = 'nofollow';
$data_href = '<a data-href="https://nhacai.xyz/x" href="/local">x</a>';
m3_eq( horsetools_link_guard_apply( $data_href ), $data_href, 'data-href is not treated as href by link guard' );

$rel_q = '<a href="https://nhacai.xyz/x?a=1&rel=0" title="foo rel=bar">x</a>';
m3_eq(
	horsetools_link_guard_apply( $rel_q ),
	'<a href="https://nhacai.xyz/x?a=1&rel=0" title="foo rel=bar" rel="nofollow">x</a>',
	'rel= inside href/title does not corrupt attributes'
);

$ext_data = horsetools_link_extract( '<a data-href="https://evil.com/x" href="/local">x</a>', array( 'example.test' ) );
m3_eq( $ext_data, array(), 'link_extract ignores data-href attribute' );

$ext_gt = horsetools_link_extract( '<a href="https://nhacai.xyz/x" title="a > b">click</a>', array( 'example.test' ) );
m3_eq( $ext_gt['nhacai.xyz']['anchor'] ?? '', 'click', 'link_extract preserves anchor text when attribute contains >' );

/* =========================================================================
 * 10. Watch-Links 0-Link Screen & Notice
 * ========================================================================= */
echo "\n10. Watch-Links 0-link screen & notice\n";
$GLOBALS['ht_opts'] = array(
	HORSETOOLS_SCAN_STATE => array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 0, 'since' => '2026-01-01 00:00:00', 'total' => 0 ),
	HORSETOOLS_LINK_HOSTS => array(),
);
$GLOBALS['ht_cap']       = true;
$GLOBALS['ht_on_screen'] = true;
ob_start();
horsetools_link_screen();
$links_empty_html = ob_get_clean();
m3_eq( substr_count( $links_empty_html, '<div class="wrap">' ), 1, '0-link screen opens wrap' );
m3_ok( false !== strpos( $links_empty_html, '</div>' ), '0-link screen closes wrap cleanly' );
m3_ok( false !== strpos( $links_empty_html, 'id="ht-rescan"' ), '0-link screen still renders rescan button' );
m3_ok( false !== strpos( $links_empty_html, 'name="guard"' ), '0-link screen still renders guard settings form' );

ob_start();
horsetools_link_notice();
$links_notice_empty = ob_get_clean();
m3_eq( $links_notice_empty, '', '0-link site with unset state suppresses "0 other domains" notice' );

/* =========================================================================
 * 11. Watch-Scan Bulk Steady-State Cursor & Reset Transients
 * ========================================================================= */
echo "\n11. Watch-Scan bulk steady-state cursor & reset transients\n";
$GLOBALS['ht_opts'] = array();
$GLOBALS['ht_trans'] = array();
$wpdb->rows = array();
horsetools_scan_reset();
// Finish initial empty pass.
$wpdb->rows = array(
	(object) array( 'ID' => 1, 'post_title' => 'P1', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 09:00:00' ),
);
horsetools_scan_batch( 10 );
$state = horsetools_scan_state();
m3_eq( $state['done'], true, 'initial pass done' );

// Now 5 posts are modified at consecutive timestamps after $state['since'].
$GLOBALS['ht_clock'] = '2026-08-07 12:00:00';
$wpdb->rows = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$wpdb->rows[] = (object) array(
		'ID'            => $i + 10,
		'post_title'    => 'Mod ' . $i,
		'post_excerpt'  => '',
		'post_content'  => 'https://batch' . $i . '.example/',
		'post_modified' => '2026-08-07 11:00:0' . $i,
	);
}
$b1 = horsetools_scan_batch( 2 );
m3_eq( $b1['scanned'], 2, 'first steady-state batch scans 2 posts' );
m3_eq( horsetools_scan_state()['since'], '2026-08-07 11:00:02', 'steady-state cursor advances to 2nd post modified time, not current_time' );
$b2 = horsetools_scan_batch( 2 );
m3_eq( $b2['scanned'], 2, 'second batch picks up posts 3-4' );
$b3 = horsetools_scan_batch( 2 );
m3_eq( $b3['scanned'], 1, 'third batch picks up post 5' );
m3_eq( horsetools_scan_state()['since'], '2026-08-07 12:00:00', 'final short batch advances cursor to current_time' );

set_transient( 'horsetools_scan_tick', 1, 5 );
set_transient( 'horsetools_scan_seen', 1, 900 );
horsetools_scan_reset();
m3_eq( get_transient( 'horsetools_scan_tick' ), false, 'horsetools_scan_reset clears scan_tick transient' );
m3_eq( get_transient( 'horsetools_scan_seen' ), false, 'horsetools_scan_reset clears scan_seen transient' );

/* =========================================================================
 * 12. Watch-Exposure Probe Matching & Deleted-File Refresh
 * ========================================================================= */
echo "\n12. Watch-Exposure probe matching & cache refresh\n";
mkdir( ABSPATH . '.git' );
file_put_contents( ABSPATH . '.git/config', "[core]\n" );
$exp_probe_f = $ht_tmp_root . 'sub-exp-probe.php';
file_put_contents(
	$exp_probe_f,
	"<?php\n"
	. 'define("ABSPATH", ' . var_export( ABSPATH, true ) . ");\n"
	. 'define("WP_CONTENT_DIR", ' . var_export( WP_CONTENT_DIR, true ) . ");\n"
	. 'define("DAY_IN_SECONDS", 86400);' . "\n"
	. 'function __($s,$d=""){return $s;} function esc_html__($s,$d=""){return $s;} function esc_html($s){return $s;}' . "\n"
	. 'function get_option($k,$d=false){return $d;}' . "\n"
	. 'function add_action(){} function current_user_can($c){return true;}' . "\n"
	. 'function horsetools_is_plugin_screen(){return true;}' . "\n"
	. 'function horsetools_admin_banner($t,$h){echo $h;}' . "\n"
	. 'function get_transient($k){return false;} function set_transient($k,$v,$t=0){return true;}' . "\n"
	. 'function wp_unslash($s){return $s;} function sanitize_text_field($s){return $s;}' . "\n"
	. 'class W2 { public $prefix="wp_"; public function prepare($s,...$a){return $s;} public function esc_like($s){return $s;} public function get_var($s){return "wp_horsetools_404";} public function get_results($s){return array((object)array("url"=>"/wp-config.php","hits"=>42,"last_seen"=>"2026-08-07 01:00:00"));} }' . "\n"
	. '$wpdb = new W2();' . "\n"
	. 'require ' . var_export( HORSETOOLS_DIR . 'inc/server.php', true ) . ";\n"
	. 'require ' . var_export( HORSETOOLS_DIR . 'inc/watch-exposure.php', true ) . ";\n"
	. 'horsetools_exposure_notice();' . "\n"
);
$exp_html = (string) shell_exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( $exp_probe_f ) );
m3_ok( false !== strpos( $exp_html, '.git/config' ), 'exposure notice lists .git/config' );
m3_eq( false === strpos( $exp_html, '42' ), true, '/wp-config.php probe does NOT falsely attribute to .git/config' );

// Verify cached exposed file refresh clears once deleted (fresh PHP invocation to avoid static $memo).
$exp_ref_f = $ht_tmp_root . 'sub-exp-refresh.php';
file_put_contents(
	$exp_ref_f,
	"<?php\n"
	. 'define("ABSPATH", ' . var_export( ABSPATH, true ) . ");\n"
	. 'define("WP_CONTENT_DIR", ' . var_export( WP_CONTENT_DIR, true ) . ");\n"
	. 'define("DAY_IN_SECONDS", 86400);' . "\n"
	. '$t = array("horsetools_exposure" => array("found" => array(array("path" => ".env", "why" => "x", "grave" => true, "size" => 1)), "probes" => array("total" => 0, "last" => "", "paths" => array())));' . "\n"
	. 'function __($s,$d=""){return $s;} function esc_html__($s,$d=""){return $s;} function add_action(){}' . "\n"
	. 'function get_option($k,$d=false){return $d;}' . "\n"
	. 'function get_transient($k){ global $t; return $t[$k] ?? false; }' . "\n"
	. 'function set_transient($k,$v,$ttl=0){ global $t; $t[$k]=$v; return true; }' . "\n"
	. 'function wp_unslash($s){return $s;} function sanitize_text_field($s){return $s;}' . "\n"
	. 'class W { public $prefix="wp_"; public function prepare($s){return $s;} public function get_var($s){return null;} } $wpdb = new W();' . "\n"
	. 'require ' . var_export( HORSETOOLS_DIR . 'inc/server.php', true ) . ";\n"
	. 'require ' . var_export( HORSETOOLS_DIR . 'inc/watch-exposure.php', true ) . ";\n"
	. '$s = horsetools_exposure_status();' . "\n"
	. '$paths = array_column($s["found"], "path");' . "\n"
	. 'echo in_array(".env", $paths, true) ? "STALE" : "REFRESHED";' . "\n"
);
m3_eq( trim( (string) shell_exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( $exp_ref_f ) ) ), 'REFRESHED', 'deleted cached exposure file refreshes and clears banner' );
@unlink( ABSPATH . '.git/config' );
@rmdir( ABSPATH . '.git' );

/* =========================================================================
 * 13. Health Deep-Link for Heartbeat
 * ========================================================================= */
echo "\n13. Health deep-link for heartbeat\n";
$report = horsetools_health_report();
$hb_chk = null;
foreach ( $report['checks'] as $chk ) {
	if ( 'heartbeat' === $chk['id'] ) {
		$hb_chk = $chk;
		break;
	}
}
m3_ok( null !== $hb_chk && false !== strpos( $hb_chk['fix_url'], 'horsetools-security-options#ht-jump=ht-main-watch-hb' ), 'health report deep-links heartbeat check to #ht-jump=ht-main-watch-hb' );

/* =========================================================================
 * 14. Watch-Scan Steady-State Same-Second Tie-Breaker Regression
 * ========================================================================= */
echo "\n14. Watch-Scan steady-state tie-breaker regression\n";
$GLOBALS['ht_opts']    = array();
$GLOBALS['ht_trans']   = array();
$GLOBALS['ht_filters'] = array();
$tie_seen = array();
add_filter(
	'horsetools_scan_collectors',
	function ( $c ) use ( &$tie_seen ) {
		$c['tie_probe'] = array(
			'batch' => function ( $rows ) use ( &$tie_seen ) {
				foreach ( $rows as $r ) {
					$tie_seen[] = (int) $r->ID;
				}
			},
			'reset' => function () use ( &$tie_seen ) {
				$tie_seen = array();
			},
		);
		return $c;
	}
);

// Case A: 5 posts where IDs 1, 2, 3 share identical post_modified across batch size 2.
$wpdb->rows = array();
horsetools_scan_reset();
$GLOBALS['ht_clock'] = '2026-08-07 10:00:00';
horsetools_scan_batch( 10 ); // complete initial empty pass (done=true, since=10:00:00).
$tie_seen = array();
$wpdb->rows = array(
	(object) array( 'ID' => 1, 'post_title' => 'T1', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:01:00' ),
	(object) array( 'ID' => 2, 'post_title' => 'T2', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:01:00' ),
	(object) array( 'ID' => 3, 'post_title' => 'T3', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:01:00' ),
	(object) array( 'ID' => 4, 'post_title' => 'T4', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:02:00' ),
	(object) array( 'ID' => 5, 'post_title' => 'T5', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:03:00' ),
);
$tb1 = horsetools_scan_batch( 2 );
$tb1_state = horsetools_scan_state();
m3_eq( $tb1['scanned'], 2, 'tie batch 1 scans 2 posts' );
m3_eq( $tb1_state['tie_ts'], '2026-08-07 10:01:00', 'tie batch 1 records tie_ts at boundary' );
m3_eq( $tb1_state['tie_id'], 2, 'tie batch 1 records tie_id=2 at boundary' );

$tb2 = horsetools_scan_batch( 2 );
m3_eq( $tb2['scanned'], 2, 'tie batch 2 picks up ID 3 and ID 4' );
$GLOBALS['ht_clock'] = '2026-08-07 10:05:00';
$tb3 = horsetools_scan_batch( 2 );
m3_eq( $tb3['scanned'], 1, 'tie batch 3 picks up ID 5' );
m3_eq( $tie_seen, array( 1, 2, 3, 4, 5 ), 'steady-state scans all 5 posts (1,2,3,4,5) without skipping ID 3' );
$tb_end = horsetools_scan_state();
m3_eq( $tb_end['tie_ts'], '', 'tie_ts clears when steady-state scan finishes' );
m3_eq( $tb_end['tie_id'], 0, 'tie_id clears when steady-state scan finishes' );

// Case B: Mixed-timestamp batch splitting a 2-post tie followed by a later post (exact multiple of batch size 2).
$GLOBALS['ht_opts'] = array();
$wpdb->rows = array();
horsetools_scan_reset();
$GLOBALS['ht_clock'] = '2026-08-07 10:00:00';
horsetools_scan_batch( 10 );
$tie_seen = array();
$wpdb->rows = array(
	(object) array( 'ID' => 1, 'post_title' => 'M1', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:01:00' ),
	(object) array( 'ID' => 2, 'post_title' => 'M2', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:02:00' ),
	(object) array( 'ID' => 3, 'post_title' => 'M3', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:02:00' ),
	(object) array( 'ID' => 4, 'post_title' => 'M4', 'post_excerpt' => '', 'post_content' => '', 'post_modified' => '2026-08-07 10:03:00' ),
);
$mb1 = horsetools_scan_batch( 2 );
$mb2 = horsetools_scan_batch( 2 );
$GLOBALS['ht_clock'] = '2026-08-07 10:05:00';
$mb3 = horsetools_scan_batch( 2 );
m3_eq( $mb1['scanned'], 2, 'mixed-tie batch 1 scans 2 posts' );
m3_eq( $mb2['scanned'], 2, 'mixed-tie batch 2 scans split tie ID 3 and ID 4' );
m3_eq( $mb3['scanned'], 0, 'mixed-tie trailing batch finds 0 remaining posts' );
m3_eq( $tie_seen, array( 1, 2, 3, 4 ), 'mixed-tie steady-state scans all 4 posts (1,2,3,4) without skipping ID 3' );
$mb_end = horsetools_scan_state();
m3_eq( $mb_end['tie_ts'], '', 'mixed-tie clears tie_ts on empty trailing batch' );
m3_eq( $mb_end['tie_id'], 0, 'mixed-tie clears tie_id on empty trailing batch' );

/* =========================================================================
 * 15. Link-Guard PCRE Backtrack Fail-Open Regression
 * ========================================================================= */
echo "\n15. Link-Guard PCRE backtrack fail-open regression\n";
$GLOBALS['ht_is_admin'] = false;
$GLOBALS['ht_opts'][ HORSETOOLS_LINK_OK ] = array( 'doitac.vn' => 1770000000 );
$bt_html = '<p>Important shop product description here.</p><a href="https://evil.com">' . str_repeat( 'word ', 60 ) . '</a><p>Footer text.</p>';
$bt_attr_html = '<p>Important shop product description here.</p><a href="https://evil.com" title="' . str_repeat( 'word ', 60 ) . '">Click</a><p>Footer text.</p>';
$prev_limit = ini_get( 'pcre.backtrack_limit' );

try {
	ini_set( 'pcre.backtrack_limit', '100' );

	$GLOBALS['ht_opts'][ HORSETOOLS_LINK_GUARD ] = 'strip';
	$out_strip = horsetools_link_guard_apply( $bt_html );
	m3_ok( is_string( $out_strip ) && '' !== $out_strip, 'strip mode returns non-empty string on PCRE backtrack limit' );
	m3_ok( false !== strpos( $out_strip, '<p>Important shop product description here.</p>' ), 'strip mode preserves leading post HTML on backtrack limit' );
	m3_ok( false !== strpos( $out_strip, '<p>Footer text.</p>' ), 'strip mode preserves trailing post HTML on backtrack limit' );

	$GLOBALS['ht_opts'][ HORSETOOLS_LINK_GUARD ] = 'nofollow';
	$out_nf_body = horsetools_link_guard_apply( $bt_html );
	m3_ok( is_string( $out_nf_body ) && '' !== $out_nf_body, 'nofollow mode returns non-empty string on body backtrack test' );
	m3_ok( false !== strpos( $out_nf_body, '<p>Important shop product description here.</p>' ), 'nofollow mode preserves leading post HTML' );
	m3_ok( false !== strpos( $out_nf_body, '<p>Footer text.</p>' ), 'nofollow mode preserves trailing post HTML' );

	$out_nf_attr = horsetools_link_guard_apply( $bt_attr_html );
	m3_ok( is_string( $out_nf_attr ) && '' !== $out_nf_attr, 'nofollow mode fails open with non-empty HTML when opening tag hits backtrack limit' );
	m3_ok( false !== strpos( $out_nf_attr, '<p>Important shop product description here.</p>' ), 'nofollow mode preserves leading HTML when opening tag hits backtrack limit' );
	m3_ok( false !== strpos( $out_nf_attr, '<p>Footer text.</p>' ), 'nofollow mode preserves trailing HTML when opening tag hits backtrack limit' );
} finally {
	if ( false !== $prev_limit ) {
		ini_set( 'pcre.backtrack_limit', (string) $prev_limit );
	}
}

// Cleanup temp root.
$it = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $ht_tmp_root, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::CHILD_FIRST
);
foreach ( $it as $item ) {
	$item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
}
@rmdir( $ht_tmp_root );

echo "\n" . str_repeat( '-', 56 ) . "\n";
echo "  $pass passed, $fail failed\n\n";
exit( $fail ? 1 : 0 );
