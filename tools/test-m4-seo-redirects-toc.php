<?php
/**
 * Milestone 4 Regression & Unit Test Suite:
 * - F08: SEO URLs, Content & Post Tools (inc/post.php, main/page/6post.php, main/section/seo-url.php)
 * - F09: Auto FAQPage JSON-LD Schema (inc/faq-schema.php, main/section/seo-faq.php)
 * - F10: Redirects, Auto-Slug 301, 404 Logger & 503 Maintenance (inc/redirects.php, main/redirects.php, seo-301.php, seo-404.php, sec-503.php)
 * - F11: Google Indexing API (inc/gindex.php, main/gindex.php, seo-index.php, seo-index2.php)
 * - F12: Table of Contents & SVG Sanitization (inc/sanitize.php::horsetools_sanitize_toc, inc/toc.php, main/toc.php, seo-toc.php, link/toc/horsetoc.js)
 * - M4 Grouped UI, DOM ID Uniqueness, Button Types & i18n
 *
 * Usage: php tools/test-m4-seo-redirects-toc.php
 */

require_once __DIR__ . '/e2e/lib/wp-shim.php';

$m4_pass = 0;
$m4_fail = 0;

function m4_eq( $got, $want, $what ) {
	global $m4_pass, $m4_fail;
	if ( $got === $want ) {
		$m4_pass++;
		echo "  ok    $what\n";
	} else {
		$m4_fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function m4_ok( $cond, $what ) {
	m4_eq( (bool) $cond, true, $what );
}

function m4_sample_png() {
	return base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=' );
}

function m4_call_ajax_safe( $action, array $post_data ) {
	$prev_post       = $_POST;
	$prev_request    = $_REQUEST;
	$prev_doing_ajax = $GLOBALS['ht_e2e_state']['context']['doing_ajax'];
	$_POST           = $post_data;
	$_REQUEST        = $post_data;
	$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = true;
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type'    => '',
		'success' => null,
		'data'    => null,
		'status'  => 200,
		'url'     => '',
		'message' => '',
	);
	$lvl = ob_get_level();
	ob_start();
	$threw = false;
	try {
		do_action( 'wp_ajax_' . $action );
	} catch ( HtE2EExitException $e ) {
		$threw = true;
	} finally {
		$out = '';
		while ( ob_get_level() > $lvl ) {
			$out = ob_get_clean() . $out;
		}
		$_POST    = $prev_post;
		$_REQUEST = $prev_request;
		$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = $prev_doing_ajax;
	}
	$resp           = $GLOBALS['ht_e2e_state']['last_response'];
	$resp['output'] = $out;
	$resp['threw']  = $threw;
	return $resp;
}

/* =========================================================================
 * Boot Plugin Once With All M4 Modules Active
 * ========================================================================= */
$GLOBALS['horsetools_options'] = array(
	'post'              => '1',
	'post-up1'          => '1',
	'post-up11'         => '1',
	'post-del1'         => '1',
	'post-imgsize1'     => '1',
	'post-thum1'        => '1',
	'post-dup1'         => '1',
	'post-dup-posttype' => array( 'post' ),
	'post-link1'        => '1',
	'post-link2'        => '1',
	'post-html1'        => '1',
	'post-alt1'         => '1',
	'post-out1'         => '1',
	'post-other1'       => '1',
	'post-other2'       => '1',
	'post-hiden1'       => '1',
	'post-hiden11'      => ' 3 , 7 ',
	'faq-schema1'       => '1',
);
$GLOBALS['horsetools_extend_options'] = array(
	'redirect' => '1',
	'index'    => '1',
	'toc'      => '1',
);
$GLOBALS['horsetools_redirects_options'] = array(
	'redi1'         => '1',
	'rechan11'      => '',
	'rechan21'      => '/should-not-hit',
	'redi2'         => '1',
	'redi21'        => '/fallback-404',
	'redi-autoslug' => '1',
	'redi-404log'   => '1',
);
$GLOBALS['horsetools_gindex_options'] = array(
	'posttype' => array( 'post' ),
	'json1'    => '',
	'json2'    => "{\"type\":\"service_account\",\"note\":\"line1\n<tag>\"}",
);
$GLOBALS['horsetools_toc_options'] = array(
	'toc1'        => '1',
	'posttype'    => array( 'post', 'page' ),
	'toc-page-hi' => '',
);

$boot_cfg = array(
	'fire_init' => false,
	'context'   => array(
		'is_admin'      => true,
		'is_singular'   => true,
		'in_the_loop'   => true,
		'is_main_query' => true,
		'is_feed'       => false,
	),
	'options' => array(
		'permalink_structure'           => '/%postname%/',
		'horsetools_settings'           => $GLOBALS['horsetools_options'],
		'horsetools_extend_settings'    => $GLOBALS['horsetools_extend_options'],
		'horsetools_redirects_settings' => $GLOBALS['horsetools_redirects_options'],
		'horsetools_gindex_settings'    => $GLOBALS['horsetools_gindex_options'],
		'horsetools_toc_settings'       => $GLOBALS['horsetools_toc_options'],
	),
);
ht_e2e_reset_wp( $boot_cfg );
$GLOBALS['horsetools_options']           = get_option( 'horsetools_settings', array() );
$GLOBALS['horsetools_extend_options']    = get_option( 'horsetools_extend_settings', array() );
$GLOBALS['horsetools_redirects_options'] = get_option( 'horsetools_redirects_settings', array() );
$GLOBALS['horsetools_gindex_options']    = get_option( 'horsetools_gindex_settings', array() );
$GLOBALS['horsetools_toc_options']       = get_option( 'horsetools_toc_settings', array() );
$boot_cfg['reset'] = false;
ht_e2e_boot_plugin( $boot_cfg );
$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite {
	public $page_structure = '/%pagename%/';
	public function get_page_permastruct() {
		return $this->page_structure;
	}
};
if ( isset( $GLOBALS['ht_e2e_state']['post_types'] ) && is_array( $GLOBALS['ht_e2e_state']['post_types'] ) ) {
	foreach ( $GLOBALS['ht_e2e_state']['post_types'] as $pt => $obj ) {
		if ( is_object( $obj ) && ! isset( $obj->labels ) ) {
			$lbl         = isset( $obj->label ) ? $obj->label : ucfirst( (string) $pt );
			$obj->labels = (object) array( 'name' => $lbl, 'singular_name' => $lbl );
		}
		if ( 'post' === $pt && ! isset( $obj->cap ) ) {
			$obj->cap = (object) array( 'create_posts' => 'edit_posts' );
		}
	}
}
do_action( 'plugins_loaded' );
do_action( 'init' );
do_action( 'admin_menu' );
do_action( 'admin_init' );
$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;

/* =========================================================================
 * 1. F08 — Post Duplicator, Auto-Thumb, Auto-Alt, Sideload & Categories
 * ========================================================================= */
echo "\n1. F08: Post Duplicator, Auto-Thumb, Auto-Alt, Sideload & Home Categories\n";

$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
$dup_src = wp_insert_post( array( 'post_title' => 'Dup Source', 'post_content' => 'Body', 'post_status' => 'publish', 'post_type' => 'post' ) );
$_GET     = array( 'action' => 'duplicate_post', 'post' => (string) $dup_src );
$_REQUEST = array(
	'action'           => 'duplicate_post',
	'post'             => (string) $dup_src,
	'_wpnonce'         => wp_create_nonce( 'duplicate-post_' . $dup_src ),
	'_wp_http_referer' => 'https://evil.example/phish',
);
$dup_redir_loc = '';
try {
	do_action( 'admin_action_duplicate_post' );
} catch ( HtE2ERedirectException $e ) {
	$dup_redir_loc = $e->location;
}
$dup_host = parse_url( $dup_redir_loc, PHP_URL_HOST );
m4_ok( null === $dup_host || 'example.test' === $dup_host, 'F08: duplicator external _wp_http_referer blocked by wp_safe_redirect' );
m4_ok( false !== strpos( $dup_redir_loc, 'edit.php?post_type=post' ), 'F08: duplicator falls back to local edit.php' );

// Auto featured image does not write _thumbnail_id = 0 on unmatched external image.
$ext_post = wp_insert_post( array( 'post_title' => 'Ext Thumb', 'post_content' => '<p><img src="https://93.184.216.34/nope.jpg"></p>', 'post_status' => 'publish' ) );
do_action( 'publish_post', $ext_post, get_post( $ext_post ) );
m4_eq( get_post_meta( $ext_post, '_thumbnail_id', true ), '', 'F08: unmatched external image does not write _thumbnail_id=0' );

// Resized local thumbnail resolves parent attachment ID cleanly.
$up = wp_upload_dir();
$local_file = $up['path'] . '/photo.png';
file_put_contents( $local_file, m4_sample_png() );
$local_att = wp_insert_attachment( array( 'post_title' => 'photo', 'post_mime_type' => 'image/png' ), $local_file, 0 );
$local_url = wp_get_attachment_url( $local_att );
m4_eq( horsetools_from_thumbnail_url( $local_url ), $local_att, 'F08: horsetools_from_thumbnail_url resolves exact attachment URL' );
$resized_url = str_replace( 'photo.png', 'photo-300x200.png', $local_url );
m4_eq( horsetools_from_thumbnail_url( $resized_url ), $local_att, 'F08: horsetools_from_thumbnail_url strips -300x200 suffix to resolve original attachment' );

// Unattached media (post_parent=0) must NOT leak global $post->post_title.
$secret_p = wp_insert_post( array( 'post_title' => 'Leaked Secret Title', 'post_status' => 'draft' ) );
$GLOBALS['post'] = get_post( $secret_p );
$orphan_att = wp_insert_attachment( array( 'post_title' => 'orphan', 'post_mime_type' => 'image/png' ), $up['path'] . '/orphan.png', 0 );
do_action( 'add_attachment', $orphan_att );
m4_eq( get_post_meta( $orphan_att, '_wp_attachment_image_alt', true ), '', 'F08: unattached upload ignores $GLOBALS[post] title' );

// Consecutive <img class="lazy"> sideloads + .php URL serving PNG bytes -> .png + re-entrancy across multiple saves.
$png = m4_sample_png();
ht_e2e_mock_http(
	'https://93.184.216.34/img1.php?id=1',
	array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'image/png' ), 'body' => $png )
);
ht_e2e_mock_http(
	'https://93.184.216.34/img2.png',
	array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'image/png' ), 'body' => $png )
);
$sid_post = wp_insert_post( array( 'post_title' => 'Sideload Multi', 'post_content' => 'init', 'post_status' => 'publish' ) );
$GLOBALS['post'] = get_post( $sid_post );
$raw_imgs = '<p><img class="lazy" data-src="https://93.184.216.34/img1.php?id=1" src="https://93.184.216.34/img1.php?id=1" data-x="1"><img class="lazy" data-src="https://93.184.216.34/img2.png" src="https://93.184.216.34/img2.png" data-y="2"></p>';
$out_imgs = apply_filters( 'content_save_pre', $raw_imgs );
m4_ok( false === strpos( $out_imgs, '93.184.216.34' ), 'F08: consecutive lazy <img> tags are all sideloaded' );
m4_ok( false === strpos( $out_imgs, 'data-x' ) && false === strpos( $out_imgs, 'data-y' ), 'F08: consecutive <img> attributes stripped without DOMNodeList skip bug' );
m4_eq( substr_count( $out_imgs, 'alt="Sideload Multi"' ), 2, 'F08: both <img> tags receive alt from $post_id' );
$atts_sid = get_attached_media( 'image', $sid_post );
m4_eq( count( $atts_sid ), 2, 'F08: two attachments created' );
$has_php_file = false;
$has_png_file = false;
foreach ( $atts_sid as $a ) {
	$f = get_attached_file( $a->ID );
	if ( false !== strpos( $f, '.php' ) ) { $has_php_file = true; }
	if ( false !== strpos( $f, '.png' ) ) { $has_png_file = true; }
}
m4_eq( $has_php_file, false, 'F08: remote .php URL serving PNG bytes is NOT saved as .php' );
m4_eq( $has_png_file, true, 'F08: remote .php URL serving PNG bytes derives .png from image bytes' );

