<?php
/**
 * Phase 2 Tier-5 White-Box Adversarial & Hardening Test Suite.
 *
 * Covers all 7 Tier-5 specifications:
 *   1. T5-SEC-AJAX-ALL                 — 57+ non-public wp_ajax_horsetools_* endpoints + 2fa_getchat
 *   2. T5-SEC-SVG-BOM                  — UTF-8 / UTF-16LE / UTF-16BE / UTF-32LE BOM SVG sanitization
 *   3. T5-SEC-ATTR-XSS                 — HTML attribute breakout tests + static scan of main/ templates
 *   4. T5-PHP8-ARRAY-FUZZ              — Array $_POST / JSON inputs with warning/notice/TypeError trap
 *   5. T5-COMPAT-MIGRATION             — horsetools_migrate_legacy_options() clean/font-JSON/toc-SVG
 *   6. T5-COMPAT-MODAL-UNINSTALL-SCOPE — ht_e2e_boot_plugin() globals, uninstall.php, scope_merge, toc notice
 *   7. T5-SEC-SSRF-UNFILTERED-CSV      — SSRF IPv4/IPv6/int/octal, unfiltered_html=false, CSV neutralization
 *
 * Usage: php tools/test-tier5-hardening.php
 */

require_once __DIR__ . '/e2e/lib/wp-shim.php';

$t5_pass = 0;
$t5_fail = 0;

