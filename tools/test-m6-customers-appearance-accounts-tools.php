<?php
/**
 * Milestone 6 Regression & Unit Test Suite:
 * - F14: Customers & Conversion (inc/chat*.php, inc/woo.php, inc/notify.php, inc/ads.php, link/chat/*, link/notify/*)
 * - F15: Appearance, Custom Login, Search & Fonts (inc/main.php, inc/custom.php, inc/search.php, inc/font.php, modal/modal.php, inc/2fa.php, link/search/*, link/darkmode/*, link/hover/*)
 * - F16: Accounts & Mail (inc/user.php, inc/mail*.php, link/upload-avatar.js)
 * - F17: Tools, Code & Debug (inc/tool.php, inc/code.php, inc/debug.php, main/section/tl-debug1.php, tl-code*.php)
 *
 * Usage: php tools/test-m6-customers-appearance-accounts-tools.php
 */

require_once __DIR__ . '/e2e/lib/wp-shim.php';

$m6_pass = 0;
$m6_fail = 0;

function m6_eq( $got, $want, $what ) {
	global $m6_pass, $m6_fail;
	if ( $got === $want ) {
		$m6_pass++;
		echo "  ok    $what\n";
	} else {
		$m6_fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function m6_ok( $cond, $what ) {
	m6_eq( (bool) $cond, true, $what );
}

function m6_call_ajax_safe( $action, array $post_data ) {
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

function m6_run_node_json( $js_body ) {
	$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
	$script  = $sandbox . '/ht-m6-node-' . str_replace( '.', '', uniqid( '', true ) ) . '.mjs';
	$runner  = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/js-runner.mjs' );
	$code    = "import { pathToFileURL } from 'node:url';\n"
		. 'const { createSandbox } = await import(pathToFileURL(' . json_encode( $runner ) . ").href);\n"
		. $js_body . "\n";
	file_put_contents( $script, $code );

	$node_bin = getenv( 'HORSETOOLS_NODE_BIN' ) ? getenv( 'HORSETOOLS_NODE_BIN' ) : 'node';
	$quote    = function ( $arg ) {
		if ( DIRECTORY_SEPARATOR === '\\' ) {
			$s = (string) $arg;
			if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
				return $s;
			}
			return '"' . str_replace( '"', '\"', $s ) . '"';
		}
		return escapeshellarg( (string) $arg );
	};
	$cmd  = $quote( $node_bin ) . ' ' . $quote( $script );
	$opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
	$desc = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) );
	try {
		$proc = proc_open( $cmd, $desc, $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
		if ( ! is_resource( $proc ) ) {
			return array( 'error' => 'proc_open_failed' );
		}
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$exit = proc_close( $proc );
		if ( 0 !== $exit ) {
			return array( 'error' => "exit=$exit $stderr $stdout" );
		}
		$decoded = json_decode( trim( $stdout ), true );
		return is_array( $decoded ) ? $decoded : array( 'error' => "bad_json: $stdout" );
	} finally {
		@unlink( $script );
	}
}

/* =========================================================================
 * Boot Plugin With M6 Modules Enabled
 * ========================================================================= */
if ( ! class_exists( 'WooCommerce' ) ) {
	class WooCommerce {}
}

$GLOBALS['horsetools_options'] = array(
	'chat'           => 1,
	'chat-nav1'      => 1,
	'chat-nav01'     => 1,
	'chat-bot'       => 10,
	'chat-lr'        => 10,
	'chat-co1'       => '#123456',
	'chat-co2'       => '#654321',
	'track-contact1' => 1,
	'woo'            => 1,
	'woo-text3'      => 'Contact Us',
	'woo-tele1'      => 1,
	'woo-tele11'     => '123456:BOT_TOKEN',
	'woo-tele12'     => '99999',
	'main'           => 1,
	'main-mode1'     => 1,
	'custom'         => 1,
	'custom-ad1'     => 1,
	'custom-bg1'     => 'Auto',
	'custom-chan1'   => 1,
	'custom-chan11'  => 'secret-gate',
	'user'           => 1,
	'user-ava1'      => 1,
	'mail'           => 1,
	'mail-gsmtp1'    => 1,
	'mail-gsmtp12'   => 'sender@example.com',
	'mail-gsmtp16'   => '587',
	'tool'           => 1,
	'scuri'          => 1,
	'scuri-2fa1'     => 1,
);
$GLOBALS['horsetools_extend_options'] = array(
	'notify' => 1,
	'ads'    => 1,
	'search' => 1,
	'font'   => 1,
	'debug'  => 1,
);
$GLOBALS['horsetools_notify_options'] = array(
	'notify-lock1'  => 1,
	'notify-notis1' => 1,
);
$GLOBALS['horsetools_ads_options'] = array(
	'ads-sense1'    => 1,
	'ads-sense-c1'  => 'p',
	'ads-sense-c2'  => '-5',
	'ads-sense-c3'  => '<div class="ht-ad-unit">AD</div>',
	'posttype'      => array( 'post' ),
);
$GLOBALS['horsetools_search_options'] = array(
	'main-search1'        => 1,
	'main-search-posttype'=> array( 'post' ),
);
$GLOBALS['horsetools_font_options'] = array(
	'font1' => 1,
);
$GLOBALS['horsetools_fontset_options'] = array(
	'font14' => 'TestFont',
);

$boot_cfg = array(
	'fire_init' => false,
	'context'   => array(
		'is_admin'      => true,
		'is_singular'   => true,
		'in_the_loop'   => true,
		'is_main_query' => true,
		'is_feed'       => false,
		'now'           => gmmktime( 12, 0, 0, 12, 7, 2026 ),
	),
	'options'   => array(
		'horsetools_settings'        => $GLOBALS['horsetools_options'],
		'horsetools_extend_settings' => $GLOBALS['horsetools_extend_options'],
		'horsetools_notify_settings' => $GLOBALS['horsetools_notify_options'],
		'horsetools_ads_settings'    => $GLOBALS['horsetools_ads_options'],
		'horsetools_search_settings' => $GLOBALS['horsetools_search_options'],
		'horsetools_font_settings'   => $GLOBALS['horsetools_font_options'],
		'horsetools_fontset_settings'=> $GLOBALS['horsetools_fontset_options'],
	),
);
ht_e2e_reset_wp( $boot_cfg );
$GLOBALS['horsetools_options']         = get_option( 'horsetools_settings', array() );
$GLOBALS['horsetools_extend_options']  = get_option( 'horsetools_extend_settings', array() );
$GLOBALS['horsetools_notify_options']  = get_option( 'horsetools_notify_settings', array() );
$GLOBALS['horsetools_ads_options']     = get_option( 'horsetools_ads_settings', array() );
$GLOBALS['horsetools_search_options']  = get_option( 'horsetools_search_settings', array() );
$GLOBALS['horsetools_font_options']    = get_option( 'horsetools_font_settings', array() );
$GLOBALS['horsetools_fontset_options'] = get_option( 'horsetools_fontset_settings', array() );
$boot_cfg['reset'] = false;
ht_e2e_boot_plugin( $boot_cfg );

do_action( 'plugins_loaded' );
do_action( 'init' );
do_action( 'admin_menu' );
do_action( 'admin_init' );
require_once HORSETOOLS_DIR . 'inc/chat-services.php';
$m6_sub_id = wp_insert_user( array( 'user_login' => 'm6_sub', 'role' => 'subscriber' ) );

echo "[1] F14: Chat SVG sanitization, services/track 403 cap-before-nonce, Ads, Woo, Notify\n";

$evil_svg = '<svg viewBox="0 0 24 24" onload="alert(1)"><script>alert(2)</script>'
	. '<foreignObject><div>evil</div></foreignObject>'
	. '<iframe src="https://evil.test"></iframe>'
	. '<path d="M1 1" onclick="alert(3)" style="background:url(https://evil.test/x);color:red"/>'
	. '<use xlink:href="javascript:alert(4)" href="https://evil.test/s.svg#a"/>'
	. '<use href="#local-icon"/></svg>';
$clean_svg = horsetools_chat_sanitize_svg( $evil_svg );
m6_ok( false !== strpos( $clean_svg, '<svg' ) && false !== strpos( $clean_svg, '<path' ), 'chat_sanitize_svg preserves vector tags' );
m6_ok( false === stripos( $clean_svg, '<script' ), 'chat_sanitize_svg strips <script>' );
m6_ok( false === stripos( $clean_svg, 'onload' ) && false === stripos( $clean_svg, 'onclick' ), 'chat_sanitize_svg strips event handlers' );
m6_ok( false === stripos( $clean_svg, 'foreignObject' ) && false === stripos( $clean_svg, '<iframe' ), 'chat_sanitize_svg strips foreignObject & iframe' );
m6_ok( false === stripos( $clean_svg, 'javascript:' ) && false === stripos( $clean_svg, 'evil.test' ), 'chat_sanitize_svg strips external/JS hrefs & CSS url()' );
m6_ok( false !== strpos( $clean_svg, 'href="#local-icon"' ), 'chat_sanitize_svg preserves local #id <use> href' );
m6_ok( '<i class="ti ti-phone" aria-hidden="true"></i>' === horsetools_chat_sanitize_svg( '<i class="ti ti-phone"></i>' ), 'chat_sanitize_svg preserves Tabler icon <i>' );

// Iteration 2 SVG adversarial regression probes
$root_href_svg = horsetools_chat_sanitize_svg( '<svg viewBox="0 0 24 24" href="https://evil.test" xlink:href="https://evil.test"><path d="M0 0"/></svg>' );
m6_ok( false !== strpos( $root_href_svg, '<svg' ) && false !== strpos( $root_href_svg, '<path' ) && false === stripos( $root_href_svg, 'evil.test' ), 'chat_sanitize_svg strips root <svg> external href/xlink:href' );

$url_bypass_svg = horsetools_chat_sanitize_svg( '<svg viewBox="0 0 24 24"><defs><linearGradient id="grad1"/></defs><path d="M0 0" fill="url(https://evil.test/x)" stroke="url(https://evil.test/s)" style="background:url/**/(https://evil.test/x);color:\\75rl(https://evil.test/e)"/><path d="M1 1" fill="url(#grad1)" style="stroke:url(#grad1);opacity:0.5"/></svg>' );
m6_ok( false === stripos( $url_bypass_svg, 'evil.test' ) && false !== strpos( $url_bypass_svg, 'url(#grad1)' ) && false !== strpos( $url_bypass_svg, '<path' ), 'chat_sanitize_svg strips external url()/CSS comments/escapes while keeping local url(#grad1)' );

$doctype_subset_svg = horsetools_chat_sanitize_svg( '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "https://evil.test/xxe">]><svg viewBox="0 0 24 24"><path d="M0 0"/></svg>' );
m6_ok( false === stripos( $doctype_subset_svg, 'evil.test' ) && false === strpos( $doctype_subset_svg, ']>' ) && false !== strpos( $doctype_subset_svg, '<path' ), 'chat_sanitize_svg strips DOCTYPE internal subset without ]> leak' );

// Valid-XML DOCTYPE/comment/entity vectors preserve <path d="M0 0" while stripping evil payloads
$valid_xml_vectors = array(
	'doctype_quoted_bracket'     => '<!DOCTYPE svg [<!ENTITY x "[evil]">]><svg viewBox="0 0 24 24"><path d="M0 0"/></svg>',
	'doctype_quoted_bracket_img' => '<!DOCTYPE svg [<!ENTITY x "]><img src=x onerror=alert(1)>">]><svg viewBox="0 0 24 24"><path d="M0 0"/></svg>',
	'comment_leading_svg'        => '<!-- <svg fill="&#117;rl(https://evil.test/x)"> --><svg viewBox="0 0 24 24"><path d="M0 0"/></svg>',
	'entity_dec_fill'            => '<svg viewBox="0 0 24 24"><path fill="&#117;rl(https://evil.test/x)" d="M0 0"/></svg>',
	'entity_hex_fill'            => '<svg viewBox="0 0 24 24"><path fill="&#x0075;rl(https://evil.test/x)" d="M0 0"/></svg>',
	'entity_paren_fill'          => '<svg viewBox="0 0 24 24"><path fill="url&#40;https://evil.test/x)" d="M0 0"/></svg>',
	'entity_dec_style'           => '<svg viewBox="0 0 24 24"><path style="background:&#117;rl(https://evil.test/x)" d="M0 0"/></svg>',
	'double_encoded_entity'      => '<svg viewBox="0 0 24 24"><path fill="&#38;#117;rl(https://evil.test/x)" d="M0 0"/></svg>',
	'css_image_set'              => '<svg viewBox="0 0 24 24"><path style="background:image-set(\'https://evil.test/a.png\' 1x)" d="M0 0"/></svg>',
	'css_webkit_image_set'       => '<svg viewBox="0 0 24 24"><path style="background:-webkit-image-set(\'https://evil.test/a.png\' 1x)" d="M0 0"/></svg>',
	'css_image_fn'               => '<svg viewBox="0 0 24 24"><path style="background:image(\'https://evil.test/a.png\')" d="M0 0"/></svg>',
	'css_src_fn'                 => '<svg viewBox="0 0 24 24"><path style="background:src(\'https://evil.test/a.png\')" d="M0 0"/></svg>',
	'css_esc_image_set'          => '<svg viewBox="0 0 24 24"><path style="background:\\69 mage-set(\'https://evil.test/a.png\' 1x)" d="M0 0"/></svg>',
	'css_esc_image'              => '<svg viewBox="0 0 24 24"><path style="background:im\\61 ge(\'https://evil.test/a.png\')" d="M0 0"/></svg>',
	'bare_scheme_and_proto_rel'  => '<svg viewBox="0 0 24 24"><path fill="https://evil.test/a.png" stroke="//evil.test/b.png" d="M0 0"/></svg>',
);
foreach ( $valid_xml_vectors as $v_label => $v_input ) {
	$v_out = horsetools_chat_sanitize_svg( $v_input );
	m6_ok(
		0 === strpos( $v_out, '<svg' )
			&& false === stripos( $v_out, 'evil.test' )
			&& false === stripos( $v_out, 'image-set' )
			&& false === strpos( $v_out, ']>' )
			&& false === strpos( $v_out, '">]>' )
			&& false === stripos( $v_out, '<img' )
			&& false === strpos( $v_out, '-->' )
			&& false !== strpos( $v_out, '<path' )
			&& false !== strpos( $v_out, 'd="M0 0"' ),
		"chat_sanitize_svg vector [$v_label] strips payload cleanly and preserves <path d=\"M0 0\""
	);
}

// Malformed XML MUST fail closed to '' when DOMDocument is available
$malformed_vectors = array(
	'attr_smuggled_svg'      => '<foo data-x="<svg/>"/>',
	'unclosed_cdata'         => '<svg><title><![CDATA[x</svg>',
	'unclosed_g'             => '<svg><g><rect/></svg>',
	'multi_root_svg'         => '<root><svg xmlns="http://www.w3.org/2000/svg"/><svg xmlns="http://www.w3.org/2000/svg"/></root>',
	'doctype_unquoted_use'   => '<!DOCTYPE svg [<!ENTITY x "y">]><svg viewBox="0 0 24 24"><use href=https://evil.test/u /><path d="M0 0"/></svg>',
	'doctype_nospace_fill'   => '<!DOCTYPE svg [<!ENTITY x "a]b">]><svg viewBox="0 0 24 24"><path d="M0 0"fill=url(https://evil.test/x)/></svg>',
	'doctype_nospace_href'   => '<!DOCTYPE svg [<!ENTITY x "a]b">]><svg viewBox="0 0 24 24"href="https://evil.test"><path d="M0 0"/></svg>',
	'bare_amp_nospace'       => '<svg viewBox="0 0 24 24"><path d="M0 0"fill=url(https://evil.test/x)/>&</svg>',
	'slash_delim_fill'       => '<svg viewBox="0 0 24 24"><path d="M0 0"/fill="url(https://evil.test/x)"/></svg>',
	'slash_delim_onload'     => '<svg viewBox="0 0 24 24"><path d="M0 0"/onload="alert(1)"/></svg>',
	'semicolonless_entity'   => '<svg viewBox="0 0 24 24"><path fill="&#117rl(https://evil.test/x)" d="M0 0"/></svg>',
);
foreach ( $malformed_vectors as $m_label => $m_input ) {
	m6_eq( horsetools_chat_sanitize_svg( $m_input ), '', "chat_sanitize_svg fails closed on malformed XML [$m_label]" );
}

$prefix_junk_svg = horsetools_chat_sanitize_svg( 'junk<script>alert(1)</script><svg viewBox="0 0 24 24"><path d="M0 0"/></svg>' );
m6_ok( false === stripos( $prefix_junk_svg, '<script' ) && false === strpos( $prefix_junk_svg, 'junk' ) && false !== strpos( $prefix_junk_svg, '<path d="M0 0"' ), 'chat_sanitize_svg discards non-<svg prefix junk' );

$r3_unclosed_comment = horsetools_chat_sanitize_svg( '<!-- <svg viewBox="0 0 24 24"><path d="M0 0"/></svg>' );
m6_eq( $r3_unclosed_comment, '', 'chat_sanitize_svg strips unclosed leading XML comment' );
$r4_cdata = horsetools_chat_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><title><![CDATA[</title><script>alert(1)</script>]]></title></svg>' );
m6_ok( false === stripos( $r4_cdata, 'CDATA' ) && false === stripos( $r4_cdata, '<script' ) && false !== strpos( $r4_cdata, '&lt;script&gt;' ), 'chat_sanitize_svg flattens CDATA to escaped text' );
$r4_split = horsetools_chat_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><title><![CDATA[<!--]]></title><path d="M0 0"/><title><![CDATA[--><script>alert(1)</script>]]></title></svg>' );
m6_ok( false === stripos( $r4_split, 'CDATA' ) && false === stripos( $r4_split, '<script' ) && false !== strpos( $r4_split, '<path d="M0 0"' ), 'chat_sanitize_svg does not merge comments across CDATA boundaries' );

m6_ok( function_exists( 'horsetools_chat_new_channels' ) && is_array( horsetools_chat_new_channels() ), 'horsetools_chat_new_channels() hoisted cleanly' );

// Cap-before-nonce on services save & track probe
wp_set_current_user( $m6_sub_id );
$resp = m6_call_ajax_safe( 'horsetools_services_save', array( 'nonce' => 'bad', 'items' => array() ) );
m6_eq( $resp['status'], 403, 'services_save subscriber returns 403' );
m6_eq( $resp['success'], false, 'services_save subscriber JSON error' );

$resp_trk = m6_call_ajax_safe( 'horsetools_track_probe', array( 'nonce' => 'bad' ) );
m6_eq( $resp_trk['status'], 403, 'horsetools_track_probe subscriber returns 403' );

wp_set_current_user( 1 );
$resp_bad_nonce = m6_call_ajax_safe( 'horsetools_services_save', array( 'nonce' => 'invalid-nonce' ) );
m6_eq( $resp_bad_nonce['status'], 403, 'services_save admin bad nonce returns 403' );
$resp_trk_bad = m6_call_ajax_safe( 'horsetools_track_probe', array( '_wpnonce' => 'invalid-nonce' ) );
m6_eq( $resp_trk_bad['status'], 403, 'horsetools_track_probe admin bad nonce returns 403' );

// Ads guards: singular / in_the_loop / is_feed / interval=0
$m6_pid = wp_insert_post( array( 'post_title' => 'Ad Target', 'post_type' => 'post', 'post_status' => 'publish' ) );
$GLOBALS['ht_e2e_state']['context']['current_post_id'] = $m6_pid;
$GLOBALS['post'] = get_post( $m6_pid );
$GLOBALS['ht_e2e_state']['context']['is_singular'] = false;
$sample_html = '<p>One</p><p>Two</p>';
m6_eq( horsetools_adsense_content_custom( $sample_html ), $sample_html, 'adsense skips non-singular views' );
$GLOBALS['ht_e2e_state']['context']['is_singular'] = true;
$GLOBALS['ht_e2e_state']['context']['is_feed']     = true;
m6_eq( horsetools_adsense_content_custom( $sample_html ), $sample_html, 'adsense skips feed views' );
$GLOBALS['ht_e2e_state']['context']['is_feed']     = false;
$GLOBALS['ht_e2e_state']['context']['is_admin']    = false;
$ad_injected = horsetools_adsense_content_custom( $sample_html );
m6_ok( false !== strpos( $ad_injected, 'ht-ad-unit' ), 'adsense injects cleanly with interval=-5 clamped to >=1' );
m6_ok( false !== strpos( horsetools_adsense_after( '<div class="ht-ad-unit">AD</div>', 0, $sample_html, 'p[foo' ), 'ht-ad-unit' ), 'adsense_after sanitizes non-allowlisted regex tag safely' );
$GLOBALS['ht_e2e_state']['context']['is_admin']    = true;

// Woo null order guard + HTML escaping in Telegram payload
horsetools_woo_telegram( 999999 );
m6_ok( true, 'horsetools_woo_telegram(invalid_id) returns safely without fatal' );

$GLOBALS['ht_e2e_state']['http_log'] = array();
$GLOBALS['ht_e2e_state']['wc_orders'][42] = new class {
	public function get_data() {
		return array(
			'billing' => array(
				'first_name' => '<First>',
				'last_name'  => '<b>Last</b>',
				'phone'      => '0900&123',
			),
		);
	}
};
horsetools_woo_telegram( 42 );
$tg_req  = ! empty( $GLOBALS['ht_e2e_state']['http_log'] ) ? end( $GLOBALS['ht_e2e_state']['http_log'] ) : array();
$tg_body = ! empty( $tg_req['args']['body']['text'] )
	? $tg_req['args']['body']['text']
	: '';
m6_ok( '' !== $tg_body && false === strpos( $tg_body, '<First>' ) && false !== strpos( $tg_body, '&lt;First&gt;' ), 'woo_telegram escapes customer fields in HTML parse_mode' );

echo "[2] F15: modal custom-chan1, 2FA redirect_login, custom login, search, font, main\n";

$GLOBALS['horsetools_options']['custom']       = 1;
$GLOBALS['horsetools_options']['custom-chan1'] = 1;
$url_2fa = horsetools_2fa_login_url( array( 'ht_2fa' => 1 ) );
m6_ok( false !== strpos( $url_2fa, 'redirect_login=' ), 'horsetools_2fa_login_url preserves redirect_login when custom-chan1 is active' );

ob_start();
horsetools_custom_login_admin();
$login_css = ob_get_clean();
m6_ok( false === stripos( $login_css, 'picsum.photos' ), 'custom login Auto background uses zero external picsum.photos CDN' );
m6_ok( false !== strpos( $login_css, 'linear-gradient' ), 'custom login Auto background emits local CSS gradient' );

$modal_src = file_get_contents( HORSETOOLS_DIR . 'modal/modal.php' );
m6_ok( (bool) preg_match( "/'custom'\s*=>\s*array\([^)]*'custom-chan1'/", $modal_src ), 'modal.php includes custom-chan1 in custom orphan-key cleanup' );

m6_eq( horsetools_darkmode_shortcode( array() ), '', '[horsedark] shortcode returns empty string' );

// Search AJAX: 403 cap-before-nonce + preserve {page, count} contract
wp_set_current_user( $m6_sub_id );
$resp_s_sub = m6_call_ajax_safe( 'horsetools_json_get', array( 'nonce' => 'bad', 'page' => 1 ) );
m6_eq( $resp_s_sub['status'], 403, 'search json_get subscriber returns 403' );
$resp_d_sub = m6_call_ajax_safe( 'horsetools_json_del', array( 'nonce' => 'bad' ) );
m6_eq( $resp_d_sub['status'], 403, 'search json_del subscriber returns 403' );

wp_set_current_user( 1 );
$resp_s_bad = m6_call_ajax_safe( 'horsetools_json_get', array( 'security' => 'invalid', 'page' => 1 ) );
m6_eq( $resp_s_bad['status'], 403, 'search json_get admin bad nonce returns 403' );
$search_nonce = wp_create_nonce( 'horsetools_search_get' );
$resp_s_ok = m6_call_ajax_safe( 'horsetools_json_get', array( 'security' => $search_nonce, 'page' => 1 ) );
$decoded_s = json_decode( $resp_s_ok['output'], true );
m6_ok( is_array( $decoded_s ) && array_key_exists( 'page', $decoded_s ) && array_key_exists( 'count', $decoded_s ), 'search json_get preserves {page, count} JSON contract' );

// Font AJAX: 403 cap-before-nonce + bdy h6 typo fixed
wp_set_current_user( $m6_sub_id );
$resp_f_sub = m6_call_ajax_safe( 'horsetools_upload_fonts', array( '_ajax_nonce' => 'bad' ) );
m6_eq( $resp_f_sub['status'], 403, 'font upload subscriber returns 403' );
wp_set_current_user( 1 );
$resp_f_bad = m6_call_ajax_safe( 'horsetools_upload_fonts', array( '_ajax_nonce' => 'invalid' ) );
m6_eq( $resp_f_bad['status'], 403, 'font upload admin bad nonce returns 403' );

m6_eq( horsetools_get_uploaded_font_data(), array(), 'horsetools_get_uploaded_font_data handles missing/non-string data safely' );
update_option( 'horsetools_font_settings', wp_json_encode( array( 'k1' => array( 'font_name' => 'TestFont', 'font_url' => 'https://example.com/a.woff2', 'path' => '' ) ) ) );
ob_start();
horsetools_font_sethead();
$font_css = ob_get_clean();
m6_ok( false !== strpos( $font_css, 'body h6' ) && false === strpos( $font_css, 'bdy h6' ), 'font_sethead emits body h6 (no bdy h6 typo)' );

// Iteration 2 Font AJAX regression probes: 400 JSON on missing name / bad extension, wp_die() + '1' on valid upload
$font_nonce = wp_create_nonce( 'horsetools_font_nonce' );
$tmp_woff2  = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/m6-test-font.woff2';
file_put_contents( $tmp_woff2, "wOF2\x00\x01\x00\x00" );
$prev_files = $_FILES;
try {
	$_FILES = array(
		'horsetools_upload_file' => array(
			'name'     => 'm6-test-font.woff2',
			'type'     => 'font/woff2',
			'tmp_name' => $tmp_woff2,
			'error'    => 0,
			'size'     => 8,
		),
	);
	$resp_f_noname = m6_call_ajax_safe( 'horsetools_upload_fonts', array( 'security' => $font_nonce ) );
	m6_eq( $resp_f_noname['status'], 400, 'font upload missing horsetools_font_name returns 400' );
	m6_eq( $resp_f_noname['success'], false, 'font upload missing horsetools_font_name returns JSON error' );
	m6_eq( $resp_f_noname['threw'], true, 'font upload missing horsetools_font_name uses wp_die' );

	$_FILES['horsetools_upload_file']['name'] = 'evil.php';
	$resp_f_badext = m6_call_ajax_safe( 'horsetools_upload_fonts', array( 'security' => $font_nonce, 'horsetools_font_name' => 'BadExtFont' ) );
	m6_eq( $resp_f_badext['status'], 400, 'font upload disallowed extension returns 400' );
	m6_eq( $resp_f_badext['success'], false, 'font upload disallowed extension returns JSON error' );

	$_FILES['horsetools_upload_file']['name'] = 'm6-test-font.woff2';
	$resp_f_ok = m6_call_ajax_safe( 'horsetools_upload_fonts', array( 'security' => $font_nonce, 'horsetools_font_name' => 'GoodM6Font' ) );
	m6_eq( $resp_f_ok['threw'], true, 'font upload valid request terminates via wp_die (not raw die)' );
	m6_eq( $resp_f_ok['output'], '1', 'font upload valid request outputs legacy 1' );
} finally {
	$_FILES = $prev_files;
	@unlink( $tmp_woff2 );
}

echo "[3] F16: Mail AJAX 403 cap-before-nonce, DNS empty target, User scripts\n";

wp_set_current_user( $m6_sub_id );
foreach ( array( 'horsetools_send_email_ajax', 'horsetools_mail_test', 'horsetools_mail_answer', 'horsetools_mail_recheck' ) as $act ) {
	$r = m6_call_ajax_safe( $act, array( 'nonce' => 'bad' ) );
	m6_eq( $r['status'], 403, "$act subscriber returns 403" );
}
wp_set_current_user( 1 );
foreach ( array( 'horsetools_send_email_ajax', 'horsetools_mail_test', 'horsetools_mail_answer', 'horsetools_mail_recheck' ) as $act ) {
	$r = m6_call_ajax_safe( $act, array( 'nonce' => 'bad' ) );
	m6_eq( $r['status'], 403, "$act admin bad nonce returns 403" );
}

$mail_nonce = wp_create_nonce( 'ht-send-email-nonce' );
$r_mail_ok  = m6_call_ajax_safe( 'horsetools_send_email_ajax', array( 'nonce' => $mail_nonce, 'email' => 'to@example.com' ) );
m6_eq( $r_mail_ok['threw'], true, 'horsetools_send_email authorized terminates cleanly via wp_die' );
m6_ok( '' !== trim( $r_mail_ok['output'] ) && null === json_decode( $r_mail_ok['output'], true ), 'horsetools_send_email authorized preserves plain-text response contract' );

m6_eq( horsetools_mail_guess_provider(), array( 'key' => '', 'name' => '' ), 'mail_guess_provider returns empty shape when DNS unavailable/empty' );
m6_eq( horsetools_mail_spf_eval( '1.2.3.4', '' ), 'none', 'mail_spf_eval handles empty domain safely' );

echo "[4] F17: Debug AJAX 403 cap-before-nonce + esc_html + tl-debug1.php UI JS\n";

wp_set_current_user( $m6_sub_id );
$r_dbg_get_sub = m6_call_ajax_safe( 'horsetools_get_debug_log', array( 'security' => 'bad' ) );
m6_eq( $r_dbg_get_sub['status'], 403, 'get_debug_log subscriber returns 403' );
$r_dbg_clr_sub = m6_call_ajax_safe( 'horsetools_clear_debug_log', array( 'security' => 'bad' ) );
m6_eq( $r_dbg_clr_sub['status'], 403, 'clear_debug_log subscriber returns 403' );

wp_set_current_user( 1 );
$r_dbg_get_bad = m6_call_ajax_safe( 'horsetools_get_debug_log', array( 'security' => 'invalid' ) );
m6_eq( $r_dbg_get_bad['status'], 403, 'get_debug_log admin bad nonce returns 403' );
$r_dbg_clr_bad = m6_call_ajax_safe( 'horsetools_clear_debug_log', array( 'security' => 'invalid' ) );
m6_eq( $r_dbg_clr_bad['status'], 403, 'clear_debug_log admin bad nonce returns 403' );

$dbg_file = horsetools_debug_log_current();
wp_mkdir_p( dirname( $dbg_file ) );
file_put_contents( $dbg_file, "<?php exit; ?>\nLINE <script>alert(1)</script>\n" );
$r_dbg_ok = m6_call_ajax_safe( 'horsetools_get_debug_log', array( 'security' => wp_create_nonce( 'horsetools_nonce_getdebug' ) ) );
m6_eq( $r_dbg_ok['success'], true, 'get_debug_log admin valid nonce succeeds' );
m6_ok( false === strpos( (string) $r_dbg_ok['data'], '<script>' ) && false !== strpos( (string) $r_dbg_ok['data'], '&lt;script&gt;' ), 'get_debug_log escapes HTML tags with esc_html' );

$tl_debug_src = file_get_contents( HORSETOOLS_DIR . 'main/section/tl-debug1.php' );
m6_ok( false !== strpos( $tl_debug_src, '#delete-debug' ) && false !== strpos( $tl_debug_src, 'loadDebugLog()' ) && false !== strpos( $tl_debug_src, '.fail(' ), 'tl-debug1.php includes restored Debug Log AJAX UI JS' );

echo "[5] M6 Admin UI DOM/Escaping & Frontend JS Contracts (horsesearch.js, horsechat.js, horsetrack.js)\n";

$chat_page_src = file_get_contents( HORSETOOLS_DIR . 'main/page/12chat.php' );
m6_eq( preg_match_all( '/\bid=["\']ht-chatx["\']/', $chat_page_src ), 0, '12chat.php has no duplicate id="ht-chatx"' );
m6_eq( preg_match_all( '/\bid=["\']demo[12]["\']/', $chat_page_src ), 0, '12chat.php has no duplicate id="demo1"/"demo2"' );

$notify3_src = file_get_contents( HORSETOOLS_DIR . 'main/section/cu-notify3.php' );
m6_eq( preg_match_all( '/\bid=["\']demo[12]["\']/', $notify3_src ), 0, 'cu-notify3.php has no id="demo1"/"demo2"' );

$search_sec_src = file_get_contents( HORSETOOLS_DIR . 'main/section/ap-search1.php' );
m6_ok( false === strpos( $search_sec_src, '<p>' . "\n" . '<div id="main-search-posttype">' ) && false === strpos( $search_sec_src, "<p>\r\n<div id=\"main-search-posttype\">" ), 'ap-search1.php does not wrap block <div> inside <p>' );

$chat_js  = file_get_contents( HORSETOOLS_DIR . 'link/chat/horsechat.js' );
$track_js = file_get_contents( HORSETOOLS_DIR . 'link/chat/horsetrack.js' );
m6_ok( (bool) preg_match( '/htShowQR\([^;]+;\s*\},\s*true\s*\)/', $chat_js ), 'horsechat.js binds QR listener in capture phase (true)' );
m6_ok( (bool) preg_match( '/send\(hit\.name,\s*hit\.params,\s*ev,\s*a\);\s*\},\s*false\s*\)/', $track_js ), 'horsetrack.js binds click listener in bubble phase (false)' );

// Live Node test on link/search/horsesearch.js using repo's real js-runner sandbox
$node_search = m6_run_node_json( <<<'JS'
const payload = [
  { type: 'post', title: 'Bảo mật web cơ bản', url: 'https://example.test/a', thum: '', price: '', taxonomy: '' },
  { type: 'post', title: 'Item [a(b* test <img src=x onerror=alert(1)>', url: 'javascript:alert(1)', thum: 'javascript:alert(2)', price: '<script>1</script>', taxonomy: '<b>Tax</b>' },
  { type: 'post', title: 'TabSchemeTest', url: 'java\tscript:alert(1)', thum: 'java\nscript:alert(2)', price: '100', taxonomy: 'Cat' },
  { type: 'post', title: 'CrSchemeTest', url: 'java\rscript:alert(3)', thum: '/img/ok.png', price: '50', taxonomy: 'Cat' }
];
const jsonB64 = Buffer.from(JSON.stringify(payload), 'utf8').toString('base64');
const sb = createSandbox({
  url: 'https://example.test/',
  html: `
    <button type="button" class="htopensearch">Open</button>
    <input name="s" value="" />
    <div id="ht-sbox" style="display:none">
      <input id="ht-sinput" type="search" />
      <button type="button" id="ht-sclose">Close</button>
      <div id="ht-staxo"></div>
      <ul id="ht-show" data-types="post" data-labels="Posts" data-json="${jsonB64}" data-full="10" data-none="No match"></ul>
    </div>
  `,
  fetchHandler: async () => ({ ok: true, status: 200, json: payload })
});
try {
  sb.loadScript('link/search/horsesearch.js');
  sb.fireDomReady();
  sb.env.document.querySelector('.htopensearch').click();
  await sb.flushMicrotasks();

  const inp = sb.env.document.getElementById('ht-sinput');
  const showEl = sb.env.document.getElementById('ht-show');

  inp.value = 'bao mat';
  inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
  await new Promise((r) => setTimeout(r, 150));
  const htmlVi = showEl.innerHTML;

  inp.value = '[a(b*';
  inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
  await new Promise((r) => setTimeout(r, 150));
  const htmlRegex = showEl.innerHTML;

  inp.value = 'TabSchemeTest';
  inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
  await new Promise((r) => setTimeout(r, 150));
  const htmlTab = showEl.innerHTML;

  inp.value = 'CrSchemeTest';
  inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
  await new Promise((r) => setTimeout(r, 150));
  const htmlCr = showEl.innerHTML;

  console.log(JSON.stringify({ htmlVi, htmlRegex, htmlTab, htmlCr }));
} finally {
  sb.cleanup();
}
JS );
m6_ok( isset( $node_search['htmlVi'] ) && false !== strpos( $node_search['htmlVi'], 'Bảo mật web cơ bản' ), 'horsesearch.js matches Vietnamese diacritics (bao mat)' );
m6_ok( isset( $node_search['htmlRegex'] ) && false !== strpos( $node_search['htmlRegex'], '[a(b*' ) && false === strpos( $node_search['htmlRegex'], '<img src=x' ) && false === strpos( $node_search['htmlRegex'], 'javascript:alert' ) && false === strpos( $node_search['htmlRegex'], '<script>' ), 'horsesearch.js escapes regex metacharacters + XSS HTML/URLs' );
m6_ok( isset( $node_search['htmlTab'] ) && false !== strpos( $node_search['htmlTab'], 'TabSchemeTest' ) && false !== strpos( $node_search['htmlTab'], 'href="#"' ) && false === stripos( $node_search['htmlTab'], 'javascript:' ) && false === strpos( $node_search['htmlTab'], '<img' ), 'horsesearch.js rejects java\\tscript: and java\\nscript: in url and thum' );
m6_ok( isset( $node_search['htmlCr'] ) && false !== strpos( $node_search['htmlCr'], 'CrSchemeTest' ) && false !== strpos( $node_search['htmlCr'], 'href="#"' ) && false === stripos( $node_search['htmlCr'], 'javascript:' ) && false !== strpos( $node_search['htmlCr'], '<img src="/img/ok.png"' ), 'horsesearch.js rejects java\\rscript: while keeping valid relative thum' );

echo "\nTotal: $m6_pass passed, $m6_fail failed\n";
exit( $m6_fail > 0 ? 1 : 0 );