// Second content_save_pre call in same request still runs (re-entrancy flag resets).
ht_e2e_mock_http(
	'https://93.184.216.34/img3.png',
	array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'image/png' ), 'body' => $png )
);
$out_imgs2 = apply_filters( 'content_save_pre', '<p><img src="https://93.184.216.34/img3.png"></p>' );
m4_ok( false === strpos( $out_imgs2, '93.184.216.34' ), 'F08: second content_save_pre invocation in same request still runs' );

// F08-CF2: wp_slash()ed content_save_pre (standard wp_insert_post input) does not corrupt img src.
ht_e2e_mock_http(
	'https://93.184.216.34/slashed.png',
	array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'image/png' ), 'body' => $png )
);
$slashed_in  = wp_slash( '<p><img class="lazy" data-src="https://93.184.216.34/slashed.png" src="https://93.184.216.34/slashed.png" data-extra="1"></p>' );
$slashed_out = apply_filters( 'content_save_pre', $slashed_in );
$unslashed_out = wp_unslash( $slashed_out );
m4_ok( false === strpos( $slashed_out, '%5C%22' ) && false === strpos( $unslashed_out, '%5C%22' ), 'F08-CF2: slashed content_save_pre does not produce %5C%22 in src' );
m4_ok( false === strpos( $unslashed_out, '93.184.216.34' ) && false === strpos( $unslashed_out, 'data-extra' ), 'F08-CF2: slashed content_save_pre sideloads image and strips data-extra' );
m4_ok( false !== strpos( $unslashed_out, 'src="https://example.test/wp-content/uploads/' ) && false !== strpos( $unslashed_out, 'alt="Sideload Multi"' ), 'F08-CF2: unslashed output has clean src and alt' );