function t5_eq( $got, $want, $what ) {
	global $t5_pass, $t5_fail;
	if ( $got === $want ) {
		$t5_pass++;
		echo "  ok    $what\n";
	} else {
		$t5_fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function t5_ok( $cond, $what ) {
	t5_eq( (bool) $cond, true, $what );
}

function t5_make_users() {
	return array(
		1 => new WP_User(
			array(
				'ID'           => 1,
				'user_login'   => 'admin',
				'user_email'   => 'admin@example.test',
				'display_name' => 'Admin',
				'roles'        => array( 'administrator' ),
				'allcaps'      => array(
					'read'            => true,
					'manage_options'  => true,
					'edit_posts'      => true,
					'unfiltered_html' => true,
				),
			)
		),
		2 => new WP_User(
			array(
				'ID'           => 2,
				'user_login'   => 'sub',
				'user_email'   => 'sub@example.test',
				'display_name' => 'Subscriber',
				'roles'        => array( 'subscriber' ),
				'allcaps'      => array(
					'read' => true,
				),
			)
		),
		3 => new WP_User(
			array(
				'ID'           => 3,
				'user_login'   => 'admin_nounfiltered',
				'user_email'   => 'admin2@example.test',
				'display_name' => 'Admin No Unfiltered',
				'roles'        => array( 'administrator' ),
				'allcaps'      => array(
					'read'            => true,
					'manage_options'  => true,
					'edit_posts'      => true,
					'unfiltered_html' => false,
				),
			)
		),
	);
}

function t5_encode_utf_bom( $utf8, $encoding ) {
	if ( 'UTF-8' === $encoding ) {
		return "\xEF\xBB\xBF" . $utf8;
	}
	$bom_map = array(
		'UTF-16LE' => "\xFF\xFE",
		'UTF-16BE' => "\xFE\xFF",
		'UTF-32LE' => "\xFF\xFE\x00\x00",
		'UTF-32BE' => "\x00\x00\xFE\xFF",
	);
	$bom = isset( $bom_map[ $encoding ] ) ? $bom_map[ $encoding ] : '';
	if ( function_exists( 'mb_convert_encoding' ) ) {
		$converted = mb_convert_encoding( $utf8, $encoding, 'UTF-8' );
	} else {
		$converted = iconv( 'UTF-8', $encoding, $utf8 );
	}
	return $bom . $converted;
}

$breakout = '" onfocus="alert(1)" autofocus="';

$main_opts = array(
	'speed'          => '1',
	'scuri'          => '1',
	'scuri-login1'   => '1',
	'tool'           => '1',
	'main'           => '1',
	'media'          => '1',
	'post'           => '1',
	'mail'           => '1',
	'mail-gsmtp1'    => '1',
	'woo'            => '1',
	'user'           => '1',
	'scuri-2fa1'     => '1',
	'custom'         => '1',
	'custom-ad1'     => '1',
	'goo'            => '1',
	'goo-cap1'       => '1',
	'chat'           => '1',
	'chat-svc1'      => '1',
	'track-contact1' => '1',
	'faq-schema1'    => '1',
	'chat-nav02'     => $breakout,
	'custom-chan11'  => $breakout,
);
$ext_opts = array(
	'code'      => '1',
	'clean'     => '1',
	'font'      => '1',
	'redirect'  => '1',
	'ads'       => '1',
	'notify'    => '1',
	'shortcode' => '1',
	'search'    => '1',
	'debug'     => '1',
	'index'     => '1',
	'toc'       => '1',
	'export'    => '1',
);

// Single function-scoped boot via ht_e2e_boot_plugin() with all modules active.
ht_e2e_boot_plugin(
	array(
		'context'         => array( 'is_admin' => true ),
		'fire_init'       => true,
		'fire_admin'      => true,
		'woocommerce'     => true,
		'current_user_id' => 1,
		'users'           => t5_make_users(),
		'options'         => array(
			'horsetools_settings'        => $main_opts,
			'horsetools_extend_settings' => $ext_opts,
			'horsetools_toc_settings'    => array( 'toc1' => '1', 'tit-c1' => $breakout ),
			'horsetools_ads_settings'    => array( 'ads-sense1' => '1' ),
			'horsetools_notify_settings' => array(
				'notify-block1'  => '1',
				'notify-notis1'  => '1',
				'notify-cookie1' => '1',
				'notify-popup1'  => '1',
				'notify-block12' => $breakout,
			),
			'horsetools_clean_settings'  => array( 'cron-rev' => 'weekly' ),
			'horsetools_font_settings'   => array( 'font1' => '1' ),
			'horsetools_search_settings' => array( 'main-search1' => '1' ),
		),
	)
);

/* =========================================================================
 * 1. T5-SEC-AJAX-ALL
 * ========================================================================= */
echo "\n[1] T5-SEC-AJAX-ALL\n";

$actions_map = isset( $GLOBALS['ht_e2e_state']['hooks']['actions'] ) ? $GLOBALS['ht_e2e_state']['hooks']['actions'] : array();
$ajax_hooks  = array();
foreach ( array_keys( $actions_map ) as $hook_name ) {
	if ( 0 === strpos( $hook_name, 'wp_ajax_horsetools_' ) ) {
		$ajax_hooks[] = substr( $hook_name, strlen( 'wp_ajax_' ) );
	}
}
sort( $ajax_hooks );

// Public OAuth flows + logged-in user endpoint tested separately.
$public_oauth_actions = array( 'horsetools_google_start', 'horsetools_login_google' );
$user_level_actions   = array( 'horsetools_2fa_getchat' );
$protected_actions    = array_values( array_diff( $ajax_hooks, $public_oauth_actions, $user_level_actions ) );

t5_ok( count( $protected_actions ) >= 55, 'Discovered >= 55 non-public wp_ajax_horsetools_* endpoints (' . count( $protected_actions ) . ')' );
t5_ok( in_array( 'horsetools_send_email_ajax', $protected_actions, true ), 'inc/mail.php action registered and checked: horsetools_send_email_ajax' );

$expected_clean_actions = array(
	'horsetools_clean_preview',
	'horsetools_delete_revisions',
	'horsetools_delete_auto_drafts',
	'horsetools_delete_all_trashed_posts',
	'horsetools_del_comentrash',
	'horsetools_del_comenspam',
	'horsetools_del_comenpend',
	'horsetools_del_comenlink',
	'horsetools_delete_media',
	'horsetools_delete_media_thum',
	'horsetools_delete_images_by_size',
);
foreach ( $expected_clean_actions as $act ) {
	t5_ok( in_array( $act, $protected_actions, true ), "inc/clean.php action registered: $act" );
}

$expected_shortcode_actions = array(
	'horsetools_snip_page',
	'horsetools_snip_get',
	'horsetools_snip_save',
	'horsetools_snip_delete',
	'horsetools_snip_import_sc',
	'horsetools_snip_usage',
	'horsetools_snip_replace',
	'horsetools_snip_export',
	'horsetools_snip_import_json',
	'horsetools_sc_disable_save',
);
foreach ( $expected_shortcode_actions as $act ) {
	t5_ok( in_array( $act, $protected_actions, true ), "main/shortcode.php action registered: $act" );
}

$nonce_action_map = array(
	'horsetools_404_log_action'           => 'horsetools_404_action',
	'horsetools_anchor_ok'                => 'horsetools_anchor',
	'horsetools_autoslug_action'          => 'horsetools_autoslug_action',
	'horsetools_cap_check'                => 'horsetools_cap_check',
	'horsetools_clean_preview'            => 'horsetools_clean_preview',
	'horsetools_clear_debug_log'          => 'horsetools_nonce_deldebug',
	'horsetools_contact_confirm'          => 'horsetools_contact',
	'horsetools_del_comenlink'            => 'horsetools_del_comenlink',
	'horsetools_del_comenpend'            => 'horsetools_del_comenpend',
	'horsetools_del_comenspam'            => 'horsetools_del_comenspam',
	'horsetools_del_comentrash'           => 'horsetools_del_comentrash',
	'horsetools_delete_all_trashed_posts' => 'horsetools_delete_all_trashed_posts',
	'horsetools_delete_auto_drafts'       => 'horsetools_delete_auto_drafts',
	'horsetools_delete_images_by_size'    => 'horsetools_delete_images_by_size',
	'horsetools_delete_media'             => 'horsetools_delete_media',
	'horsetools_delete_media_thum'        => 'horsetools_delete_media_thum',
	'horsetools_delete_revisions'         => 'horsetools_delete_revisions',
	'horsetools_faq_flush'                => 'horsetools_faq',
	'horsetools_faq_scan'                 => 'horsetools_faq',
	'horsetools_get_debug_log'            => 'horsetools_nonce_getdebug',
	'horsetools_gfonts_localise'          => 'horsetools_privacy',
	'horsetools_hb_test'                  => 'horsetools_hb',
	'horsetools_index_now_ajax'           => 'horsetools_index_now_nonce',
	'horsetools_index_post'               => 'horsetools_index_now_nonce',
	'horsetools_index_status_ajax'        => 'horsetools_index_status_nonce',
	'horsetools_json_del'                 => 'horsetools_search_del',
	'horsetools_json_get'                 => 'horsetools_search_get',
	'horsetools_lla_reset'                => 'horsetools_lla',
	'horsetools_mail_answer'              => 'horsetools_mail',
	'horsetools_mail_recheck'             => 'horsetools_mail',
	'horsetools_mail_test'                => 'horsetools_mail',
	'horsetools_php_lock'                 => 'horsetools_php',
	'horsetools_php_unlock'               => 'horsetools_php',
	'horsetools_privacy_scan'             => 'horsetools_privacy',
	'horsetools_sc_disable_save'          => 'horsetools_snip',
	'horsetools_scan_rescan'              => 'horsetools_scan',
	'horsetools_send_email_ajax'          => 'ht-send-email-nonce',
	'horsetools_services_save'            => 'horsetools_services',
	'horsetools_snip_delete'              => 'horsetools_snip',
	'horsetools_snip_export'              => 'horsetools_snip',
	'horsetools_snip_get'                 => 'horsetools_snip',
	'horsetools_snip_import_json'         => 'horsetools_snip',
	'horsetools_snip_import_sc'           => 'horsetools_snip',
	'horsetools_snip_page'                => 'horsetools_snip',
	'horsetools_snip_pick'                => 'horsetools_snip_pick',
	'horsetools_snip_replace'             => 'horsetools_snip',
	'horsetools_snip_save'                => 'horsetools_snip',
	'horsetools_snip_usage'               => 'horsetools_snip',
	'horsetools_speed_scanjs'             => 'horsetools_speed_scanjs',
	'horsetools_tbl_delete'               => 'horsetools_tbl',
	'horsetools_tbl_duplicate'            => 'horsetools_tbl',
	'horsetools_tbl_save'                 => 'horsetools_tbl',
	'horsetools_tbl_sheet_fetch'          => 'horsetools_tbl',
	'horsetools_tbl_sync_now'             => 'horsetools_tbl',
	'horsetools_toggle_watermark'         => 'horsetools_watermark_nonce',
	'horsetools_track_probe'              => 'horsetools_track_probe',
	'horsetools_upload_fonts'             => 'horsetools_font_nonce',
);

$bad_post = array(
	'security'       => 'bad_nonce',
	'nonce'          => 'bad_nonce',
	'ajax_nonce'     => 'bad_nonce',
	'php_nonce'      => 'bad_nonce',
	'ht_links_nonce' => 'bad_nonce',
	'_ajax_nonce'    => 'bad_nonce',
);

$sub_bad_ok   = 0;
$adm_bad_ok   = 0;
$sub_valid_ok = 0;

foreach ( $protected_actions as $act ) {
	wp_set_current_user( 2 );
	$res_sub = ht_e2e_call_ajax( $act, $bad_post );
	if ( 'json' === $res_sub['exit_type'] && false === $res_sub['success'] && 403 === (int) $res_sub['status'] ) {
		$sub_bad_ok++;
	} else {
		t5_ok( false, "$act Subscriber+bad_nonce did not return 403 JSON: " . var_export( $res_sub, true ) );
	}

	wp_set_current_user( 1 );
	$res_adm = ht_e2e_call_ajax( $act, $bad_post );
	if ( 'json' === $res_adm['exit_type'] && false === $res_adm['success'] && 403 === (int) $res_adm['status'] ) {
		$adm_bad_ok++;
	} else {
		t5_ok( false, "$act Admin+bad_nonce did not return 403 JSON: " . var_export( $res_adm, true ) );
	}

	wp_set_current_user( 2 );
	$na          = isset( $nonce_action_map[ $act ] ) ? $nonce_action_map[ $act ] : $act;
	$valid_nonce = wp_create_nonce( $na );
	$valid_post  = array(
		'security'       => $valid_nonce,
		'nonce'          => $valid_nonce,
		'ajax_nonce'     => $valid_nonce,
		'php_nonce'      => $valid_nonce,
		'ht_links_nonce' => $valid_nonce,
		'_ajax_nonce'    => $valid_nonce,
	);
	$res_sub_v = ht_e2e_call_ajax( $act, $valid_post );
	if ( 'json' === $res_sub_v['exit_type'] && false === $res_sub_v['success'] && 403 === (int) $res_sub_v['status'] ) {
		$sub_valid_ok++;
	} else {
		t5_ok( false, "$act Subscriber+valid_nonce did not return 403 JSON: " . var_export( $res_sub_v, true ) );
	}
}

t5_eq( $sub_bad_ok, count( $protected_actions ), 'All ' . count( $protected_actions ) . ' protected AJAX endpoints reject Subscriber+bad_nonce with 403 JSON' );
t5_eq( $adm_bad_ok, count( $protected_actions ), 'All ' . count( $protected_actions ) . ' protected AJAX endpoints reject Admin+bad_nonce with 403 JSON' );
t5_eq( $sub_valid_ok, count( $protected_actions ), 'All ' . count( $protected_actions ) . ' protected AJAX endpoints reject Subscriber+valid_nonce with 403 JSON' );

// horsetools_2fa_getchat: anon+bad_nonce and Subscriber+bad_nonce must return 403 JSON.
wp_set_current_user( 0 );
$res_2fa_anon = ht_e2e_call_ajax( 'horsetools_2fa_getchat', $bad_post );
t5_eq( $res_2fa_anon['exit_type'], 'json', 'horsetools_2fa_getchat anon returns JSON' );
t5_eq( $res_2fa_anon['success'], false, 'horsetools_2fa_getchat anon fails' );
t5_eq( (int) $res_2fa_anon['status'], 403, 'horsetools_2fa_getchat anon returns HTTP 403' );

wp_set_current_user( 2 );
$res_2fa_sub_bad = ht_e2e_call_ajax( 'horsetools_2fa_getchat', $bad_post );
t5_eq( $res_2fa_sub_bad['success'], false, 'horsetools_2fa_getchat Subscriber+bad_nonce fails' );
t5_eq( (int) $res_2fa_sub_bad['status'], 403, 'horsetools_2fa_getchat Subscriber+bad_nonce returns HTTP 403' );

/* =========================================================================
 * 2. T5-SEC-SVG-BOM
 * ========================================================================= */
echo "\n[2] T5-SEC-SVG-BOM\n";

$clean_svg_src = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M2 2h20v20H2z"/></svg>';
$xss_svg_src   = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><path d="M2 2h20v20H2z"/></svg>';
$bom_encodings = array( 'UTF-8', 'UTF-16LE', 'UTF-16BE', 'UTF-32LE' );

t5_ok( function_exists( 'horsetools_sanitize_svg' ), 'horsetools_sanitize_svg() exists' );
t5_ok( function_exists( 'horsetools_chat_sanitize_svg' ), 'horsetools_chat_sanitize_svg() exists' );
t5_ok( function_exists( 'horsetools_toc_clean_svg' ), 'horsetools_toc_clean_svg() exists' );
t5_ok( function_exists( 'horsetools_sanitize_toc' ), 'horsetools_sanitize_toc() exists' );

foreach ( $bom_encodings as $enc ) {
	$clean_bom = t5_encode_utf_bom( $clean_svg_src, $enc );
	$xss_bom   = t5_encode_utf_bom( $xss_svg_src, $enc );

	$san_clean = horsetools_sanitize_svg( $clean_bom );
	$san_xss   = horsetools_sanitize_svg( $xss_bom );
	t5_ok( false !== strpos( $san_clean, '<svg' ) && false !== strpos( $san_clean, '<path' ), "horsetools_sanitize_svg preserves clean $enc BOM SVG" );
	t5_ok( false === stripos( $san_xss, '<script' ) && false === stripos( $san_xss, 'onload' ) && false !== strpos( $san_xss, '<path' ), "horsetools_sanitize_svg strips XSS while preserving path on $enc BOM SVG" );

	$chat_clean = horsetools_chat_sanitize_svg( $clean_bom );
	$chat_xss   = horsetools_chat_sanitize_svg( $xss_bom );
	t5_ok( false !== strpos( $chat_clean, '<svg' ) && false !== strpos( $chat_clean, '<path' ), "horsetools_chat_sanitize_svg preserves clean $enc BOM SVG" );
	t5_ok( false === stripos( $chat_xss, '<script' ) && false === stripos( $chat_xss, 'onload' ) && false !== strpos( $chat_xss, '<path' ), "horsetools_chat_sanitize_svg strips XSS while preserving path on $enc BOM SVG" );

	$toc_clean = horsetools_toc_clean_svg( $clean_bom );
	$toc_xss   = horsetools_toc_clean_svg( $xss_bom );
	t5_ok( false !== strpos( $toc_clean, '<svg' ) && false !== strpos( $toc_clean, '<path' ), "horsetools_toc_clean_svg preserves clean $enc BOM SVG" );
	t5_ok( false === stripos( $toc_xss, '<script' ) && false === stripos( $toc_xss, 'onload' ) && false !== strpos( $toc_xss, '<path' ), "horsetools_toc_clean_svg strips XSS while preserving path on $enc BOM SVG" );

	$stoc_clean = horsetools_sanitize_toc( array( 'toc1' => '1', 'main-icosvg' => $clean_bom ) );
	$stoc_xss   = horsetools_sanitize_toc( array( 'toc1' => '1', 'main-icosvg' => $xss_bom ) );
	$c_val      = isset( $stoc_clean['main-icosvg'] ) ? $stoc_clean['main-icosvg'] : '';
	$x_val      = isset( $stoc_xss['main-icosvg'] ) ? $stoc_xss['main-icosvg'] : '';
	t5_ok( false !== strpos( $c_val, '<svg' ) && false !== strpos( $c_val, '<path' ), "horsetools_sanitize_toc preserves clean $enc BOM SVG" );
	t5_ok( false === stripos( $x_val, '<script' ) && false === stripos( $x_val, 'onload' ) && false !== strpos( $x_val, '<path' ), "horsetools_sanitize_toc strips XSS while preserving path on $enc BOM SVG" );
}

/* =========================================================================
 * 3. T5-SEC-ATTR-XSS
 * ========================================================================= */
echo "\n[3] T5-SEC-ATTR-XSS\n";

$main_it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( HORSETOOLS_REPO_ROOT . '/main', FilesystemIterator::SKIP_DOTS ) );
$raw_stf_hits = 0;
$raw_e_hits   = 0;
$php_open     = '<' . '?php';
$php_close    = chr( 63 ) . '>';
$re_e_attr    = '/[a-zA-Z0-9_-]+\s*=\s*(["\'])[^"\']*' . preg_quote( $php_open, '/' ) . '[^?]*\b_e\s*\([^?]*' . preg_quote( $php_close, '/' ) . '[^"\']*\1/s';

foreach ( $main_it as $file_info ) {
	if ( ! $file_info->isFile() || 'php' !== strtolower( $file_info->getExtension() ) ) {
		continue;
	}
	$src = file_get_contents( $file_info->getPathname() );
	if ( preg_match_all( '/echo\s+sanitize_text_field\s*\(/i', $src, $m_stf ) ) {
		$raw_stf_hits += count( $m_stf[0] );
	}
	if ( preg_match_all( $re_e_attr, $src, $m_e ) ) {
		$raw_e_hits += count( $m_e[0] );
	}
}
t5_eq( $raw_stf_hits, 0, 'Static scan: 0 raw echo sanitize_text_field( occurrences across main/**/*.php' );
t5_eq( $raw_e_hits, 0, 'Static scan: 0 raw _e( inside HTML attributes across main/**/*.php' );

$expected_escaped = 'value="&quot; onfocus=&quot;alert(1)&quot; autofocus=&quot;"';

if ( ! function_exists( 'settings_fields' ) ) {
	function settings_fields( $group ) {
		echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
	}
}

$render_template = function ( $file, $fn = null ) {
	if ( ! file_exists( $file ) ) {
		return '';
	}
	ob_start();
	if ( $fn ) {
		include_once $file;
		if ( function_exists( $fn ) ) {
			call_user_func( $fn );
		}
	} else {
		include $file;
	}
	return (string) ob_get_clean();
};

$html_12chat = $render_template( HORSETOOLS_REPO_ROOT . '/main/page/12chat.php' );
t5_ok( false !== strpos( $html_12chat, $expected_escaped ) && false === strpos( $html_12chat, 'value="" onfocus=' ), 'main/page/12chat.php escapes chat-nav02 attribute payload cleanly' );

$html_toc = $render_template( HORSETOOLS_REPO_ROOT . '/main/toc.php', 'horsetools_toc_options_page' );
t5_ok( false !== strpos( $html_toc, $expected_escaped ) && false === strpos( $html_toc, 'value="" onfocus=' ), 'main/toc.php escapes tit-c1 attribute payload cleanly' );

$html_notify = $render_template( HORSETOOLS_REPO_ROOT . '/main/notify.php', 'horsetools_notify_options_page' );
t5_ok( false !== strpos( $html_notify, $expected_escaped ) && false === strpos( $html_notify, 'value="" onfocus=' ), 'main/notify.php escapes notify-block12 attribute payload cleanly' );

$html_seclogin = $render_template( HORSETOOLS_REPO_ROOT . '/main/section/sec-login.php' );
t5_ok( false !== strpos( $html_seclogin, $expected_escaped ) && false === strpos( $html_seclogin, 'value="" onfocus=' ), 'main/section/sec-login.php escapes custom-chan11 attribute payload cleanly' );

$prev_chan11 = isset( $GLOBALS['horsetools_options']['custom-chan11'] ) ? $GLOBALS['horsetools_options']['custom-chan11'] : null;
$GLOBALS['horsetools_options']['custom-chan11'] = '<img src=x onerror=alert(1)>';
$html_seclogin_xss = $render_template( HORSETOOLS_REPO_ROOT . '/main/section/sec-login.php' );
t5_ok( false === strpos( $html_seclogin_xss, '<img' ), 'main/section/sec-login.php does not render raw <img from custom-chan11' );
t5_ok( false !== strpos( $html_seclogin_xss, 'Login link:' ), 'main/section/sec-login.php still renders Login link label' );
if ( null === $prev_chan11 ) {
	unset( $GLOBALS['horsetools_options']['custom-chan11'] );
} else {
	$GLOBALS['horsetools_options']['custom-chan11'] = $prev_chan11;
}

/* =========================================================================
 * 4. T5-PHP8-ARRAY-FUZZ
 * ========================================================================= */
echo "\n[4] T5-PHP8-ARRAY-FUZZ\n";

wp_set_current_user( 1 );

$captured_errors = array();
set_error_handler(
	function ( $severity, $message, $file, $line ) use ( &$captured_errors ) {
		$captured_errors[] = basename( $file ) . ':' . $line . ' [' . $severity . '] ' . $message;
		return true;
	}
);

try {
	$r_usage = ht_e2e_call_ajax(
		'horsetools_snip_usage',
		array(
			'nonce' => wp_create_nonce( 'horsetools_snip' ),
			'tag'   => array( 'foo' ),
		)
	);
	t5_eq( $r_usage['success'], false, 'horsetools_snip_usage(tag=[]) returns clean JSON error' );

	$r_import = ht_e2e_call_ajax(
		'horsetools_snip_import_json',
		array(
			'nonce' => wp_create_nonce( 'horsetools_snip' ),
			'data'  => array( 'foo' ),
		)
	);
	t5_eq( $r_import['success'], false, 'horsetools_snip_import_json(data=[]) returns clean JSON error' );

	$r_svc_data = ht_e2e_call_ajax(
		'horsetools_services_save',
		array(
			'nonce' => wp_create_nonce( 'horsetools_services' ),
			'data'  => array( 'foo' ),
		)
	);
	t5_eq( $r_svc_data['success'], false, 'horsetools_services_save(data=[]) returns clean JSON error' );

	$r_svc_fields = ht_e2e_call_ajax(
		'horsetools_services_save',
		array(
			'nonce' => wp_create_nonce( 'horsetools_services' ),
			'data'  => json_encode(
				array(
					'on'            => 1,
					'title'         => array( 'nested' ),
					'layout'        => array( 'bento' ),
					'color'         => array( 'gold' ),
					'display'       => array( 'auto' ),
					'launcher_icon' => array( 'star' ),
					'items'         => array(
						array(
							'title' => 'Item 1',
							'icon'  => array( 'bad' ),
							'link'  => 'https://example.test/',
						),
					),
				)
			),
		)
	);
	t5_eq( $r_svc_fields['success'], true, 'horsetools_services_save with array JSON fields succeeds with scalar fallbacks' );

	$pid = wp_insert_post( array( 'post_title' => 'T5 TOC Post', 'post_type' => 'post', 'post_status' => 'publish' ) );
	$_POST['horsetools_toc_metabox_nonce'] = array( 'bad' );
	if ( function_exists( 'horsetools_save_toc_metabox' ) ) {
		horsetools_save_toc_metabox( $pid );
	}
	t5_ok( true, 'horsetools_save_toc_metabox(nonce=[]) executed without fatal error' );

	$_POST['horsetools_toc_metabox_nonce'] = wp_create_nonce( 'horsetools_save_toc_metabox' );
	$_POST['toc_status']                    = array( 'enabled' );
	if ( function_exists( 'horsetools_save_toc_metabox' ) ) {
		horsetools_save_toc_metabox( $pid );
	}
	t5_eq( get_post_meta( $pid, 'toc_status', true ), '', 'horsetools_save_toc_metabox(toc_status=[]) does not persist Array' );

	// T5-BUG-06 expanded array fuzzing.
	$r_tbl_fetch = ht_e2e_call_ajax(
		'horsetools_tbl_sheet_fetch',
		array(
			'nonce' => wp_create_nonce( 'horsetools_tbl' ),
			'url'   => array( 'https://docs.google.com/spreadsheets/d/abc' ),
		)
	);
	t5_eq( $r_tbl_fetch['success'], false, 'horsetools_tbl_sheet_fetch(url=[]) returns clean JSON error' );

	$r_tbl_save = ht_e2e_call_ajax(
		'horsetools_tbl_save',
		array(
			'nonce' => wp_create_nonce( 'horsetools_tbl' ),
			'name'  => 'T5 Fuzz Table',
			'data'  => wp_json_encode( array( array( 'A', 'B' ) ) ),
			'opts'  => wp_json_encode( array( 'header' => true ) ),
			'sheet' => array( 'https://docs.google.com/spreadsheets/d/abc' ),
			'sync'  => array( 'daily' ),
			'css'   => array( 'body{}' ),
		)
	);
	t5_eq( $r_tbl_save['success'], true, 'horsetools_tbl_save(sheet=[],sync=[],css=[]) succeeds with scalar fallbacks' );
	$saved_tbl_id = isset( $r_tbl_save['data']['id'] ) ? (int) $r_tbl_save['data']['id'] : 0;
	$saved_tables = get_option( 'horsetools_tables', array() );
	$saved_tbl    = isset( $saved_tables[ $saved_tbl_id ] ) ? $saved_tables[ $saved_tbl_id ] : array();
	t5_eq( isset( $saved_tbl['sheet'] ) ? $saved_tbl['sheet'] : null, '', 'horsetools_tbl_save(sheet=[]) stores empty string, never Array' );
	t5_eq( isset( $saved_tbl['sync'] ) ? $saved_tbl['sync'] : null, 'off', 'horsetools_tbl_save(sync=[]) stores off' );
	t5_eq( isset( $saved_tbl['css'] ) ? $saved_tbl['css'] : null, '', 'horsetools_tbl_save(css=[]) stores empty string, never Array' );

	// T5-BUG-09: JSON-decoded opts.caption array must not emit warning or store 'Array'.
	$r_tbl_cap = ht_e2e_call_ajax(
		'horsetools_tbl_save',
		array(
			'nonce' => wp_create_nonce( 'horsetools_tbl' ),
			'name'  => 'T5 Caption Fuzz',
			'data'  => wp_json_encode( array( array( 'H1' ), array( 'V1' ) ) ),
			'opts'  => wp_json_encode( array( 'caption' => array( 'bad' ) ) ),
		)
	);
	t5_eq( $r_tbl_cap['success'], true, 'horsetools_tbl_save(opts.caption=[bad]) succeeds cleanly' );
	$cap_tbl_id = isset( $r_tbl_cap['data']['id'] ) ? (int) $r_tbl_cap['data']['id'] : 0;
	$cap_tables = get_option( 'horsetools_tables', array() );
	$cap_tbl    = isset( $cap_tables[ $cap_tbl_id ] ) ? $cap_tables[ $cap_tbl_id ] : array();
	t5_eq( isset( $cap_tbl['opts']['caption'] ) ? $cap_tbl['opts']['caption'] : null, '', 'horsetools_tbl_save(opts.caption=[bad]) stores empty string, never Array' );
	if ( function_exists( 'horsetools_table_render_data' ) ) {
		$rendered_cap_tbl = horsetools_table_render_data(
			isset( $cap_tbl['data'] ) ? $cap_tbl['data'] : array(),
			isset( $cap_tbl['opts'] ) ? $cap_tbl['opts'] : array(),
			$cap_tbl_id
		);
		t5_ok( false === strpos( $rendered_cap_tbl, '<caption>Array</caption>' ), 'Rendered table never outputs <caption>Array</caption>' );
	}

	// T5-BUG-10: __ht_scope submitted as array in horsetools_sanitize_main() & horsetools_save_handler().
	$prev_ht_settings = get_option( 'horsetools_settings', array() );
	update_option( 'horsetools_settings', array( 'keep_me' => '1', 'speed' => '0' ) );
	$san_scope_arr = horsetools_sanitize_main(
		array(
			'__ht_scope' => array( 'speed' ),
			'speed'      => '1',
		)
	);
	t5_eq( isset( $san_scope_arr['__ht_scope'] ), false, 'horsetools_sanitize_main(__ht_scope=[]) strips __ht_scope' );
	t5_eq( isset( $san_scope_arr['speed'] ) ? $san_scope_arr['speed'] : null, '1', 'horsetools_sanitize_main(__ht_scope=[]) preserves submitted keys' );
	t5_eq( isset( $san_scope_arr['keep_me'] ), false, 'horsetools_sanitize_main(__ht_scope=[]) falls back to full-option replace (empty scope)' );

	$saved_post_backup    = $_POST;
	$saved_request_backup = $_REQUEST;
	$save_nonce           = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
	$_POST                = array(
		'action'              => HORSETOOLS_SAVE_ACTION,
		'_wpnonce'            => $save_nonce,
		'horsetools_settings' => array(
			'__ht_scope' => array( 'speed' ),
			'speed'      => '1',
		),
	);
	$_REQUEST['_wpnonce'] = $save_nonce;
	$save_redirected      = false;
	try {
		horsetools_save_handler();
	} catch ( HtE2ERedirectException $e ) {
		$save_redirected = true;
	}
	$_POST    = $saved_post_backup;
	$_REQUEST = $saved_request_backup;
	t5_eq( $save_redirected, true, 'horsetools_save_handler(__ht_scope=[]) redirects cleanly' );
	$after_save_opts = get_option( 'horsetools_settings', array() );
	t5_eq( isset( $after_save_opts['__ht_scope'] ), false, 'horsetools_save_handler(__ht_scope=[]) does not persist __ht_scope' );
	t5_eq( isset( $after_save_opts['speed'] ) ? $after_save_opts['speed'] : null, '1', 'horsetools_save_handler(__ht_scope=[]) saves speed=1' );
	t5_eq( isset( $after_save_opts['keep_me'] ), false, 'horsetools_save_handler(__ht_scope=[]) falls back to empty scope cleanly' );
	update_option( 'horsetools_settings', $prev_ht_settings );

	$r_mail_test = ht_e2e_call_ajax(
		'horsetools_mail_test',
		array(
			'nonce' => wp_create_nonce( 'horsetools_mail' ),
			'to'    => array( 'x@example.test' ),
		)
	);
	t5_eq( $r_mail_test['success'], true, 'horsetools_mail_test(to=[]) falls back cleanly to admin_email' );

	$r_send_email = ht_e2e_call_ajax(
		'horsetools_send_email_ajax',
		array(
			'nonce' => wp_create_nonce( 'ht-send-email-nonce' ),
			'email' => array( 'x@example.test' ),
		)
	);
	t5_eq( $r_send_email['exit_type'], 'die', 'horsetools_send_email_ajax(email=[]) completes cleanly without warning' );

	// Test horsetools_snip_save under unfiltered_html=true (User 1) and false (User 3).
	foreach ( array( 1 => 't5_fuzz_uh', 3 => 't5_fuzz_nouh' ) as $uid => $slug ) {
		wp_set_current_user( $uid );
		$r_snip = ht_e2e_call_ajax(
			'horsetools_snip_save',
			array(
				'nonce'    => wp_create_nonce( 'horsetools_snip' ),
				'slug'     => $slug,
				'title'    => array( 'bad' ),
				'desc'     => array( 'bad' ),
				'content'  => array( '<p>bad</p>' ),
				'tags'     => array( 't1' ),
				'on'       => array( '1' ),
				'no_admin' => array( '1' ),
				'tag'      => array( 'filter' ),
			)
		);
		t5_eq( $r_snip['success'], true, "horsetools_snip_save(uid=$uid, array inputs) succeeds with clean fallbacks" );
		$read_snip = horsetools_snip_read( $slug );
		t5_ok( is_array( $read_snip ), "horsetools_snip_read($slug) returns array" );
		t5_eq( isset( $read_snip['content'] ) ? $read_snip['content'] : null, '', "horsetools_snip_save(uid=$uid) never persists Array in content" );
		t5_eq( isset( $read_snip['tags'] ) ? $read_snip['tags'] : null, array(), "horsetools_snip_save(uid=$uid) never persists Array in tags" );
		t5_eq( isset( $read_snip['on'] ) ? $read_snip['on'] : null, 0, "horsetools_snip_save(uid=$uid) treats array on as 0" );
		t5_eq( isset( $read_snip['no_admin'] ) ? $read_snip['no_admin'] : null, 0, "horsetools_snip_save(uid=$uid) treats array no_admin as 0" );
	}

	wp_set_current_user( 1 );
	$r_replace = ht_e2e_call_ajax(
		'horsetools_snip_replace',
		array(
			'nonce' => wp_create_nonce( 'horsetools_snip' ),
			'apply' => array( '1' ),
		)
	);
	t5_eq( $r_replace['success'], true, 'horsetools_snip_replace(apply=[]) succeeds' );
	t5_eq( isset( $r_replace['data']['apply'] ) ? $r_replace['data']['apply'] : null, false, 'horsetools_snip_replace(apply=[]) coerces apply to false' );

	$r_json_arr = ht_e2e_call_ajax(
		'horsetools_snip_import_json',
		array(
			'nonce' => wp_create_nonce( 'horsetools_snip' ),
			'data'  => wp_json_encode(
				array(
					array(
						'slug'    => 't5_json_nested',
						'title'   => array( 'bad' ),
						'desc'    => array( 'bad' ),
						'content' => array( 'bad' ),
						'tags'    => array( array( 'nested' ), 'oktag' ),
					),
				)
			),
		)
	);
	t5_eq( $r_json_arr['success'], true, 'horsetools_snip_import_json with nested array entry fields succeeds cleanly' );
	$read_json_arr = horsetools_snip_read( 't5_json_nested' );
	t5_eq( isset( $read_json_arr['content'] ) ? $read_json_arr['content'] : null, '', 'horsetools_snip_import_json never persists Array in content' );
	t5_eq( isset( $read_json_arr['tags'] ) ? $read_json_arr['tags'] : null, array( 'oktag' ), 'horsetools_snip_import_json skips non-scalar nested tag arrays' );

	// T5-BUG-13: Notify popup/blocker/notis/cookie array options sanitized & rendered with 0 errors and no 'Array'.
	$san_notify_arr = horsetools_sanitize_notify(
		array(
			'notify-popup1'     => '1',
			'notify-popup-anim' => array( 'fade' ),
			'notify-popup-pos'  => array( 'center' ),
			'notify-popup-trig' => array( 'delay' ),
			'notify-popup11'    => array( 'https://example.test/img.png' ),
			'notify-popup12'    => array( 'Popup Title' ),
			'notify-popup13'    => array( '<p>Popup Body</p>' ),
			'notify-popup14'    => array( 'https://example.test/' ),
		)
	);
	t5_eq( isset( $san_notify_arr['notify-popup1'] ) ? $san_notify_arr['notify-popup1'] : null, '1', 'T5-BUG-13: horsetools_sanitize_notify preserves valid scalar notify-popup1' );
	foreach ( array( 'notify-popup-anim', 'notify-popup-pos', 'notify-popup-trig', 'notify-popup11', 'notify-popup12', 'notify-popup13', 'notify-popup14' ) as $nk ) {
		t5_eq( isset( $san_notify_arr[ $nk ] ), false, "T5-BUG-13: horsetools_sanitize_notify rejects array value for scalar key $nk" );
	}
	t5_ok( function_exists( 'horsetools_popup_footer' ), 'T5-BUG-13: horsetools_popup_footer() is loaded' );
	if ( function_exists( 'horsetools_popup_footer' ) ) {
		$prev_notify_opts                   = isset( $GLOBALS['horsetools_notify_options'] ) ? $GLOBALS['horsetools_notify_options'] : array();
		$GLOBALS['horsetools_notify_options'] = array(
			'notify-block1'        => '1',
			'notify-block12'       => array( 'Block Title' ),
			'notify-block13'       => array( 'Block Body' ),
			'notify-block-c1'      => array( '#000' ),
			'notify-block-c2'      => array( '#111' ),
			'notify-notis1'        => '1',
			'notify-notis11'       => array( 'Notice Body' ),
			'notify-notis-c1'      => array( '#222' ),
			'notify-cookie1'       => '1',
			'notify-cookie11'      => array( 'Cookie Title' ),
			'notify-cookie12'      => array( 'Cookie Body' ),
			'notify-cookie13'      => array( 'OK' ),
			'notify-cookie14'      => array( 'Policy' ),
			'notify-cookie15'      => array( 'No' ),
			'notify-cookie-c1'     => array( '#333' ),
			'notify-cookie-c2'     => array( 'Right' ),
			'notify-cookie-l1'     => array( 'https://example.test/policy' ),
			'notify-popup1'        => '1',
			'notify-popup-c1'      => array( '12' ),
			'notify-popup-c2'      => array( '2' ),
			'notify-popup-anim'    => array( 'fade' ),
			'notify-popup-pos'     => array( 'center' ),
			'notify-popup-trig'    => array( 'delay' ),
			'notify-popup-trigval' => array( '5' ),
			'notify-popup11'       => array( 'https://example.test/img.png' ),
			'notify-popup12'       => array( 'Title' ),
			'notify-popup13'       => array( '<p>Body</p>' ),
			'notify-popup14'       => array( 'https://example.test/' ),
			'notify-popup-m1'      => array( '12' ),
			'notify-popup-m2'      => array( '600' ),
		);
		wp_set_current_user( 0 );
		ob_start();
		horsetools_popup_footer();
		if ( function_exists( 'horsetools_blocker_footer' ) ) {
			horsetools_blocker_footer();
		}
		if ( function_exists( 'horsetools_notic_footer' ) ) {
			horsetools_notic_footer();
		}
		if ( function_exists( 'horsetools_cookie_footer' ) ) {
			horsetools_cookie_footer();
		}
		$notify_html = (string) ob_get_clean();
		wp_set_current_user( 1 );
		$GLOBALS['horsetools_notify_options'] = $prev_notify_opts;
		t5_ok( false === strpos( $notify_html, 'Array' ), 'T5-BUG-13: rendered notify/popup HTML does not contain Array' );
		t5_ok( false !== strpos( $notify_html, 'ht-pop-center ht-pop-anim-fade' ), 'T5-BUG-13: popup falls back cleanly to center/fade classes' );
	}

	// T5-BUG-14: Font options array values rejected in sanitizers & safely ignored in horsetools_font_sethead().
	$san_font_arr = horsetools_sanitize_font(
		array(
			'font1' => array( 'Arial' ),
			'font2' => 'Roboto',
		)
	);
	t5_eq( isset( $san_font_arr['font1'] ), false, 'T5-BUG-14: horsetools_sanitize_font rejects array value for scalar font1' );
	t5_eq( isset( $san_font_arr['font2'] ) ? $san_font_arr['font2'] : null, 'Roboto', 'T5-BUG-14: horsetools_sanitize_font preserves valid scalar font2' );

	$san_fontset_arr = horsetools_sanitize_fontset(
		array(
			'font1' => array( 'Arial' ),
			'font2' => 'Roboto',
		)
	);
	t5_eq( isset( $san_fontset_arr['font1'] ), false, 'T5-BUG-14: horsetools_sanitize_fontset rejects array value for scalar font1' );
	t5_eq( isset( $san_fontset_arr['font2'] ) ? $san_fontset_arr['font2'] : null, 'Roboto', 'T5-BUG-14: horsetools_sanitize_fontset preserves valid scalar font2' );

	t5_ok( function_exists( 'horsetools_font_sethead' ), 'T5-BUG-14: horsetools_font_sethead() is loaded' );
	if ( function_exists( 'horsetools_font_sethead' ) ) {
		$prev_font_opt    = get_option( 'horsetools_font_settings', false );
		$prev_fontset_opt = isset( $GLOBALS['horsetools_fontset_options'] ) ? $GLOBALS['horsetools_fontset_options'] : null;
		update_option(
			'horsetools_font_settings',
			json_encode(
				array(
					'20260101_001' => array(
						'font_name' => 'Roboto',
						'font_url'  => 'https://example.test/wp-content/uploads/horsetools-fonts/roboto.woff2',
						'font_path' => '/tmp/roboto.woff2',
					),
				)
			)
		);
		$GLOBALS['horsetools_fontset_options'] = array(
			'font1' => array( 'Arial' ),
			'font2' => 'Roboto',
		);
		ob_start();
		horsetools_font_sethead();
		$font_css = (string) ob_get_clean();
		if ( false === $prev_font_opt ) {
			delete_option( 'horsetools_font_settings' );
		} else {
			update_option( 'horsetools_font_settings', $prev_font_opt );
		}
		if ( null === $prev_fontset_opt ) {
			unset( $GLOBALS['horsetools_fontset_options'] );
		} else {
			$GLOBALS['horsetools_fontset_options'] = $prev_fontset_opt;
		}
		t5_ok( false === strpos( $font_css, 'Array' ), 'T5-BUG-14: horsetools_font_sethead() <style> does not contain Array' );
		t5_ok( false !== strpos( $font_css, 'Roboto' ), 'T5-BUG-14: horsetools_font_sethead() still outputs valid Roboto rule' );
	}

	// T5-BUG-15: [ht-field] nested array post meta & sibling shortcodes array attributes.
	$arr_pid = wp_insert_post( array( 'post_title' => 'T5 Field Post', 'post_type' => 'post', 'post_status' => 'publish' ) );
	update_post_meta( $arr_pid, 'arr_meta', array( array( 'nested' ) ) );
	update_post_meta( $arr_pid, 'empty_nested', array( array() ) );
	$sc_field_out       = horsetools_sc_field( array( 'id' => (string) $arr_pid, 'key' => 'arr_meta', 'default' => 'fallback' ) );
	$sc_field_empty_out = horsetools_sc_field( array( 'id' => (string) $arr_pid, 'key' => 'empty_nested', 'default' => 'fallback' ) );
	t5_ok( false === strpos( $sc_field_out, 'Array' ), 'T5-BUG-15: horsetools_sc_field() nested array meta never outputs Array' );
	t5_eq( $sc_field_out, 'nested', 'T5-BUG-15: horsetools_sc_field() flattens nested scalar leaf cleanly' );
	t5_eq( $sc_field_empty_out, 'fallback', 'T5-BUG-15: horsetools_sc_field() empty nested array meta falls back to default' );

	$sib_sc_out = horsetools_sc_alert( array( 'type' => array( 'info' ), 'icon' => array( 'bell' ) ), array( 'bad' ) )
		. horsetools_sc_button( array( 'url' => array( 'https://example.test' ), 'icon' => array( 'x' ), 'color' => array( '#000' ) ), array( 'bad' ) )
		. horsetools_sc_progress( array( 'value' => array( '50' ), 'label' => array( 'lbl' ), 'color' => array( '#000' ) ) )
		. horsetools_sc_video( array( 'id' => array( 'abc' ), 'type' => array( 'youtube' ), 'title' => array( 't' ) ) )
		. horsetools_sc_qr( array( 'data' => array( 'x' ), 'size' => array( '120' ) ) );
	t5_ok( false === strpos( $sib_sc_out, 'Array' ), 'T5-BUG-15: sibling shortcodes ignore array attributes without outputting Array' );

	// T5-BUG-16: [ht-tabs] with array $content produces '' and 0 PHP errors, while preserving valid tabs.
	$tabs_bad_out = horsetools_sc_tabs( array(), array( 'bad' ) );
	t5_eq( $tabs_bad_out, '', 'T5-BUG-16: horsetools_sc_tabs(array(), array(bad)) returns empty string without error' );
	$tabs_good_out = horsetools_sc_tabs( array(), '[ht-tab title="Tab One"]Tab Body[/ht-tab]' );
	t5_ok( false !== strpos( $tabs_good_out, 'Tab One' ) && false !== strpos( $tabs_good_out, 'Tab Body' ), 'T5-BUG-16: horsetools_sc_tabs still renders valid nested tabs' );

	// T5-BUG-17: Search options array/string schema enforcement + consumer/template defense.
	$san_search_str = horsetools_sanitize_search(
		array(
			'main-search1'        => '1',
			'main-search-c1'      => array( '#000' ),
			'main-search-posttype' => 'post',
		)
	);
	t5_eq( isset( $san_search_str['main-search1'] ) ? $san_search_str['main-search1'] : null, '1', 'T5-BUG-17: horsetools_sanitize_search preserves scalar main-search1' );
	t5_eq( isset( $san_search_str['main-search-c1'] ), false, 'T5-BUG-17: horsetools_sanitize_search drops array on scalar main-search-c1' );
	t5_ok( ! isset( $san_search_str['main-search-posttype'] ) || is_array( $san_search_str['main-search-posttype'] ), 'T5-BUG-17: horsetools_sanitize_search never persists string for main-search-posttype' );

	$san_search_nested = horsetools_sanitize_search(
		array(
			'main-search-posttype' => array( array( 'post' ), 'page', 'post' ),
		)
	);
	t5_eq(
		isset( $san_search_nested['main-search-posttype'] ) ? $san_search_nested['main-search-posttype'] : null,
		array( 'page', 'post' ),
		'T5-BUG-17: horsetools_sanitize_search keeps flat scalar slugs and drops nested arrays in main-search-posttype'
	);

	$prev_search_opts = isset( $GLOBALS['horsetools_search_options'] ) ? $GLOBALS['horsetools_search_options'] : array();
	foreach ( array( 'post', array( array( 'post' ), 'page' ) ) as $pt_fuzz_idx => $pt_fuzz_val ) {
		$GLOBALS['horsetools_search_options'] = array(
			'main-search1'         => '1',
			'main-search-posttype' => $pt_fuzz_val,
			'main-search-c1'       => array( '#111' ),
			'main-search-c2'       => array( '#222' ),
			'main-search-r1'       => array( '8' ),
			'main-search-top1'     => array( '50' ),
			'main-search-top2'     => array( '10' ),
			'main-search-so1'      => array( '10' ),
			'main-search-role'     => array( '1' ),
			'main-search-title'    => array( '1' ),
			'main-search-key'      => array( '1' ),
		);
		ob_start();
		horsetools_search_footer();
		$search_footer_html = (string) ob_get_clean();
		$ap_search_html     = $render_template( HORSETOOLS_REPO_ROOT . '/main/section/ap-search1.php' );
		$pt_name_bad        = horsetools_post_type_name( array( 'bad' ) );
		$pt_name_ok         = horsetools_post_type_name( 'post' );
		t5_ok( false === strpos( $search_footer_html, 'Array' ), "T5-BUG-17[$pt_fuzz_idx]: horsetools_search_footer() does not output Array" );
		t5_ok( false === strpos( $ap_search_html, 'Array' ), "T5-BUG-17[$pt_fuzz_idx]: ap-search1.php does not output Array" );
		t5_eq( $pt_name_bad, '', "T5-BUG-17[$pt_fuzz_idx]: horsetools_post_type_name(array) returns empty string safely" );
		t5_ok( is_string( $pt_name_ok ) && '' !== $pt_name_ok, "T5-BUG-17[$pt_fuzz_idx]: horsetools_post_type_name('post') returns label" );
	}
	$GLOBALS['horsetools_search_options'] = $prev_search_opts;

	// T5-BUG-18: All 14 option-group sanitizers enforce scalar vs array schema + frontend/admin template fuzz.
	$t5_schema_array_keys = array(
		'horsetools_settings'          => array( 'chat-bh-days', 'main-img', 'post-dup-posttype' ),
		'horsetools_ads_settings'      => array( 'posttype' ),
		'horsetools_gindex_settings'   => array( 'posttype' ),
		'horsetools_toc_settings'      => array( 'posttype' ),
		'horsetools_search_settings'   => array( 'main-search-posttype' ),
	);
	$t5_all_callbacks = horsetools_sanitize_callbacks();
	t5_eq( count( $t5_all_callbacks ), 14, 'T5-BUG-18: horsetools_sanitize_callbacks() returns all 14 callbacks' );
	foreach ( $t5_all_callbacks as $opt_key => $cb_name ) {
		$probe_input = array(
			'scalar_probe' => array( 'bad_arr' ),
			'cron-rev'     => array( 'daily' ),
			'code1'        => array( 'body{}' ),
			'ads-sense11'  => array( '<script>' ),
		);
		$allowed_arrs = isset( $t5_schema_array_keys[ $opt_key ] ) ? $t5_schema_array_keys[ $opt_key ] : array();
		foreach ( $allowed_arrs as $ak ) {
			$probe_input[ $ak ] = array( array( 'nested_bad' ), 'ok_val' );
		}
		if ( 'horsetools_font_settings' === $opt_key ) {
			$probe_input['font_entry_ok'] = array(
				'font_name' => 'CustomT5',
				'font_url'  => 'https://example.test/font.woff2',
				'font_path' => '/tmp/font.woff2',
				'nested'    => array( 'bad' ),
			);
			$probe_input['font_entry_bad'] = array(
				'font_name' => array( 'NestedName' ),
			);
		}
		$san_out = call_user_func( $cb_name, $probe_input );
		t5_ok( is_array( $san_out ), "T5-BUG-18: $cb_name() returns array on scalar+array fuzz" );
		t5_eq( isset( $san_out['scalar_probe'] ), false, "T5-BUG-18: $cb_name() drops array on scalar_probe" );
		if ( 'horsetools_clean_settings' !== $opt_key ) {
			t5_eq( isset( $san_out['cron-rev'] ), false, "T5-BUG-18: $cb_name() drops array on cron-rev" );
		} else {
			t5_eq( isset( $san_out['cron-rev'] ) ? $san_out['cron-rev'] : null, 'off', 'T5-BUG-18: horsetools_sanitize_clean() coerces array cron-rev to off' );
		}
		t5_eq( isset( $san_out['code1'] ), false, "T5-BUG-18: $cb_name() drops array on code1" );
		t5_eq( isset( $san_out['ads-sense11'] ), false, "T5-BUG-18: $cb_name() drops array on ads-sense11" );
		foreach ( $allowed_arrs as $ak ) {
			t5_eq( isset( $san_out[ $ak ] ) ? $san_out[ $ak ] : null, array( 'ok_val' ), "T5-BUG-18: $cb_name() keeps flat scalar list and drops nested array for $ak" );
			$str_out = call_user_func( $cb_name, array( $ak => 'bad_str' ) );
			t5_ok( ! isset( $str_out[ $ak ] ) || is_array( $str_out[ $ak ] ), "T5-BUG-18: $cb_name() rejects string on array key $ak" );
		}
		if ( 'horsetools_font_settings' === $opt_key ) {
			t5_ok( isset( $san_out['font_entry_ok'] ) && is_array( $san_out['font_entry_ok'] ) && 'CustomT5' === $san_out['font_entry_ok']['font_name'], 'T5-BUG-18: horsetools_sanitize_font() preserves valid font_name record' );
			t5_eq( isset( $san_out['font_entry_ok']['nested'] ), false, 'T5-BUG-18: horsetools_sanitize_font() drops nested subfield inside font record' );
			t5_eq( isset( $san_out['font_entry_bad'] ), false, 'T5-BUG-18: horsetools_sanitize_font() drops font record with non-scalar font_name' );
		}
	}

	// Verify all 7 array keys preserve multi-value arrays cleanly.
	$san_main_multi = horsetools_sanitize_main(
		array(
			'chat-bh-days'      => array( 'mon', 'tue' ),
			'main-img'          => array( 'post', 'page' ),
			'post-dup-posttype' => array( 'post', 'product' ),
		)
	);
	t5_eq( $san_main_multi['chat-bh-days'], array( 'mon', 'tue' ), 'T5-BUG-18: horsetools_sanitize_main preserves chat-bh-days array' );
	t5_eq( $san_main_multi['main-img'], array( 'post', 'page' ), 'T5-BUG-18: horsetools_sanitize_main preserves main-img array' );
	t5_eq( $san_main_multi['post-dup-posttype'], array( 'post', 'product' ), 'T5-BUG-18: horsetools_sanitize_main preserves post-dup-posttype array' );
	foreach ( array( 'ads' => 'horsetools_sanitize_ads', 'gindex' => 'horsetools_sanitize_gindex', 'toc' => 'horsetools_sanitize_toc' ) as $grp_lbl => $grp_cb ) {
		$san_pt = call_user_func( $grp_cb, array( 'posttype' => array( 'post', 'page' ) ) );
		t5_eq( isset( $san_pt['posttype'] ) ? $san_pt['posttype'] : null, array( 'post', 'page' ), "T5-BUG-18: $grp_cb preserves posttype array" );
	}

	// Fuzz frontend hooks under set_error_handler.
	$prev_g_main = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$prev_g_ads  = isset( $GLOBALS['horsetools_ads_options'] ) ? $GLOBALS['horsetools_ads_options'] : array();
	$prev_g_code = isset( $GLOBALS['horsetools_code_options'] ) ? $GLOBALS['horsetools_code_options'] : array();
	$prev_g_red  = isset( $GLOBALS['horsetools_redirects_options'] ) ? $GLOBALS['horsetools_redirects_options'] : array();
	$prev_g_toc  = isset( $GLOBALS['horsetools_toc_options'] ) ? $GLOBALS['horsetools_toc_options'] : array();

	$GLOBALS['horsetools_ads_options'] = array(
		'ads-sense1'   => '1',
		'posttype'     => array( array( 'post' ), 'post' ),
		'ads-sense11'  => array( 'bad' ),
		'ads-sense-p1' => array( 'bad' ),
		'ads-sense-p2' => array( 'bad' ),
		'ads-sense-c1' => array( 'p' ),
		'ads-sense-c2' => array( '1' ),
		'ads-sense-c3' => array( 'bad' ),
	);
	ob_start();
	if ( function_exists( 'horsetools_adsense_code' ) ) {
		horsetools_adsense_code();
	}
	$ads_head_out = (string) ob_get_clean();
	$ads_post_out = function_exists( 'horsetools_adsense_content_custom' ) ? (string) horsetools_adsense_content_custom( '<p>Para 1</p><p>Para 2</p>' ) : '';
	t5_ok( false === strpos( $ads_head_out . $ads_post_out, 'Array' ), 'T5-BUG-18: adsense hooks do not output Array' );

	$GLOBALS['horsetools_code_options'] = array(
		'code1'  => array( 'body{}' ),
		'code11' => array( 'body{}' ),
		'code12' => array( 'body{}' ),
		'code2'  => array( '<meta>' ),
		'code3'  => array( '<div>' ),
		'code4'  => array( '<div>' ),
		'code5'  => array( '<style>' ),
	);
	ob_start();
	if ( function_exists( 'horsetools_show_css' ) ) {
		horsetools_show_css();
	}
	if ( function_exists( 'horsetools_header_script' ) ) {
		horsetools_header_script();
	}
	if ( function_exists( 'horsetools_body_script' ) ) {
		horsetools_body_script();
	}
	if ( function_exists( 'horsetools_footer_script' ) ) {
		horsetools_footer_script();
	}
	if ( function_exists( 'horsetools_login_script' ) ) {
		horsetools_login_script();
	}
	$code_out = (string) ob_get_clean();
	t5_eq( $code_out, '', 'T5-BUG-18: code hooks output nothing for array options' );

	$GLOBALS['horsetools_redirects_options'] = array(
		'redi11'   => '1',
		'redi12'   => array( 'https://example.test' ),
		'redi1'    => '1',
		'rechan11' => array( '/from' ),
		'rechan21' => array( '/to' ),
		'redi31'   => array( 'Maint Title' ),
		'redi32'   => array( 'Maint Body' ),
	);
	$prev_uri                = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
	$_SERVER['REQUEST_URI']  = '/some-page-t5';
	wp_set_current_user( 0 );
	if ( function_exists( 'horsetools_redirect_to_301' ) ) {
		horsetools_redirect_to_301();
	}
	if ( function_exists( 'horsetools_redirect_404' ) ) {
		horsetools_redirect_404();
	}
	ob_start();
	include HORSETOOLS_REPO_ROOT . '/page/503.php';
	$out_503 = (string) ob_get_clean();
	t5_ok( false === strpos( $out_503, 'Array' ), 'T5-BUG-18: page/503.php does not output Array on array redi31/redi32' );

	$GLOBALS['horsetools_options'] = array_merge(
		$prev_g_main,
		array(
			'scuri'         => '1',
			'scuri-login1'  => '1',
			'custom-ad1'    => '1',
			'custom-chan11' => array( 'secret-login' ),
			'custom-chan12' => array( 'https://example.test/404' ),
			'custom-logo1'  => array( 'https://example.test/logo.png' ),
			'custom-bg1'    => array( 'Auto' ),
			'tool'          => '1',
			'tool-mana23'   => '1',
			'tool-mana22'   => array( 'Copied' ),
		)
	);
	ob_start();
	if ( function_exists( 'horsetools_custom_login_admin' ) ) {
		horsetools_custom_login_admin();
	}
	if ( function_exists( 'horsetools_copyset_scripts' ) ) {
		horsetools_copyset_scripts();
	}
	$custom_tool_out = (string) ob_get_clean();
	t5_ok( false === strpos( $custom_tool_out, 'Array' ), 'T5-BUG-18: horsetools_custom_login_admin() & horsetools_copyset_scripts() do not output Array' );

	$GLOBALS['horsetools_toc_options'] = array(
		'toc1'        => '1',
		'posttype'    => 'post',
		'tit-c1'      => array( 'Title' ),
		'tit_h2'      => array( '1' ),
		'toc-page-hi' => array( 'about' ),
		'main-c1'     => array( '#000' ),
		'main-si1'    => array( '16' ),
		'main-r1'     => array( '10' ),
		'main-r2'     => array( '10' ),
		'main-ico'    => array( 'Icon2' ),
		'main-icosvg' => array( '<svg></svg>' ),
		'main-her1'   => array( 'Right' ),
		'main-her2'   => array( '30' ),
		'main-her3'   => array( '55' ),
		'tag'         => '1',
		'tag1'        => array( 'h2' ),
		'tag2'        => array( '1' ),
	);
	$toc_out = function_exists( 'horsetools_toc_fun' ) ? (string) horsetools_toc_fun() : '';
	t5_ok( false === strpos( $toc_out, 'Array' ), 'T5-BUG-18: horsetools_toc_fun() does not output Array' );

	if ( null === $prev_uri ) {
		unset( $_SERVER['REQUEST_URI'] );
	} else {
		$_SERVER['REQUEST_URI'] = $prev_uri;
	}
	wp_set_current_user( 1 );

	// Fuzz ALL main/page/*.php, main/section/*.php, and legacy main/*.php templates under set_error_handler.
	set_transient( 'horsetools_mail_port25', 'open', 3600 );
	$tpl_files       = array_merge(
		glob( HORSETOOLS_REPO_ROOT . '/main/page/*.php' ),
		glob( HORSETOOLS_REPO_ROOT . '/main/section/*.php' )
	);
	$tpl_globals_map = array(
		'horsetools_options', 'horsetools_code_options', 'horsetools_fontset_options',
		'horsetools_extend_options', 'horsetools_redirects_options', 'horsetools_gindex_options',
		'horsetools_toc_options', 'horsetools_ads_options', 'horsetools_notify_options',
		'horsetools_shortcode_options', 'horsetools_search_options', 'horsetools_debug_options',
		'horsetools_clean_options',
	);
	$saved_tpl_globals = array();
	foreach ( $tpl_globals_map as $gn ) {
		$saved_tpl_globals[ $gn ] = isset( $GLOBALS[ $gn ] ) ? $GLOBALS[ $gn ] : null;
		if ( ! isset( $GLOBALS[ $gn ] ) || ! is_array( $GLOBALS[ $gn ] ) ) {
			$GLOBALS[ $gn ] = array();
		}
	}
	$known_arr_keys = array( 'chat-bh-days', 'main-img', 'post-dup-posttype', 'posttype', 'main-search-posttype' );
	$bad_arr_val    = array( 'bad_arr_val' );
	foreach ( $tpl_files as $tf ) {
		$tsrc = (string) file_get_contents( $tf );
		if ( preg_match_all( '/\[(?:\'|")([a-zA-Z0-9_-]+)(?:\'|")\]/', $tsrc, $tm ) ) {
			foreach ( $tm[1] as $tk ) {
				$tv = in_array( $tk, $known_arr_keys, true ) ? 'bad_str' : $bad_arr_val;
				foreach ( $tpl_globals_map as $gn ) {
					$GLOBALS[ $gn ][ $tk ] = $tv;
				}
			}
		}
	}
	for ( $ti = 1; $ti <= 10; $ti++ ) {
		$GLOBALS['horsetools_fontset_options'][ 'font' . $ti ]  = $bad_arr_val;
		$GLOBALS['horsetools_toc_options'][ 'tit_h' . $ti ]     = $bad_arr_val;
		$GLOBALS['horsetools_options'][ 'chat-nav1' . $ti ]     = $bad_arr_val;
		$GLOBALS['horsetools_options'][ 'chat-nav2' . $ti ]     = $bad_arr_val;
		$GLOBALS['horsetools_options'][ 'chat-nav3' . $ti ]     = $bad_arr_val;
		$GLOBALS['horsetools_options'][ 'chat-nav4' . $ti ]     = $bad_arr_val;
	}
	$GLOBALS['horsetools_redirects_options']['rechan12'] = $bad_arr_val;
	$GLOBALS['horsetools_redirects_options']['rechan22'] = $bad_arr_val;
	$GLOBALS['horsetools_gindex_options']['json2']       = $bad_arr_val;

	$tpl_array_leaks = array();
	foreach ( $tpl_files as $tf ) {
		$tout = $render_template( $tf );
		if ( preg_match( '/(?<!\.)\bArray\b(?!\.)/', $tout ) ) {
			$tpl_array_leaks[] = basename( dirname( $tf ) ) . '/' . basename( $tf );
		}
	}
	// T5-BUG-19a: inc/mail.php horsetools_mail_smtp() array options guarded against TypeError / 'Array' leakage.
	t5_ok( function_exists( 'horsetools_mail_smtp' ), 'T5-BUG-19a: horsetools_mail_smtp is defined' );
	$prev_mail_opts = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$GLOBALS['horsetools_options'] = array_merge(
		is_array( $prev_mail_opts ) ? $prev_mail_opts : array(),
		array(
			'mail-gsmtp1'  => '1',
			'mail-gsmtp11' => array( 'Bad Sender' ),
			'mail-gsmtp12' => array( 'from@bad.test' ),
			'mail-gsmtp13' => array( 'user' ),
			'mail-gsmtp14' => array( 'pass' ),
			'mail-gsmtp15' => array( 'smtp.bad.test' ),
			'mail-gsmtp16' => array( '587' ),
			'mail-gsmtp17' => array( 'tls' ),
		)
	);
	$dummy_mailer = new class() {
		public $Mailer     = '';
		public $Host       = 'init';
		public $SMTPAuth   = false;
		public $Username   = 'init';
		public $Password   = 'init';
		public $SMTPSecure = 'init';
		public $Port       = 25;
		public $From       = 'init@example.test';
		public $FromName   = 'Init';
		public function isSMTP() {}
	};
	horsetools_mail_smtp( $dummy_mailer );
	t5_eq( $dummy_mailer->Mailer, 'smtp', 'T5-BUG-19a: horsetools_mail_smtp sets Mailer to smtp' );
	t5_eq( $dummy_mailer->FromName, '', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp11 (FromName) as empty string' );
	t5_eq( $dummy_mailer->From, 'init@example.test', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp12 (From) without overwriting From' );
	t5_eq( $dummy_mailer->Username, '', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp13 (Username) as empty string' );
	t5_eq( $dummy_mailer->Password, '', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp14 (Password) as empty string' );
	t5_eq( $dummy_mailer->Host, '', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp15 (Host) as empty string' );
	t5_eq( $dummy_mailer->Port, null, 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp16 (Port) as null' );
	t5_eq( $dummy_mailer->SMTPSecure, '', 'T5-BUG-19a: horsetools_mail_smtp treats array mail-gsmtp17 (SMTPSecure) as empty string' );
	$GLOBALS['horsetools_options'] = $prev_mail_opts;

	// T5-BUG-19d: inc/chat-services.php horsetools_services_get() / launcher() / render() array contamination across all 13 layouts.
	t5_ok( function_exists( 'horsetools_services_get' ), 'T5-BUG-19d: horsetools_services_get is defined' );
	t5_ok( function_exists( 'horsetools_services_launcher' ), 'T5-BUG-19d: horsetools_services_launcher is defined' );
	t5_ok( function_exists( 'horsetools_services_render' ), 'T5-BUG-19d: horsetools_services_render is defined' );
	t5_ok( function_exists( 'horsetools_services_layouts' ), 'T5-BUG-19d: horsetools_services_layouts is defined' );
	t5_ok( function_exists( 'horsetools_services_href' ), 'T5-BUG-19d: horsetools_services_href is defined' );
	$prev_svc_opt = get_option( 'horsetools_services', null );
	update_option(
		'horsetools_services',
		array(
			'on'            => 1,
			'launcher'      => 1,
			'title'         => array( 'Bad Title' ),
			'color'         => array( 'BADCOLOR' ),
			'layout'        => array( 'bento' ),
			'display'       => array( 'auto' ),
			'launcher_icon' => array( 'star' ),
			'launcher_text' => array( 'Ask' ),
			'items'         => array(
				array(
					'type'        => array( 'link' ),
					'title'       => array( 'Item Bad' ),
					'sub'         => array( 'Sub Bad' ),
					'badge'       => array( 'HOT' ),
					'badge_color' => array( 'red' ),
					'icon'        => array( 'phone' ),
					'img'         => array( 'https://example.test/img.png' ),
					'link'        => array( 'https://example.test' ),
				),
				'not_an_array_item',
			),
		)
	);
	$svc_norm = horsetools_services_get();
	t5_ok( is_string( $svc_norm['title'] ) && is_string( $svc_norm['color'] ) && is_string( $svc_norm['layout'] ), 'T5-BUG-19d: horsetools_services_get() coerces top-level fields to strings' );
	$all_svc_layouts = horsetools_services_layouts();
	t5_ok( count( $all_svc_layouts ) >= 13, 'T5-BUG-19d: horsetools_services_layouts() returns all 13 layouts' );
	$svc_html_all        = '';
	$svc_missing_layouts = array();
	$svc_missing_launch  = array();
	foreach ( $all_svc_layouts as $svc_layout ) {
		$cur_svc           = get_option( 'horsetools_services', array() );
		$cur_svc['layout'] = $svc_layout;
		update_option( 'horsetools_services', $cur_svc );
		$ret_l = (string) horsetools_services_launcher();
		if ( false === strpos( $ret_l, '<button' ) ) {
			$svc_missing_launch[] = $svc_layout;
		}
		$ret_p = (string) horsetools_services_render();
		if ( false === strpos( $ret_p, 'ht-svc-l-' . $svc_layout ) ) {
			$svc_missing_layouts[] = $svc_layout;
		}
		$svc_html_all .= $ret_l . $ret_p;
	}
	t5_eq( $svc_missing_launch, array(), 'T5-BUG-19d: horsetools_services_launcher() renders non-empty <button> across all 13 layouts' );
	t5_eq( $svc_missing_layouts, array(), 'T5-BUG-19d: horsetools_services_render() renders non-empty panel HTML for every real layout' );
	$svc_href = horsetools_services_href(
		array(
			'type' => array( 'link' ),
			'link' => array( 'https://example.test' ),
		)
	);
	t5_eq( $svc_href, '#', 'T5-BUG-19d: horsetools_services_href() falls back to # on array link' );
	t5_ok( '' !== $svc_html_all && false === strpos( $svc_html_all, 'Array' ), 'T5-BUG-19d: services launcher/panel across all 13 layouts never leaks Array' );
	if ( null === $prev_svc_opt ) {
		delete_option( 'horsetools_services' );
	} else {
		update_option( 'horsetools_services', $prev_svc_opt );
	}

	// T5-BUG-19e: inc/2fa.php array woo-tele11 guarded before md5/rawurlencode with real preconditions.
	t5_ok( function_exists( 'horsetools_2fa_tg_available' ), 'T5-BUG-19e: horsetools_2fa_tg_available is defined' );
	t5_ok( function_exists( 'horsetools_2fa_bot_username' ), 'T5-BUG-19e: horsetools_2fa_bot_username is defined' );
	t5_ok( function_exists( 'horsetools_2fa_send_recovery' ), 'T5-BUG-19e: horsetools_2fa_send_recovery is defined' );
	t5_ok( function_exists( 'horsetools_2fa_getchat_ajax' ), 'T5-BUG-19e: horsetools_2fa_getchat_ajax is defined' );
	$prev_2fa_opts        = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$prev_2fa_http_routes = isset( $GLOBALS['ht_e2e_state']['http_routes'] ) ? $GLOBALS['ht_e2e_state']['http_routes'] : array();
	$prev_2fa_tg_chat     = get_user_meta( 1, '_horsetools_2fa_tg_chat', true );
	$prev_2fa_pair        = get_transient( 'horsetools_2fa_pair_1' );
	update_user_meta( 1, '_horsetools_2fa_tg_chat', '999888' );
	set_transient( 'horsetools_2fa_pair_1', 'HT-TEST12', 600 );
	$tg_2fa_http_hits = 0;
	array_unshift(
		$GLOBALS['ht_e2e_state']['http_routes'],
		array(
			'https://api.telegram.org/bot',
			function ( $url ) use ( &$tg_2fa_http_hits ) {
				$tg_2fa_http_hits++;
				if ( false !== strpos( $url, '/getMe' ) ) {
					return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{"username":"ht_test_bot"}}' );
				}
				if ( false !== strpos( $url, '/getUpdates' ) ) {
					return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":[{"message":{"chat":{"id":"999888"},"text":"HT-TEST12"}}]}' );
				}
				return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' );
			},
		)
	);
	$GLOBALS['horsetools_options'] = array_merge(
		is_array( $prev_2fa_opts ) ? $prev_2fa_opts : array(),
		array(
			'scuri-2fa-tg' => '1',
			'woo-tele11'   => array( 'bad-bot-token' ),
		)
	);
	t5_eq( horsetools_2fa_tg_available( 1 ), false, 'T5-BUG-19e: horsetools_2fa_tg_available treats array woo-tele11 as unavailable despite scuri-2fa-tg and chat meta' );
	t5_eq( horsetools_2fa_bot_username(), '', 'T5-BUG-19e: horsetools_2fa_bot_username treats array woo-tele11 as empty string' );
	t5_eq( horsetools_2fa_send_recovery( new WP_User( array( 'ID' => 1 ) ), 'tg' ), false, 'T5-BUG-19e: horsetools_2fa_send_recovery with array woo-tele11 and valid chat meta returns false cleanly' );
	$r_2fa_getchat = ht_e2e_call_ajax(
		'horsetools_2fa_getchat',
		array( 'nonce' => wp_create_nonce( 'horsetools_2fa_getchat' ) )
	);
	t5_eq( $r_2fa_getchat['success'], false, 'T5-BUG-19e: horsetools_2fa_getchat with array woo-tele11 returns clean JSON error' );
	t5_ok(
		is_array( $r_2fa_getchat['data'] ) && isset( $r_2fa_getchat['data']['msg'] ) && false !== strpos( (string) $r_2fa_getchat['data']['msg'], 'No Telegram bot token' ),
		'T5-BUG-19e: horsetools_2fa_getchat passed nonce+pairing checks and reached guarded woo-tele11 token check'
	);
	t5_eq( $tg_2fa_http_hits, 0, 'T5-BUG-19e: array woo-tele11 makes 0 Telegram HTTP calls' );
	// Positive control with valid scalar woo-tele11 confirms preconditions genuinely exercise Telegram flow.
	$GLOBALS['horsetools_options']['woo-tele11'] = 'valid_tok';
	t5_eq( horsetools_2fa_tg_available( 1 ), true, 'T5-BUG-19e: horsetools_2fa_tg_available returns true for scalar woo-tele11' );
	t5_eq( horsetools_2fa_send_recovery( new WP_User( array( 'ID' => 1 ) ), 'tg' ), true, 'T5-BUG-19e: horsetools_2fa_send_recovery succeeds for scalar woo-tele11' );
	$r_2fa_getchat_ok = ht_e2e_call_ajax(
		'horsetools_2fa_getchat',
		array( 'nonce' => wp_create_nonce( 'horsetools_2fa_getchat' ) )
	);
	t5_eq( $r_2fa_getchat_ok['success'], true, 'T5-BUG-19e: horsetools_2fa_getchat pairs chat with valid scalar token and real nonce' );
	t5_eq( isset( $r_2fa_getchat_ok['data']['id'] ) ? $r_2fa_getchat_ok['data']['id'] : null, '999888', 'T5-BUG-19e: horsetools_2fa_getchat returns paired chat id 999888' );
	$GLOBALS['ht_e2e_state']['http_routes'] = $prev_2fa_http_routes;
	if ( '' === (string) $prev_2fa_tg_chat ) {
		delete_user_meta( 1, '_horsetools_2fa_tg_chat' );
	} else {
		update_user_meta( 1, '_horsetools_2fa_tg_chat', $prev_2fa_tg_chat );
	}
	if ( false === $prev_2fa_pair ) {
		delete_transient( 'horsetools_2fa_pair_1' );
	} else {
		set_transient( 'horsetools_2fa_pair_1', $prev_2fa_pair, 600 );
	}
	$GLOBALS['horsetools_options'] = $prev_2fa_opts;

	// T5-BUG-19f: inc/chat.php array chat options across skins.
	t5_ok( function_exists( 'horsetools_add_chat' ), 'T5-BUG-19f: horsetools_add_chat is defined' );
	$prev_chat_opts = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$chat_html_all  = '';
	foreach ( array( 'Card', 'Avatar', 'Livechat', 'Tabwidget' ) as $chat_skin ) {
		$GLOBALS['horsetools_options'] = array(
			'chat1'            => '1',
			'chat-nut-skin'    => $chat_skin,
			'chat-nut11'       => 'Phone',
			'chat-nut21'       => array( 'Chat Now' ),
			'chat-nut31'       => array( '0901234567' ),
			'chat-nut41'       => array( '<svg/>' ),
			'chat-avatar'      => array( 'https://example.test/av.png' ),
			'chat-greet'       => array( 'Hi there' ),
			'chat-quick'       => array( 'Hello' ),
			'chat-hours'       => array( '9-5' ),
			'chat-bubble-text' => array( 'Need help?' ),
			'chat-nut-bot'     => array( '20' ),
			'chat-nut-mar'     => array( '20' ),
			'chat-nut1'        => array( '0901234567' ),
			'chat-nut2'        => array( '0901234567' ),
			'chat-nut3'        => array( 'fb' ),
			'chat-nut4'        => array( 'tg' ),
			'chat-nav1'        => '1',
			'chat-nav01'       => array( 'tel:0901234567' ),
			'chat-nav02'       => array( 'Call' ),
			'chat-nav03'       => array( '#000' ),
		);
		ob_start();
		horsetools_add_chat();
		$chat_html_all .= (string) ob_get_clean();
	}
	t5_ok(
		false !== strpos( $chat_html_all, 'ht-chatbox-card' )
		&& false !== strpos( $chat_html_all, 'ht-chatbox-avatar' )
		&& false !== strpos( $chat_html_all, 'ht-chatbox-livechat' )
		&& false !== strpos( $chat_html_all, 'ht-chatbox-tabwidget' ),
		'T5-BUG-19f: horsetools_add_chat renders non-empty HTML for Card, Avatar, Livechat, and Tabwidget skins'
	);
	t5_ok( false === strpos( $chat_html_all, 'Array' ), 'T5-BUG-19f: horsetools_add_chat across skins never leaks Array' );
	$GLOBALS['horsetools_options'] = $prev_chat_opts;

	// Helper to run isolated child PHP probes with fresh include-time option flags.
	$run_t5_child_probe = function ( $probe_code ) {
		static $probe_seq = 0;
		$probe_seq++;
		$tmp_probe = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/t5-child-probe-' . $probe_seq . '.php';
		file_put_contents( $tmp_probe, $probe_code );
		$quote_arg = function ( $s ) {
			if ( DIRECTORY_SEPARATOR === '\\' ) {
				return '"' . str_replace( '"', '\"', $s ) . '"';
			}
			return escapeshellarg( $s );
		};
		$cmd       = $quote_arg( PHP_BINARY ) . ' ' . $quote_arg( $tmp_probe );
		$proc_opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$proc_desc = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$proc         = proc_open( $cmd, $proc_desc, $pipes, HORSETOOLS_REPO_ROOT, null, $proc_opts );
		$probe_stdout = '';
		$probe_stderr = '';
		$probe_rc     = -1;
		if ( is_resource( $proc ) ) {
			fclose( $pipes[0] );
			$probe_stdout = (string) stream_get_contents( $pipes[1] );
			$probe_stderr = (string) stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$probe_rc = proc_close( $proc );
		}
		@unlink( $tmp_probe );
		return array(
			'rc'     => $probe_rc,
			'stdout' => $probe_stdout,
			'stderr' => $probe_stderr,
			'json'   => json_decode( $probe_stdout, true ),
		);
	};

	// Isolated Child Probe 1: T5-BUG-19a (mail-new1), T5-BUG-19b (inc/woo.php), T5-BUG-19c (inc/shortcode.php), T5-BUG-19g (inc/scuri.php), inc/goo.php V2, inc/main.php, inc/speed.php, inc/gindex.php.
	$probe1_code = <<<'EOPHP'
<?php
$root = getcwd();
require $root . '/tools/e2e/lib/wp-shim.php';
$errors = array();
set_error_handler( function( $sev, $msg, $file, $line ) use ( &$errors ) {
	if ( false !== strpos( $msg, 'Cannot modify header information' ) ) {
		return true;
	}
	$errors[] = basename( $file ) . ':' . $line . ' [' . $sev . '] ' . $msg;
	return true;
} );
ht_e2e_reset_wp();
update_option( 'woocommerce_currency', 'USD' );
update_option( 'horsetools_settings', array(
	'scuri'               => '1',
	'scuri-lq1'           => '1',
	'scuri-lq-q'          => '2+2?',
	'scuri-lq-a'          => '4',
	'scuri-head1'         => '1',
	'scuri-head-csp'      => array( "default-src 'self'" ),
	'scuri-login1'        => '1',
	'scuri-login-max'     => array( '5' ),
	'scuri-login-mins'    => array( '15' ),
	'scuri-login-unit'    => array( 'm' ),
	'goo'                 => '1',
	'goo-log1'            => '1',
	'goo-log11'           => array( 'cid' ),
	'goo-log12'           => array( 'sec' ),
	'goo-role1'           => array( 'subscriber' ),
	'goo-cap1'            => 'V2',
	'goo-cap11'           => 'site-v2',
	'goo-cap12'           => array( 'secret' ),
	'goo-cap13'           => array( '0.8' ),
	'main'                => '1',
	'main-mode1'          => '1',
	'main-mode10'         => 'Toggle',
	'main-mode12'         => array( '40' ),
	'speed'               => '1',
	'speed-delay1'        => '1',
	'speed-delay-timeout' => array( '5' ),
	'speed-hb1'           => '1',
	'speed-hb2'           => array( 'fast' ),
	'mail'                => '1',
	'mail-gsmtp1'         => '1',
	'mail-new1'           => '1',
	'woo'                 => '1',
	'woo-text1'           => '1',
	'woo-text2'           => '1',
	'woo-text3'           => '1',
	'woo-text4'           => '1',
	'woo-tele1'           => '1',
) );
update_option( 'horsetools_extend_settings', array( 'index' => '1', 'shortcode' => '1' ) );
update_option( 'horsetools_gindex_settings', array( 'posttype' => array( array( 'nested' ), 'post' ) ) );
update_option( 'horsetools_shortcode_settings', array(
	'shortcode-s1'  => '1',
	'shortcode-s11' => array( 'subscriber' ),
	'shortcode-s12' => array( 'Locked Array' ),
	'shortcode-s2'  => '1',
	'shortcode-s21' => array( 'My Signature' ),
	'shortcode-s3'  => '1',
	'shortcode-s31' => array( 'EN' ),
	'shortcode-s4'  => '1',
	'shortcode-s41' => array( '5' ),
	'shortcode-s42' => array( '#111111' ),
	'shortcode-s43' => array( '#222222' ),
	'shortcode-s44' => array( '2' ),
	'shortcode-s45' => array( '6' ),
) );
ht_e2e_boot_plugin( array(
	'reset'       => false,
	'woocommerce' => true,
	'context'     => array( 'is_admin' => false ),
) );

$out = array();

// T5-BUG-19b: inc/woo.php with all conditional callbacks genuinely defined and executed.
$out['woo_fns_exist'] = function_exists( 'horsetools_sing_to_cart_text' )
	&& function_exists( 'horsetools_pro_to_cart_text' )
	&& function_exists( 'horsetools_product_zero' )
	&& function_exists( 'horsetools_product_end' )
	&& function_exists( 'horsetools_currency_symbol' )
	&& function_exists( 'horsetools_woo_telegram' );
$GLOBALS['horsetools_options']['woo-text1']  = array( 'Buy Now' );
$GLOBALS['horsetools_options']['woo-text2']  = array( 'Add Cart' );
$GLOBALS['horsetools_options']['woo-text3']  = array( 'Contact' );
$GLOBALS['horsetools_options']['woo-text4']  = array( 'Sold Out' );
$GLOBALS['horsetools_options']['woo-cy1']    = array( 'VND' );
$GLOBALS['horsetools_options']['woo-tele11'] = array( 'tok123' );
$GLOBALS['horsetools_options']['woo-tele12'] = array( 'chat123' );

$probe_product = new class() {
	public function get_price() { return '0'; }
	public function is_on_sale() { return false; }
	public function get_regular_price() { return ''; }
	public function is_in_stock() { return false; }
};
$woo_sing = horsetools_sing_to_cart_text();
$woo_pro  = horsetools_pro_to_cart_text();
$woo_zero = (string) horsetools_product_zero( '0 đ', $probe_product );
$woo_end  = (string) horsetools_product_end( '0 đ', $probe_product );
$woo_sym  = (string) horsetools_currency_symbol( '$', 'USD' );

$woo_tg_hits = 0;
ht_e2e_mock_http( 'https://api.telegram.org/bot', function ( $url ) use ( &$woo_tg_hits ) {
	$woo_tg_hits++;
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' );
} );
$GLOBALS['ht_e2e_state']['wc_orders'][101] = new class() {
	public function get_data() {
		return array(
			'billing' => array(
				'first_name' => 'Jane',
				'last_name'  => 'Doe',
				'phone'      => '0901234567',
			),
		);
	}
};
horsetools_woo_telegram( 101 );
$woo_tg_array_hits = $woo_tg_hits;
$GLOBALS['horsetools_options']['woo-tele11'] = 'tok123';
$GLOBALS['horsetools_options']['woo-tele12'] = 'chat123';
horsetools_woo_telegram( 101 );
$woo_tg_scalar_hits = $woo_tg_hits;

$out['woo_sing_null']    = ( null === $woo_sing );
$out['woo_pro_null']     = ( null === $woo_pro );
$out['woo_zero_ok']      = ( '<span class="woozero"></span>' === $woo_zero );
$out['woo_end_ok']       = ( '<span class="woozero"></span>' === $woo_end );
$out['woo_sym_ok']       = ( '$' === $woo_sym );
$out['woo_no_array']     = ( false === strpos( $woo_zero . '|' . $woo_end . '|' . $woo_sym, 'Array' ) );
$out['woo_tg_array_0']   = ( 0 === $woo_tg_array_hits );
$out['woo_tg_scalar_1']  = ( 1 === $woo_tg_scalar_hits );

// T5-BUG-19c: inc/shortcode.php real functions + [vip], [sign], [titday], [titmonth], [tityear], [gget] under array options.
$out['sc_fns_exist'] = function_exists( 'horsetools_content_pro' )
	&& function_exists( 'horsetools_sign_shortcode' )
	&& function_exists( 'horsetools_dateday_shortcode' )
	&& function_exists( 'horsetools_datemonth_shortcode' )
	&& function_exists( 'horsetools_dateyear_shortcode' )
	&& function_exists( 'horsetools_gget_shortcode' )
	&& function_exists( 'horsetools_gget_shortcode_css' );
wp_set_current_user( 0 );
$sc_vip_guest = (string) do_shortcode( '[vip]secret[/vip]' );
wp_set_current_user( 1 );
$sc_vip_user  = (string) do_shortcode( '[vip]secret[/vip]' );
$sc_sign_out  = (string) do_shortcode( '[sign]' );
$sc_day_out   = (string) do_shortcode( '[titday]' );
$sc_month_out = (string) do_shortcode( '[titmonth]' );
$sc_year_out  = (string) do_shortcode( '[tityear]' );
$sc_gget_out  = (string) do_shortcode( '[gget url="https://example.test"]Click[/gget]' );
ob_start();
horsetools_gget_shortcode_css();
$sc_css_out = (string) ob_get_clean();
$sc_combined = $sc_vip_guest . $sc_vip_user . $sc_sign_out . $sc_day_out . $sc_month_out . $sc_year_out . $sc_gget_out . $sc_css_out;
$out['sc_vip_guest_ok'] = ( false !== strpos( $sc_vip_guest, 'ht-vip' ) && false !== strpos( $sc_vip_guest, 'This content is locked' ) );
$out['sc_vip_user_ok']  = ( '<div>secret</div>' === $sc_vip_user );
$out['sc_sign_ok']      = ( '<div></div>' === $sc_sign_out );
$out['sc_dates_ok']     = ( 1 === preg_match( '/^\d{2}\/\d{2}\/\d{4}$/', $sc_day_out )
	&& 1 === preg_match( '/^\d{2}\/\d{4}$/', $sc_month_out )
	&& 1 === preg_match( '/^\d{4}$/', $sc_year_out ) );
$out['sc_gget_ok']      = ( false !== strpos( $sc_gget_out, 'horseggetpro' ) && false !== strpos( $sc_gget_out, 'Click' ) && false !== strpos( $sc_gget_out, 'data-timer="10"' ) );
$out['sc_no_array']     = ( false === strpos( $sc_combined, 'Array' ) );

// T5-BUG-19a: inc/mail.php mail-new1 -> horsetools_email_verification() (user_register) under array mail-new11/mail-new12.
$out['mail_new_hooked'] = function_exists( 'horsetools_email_verification' ) && false !== has_action( 'user_register', 'horsetools_email_verification' );
$GLOBALS['horsetools_options']['mail-new11'] = array( 'Custom Subject' );
$GLOBALS['horsetools_options']['mail-new12'] = array( 'Custom Body' );
$GLOBALS['ht_e2e_state']['mail']['sent'] = array();
do_action( 'user_register', 1 );
$sent_mails = $GLOBALS['ht_e2e_state']['mail']['sent'];
$last_mail  = ! empty( $sent_mails ) ? end( $sent_mails ) : null;
$out['mail_new_sent'] = is_array( $last_mail )
	&& 'admin@example.test' === $last_mail['to']
	&& 'Welcome to the website' === $last_mail['subject']
	&& 'This is an email notification of your successful registration' === $last_mail['message']
	&& false === strpos( $last_mail['subject'] . '|' . $last_mail['message'], 'Array' );

// T5-BUG-19g: inc/scuri.php scalar precondition + array mutation tests.
$out['lq_fns_exist'] = function_exists( 'horsetools_login_question_field' )
	&& function_exists( 'horsetools_lq_norm' )
	&& function_exists( 'horsetools_login_question_check' );
ob_start();
horsetools_login_question_field();
$lq_scalar_html = (string) ob_get_clean();
$out['lq_scalar_html_ok'] = ( false !== strpos( $lq_scalar_html, '<label' ) && false !== strpos( $lq_scalar_html, '2+2?' ) && false === strpos( $lq_scalar_html, 'Array' ) );

$u = new WP_User( array( 'ID' => 1, 'user_login' => 'admin' ) );
$GLOBALS['pagenow']     = 'wp-login.php';
$_POST['horsetools_lq'] = 'wrong';
$lq_wrong_res           = horsetools_login_question_check( $u, 'admin' );
$out['lq_scalar_rejects_wrong'] = ( $lq_wrong_res instanceof WP_Error && 'horsetools_lq' === $lq_wrong_res->get_error_code() );

$GLOBALS['horsetools_options']['scuri-lq-q'] = array( '2+2?' );
$GLOBALS['horsetools_options']['scuri-lq-a'] = array( '4' );
$out['lq_norm'] = horsetools_lq_norm( array( '4' ) );
ob_start();
horsetools_login_question_field();
$lq_arr_html = (string) ob_get_clean();
$out['lq_no_array']  = ( false === strpos( $lq_arr_html, 'Array' ) );
$out['lq_check_ok']  = ( horsetools_login_question_check( $u, 'admin' ) === $u );
unset( $_POST['horsetools_lq'] );
$GLOBALS['pagenow'] = 'index.php';

$out['login_max']  = horsetools_login_max();
$out['login_secs'] = horsetools_login_lock_seconds();
horsetools_security_headers();
$out['headers_ok'] = true;

// inc/goo.php V2 form + client/verify/threshold with array options.
$GLOBALS['horsetools_options']['goo-cap11'] = array( 'site-v2' );
$out['gc_ok']     = version_compare( PHP_VERSION, '8.1.0', '>=' ) ? ( is_object( horsetools_initialize_google_client() ) ) : function_exists( 'horsetools_initialize_google_client' );
$out['recap_ok']  = ( true === horsetools_recaptcha_verify( 'tok' ) );
$out['recap_thr'] = horsetools_recaptcha_threshold();
$out['v2_exists'] = function_exists( 'horsetools_authentication_login_form' );
ob_start();
horsetools_authentication_login_form();
$v2_html = (string) ob_get_clean();
$out['v2_html_ok'] = ( false !== strpos( $v2_html, 'g-recaptcha' ) && false !== strpos( $v2_html, 'data-sitekey=""' ) && false === strpos( $v2_html, 'Array' ) );

// inc/main.php darkmode assets with Toggle mode.
ob_start();
horsetools_darkmode_assets();
$dm_html = (string) ob_get_clean();
$out['dm_html_ok'] = ( false !== strpos( $dm_html, 'bottom: 30px' ) && false === strpos( $dm_html, 'bottom: 50%' ) && false === strpos( $dm_html, 'Array' ) );

// inc/speed.php delay transform.
$delayed = horsetools_delay_transform( '<script src="https://example.test/app.js"></script>' );
ob_start();
horsetools_delay_init();
$delay_js = (string) ob_get_clean();
$out['delay_ok'] = ( is_string( $delayed ) && '' !== $delayed && false === strpos( $delayed . $delay_js, 'Array' ) );

$out['errors'] = $errors;
echo json_encode( $out );
EOPHP;

	$probe1_res  = $run_t5_child_probe( $probe1_code );
	$probe1_data = $probe1_res['json'];
	t5_eq( $probe1_res['rc'], 0, 'T5-BUG-19a/b/c/g/goo-V2/sweep child probe exited 0' );
	t5_ok( is_array( $probe1_data ), 'T5-BUG-19a/b/c/g/goo-V2/sweep child probe returned valid JSON' );
	if ( is_array( $probe1_data ) ) {
		t5_eq( isset( $probe1_data['errors'] ) ? $probe1_data['errors'] : array( 'missing' ), array(), 'T5-BUG-19a/b/c/g/goo-V2/sweep child probe emitted 0 PHP warnings/notices/TypeErrors' );

		t5_eq( ! empty( $probe1_data['woo_fns_exist'] ), true, 'T5-BUG-19b: all 6 inc/woo.php functions are defined with woo-text1..4 and woo-tele1 flags' );
		t5_eq( ! empty( $probe1_data['woo_sing_null'] ) && ! empty( $probe1_data['woo_pro_null'] ), true, 'T5-BUG-19b: horsetools_sing_to_cart_text & horsetools_pro_to_cart_text coerce array woo-text1/2 to null' );
		t5_eq( ! empty( $probe1_data['woo_zero_ok'] ) && ! empty( $probe1_data['woo_end_ok'] ), true, 'T5-BUG-19b: horsetools_product_zero & horsetools_product_end render clean span with ProbeProduct and array woo-text3/4' );
		t5_eq( ! empty( $probe1_data['woo_sym_ok'] ) && ! empty( $probe1_data['woo_no_array'] ), true, 'T5-BUG-19b: horsetools_currency_symbol keeps $ on USD with array woo-cy1 and zero Array leakage' );
		t5_eq( ! empty( $probe1_data['woo_tg_array_0'] ) && ! empty( $probe1_data['woo_tg_scalar_1'] ), true, 'T5-BUG-19b: horsetools_woo_telegram skips array token/chatID and posts on scalar credentials' );

		t5_eq( ! empty( $probe1_data['sc_fns_exist'] ), true, 'T5-BUG-19c: all 7 inc/shortcode.php functions are defined with shortcode-s1..s4 flags' );
		t5_eq( ! empty( $probe1_data['sc_vip_guest_ok'] ) && ! empty( $probe1_data['sc_vip_user_ok'] ), true, 'T5-BUG-19c: [vip] genuinely renders fallback locked box for guest and secret for admin under array s11/s12' );
		t5_eq( ! empty( $probe1_data['sc_sign_ok'] ) && ! empty( $probe1_data['sc_dates_ok'] ) && ! empty( $probe1_data['sc_gget_ok'] ), true, 'T5-BUG-19c: [sign], [titday], [titmonth], [tityear], and [gget] render expected non-empty output' );
		t5_eq( ! empty( $probe1_data['sc_no_array'] ), true, 'T5-BUG-19c: inc/shortcode.php renders zero Array leakage' );

		t5_eq( ! empty( $probe1_data['mail_new_hooked'] ) && ! empty( $probe1_data['mail_new_sent'] ), true, 'T5-BUG-19a: mail-new1 user_register hook runs horsetools_email_verification with fallback subject/body on array mail-new11/12' );

		t5_eq( ! empty( $probe1_data['lq_fns_exist'] ) && ! empty( $probe1_data['lq_scalar_html_ok'] ), true, 'T5-BUG-19g: horsetools_login_question_field renders non-empty <label> HTML' );
		t5_eq( ! empty( $probe1_data['lq_scalar_rejects_wrong'] ), true, 'T5-BUG-19g: horsetools_login_question_check rejects wrong answer on wp-login.php with non-empty username' );
		t5_eq( isset( $probe1_data['lq_norm'] ) ? $probe1_data['lq_norm'] : null, '', 'T5-BUG-19g: horsetools_lq_norm handles array input cleanly' );
		t5_eq( ! empty( $probe1_data['lq_no_array'] ) && ! empty( $probe1_data['lq_check_ok'] ), true, 'T5-BUG-19g: login question field/check handle array scuri-lq-q/a safely without Array leakage' );
		t5_eq( isset( $probe1_data['login_max'] ) ? $probe1_data['login_max'] : null, 5, 'T5-BUG-19g: horsetools_login_max ignores array scuri-login-max safely' );
		t5_eq( isset( $probe1_data['login_secs'] ) ? $probe1_data['login_secs'] : null, 900, 'T5-BUG-19g: horsetools_login_lock_seconds ignores array mins/unit safely' );
		t5_eq( ! empty( $probe1_data['headers_ok'] ), true, 'T5-BUG-19g: horsetools_security_headers ignores array scuri-head-csp safely' );

		t5_eq( ! empty( $probe1_data['gc_ok'] ), true, 'inc/goo.php: horsetools_initialize_google_client handles array goo-log11/12 without TypeError' );
		t5_eq( ! empty( $probe1_data['recap_ok'] ), true, 'inc/goo.php: horsetools_recaptcha_verify treats array goo-cap12 as missing secret' );
		t5_eq( isset( $probe1_data['recap_thr'] ) ? $probe1_data['recap_thr'] : null, 0.5, 'inc/goo.php: horsetools_recaptcha_threshold treats array goo-cap13 as default 0.5' );
		t5_eq( ! empty( $probe1_data['v2_exists'] ) && ! empty( $probe1_data['v2_html_ok'] ), true, 'inc/goo.php: V2 login recaptcha form is defined and renders non-empty g-recaptcha HTML without Array' );

		t5_eq( ! empty( $probe1_data['dm_html_ok'] ), true, 'Sweep inc/main.php: Toggle darkmode renders bottom: 30px without 50% coercion or Array leakage' );
		t5_eq( ! empty( $probe1_data['delay_ok'] ), true, 'Sweep inc/speed.php: array speed-delay-timeout handled safely' );
	}

	// Isolated Child Probe 2: inc/goo.php V3 form (goo-cap1 => 'V3').
	$probe2_code = <<<'EOPHP'
<?php
$root = getcwd();
require $root . '/tools/e2e/lib/wp-shim.php';
$errors = array();
set_error_handler( function( $sev, $msg, $file, $line ) use ( &$errors ) {
	if ( false !== strpos( $msg, 'Cannot modify header information' ) ) {
		return true;
	}
	$errors[] = basename( $file ) . ':' . $line . ' [' . $sev . '] ' . $msg;
	return true;
} );
ht_e2e_reset_wp();
update_option( 'horsetools_settings', array(
	'goo'       => '1',
	'goo-cap1'  => 'V3',
	'goo-cap11' => 'site-v3',
	'goo-cap12' => array( 'secret' ),
	'goo-cap13' => array( '0.8' ),
) );
ht_e2e_boot_plugin( array( 'reset' => false ) );
$GLOBALS['horsetools_options']['goo-cap11'] = array( 'site-v3' );
$out = array();
$out['v3_exists'] = function_exists( 'horsetools_authentication_login_form_v3' ) && function_exists( 'horsetools_authentication_register_form_v3' );
ob_start();
horsetools_authentication_login_form_v3();
horsetools_authentication_register_form_v3();
$v3_html = (string) ob_get_clean();
$out['v3_html_ok'] = ( false !== strpos( $v3_html, 'https://www.google.com/recaptcha/api.js?render=' )
	&& false !== strpos( $v3_html, 'grecaptcha.ready' )
	&& false === strpos( $v3_html, 'Array' ) );
$out['errors'] = $errors;
echo json_encode( $out );
EOPHP;

	$probe2_res  = $run_t5_child_probe( $probe2_code );
	$probe2_data = $probe2_res['json'];
	t5_eq( $probe2_res['rc'], 0, 'inc/goo.php V3 child probe exited 0' );
	t5_ok( is_array( $probe2_data ), 'inc/goo.php V3 child probe returned valid JSON' );
	if ( is_array( $probe2_data ) ) {
		t5_eq( isset( $probe2_data['errors'] ) ? $probe2_data['errors'] : array( 'missing' ), array(), 'inc/goo.php V3 child probe emitted 0 PHP warnings/notices/TypeErrors' );
		t5_eq( ! empty( $probe2_data['v3_exists'] ) && ! empty( $probe2_data['v3_html_ok'] ), true, 'inc/goo.php: V3 login & register recaptcha forms are defined and render non-empty V3 script HTML without Array' );
	}

	// Isolated Child Probe 3: T5-BUG-20 + Fresh-install grouped-screen smoke test (empty horsetools_settings & horsetools_extend_settings).
	$probe3_code = <<<'EOPHP'
<?php
$root = getcwd();
require $root . '/tools/e2e/lib/wp-shim.php';
$errors = array();
set_error_handler( function( $sev, $msg, $file, $line ) use ( &$errors ) {
	if ( false !== strpos( $msg, 'Cannot modify header information' ) ) {
		return true;
	}
	$errors[] = basename( $file ) . ':' . $line . ' [' . $sev . '] ' . $msg;
	return true;
} );
ht_e2e_boot_plugin( array(
	'context'         => array( 'is_admin' => true ),
	'fire_init'       => true,
	'fire_admin'      => true,
	'current_user_id' => 1,
	'options'         => array(
		'horsetools_settings'        => array(),
		'horsetools_extend_settings' => array(),
	),
) );
set_transient( 'horsetools_mail_port25', 'open', 3600 );
$screens = array(
	'horsetools_speed_page',
	'horsetools_seo_page',
	'horsetools_security_page',
	'horsetools_content_page',
	'horsetools_display_page',
	'horsetools_customers_page',
	'horsetools_accounts_page',
	'horsetools_tools_page',
);
$out = array( 'screens' => array() );
foreach ( $screens as $fn ) {
	$exists = function_exists( $fn );
	$html   = '';
	if ( $exists ) {
		ob_start();
		call_user_func( $fn );
		$html = (string) ob_get_clean();
	}
	$out['screens'][ $fn ] = array(
		'exists'        => $exists,
		'non_empty'     => ( '' !== trim( $html ) ),
		'has_broken'    => ( false !== strpos( $html, 'This section could not be displayed' ) ),
		'has_track_opt' => ( 'horsetools_customers_page' === $fn ) ? ( false !== strpos( $html, 'horsetools_settings[track-contact1]' ) ) : true,
	);
}
$out['errors'] = $errors;
echo json_encode( $out );
EOPHP;

	$probe3_res  = $run_t5_child_probe( $probe3_code );
	$probe3_data = $probe3_res['json'];
	t5_eq( $probe3_res['rc'], 0, 'T5-BUG-20 fresh-install grouped-screen probe exited 0' );
	t5_ok( is_array( $probe3_data ), 'T5-BUG-20 fresh-install grouped-screen probe returned valid JSON' );
	if ( is_array( $probe3_data ) ) {
		t5_eq( isset( $probe3_data['errors'] ) ? $probe3_data['errors'] : array( 'missing' ), array(), 'T5-BUG-20 fresh-install grouped-screen probe emitted 0 PHP warnings/notices/TypeErrors' );
		$all_screens = isset( $probe3_data['screens'] ) && is_array( $probe3_data['screens'] ) ? $probe3_data['screens'] : array();
		t5_eq( count( $all_screens ), 8, 'T5-BUG-20 fresh-install probe rendered all 8 grouped screens' );
		foreach ( $all_screens as $scr_name => $scr_info ) {
			t5_ok( ! empty( $scr_info['exists'] ) && ! empty( $scr_info['non_empty'] ), "Fresh-install grouped screen $scr_name exists and renders non-empty HTML" );
			t5_eq( ! empty( $scr_info['has_broken'] ), false, "Fresh-install grouped screen $scr_name has 0 'This section could not be displayed' errors" );
			if ( 'horsetools_customers_page' === $scr_name ) {
				t5_eq( ! empty( $scr_info['has_track_opt'] ), true, 'T5-BUG-20: fresh-install horsetools_customers_page renders horsetools_settings[track-contact1]' );
			}
		}
	}

// Isolated Child Probe 4: T5-BUG-24 horsetools_sc_disabled init loop + shortcode-s4/s5 + speed preconnect/preload runtime scalar guards.
	$probe4_code = <<<'EOPHP'
<?php
$root = getcwd();
require $root . '/tools/e2e/lib/wp-shim.php';
$errors = array();
set_error_handler( function( $sev, $msg, $file, $line ) use ( &$errors ) {
	if ( false !== strpos( $msg, 'Cannot modify header information' ) ) {
		return true;
	}
	$errors[] = basename( $file ) . ':' . $line . ' [' . $sev . '] ' . $msg;
	return true;
} );
ht_e2e_boot_plugin( array(
	'context'    => array( 'is_admin' => false ),
	'fire_init'  => true,
	'options'    => array(
		'horsetools_settings'          => array(
			'speed'              => '1',
			'speed-pre1'         => '1',
			'speed-pre-hosts'    => 'fonts.gstatic.com',
			'speed-preload1'     => '1',
			'speed-preload-urls' => 'https://example.test/a.css',
		),
		'horsetools_extend_settings'   => array( 'shortcode' => '1' ),
		'horsetools_shortcode_settings' => array(
			'shortcode-s4' => '1',
			'shortcode-s5' => '1',
		),
		'horsetools_sc_disabled'       => array( array( 'bad' ), 'ht-raw' ),
	),
) );

$sib_fns_exist = function_exists( 'horsetools_icon_shortcode' )
	&& function_exists( 'horsetools_gget_shortcode' )
	&& function_exists( 'horsetools_table_shortcode' )
	&& function_exists( 'horsetools_preconnect_hints' )
	&& function_exists( 'horsetools_preload_assets' );

$icon_early = horsetools_icon_shortcode(
	array(
		'name'  => array( 'heart' ),
		'spin'  => array( '1' ),
		'class' => array( 'x' ),
		'size'  => array( '24' ),
		'color' => array( '#000' ),
		'label' => array( 'lbl' ),
	)
);
$icon_nonvac = horsetools_icon_shortcode(
	array(
		'name'  => 'heart',
		'spin'  => array( '1' ),
		'class' => array( 'x' ),
		'size'  => array( '24' ),
		'color' => array( '#000' ),
		'label' => array( 'lbl' ),
	)
);
$gget_nonvac = horsetools_gget_shortcode(
	array(
		'url'    => array( 'https://example.test' ),
		'aff'    => array( 'https://example.test' ),
		'timer'  => array( '5' ),
		'window' => array( 'true' ),
	),
	array( 'Download' )
);
$table_early = horsetools_table_shortcode(
	array(
		'id'      => array( '1' ),
		'stack'   => array( '1' ),
		'striped' => array( '1' ),
		'compact' => array( '1' ),
	),
	array( 'bad' )
);
$table_nonvac = horsetools_table_shortcode(
	array(
		'stack'     => array( '1' ),
		'striped'   => array( '1' ),
		'compact'   => array( '1' ),
		'theme'     => array( 'dark' ),
		'hcolor'    => array( 'blue' ),
		'sort'      => array( '1' ),
		'search'    => array( '1' ),
		'page'      => array( '5' ),
		'index'     => array( '1' ),
		'colfilter' => array( '1' ),
		'tools'     => array( '1' ),
		'freeze'    => array( '1' ),
	),
	'<table><tr><td>Cell</td></tr></table>'
);
$render_snippet_bad = horsetools_render_snippet( array( 'bad' ), array() );
$table_data_nonvac  = horsetools_table_render_data(
	array(
		array( array( 'nested_head' ), 'Price', 'Note' ),
		array( 'Item A', '100', array( 'nested_cell' ) ),
		array( '#colspan#', '=SUM(B2:B2)', array( 'nested_span' ) ),
		array( 'Total', array( 'nested_foot' ), 'End' ),
	),
	array(
		'header'   => true,
		'footer'   => true,
		'caption'  => array( 'bad_cap' ),
		'theme'    => array( 'dark' ),
		'hcolor'   => array( 'blue' ),
		'paginate' => true,
		'pagesize' => array( '5' ),
	)
);
$snippet_block_bad = horsetools_snippet_block_render( array( 'slug' => array( 'bad' ) ) );
$table_block_bad   = horsetools_table_block_render( array( 'content' => array( 'bad' ) ) );

$sc_b24_sib = $icon_early . $icon_nonvac . $gget_nonvac . $table_early . $table_nonvac . $render_snippet_bad . $table_data_nonvac . $snippet_block_bad . $table_block_bad;

$GLOBALS['horsetools_options']['speed-pre-hosts']    = array( 'fonts.gstatic.com' );
$GLOBALS['horsetools_options']['speed-preload-urls'] = array( 'https://example.test/a.css' );
ob_start();
horsetools_preconnect_hints();
horsetools_preload_assets();
$spd_hints_out = (string) ob_get_clean();

$out = array(
	'raw_removed'        => ! shortcode_exists( 'ht-raw' ),
	'alert_present'      => shortcode_exists( 'ht-alert' ),
	'sib_fns_exist'      => $sib_fns_exist,
	'sc_sib_clean'       => ( false === strpos( $sc_b24_sib, 'Array' ) ),
	'icon_early_empty'   => ( '' === $icon_early ),
	'icon_nonvac_ok'     => ( false !== strpos( $icon_nonvac, '<i class="ti ti-heart"' ) && false === strpos( $icon_nonvac, 'ht-icon-spin' ) && false === strpos( $icon_nonvac, 'font-size' ) ),
	'table_early_empty'  => ( '' === $table_early ),
	'table_nonvac_ok'    => ( false !== strpos( $table_nonvac, '<table' ) && false !== strpos( $table_nonvac, 'Cell' ) && false === strpos( $table_nonvac, 'data-ht-page' ) && false === strpos( $table_nonvac, 'data-ht-sort' ) && false === strpos( $table_nonvac, 'ht-table-stack' ) && false === strpos( $table_nonvac, 'Array' ) ),
	'render_snip_empty'  => ( '' === $render_snippet_bad ),
	'table_data_ok'      => ( false !== strpos( $table_data_nonvac, '<table' ) && false !== strpos( $table_data_nonvac, 'Item A' ) && false === strpos( $table_data_nonvac, 'data-ht-page' ) && false === strpos( $table_data_nonvac, 'Array' ) ),
	'block_renders_empty' => ( '' === $snippet_block_bad && '' === $table_block_bad ),
	'spd_hints_out'      => $spd_hints_out,
	'errors'             => $errors,
);
echo json_encode( $out );
EOPHP;

	$probe4_res  = $run_t5_child_probe( $probe4_code );
	$probe4_data = $probe4_res['json'];
	t5_eq( $probe4_res['rc'], 0, 'T5-BUG-24 sc_disabled child probe exited 0' );
	t5_ok( is_array( $probe4_data ), 'T5-BUG-24 sc_disabled child probe returned valid JSON' );
	if ( is_array( $probe4_data ) ) {
		t5_eq( isset( $probe4_data['errors'] ) ? $probe4_data['errors'] : array( 'missing' ), array(), 'T5-BUG-24 sc_disabled child probe emitted 0 PHP warnings/notices/TypeErrors' );
		t5_eq( ! empty( $probe4_data['raw_removed'] ), true, 'T5-BUG-24: horsetools_sc_disabled init loop removes valid scalar ht-raw despite array sibling' );
		t5_eq( ! empty( $probe4_data['alert_present'] ), true, 'T5-BUG-24: horsetools_sc_disabled init loop leaves unrelated ht-alert registered' );
		t5_eq( ! empty( $probe4_data['sib_fns_exist'] ), true, 'T5-BUG-24: sibling shortcode & speed hint functions defined' );
		t5_eq( ! empty( $probe4_data['sc_sib_clean'] ), true, 'T5-BUG-24: sibling shortcodes (ht-icon, gget, ht-table) handle array attrs/content without Array leakage' );
		t5_eq( ! empty( $probe4_data['icon_early_empty'] ), true, 'T5-BUG-24: horsetools_icon_shortcode early-returns empty string on array name' );
		t5_eq( ! empty( $probe4_data['icon_nonvac_ok'] ), true, 'T5-BUG-24: horsetools_icon_shortcode with valid name=heart ignores array spin/class/size/color/label' );
		t5_eq( ! empty( $probe4_data['table_early_empty'] ), true, 'T5-BUG-24: horsetools_table_shortcode early-returns empty string on array content' );
		t5_eq( ! empty( $probe4_data['table_nonvac_ok'] ), true, 'T5-BUG-24: horsetools_table_shortcode with valid table content ignores array sort/search/page/index/colfilter/tools/freeze/theme/hcolor/stack/striped/compact' );
		t5_eq( ! empty( $probe4_data['render_snip_empty'] ), true, 'T5-BUG-24: horsetools_render_snippet(array, array) returns empty string cleanly' );
		t5_eq( ! empty( $probe4_data['table_data_ok'] ), true, 'T5-BUG-24: horsetools_table_render_data handles nested array cells and array opts without Array leakage or data-ht-page' );
		t5_eq( ! empty( $probe4_data['block_renders_empty'] ), true, 'T5-BUG-24: snippet/table block render callbacks handle array attrs cleanly' );
		t5_eq( isset( $probe4_data['spd_hints_out'] ) ? $probe4_data['spd_hints_out'] : null, '', 'Sweep inc/speed.php: horsetools_preconnect_hints & horsetools_preload_assets ignore runtime array options' );
	}

	// T5-BUG-21: main/section/sp-clean4.php + horsetools_speed_page() with array cron-revisions.
	$prev_clean_b21 = get_option( 'horsetools_clean_settings', array() );
	update_option( 'horsetools_clean_settings', array( 'cron-revisions' => array( 'bad' ) ) );
	if ( function_exists( 'horsetools_opt_flush' ) ) {
		horsetools_opt_flush( 'clean' );
	}
	ob_start();
	horsetools_speed_page();
	$speed_b21_html = (string) ob_get_clean();
	t5_ok( false !== strpos( $speed_b21_html, 'horsetools_clean_settings[cron-revisions]' ), 'T5-BUG-21: horsetools_speed_page() renders sp-clean4.php cron-revisions select' );
	t5_ok( false === strpos( $speed_b21_html, 'Array' ), 'T5-BUG-21: sp-clean4.php does not leak Array on array cron-revisions' );
	update_option( 'horsetools_clean_settings', $prev_clean_b21 );
	if ( function_exists( 'horsetools_opt_flush' ) ) {
		horsetools_opt_flush( 'clean' );
	}

	// T5-BUG-22: inc/faq-schema.php horsetools_faq_keys() & horsetools_faq_cats() with array options.
	$prev_faq_opts = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$GLOBALS['horsetools_options']['faq-keys'] = array( 'bad' );
	$GLOBALS['horsetools_options']['faq-cats'] = array( 'bad' );
	update_option( 'horsetools_settings', $GLOBALS['horsetools_options'] );
	if ( function_exists( 'horsetools_opt_flush' ) ) {
		horsetools_opt_flush( 'main' );
	}
	$faq_keys_out = horsetools_faq_keys();
	$faq_cats_out = horsetools_faq_cats();
	t5_ok( is_string( $faq_keys_out ) && false !== strpos( $faq_keys_out, 'faqs?' ), 'T5-BUG-22: horsetools_faq_keys() falls back to default FAQ regex on array faq-keys' );
	t5_eq( $faq_cats_out, array(), 'T5-BUG-22: horsetools_faq_cats() returns empty array on array faq-cats' );
	$GLOBALS['horsetools_options'] = $prev_faq_opts;
	update_option( 'horsetools_settings', $prev_faq_opts );
	if ( function_exists( 'horsetools_opt_flush' ) ) {
		horsetools_opt_flush( 'main' );
	}

	// T5-BUG-23: inc/2fa.php horsetools_2fa_getchat with {"ok":true} missing 'result'.
	$prev_b23_routes = isset( $GLOBALS['ht_e2e_state']['http_routes'] ) ? $GLOBALS['ht_e2e_state']['http_routes'] : array();
	$prev_b23_opts   = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$prev_b23_pair   = get_transient( 'horsetools_2fa_pair_1' );
	set_transient( 'horsetools_2fa_pair_1', 'HT-B23TST', 600 );
	$GLOBALS['horsetools_options']['woo-tele11'] = 'valid_b23_tok';
	array_unshift(
		$GLOBALS['ht_e2e_state']['http_routes'],
		array(
			'https://api.telegram.org/bot',
			function ( $url ) {
				return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' );
			},
		)
	);
	$r_b23 = ht_e2e_call_ajax(
		'horsetools_2fa_getchat',
		array( 'nonce' => wp_create_nonce( 'horsetools_2fa_getchat' ) )
	);
	t5_eq( $r_b23['exit_type'], 'json', 'T5-BUG-23: horsetools_2fa_getchat missing result returns JSON' );
	t5_eq( $r_b23['success'], false, 'T5-BUG-23: horsetools_2fa_getchat missing result returns success=false cleanly' );
	t5_ok(
		is_array( $r_b23['data'] ) && isset( $r_b23['data']['msg'] ) && false !== strpos( (string) $r_b23['data']['msg'], 'HT-B23TST' ),
		'T5-BUG-23: horsetools_2fa_getchat missing result reports unmatched pairing code message'
	);
	$GLOBALS['ht_e2e_state']['http_routes'] = $prev_b23_routes;
	$GLOBALS['horsetools_options']          = $prev_b23_opts;
	if ( false === $prev_b23_pair ) {
		delete_transient( 'horsetools_2fa_pair_1' );
	} else {
		set_transient( 'horsetools_2fa_pair_1', $prev_b23_pair, 600 );
	}

	// T5-BUG-24: horsetools_if_shortcode(), horsetools_render_snippet(), and sibling shortcode array attributes.
	$if_arr_out = horsetools_if_shortcode(
		array(
			'device' => array( 'desktop' ),
			'login'  => array( 'in' ),
			'role'   => array( 'administrator' ),
			'admin'  => array( 'hide' ),
			'from'   => array( '2026-01-01' ),
			'to'     => array( '2026-12-31' ),
		),
		'YES[ht-else]NO'
	);
	t5_eq( $if_arr_out, 'YES', 'T5-BUG-24: horsetools_if_shortcode handles array attributes safely without TypeError' );
	$if_arr_content = horsetools_if_shortcode( array(), array( 'bad_content' ) );
	t5_eq( $if_arr_content, '', 'T5-BUG-24: horsetools_if_shortcode handles array content safely' );

	horsetools_snip_write( 't5_b24_snip', array( 'slug' => 't5_b24_snip', 'title' => 'T5 B24', 'content' => 'Val={{foo}}', 'on' => 1 ) );
	$snip_arr_out = horsetools_render_snippet( 't5_b24_snip', array( 'foo' => array( 'bar' ) ) );
	t5_eq( $snip_arr_out, 'Val=', 'T5-BUG-24: horsetools_render_snippet coerces array placeholder attr to empty string' );
	horsetools_snip_remove( 't5_b24_snip' );

	// Swept always-defined modules: horsetools, watch-heartbeat, php-snippet, clean, admin.
	$prev_sw_opts = isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : array();
	$GLOBALS['horsetools_options'] = array_merge(
		is_array( $prev_sw_opts ) ? $prev_sw_opts : array(),
		array(
			'horsetools1'   => '1',
			'horsetools11'  => array( '1' ),
			'horsetools6'   => array( 'Bad Menu Name' ),
			'watch-hb-days' => array( '14' ),
			'woo-tele11'    => array( 'tok' ),
		)
	);
	if ( function_exists( 'horsetools_pre_user_hiquery' ) ) {
		$dummy_uq = new class() {
			public $query_vars = array();
			public function set( $k, $v ) { $this->query_vars[ $k ] = $v; }
		};
		horsetools_pre_user_hiquery( $dummy_uq );
		t5_eq( isset( $dummy_uq->query_vars['exclude'] ), false, 'Sweep inc/horsetools.php: array horsetools11 does not exclude user ID 1' );
	}
	if ( function_exists( 'horsetools_hb_interval' ) ) {
		t5_eq( horsetools_hb_interval(), 7 * DAY_IN_SECONDS, 'Sweep inc/watch-heartbeat.php: array watch-hb-days falls back to 7 days' );
	}
	if ( function_exists( 'horsetools_php_alert' ) ) {
		horsetools_php_alert( 'fatal', 'test' );
		t5_ok( true, 'Sweep inc/php-snippet.php: horsetools_php_alert handles array woo-tele11 without TypeError' );
	}
	if ( function_exists( 'horsetools_clean_cron_sync' ) ) {
		$prev_clean_opt = get_option( 'horsetools_clean_settings', array() );
		update_option( 'horsetools_clean_settings', array( 'cron-revisions' => array( 'daily' ) ) );
		horsetools_clean_cron_sync();
		t5_ok( true, 'Sweep inc/clean.php: horsetools_clean_cron_sync handles array cron frequency cleanly' );
		update_option( 'horsetools_clean_settings', $prev_clean_opt );
	}
	if ( function_exists( 'horsetools_tool_add_options_link' ) ) {
		horsetools_tool_add_options_link();
		t5_ok( true, 'Sweep main/admin.php: horsetools_tool_add_options_link handles array horsetools6 without TypeError' );
	}
	$GLOBALS['horsetools_options'] = $prev_sw_opts;

	// Also render legacy standalone pages (ads, toc, gindex, redirects, code, shortcode, search, notify, font, clean, debug, export, extend, about) with array-contaminated globals.
	$legacy_pages = array(
		'/main/ads.php'       => 'horsetools_ads_options_page',
		'/main/toc.php'       => 'horsetools_toc_options_page',
		'/main/gindex.php'    => 'horsetools_gindex_options_page',
		'/main/redirects.php' => 'horsetools_redirects_options_page',
		'/main/code.php'      => 'horsetools_code_options_page',
		'/main/shortcode.php' => 'horsetools_shortcode_options_page',
		'/main/search.php'    => 'horsetools_search_options_page',
		'/main/notify.php'    => 'horsetools_notify_options_page',
		'/main/font.php'      => 'horsetools_font_options_page',
		'/main/clean.php'     => 'horsetools_clean_options_page',
		'/main/debug.php'     => 'horsetools_debug_options_page',
		'/main/export.php'    => 'horsetools_export_options_page',
		'/main/extend.php'    => 'horsetools_extend_options_page',
		'/main/about.php'     => 'horsetools_about_options_page',
	);
	foreach ( $legacy_pages as $lrel => $lfn ) {
		$lout = $render_template( HORSETOOLS_REPO_ROOT . $lrel, $lfn );
		if ( preg_match( '/(?<!\.)\bArray\b(?!\.)/', $lout ) ) {
			$tpl_array_leaks[] = ltrim( $lrel, '/' );
		}
	}
	t5_eq( $tpl_array_leaks, array(), 'T5-BUG-18: all main/page/*.php, main/section/*.php, and legacy main/*.php templates render without Array leakage' );

	// T5-BUG-26: inc/shortcode.php horsetools_tables_page() / horsetools_table_render_data() & main/section/seo-301.php + main/redirects.php non-scalar guards.
	$prev_b26_tables = get_option( 'horsetools_tables', null );
	$prev_b26_slugs  = get_option( 'horsetools_slug_redirects', null );
	update_option(
		'horsetools_tables',
		array(
			1 => array(
				'name'  => 'Bad Sheet Table',
				'data'  => array( array( 'Col A', 'Col B' ), array( '1', '2' ) ),
				'opts'  => array(),
				'sheet' => array( 'bad' ),
				'sync'  => 'off',
				'css'   => '',
			),
			2 => array(
				'name'  => 'Valid Sheet Table',
				'data'  => array( array( 'Col A' ), array( '1' ) ),
				'opts'  => array(),
				'sheet' => 'https://example.test/sheet.csv',
				'sync'  => 'off',
				'css'   => '',
			),
		)
	);
	$tables_b26_html = $render_template( HORSETOOLS_REPO_ROOT . '/inc/shortcode.php', 'horsetools_tables_page' );
	t5_ok( false !== strpos( $tables_b26_html, 'Bad Sheet Table' ), 'T5-BUG-26: horsetools_tables_page() renders tables' );
	t5_ok( false !== strpos( $tables_b26_html, 'title="https://example.test/sheet.csv"' ), 'T5-BUG-26: horsetools_tables_page() preserves valid scalar sheet Sync button title' );
	t5_ok( false === strpos( $tables_b26_html, 'title="Array"' ) && ! preg_match( '/(?<!\.)\bArray\b(?!\.)/', $tables_b26_html ), 'T5-BUG-26: horsetools_tables_page() does not leak Array on non-scalar sheet' );

	$table_data_b26 = horsetools_table_render_data(
		array(
			array( array( 'bad_head' ), 'Col2' ),
			array( 'Val1', 'Val2' ),
		),
		array( 'header' => true )
	);
	t5_ok( false !== strpos( $table_data_b26, 'data-label=""' ) && false === strpos( $table_data_b26, 'data-label="Array"' ), 'T5-BUG-26 sibling: horsetools_table_render_data() guards non-scalar header label in data-label' );

	update_option(
		'horsetools_slug_redirects',
		array(
			'k1'        => array(
				'from' => array( 'bad_from' ),
				'to'   => array( 'bad_to' ),
				't'    => 1700000001,
			),
			'k_non_arr' => 'not_an_array',
			'k_valid'   => array(
				'from' => '/legacy-url',
				'to'   => '/modern-url',
				't'    => 1700000002,
			),
		)
	);
	$seo301_b26_html = $render_template( HORSETOOLS_REPO_ROOT . '/main/section/seo-301.php' );
	$redir_b26_html  = $render_template( HORSETOOLS_REPO_ROOT . '/main/redirects.php', 'horsetools_redirects_options_page' );
	t5_ok( false !== strpos( $seo301_b26_html, '/legacy-url' ) && false !== strpos( $seo301_b26_html, '/modern-url' ), 'T5-BUG-26: main/section/seo-301.php renders valid scalar autoslug entries' );
	t5_ok( false !== strpos( $redir_b26_html, '/legacy-url' ) && false !== strpos( $redir_b26_html, '/modern-url' ), 'T5-BUG-26: main/redirects.php renders valid scalar autoslug entries' );
	t5_ok( false === strpos( $seo301_b26_html, '>Array<' ) && ! preg_match( '/(?<!\.)\bArray\b(?!\.)/', $seo301_b26_html ), 'T5-BUG-26: main/section/seo-301.php does not leak Array on non-scalar autoslug fields' );
	t5_ok( false === strpos( $redir_b26_html, '>Array<' ) && ! preg_match( '/(?<!\.)\bArray\b(?!\.)/', $redir_b26_html ), 'T5-BUG-26: main/redirects.php does not leak Array on non-scalar autoslug fields' );

	if ( null === $prev_b26_tables ) {
		delete_option( 'horsetools_tables' );
	} else {
		update_option( 'horsetools_tables', $prev_b26_tables );
	}
	if ( null === $prev_b26_slugs ) {
		delete_option( 'horsetools_slug_redirects' );
	} else {
		update_option( 'horsetools_slug_redirects', $prev_b26_slugs );
	}

	foreach ( $tpl_globals_map as $gn ) {
		if ( null === $saved_tpl_globals[ $gn ] ) {
			unset( $GLOBALS[ $gn ] );
		} else {
			$GLOBALS[ $gn ] = $saved_tpl_globals[ $gn ];
		}
	}
	$GLOBALS['horsetools_options']           = $prev_g_main;
	$GLOBALS['horsetools_ads_options']       = $prev_g_ads;
	$GLOBALS['horsetools_code_options']      = $prev_g_code;
	$GLOBALS['horsetools_redirects_options'] = $prev_g_red;
	$GLOBALS['horsetools_toc_options']       = $prev_g_toc;
} finally {
	restore_error_handler();
}

t5_eq( $captured_errors, array(), 'Zero PHP warnings/notices/TypeErrors during array-input fuzzing' );

/* =========================================================================
 * 5. T5-COMPAT-MIGRATION
 * ========================================================================= */
echo "\n[5] T5-COMPAT-MIGRATION\n";

delete_option( 'horsetools_clean_settings' );
delete_option( 'horsetools_font_settings' );
delete_option( 'horsetools_toc_settings' );

update_option(
	'foxtool_clean_settings',
	array(
		'cron-rev'     => 'daily',
		'cron-invalid' => 'hourly',
	)
);
update_option(
	'foxtool_font_settings',
	json_encode(
		array(
			'font1' => '1',
			'font2' => 'RobotoCustom',
		)
	)
);
update_option(
	'foxtool_toc_settings',
	array(
		'toc1'        => '1',
		'main-icosvg' => $clean_svg_src,
	)
);

horsetools_migrate_legacy_options();

$mig_clean = get_option( 'horsetools_clean_settings', false );
t5_ok( is_array( $mig_clean ) && isset( $mig_clean['cron-rev'] ) && 'daily' === $mig_clean['cron-rev'], 'foxtool_clean_settings migrated to horsetools_clean_settings' );
t5_eq( isset( $mig_clean['cron-invalid'] ) ? $mig_clean['cron-invalid'] : null, 'off', 'horsetools_sanitize_clean enforced on migrated clean_settings' );

$mig_font = get_option( 'horsetools_font_settings', false );
t5_ok( is_array( $mig_font ) && isset( $mig_font['font2'] ) && 'RobotoCustom' === $mig_font['font2'], 'JSON-string foxtool_font_settings decoded and migrated' );

$mig_toc_clean = get_option( 'horsetools_toc_settings', false );
$mig_svg       = is_array( $mig_toc_clean ) && isset( $mig_toc_clean['main-icosvg'] ) ? $mig_toc_clean['main-icosvg'] : '';
t5_ok( false !== strpos( $mig_svg, '<svg' ) && false !== strpos( $mig_svg, '<path' ), 'Clean SVG in foxtool_toc_settings survives horsetools_migrate_legacy_options()' );

delete_option( 'horsetools_toc_settings' );
update_option(
	'foxtool_toc_settings',
	array(
		'toc1'        => '1',
		'main-icosvg' => $xss_svg_src,
	)
);
horsetools_migrate_legacy_options();
$mig_toc_xss = get_option( 'horsetools_toc_settings', false );
$mig_x_svg   = is_array( $mig_toc_xss ) && isset( $mig_toc_xss['main-icosvg'] ) ? $mig_toc_xss['main-icosvg'] : '';
t5_ok( false === stripos( $mig_x_svg, '<script' ) && false === stripos( $mig_x_svg, 'onload' ) && false !== strpos( $mig_x_svg, '<path' ), 'XSS SVG in foxtool_toc_settings stripped cleanly during migration' );

/* =========================================================================
 * 6. T5-COMPAT-MODAL-UNINSTALL-SCOPE
 * ========================================================================= */
echo "\n[6] T5-COMPAT-MODAL-UNINSTALL-SCOPE\n";

t5_ok( isset( $GLOBALS['horsetools_extend_options']['toc'] ) && '1' === $GLOBALS['horsetools_extend_options']['toc'], 'ht_e2e_boot_plugin() populates $GLOBALS[horsetools_extend_options]' );
t5_ok( isset( $GLOBALS['horsetools_toc_options']['toc1'] ) && '1' === $GLOBALS['horsetools_toc_options']['toc1'], 'ht_e2e_boot_plugin() populates $GLOBALS[horsetools_toc_options]' );
t5_ok( isset( $GLOBALS['horsetools_clean_options']['cron-rev'] ) && 'weekly' === $GLOBALS['horsetools_clean_options']['cron-rev'], 'ht_e2e_boot_plugin() populates $GLOBALS[horsetools_clean_options]' );
t5_ok( isset( $GLOBALS['horsetools_font_options']['font1'] ) && '1' === $GLOBALS['horsetools_font_options']['font1'], 'ht_e2e_boot_plugin() populates $GLOBALS[horsetools_font_options]' );
t5_ok( function_exists( 'horsetools_toc_clean_svg' ), 'inc/toc.php loaded via function-scoped ht_e2e_boot_plugin()' );
t5_ok( false !== has_action( 'wp_ajax_horsetools_snip_usage', 'horsetools_snip_usage_ajax' ), 'main/shortcode.php AJAX hooks registered via ht_e2e_boot_plugin()' );

$all_option_names = horsetools_option_names();
t5_eq( count( $all_option_names ), 14, 'horsetools_option_names() returns 14 option groups' );
foreach ( $all_option_names as $opt_name ) {
	update_option( $opt_name, array( 'test' => '1' ) );
}
if ( ! function_exists( 'delete_site_transient' ) ) {
	function delete_site_transient( $transient ) {
		unset( $GLOBALS['ht_e2e_state']['site_transients'][ $transient ] );
		return true;
	}
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}
include HORSETOOLS_REPO_ROOT . '/uninstall.php';
$remaining_opts = array();
foreach ( $all_option_names as $opt_name ) {
	if ( false !== get_option( $opt_name, false ) ) {
		$remaining_opts[] = $opt_name;
	}
}
t5_eq( $remaining_opts, array(), 'uninstall.php deletes 100% of horsetools_option_names()' );

update_option(
	'horsetools_settings',
	array(
		'keep_flag' => '1',
		'tab1_cb'   => '1',
		'tab1_txt'  => 'old',
	)
);
$merged = horsetools_scope_merge(
	array( 'tab1_txt' => 'new' ),
	'horsetools_settings',
	array( 'tab1_cb', 'tab1_txt' )
);
t5_eq(
	$merged,
	array(
		'keep_flag' => '1',
		'tab1_txt'  => 'new',
	),
	'horsetools_scope_merge() clears omitted scoped keys and retains out-of-scope keys'
);

$GLOBALS['ht_e2e_state']['post_types'] = array(
	'book' => (object) array(
		'name'   => 'book',
		'public' => true,
	),
);
$pt_notices = array();
set_error_handler(
	function ( $severity, $message, $file, $line ) use ( &$pt_notices ) {
		$pt_notices[] = basename( $file ) . ':' . $line . ' [' . $severity . '] ' . $message;
		return true;
	}
);
$pt_renders = array(
	'main/toc.php'                => $render_template( HORSETOOLS_REPO_ROOT . '/main/toc.php', 'horsetools_toc_options_page' ),
	'main/section/seo-index2.php' => $render_template( HORSETOOLS_REPO_ROOT . '/main/section/seo-index2.php' ),
	'main/page/6post.php'         => $render_template( HORSETOOLS_REPO_ROOT . '/main/page/6post.php' ),
	'main/section/ap-search1.php' => $render_template( HORSETOOLS_REPO_ROOT . '/main/section/ap-search1.php' ),
	'main/section/cu-ads2.php'    => $render_template( HORSETOOLS_REPO_ROOT . '/main/section/cu-ads2.php' ),
	'main/ads.php'                => $render_template( HORSETOOLS_REPO_ROOT . '/main/ads.php', 'horsetools_ads_options_page' ),
	'main/gindex.php'             => $render_template( HORSETOOLS_REPO_ROOT . '/main/gindex.php', 'horsetools_gindex_options_page' ),
	'main/search.php'             => $render_template( HORSETOOLS_REPO_ROOT . '/main/search.php', 'horsetools_search_options_page' ),
);
$book_label = function_exists( 'horsetools_post_type_name' ) ? horsetools_post_type_name( 'book' ) : null;
restore_error_handler();
t5_eq( $pt_notices, array(), 'All 8 post_type loop templates + horsetools_post_type_name() render with minimal post_types (missing ->labels) with 0 PHP notices' );
foreach ( $pt_renders as $tpl_name => $tpl_html ) {
	t5_ok( false !== strpos( $tpl_html, 'book' ), "$tpl_name falls back to post_type->name label cleanly" );
}
t5_eq( $book_label, 'book', 'horsetools_post_type_name(book) falls back cleanly to book' );

/* =========================================================================
 * 7. T5-SEC-SSRF-UNFILTERED-CSV
 * ========================================================================= */
echo "\n[7] T5-SEC-SSRF-UNFILTERED-CSV\n";

$blocked_ips = array(
	'127.0.0.1',
	'0.0.0.0',
	'::1',
	'::ffff:127.0.0.1',
	'::ffff:7f00:1',
	'169.254.169.254',
	'10.0.0.1',
	'172.16.0.1',
	'192.168.1.1',
	'100.64.0.1',
);
foreach ( $blocked_ips as $ip ) {
	t5_eq( horsetools_ip_is_blocked( $ip ), true, "horsetools_ip_is_blocked blocks $ip" );
}
t5_eq( horsetools_ip_is_blocked( '8.8.8.8' ), false, 'horsetools_ip_is_blocked allows public IP 8.8.8.8' );

$ssrf_urls = array(
	'http://0.0.0.0/',
	'http://[::ffff:127.0.0.1]/',
	'http://2130706433/',
	'http://0177.0.0.1/',
	'http://127.1/',
	'http://localhost/',
);
foreach ( $ssrf_urls as $u ) {
	$res = horsetools_safe_fetch( $u );
	t5_ok( is_wp_error( $res ), "horsetools_safe_fetch blocks SSRF URL $u" );
}

wp_set_current_user( 3 ); // administrator with unfiltered_html = false
$ads_clean    = horsetools_sanitize_ads( array( 'ads-sense11' => '<script>alert(1)</script><p>Ad</p>' ) );
$notify_clean = horsetools_sanitize_notify( array( 'notify-notis11' => '<script>alert(1)</script><p>Notice</p>' ) );
$code_clean   = horsetools_sanitize_code( array( 'code2' => '<script>alert(1)</script><meta name="x" content="1">' ) );

t5_ok( false === stripos( $ads_clean['ads-sense11'], '<script' ), 'horsetools_sanitize_ads strips <script> when unfiltered_html=false' );
t5_ok( false === stripos( $notify_clean['notify-notis11'], '<script' ), 'horsetools_sanitize_notify strips <script> when unfiltered_html=false' );
t5_ok( false === stripos( $code_clean['code2'], '<script' ), 'horsetools_sanitize_code strips <script> when unfiltered_html=false' );

$node_bin = getenv( 'HORSETOOLS_NODE_BIN' ) ? getenv( 'HORSETOOLS_NODE_BIN' ) : 'node';
$table_fx = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/link/ht-table-fx.js' );
$js_probe = "const fs = require('node:fs');"
	. "const src = fs.readFileSync(" . json_encode( $table_fx ) . ", 'utf8');"
	. "const m = src.match(/function csvCell\\s*\\([^)]*\\)\\s*\\{[\\s\\S]*?\\r?\\n\\t\\t\\}/);"
	. "if (!m) { console.error('csvCell not found'); process.exit(2); }"
	. "const csvCell = new Function('c', m[0] + '; return csvCell(c);');"
	. "const cases = ['=SUM(A1:A2)', '+1+1', '-2+3', '@SUM(1)', '\\tcmd', '\\rcmd', '  =1+1', 'normal'];"
	. "const out = cases.map(c => ({ in: c, out: csvCell(c) }));"
	. "console.log(JSON.stringify(out));";

$tmp_js = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/t5-csv-check.cjs';
file_put_contents( $tmp_js, $js_probe );
$quote_arg = function ( $s ) {
	if ( DIRECTORY_SEPARATOR === '\\' ) {
		return '"' . str_replace( '"', '\"', $s ) . '"';
	}
	return escapeshellarg( $s );
};
$cmd  = $quote_arg( $node_bin ) . ' ' . $quote_arg( $tmp_js );
$opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
$proc = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
t5_ok( is_resource( $proc ), 'Node spawned for ht-table-fx.js csvCell verification' );
if ( is_resource( $proc ) ) {
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $proc );
	t5_eq( $exit_code, 0, 'Node csvCell check exited 0' . ( '' !== trim( $stderr ) ? " ($stderr)" : '' ) );
	$decoded = json_decode( trim( $stdout ), true );
	t5_ok( is_array( $decoded ) && 8 === count( $decoded ), 'Node returned 8 csvCell outputs' );
	if ( is_array( $decoded ) ) {
		foreach ( $decoded as $row ) {
			if ( 'normal' === $row['in'] ) {
				t5_eq( $row['out'], '"normal"', 'csvCell leaves normal cell unprefixed' );
			} else {
				t5_ok( 0 === strpos( $row['out'], '"\'' ), 'csvCell neutralizes formula prefix for ' . json_encode( $row['in'] ) . ' -> ' . $row['out'] );
			}
		}
	}
}

/* =========================================================================
 * 8. T5-BUG-12-WINDOWS-DEBUG-LOG
 * ========================================================================= */
echo "\n[8] T5-BUG-12-WINDOWS-DEBUG-LOG\n";

$dbg_probe_script = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/t5-bug12-debug-probe.php';
$dbg_probe_code   = <<<'PHP'
<?php
$mode = isset( $argv[1] ) ? $argv[1] : 'win';
$base = isset( $argv[2] ) ? $argv[2] : '';
if ( '' === $base ) {
	fwrite( STDERR, "Missing base path\n" );
	exit( 2 );
}
$sep        = ( 'win' === $mode ) ? '\\' : '/';
$norm_base  = rtrim( str_replace( '\\', '/', $base ), '/' );
$site_root  = ( 'win' === $mode ) ? str_replace( '/', '\\', $norm_base ) : $norm_base;
$wp_content = $site_root . $sep . 'wp-content';
@mkdir( $norm_base . '/wp-content', 0777, true );

$cfg_path = $norm_base . '/wp-config.php';
file_put_contents(
	$cfg_path,
	"<?php\n"
	. "define( 'DB_NAME', 't5' );\n"
	. "define( 'WP_DEBUG', false );\n"
	. "define( 'WP_DEBUG_LOG', false );\n"
	. "define( 'WP_DEBUG_DISPLAY', false );\n"
	. "require_once ABSPATH . 'wp-settings.php';\n"
);

define( 'ABSPATH', $site_root . $sep );
define( 'WP_CONTENT_DIR', $wp_content );

$GLOBALS['t5_opts'] = array();
function get_option( $k, $default = false ) { return array_key_exists( $k, $GLOBALS['t5_opts'] ) ? $GLOBALS['t5_opts'][ $k ] : $default; }
function update_option( $k, $v, $a = null ) { $GLOBALS['t5_opts'][ $k ] = $v; return true; }
function add_action( $h, $f, $p = 10, $a = 1 ) {}
function is_admin() { return true; }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function current_user_can( $c ) { return true; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function __( $s, $d = '' ) { return $s; }
function esc_html( $s ) { return (string) $s; }

$repo = getenv( 'HT_REPO_ROOT' );
require_once $repo . '/inc/server.php';
require_once $repo . '/inc/debug.php';

$horsetools_debug_options = array( 'debug1' => '1', 'debug2' => '1', 'debug3' => '1' );
$dir                      = horsetools_debug_log_dir();
horsetools_apply_debug_constants();
$cfg_after = (string) file_get_contents( $cfg_path );
$applied   = get_option( 'horsetools_debug_applied', array() );

// Also verify horsetools_debug_log_guard_keep() handles Windows backslash input when stripped.
$log_file = horsetools_debug_log_path();
file_put_contents( $log_file, "stripped guard\n" );
$guard_arg = ( 'win' === $mode ) ? str_replace( '/', '\\', $log_file ) : $log_file;
horsetools_debug_log_guard_keep( $guard_arg );
$guard_head = substr( (string) file_get_contents( $log_file ), 0, 5 );

echo json_encode(
	array(
		'dir'        => $dir,
		'log_file'   => $log_file,
		'cfg'        => $cfg_after,
		'applied'    => $applied,
		'guard_head' => $guard_head,
	)
);
PHP;
file_put_contents( $dbg_probe_script, $dbg_probe_code );

$quote_php_arg = function ( $s ) {
	if ( DIRECTORY_SEPARATOR === '\\' ) {
		return '"' . str_replace( '"', '\"', $s ) . '"';
	}
	return escapeshellarg( $s );
};
$proc_env = array_merge( $_ENV, array( 'HT_REPO_ROOT' => HORSETOOLS_REPO_ROOT ) );

foreach ( array( 'win', 'posix' ) as $dbg_mode ) {
	$dbg_base = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/t5-dbg-' . $dbg_mode;
	@mkdir( $dbg_base, 0777, true );
	$cmd_dbg  = $quote_php_arg( PHP_BINARY ) . ' ' . $quote_php_arg( $dbg_probe_script ) . ' ' . $dbg_mode . ' ' . $quote_php_arg( $dbg_base );
	$opts_dbg = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
	$proc_dbg = proc_open( $cmd_dbg, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes_dbg, HORSETOOLS_REPO_ROOT, $proc_env, $opts_dbg );
	t5_ok( is_resource( $proc_dbg ), "T5-BUG-12: spawned $dbg_mode WP_CONTENT_DIR child probe" );
	if ( is_resource( $proc_dbg ) ) {
		fclose( $pipes_dbg[0] );
		$dbg_out  = stream_get_contents( $pipes_dbg[1] );
		$dbg_err  = stream_get_contents( $pipes_dbg[2] );
		fclose( $pipes_dbg[1] );
		fclose( $pipes_dbg[2] );
		$dbg_exit = proc_close( $proc_dbg );
		t5_eq( $dbg_exit, 0, "T5-BUG-12 ($dbg_mode): child probe exited 0" . ( '' !== trim( $dbg_err ) ? " ($dbg_err)" : '' ) );
		$dbg_res  = json_decode( trim( $dbg_out ), true );
		t5_ok( is_array( $dbg_res ), "T5-BUG-12 ($dbg_mode): returned valid JSON" );
		if ( is_array( $dbg_res ) ) {
			t5_ok( false === strpos( $dbg_res['dir'], '\\' ), "T5-BUG-12 ($dbg_mode): horsetools_debug_log_dir() normalizes backslashes to forward slashes" );
			t5_ok( false === strpos( $dbg_res['cfg'], "define( 'WP_DEBUG_LOG', false );" ), "T5-BUG-12 ($dbg_mode): wp-config.php WP_DEBUG_LOG is not left as false" );
			$expected_define = "define( 'WP_DEBUG_LOG', " . var_export( $dbg_res['log_file'], true ) . " );";
			t5_ok( false !== strpos( $dbg_res['cfg'], $expected_define ), "T5-BUG-12 ($dbg_mode): wp-config.php contains normalized .log.php WP_DEBUG_LOG path" );
			t5_ok( (bool) preg_match( "/define\(\s*'WP_DEBUG_LOG',\s*'[^']+horsetools-logs\/debug-[a-f0-9]{16}\.log\.php'\s*\);/", $dbg_res['cfg'] ), "T5-BUG-12 ($dbg_mode): WP_DEBUG_LOG matches protected .log.php format" );
			t5_eq( isset( $dbg_res['applied']['WP_DEBUG_LOG'] ) ? $dbg_res['applied']['WP_DEBUG_LOG'] : null, var_export( $dbg_res['log_file'], true ), "T5-BUG-12 ($dbg_mode): horsetools_debug_applied records applied WP_DEBUG_LOG" );
			t5_eq( $dbg_res['guard_head'], '<' . '?php', "T5-BUG-12 ($dbg_mode): horsetools_debug_log_guard_keep() restores guard for $dbg_mode path" );
		}
	}
}

/* =========================================================================
 * 9. T5-BUG-25: FRESH-INSTALL ADMIN AJAX & ADMIN_INIT ROUTING
 * ========================================================================= */
echo "\n[9] T5-BUG-25-AJAX-ROUTING\n";

$b25_probe_code = <<<'EOPHP'
<?php
$root = getcwd();
require $root . '/tools/e2e/lib/wp-shim.php';
$mode   = isset( $argv[1] ) ? $argv[1] : '';
$action = isset( $argv[2] ) ? $argv[2] : '';

$errors = array();
set_error_handler( function( $sev, $msg, $file, $line ) use ( &$errors ) {
	if ( 0 === error_reporting() ) {
		return true;
	}
	if ( false !== strpos( $msg, 'Cannot modify header information' ) ) {
		return true;
	}
	$errors[] = basename( $file ) . ':' . $line . ' [' . $sev . '] ' . $msg;
	return true;
} );

ht_e2e_reset_wp( array(
	'context'         => array(
		'is_admin'   => true,
		'doing_ajax' => ( 'ajax' === $mode || 'mail_no_gsmtp' === $mode ),
	),
	'current_user_id' => 1,
	'options'         => array(
		'horsetools_settings'        => ( 'mail_no_gsmtp' === $mode ) ? array( 'mail' => '1' ) : array(),
		'horsetools_extend_settings' => array(),
	),
) );

if ( 'ajax' === $mode || 'mail_no_gsmtp' === $mode ) {
	$_REQUEST['action'] = $action;
} elseif ( 'track_recheck' === $mode ) {
	$_GET['horsetools-track-recheck'] = '1';
}

ht_e2e_boot_plugin( array(
	'reset'      => false,
	'fire_init'  => true,
	'fire_admin' => false,
) );

$out = array( 'errors' => $errors );

if ( 'ajax' === $mode || 'mail_no_gsmtp' === $mode ) {
	$out['has_action'] = ( false !== has_action( 'wp_ajax_' . $action ) );
	ht_e2e_mock_http(
		home_url( '/' ),
		function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => str_repeat( ' ', 600 )
					. '<html><head>'
					. '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter">'
					. '<script src="https://example.test/app.js"></script>'
					. '</head><body>example.org</body></html>',
			);
		}
	);
	ht_e2e_mock_http(
		'https://www.google.com/recaptcha/api/siteverify',
		function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => '{"success":false,"error-codes":["invalid-input-response"]}',
			);
		}
	);

	$post = array();
	$get  = array();
	switch ( $action ) {
		case 'horsetools_track_probe':
			$post = array( '_wpnonce' => wp_create_nonce( 'horsetools_track_probe' ) );
			break;
		case 'horsetools_services_save':
			$post = array(
				'nonce' => wp_create_nonce( 'horsetools_services' ),
				'data'  => wp_json_encode( array( 'on' => 1, 'title' => 'Services', 'items' => array( array( 'title' => 'Call', 'link' => 'tel:123' ) ) ) ),
			);
			break;
		case 'horsetools_speed_scanjs':
			$post = array( 'nonce' => wp_create_nonce( 'horsetools_speed_scanjs' ) );
			break;
		case 'horsetools_lla_reset':
			$post = array( 'nonce' => wp_create_nonce( 'horsetools_lla' ) );
			break;
		case 'horsetools_privacy_scan':
		case 'horsetools_gfonts_localise':
			$post = array( 'nonce' => wp_create_nonce( 'horsetools_privacy' ) );
			break;
		case 'horsetools_cap_check':
			$post = array(
				'nonce'  => wp_create_nonce( 'horsetools_cap_check' ),
				'mode'   => 'V2',
				'site'   => 'site123',
				'secret' => 'sec123',
			);
			break;
		case 'horsetools_send_email_ajax':
			$post = array(
				'nonce' => wp_create_nonce( 'ht-send-email-nonce' ),
				'email' => 'verify@example.test',
			);
			break;
		case 'horsetools_faq_scan':
		case 'horsetools_faq_flush':
			$post = array( 'nonce' => wp_create_nonce( 'horsetools_faq' ) );
			break;
	}
	$res = ht_e2e_call_ajax( $action, $post, $get );
	$out['res'] = $res;
} elseif ( 'track_recheck' === $mode ) {
	$out['has_admin_init'] = ( false !== has_action( 'admin_init', 'horsetools_track_recheck' ) );
	set_transient( 'horsetools_track_detect', array( 'found' => true, 'id' => 'G-TEST123', 'how' => 'page', 'route' => 'gtag' ), 3600 );
	$_GET['horsetools-track-recheck'] = '1';
	$_GET['_wpnonce']                 = wp_create_nonce( 'horsetools_track_recheck' );
	$_REQUEST['_wpnonce']             = $_GET['_wpnonce'];
	$redirected = false;
	try {
		do_action( 'admin_init' );
	} catch ( HtE2ERedirectException $e ) {
		$redirected = true;
	}
	$out['redirected']        = $redirected;
	$out['transient_cleared'] = ( false === get_transient( 'horsetools_track_detect' ) );
}

$out['errors'] = $errors;
echo json_encode( $out );
EOPHP;

$b25_probe_file = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/t5-bug25-probe.php';
file_put_contents( $b25_probe_file, $b25_probe_code );

$run_b25 = function ( $mode, $action = '' ) use ( $b25_probe_file ) {
	$quote_arg = function ( $s ) {
		if ( DIRECTORY_SEPARATOR === '\\' ) {
			return '"' . str_replace( '"', '\"', $s ) . '"';
		}
		return escapeshellarg( $s );
	};
	$cmd  = $quote_arg( PHP_BINARY ) . ' ' . $quote_arg( $b25_probe_file ) . ' ' . $quote_arg( $mode ) . ' ' . $quote_arg( $action );
	$opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
	$proc = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
	if ( ! is_resource( $proc ) ) {
		return null;
	}
	fclose( $pipes[0] );
	$stdout = (string) stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	proc_close( $proc );
	return json_decode( $stdout, true );
};

$b25_ajax_actions = array(
	'horsetools_track_probe'     => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_services_save'   => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_speed_scanjs'    => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_lla_reset'       => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_privacy_scan'    => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_gfonts_localise' => array( 'exit_type' => 'json', 'success' => false ),
	'horsetools_cap_check'       => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_send_email_ajax' => array( 'exit_type' => 'die',  'success' => null ),
	'horsetools_faq_scan'        => array( 'exit_type' => 'json', 'success' => true ),
	'horsetools_faq_flush'       => array( 'exit_type' => 'json', 'success' => true ),
);

foreach ( $b25_ajax_actions as $act => $expect ) {
	$r = $run_b25( 'ajax', $act );
	t5_ok( is_array( $r ), "T5-BUG-25 ($act): fresh-install AJAX probe returned valid JSON" );
	if ( is_array( $r ) ) {
		t5_eq( isset( $r['errors'] ) ? $r['errors'] : array( 'missing' ), array(), "T5-BUG-25 ($act): 0 PHP warnings/notices on fresh install" );
		t5_eq( ! empty( $r['has_action'] ), true, "T5-BUG-25 ($act): wp_ajax_$act registered on fresh install" );
		$res = isset( $r['res'] ) && is_array( $r['res'] ) ? $r['res'] : array();
		t5_eq( isset( $res['exit_type'] ) ? $res['exit_type'] : null, $expect['exit_type'], "T5-BUG-25 ($act): handler exited cleanly via {$expect['exit_type']} (not unhandled 0)" );
		if ( 'json' === $expect['exit_type'] ) {
			t5_eq( isset( $res['success'] ) ? $res['success'] : null, $expect['success'], "T5-BUG-25 ($act): handler returned expected JSON success=" . ( $expect['success'] ? 'true' : 'false' ) );
		} else {
			t5_eq( isset( $res['output'] ) ? $res['output'] : '', 'Email sent successfully', "T5-BUG-25 ($act): mail handler sent test email on fresh install" );
		}
	}
}

$r_mail_nogsmtp = $run_b25( 'mail_no_gsmtp', 'horsetools_send_email_ajax' );
t5_ok( is_array( $r_mail_nogsmtp ), 'T5-BUG-25 (mail=1 without mail-gsmtp1): probe returned valid JSON' );
if ( is_array( $r_mail_nogsmtp ) ) {
	t5_eq( isset( $r_mail_nogsmtp['errors'] ) ? $r_mail_nogsmtp['errors'] : array( 'missing' ), array(), 'T5-BUG-25 (mail=1 without mail-gsmtp1): 0 PHP warnings/notices' );
	t5_eq( ! empty( $r_mail_nogsmtp['has_action'] ), true, 'T5-BUG-25 (mail=1 without mail-gsmtp1): wp_ajax_horsetools_send_email_ajax registered' );
	$res_m = isset( $r_mail_nogsmtp['res'] ) && is_array( $r_mail_nogsmtp['res'] ) ? $r_mail_nogsmtp['res'] : array();
	t5_eq( isset( $res_m['exit_type'] ) ? $res_m['exit_type'] : null, 'die', 'T5-BUG-25 (mail=1 without mail-gsmtp1): handler executed cleanly' );
	t5_eq( isset( $res_m['output'] ) ? $res_m['output'] : '', 'Email sent successfully', 'T5-BUG-25 (mail=1 without mail-gsmtp1): test mail sent without mail-gsmtp1' );
}

$r_recheck = $run_b25( 'track_recheck' );
t5_ok( is_array( $r_recheck ), 'T5-BUG-25 (track_recheck): fresh-install probe returned valid JSON' );
if ( is_array( $r_recheck ) ) {
	t5_eq( isset( $r_recheck['errors'] ) ? $r_recheck['errors'] : array( 'missing' ), array(), 'T5-BUG-25 (track_recheck): 0 PHP warnings/notices' );
	t5_eq( ! empty( $r_recheck['has_admin_init'] ), true, 'T5-BUG-25 (track_recheck): admin_init horsetools_track_recheck registered on fresh install' );
	t5_eq( ! empty( $r_recheck['redirected'] ), true, 'T5-BUG-25 (track_recheck): horsetools_track_recheck redirected cleanly' );
	t5_eq( ! empty( $r_recheck['transient_cleared'] ), true, 'T5-BUG-25 (track_recheck): horsetools_track_recheck cleared cached transient' );
}
@unlink( $b25_probe_file );

echo "\nSummary: $t5_pass passed, $t5_fail failed\n";
exit( $t5_fail > 0 ? 1 : 0 );
