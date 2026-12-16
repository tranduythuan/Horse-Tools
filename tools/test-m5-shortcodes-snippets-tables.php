<?php
/**
 * Milestone 5 Regression & Unit Test Suite:
 * - F13: Shortcodes, Snippets, Guarded PHP & Tables
 *   (inc/shortcode.php, inc/shortcodes-lib.php, inc/snippet-store.php, inc/php-snippet.php,
 *    main/shortcode.php, main/content.php, main/section/ct-sc1..6.php, ct-tables.php,
 *    snippets-screen.php, link/shortcode/htsc.js, horsegget.js, link/ht-table-fx.js)
 *
 * Usage: php tools/test-m5-shortcodes-snippets-tables.php
 */

require_once __DIR__ . '/e2e/lib/wp-shim.php';

$m5_pass = 0;
$m5_fail = 0;

function m5_eq( $got, $want, $what ) {
	global $m5_pass, $m5_fail;
	if ( $got === $want ) {
		$m5_pass++;
		echo "  ok    $what\n";
	} else {
		$m5_fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function m5_ok( $cond, $what ) {
	m5_eq( (bool) $cond, true, $what );
}

function m5_call_ajax_safe( $action, array $post_data ) {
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

function m5_run_node_json( $js_body ) {
	$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
	$script  = $sandbox . '/ht-m5-node-' . str_replace( '.', '', uniqid( '', true ) ) . '.mjs';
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
 * Boot Plugin Once With M5 Shortcode + 2FA Modules Active
 * ========================================================================= */
$GLOBALS['horsetools_options'] = array(
	'scuri'      => 1,
	'scuri-2fa1' => 1,
);
$GLOBALS['horsetools_extend_options'] = array(
	'shortcode' => 1,
);
$GLOBALS['horsetools_shortcode_options'] = array(
	'shortcode-s1'  => 1,
	'shortcode-s11' => 'editor',
	'shortcode-s12' => 'VIP ONLY',
	'shortcode-s2'  => 1,
	'shortcode-s21' => '<p><strong>Signed</strong> [tityear]</p>',
	'shortcode-s3'  => 1,
	'shortcode-s31' => 'VI',
	'shortcode-s4'  => 1,
	'shortcode-s41' => '5',
	'shortcode-s4a' => 1,
	'shortcode-s5'  => 1,
);

$boot_cfg = array(
	'fire_init' => false,
	'context'   => array(
		'is_admin'      => true,
		'is_singular'   => true,
		'in_the_loop'   => true,
		'is_main_query' => true,
		'is_feed'       => false,
		'now'           => gmmktime( 12, 0, 0, 12, 5, 2026 ),
	),
	'options' => array(
		'horsetools_settings'           => $GLOBALS['horsetools_options'],
		'horsetools_extend_settings'    => $GLOBALS['horsetools_extend_options'],
		'horsetools_shortcode_settings' => $GLOBALS['horsetools_shortcode_options'],
	),
);
ht_e2e_reset_wp( $boot_cfg );
$GLOBALS['horsetools_options']           = get_option( 'horsetools_settings', array() );
$GLOBALS['horsetools_extend_options']    = get_option( 'horsetools_extend_settings', array() );
$GLOBALS['horsetools_shortcode_options'] = get_option( 'horsetools_shortcode_settings', array() );
$boot_cfg['reset'] = false;
ht_e2e_boot_plugin( $boot_cfg );

do_action( 'plugins_loaded' );
do_action( 'init' );
do_action( 'admin_menu' );
do_action( 'admin_init' );
if ( isset( $GLOBALS['ht_e2e_state']['post_types'] ) && is_array( $GLOBALS['ht_e2e_state']['post_types'] ) ) {
	foreach ( $GLOBALS['ht_e2e_state']['post_types'] as $pt => $obj ) {
		if ( is_object( $obj ) && ! isset( $obj->labels ) ) {
			$lbl         = isset( $obj->label ) ? $obj->label : ucfirst( (string) $pt );
			$obj->labels = (object) array( 'name' => $lbl, 'singular_name' => $lbl );
		}
	}
}

/* =========================================================================
 * 1. AJAX Capability-Before-Nonce & 403 JSON Contract (All 18 Handlers)
 * ========================================================================= */
echo "\n1. AJAX Security Contract (8 inc/* + 10 main/shortcode.php handlers)\n";

$sub_id = wp_insert_user( array( 'user_login' => 'm5_sub', 'role' => 'subscriber' ) );
$admin_actions = array(
	// 7 admin handlers in inc/*
	'horsetools_tbl_sheet_fetch',
	'horsetools_tbl_sync_now',
	'horsetools_tbl_save',
	'horsetools_tbl_delete',
	'horsetools_tbl_duplicate',
	'horsetools_php_unlock',
	'horsetools_php_lock',
	// 10 handlers in main/shortcode.php (horsetools_snip_guard)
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

wp_set_current_user( $sub_id );
foreach ( $admin_actions as $act ) {
	$r = m5_call_ajax_safe( $act, array( 'nonce' => 'bad', 'php_nonce' => 'bad' ) );
	m5_eq( $r['type'], 'json', "$act subscriber bad-nonce returns JSON (not wp_die)" );
	m5_eq( $r['success'], false, "$act subscriber bad-nonce success=false" );
	m5_eq( $r['status'], 403, "$act subscriber bad-nonce status=403 (cap before nonce)" );
}

// horsetools_snip_pick requires edit_posts -> guest gets 403 JSON, subscriber gets 403 JSON.
wp_set_current_user( 0 );
$r_pick_guest = m5_call_ajax_safe( 'horsetools_snip_pick', array( 'nonce' => 'bad' ) );
m5_eq( $r_pick_guest['type'] . ':' . $r_pick_guest['status'], 'json:403', 'horsetools_snip_pick guest bad-nonce returns 403 JSON' );

wp_set_current_user( $sub_id );
$r_pick_sub = m5_call_ajax_safe( 'horsetools_snip_pick', array( 'nonce' => 'bad' ) );
m5_eq( $r_pick_sub['type'] . ':' . $r_pick_sub['status'], 'json:403', 'horsetools_snip_pick subscriber bad-nonce returns 403 JSON' );

// Admin with forged nonce -> MUST also return 403 JSON across all 18 handlers.
wp_set_current_user( 1 );
foreach ( array_merge( array( 'horsetools_snip_pick' ), $admin_actions ) as $act ) {
	$r = m5_call_ajax_safe( $act, array( 'nonce' => 'forged', 'php_nonce' => 'forged' ) );
	m5_eq( $r['type'] . ':' . ( $r['success'] ? '1' : '0' ) . ':' . $r['status'], 'json:0:403', "$act admin forged-nonce returns 403 JSON" );
}

/* =========================================================================
 * 2. Google Sheets CSV Sync: safe_fetch, 1-hop Redirect, Non-Google Block, fgetcsv
 * ========================================================================= */
echo "\n2. Google Sheets CSV Sync & fgetcsv Compat\n";

$GLOBALS['ht_e2e_state']['http_routes'] = array();
$GLOBALS['ht_e2e_state']['http_log']    = array();

// 2a. Quoted commas, embedded newlines, ragged rows via safe_fetch.
ht_e2e_mock_http(
	'https://docs.google.com/spreadsheets/d/M5CSV1/export?format=csv&gid=0',
	array(
		'response' => array( 'code' => 200 ),
		'body'     => "Item,Note,Price\n\"Widget, Pro\",\"Line 1\nLine 2\",150\nSolo\n",
	)
);
$parsed = horsetools_table_fetch_sheet( 'https://docs.google.com/spreadsheets/d/M5CSV1/edit#gid=0' );
m5_ok( is_array( $parsed ) && 3 === count( $parsed ), 'fgetcsv parses quoted commas and embedded newlines cleanly on PHP ' . PHP_VERSION );
m5_eq( $parsed[1][0], 'Widget, Pro', 'fgetcsv preserves comma inside quotes' );
m5_ok( false !== strpos( $parsed[1][1], 'Line 1' ) && false !== strpos( $parsed[1][1], 'Line 2' ), 'fgetcsv preserves embedded newline inside quotes' );
m5_eq( count( $parsed[2] ), 3, 'ragged CSV row padded to 3 columns' );
$last_http = end( $GLOBALS['ht_e2e_state']['http_log'] );
m5_ok( ! empty( $last_http['safe'] ) && 0 === $last_http['args']['redirection'], 'Sheet fetch invokes horsetools_safe_fetch (safe=true, redirection=0)' );

// 2b. 1-hop redirect to googleusercontent.com is followed via safe_fetch.
$GLOBALS['ht_e2e_state']['http_routes'] = array();
$GLOBALS['ht_e2e_state']['http_log']    = array();
ht_e2e_mock_http(
	'https://docs.google.com/spreadsheets/d/M5REDIR1/export?format=csv&gid=0',
	array(
		'response' => array( 'code' => 302 ),
		'headers'  => array( 'location' => 'https://doc-0c-00-sheets.googleusercontent.com/export/csv123' ),
		'body'     => '',
	)
);
ht_e2e_mock_http(
	'https://doc-0c-00-sheets.googleusercontent.com/export/csv123',
	array(
		'response' => array( 'code' => 200 ),
		'body'     => "ColA,ColB\nOk,123\n",
	)
);
$redir_ok = horsetools_table_fetch_sheet( 'https://docs.google.com/spreadsheets/d/M5REDIR1/edit' );
m5_ok( is_array( $redir_ok ) && 'Ok' === $redir_ok[1][0], '1-hop redirect to googleusercontent.com succeeds' );
m5_eq( count( $GLOBALS['ht_e2e_state']['http_log'] ), 2, 'Exactly 2 safe_fetch hops performed' );
m5_ok( ! empty( $GLOBALS['ht_e2e_state']['http_log'][1]['safe'] ) && 0 === $GLOBALS['ht_e2e_state']['http_log'][1]['args']['redirection'], 'Second hop also uses safe_fetch with redirection=0' );

// 2c. Redirect to non-Google host is refused.
$GLOBALS['ht_e2e_state']['http_routes'] = array();
$GLOBALS['ht_e2e_state']['http_log']    = array();
ht_e2e_mock_http(
	'https://docs.google.com/spreadsheets/d/M5EVIL1/export?format=csv&gid=0',
	array(
		'response' => array( 'code' => 302 ),
		'headers'  => array( 'location' => 'https://evil.test/steal.csv' ),
		'body'     => '',
	)
);
$redir_bad = horsetools_table_fetch_sheet( 'https://docs.google.com/spreadsheets/d/M5EVIL1/edit' );
m5_ok( is_wp_error( $redir_bad ), 'Non-Google redirect destination is rejected' );
m5_eq( count( $GLOBALS['ht_e2e_state']['http_log'] ), 1, 'Never follows redirect to non-Google host' );

/* =========================================================================
 * 3. Guarded PHP: Lint ?>, Hook Allowlist, is_feed(), Unlock Rate Limit
 * ========================================================================= */
echo "\n3. Guarded PHP Hardening\n";

m5_eq( horsetools_php_lint( '<?php echo "hi"; ?>' ), '', 'horsetools_php_lint accepts closing ?> tag' );
m5_eq( horsetools_php_lint( '<?php if ( true ) { ?><b>x</b><?php } ?>' ), '', 'horsetools_php_lint accepts mixed HTML/PHP closing tags' );
m5_ok( '' !== horsetools_php_lint( 'echo "UNCLOSED;' ), 'horsetools_php_lint rejects real syntax error' );
m5_eq( horsetools_php_signature_ok( null ), false, 'horsetools_php_signature_ok rejects non-array safely' );
m5_eq( horsetools_php_signature_ok( array( 'content' => 'x', 'sig' => array() ) ), false, 'horsetools_php_signature_ok rejects non-string sig' );

// Hook allowlist in horsetools_php_register_hooks() ignores tampered disallowed hook.
$GLOBALS['ht_e2e_state']['actions']['m5_evil_hook'] = array();
update_option( HORSETOOLS_SNIP_INDEX, array(
	array( 'slug' => 'evil-snip', 'hook' => 'm5_evil_hook', 'scope' => 'both' ),
), true );
horsetools_php_register_hooks();
m5_eq( count( $GLOBALS['ht_e2e_state']['actions']['m5_evil_hook'] ), 0, 'horsetools_php_register_hooks skips non-allowlisted hook' );

// the_content PHP snippet skips feeds.
$secret = horsetools_2fa_new_secret();
update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
update_user_meta( 1, '_horsetools_2fa_secret', $secret );
$r_unlock = m5_call_ajax_safe( 'horsetools_php_unlock', array(
	'php_nonce' => wp_create_nonce( 'horsetools_php' ),
	'code'      => horsetools_2fa_code( $secret ),
) );
m5_eq( $r_unlock['success'], true, 'Valid 2FA unlocks PHP editing' );

$feed_code = '<?php echo "[PHP_FEED_MARKER]"; ?>';
horsetools_snip_write( 'feed-php', array(
	'title'   => 'Feed PHP',
	'content' => $feed_code,
	'on'      => 1,
	'php'     => 1,
	'hook'    => 'the_content_after',
	'scope'   => 'both',
	'sig'     => horsetools_php_sign( $feed_code ),
	'ok'      => 1,
) );
horsetools_php_register_hooks();
$GLOBALS['ht_e2e_state']['context']['is_feed'] = true;
m5_eq( apply_filters( 'the_content', 'Body' ), 'Body', 'the_content PHP snippet skips is_feed()' );
$GLOBALS['ht_e2e_state']['context']['is_feed'] = false;

// Unlock brute-force rate limit: 10 bad attempts lock out the 11th even with valid TOTP.
delete_transient( 'horsetools_php_fail_1' );
for ( $i = 0; $i < 10; $i++ ) {
	$bad = m5_call_ajax_safe( 'horsetools_php_unlock', array(
		'php_nonce' => wp_create_nonce( 'horsetools_php' ),
		'code'      => '000000',
	) );
	m5_eq( $bad['success'], false, "Unlock attempt #$i fails" );
}
$rate_limited = m5_call_ajax_safe( 'horsetools_php_unlock', array(
	'php_nonce' => wp_create_nonce( 'horsetools_php' ),
	'code'      => horsetools_2fa_code( $secret ),
) );
m5_eq( $rate_limited['status'], 429, 'Unlock rate limit returns 429 after 10 failures' );
delete_transient( 'horsetools_php_fail_1' );

/* =========================================================================
 * 4. Shortcodes & Library Security, Nesting, Conditionals & Table Bounds
 * ========================================================================= */
echo "\n4. Shortcodes Library, [vip], [sign], [gget], [ht-table] Bounds\n";

$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;

// [vip] with null/self-closing content & [sign] with wp_kses_post.
wp_set_current_user( 1 );
m5_eq( do_shortcode( '[vip]' ), '<div></div>', '[vip] handles null content safely' );
m5_ok( false !== strpos( do_shortcode( '[sign]' ), '<strong>Signed</strong> 2026' ), '[sign] preserves safe HTML and shortcodes' );

// [ht-field], [ht-post], [ht-loop] visibility/password guards.
$draft_id = wp_insert_post( array(
	'post_type'    => 'post',
	'post_status'  => 'draft',
	'post_title'   => 'Secret Draft Title',
	'post_content' => 'Secret Draft Content',
	'meta_input'   => array( 'pub_key' => 'DraftMeta', '_priv' => 'PrivVal' ),
) );
$pw_id = wp_insert_post( array(
	'post_type'     => 'post',
	'post_status'   => 'publish',
	'post_title'    => 'Password Post',
	'post_content'  => 'Password Secret Body',
	'post_password' => 'hunter2',
	'meta_input'    => array( 'pub_key' => 'PwMeta' ),
) );
$pub_id = wp_insert_post( array(
	'post_type'    => 'post',
	'post_status'  => 'publish',
	'post_title'   => 'Public M5 Post',
	'post_content' => 'Public content words here',
	'meta_input'   => array( 'pub_key' => 'PubMeta', '_priv' => 'PrivVal' ),
) );

wp_set_current_user( 0 );
m5_eq( do_shortcode( '[ht-field id="' . $draft_id . '" key="pub_key" default="NO"]' ), 'NO', '[ht-field] refuses draft post for guest' );
m5_eq( do_shortcode( '[ht-field id="' . $pw_id . '" key="pub_key" default="NO"]' ), 'NO', '[ht-field] refuses password-protected post for guest' );
// Counterfactual real-WP check: Subscriber gets read_post=true on publish posts via map_meta_cap('read_post'),
// so password-protected posts must require edit_post rather than read_post.
wp_set_current_user( $sub_id );
$GLOBALS['ht_e2e_state']['caps_override'] = array( 'read_post' => true );
m5_eq( do_shortcode( '[ht-field id="' . $pw_id . '" key="title" default="DENIED"]' ), 'DENIED', '[ht-field] refuses password-protected post for subscriber even when read_post=true' );
$GLOBALS['ht_e2e_state']['caps_override'] = array( 'read_post' => true, 'edit_post' => true );
m5_eq( do_shortcode( '[ht-field id="' . $pw_id . '" key="title" default="DENIED"]' ), 'Password Post', '[ht-field] allows password-protected post when edit_post=true' );
$GLOBALS['ht_e2e_state']['caps_override'] = array();
wp_set_current_user( 0 );
m5_eq( do_shortcode( '[ht-field id="' . $pub_id . '" key=" _priv" default="NO"]' ), 'NO', '[ht-field] trims key before underscore check' );
m5_eq( do_shortcode( '[ht-field id="' . $pub_id . '" key="pub_key" default="NO"]' ), 'PubMeta', '[ht-field] allows public post non-underscore meta' );
m5_eq( do_shortcode( '[ht-post id="' . $pw_id . '" field="content"]' ), '', '[ht-post] refuses password-protected post' );
$loop_html = do_shortcode( '[ht-loop type="post" count="20"]' );
m5_ok( false !== strpos( $loop_html, 'Public M5 Post' ), '[ht-loop] includes published post' );
m5_ok( false === strpos( $loop_html, 'Secret Draft Title' ), '[ht-loop] excludes draft posts' );

// [ht-accordion] JSON_HEX_TAG & nested state restore.
$acc_xss = do_shortcode( '[ht-accordion faq="1"][ht-item title="Is 3 < 5?"]Yes 3 < 5 and </script>[/ht-item][/ht-accordion]' );
m5_ok( false === strpos( $acc_xss, '</script><script>' ), '[ht-accordion] escapes </script> in FAQ JSON-LD via JSON_HEX_TAG' );
m5_ok( false !== strpos( $acc_xss, '\u003C' ), '[ht-accordion] encodes < as \u003C in JSON-LD via JSON_HEX_TAG' );

// Save/restore outer global state even when another accordion/tabs is active in caller scope.
$GLOBALS['horsetools_acc_name'] = 'outer-acc';
do_shortcode( '[ht-accordion exclusive="0"][ht-item title="Inner"]In[/ht-item][/ht-accordion]' );
m5_eq( $GLOBALS['horsetools_acc_name'], 'outer-acc', '[ht-accordion] restores outer horsetools_acc_name global' );
$GLOBALS['horsetools_acc_name'] = '';

$GLOBALS['horsetools_tabs'] = array( array( 'title' => 'Outer', 'content' => 'OuterBody' ) );
$inner_tabs = do_shortcode( '[ht-tabs][ht-tab title="I1"][ht-accordion][ht-item title="Q"]A[/ht-item][/ht-accordion][/ht-tab][/ht-tabs]' );
m5_eq( $GLOBALS['horsetools_tabs'], array( array( 'title' => 'Outer', 'content' => 'OuterBody' ) ), '[ht-tabs] restores outer horsetools_tabs global' );
m5_ok( false !== strpos( $inner_tabs, 'I1' ) && false !== strpos( $inner_tabs, 'ht-accordion' ), '[ht-tabs] renders nested [ht-accordion]' );
unset( $GLOBALS['horsetools_tabs'] );

// [ht-copy] translated aria-label.
m5_ok( false !== strpos( do_shortcode( '[ht-copy]CODE1[/ht-copy]' ), 'aria-label="' ), '[ht-copy] emits aria-label' );

// [gget] conditional enqueue + empty <style> omission.
unset( $GLOBALS['ht_e2e_state']['enqueued']['styles']['horsegget'], $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsegget'] );
do_action( 'wp_enqueue_scripts' );
m5_ok( ! wp_style_is( 'horsegget', 'enqueued' ), '[gget] does NOT enqueue CSS on wp_enqueue_scripts when unused' );
ob_start();
do_action( 'wp_head' );
$empty_head = ob_get_clean();
m5_ok( false === strpos( $empty_head, ':root{}' ), '[gget] omits empty <style>:root{}</style>' );
$gget_out = do_shortcode( '[gget url="https://example.test/file.zip" aff="https://aff.test/go"]Get[/gget]' );
m5_ok( wp_style_is( 'horsegget', 'enqueued' ), '[gget] enqueues horsegget CSS when shortcode renders' );
m5_ok( false !== strpos( $gget_out, 'rel="noopener noreferrer"' ), '[gget] adds rel="noopener noreferrer" on target="_blank"' );
$gget_def = do_shortcode( '[gget url="https://example.test/file.zip"]Get[/gget]' );
m5_ok( false !== strpos( $gget_def, 'href="#"' ) && false === strpos( $gget_def, 'javascript:void(0)' ), '[gget] defaults aff to #' );

// horsetools_snippet_editor_button() capability guard.
wp_set_current_user( $sub_id );
ob_start();
horsetools_snippet_editor_button( 'content' );
$sub_btn = ob_get_clean();
m5_eq( $sub_btn, '', 'horsetools_snippet_editor_button outputs nothing for subscriber without edit_posts' );

wp_set_current_user( 1 );
ob_start();
horsetools_snippet_editor_button( 'content' );
$adm_btn = ob_get_clean();
m5_ok( false !== strpos( $adm_btn, 'ht-scpick-btn' ) && false !== strpos( $adm_btn, 'noBuilder' ), 'horsetools_snippet_editor_button renders picker and localized noBuilder for admin' );

// [ht-table] formula clamping & ragged thead alignment.
$big_formula_data = array(
	array( 'Item', 'Val' ),
	array( 'A', '10' ),
	array( 'B', '20' ),
	array( 'Sum', '=SUM(A1:ZZ9999)' ),
);
$t0     = microtime( true );
$clamped = horsetools_table_apply_formulas( $big_formula_data );
$dt_ms  = ( microtime( true ) - $t0 ) * 1000;
m5_eq( $clamped[3][1], '30', 'horsetools_table_apply_formulas clamps =SUM(A1:ZZ9999) cleanly' );
m5_ok( $dt_ms < 500, 'Clamped formula runs in <500ms (' . round( $dt_ms, 2 ) . 'ms)' );

$ragged_html = horsetools_table_render_data(
	array(
		array( 'H1' ),
		array( 'C1', 'C2', 'C3' ),
	),
	array( 'header' => true )
);
$th_count = preg_match_all( '/<th(?:\s|>)/i', $ragged_html, $th_m );
m5_eq( $th_count, 3, 'thead pads ragged header to full $ncol (3 <th> cells)' );

/* =========================================================================
 * 5. CSV Formula Injection (tables_page & ht-table-fx.js) + JS DOM Safety
 * ========================================================================= */
echo "\n5. CSV Formula Injection & JS DOM Safety (Node)\n";

$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
update_option( 'horsetools_tables', array(
	1 => array(
		'id'   => 1,
		'name' => 'Danger Table',
		'data' => array(
			array( 'Col1', 'Col2' ),
			array( '=cmd|calc', '+1+1' ),
			array( '-2+3', '@SUM(1,1)' ),
			array( "\t=1", " \r\n=2" ),
		),
		'opts' => array( 'header' => true ),
	),
), false );
ob_start();
horsetools_tables_page();
$tbl_page_html = ob_get_clean();
m5_ok( false !== strpos( $tbl_page_html, '\uFEFF' ), 'horsetools_tables_page uses escaped \\uFEFF BOM' );
m5_ok( false !== strpos( $tbl_page_html, '[=+\-@]' ), 'horsetools_tables_page CSV exporter contains formula trigger regex' );

// Execute the inline CSV exporter logic from horsetools_tables_page() in Node.
$tbl_node = m5_run_node_json(
	"const sb = createSandbox({ html: " . json_encode( $tbl_page_html ) . " });\n"
	. "try {\n"
	. "  const blobs = [];\n"
	. "  sb.env.window.Blob = class MockBlob { constructor(parts){ blobs.push(parts.join('')); } };\n"
	. "  sb.env.window.URL.createObjectURL = () => 'blob:adm';\n"
	. "  sb.runHtmlScripts();\n"
	. "  sb.fireDomReady();\n"
	. "  const btn = sb.env.document.querySelector('.ht-tbl-csv');\n"
	. "  btn.click();\n"
	. "  console.log(JSON.stringify({ csv: blobs[0] || '' }));\n"
	. "} finally { sb.cleanup(); }\n"
);
m5_ok( empty( $tbl_node['error'] ), 'horsetools_tables_page inline script executes cleanly in Node' );
$adm_csv = isset( $tbl_node['csv'] ) ? $tbl_node['csv'] : '';
m5_ok( false !== strpos( $adm_csv, "\"'=cmd|calc\"" ) && false !== strpos( $adm_csv, "\"'+1+1\"" ) && false !== strpos( $adm_csv, "\"'-2+3\"" ) && false !== strpos( $adm_csv, "\"'@SUM(1,1)\"" ), 'Admin table CSV export prefixes =, +, -, @ with apostrophe' );
m5_ok( false !== strpos( $adm_csv, "\"'\t=1\"" ), 'Admin table CSV export prefixes leading tab trigger with apostrophe' );

// Verify horsegget.js uses textContent (no HTML injection in waitingText) and preventDefault on #.
$gget_node = m5_run_node_json(
	"const sb = createSandbox({\n"
	. "  html: '<div class=\"horseggetpro\" data-secon=\"<img src=x onerror=alert(1)>\" data-next=\"Next\"><a class=\"horsegget\" href=\"#\" data-timer=\"notanumber\" data-link=\"\">Go</a></div>'\n"
	. "});\n"
	. "try {\n"
	. "  sb.loadScript('link/shortcode/horsegget.js');\n"
	. "  sb.fireDomReady();\n"
	. "  const a = sb.env.document.querySelector('.horsegget');\n"
	. "  const ev = new sb.env.window.MouseEvent('click', { bubbles: true, cancelable: true });\n"
	. "  a.dispatchEvent(ev);\n"
	. "  console.log(JSON.stringify({ prevented: ev.defaultPrevented, imgs: a.querySelectorAll('img').length, text: a.textContent }));\n"
	. "} finally { sb.cleanup(); }\n"
);
m5_ok( empty( $gget_node['error'] ), 'horsegget.js executes cleanly in Node' );
m5_eq( ! empty( $gget_node['prevented'] ), true, 'horsegget.js calls preventDefault() on href="#"' );
m5_eq( isset( $gget_node['imgs'] ) ? $gget_node['imgs'] : -1, 0, 'horsegget.js does not inject HTML from data-secon' );
m5_ok( isset( $gget_node['text'] ) && false !== strpos( $gget_node['text'], '0 s' ), 'horsegget.js handles NaN data-timer safely as 0 s' );

// Verify horsegget.js strips ASCII control chars / whitespace before scheme check (e.g. java\tscript:alert(1)).
$gget_scheme_node = m5_run_node_json(
	"const sb = createSandbox({\n"
	. "  html: '<div class=\"horseggetpro\" data-secon=\"Wait\" data-next=\"Next\">'"
	. " + '<a id=\"bad-link\" class=\"horsegget\" href=\"java\\tscript:void(0)\" data-timer=\"0\" data-window=\"true\" data-link=\"' + Buffer.from('java\\tscript:alert(1)').toString('base64') + '\">Bad</a>'"
	. " + '<a id=\"ok-link\" class=\"horsegget\" href=\"#\" data-timer=\"0\" data-window=\"true\" data-link=\"' + Buffer.from('https://example.test/file.zip').toString('base64') + '\">Ok</a>'"
	. " + '</div>'\n"
	. "});\n"
	. "try {\n"
	. "  const intervals = new Map();\n"
	. "  let nextId = 1;\n"
	. "  sb.env.window.setInterval = (fn) => { const id = nextId++; intervals.set(id, fn); return id; };\n"
	. "  sb.env.window.clearInterval = (id) => { intervals.delete(id); };\n"
	. "  sb.loadScript('link/shortcode/horsegget.js');\n"
	. "  sb.fireDomReady();\n"
	. "  const bad = sb.env.document.getElementById('bad-link');\n"
	. "  const ok = sb.env.document.getElementById('ok-link');\n"
	. "  const badEv = new sb.env.window.MouseEvent('click', { bubbles: true, cancelable: true });\n"
	. "  bad.dispatchEvent(badEv);\n"
	. "  const okEv = new sb.env.window.MouseEvent('click', { bubbles: true, cancelable: true });\n"
	. "  ok.dispatchEvent(okEv);\n"
	. "  for (const fn of [...intervals.values()]) { fn(); }\n"
	. "  console.log(JSON.stringify({\n"
	. "    badPrevented: badEv.defaultPrevented,\n"
	. "    badAnchors: bad.querySelectorAll('a').length,\n"
	. "    okAnchors: ok.querySelectorAll('a').length,\n"
	. "    okHref: ok.querySelector('a') ? ok.querySelector('a').getAttribute('href') : ''\n"
	. "  }));\n"
	. "} finally { sb.cleanup(); }\n"
);
m5_ok( empty( $gget_scheme_node['error'] ), 'horsegget.js scheme obfuscation test executes cleanly in Node' );
m5_eq( ! empty( $gget_scheme_node['badPrevented'] ), true, 'horsegget.js calls preventDefault() on obfuscated java\\tscript: href' );
m5_eq( isset( $gget_scheme_node['badAnchors'] ) ? $gget_scheme_node['badAnchors'] : -1, 0, 'horsegget.js blocks btoa("java\\tscript:alert(1)") with 0 injected <a> links' );
m5_eq( isset( $gget_scheme_node['okAnchors'] ) ? $gget_scheme_node['okAnchors'] : -1, 1, 'horsegget.js still renders valid https:// link' );
m5_eq( isset( $gget_scheme_node['okHref'] ) ? $gget_scheme_node['okHref'] : '', 'https://example.test/file.zip', 'horsegget.js preserves valid https:// href' );

/* =========================================================================
 * 6. Admin UI Escaping, Buttons, IDs & i18n Hygiene
 * ========================================================================= */
echo "\n6. M5 Admin UI Escaping, Legacy Shell & i18n\n";

ob_start();
horsetools_shortcode_options_page();
$legacy_html = ob_get_clean();
m5_ok( false === strpos( $legacy_html, '<button class="sotab' ), 'main/shortcode.php .sotab buttons have explicit type="button"' );
m5_ok( false !== strpos( $legacy_html, 'rel="noopener noreferrer"' ), 'main/shortcode.php logo link has rel="noopener noreferrer"' );
m5_ok( false !== strpos( $legacy_html, 'id="ht-save-fast" type="submit" aria-label=' ), 'main/shortcode.php #ht-save-fast has aria-label' );

ob_start();
horsetools_content_page();
$content_html = ob_get_clean();
m5_ok( false !== strpos( $content_html, '<option value="">Default</option>' ) || false !== strpos( $content_html, 'value="">' ), 'ct-sc1 renders Default option' );
$sc4_src = file_get_contents( HORSETOOLS_DIR . 'main/section/ct-sc4.php' );
m5_ok( false === strpos( $sc4_src, 'sanitize_text_field' ), 'ct-sc4.php no longer uses sanitize_text_field() as HTML escaper' );
$snip_src = file_get_contents( HORSETOOLS_DIR . 'main/section/snippets-screen.php' );
m5_ok( false === strpos( $snip_src, '.ht-snip3 .ht-priv-btn,.ht-snip3 .ht-priv-btn' ), 'snippets-screen.php duplicate CSS selector removed' );
m5_ok( false !== strpos( $snip_src, 'noAdmin:' ) && false === strpos( $snip_src, '>no-admin<' ), 'snippets-screen.php localizes no-admin badge' );

echo "\n" . str_repeat( '-', 56 ) . "\n";
echo "  $m5_pass passed, $m5_fail failed\n\n";
exit( $m5_fail ? 1 : 0 );