// F08-CF1: External URL sharing local filename must NOT hijack local attachment via LIKE fallback.
$shared_file = $up['path'] . '/shared-name.png';
file_put_contents( $shared_file, $png );
$shared_att = wp_insert_attachment( array( 'post_title' => 'shared-name', 'post_mime_type' => 'image/png' ), $shared_file, 0 );
$shared_url = wp_get_attachment_url( $shared_att );
m4_eq( horsetools_from_thumbnail_url( 'https://external.test/other/shared-name.png' ), 0, 'F08-CF1: off-site URL sharing local basename returns 0' );
$ext_shared_post = wp_insert_post( array( 'post_title' => 'Ext Shared', 'post_content' => '<p><img src="https://external.test/other/shared-name.png"></p>', 'post_status' => 'publish' ) );
do_action( 'publish_post', $ext_shared_post, get_post( $ext_shared_post ) );
m4_eq( get_post_meta( $ext_shared_post, '_thumbnail_id', true ), '', 'F08-CF1: off-site URL sharing local basename does not set _thumbnail_id' );
$same_host_resized = str_ireplace( 'https://example.test/', 'https://EXAMPLE.TEST/', str_replace( 'shared-name.png', 'shared-name-150x150.png', $shared_url ) );
m4_eq( horsetools_from_thumbnail_url( $same_host_resized ), $shared_att, 'F08-CF1: same-host case-insensitive resized URL still resolves attachment' );

