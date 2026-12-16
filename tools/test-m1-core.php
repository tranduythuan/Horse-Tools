<?php
/**
 * Milestone 1 Regression Suite:
 * - inc/sanitize.php, inc/save.php, inc/css.php, inc/registry.php
 * - main/export.php (legacy 'clean' map, per-group sanitizers, __ht_scope stripping, undo)
 * - inc/ui.php (indexing flag, pre-indexed labels, cache extend key, JSON_HEX_TAG)
 * - uninstall.php (all options, postmeta, usermeta, transients, crons, directories)
 * - Structural & escaping invariants across M1 files
 *
 * Usage: php tools/test-m1-core.php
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
		echo "  FAIL  $what — got " . var_export( $got, true ) . ", expected " . var_export( $want, true ) . "\n";
	}
}

function ok( $condition, $what ) {
	eq( (bool) $condition, true, $what );
}

$root = dirname( __DIR__ );

/* ---------------------------------------------------------------------------
 * Temp directory setup with guaranteed cleanup
 * ------------------------------------------------------------------------ */
$tmp_base = rtrim( sys_get_temp_dir(), '/\\' ) . DIRECTORY_SEPARATOR . 'ht_m1_test_' . getmypid() . '_' . mt_rand( 1000, 9999 );
mkdir( $tmp_base, 0777, true );

// svg-sanitize's Composer platform_check requires PHP >= 8.1.0; use real
// HORSETOOLS_DIR on PHP 8.1+ and an empty temp dir on older CLI PHP so
// horsetools_sanitize_svg() exercises its wp_kses_post() fallback cleanly.
define( 'HORSETOOLS_DIR', ( PHP_VERSION_ID >= 80100 ) ? ( $root . '/' ) : ( $tmp_base . '/ht_dir/' ) );
define( 'HORSETOOLS_VERSION', '1.3.50' );

function ht_test_rmdir( $dir ) {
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
				ht_test_rmdir( $p );
			} else {
				@unlink( $p );
			}
		}
	}
	@rmdir( $dir );
}
register_shutdown_function(
	function () use ( $tmp_base ) {
		ht_test_rmdir( $tmp_base );
	}
);

/* ---------------------------------------------------------------------------
 * WordPress function & global stubs
 * ------------------------------------------------------------------------ */
$ht_test_options         = array();
$ht_test_site_transients = array();
$ht_test_crons           = array();
$ht_test_caps            = array( 'manage_options' => true, 'unfiltered_html' => false );
$ht_test_actions         = array();

class HT_Test_WpDie_Exception extends RuntimeException {
	public $die_args;
	public function __construct( $message, $args ) {
		parent::__construct( (string) $message );
		$this->die_args = $args;
	}
}

