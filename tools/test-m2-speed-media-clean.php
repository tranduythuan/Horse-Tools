<?php
/**
 * Milestone 2 Regression & Unit Test Suite:
 * - Speed (inc/speed.php, main/speed.php, main/page/1speed.php)
 * - Media (inc/media.php, main/page/5media.php)
 * - Database Cleanup (inc/clean.php, main/clean.php, main/section/sp-clean1..4.php)
 *
 * Usage: php tools/test-m2-speed-media-clean.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$pass = 0;
$fail = 0;

function eq( $got, $want, $what ) {
	global $pass, $fail;
	if ( $got === $want ) {
		$pass++;
		echo "  ok    $what\n";
	} else {
		$fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function ok( $condition, $what ) {
	eq( (bool) $condition, true, $what );
}

$root     = dirname( __DIR__ );
$tmp_base = rtrim( sys_get_temp_dir(), '/\\' ) . DIRECTORY_SEPARATOR . 'ht_m2_test_' . getmypid() . '_' . mt_rand( 1000, 9999 );
mkdir( $tmp_base, 0777, true );
mkdir( $tmp_base . DIRECTORY_SEPARATOR . 'uploads', 0777, true );

define( 'HORSETOOLS_DIR', $root . '/' );
define( 'HORSETOOLS_URL', 'https://example.test/wp-content/plugins/horse-tools/' );
define( 'HORSETOOLS_VERSION', '1.3.50' );

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS );
}
if ( ! defined( 'MONTH_IN_SECONDS' ) ) {
	define( 'MONTH_IN_SECONDS', 30 * DAY_IN_SECONDS );
}

function ht_m2_rmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = @scandir( $dir );
	if ( is_array( $items ) ) {
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$p = $dir . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $p ) ) {
				ht_m2_rmdir( $p );
			} else {
				@chmod( $p, 0777 );
				@unlink( $p );
			}
		}
	}
	@rmdir( $dir );
}
register_shutdown_function(
	function () use ( $tmp_base ) {
		ht_m2_rmdir( $tmp_base );
	}
);

/* ---------------------------------------------------------------------------
 * WordPress & plugin test stubs
 * ------------------------------------------------------------------------ */
class HT_M2_Json_Exception extends RuntimeException {
	public $success;
	public $data;
	public $status;
	public function __construct( $success, $data, $status ) {
		parent::__construct( $success ? 'json_success' : 'json_error' );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}
class HT_M2_WpDie_Exception extends RuntimeException {}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
}

$ht_test_options       = array();
$ht_test_caps          = array( 'manage_options' => true, 'unfiltered_html' => true );
$ht_test_actions       = array();
$ht_test_filters       = array();
$ht_test_crons         = array();
$ht_test_did_actions   = array();
$ht_test_nonce_valid   = true;
$ht_test_nonce_calls   = array();
$ht_test_wp_die_count  = 0;
$ht_test_is_admin      = false;
$ht_test_logged_in     = false;
$ht_test_doing_ajax    = false;
$ht_test_doing_cron    = false;
$ht_test_is_feed       = false;
$ht_test_is_embed      = false;
$ht_test_is_robots     = false;
$ht_test_is_trackback  = false;
$ht_test_remote_res    = array( 'response' => array( 'code' => 200 ), 'body' => '' );
$ht_test_scripts       = null;
$ht_test_indexing      = false;

// Clean / post / comment / attachment mocks
$ht_test_get_posts_cb       = null;
$ht_test_wp_delete_post_cb  = null;
$ht_test_get_comments_cb    = null;
$ht_test_wp_delete_comm_cb  = null;
$ht_test_attached_files     = array();
$ht_test_attachment_meta    = array();
$ht_test_updated_meta_calls = array();
$ht_test_delete_attach_cb   = null;
$ht_test_comment_counts     = (object) array( 'moderated' => 0, 'spam' => 0, 'trash' => 0, 'total_comments' => 0 );