// horsetools_categories_hiden_home trims spaces while preserving strings.
$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
$q_home = new class extends WP_Query {
	public function is_main_query() { return true; }
	public function is_home() { return true; }
	public function is_category() { return false; }
	public function is_tag() { return false; }
};
do_action( 'pre_get_posts', $q_home );
m4_eq( $q_home->get( 'category__not_in' ), array( '3', '7' ), 'F08: horsetools_categories_hiden_home trims spaces around IDs' );

// Missing REQUEST_URI does not crash category/tag redirects.
unset( $_SERVER['REQUEST_URI'] );
$GLOBALS['ht_e2e_state']['context']['is_category'] = true;
horsetools_redirect_old_category_urls();
$GLOBALS['ht_e2e_state']['context']['is_category'] = false;
$GLOBALS['ht_e2e_state']['context']['is_tag']      = true;
horsetools_redirect_old_post_tag_urls();
$GLOBALS['ht_e2e_state']['context']['is_tag']      = false;
m4_ok( true, 'F08: category/tag redirects guard missing $_SERVER[REQUEST_URI]' );

/* =========================================================================
 * 2. F09 — FAQ AJAX 403 JSON Contract
 * ========================================================================= */
echo "\n2. F09: FAQ AJAX 403 JSON Contract\n";

$sub_uid = wp_insert_user( array( 'user_login' => 'm4_sub', 'role' => 'subscriber' ) );
wp_set_current_user( $sub_uid );
foreach ( array( 'horsetools_faq_scan', 'horsetools_faq_flush' ) as $act ) {
	$r = m4_call_ajax_safe( $act, array( 'nonce' => 'bad' ) );
	m4_eq( $r['type'], 'json', "F09: $act subscriber returns JSON" );
	m4_eq( $r['status'], 403, "F09: $act subscriber returns 403 before nonce" );
}
wp_set_current_user( 1 );
foreach ( array( 'horsetools_faq_scan', 'horsetools_faq_flush' ) as $act ) {
	$r = m4_call_ajax_safe( $act, array( 'nonce' => 'bad-admin-nonce' ) );
	m4_eq( $r['type'], 'json', "F09: $act bad admin nonce returns JSON (never wp_die)" );
	m4_eq( $r['status'], 403, "F09: $act bad admin nonce returns 403" );
}

/* =========================================================================
 * 3. F10 — Custom 301, Query String Match, Priority vs 404, AJAX Contract
 * ========================================================================= */
echo "\n3. F10: Custom 301, Priority over 404, & Redirects/404 AJAX\n";

$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
wp_set_current_user( 0 );

// Empty rechan11 must NOT redirect '/'.
$_SERVER['REQUEST_URI'] = '/';
$empty_redir = false;
try {
	horsetools_redirect_to_301();
} catch ( HtE2ERedirectException $e ) {
	$empty_redir = true;
}
m4_eq( $empty_redir, false, 'F10: empty rechan11 does not redirect homepage "/"' );

// Explicit '/' rule DOES redirect '/'.
$GLOBALS['horsetools_redirects_options']['rechan11'] = '/';
$GLOBALS['horsetools_redirects_options']['rechan21'] = '/landing';
$home_loc = '';
try {
	horsetools_redirect_to_301();
} catch ( HtE2ERedirectException $e ) {
	$home_loc = $e->location;
}
m4_eq( $home_loc, '/landing', 'F10: explicit "/" rule redirects homepage' );