function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	global $ht_test_actions;
	$ht_test_actions[ $hook ][] = $cb;
}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {}
function current_user_can( $cap ) {
	global $ht_test_caps;
	return ! empty( $ht_test_caps[ $cap ] );
}
function get_option( $name, $default = false ) {
	global $ht_test_options;
	return array_key_exists( $name, $ht_test_options ) ? $ht_test_options[ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	global $ht_test_options;
	$ht_test_options[ $name ] = $value;
	if ( function_exists( 'horsetools_opt_on_change' ) ) {
		horsetools_opt_on_change( $name );
	}
	return true;
}
function delete_option( $name ) {
	global $ht_test_options;
	unset( $ht_test_options[ $name ] );
	if ( function_exists( 'horsetools_opt_on_change' ) ) {
		horsetools_opt_on_change( $name );
	}
	return true;
}
function delete_site_transient( $name ) {
	global $ht_test_site_transients;
	unset( $ht_test_site_transients[ $name ] );
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	global $ht_test_crons;
	unset( $ht_test_crons[ $hook ] );
}
function sanitize_text_field( $str ) {
	$str = wp_strip_all_tags( (string) $str );
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', $str ) );
}
function sanitize_textarea_field( $str ) {
	return trim( wp_strip_all_tags( (string) $str ) );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_email( $email ) {
	return filter_var( (string) $email, FILTER_SANITIZE_EMAIL );
}
function sanitize_html_class( $cls ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $cls );
}
function sanitize_hex_color( $color ) {
	if ( preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', (string) $color ) ) {
		return $color;
	}
	return '';
}
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( $text );
	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( $text );
}
function wp_kses_post( $data ) {
	$data = preg_replace( '@<script[^>]*?>.*?</script>@si', '', (string) $data );
	return strip_tags( $data, '<p><a><b><strong><i><em><ul><ol><li><br><span><div>' );
}
function esc_url_raw( $url ) {
	$url = trim( (string) $url );
	if ( 0 === stripos( $url, 'javascript:' ) ) {
		return '';
	}
	return $url;
}
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s )  { return htmlspecialchars( esc_url_raw( $s ), ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function __( $t, $d = 'default' ) { return $t; }
function esc_html__( $t, $d = 'default' ) { return esc_html( $t ); }
function esc_html_e( $t, $d = 'default' ) { echo esc_html( $t ); }
function esc_attr__( $t, $d = 'default' ) { return esc_attr( $t ); }
function esc_attr_e( $t, $d = 'default' ) { echo esc_attr( $t ); }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
function wp_unslash( $val ) {
	return is_array( $val ) ? array_map( 'wp_unslash', $val ) : stripslashes( (string) $val );
}
function wp_parse_args( $args, $defaults ) {
	return array_merge( $defaults, (array) $args );
}
function maybe_serialize( $data ) {
	return ( is_array( $data ) || is_object( $data ) ) ? serialize( $data ) : $data;
}
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( $path, '/' ); }
function get_locale() { return 'en_US'; }
function horsetools_current_admin_page() { return isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; }
function horsetools_is_plugin_screen() { return true; }
function check_admin_referer( $action = -1 ) { return true; }
function wp_get_referer() { return 'https://example.test/wp-admin/admin.php?page=horsetools-tools-options'; }
function wp_safe_redirect( $loc ) {}
function add_query_arg( $k, $v, $url ) { return $url . '?' . $k . '=' . $v; }
function remove_query_arg( $k, $url ) { return $url; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function wp_die( $msg = '', $title = '', $args = array() ) {
	throw new HT_Test_WpDie_Exception( $msg, $args );
}
function wp_upload_dir() {
	global $tmp_base;
	return array( 'basedir' => $tmp_base . '/uploads' );
}

require_once $root . '/inc/registry.php';
require_once $root . '/inc/css.php';
require_once $root . '/inc/sanitize.php';
require_once $root . '/inc/save.php';
require_once $root . '/inc/ui.php';
require_once $root . '/main/export.php';

echo "=== KIỂM THỬ MILESTONE 1 (CORE SHELL, EXPORT/IMPORT, UI & UNINSTALL) ===\n\n";

/* ---------------------------------------------------------------------------
 * 1. Sanitize, Save, CSS & Registry Cache
 * ------------------------------------------------------------------------ */
echo "1. Sanitize, Save, CSS & Registry Cache\n";

$map       = horsetools_module_map();
$callbacks = horsetools_sanitize_callbacks();
eq( count( $callbacks ), count( $map ), 'horsetools_sanitize_callbacks() covers all 14 module map options' );
$all_cb_exist = true;
foreach ( $map as $mod => $opt_name ) {
	if ( empty( $callbacks[ $opt_name ] ) || ! function_exists( $callbacks[ $opt_name ] ) ) {
		$all_cb_exist = false;
	}
}
ok( $all_cb_exist, 'Every option in horsetools_module_map() has an existing sanitize callback' );

$clean_out = horsetools_sanitize_clean( array(
	'cron-rev'   => 'daily',
	'cron-evil'  => 'hourly',
	'not_a_cron' => 'weekly',
) );
eq( $clean_out, array( 'cron-rev' => 'daily', 'cron-evil' => 'off' ), 'horsetools_sanitize_clean rejects invalid cron frequencies and non-cron keys' );

$save_clean = horsetools_sanitize_for_option( 'horsetools_clean_settings', array( 'cron-a' => 'bad', 'cron-b' => 'monthly' ) );
eq( $save_clean, array( 'cron-a' => 'off', 'cron-b' => 'monthly' ), 'horsetools_sanitize_for_option dispatches clean settings through horsetools_sanitize_clean' );

// Unfiltered HTML capability gate
$ht_test_caps['unfiltered_html'] = false;

// SVG CDATA flattening, pre-parse comment-splitting, rejected Tabler input, and CSS image-set/image/src/bare URL blocking
eq( horsetools_sanitize_field( 'chat-nut41', '<i class="ti ti-x" onclick="alert(1)"></i>' ), '', 'Rejected Tabler <i> with event handler returns empty string' );
$cdata_svg = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><title><![CDATA[</title><script>alert(1)</script>]]></title></svg>' );
ok( false === stripos( $cdata_svg, 'CDATA' ) && false === stripos( $cdata_svg, '<script' ) && false !== strpos( $cdata_svg, '&lt;script&gt;' ), 'horsetools_sanitize_svg flattens CDATA to escaped text' );
$split_svg = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><title><![CDATA[<!--]]></title><path d="M0 0"/><title><![CDATA[--><script>alert(1)</script>]]></title></svg>' );
ok( false === stripos( $split_svg, 'CDATA' ) && false === stripos( $split_svg, '<script' ) && false !== strpos( $split_svg, '<path d="M0 0"' ), 'horsetools_sanitize_svg does not merge comments across CDATA boundaries' );
$css_svg = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><rect style="background:url(https://evil.test/a.png)" fill="url(https://evil.test/x.svg#g)"/></svg>' );
ok( false !== strpos( $css_svg, '<rect' ) && false === stripos( $css_svg, 'evil.test' ) && false === stripos( $css_svg, 'url(' ), 'horsetools_sanitize_svg strips external CSS/attr url()' );
$css_img_svg = horsetools_sanitize_svg(
	'<svg xmlns="http://www.w3.org/2000/svg">'
	. '<defs><linearGradient id="okGrad"/></defs>'
	. '<rect style="background:image-set(\'https://evil.test/a.png\' 1x)"/>'
	. '<rect style="background:-webkit-image-set(\'https://evil.test/b.png\' 1x)"/>'
	. '<rect style="background:image(\'https://evil.test/c.png\')"/>'
	. '<rect style="background:src(\'https://evil.test/d.png\')"/>'
	. '<rect style="background:-moz-image-rect(\'https://evil.test/e.png\', 0, 10, 10, 0)"/>'
	. '<rect style="background:cross-fade(\'https://evil.test/f.png\', 50%)"/>'
	. '<rect style="background:\69 mage-set(\'https://evil.test/g.png\' 1x)"/>'
	. '<rect style="background:im\61 ge(\'https://evil.test/h.png\')"/>'
	. '<rect fill="https://evil.test/i.png" stroke="//evil.test/j.png" style="color:https://evil.test/k.png"/>'
	. '<path d="M0 0" fill="url(#okGrad)" style="stroke:url(#okGrad);color:red;width:24px"/>'
	. '</svg>'
);
ok(
	false !== strpos( $css_img_svg, 'xmlns="http://www.w3.org/2000/svg"' )
		&& false !== strpos( $css_img_svg, '<rect' )
		&& false === stripos( $css_img_svg, 'evil.test' )
		&& false === stripos( $css_img_svg, 'image-set' )
		&& false === stripos( $css_img_svg, 'image-rect' )
		&& false === stripos( $css_img_svg, 'cross-fade' )
		&& false !== strpos( $css_img_svg, 'url(#okGrad)' )
		&& false !== strpos( $css_img_svg, 'color:red' ),
	'horsetools_sanitize_svg strips CSS image-set/image/src/escapes/bare URLs while keeping xmlns, url(#okGrad), and safe CSS'
);
$no_unfilt = horsetools_sanitize_for_option( 'horsetools_settings', array(
	'code2'      => '<script>alert(1)</script><p>hello</p>',
	'code1'      => '<style>body{}</style>body{color:red}',
	'chat-nut41' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle cx="5" cy="5" r="4"/></svg>',
) );
ok( false === strpos( $no_unfilt['code2'], '<script>' ), 'Without unfiltered_html, code2 strips <script>' );
ok( false === strpos( $no_unfilt['code1'], '<style>' ), 'Without unfiltered_html, code1 strips <style>' );
ok( false === strpos( $no_unfilt['chat-nut41'], '<script>' ), 'Without unfiltered_html, chat-nut41 SVG strips <script>' );

$ht_test_caps['unfiltered_html'] = true;
$with_unfilt = horsetools_sanitize_for_option( 'horsetools_settings', array(
	'code2' => '<script>console.log(1)</script>',
) );
eq( $with_unfilt['code2'], '<script>console.log(1)</script>', 'With unfiltered_html, code2 preserves <script>' );
$ht_test_caps['unfiltered_html'] = false;

// Scope merge & smuggling prevention
$ht_test_options['horsetools_settings'] = array( 'other-tab-key' => 'keep', 'speed-off1' => '1' );
$smuggled = horsetools_sanitize_for_option( 'horsetools_settings', array(
	'__ht_scope' => 'other-tab-key',
	'speed-off1' => '0',
) );
ok( ! isset( $smuggled['__ht_scope'] ) && ! isset( $smuggled['other-tab-key'] ), 'horsetools_sanitize_for_option strips __ht_scope before calling horsetools_sanitize_main' );

$merged = horsetools_scope_merge( array( 'speed-off2' => '1' ), 'horsetools_settings', array( 'speed-off1', 'speed-off2' ) );
eq( $merged, array( 'other-tab-key' => 'keep', 'speed-off2' => '1' ), 'horsetools_scope_merge preserves sibling keys and updates scoped keys' );

// HTTP 403 on unauthorized save
$ht_test_caps['manage_options'] = false;
$got_status = null;
try {
	horsetools_save_handler();
} catch ( HT_Test_WpDie_Exception $e ) {
	$got_status = isset( $e->die_args['response'] ) ? $e->die_args['response'] : null;
}
eq( $got_status, 403, 'horsetools_save_handler passes response => 403 to wp_die for unauthorized users' );
$ht_test_caps['manage_options'] = true;

// inc/css.php scalar checks
eq( horsetools_css_number( null, '12' ), '12', 'horsetools_css_number returns fallback for null' );
eq( horsetools_css_number( array( 1 ), '12' ), '12', 'horsetools_css_number returns fallback for array' );
eq( horsetools_css_number( '42', '0' ), '42', 'horsetools_css_number accepts numeric string' );

// inc/registry.php flush
$ht_test_options['horsetools_ads_settings'] = array( 'ads-sense1' => 'before' );
horsetools_opt_flush();
eq( horsetools_opt( 'ads', 'ads-sense1' ), 'before', 'horsetools_opt reads initial value' );
$ht_test_options['horsetools_ads_settings'] = array( 'ads-sense1' => 'after' );
eq( horsetools_opt( 'ads', 'ads-sense1' ), 'before', 'horsetools_opt caches within request until flushed' );
horsetools_opt_flush( 'ads' );
eq( horsetools_opt( 'ads', 'ads-sense1' ), 'after', 'horsetools_opt_flush invalidates cached module' );

/* ---------------------------------------------------------------------------
 * 2. Export / Import & Undo
 * ------------------------------------------------------------------------ */
echo "\n2. Export / Import & Undo\n";

$legacy_json = wp_json_encode( array(
	'clean'   => array( 'cron-rev' => 'weekly', 'cron-bad' => 'hourly' ),
	'siteurl' => 'https://evil.example',
) );
$parsed = horsetools_import_parse( $legacy_json );
ok( isset( $parsed['horsetools_clean_settings'] ), "Legacy 'clean' import maps to 'horsetools_clean_settings'" );
ok( ! isset( $parsed['horsetools_extend_settings'] ), "Legacy 'clean' does not misroute into 'horsetools_extend_settings'" );
ok( ! isset( $parsed['siteurl'] ), 'horsetools_import_parse drops non-plugin options like siteurl' );

$ht_test_options['horsetools_settings']       = array( 'keep_me' => 'yes' );
$ht_test_options['horsetools_clean_settings'] = array( 'cron-rev' => 'daily' );
unset( $ht_test_options['horsetools_toc_settings'] );

$applied = horsetools_import_apply( array(
	'horsetools_clean_settings' => array( 'cron-rev' => 'monthly', 'cron-evil' => 'every_minute' ),
	'horsetools_settings'       => array( '__ht_scope' => 'keep_me', 'speed' => '1', 'code2' => '<script>x</script><p>ok</p>' ),
	'horsetools_toc_settings'   => array( 'main-c1' => 'red;position:fixed', 'toc1' => '1' ),
) );
eq( count( $applied ), 3, 'horsetools_import_apply applies all 3 option groups' );
eq( $ht_test_options['horsetools_clean_settings'], array( 'cron-rev' => 'monthly', 'cron-evil' => 'off' ), 'Import sanitizes clean cron frequencies' );
ok( ! isset( $ht_test_options['horsetools_settings']['keep_me'] ) && ! isset( $ht_test_options['horsetools_settings']['__ht_scope'] ), 'Import strips __ht_scope smuggling' );
ok( false === strpos( $ht_test_options['horsetools_settings']['code2'], '<script>' ), 'Import enforces unfiltered_html sanitizer on code2' );
eq( $ht_test_options['horsetools_toc_settings']['main-c1'], '', 'Import sanitizes invalid TOC colour via horsetools_sanitize_toc' );

ok( horsetools_import_undo(), 'horsetools_import_undo returns true when backup exists' );
eq( $ht_test_options['horsetools_settings'], array( 'keep_me' => 'yes' ), 'Undo restores horsetools_settings' );
eq( $ht_test_options['horsetools_clean_settings'], array( 'cron-rev' => 'daily' ), 'Undo restores horsetools_clean_settings' );
ok( ! array_key_exists( 'horsetools_toc_settings', $ht_test_options ), 'Undo deletes option that was absent before import' );
ok( ! array_key_exists( 'horsetools_config_backup', $ht_test_options ), 'Undo clears horsetools_config_backup' );

// Direct horsetools_import_apply() must reject arbitrary WordPress options
$ht_test_options['siteurl']            = 'https://good.example';
$ht_test_options['users_can_register'] = '0';
$direct_applied                        = horsetools_import_apply( array(
	'siteurl'                 => 'https://evil.example',
	'users_can_register'      => '1',
	'horsetools_ads_settings' => array( 'ads-sense1' => 'ok' ),
) );
eq( $direct_applied, array( 'horsetools_ads_settings' ), 'horsetools_import_apply rejects non-plugin options like siteurl and users_can_register' );
eq( $ht_test_options['siteurl'], 'https://good.example', 'horsetools_import_apply preserves siteurl when called directly' );
eq( $ht_test_options['users_can_register'], '0', 'horsetools_import_apply preserves users_can_register when called directly' );

/* ---------------------------------------------------------------------------
 * 3. inc/ui.php Indexing, Pre-indexed Labels & Registry Localisation
 * ------------------------------------------------------------------------ */
echo "\n3. inc/ui.php Indexing & Registry Localisation\n";

$health_card_calls = 0;
function horsetools_health_card() {
	global $health_card_calls;
	$health_card_calls++;
}
function horsetools_options_page() {
	if ( ! horsetools_is_indexing() ) {
		horsetools_health_card();
	}
	echo '<div class="sotab-box htbox" id="ov-tab1"><button type="button" class="sotab" onclick="httab(event, \'ov-tab1\')">Tab1</button><h3>Sec</h3><input id="f1" name="horsetools_settings[f1]" type="checkbox" /><label for="f1">My Label</label></div>';
}
$GLOBALS['submenu'] = array( 'horsetools-options' => array( array( 'Overview', 'manage_options', 'horsetools-options' ) ) );
$ht_test_options['horsetools_extend_settings'] = array( 'toc' => '1' );
delete_option( 'horsetools_search_index' );
$fields = horsetools_global_field_index();
eq( $health_card_calls, 0, 'horsetools_global_field_index skips horsetools_health_card via horsetools_is_indexing()' );
ok( ! empty( $fields ) && 'My Label' === $fields[0]['label'], 'horsetools_index_scan_html extracts pre-indexed <label for> correctly' );
ok( ! empty( $ht_test_options['horsetools_search_index']['extend'] ), 'horsetools_search_index stores extend signature' );

// Verify JSON_HEX_TAG protection and media i18n keys
$ht_test_options['horsetools_search_index']['fields'] = array(
	array( 'id' => 'x1', 'key' => 'x1', 'label' => '</script><script>alert(1)</script>', 'tab' => '', 'section' => '', 'page' => 'horsetools-options', 'kw' => '' ),
);
ob_start();
horsetools_localise_registry();
$reg_html = ob_get_clean();
ok( false === strpos( $reg_html, '</script><script>' ), 'horsetools_localise_registry escapes </script> via JSON_HEX_TAG' );
ok( false !== strpos( $reg_html, 'mediaTitle' ) && false !== strpos( $reg_html, 'mediaButton' ), 'horsetools_localise_registry includes mediaTitle and mediaButton i18n keys' );

// Output buffer leak protection when a page callback throws after opening ob_start()
function horsetools_extend_options_page() {
	ob_start();
	echo 'partial-extend-output';
	throw new RuntimeException( 'simulated render failure' );
}
delete_option( 'horsetools_search_index' );
$ob_before          = ob_get_level();
$fields_after_throw = horsetools_global_field_index();
$ob_after           = ob_get_level();
eq( $ob_after, $ob_before, 'horsetools_global_field_index does not leak ob_get_level when a page callback throws after ob_start' );
ok( ! empty( $fields_after_throw ) && 'My Label' === $fields_after_throw[0]['label'], 'horsetools_global_field_index still indexes healthy pages when another callback throws' );

/* ---------------------------------------------------------------------------
 * 4. Uninstall Cleanup (uninstall.php)
 * ------------------------------------------------------------------------ */
echo "\n4. Uninstall Cleanup (uninstall.php)\n";

define( 'WP_UNINSTALL_PLUGIN', true );
define( 'WP_CONTENT_DIR', $tmp_base . '/wp-content' );

$up_dir     = $tmp_base . '/uploads';
$anchor_dir = WP_CONTENT_DIR . '/horsetools-anchor';
$logs_dir   = WP_CONTENT_DIR . '/horsetools-logs';
$gfont_dir  = $up_dir . '/horsetools-gfonts';
$font_dir   = $up_dir . '/horsetools-fonts';
$json_dir   = $up_dir . '/json';

foreach ( array( $anchor_dir, $logs_dir, $gfont_dir, $font_dir, $json_dir ) as $d ) {
	mkdir( $d, 0777, true );
}
file_put_contents( $anchor_dir . '/.htaccess', 'deny' );
file_put_contents( $anchor_dir . '/anchor.php', '<?php exit; ?>' );
file_put_contents( $logs_dir . '/.htaccess', 'deny' );
file_put_contents( $logs_dir . '/debug.php', '<?php exit; ?>' );
file_put_contents( $gfont_dir . '/font.css', 'body{}' );
file_put_contents( $font_dir . '/myfont.woff2', 'data' );
file_put_contents( $json_dir . '/data-search.json', '[]' );
file_put_contents( $json_dir . '/index.php', '<?php' );

$all_expected_options = array_merge(
	horsetools_option_names(),
	array(
		'horsetools_debug_applied', 'horsetools_adstxt_flushed', 'horsetools_clean_cron_last',
		'horsetools_config_backup', 'horsetools_404_db', 'horsetools_slug_redirects',
		'horsetools_gfont_local', 'horsetools_gfont_ver', 'horsetools_gfont_seen',
		'horsetools_snippets', 'horsetools_snippets_legacy', 'horsetools_snip_index',
		'horsetools_snip_migrated', 'horsetools_sc_disabled', 'horsetools_services',
		'horsetools_debug_log_name', 'horsetools_housekeeping', 'horsetools_server_software',
		'horsetools_search_index', 'horsetools_tables', 'horsetools_heartbeat',
		'horsetools_contact_baseline', 'horsetools_contact_baseline_content',
		'horsetools_contact_content', 'horsetools_contact_scan',
		'horsetools_link_hosts', 'horsetools_link_approved', 'horsetools_link_full',
		'horsetools_link_guard', 'horsetools_content_scan', 'horsetools_lla_index',
		'horsetools_mail_proof', 'horsetools_php_guard', 'horsetools_php_crashed',
		'horsetools_php_log',
	)
);
foreach ( $all_expected_options as $opt ) {
	$ht_test_options[ $opt ] = array( 'test' => 1 );
}
$ht_test_options['_transient_horsetools_foo']         = '1';
$ht_test_options['_transient_timeout_horsetools_foo'] = '999';
$ht_test_options['_transient_ht_dns_bar']             = '1';
$ht_test_options['_transient_timeout_ht_dns_bar']     = '999';
$ht_test_options['unrelated_wp_option']               = 'keep';

$ht_test_site_transients['horsetools_github_release'] = array( 'version' => '1.3.50' );
$ht_test_crons = array(
	'horsetools_scheduled_clean' => 1,
	'horsetools_tables_sync'     => 1,
	'horsetools_heartbeat_cron'  => 1,
);

$mock_postmeta = array(
	array( 'meta_key' => '_ht_faq_ld' ),
	array( 'meta_key' => '_ht_faq_stamp' ),
	array( 'meta_key' => 'toc_status' ),
	array( 'meta_key' => '_edit_lock' ),
);
$mock_usermeta = array(
	array( 'meta_key' => 'horsetoolspic' ),
	array( 'meta_key' => '_horsetools_2fa_enabled' ),
	array( 'meta_key' => '_horsetools_2fa_secret' ),
	array( 'meta_key' => 'nickname' ),
);

class HT_Mock_WPDB {
	public $prefix            = 'wp_';
	public $posts             = 'wp_posts';
	public $postmeta          = 'wp_postmeta';
	public $usermeta          = 'wp_usermeta';
	public $options           = 'wp_options';
	public $term_relationships = 'wp_term_relationships';
	public $term_taxonomy     = 'wp_term_taxonomy';
	public $terms             = 'wp_terms';
	public $dropped_tables    = array();
	public $queries           = array();

	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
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
	public function get_col( $q ) { return array(); }
	public function get_results( $q ) { return array(); }
	public function delete( $table, $where ) {
		global $mock_usermeta;
		if ( $table === $this->usermeta && isset( $where['meta_key'] ) ) {
			$target = $where['meta_key'];
			$mock_usermeta = array_values( array_filter( $mock_usermeta, function ( $r ) use ( $target ) {
				return $r['meta_key'] !== $target;
			} ) );
		}
		return 1;
	}
	public function query( $q ) {
		global $mock_postmeta, $mock_usermeta, $ht_test_options;
		$this->queries[] = $q;
		if ( preg_match( '/DROP TABLE IF EXISTS (\S+)/i', $q, $m ) ) {
			$this->dropped_tables[] = $m[1];
		}
		if ( false !== strpos( $q, $this->postmeta ) && false !== strpos( $q, 'DELETE' ) ) {
			$mock_postmeta = array_values( array_filter( $mock_postmeta, function ( $r ) {
				return ! in_array( $r['meta_key'], array( '_ht_faq_ld', '_ht_faq_stamp', 'toc_status' ), true );
			} ) );
		}
		if ( false !== strpos( $q, $this->usermeta ) && false !== strpos( $q, 'DELETE' ) && false !== strpos( $q, '2fa' ) ) {
			$mock_usermeta = array_values( array_filter( $mock_usermeta, function ( $r ) {
				return 0 !== strpos( $r['meta_key'], '_horsetools_2fa_' );
			} ) );
		}
		if ( false !== strpos( $q, $this->options ) && false !== strpos( $q, 'DELETE' ) ) {
			foreach ( array_keys( $ht_test_options ) as $k ) {
				if ( 0 === strpos( $k, '_transient_horsetools_' )
					|| 0 === strpos( $k, '_transient_timeout_horsetools_' )
					|| 0 === strpos( $k, '_transient_ht_dns_' )
					|| 0 === strpos( $k, '_transient_timeout_ht_dns_' ) ) {
					unset( $ht_test_options[ $k ] );
				}
			}
		}
		return true;
	}
}

global $wpdb;
$wpdb = new HT_Mock_WPDB();

include $root . '/uninstall.php';

$remaining_plugin_opts = array();
foreach ( $all_expected_options as $opt ) {
	if ( array_key_exists( $opt, $ht_test_options ) ) {
		$remaining_plugin_opts[] = $opt;
	}
}
eq( $remaining_plugin_opts, array(), 'uninstall.php deletes all 50+ plugin options' );
eq( $ht_test_options['unrelated_wp_option'], 'keep', 'uninstall.php preserves unrelated WP options' );
ok( ! isset( $ht_test_options['_transient_horsetools_foo'] ) && ! isset( $ht_test_options['_transient_ht_dns_bar'] ), 'uninstall.php deletes horsetools and ht_dns transients' );
ok( empty( $ht_test_site_transients ), 'uninstall.php deletes site transient horsetools_github_release' );
eq( $ht_test_crons, array(), 'uninstall.php clears all 3 scheduled cron hooks' );
eq( $wpdb->dropped_tables, array( 'wp_horsetools_404' ), 'uninstall.php drops wp_horsetools_404 table' );
eq( count( $mock_postmeta ), 1, 'uninstall.php deletes _ht_faq_ld, _ht_faq_stamp, and toc_status postmeta only' );
eq( count( $mock_usermeta ), 1, 'uninstall.php deletes horsetoolspic and _horsetools_2fa_* usermeta only' );
ok( ! is_dir( $anchor_dir ), 'uninstall.php removes horsetools-anchor/ including .htaccess' );
ok( ! is_dir( $logs_dir ), 'uninstall.php removes horsetools-logs/ including .htaccess' );
ok( ! is_dir( $gfont_dir ), 'uninstall.php removes uploads/horsetools-gfonts/' );
ok( ! is_dir( $font_dir ), 'uninstall.php removes uploads/horsetools-fonts/' );
ok( ! file_exists( $json_dir . '/data-search.json' ) && ! is_dir( $json_dir ), 'uninstall.php removes data-search.json and empty json dir' );

/* ---------------------------------------------------------------------------
 * 5. Structural & Escaping Invariants
 * ------------------------------------------------------------------------ */
echo "\n5. Structural & Escaping Invariants\n";

ok( ! file_exists( $root . '/link/lazysizes.min.js' ), 'Dead link/lazysizes.min.js has been deleted' );

$horse_src   = file_get_contents( $root . '/horse-tools.php' );
$modal_src   = file_get_contents( $root . '/modal/modal.php' );
$ht_src      = file_get_contents( $root . '/inc/horsetools.php' );
$salt_src    = file_get_contents( $root . '/inc/salt.php' );
$setting_src = file_get_contents( $root . '/main/page/ht-setting.php' );
$export_src  = file_get_contents( $root . '/main/export.php' );

ok( false !== strpos( $horse_src, "wp_clear_scheduled_hook( 'horsetools_heartbeat_cron' )" ), 'horse-tools.php clears horsetools_heartbeat_cron on deactivation' );
ok( false === strpos( $horse_src, 'notify-popup1' ), 'horse-tools.php removes notify-popup1 from jquery-modal enqueue condition' );
ok( false !== strpos( $horse_src, 'horsetoolsL10n' ), 'horse-tools.php localizes horsetoolsL10n for htadmin.js' );

ok( false !== strpos( $modal_src, '(int) $admin_id === (int) $allowed_id' ), 'modal/modal.php uses strict integer comparison for admin_id' );
ok( false !== strpos( $modal_src, 'horsetools_faq_scan' ) && false !== strpos( $modal_src, 'horsetools_faq_flush' ), 'modal/modal.php gates inc/faq-schema.php on FAQ AJAX actions' );

ok( false !== strpos( $ht_src, '$wpdb->prepare(' ) && false !== strpos( $ht_src, 'information_schema.tables WHERE table_schema = %s AND table_name = %s' ), 'inc/horsetools.php uses $wpdb->prepare on information_schema.tables' );
ok( false === strpos( $ht_src, 'global $wp_styles;' ), 'inc/horsetools.php removes unused global $wp_styles' );
ok( false !== strpos( $ht_src, "esc_html_e( 'Does not exist'" ), 'inc/horsetools.php escapes Does not exist message' );

ok( false !== strpos( $salt_src, 'esc_attr( wp_json_encode(' ), 'inc/salt.php wraps wp_json_encode in esc_attr() inside onclick' );

ok( false !== strpos( $setting_src, 'esc_url( admin_url(' ), 'main/page/ht-setting.php wraps admin_url in esc_url()' );
ok( false === strpos( $setting_src, "sanitize_text_field(\$horsetools_options['horsetools6'])" ), 'main/page/ht-setting.php does not use sanitize_text_field as HTML output escaper' );

ok( false !== strpos( $export_src, '#tl-tab9' ), 'main/export.php preserves #tl-tab9 hash for embedded forms/notices' );

echo "\n--------------------------------------------------------\n";
echo "  Kết quả: $pass đạt, $fail hỏng\n";

exit( $fail > 0 ? 1 : 0 );