function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	global $ht_test_actions;
	$ht_test_actions[ $hook ][] = array( 'cb' => $cb, 'prio' => $prio );
}
function do_action( $hook ) {
	global $ht_test_actions;
	if ( empty( $ht_test_actions[ $hook ] ) ) {
		return;
	}
	$args = array_slice( func_get_args(), 1 );
	foreach ( $ht_test_actions[ $hook ] as $item ) {
		call_user_func_array( $item['cb'], $args );
	}
}
function has_action( $hook, $cb = false ) {
	global $ht_test_actions;
	if ( empty( $ht_test_actions[ $hook ] ) ) {
		return false;
	}
	if ( false === $cb ) {
		return true;
	}
	foreach ( $ht_test_actions[ $hook ] as $item ) {
		if ( $item['cb'] === $cb ) {
			return $item['prio'];
		}
	}
	return false;
}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	global $ht_test_filters;
	$ht_test_filters[ $hook ][] = $cb;
}
function apply_filters( $hook, $val ) {
	global $ht_test_filters;
	$args = func_get_args();
	if ( ! empty( $ht_test_filters[ $hook ] ) ) {
		foreach ( $ht_test_filters[ $hook ] as $cb ) {
			$args[1] = call_user_func_array( $cb, array_slice( $args, 1 ) );
		}
	}
	return $args[1];
}
function did_action( $hook ) {
	global $ht_test_did_actions;
	return isset( $ht_test_did_actions[ $hook ] ) ? (int) $ht_test_did_actions[ $hook ] : 0;
}
function current_user_can( $cap ) {
	global $ht_test_caps;
	return ! empty( $ht_test_caps[ $cap ] );
}
function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) {
	global $ht_test_nonce_valid, $ht_test_nonce_calls;
	$ht_test_nonce_calls[] = array( 'action' => $action, 'arg' => $query_arg, 'die' => $die );
	if ( ! $ht_test_nonce_valid ) {
		if ( $die ) {
			wp_die( '-1' );
		}
		return false;
	}
	return 1;
}
function wp_die( $msg = '' ) {
	global $ht_test_wp_die_count;
	$ht_test_wp_die_count++;
	throw new HT_M2_WpDie_Exception( (string) $msg );
}
function wp_send_json_success( $data = null, $status_code = null ) {
	throw new HT_M2_Json_Exception( true, $data, $status_code );
}
function wp_send_json_error( $data = null, $status_code = null ) {
	throw new HT_M2_Json_Exception( false, $data, $status_code );
}
function is_admin() { global $ht_test_is_admin; return (bool) $ht_test_is_admin; }
function is_user_logged_in() { global $ht_test_logged_in; return (bool) $ht_test_logged_in; }
function wp_doing_ajax() { global $ht_test_doing_ajax; return (bool) $ht_test_doing_ajax; }
function wp_doing_cron() { global $ht_test_doing_cron; return (bool) $ht_test_doing_cron; }
function is_feed() { global $ht_test_is_feed; return (bool) $ht_test_is_feed; }
function is_embed() { global $ht_test_is_embed; return (bool) $ht_test_is_embed; }
function is_robots() { global $ht_test_is_robots; return (bool) $ht_test_is_robots; }
function is_trackback() { global $ht_test_is_trackback; return (bool) $ht_test_is_trackback; }
function is_front_page() { return true; }
function wp_dequeue_style( $h ) {}
function wp_deregister_script( $h ) {}
function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
function remove_action( $h, $c, $p = 10 ) {}
function remove_filter( $h, $c, $p = 10 ) {}
function wp_scripts() { global $ht_test_scripts; return $ht_test_scripts; }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . $action; }
function wp_unslash( $val ) { return is_array( $val ) ? array_map( 'wp_unslash', $val ) : stripslashes( (string) $val ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_file_name( $f ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $f ); }
function __( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $s, $d = '' ) { echo esc_html__( $s, $d ); }
function esc_attr__( $s, $d = '' ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $s, $d = '' ) { echo esc_attr__( $s, $d ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_js( $s ) {
	return str_replace( array( '\\', "'", '"', "\n", "\r" ), array( '\\\\', "\\'", '\\"', '\\n', '\\r' ), (string) $s );
}
function esc_url_raw( $url, $protocols = null ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( preg_match( '/^\s*([a-z][a-z0-9+.-]*):/i', $url, $m ) ) {
		$allowed = is_array( $protocols ) ? $protocols : array( 'http', 'https' );
		if ( ! in_array( strtolower( $m[1] ), $allowed, true ) ) {
			return '';
		}
	}
	return $url;
}
function esc_url( $url, $protocols = null ) {
	return htmlspecialchars( esc_url_raw( $url, $protocols ), ENT_QUOTES, 'UTF-8' );
}
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function checked( $checked, $current = true, $echo = true ) {
	$r = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function selected( $selected, $current = true, $echo = true ) {
	$r = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
	if ( $echo ) { echo $r; }
	return $r;
}
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( $path, '/' ); }
function add_query_arg( $k, $v, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function get_option( $name, $default = false ) {
	global $ht_test_options;
	return array_key_exists( $name, $ht_test_options ) ? $ht_test_options[ $name ] : $default;
}
function wp_check_invalid_utf8( $text, $strip = false ) {
	$text = (string) $text;
	if ( '' === $text ) {
		return '';
	}
	if ( 1 === preg_match( '/^./us', $text ) ) {
		return $text;
	}
	if ( $strip && function_exists( 'iconv' ) ) {
		$conv = @iconv( 'utf-8', 'utf-8//IGNORE', $text );
		return false !== $conv ? $conv : '';
	}
	return '';
}
function update_option( $name, $value, $autoload = null ) {
	global $ht_test_options;
	$old_value               = array_key_exists( $name, $ht_test_options ) ? $ht_test_options[ $name ] : false;
	$ht_test_options[ $name ] = $value;
	do_action( "update_option_{$name}", $old_value, $value, $name );
	do_action( 'updated_option', $name, $old_value, $value );
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	global $ht_test_options;
	if ( array_key_exists( $name, $ht_test_options ) ) {
		return false;
	}
	$ht_test_options[ $name ] = $value;
	do_action( "add_option_{$name}", $name, $value );
	do_action( 'added_option', $name, $value );
	return true;
}
function delete_option( $name ) {
	global $ht_test_options;
	unset( $ht_test_options[ $name ] );
	do_action( 'deleted_option', $name );
	return true;
}
function wp_upload_dir() {
	global $tmp_base;
	return array(
		'path'    => $tmp_base . '/uploads',
		'basedir' => $tmp_base . '/uploads',
		'url'     => 'https://example.test/wp-content/uploads',
		'baseurl' => 'https://example.test/wp-content/uploads',
	);
}
function wp_get_upload_dir() {
	return wp_upload_dir();
}
function wp_unique_filename( $dir, $filename ) {
	$ext  = pathinfo( $filename, PATHINFO_EXTENSION );
	$name = pathinfo( $filename, PATHINFO_FILENAME );
	$cand = $filename;
	$n    = 1;
	while ( file_exists( trailingslashit( $dir ) . $cand ) ) {
		$cand = $name . '-' . $n . ( '' !== $ext ? '.' . $ext : '' );
		$n++;
	}
	return $cand;
}
function wp_tempnam( $filename = '' ) {
	global $tmp_base;
	return tempnam( $tmp_base, 'htt' );
}
function wp_remote_get( $url, $args = array() ) {
	global $ht_test_remote_res;
	return $ht_test_remote_res;
}
function wp_safe_remote_get( $url, $args = array() ) {
	return wp_remote_get( $url, $args );
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_remote_retrieve_response_code( $res ) { return isset( $res['response']['code'] ) ? (int) $res['response']['code'] : 0; }
function wp_remote_retrieve_body( $res ) { return isset( $res['body'] ) ? (string) $res['body'] : ''; }
function wp_check_filetype( $filename ) {
	$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
	$map = array( 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp' );
	return array( 'ext' => $ext, 'type' => isset( $map[ $ext ] ) ? $map[ $ext ] : false );
}
function wp_date( $format, $ts = null ) { return gmdate( $format, null === $ts ? time() : (int) $ts ); }
function current_time( $type ) { return ( 'timestamp' === $type ) ? time() : gmdate( 'Y-m-d H:i:s' ); }
function wp_next_scheduled( $hook ) { global $ht_test_crons; return isset( $ht_test_crons[ $hook ] ) ? $ht_test_crons[ $hook ] : false; }
function wp_schedule_event( $ts, $recurrence, $hook ) { global $ht_test_crons; $ht_test_crons[ $hook ] = $ts; return true; }
function wp_clear_scheduled_hook( $hook ) { global $ht_test_crons; unset( $ht_test_crons[ $hook ] ); }
function get_posts( $args ) {
	global $ht_test_get_posts_cb;
	return $ht_test_get_posts_cb ? call_user_func( $ht_test_get_posts_cb, $args ) : array();
}
function wp_delete_post( $id, $force = false ) {
	global $ht_test_wp_delete_post_cb;
	return $ht_test_wp_delete_post_cb ? call_user_func( $ht_test_wp_delete_post_cb, $id, $force ) : true;
}
function get_comments( $args ) {
	global $ht_test_get_comments_cb;
	return $ht_test_get_comments_cb ? call_user_func( $ht_test_get_comments_cb, $args ) : array();
}
function wp_delete_comment( $id, $force = false ) {
	global $ht_test_wp_delete_comm_cb;
	return $ht_test_wp_delete_comm_cb ? call_user_func( $ht_test_wp_delete_comm_cb, $id, $force ) : true;
}
function wp_count_comments() { global $ht_test_comment_counts; return $ht_test_comment_counts; }
function get_attached_file( $id ) {
	global $ht_test_attached_files;
	return isset( $ht_test_attached_files[ $id ] ) ? $ht_test_attached_files[ $id ] : '';
}
function wp_delete_attachment( $id, $force = false ) {
	global $ht_test_delete_attach_cb;
	return $ht_test_delete_attach_cb ? call_user_func( $ht_test_delete_attach_cb, $id, $force ) : true;
}
function wp_get_attachment_metadata( $id ) {
	global $ht_test_attachment_meta;
	return isset( $ht_test_attachment_meta[ $id ] ) ? $ht_test_attachment_meta[ $id ] : array();
}
function wp_update_attachment_metadata( $id, $meta ) {
	global $ht_test_attachment_meta, $ht_test_updated_meta_calls;
	$ht_test_attachment_meta[ $id ] = $meta;
	$ht_test_updated_meta_calls[]   = $id;
	return true;
}
function get_intermediate_image_sizes() { return array( 'thumbnail', 'medium' ); }
function horsetools_logo() { echo 'LOGO'; }
function horsetools_health_card() {}
function horsetools_save_url() { return admin_url( 'admin-post.php' ); }
function horsetools_save_fields() { echo '<input type="hidden" name="action" value="horsetools_save">'; }
function add_submenu_page() {}

class HT_M2_Mock_WPDB {
	public $posts   = 'wp_posts';
	public $queries = array();
	public function prepare( $query ) {
		$args = func_get_args();
		array_shift( $args );
		$i = 0;
		return preg_replace_callback(
			'/%(?:s|d)/',
			function ( $m ) use ( &$args, &$i ) {
				$v = isset( $args[ $i ] ) ? $args[ $i ] : '';
				$i++;
				if ( '%d' === $m[0] ) {
					return (string) (int) $v;
				}
				return "'" . addslashes( (string) $v ) . "'";
			},
			$query
		);
	}
	public function get_var( $q ) {
		$this->queries[] = $q;
		return 0;
	}
}
global $wpdb;
$wpdb = new HT_M2_Mock_WPDB();

// Load core registry/ui + M2 modules with all feature flags active
global $horsetools_options;
$horsetools_options = array(
	'speed'        => 1,
	'speed-off1'   => 1,
	'speed-off2'   => 1,
	'speed-off3'   => 1,
	'speed-off4'   => 1,
	'speed-data1'  => 1,
	'speed-data11' => '0',
	'speed-data2'  => 1,
	'speed-data21' => '5',
	'speed-lazy1'  => 1,
	'speed-defer1' => 1,
	'speed-delay1' => 1,
	'speed-pre1'   => 1,
	'speed-pre-hosts'    => "fonts.gstatic.com\njavascript:alert(1)\nhttps://cdn.example.test/path",
	'speed-preload1'     => 1,
	'speed-preload-urls' => "https://example.test/hero.webp\njavascript:alert(1)\nhttps://example.test/font.woff2",
	'speed-acss1'  => 1,
	'speed-zip1'   => 1,
	'speed-zip12'  => 1,
	'speed-zip13'  => 1,
	'speed-zip14'  => 1,
	'speed-zip16'  => 1,
	'media'        => 1,
	'media-title1' => 1,
	'media-up2'    => 1,
	'media-up21'   => '5',
	'media-up3'    => 1,
	'media-zip1'   => 1,
	'media-zip11'  => 75,
	'media-zip12'  => 1,
	'media-zip2'   => 1,
	'media-zip21'  => 100,
	'media-zip22'  => 100,
	'media-webp1'  => 1,
	'media-webp11' => 75,
	'media-avif1'  => 1,
	'media-avif2'  => 1,
	'media-avif21' => 70,
	'media-cutop1' => 1,
	'media-cutop14'=> 60,
	'media-cutop-c1'=> 'rgba(10, 20, 30, 0.5)',
	'media-logo1'  => 1,
	'media-logo12' => 'Center',
	'media-logo14' => 60,
);
$ht_test_options['horsetools_settings']        = $horsetools_options;
$ht_test_options['horsetools_extend_settings'] = array( 'clean' => 1 );

if ( ! defined( 'HORSETOOLS_SCOPE_FIELD' ) ) {
	define( 'HORSETOOLS_SCOPE_FIELD', '__ht_scope' );
}
require_once $root . '/inc/registry.php';
require_once $root . '/inc/http.php';
require_once $root . '/inc/ui.php';
require_once $root . '/inc/speed.php';
require_once $root . '/inc/media.php';
require_once $root . '/inc/clean.php';
require_once $root . '/main/group.php';
require_once $root . '/main/clean.php';
require_once $root . '/main/speed.php';

function ht_m2_call_ajax( $fn ) {
	global $ht_test_nonce_calls, $ht_test_wp_die_count;
	$ht_test_nonce_calls  = array();
	$ht_test_wp_die_count = 0;
	try {
		call_user_func( $fn );
		return array( 'returned' => true, 'nonce_calls' => $ht_test_nonce_calls, 'die_count' => $ht_test_wp_die_count );
	} catch ( HT_M2_Json_Exception $e ) {
		return array(
			'success'     => $e->success,
			'data'        => $e->data,
			'status'      => $e->status,
			'nonce_calls' => $ht_test_nonce_calls,
			'die_count'   => $ht_test_wp_die_count,
		);
	} catch ( HT_M2_WpDie_Exception $e ) {
		return array(
			'wp_die'      => $e->getMessage(),
			'nonce_calls' => $ht_test_nonce_calls,
			'die_count'   => $ht_test_wp_die_count,
		);
	}
}

echo "=== KIỂM THỬ MILESTONE 2 (SPEED, MEDIA & DATABASE CLEANUP) ===\n\n";

/* ===========================================================================
 * 1. SPEED MODULE
 * ========================================================================= */
echo "1. Speed Module (inc/speed.php, main/speed.php, main/page/1speed.php)\n";

// 1a. horsetools_speed_scanjs_ajax cap-before-nonce + 403 JSON + HTML scan
$ht_test_caps['manage_options'] = false;
$ht_test_nonce_valid            = false;
$r = ht_m2_call_ajax( 'horsetools_speed_scanjs_ajax' );
eq( $r['success'], false, 'scanjs: non-admin rejected' );
eq( $r['status'], 403, 'scanjs: non-admin receives HTTP 403' );
eq( count( $r['nonce_calls'] ), 0, 'scanjs: capability checked BEFORE check_ajax_referer' );
eq( $r['die_count'], 0, 'scanjs: never calls wp_die()' );

$ht_test_caps['manage_options'] = true;
$r = ht_m2_call_ajax( 'horsetools_speed_scanjs_ajax' );
eq( $r['success'], false, 'scanjs: bad nonce rejected' );
eq( $r['status'], 403, 'scanjs: bad nonce receives HTTP 403' );
eq( $r['nonce_calls'][0]['die'], false, 'scanjs: check_ajax_referer passes $die = false' );
eq( $r['die_count'], 0, 'scanjs: bad nonce never calls wp_die()' );

$ht_test_nonce_valid = true;
$ht_test_remote_res  = array(
	'response' => array( 'code' => 200 ),
	'body'     => '<html><body>'
		. '<script src="https://cdn.other.test/app.js?a=1&amp;b=2"></script>'
		. '<script type="module" src="https://example.test/mod.js"></script>'
		. '<script type="application/ld+json">{"@type":"WebSite"}</script>'
		. '<script type="ht/delayed" data-ht-src="https://www.googletagmanager.com/gtag/js"></script>'
		. '<script>/* Tiếng Việt có dấu rất dài để test cắt chuỗi UTF-8 an toàn */ gtag("js", new Date());</script>'
		. '</body></html>',
);
$r = ht_m2_call_ajax( 'horsetools_speed_scanjs_ajax' );
eq( $r['success'], true, 'scanjs: valid HTML scan succeeds' );
eq( $r['data']['total'], 3, 'scanjs: ignores module & json-ld, finds 3 classic/delayed scripts' );
eq( $r['data']['scripts'][1]['delayed'], true, 'scanjs: detects ht/delayed script' );
ok( false !== json_encode( $r['data'] ), 'scanjs: UTF-8 multi-byte inline snippet encodes cleanly' );

$ht_test_remote_res = new WP_Error( 'http_err', 'Connection "refused" & blocked' );
$r = ht_m2_call_ajax( 'horsetools_speed_scanjs_ajax' );
eq( $r['success'], false, 'scanjs: WP_Error returns JSON error' );
ok( false === strpos( $r['data']['msg'], '&quot;' ), 'scanjs: JSON error msg is plain text (no esc_html__ entities)' );

// Regression (Defect 5): non-UTF-8 byte 0xE9 in scraped inline script must still JSON-encode cleanly
$ht_test_remote_res = array(
	'response' => array( 'code' => 200 ),
	'body'     => "<html><body><script>var caf\xE9 = 1;</script></body></html>",
);
$r_bad_utf8 = ht_m2_call_ajax( 'horsetools_speed_scanjs_ajax' );
eq( $r_bad_utf8['success'], true, 'scanjs: non-UTF-8 byte in inline script succeeds' );
eq( $r_bad_utf8['data']['total'], 1, 'scanjs: non-UTF-8 inline script is still listed' );
ok( false !== wp_json_encode( $r_bad_utf8['data'] ), 'scanjs: scrubbed non-UTF-8 inline snippet encodes via wp_json_encode' );

// 1b. horsetools_defer_blocked_handles live invalidation & extra[after] mutation
class HT_M2_FakeScript {
	public $deps;
	public $extra = array();
	public function __construct( $deps = array() ) { $this->deps = $deps; }
}
class HT_M2_FakeScripts {
	public $registered = array();
	public $queue      = array();
	public $inline     = array();
	public function get_data( $handle, $key ) {
		if ( isset( $this->registered[ $handle ]->extra[ $key ] ) && ! empty( $this->registered[ $handle ]->extra[ $key ] ) ) {
			return $this->registered[ $handle ]->extra[ $key ];
		}
		return ( isset( $this->inline[ $handle ] ) && in_array( $key, $this->inline[ $handle ], true ) ) ? 'x' : false;
	}
}
$s = new HT_M2_FakeScripts();
$s->registered = array(
	'lib'  => new HT_M2_FakeScript(),
	'app'  => new HT_M2_FakeScript( array( 'lib' ) ),
	'solo' => new HT_M2_FakeScript(),
);
$s->inline = array( 'app' => array( 'after' ) );
$ht_test_scripts = $s;
$b1 = horsetools_defer_blocked_handles();
ok( isset( $b1['lib'] ) && ! isset( $b1['solo'] ), 'defer_blocked_handles: blocks dependency of inline script' );
// Mutate inline in place without changing object/count -> reflects immediately
$s->inline = array();
$b2 = horsetools_defer_blocked_handles();
eq( $b2, array(), 'defer_blocked_handles: reflects cleared inline state immediately without stale cache' );
// Regression (Defect 4): mutating registered[$h]->extra['after'] in place on already-queued handle
$s->registered['dep-f'] = new HT_M2_FakeScript();
$s->registered['app-f'] = new HT_M2_FakeScript( array( 'dep-f' ) );
$s->queue = array( 'dep-f', 'app-f' );
$b_before = horsetools_defer_blocked_handles();
ok( ! isset( $b_before['dep-f'] ), 'defer_blocked_handles: dep-f initially deferrable before inline added' );
$s->registered['app-f']->extra['after'] = array( 'inline();' );
$b_after = horsetools_defer_blocked_handles();
ok( isset( $b_after['dep-f'] ), 'defer_blocked_handles: mutating extra[after] in place blocks dep-f immediately' );
$speed_php_src = str_replace( "\r\n", "\n", file_get_contents( $root . '/inc/speed.php' ) );
ok( 1 === preg_match( '/\n\tfunction horsetools_defer_blocked_handles\(\).*?\n\t\}\n/s', $speed_php_src ), 'inc/speed.php preserves exact tab-indented signature expected by test-recaptcha-keys.php' );

$tag_ok = horsetools_defer_scripts( "<SCRIPT src='https://example.test/solo.js'></SCRIPT>", 'solo' );
ok( false !== stripos( $tag_ok, ' defer ' ), 'defer_scripts: adds defer case-insensitively to eligible external script' );
$tag_jq = horsetools_defer_scripts( "<script src='https://example.test/jquery.min.js'></script>", 'jquery' );
ok( false === stripos( $tag_jq, ' defer' ), 'defer_scripts: never defers jquery' );

// 1c. HTML OB Minifier guards, doctype & SVG/script/pre/textarea safety
eq( horsetools_minify_html_output( '<?xml version="1.0"?><root><a /></root>' ), '<?xml version="1.0"?><root><a /></root>', 'minify: skips XML' );
eq( horsetools_minify_html_output( '{"hello": "world   spaces"}' ), '{"hello": "world   spaces"}', 'minify: skips JSON object' );
eq( horsetools_minify_html_output( '[1, 2, "a   b"]' ), '[1, 2, "a   b"]', 'minify: skips JSON array' );
$html_in = "<!DOCTYPE HTML>\n<html><body><br /><svg viewBox=\"0 0 10 10\"><path d=\"M0 0\" /></svg><a href=\"https://example.test/about\">x</a></body></html>";
$html_out = horsetools_minify_html_output( $html_in );
ok( false !== strpos( $html_out, '<br>' ) && false === strpos( $html_out, '<br />' ), 'minify: speed-zip13 strips /> from HTML void tag under uppercase DOCTYPE' );
ok( false !== strpos( $html_out, '<path d="M0 0" />' ), 'minify: preserves self-closing SVG <path ... /> under speed-zip13' );
ok( false !== strpos( $html_out, 'href="/about"' ), 'minify: speed-zip14 strips home_url host' );

// Regression (Defect 1): HTML4 / XHTML doctypes must NOT be classified as HTML5
$html4_in  = '<!-- c --><!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd"><html><body><br /></body></html>';
$html4_out = horsetools_minify_html_output( $html4_in );
ok( false !== strpos( $html4_out, '<br />' ), 'minify: HTML4 doctype keeps <br /> intact under speed-zip13' );
$xhtml_in  = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd"><html><body><br /></body></html>';
$xhtml_out = horsetools_minify_html_output( $xhtml_in );
ok( false !== strpos( $xhtml_out, '<br />' ), 'minify: XHTML doctype keeps <br /> intact under speed-zip13' );

// Regression (Defect 2): multiline HTML comments stripped when speed-zip16 (UTF-8) is enabled
$multi_in  = "<!DOCTYPE html><html><body><!-- multi\nline\ncomment --><!--[if IE]>keep<![endif]--><p>ok</p></body></html>";
$multi_out = horsetools_minify_html_output( $multi_in );
ok( false === strpos( $multi_out, 'multi' ) && false !== strpos( $multi_out, '<!--[if IE]>keep<![endif]-->' ), 'minify: speed-zip16 strips multiline HTML comments while keeping conditional comments' );

// Regression (Defect 3): cross-tag sentinel collision inside <script>, nested <svg>, <pre>, <textarea>
$cross1_in  = "<!DOCTYPE html><html><body><script>var s = '<svg><path /></svg>'; var x = 1; /* block */</script></body></html>";
$cross1_out = horsetools_minify_html_output( $cross1_in );
ok( false === strpos( $cross1_out, '/* block */' ) && false !== strpos( $cross1_out, '<svg><path /></svg>' ), 'minify: </svg> inside <script> does not block JS comment stripping' );
$cross2_in  = "<!DOCTYPE html><html><body><script>var a = '<svg></svg>'; var b = '  <br />  ';</script></body></html>";
$cross2_out = horsetools_minify_html_output( $cross2_in );
ok( false !== strpos( $cross2_out, "'  <br />  '" ), 'minify: </svg> inside <script> does not expose JS string literal to HTML tag/whitespace rewriting' );
$nested_svg_in  = '<!DOCTYPE html><html><body><svg><svg><path d="M0 0" /></svg></svg><pre>  keep   spaces' . "\t" . '<br />  </pre><textarea>  keep   ta' . "\t" . '<br />  </textarea><br /></body></html>';
$nested_svg_out = horsetools_minify_html_output( $nested_svg_in );
ok( false !== strpos( $nested_svg_out, '<path d="M0 0" />' ), 'minify: preserves nested <svg> content' );
ok( false !== strpos( $nested_svg_out, "<pre>  keep   spaces\t<br />  </pre>" ), 'minify: preserves <pre> whitespace, tabs and <br />' );
ok( false !== strpos( $nested_svg_out, "<textarea>  keep   ta\t<br />  </textarea>" ), 'minify: preserves <textarea> whitespace, tabs and <br />' );
ok( false !== strpos( $nested_svg_out, '</textarea><br></body>' ), 'minify: still strips outer HTML5 <br /> after protected blocks' );
$style_cross_in  = '<!DOCTYPE html><html><body><style>.a::before { content: "</svg>"; } /* c */</style><script data-gt="a>b">var x = \'  <br />  \';</script><br /></body></html>';
$style_cross_out = horsetools_minify_html_output( $style_cross_in );
ok( false === strpos( $style_cross_out, '/* c */' ) && false !== strpos( $style_cross_out, '</svg>' ), 'minify: </svg> inside <style> does not break CSS comment stripping' );
ok( false !== strpos( $style_cross_out, "'  <br />  '" ) && false !== strpos( $style_cross_out, '</script><br></body>' ), 'minify: quoted > in <script> opening attribute keeps script protected and minifies trailing <br />' );

// 1d. Revisions limit ('0' support + numeric fallback), lazyload, async CSS, delay, hints
eq( horsetools_limit_post_revisions( 10, null ), 0, 'limit_post_revisions: supports string "0" cleanly' );
$horsetools_options['speed-data11'] = 'not-a-number';
eq( horsetools_limit_post_revisions( 10, null ), 3, 'limit_post_revisions: non-numeric falls back to 3' );
eq( horsetools_native_lazyload_content( array( 'not-string' ) ), array( 'not-string' ), 'native_lazyload_content: non-string guarded' );
ok( false !== strpos( horsetools_native_lazyload_content( '<img src="a.jpg">' ), 'decoding="async"' ), 'native_lazyload_content: adds decoding="async"' );

$acss_tag = horsetools_async_css( '<link rel="stylesheet" href="https://example.test/a.css" media="screen">', 'a', 'https://example.test/a.css', "screen and (min-width:1px)$1'\"test" );
ok( false !== strpos( $acss_tag, '$1' ) && false !== strpos( $acss_tag, '<noscript>' ), 'async_css: escapes $restore without preg_replace backreference corruption' );

$delayed_html = horsetools_delay_transform( '<html><body><script src="https://www.googletagmanager.com/gtag/js" nonce="abc"></script><script data-ht-no-delay src="https://example.test/keep.js"></script></body></html>' );
ok( false !== strpos( $delayed_html, 'type="ht/delayed"' ) && false !== strpos( $delayed_html, 'data-ht-delay-loader nonce="abc"' ), 'delay_transform: delays tracker and forwards CSP nonce to loader' );
ok( false !== strpos( $delayed_html, 'data-ht-no-delay src="https://example.test/keep.js"' ), 'delay_transform: leaves data-ht-no-delay untouched' );

ob_start();
horsetools_preconnect_hints();
$pre_html = ob_get_clean();
ok( false !== strpos( $pre_html, 'https://fonts.gstatic.com' ) && false === strpos( $pre_html, 'javascript:' ), 'preconnect_hints: allows https and strips javascript: scheme' );

ob_start();
horsetools_preload_assets();
$preload_html = ob_get_clean();
ok( false !== strpos( $preload_html, 'as="image"' ) && false !== strpos( $preload_html, 'as="font"' ) && false === strpos( $preload_html, 'javascript:' ), 'preload_assets: emits valid hints and skips unsafe schemes' );

/* ===========================================================================
 * 2. MEDIA MODULE
 * ========================================================================= */
echo "\n2. Media Module (inc/media.php, main/page/5media.php)\n";

// 2a. toRGBA
eq( horsetools_toRGBA( '#ff0080' ), array( 255, 0, 128, 0 ), 'toRGBA: parses 6-digit hex' );
eq( horsetools_toRGBA( '#f08' ), array( 255, 0, 136, 0 ), 'toRGBA: parses 3-digit hex' );
eq( horsetools_toRGBA( 'rgba(10, 20, 30, 0.5)' ), array( 10, 20, 30, 64 ), 'toRGBA: parses rgba()' );
eq( horsetools_toRGBA( 'invalid-color' ), array( 0, 0, 0, 0 ), 'toRGBA: malformed input returns [0,0,0,0]' );

// 2b. 8-bit PNG -> 32-bit PNG
$pal_png = $tmp_base . '/uploads/pal8.png';
$im8 = imagecreate( 20, 20 );
$bg8 = imagecolorallocate( $im8, 0, 0, 0 );
imagecolortransparent( $im8, $bg8 );
$fg8 = imagecolorallocate( $im8, 200, 10, 10 );
imagefilledrectangle( $im8, 4, 4, 15, 15, $fg8 );
imagepng( $im8, $pal_png );
imagedestroy( $im8 );
horsetools_png_8bit_to_32bit( array( 'tmp_name' => $pal_png, 'type' => 'image/png' ) );
$im_check = imagecreatefrompng( $pal_png );
ok( imageistruecolor( $im_check ), 'png_8bit_to_32bit: converts palette 8-bit PNG to truecolor 32-bit' );
imagedestroy( $im_check );

// 2c. PNG -> JPG with white alpha composite, collision handling & URL update
$alpha_png = $tmp_base . '/uploads/alpha-test.png';
$im_a = imagecreatetruecolor( 30, 30 );
imagealphablending( $im_a, false );
imagesavealpha( $im_a, true );
$trans = imagecolorallocatealpha( $im_a, 0, 0, 0, 127 );
imagefilledrectangle( $im_a, 0, 0, 29, 29, $trans );
$blue = imagecolorallocatealpha( $im_a, 0, 0, 255, 0 );
imagefilledrectangle( $im_a, 10, 10, 19, 19, $blue );
imagepng( $im_a, $alpha_png );
imagedestroy( $im_a );
// Pre-create collision target alpha-test.jpg
file_put_contents( $tmp_base . '/uploads/alpha-test.jpg', 'existing' );

$up_jpg = horsetools_convert_png_to_jpg( array(
	'file' => $alpha_png,
	'url'  => 'https://example.test/wp-content/uploads/alpha-test.png',
	'type' => 'image/png',
) );
eq( basename( $up_jpg['file'] ), 'alpha-test-1.jpg', 'convert_png_to_jpg: uses wp_unique_filename on collision' );
eq( $up_jpg['url'], 'https://example.test/wp-content/uploads/alpha-test-1.jpg', 'convert_png_to_jpg: updates $upload[url]' );
eq( $up_jpg['type'], 'image/jpeg', 'convert_png_to_jpg: sets mime type image/jpeg' );
ok( ! file_exists( $alpha_png ) && file_exists( $up_jpg['file'] ), 'convert_png_to_jpg: removes original PNG after JPG write succeeds' );
$im_jpg = imagecreatefromjpeg( $up_jpg['file'] );
$tl = imagecolorsforindex( $im_jpg, imagecolorat( $im_jpg, 0, 0 ) );
ok( $tl['red'] > 245 && $tl['green'] > 245 && $tl['blue'] > 245, 'convert_png_to_jpg: composites transparent PNG background onto white (not black)' );
imagedestroy( $im_jpg );

// 2d. JPEG compression & Resize
horsetools_image_compression( array( 'tmp_name' => $up_jpg['file'] ) );
ok( file_exists( $up_jpg['file'] ) && filesize( $up_jpg['file'] ) > 0, 'image_compression: compresses JPEG cleanly' );

$big_png = $tmp_base . '/uploads/big.png';
$im_big  = imagecreatetruecolor( 240, 120 );
imagepng( $im_big, $big_png );
imagedestroy( $im_big );
horsetools_image_resize( array( 'tmp_name' => $big_png ) );
$sz_after = getimagesize( $big_png );
eq( array( $sz_after[0], $sz_after[1] ), array( 100, 50 ), 'image_resize: scales 240x120 down to 100x50 preserving aspect ratio' );

// 2e. WebP conversion (including .JFIF uppercase & URL update)
if ( function_exists( 'imagewebp' ) ) {
	$jfif_src = $tmp_base . '/uploads/photo.JFIF';
	$im_j     = imagecreatetruecolor( 40, 40 );
	imagejpeg( $im_j, $jfif_src, 90 );
	imagedestroy( $im_j );
	$up_webp = horsetools_convert_to_webp( array(
		'file' => $jfif_src,
		'url'  => 'https://example.test/wp-content/uploads/photo.JFIF',
		'type' => 'image/jpeg',
	) );
	eq( basename( $up_webp['file'] ), 'photo.webp', 'convert_to_webp: handles uppercase .JFIF extension' );
	eq( $up_webp['url'], 'https://example.test/wp-content/uploads/photo.webp', 'convert_to_webp: updates $upload[url]' );
	eq( $up_webp['type'], 'image/webp', 'convert_to_webp: sets image/webp mime' );
	ok( ! file_exists( $jfif_src ) && file_exists( $up_webp['file'] ), 'convert_to_webp: deletes original after WebP write' );
} else {
	ok( true, 'convert_to_webp: imagewebp unavailable in this build (skipped)' );
}

// 2f. AVIF safe fallback on PHP 7.3.4 (or real encode on PHP 8.1+ with AVIF)
$avif_in = array( 'file' => $up_jpg['file'], 'url' => $up_jpg['url'], 'type' => 'image/jpeg' );
$avif_out = horsetools_convert_to_avif( $avif_in );
if ( ! function_exists( 'imageavif' ) ) {
	eq( $avif_out, $avif_in, 'convert_to_avif: safely no-ops and preserves upload when imageavif is absent' );
} else {
	ok( isset( $avif_out['file'] ), 'convert_to_avif: returns valid upload array' );
}

// 2g. GD IMG_FILTER_COLORIZE equivalence & Border / Watermark application
$c1 = imagecreatetruecolor( 3, 1 );
imagealphablending( $c1, false );
imagesavealpha( $c1, true );
imagesetpixel( $c1, 0, 0, imagecolorallocatealpha( $c1, 200, 100, 50, 0 ) );
imagesetpixel( $c1, 1, 0, imagecolorallocatealpha( $c1, 200, 100, 50, 40 ) );
imagesetpixel( $c1, 2, 0, imagecolorallocatealpha( $c1, 0, 0, 0, 127 ) );
$delta = intval( 127 * ( 100 - 60 ) / 100 );
imagefilter( $c1, IMG_FILTER_COLORIZE, 0, 0, 0, $delta );
$p0 = imagecolorsforindex( $c1, imagecolorat( $c1, 0, 0 ) );
$p1 = imagecolorsforindex( $c1, imagecolorat( $c1, 1, 0 ) );
$p2 = imagecolorsforindex( $c1, imagecolorat( $c1, 2, 0 ) );
eq( array( $p0['alpha'], $p1['alpha'], $p2['alpha'] ), array( 50, 90, 127 ), 'IMG_FILTER_COLORIZE matches legacy pixel-loop alpha math exactly' );
imagedestroy( $c1 );

$frame_file = $tmp_base . '/uploads/frame.png';
$im_f = imagecreatetruecolor( 50, 50 );
imagealphablending( $im_f, false );
imagesavealpha( $im_f, true );
imagefilledrectangle( $im_f, 0, 0, 49, 49, imagecolorallocatealpha( $im_f, 255, 0, 0, 60 ) );
imagepng( $im_f, $frame_file );
imagedestroy( $im_f );

$target_img = $tmp_base . '/uploads/target-220.png';
$im_t = imagecreatetruecolor( 220, 220 );
imagefilledrectangle( $im_t, 0, 0, 219, 219, imagecolorallocate( $im_t, 50, 100, 150 ) );
imagepng( $im_t, $target_img );
imagedestroy( $im_t );

horsetools_apply_add_borderimg( $target_img, $frame_file );
ok( file_exists( $target_img ) && filesize( $target_img ) > 0, 'apply_add_borderimg: renders frame + tint + opacity via IMG_FILTER_COLORIZE' );

$small_img = $tmp_base . '/uploads/small-100.png';
$im_s = imagecreatetruecolor( 100, 100 );
imagepng( $im_s, $small_img );
imagedestroy( $im_s );
$small_before = md5_file( $small_img );
horsetools_apply_watermark( $small_img, $frame_file, '' );
eq( md5_file( $small_img ), $small_before, 'apply_watermark: skips images shorter than 200px' );

$wm_before = md5_file( $target_img );
horsetools_apply_watermark( $target_img, $frame_file, '' );
ok( md5_file( $target_img ) !== $wm_before, 'apply_watermark: composites image watermark on >=200px image' );

// 2h. SVG sanitization & remote-ref stripping
$dirty_svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="https://tracker.evil/px.png" /><use href="#ok" /></svg>';
$stripped_svg = horsetools_svg_strip_remote_refs( $dirty_svg );
ok( false === strpos( $stripped_svg, 'tracker.evil' ) && false !== strpos( $stripped_svg, '#ok' ), 'svg_strip_remote_refs: strips remote URLs while keeping fragment #ok' );

$ht_test_caps['manage_options'] = false;
$svg_rej = horsetools_check_svg_upload( array( 'name' => 'icon.svg', 'tmp_name' => $target_img, 'type' => 'image/svg+xml' ) );
ok( ! empty( $svg_rej['error'] ), 'check_svg_upload: rejects non-admin SVG upload' );
$ht_test_caps['manage_options'] = true;

// 2i. Admin-bar toggle AJAX handler
$ht_test_caps['manage_options'] = false;
$ht_test_nonce_valid            = false;
$r = ht_m2_call_ajax( 'horsetools_handletoggle_watermark' );
eq( $r['status'], 403, 'toggle_watermark: non-admin receives 403 JSON' );
eq( count( $r['nonce_calls'] ), 0, 'toggle_watermark: capability checked before nonce' );

$ht_test_caps['manage_options'] = true;
$r = ht_m2_call_ajax( 'horsetools_handletoggle_watermark' );
eq( $r['status'], 403, 'toggle_watermark: bad nonce receives 403 JSON' );
eq( $r['nonce_calls'][0]['die'], false, 'toggle_watermark: check_ajax_referer uses $die = false' );

$ht_test_nonce_valid = true;
$_POST['enabled']    = 'true';
$_POST['option_key'] = 'not_allowed';
$r = ht_m2_call_ajax( 'horsetools_handletoggle_watermark' );
eq( $r['status'], 400, 'toggle_watermark: rejects non-allowlisted option key with 400' );

$_POST['option_key'] = 'media-zip1';
$r = ht_m2_call_ajax( 'horsetools_handletoggle_watermark' );
eq( $r['success'], true, 'toggle_watermark: updates allowlisted option key' );
unset( $_POST['enabled'], $_POST['option_key'] );

// 2j. main/page/5media.php & main/page/1speed.php invariants
$media_ui = file_get_contents( $root . '/main/page/5media.php' );
ok( false !== strpos( $media_ui, 'htwBoxes' ), '5media.php preserves htwBoxes' );
ok( false === strpos( $media_ui, 'sanitize_text_field(' ), '5media.php no longer uses sanitize_text_field for HTML escaping' );
ok( false !== strpos( $media_ui, 'type="button" class="ht-selec"' ), '5media.php adds type="button" on .ht-selec buttons' );
ok( false !== strpos( $media_ui, 'id="ht-media-frame-url"' ) && false !== strpos( $media_ui, 'id="ht-media-logo-url"' ), '5media.php uses unique media URL input IDs' );

$speed_ui = file_get_contents( $root . '/main/page/1speed.php' );
ok( false !== strpos( $speed_ui, 'id="check1"' ), '1speed.php preserves id="check1" for inc/health.php' );
ok( false !== strpos( $speed_ui, 'data-ht-parent="ht-main-speed-defer1"' ), '1speed.php adds data-ht-parent to speed-defer-exclude' );
ok( false === strpos( $speed_ui, 'box.innerHTML' ), '1speed.php removes box.innerHTML XSS sink' );

/* ===========================================================================
 * 3. DATABASE CLEANUP MODULE
 * ========================================================================= */
echo "\n3. Database Cleanup Module (inc/clean.php, main/clean.php, sp-clean1..4.php)\n";

// 3a. ALL 11 AJAX handlers enforce cap-before-nonce and return 403 JSON without wp_die()
$clean_handlers = array(
	'horsetools_delete_post_revisions',
	'horsetools_delete_auto_drafts',
	'horsetools_delete_all_trashed_posts',
	'horsetools_del_comments_pend_ajax',
	'horsetools_del_comments_spam_ajax',
	'horsetools_del_comments_trash_ajax',
	'horsetools_del_comments_link_ajax',
	'horsetools_delete_404_attachments',
	'horsetools_delete_404_thumbnails',
	'horsetools_delete_images_by_size_callback',
	'horsetools_clean_preview_ajax',
);
foreach ( $clean_handlers as $cb ) {
	$ht_test_caps['manage_options'] = false;
	$ht_test_nonce_valid            = false;
	$r1 = ht_m2_call_ajax( $cb );
	eq( $r1['success'], false, "$cb: non-admin fails" );
	eq( $r1['status'], 403, "$cb: non-admin returns HTTP 403" );
	eq( count( $r1['nonce_calls'] ), 0, "$cb: checks capability BEFORE nonce" );
	eq( $r1['die_count'], 0, "$cb: non-admin never calls wp_die()" );

	$ht_test_caps['manage_options'] = true;
	$r2 = ht_m2_call_ajax( $cb );
	eq( $r2['success'], false, "$cb: bad nonce fails" );
	eq( $r2['status'], 403, "$cb: bad nonce returns HTTP 403" );
	eq( $r2['nonce_calls'][0]['die'], false, "$cb: uses check_ajax_referer(..., false)" );
	eq( $r2['die_count'], 0, "$cb: bad nonce never calls wp_die()" );
}

$ht_test_nonce_valid = true;
$_POST['size']       = '';
$r_nosize            = ht_m2_call_ajax( 'horsetools_delete_images_by_size_callback' );
eq( $r_nosize['status'], 400, 'delete_images_by_size: empty size returns HTTP 400 JSON' );
unset( $_POST['size'] );

// 3b. 30-day revision floor & site-TZ SQL cutoff
eq( horsetools_clean_revision_keep_days(), 30, 'clean_revision_keep_days defaults to 30' );
$win = horsetools_clean_revision_window();
eq( $win['date_query'][0]['before'], '30 days ago', 'clean_revision_window uses 30 days ago floor' );

$wpdb->queries = array();
horsetools_clean_count_revisions();
ok( ! empty( $wpdb->queries[0] ) && false === strpos( $wpdb->queries[0], 'NOW()' ) && 1 === preg_match( "/post_date < '\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}'/", $wpdb->queries[0] ), 'clean_count_revisions uses site-TZ timestamp string via $wpdb->prepare (no NOW())' );

add_filter( 'horsetools_clean_revision_keep_days', function () { return 0; } );
eq( horsetools_clean_revision_window(), array(), 'clean_revision_window returns empty array when floor filtered to 0' );
$ht_test_filters['horsetools_clean_revision_keep_days'] = array();

// 3c. Batch termination when deletions are blocked
$post_calls = 0;
$ht_test_get_posts_cb = function ( $args ) use ( &$post_calls ) {
	$post_calls++;
	if ( (int) $args['offset'] === 0 ) {
		return range( 1, 200 );
	}
	return array();
};
$ht_test_wp_delete_post_cb = function () { return false; }; // blocked
eq( horsetools_delete_posts_where( array( 'post_type' => 'revision' ) ), 0, 'delete_posts_where terminates cleanly when all 200 deletes are blocked' );
eq( $post_calls, 2, 'delete_posts_where advances offset past blocked batch and exits on empty page 2' );

$comm_calls = 0;
$ht_test_get_comments_cb = function ( $args ) use ( &$comm_calls ) {
	$comm_calls++;
	if ( 1 === $comm_calls ) {
		return range( 1, 200 ); // 200 deleted -> offset remains 0
	}
	if ( 2 === $comm_calls ) {
		return range( 201, 400 ); // 200 blocked -> offset advances by 200
	}
	return array();
};
$ht_test_wp_delete_comm_cb = function ( $id ) { return $id <= 200; };
eq( horsetools_delete_comments_by_status( 'spam' ), 200, 'delete_comments_by_status terminates even when batch 1 deletes 200 and batch 2 blocks all 200' );
eq( $comm_calls, 3, 'delete_comments_by_status queries page 3 with advanced offset and exits' );

// 3d. 404 thumbnail path fix (folder name == filename) & cropped thumbnail traversal rejection
$same_dir = $tmp_base . '/uploads/photo.jpg';
mkdir( $same_dir, 0777, true );
$base_img = $same_dir . '/photo.jpg';
$real_thumb = $same_dir . '/photo-150x150.jpg';
file_put_contents( $base_img, 'orig' );
file_put_contents( $real_thumb, 'thumb' );
$ht_test_get_posts_cb = function ( $args ) {
	return ( (int) $args['offset'] === 0 ) ? array( 55 ) : array();
};
$ht_test_attached_files[55]  = $base_img;
$ht_test_attachment_meta[55] = array(
	'file'  => 'photo.jpg/photo.jpg',
	'sizes' => array(
		'thumbnail' => array( 'file' => 'photo-150x150.jpg' ),
		'missing'   => array( 'file' => 'photo-300x300.jpg' ),
	),
);
$r404 = ht_m2_call_ajax( 'horsetools_delete_404_thumbnails' );
eq( $r404['data']['deleted_count'], 1, 'delete_404_thumbnails removes only the missing size even when parent folder equals filename' );
ok( isset( $ht_test_attachment_meta[55]['sizes']['thumbnail'] ) && ! isset( $ht_test_attachment_meta[55]['sizes']['missing'] ), 'delete_404_thumbnails keeps existing thumbnail metadata intact' );

$outside_secret = $tmp_base . '/outside-secret.txt';
file_put_contents( $outside_secret, 'do-not-delete' );
$ht_test_updated_meta_calls  = array();
$ht_test_attachment_meta[56] = array(
	'file'  => 'photo.jpg/photo.jpg',
	'sizes' => array(
		'evil_size' => array( 'file' => '../../outside-secret.txt' ),
		'other'     => array( 'file' => 'other.jpg' ),
	),
);
$del_unchanged = horsetools_delete_all_thumbnails( 56, 'nonexistent_size' );
eq( $del_unchanged, 0, 'delete_all_thumbnails returns 0 when size absent' );
eq( $ht_test_updated_meta_calls, array(), 'delete_all_thumbnails skips wp_update_attachment_metadata when unchanged' );

$del_evil = horsetools_delete_all_thumbnails( 56, 'evil_size' );
eq( $del_evil, 0, 'delete_all_thumbnails refuses path traversal outside uploads basedir' );
ok( file_exists( $outside_secret ), 'outside-secret.txt outside uploads basedir was NOT deleted' );

$del_valid = horsetools_delete_all_thumbnails( 55, 'thumbnail' );
eq( $del_valid, 1, 'delete_all_thumbnails deletes legitimate thumbnail inside uploads basedir' );
ok( ! file_exists( $real_thumb ), 'legitimate thumbnail file removed from disk' );

// 3e. Cron sync & runner
$ht_test_crons = array();
$ht_test_options['horsetools_clean_settings'] = array( 'cron-revisions' => 'daily' );
horsetools_opt_flush( 'clean' );
horsetools_clean_cron_sync();
ok( false !== wp_next_scheduled( 'horsetools_scheduled_clean' ), 'clean_cron_sync schedules daily hook when a target is enabled' );

$ht_test_options['horsetools_clean_settings'] = array( 'cron-revisions' => 'off' );
horsetools_opt_flush( 'clean' );
horsetools_clean_cron_sync();
eq( wp_next_scheduled( 'horsetools_scheduled_clean' ), false, 'clean_cron_sync clears hook when all targets are off' );

// Regression (Defect 6): update_option_horsetools_clean_settings fires BEFORE updated_option
// after an initial horsetools_opt('clean', ...) read has populated $horsetools_opt_cache
eq( horsetools_opt( 'clean', 'cron-revisions', 'off' ), 'off', 'clean_cron_sync regression: prime horsetools_opt cache with off' );
update_option( 'horsetools_clean_settings', array( 'cron-revisions' => 'daily' ) );
ok( false !== wp_next_scheduled( 'horsetools_scheduled_clean' ), 'clean_cron_sync schedules daily hook on update_option even when horsetools_opt cache held off' );

// Also verify add_option_horsetools_clean_settings hook order (add_option_... before added_option)
delete_option( 'horsetools_clean_settings' );
horsetools_clean_cron_sync();
eq( wp_next_scheduled( 'horsetools_scheduled_clean' ), false, 'clean_cron_sync clears hook after delete_option' );
eq( horsetools_opt( 'clean', 'cron-revisions', 'off' ), 'off', 'clean_cron_sync regression: prime horsetools_opt cache before add_option' );
add_option( 'horsetools_clean_settings', array( 'cron-revisions' => 'weekly' ) );
ok( false !== wp_next_scheduled( 'horsetools_scheduled_clean' ), 'clean_cron_sync schedules daily hook on add_option even when horsetools_opt cache was primed' );

$ht_test_options['horsetools_clean_settings'] = array( 'cron-comments_spam' => 'daily', 'cron-comments_links' => 'daily' );
horsetools_opt_flush( 'clean' );
$ht_test_get_comments_cb = function () { return array(); };
horsetools_scheduled_clean_run();
$cron_last = get_option( 'horsetools_clean_cron_last', array() );
ok( isset( $cron_last['comments_spam'] ) && ! isset( $cron_last['comments_links'] ), 'scheduled_clean_run records schedulable target and skips non-schedulable comments_links' );

// During search indexing, modal/JS must NOT be emitted and must NOT consume $rendered
horsetools_is_indexing( true );
ob_start();
horsetools_clean_modal_and_script();
$indexing_modal_html = ob_get_clean();
horsetools_is_indexing( false );
eq( $indexing_modal_html, '', 'horsetools_clean_modal_and_script skips output while horsetools_is_indexing() is true' );

// 3f. UI & Speed screen rendering (Clean modal/JS restored once outside .htbox and <form>)
$ht_test_options['horsetools_extend_settings'] = array( 'clean' => 1 );
ob_start();
horsetools_speed_page();
$speed_html = ob_get_clean();
eq( substr_count( $speed_html, 'id="ht-clean-confirm"' ), 1, 'horsetools_speed_page emits #ht-clean-confirm exactly once when clean is ON' );
ok( false !== strpos( $speed_html, 'horsetools_clean_preview' ), 'horsetools_speed_page emits Clean JS' );
ok( false !== strpos( $speed_html, 'id="del-media-thum"' ), 'horsetools_speed_page renders sp-clean3.php' );
$pos_form_end  = strrpos( $speed_html, '</form>' );
$pos_modal     = strpos( $speed_html, 'id="ht-clean-confirm"' );
ok( false !== $pos_form_end && false !== $pos_modal && $pos_modal > $pos_form_end, '#ht-clean-confirm renders outside <form> and .htbox tab panes' );

// Calling horsetools_clean_modal_and_script() again (e.g. admin_footer fallback) never duplicates
ob_start();
horsetools_clean_modal_and_script();
eq( ob_get_clean(), '', 'horsetools_clean_modal_and_script static guard prevents duplicate output' );

// Scope capture for sp-clean4.php cron-* fields
preg_match( '/name="horsetools_clean_settings\[__ht_scope\]"\s+value="([^"]*)"/', $speed_html, $scope_m );
$captured_clean_keys = ! empty( $scope_m[1] ) ? explode( ',', $scope_m[1] ) : array();
eq( count( $captured_clean_keys ), 5, 'horsetools_scope_print_all captures all 5 schedulable cron-* fields on Speed screen' );

// Check no .html('<span XSS sink in Clean JS
ok( false === strpos( $speed_html, ".html('<span" ), 'Clean JS uses safe DOM .text() instead of .html(<span...)' );
ok( false !== strpos( $speed_html, "prev('.edel, .edel2, .emed, .emed-thum')" ), 'Clean JS targets immediate sibling spinner (.prev) so media_thumbs_404 uses .emed-thum' );

// When clean module is OFF, modal/tabs are omitted
$ht_test_options['horsetools_extend_settings'] = array();
ob_start();
horsetools_speed_page();
$speed_no_clean = ob_get_clean();
eq( substr_count( $speed_no_clean, 'id="ht-clean-confirm"' ), 0, 'horsetools_speed_page omits #ht-clean-confirm when clean module is OFF' );

// Legacy main/clean.php & sp-clean1..4 invariants
$clean_php_src = file_get_contents( $root . '/main/clean.php' );
ok( false !== strpos( $clean_php_src, 'function horsetools_clean_modal_and_script()' ), 'main/clean.php extracts horsetools_clean_modal_and_script()' );
eq( preg_match( '/(?<![a-z0-9_])_e\s*\(/', $clean_php_src ), 0, 'main/clean.php escapes all translations with esc_html_e' );
foreach ( array( 'sp-clean1.php', 'sp-clean2.php', 'sp-clean3.php', 'sp-clean4.php' ) as $sec ) {
	$sec_src = file_get_contents( $root . '/main/section/' . $sec );
	eq( preg_match( '/(?<![a-z0-9_])_e\s*\(/', $sec_src ), 0, "$sec uses esc_html_e instead of _e" );
	ok( false === strpos( $sec_src, 'global $horsetools_clean_options' ), "$sec removes unused global \$horsetools_clean_options" );
}

echo "\n--------------------------------------------------------\n";
echo "  Kết quả: $pass đạt, $fail hỏng\n\n";
exit( $fail > 0 ? 1 : 0 );