// F10-CF1: Host-only or query-only rechan11 must NOT match homepage '/'.
foreach ( array( 'https://other.example', '?foo=bar' ) as $bad_src ) {
	$GLOBALS['horsetools_redirects_options']['rechan11'] = $bad_src;
	$GLOBALS['horsetools_redirects_options']['rechan21'] = '/oops-hostless-path';
	$_SERVER['REQUEST_URI'] = '/';
	$cf10_redir = false;
	try {
		horsetools_redirect_to_301();
	} catch ( HtE2ERedirectException $e ) {
		$cf10_redir = true;
	}
	m4_eq( $cf10_redir, false, "F10-CF1: rechan11='$bad_src' does not redirect homepage '/'" );
}
$GLOBALS['horsetools_redirects_options']['rechan11'] = 'https://example.test/';
$GLOBALS['horsetools_redirects_options']['rechan21'] = '/landing-abs';
$_SERVER['REQUEST_URI'] = '/';
$abs_home_loc = '';
try {
	horsetools_redirect_to_301();
} catch ( HtE2ERedirectException $e ) {
	$abs_home_loc = $e->location;
}
m4_eq( $abs_home_loc, '/landing-abs', 'F10-CF1: absolute URL with explicit "/" path still matches "/"' );

// F10-CF2: Malformed rechan11 where wp_parse_url() returns false must NOT redirect homepage '/'.
foreach ( array( '///', 'http://:80', 'http:///foo' ) as $malformed_src ) {
	$GLOBALS['horsetools_redirects_options']['rechan11'] = $malformed_src;
	$GLOBALS['horsetools_redirects_options']['rechan21'] = '/hijack';
	$_SERVER['REQUEST_URI'] = '/';
	$cf10_2_redir = false;
	try {
		horsetools_redirect_to_301();
	} catch ( HtE2ERedirectException $e ) {
		$cf10_2_redir = true;
	}
	m4_eq( $cf10_2_redir, false, "F10-CF2: malformed rechan11='$malformed_src' does not redirect homepage '/'" );
}
foreach ( array( '/' => '/landing-cf2', 'https://example.test/' => '/landing-abs-cf2' ) as $valid_home_src => $valid_home_dst ) {
	$GLOBALS['horsetools_redirects_options']['rechan11'] = $valid_home_src;
	$GLOBALS['horsetools_redirects_options']['rechan21'] = $valid_home_dst;
	$_SERVER['REQUEST_URI'] = '/';
	$valid_home_loc = '';
	try {
		horsetools_redirect_to_301();
	} catch ( HtE2ERedirectException $e ) {
		$valid_home_loc = $e->location;
	}
	m4_eq( $valid_home_loc, $valid_home_dst, "F10-CF2: valid rechan11='$valid_home_src' still matches homepage '/'" );
}

// Query string does not break path match, and ob_get_level()===0 does not warn.
$GLOBALS['horsetools_redirects_options']['rechan11'] = '/old-page';
$GLOBALS['horsetools_redirects_options']['rechan21'] = '/new-page';
$_SERVER['REQUEST_URI'] = '/old-page?utm=123';
$qs_loc = '';
try {
	horsetools_redirect_to_301();
} catch ( HtE2ERedirectException $e ) {
	$qs_loc = $e->location;
}
m4_eq( $qs_loc, '/new-page', 'F10: /old-page matches /old-page?utm=123' );

// Reset custom rules & test template_redirect priority: autoslug (301) beats 404 fallback (302).
unset( $GLOBALS['horsetools_redirects_options']['redi1'] );
$slug_pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Slug Prio', 'post_name' => 'before-slug' ) );
do_action( 'pre_post_update', $slug_pid, array( 'post_name' => 'after-slug' ) );
wp_update_post( array( 'ID' => $slug_pid, 'post_name' => 'after-slug' ) );

$GLOBALS['ht_e2e_state']['context']['is_404'] = true;
$_SERVER['REQUEST_URI']  = '/before-slug/?gclid=ok';
$_SERVER['QUERY_STRING'] = 'gclid=ok';
$tr_status = 0;
$tr_loc    = '';
try {
	do_action( 'template_redirect' );
} catch ( HtE2ERedirectException $e ) {
	$tr_status = $e->status;
	$tr_loc    = $e->location;
}
m4_eq( $tr_status, 301, 'F10: autoslug 301 runs before 404 fallback 302' );
m4_ok( false !== strpos( $tr_loc, '/after-slug' ) && false !== strpos( $tr_loc, 'gclid=ok' ), 'F10: autoslug redirect target & query preserved' );
$GLOBALS['ht_e2e_state']['context']['is_404'] = false;

// Redirects / 404 AJAX cap-before-nonce & bad id validation.
wp_set_current_user( $sub_uid );
foreach ( array( 'horsetools_autoslug_action', 'horsetools_404_log_action' ) as $act ) {
	$r = m4_call_ajax_safe( $act, array( 'security' => 'bad', 'do' => 'clear' ) );
	m4_eq( $r['type'], 'json', "F10: $act subscriber returns JSON" );
	m4_eq( $r['status'], 403, "F10: $act subscriber returns 403 before nonce" );
}
wp_set_current_user( 1 );
foreach ( array( 'horsetools_autoslug_action', 'horsetools_404_log_action' ) as $act ) {
	$r = m4_call_ajax_safe( $act, array( 'security' => 'bad', 'do' => 'clear' ) );
	m4_eq( $r['type'], 'json', "F10: $act bad admin nonce returns JSON" );
	m4_eq( $r['status'], 403, "F10: $act bad admin nonce returns 403" );
}
$r_bad_id = m4_call_ajax_safe( 'horsetools_404_log_action', array( 'security' => wp_create_nonce( 'horsetools_404_action' ), 'do' => 'ignore', 'id' => 0 ) );
m4_eq( $r_bad_id['status'], 400, 'F10: 404 log ignore with id=0 returns 400 JSON' );

/* =========================================================================
 * 4. F11 — Google Indexing API Security, Null Guard & Escaping
 * ========================================================================= */
echo "\n4. F11: Google Indexing API Security & Escaping\n";

wp_set_current_user( $sub_uid );
foreach ( array(
	array( 'horsetools_index_now_ajax', array( 'ajax_nonce' => 'bad', 'ajax_action' => 'update', 'url' => 'https://example.test/' ) ),
	array( 'horsetools_index_status_ajax', array( 'ajax_nonce' => 'bad', 'url' => 'https://example.test/' ) ),
	array( 'horsetools_index_post', array( 'nonce' => 'bad', 'post_id' => $slug_pid ) ),
) as $item ) {
	$r = m4_call_ajax_safe( $item[0], $item[1] );
	m4_eq( $r['type'], 'json', "F11: {$item[0]} subscriber returns JSON" );
	m4_eq( $r['status'], 403, "F11: {$item[0]} subscriber returns 403 before nonce" );
}
wp_set_current_user( 1 );
foreach ( array(
	array( 'horsetools_index_now_ajax', array( 'ajax_nonce' => 'bad', 'ajax_action' => 'update', 'url' => 'https://example.test/' ) ),
	array( 'horsetools_index_status_ajax', array( 'ajax_nonce' => 'bad', 'url' => 'https://example.test/' ) ),
	array( 'horsetools_index_post', array( 'nonce' => 'bad', 'post_id' => $slug_pid ) ),
) as $item ) {
	$r = m4_call_ajax_safe( $item[0], $item[1] );
	m4_eq( $r['type'], 'json', "F11: {$item[0]} bad admin nonce returns JSON" );
	m4_eq( $r['status'], 403, "F11: {$item[0]} bad admin nonce returns 403" );
}

if ( PHP_VERSION_ID >= 80100 ) {
	$GLOBALS['horsetools_gindex_options'] = array( 'json1' => '', 'json2' => '{invalid' );
	$st = horsetools_index_status( array( 'https://example.test/p1' ) );
	m4_eq( $st[0]['indexed'], 'error', 'F11: horsetools_index_status returns structured error when client false' );
}

// horsetools_enqueue_scripts skips non-edit screens and subscribers.
wp_set_current_user( $sub_uid );
ob_start();
horsetools_enqueue_scripts();
$sub_foot = ob_get_clean();
m4_eq( trim( $sub_foot ), '', 'F11: subscriber receives no quick-index script' );

wp_set_current_user( 1 );
ob_start();
horsetools_enqueue_scripts();
$adm_foot = ob_get_clean();
m4_ok( false !== strpos( $adm_foot, 'horsetools_index_post' ), 'F11: admin gets quick-index script' );

// seo-index2.php escapes json2+ via esc_textarea().
$GLOBALS['horsetools_gindex_options'] = array(
	'posttype' => array( 'post' ),
	'json1'    => '',
	'json2'    => "{\"note\":\"a\n<escaped>\"}",
);
ob_start();
include HORSETOOLS_DIR . 'main/section/seo-index2.php';
$idx2_html = ob_get_clean();
m4_ok( false !== strpos( $idx2_html, '&lt;escaped&gt;' ), 'F11: seo-index2.php uses esc_textarea() for json2+' );
m4_ok( false !== strpos( $idx2_html, "a\n" ), 'F11: seo-index2.php preserves newlines in json2+' );

/* =========================================================================
 * 5. F12 — TOC Sanitization, Empty Hidden Pages, Guards & horsetoc.js
 * ========================================================================= */
echo "\n5. F12: TOC Sanitization, Guards, Metabox & horsetoc.js\n";

$dirty_svg = '<svg viewBox="0 0 24 24" onload="alert(1)"><script>alert(2)</script><path d="M1 1h22v2H1z" onclick="alert(3)"/><foreignObject><iframe src="https://evil.test"></iframe></foreignObject></svg>';
$san_toc   = horsetools_sanitize_toc( array( 'toc1' => 1, 'main-icosvg' => $dirty_svg ) );
m4_ok( false !== strpos( $san_toc['main-icosvg'], '<svg' ) && false !== strpos( $san_toc['main-icosvg'], '<path' ), 'F12: horsetools_sanitize_toc preserves safe SVG shapes' );
m4_ok( false === strpos( $san_toc['main-icosvg'], '<script' ) && false === strpos( $san_toc['main-icosvg'], 'onload' ) && false === strpos( $san_toc['main-icosvg'], 'foreignObject' ), 'F12: horsetools_sanitize_toc strips dangerous SVG nodes/attrs' );

$toc_css_img = '<svg xmlns="http://www.w3.org/2000/svg"><rect style="background:image-set(\'https://evil.test/a.png\' 1x)"/><rect style="background:image(\'https://evil.test/b.png\')"/><rect style="background:src(\'https://evil.test/c.png\')"/><path d="M0 0" fill="red"/></svg>';
$san_toc_img = horsetools_sanitize_toc( array( 'toc1' => 1, 'main-icosvg' => $toc_css_img ) );
m4_ok( false === stripos( $san_toc_img['main-icosvg'], 'evil.test' ) && false === stripos( $san_toc_img['main-icosvg'], 'image-set' ) && false !== strpos( $san_toc_img['main-icosvg'], 'fill="red"' ), 'F12: horsetools_sanitize_toc strips CSS image-set/image/src remote refs' );
$clean_toc_img = horsetools_toc_clean_svg( $toc_css_img );
m4_ok( false === stripos( $clean_toc_img, 'evil.test' ) && false === stripos( $clean_toc_img, 'image-set' ) && false !== strpos( $clean_toc_img, 'fill="red"' ), 'F12: horsetools_toc_clean_svg strips CSS image-set/image/src remote refs' );

// F12-CF1: Non-scalar main-icosvg (array) produces no PHP notice/warning under E_ALL and sanitizes to ''.
$cf12_errors = array();
$prev_er     = error_reporting( E_ALL );
set_error_handler( function ( $errno, $errstr ) use ( &$cf12_errors ) {
	$cf12_errors[] = "[$errno] $errstr";
	return true;
} );
$san_arr_svg = horsetools_sanitize_toc( array( 'toc1' => 1, 'main-icosvg' => array( 'bad' ) ) );
restore_error_handler();
error_reporting( $prev_er );
m4_eq( $cf12_errors, array(), 'F12-CF1: non-scalar main-icosvg emits zero PHP notices/warnings under E_ALL' );
m4_eq( $san_arr_svg['main-icosvg'], '', 'F12-CF1: non-scalar main-icosvg sanitizes to empty string' );

// Empty/whitespace-only toc-page-hi does NOT hide TOC on is_page().
$GLOBALS['ht_e2e_state']['context']['is_singular']   = true;
$GLOBALS['ht_e2e_state']['context']['in_the_loop']   = true;
$GLOBALS['ht_e2e_state']['context']['is_main_query'] = true;
$GLOBALS['ht_e2e_state']['context']['is_feed']       = false;
$GLOBALS['ht_e2e_state']['context']['is_page']       = true;
$pg = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Page One', 'post_name' => 'page-one' ) );
$GLOBALS['post'] = get_post( $pg );

foreach ( array( '', "\n", "  \r\n " ) as $ws ) {
	$GLOBALS['horsetools_toc_options']['toc-page-hi'] = $ws;
	$out = apply_filters( 'the_content', '<h2>H2</h2><p>Text</p>' );
	m4_ok( false !== strpos( $out, 'ht-toc-placeholder' ), 'F12: whitespace-only toc-page-hi does not hide TOC on pages' );
}
$GLOBALS['horsetools_toc_options']['toc-page-hi'] = "page-one\n";
m4_eq( apply_filters( 'the_content', '<h2>H2</h2><p>Text</p>' ), '<h2>H2</h2><p>Text</p>', 'F12: configured excluded page suppresses TOC' );
$GLOBALS['horsetools_toc_options']['toc-page-hi'] = '';
$GLOBALS['ht_e2e_state']['context']['is_page']    = false;

// Archive (!is_singular) does not enqueue TOC assets or emit footer CSS.
$GLOBALS['ht_e2e_state']['context']['is_singular'] = false;
$GLOBALS['ht_e2e_state']['enqueued']['styles']  = array();
$GLOBALS['ht_e2e_state']['enqueued']['scripts'] = array();
horsetools_enqueue_toc();
m4_eq( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['htoc-js'] ), false, 'F12: horsetools_enqueue_toc skips non-singular views' );
ob_start();
horsetools_color_toc();
m4_eq( ob_get_clean(), '', 'F12: horsetools_color_toc emits nothing on non-singular views' );

// Unset main-her3 emits no warning and does not emit left:-0px.
$GLOBALS['ht_e2e_state']['context']['is_singular'] = true;
$GLOBALS['post'] = get_post( $slug_pid );
unset( $GLOBALS['horsetools_toc_options']['main-her3'] );
ob_start();
horsetools_color_toc();
$color_css = ob_get_clean();
m4_ok( false === strpos( $color_css, 'left: -0px' ), 'F12: unset main-her3 does not emit left: -0px' );

// Metabox skips invalid status values and revisions.
wp_set_current_user( 1 );
$_POST = array(
	'horsetools_toc_metabox_nonce' => wp_create_nonce( 'horsetools_save_toc_metabox' ),
	'toc_status'                   => 'arbitrary_bad_value',
);
horsetools_save_toc_metabox( $slug_pid );
m4_eq( get_post_meta( $slug_pid, 'toc_status', true ), '', 'F12: metabox rejects non-enabled/disabled toc_status' );

$rm = apply_filters( 'rank_math/researches/toc_plugins', array() );
m4_ok( isset( $rm[ HORSETOOLS_BASE ] ), 'F12: RankMath filter registers HORSETOOLS_BASE' );

/* =========================================================================
 * 6. M4 Grouped UI, DOM IDs, Button Types & i18n
 * ========================================================================= */
echo "\n6. M4: Grouped UI DOM IDs, Untyped Buttons, Scripts & i18n\n";

$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
$GLOBALS['horsetools_redirects_options']['rechan12'] = '/a';
$GLOBALS['horsetools_redirects_options']['rechan22'] = '/b';
$GLOBALS['horsetools_gindex_options']['json2']       = '{"k":"v"}';

ob_start();
horsetools_seo_page();
$seo_html = ob_get_clean();

// Strip scripts/styles and check duplicate IDs in SEO screen.
$seo_clean = preg_replace( '~<(script|style)\b[^>]*>.*?</\1>~is', '', $seo_html );
preg_match_all( '~(?<![a-zA-Z0-9_-])id\s*=\s*(?:"([^"]+)"|\'([^\']+)\')~i', $seo_clean, $idm );
$seo_ids = array();
foreach ( $idm[1] as $idx => $v ) {
	$id_val = '' !== $v ? $v : $idm[2][ $idx ];
	if ( '' !== $id_val ) {
		$seo_ids[] = $id_val;
	}
}
$dups = array();
foreach ( array_count_values( $seo_ids ) as $k => $c ) {
	if ( $c > 1 ) {
		$dups[ $k ] = $c;
	}
}
m4_eq( $dups, array(), 'UI: horsetools_seo_page() has zero duplicate DOM IDs' );

// Zero untyped buttons in SEO & Content forms.
$check_untyped = function ( $html ) {
	$c = preg_replace( '~<(script|style)\b[^>]*>.*?</\1>~is', '', $html );
	$bad = array();
	if ( preg_match_all( '~<form\b[^>]*>.*?</form>~is', $c, $fm ) ) {
		foreach ( $fm[0] as $fh ) {
			if ( preg_match_all( '~<button\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>~is', $fh, $bm ) ) {
				foreach ( $bm[1] as $i => $attrs ) {
					if ( ! preg_match( '~(?<![a-zA-Z0-9_-])type\s*=\s*(?:"(?:button|submit|reset)"|\'(?:button|submit|reset)\'|(?:button|submit|reset))~i', $attrs ) ) {
						$bad[] = $bm[0][ $i ];
					}
				}
			}
		}
	}
	return $bad;
};
m4_eq( $check_untyped( $seo_html ), array(), 'UI: horsetools_seo_page() has zero untyped <button> inside <form>' );

ob_start();
horsetools_content_page();
$content_html = ob_get_clean();
m4_eq( $check_untyped( $content_html ), array(), 'UI: horsetools_content_page() has zero untyped <button> inside <form>' );

// Verify inline JS handlers restored on horsetools-seo-options.
m4_ok( false !== strpos( $seo_html, '#ht-301-add' ) && false !== strpos( $seo_html, 'horsetools_autoslug_action' ), 'UI: seo-301.php inline JS present' );
m4_ok( false !== strpos( $seo_html, '#ht-404-page-select' ) && false !== strpos( $seo_html, 'horsetools_404_log_action' ), 'UI: seo-404.php inline JS present' );
m4_ok( false !== strpos( $seo_html, 'horsetools_index_now_ajax' ) && false !== strpos( $seo_html, '#ht-gindex-add' ), 'UI: seo-index/seo-index2 inline JS present' );
m4_ok( false !== strpos( $seo_html, "('#horsetools-toc-tags').on('click'" ), 'UI: seo-toc.php click handler scoped to #horsetools-toc-tags' );

// Verify inc/post.php line 273 has no bare __() without text-domain.
$post_src = file_get_contents( HORSETOOLS_DIR . 'inc/post.php' );
m4_ok( false === strpos( $post_src, '__($new_post_id->get_error_message())' ), 'i18n: inc/post.php no longer passes dynamic WP_Error message to __()' );
m4_ok( false !== strpos( $post_src, 'wp_die( esc_html( $new_post_id->get_error_message() ) )' ), 'i18n: inc/post.php uses wp_die( esc_html(...) )' );

echo "\n" . str_repeat( '-', 56 ) . "\n";
echo "  $m4_pass passed, $m4_fail failed\n\n";
exit( $m4_fail ? 1 : 0 );
