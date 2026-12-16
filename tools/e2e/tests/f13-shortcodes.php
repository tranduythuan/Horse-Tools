<?php
/**
 * Horse Tools E2E — Feature F13: Shortcodes, Snippets, Guarded PHP & Tables.
 * PHP 7.3.4+ compatible.
 */

if ( ! function_exists( 'ht_e2e_f13_boot' ) ) {
	function ht_e2e_f13_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$GLOBALS['horsetools_options']           = get_option( 'horsetools_settings', array() );
		$GLOBALS['horsetools_extend_options']    = get_option( 'horsetools_extend_settings', array() );
		$GLOBALS['horsetools_shortcode_options'] = get_option( 'horsetools_shortcode_settings', array() );
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

if ( ! function_exists( 'ht_e2e_f13_run_node' ) ) {
	/**
	 * Execute a temporary ESM test script in an isolated Node subprocess against js-runner.mjs.
	 *
	 * @param string $js_body ESM script body.
	 * @return array Decoded JSON output.
	 */
	function ht_e2e_f13_run_node( $js_body ) {
		$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$script  = $sandbox . '/ht-f13-node-' . str_replace( '.', '', uniqid( '', true ) ) . '.mjs';
		$runner  = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/js-runner.mjs' );
		$code    = "import { pathToFileURL } from 'node:url';\n"
			. "const { createSandbox } = await import(pathToFileURL(" . json_encode( $runner ) . ").href);\n"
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
				fail_test( 'Failed to spawn Node process for F13 JS verification' );
			}
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$exit = proc_close( $proc );
			if ( 0 !== $exit ) {
				fail_test( "Node script exited {$exit}: {$stderr} {$stdout}" );
			}
			$decoded = json_decode( trim( $stdout ), true );
			if ( ! is_array( $decoded ) ) {
				fail_test( "Invalid JSON from Node script: {$stdout}" );
			}
			return $decoded;
		} finally {
			@unlink( $script );
		}
	}
}

return array(
	/* =====================================================================
	 * TIER 1: Happy-Path Functional Tests
	 * ===================================================================== */
	array(
		'id'      => 'F13-T1-01',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => 'Legacy shortcodes ([vip], [sign], [tit*], [gget], [ht-icon]) and extra context filters',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array(
						'is_admin' => false,
						'now'      => gmmktime( 12, 0, 0, 11, 29, 2026 ),
					),
					'options' => array(
						'horsetools_extend_settings'    => array( 'shortcode' => 1 ),
						'horsetools_shortcode_settings' => array(
							'shortcode-s1'       => 1,
							'shortcode-s11'      => 'editor',
							'shortcode-s12'      => 'Members only!',
							'shortcode-s2'       => 1,
							'shortcode-s21'      => "Signed [tityear]",
							'shortcode-s3'       => 1,
							'shortcode-s31'      => 'VI',
							'shortcode-s4'       => 1,
							'shortcode-s41'      => '7',
							'shortcode-s4a'      => 1,
							'shortcode-s4b'      => 1,
							'shortcode-s42'      => '#112233',
							'shortcode-s43'      => '#445566',
							'shortcode-s44'      => '2',
							'shortcode-s45'      => '6',
							'shortcode-s5'       => 1,
							'shortcode-inwidget' => 1,
							'shortcode-inexcerpt'=> 1,
							'shortcode-inmenu'   => 1,
							'shortcode-interm'   => 1,
						),
					),
				)
			);

			// [vip] role rank check: guest and subscriber blocked, editor allowed.
			wp_set_current_user( 0 );
			assert_contains( 'Members only!', do_shortcode( '[vip]Secret[/vip]' ) );
			assert_not_contains( 'Secret', do_shortcode( '[vip]Secret[/vip]' ) );

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_vip', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			assert_contains( 'Members only!', do_shortcode( '[vip]Secret[/vip]' ) );

			$ed_id = wp_insert_user( array( 'user_login' => 'ed_vip', 'role' => 'editor' ) );
			wp_set_current_user( $ed_id );
			assert_same( '<div>Secret</div>', do_shortcode( '[vip]Secret[/vip]' ) );

			// [titday], [titmonth], [tityear] VI vs EN.
			assert_same( '29/11/2026', do_shortcode( '[titday]' ) );
			assert_same( '11/2026', do_shortcode( '[titmonth]' ) );
			assert_same( '2026', do_shortcode( '[tityear]' ) );
			$GLOBALS['horsetools_shortcode_options']['shortcode-s31'] = 'EN';
			assert_same( '2026/11/29', do_shortcode( '[titday]' ) );
			assert_same( '2026/11', do_shortcode( '[titmonth]' ) );

			// [sign] renders wpautop + nested shortcodes.
			$sign_out = do_shortcode( '[sign]' );
			assert_contains( '<p>Signed 2026</p>', $sign_out );

			// [gget] renders base64 link, timer, aff, enqueues horsegget, and wp_head CSS.
			do_action( 'wp_enqueue_scripts' );
			$gget = do_shortcode( '[gget url="https://files.test/a.zip" aff="https://aff.test/go" timer="5"]Get File[/gget]' );
			assert_contains( 'href="https://aff.test/go"', $gget );
			assert_contains( 'data-timer="5"', $gget );
			assert_contains( 'data-window="true"', $gget );
			assert_contains( 'data-link="' . base64_encode( 'https://files.test/a.zip' ) . '"', $gget );
			assert_true( wp_style_is( 'horsegget', 'enqueued' ) );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsegget'] ) );

			ob_start();
			do_action( 'wp_head' );
			$head_css = ob_get_clean();
			assert_contains( '--ggetcolor:#112233;', $head_css );
			assert_contains( '--ggetborra:6px;', $head_css );

			// [ht-icon] renders Tabler icon + enqueues horsetools-tabler.
			$icon = do_shortcode( '[ht-icon name="ti-heart" size="24" color="#e11" spin="1" label="Fav"]' );
			assert_contains( 'class="ti ti-heart ht-icon-spin"', $icon );
			assert_contains( 'font-size:24px;color:#e11;', $icon );
			assert_contains( 'role="img" aria-label="Fav"', $icon );
			assert_true( wp_style_is( 'horsetools-tabler', 'enqueued' ) );

			// Context filters run do_shortcode.
			assert_same( '2026', apply_filters( 'widget_text', '[tityear]' ) );
			assert_same( '2026', apply_filters( 'the_excerpt', '[tityear]' ) );
			assert_same( '2026', apply_filters( 'wp_nav_menu_items', '[tityear]' ) );
			assert_same( '2026', apply_filters( 'term_description', '[tityear]' ) );
		},
	),
	array(
		'id'      => 'F13-T1-02',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => '[ht-snippet]/[sc] CPT CRUD, placeholders, [ht-if], Shortcoder import, usage/replace & JSON export/import',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true, 'now' => gmmktime( 12, 0, 0, 6, 15, 2026 ) ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
						'blogname'                   => 'Demo Site',
					),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Host Post' ) );
			$GLOBALS['post'] = get_post( $pid );

			$nonce = wp_create_nonce( 'horsetools_snip' );
			$save  = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array(
					'nonce'     => $nonce,
					'slug'      => 'promo-box',
					'title'     => 'Promo Box',
					'desc'      => 'Summer promo',
					'content'   => 'Hi {{who}} %%code%% on {{sitename}} #{{postid}}',
					'on'        => '1',
					'login'     => 'in',
					'role'      => 'subscriber',
					'date_from' => '2026-01-01',
					'date_to'   => '2026-12-31',
					'tags'      => 'sales, promo',
				)
			);
			assert_json_status( $save, true, 200 );
			assert_same( 'promo-box', $save['data']['saved'] );

			// Render via [ht-snippet] and [sc] as logged-in user.
			$expected = 'Hi Alice SAVE10 on Demo Site #' . $pid;
			assert_same( $expected, do_shortcode( '[ht-snippet name="promo-box" who="Alice" code="SAVE10"]' ) );
			assert_same( $expected, do_shortcode( '[sc name="promo-box" who="Alice" code="SAVE10"]' ) );

			// Condition fails for logged-out guest.
			wp_set_current_user( 0 );
			assert_same( '', do_shortcode( '[ht-snippet name="promo-box" who="Alice" code="SAVE10"]' ) );
			assert_same( 'Guest', do_shortcode( '[ht-if login="in" role="author"]VIP[ht-else]Guest[/ht-if]' ) );

			wp_set_current_user( 1 );
			assert_same( 'VIP', do_shortcode( '[ht-if login="in" role="author"]VIP[ht-else]Guest[/ht-if]' ) );

			// Picker AJAX.
			$pick = ht_e2e_call_ajax( 'horsetools_snip_pick', array( 'nonce' => wp_create_nonce( 'horsetools_snip_pick' ), 's' => 'promo' ) );
			assert_json_status( $pick, true, 200 );
			assert_same( 'promo-box', $pick['data']['items'][0]['slug'] );

			// Get AJAX strips sig.
			$get = ht_e2e_call_ajax( 'horsetools_snip_get', array( 'nonce' => $nonce, 'slug' => 'promo-box' ) );
			assert_json_status( $get, true, 200 );
			assert_false( array_key_exists( 'sig', $get['data'] ), 'horsetools_snip_get must strip sig' );

			// Shortcoder import (including duplicate skip).
			wp_insert_post( array( 'post_type' => 'shortcoder', 'post_status' => 'publish', 'post_title' => 'Legacy One', 'post_name' => 'legacy-sc', 'post_content' => 'Legacy body' ) );
			wp_insert_post( array( 'post_type' => 'shortcoder', 'post_status' => 'publish', 'post_title' => 'Dup Promo', 'post_name' => 'promo-box', 'post_content' => 'SHOULD NOT CLOBBER' ) );
			$imp_sc = ht_e2e_call_ajax( 'horsetools_snip_import_sc', array( 'nonce' => $nonce, 'post_type' => 'shortcoder' ) );
			assert_json_status( $imp_sc, true, 200 );
			assert_same( 1, $imp_sc['data']['imported'] );
			assert_same( 1, $imp_sc['data']['skipped'] );
			assert_same( 'Legacy body', do_shortcode( '[sc name="legacy-sc"]' ) );

			// Usage & [sc] -> [ht-snippet] replacement.
			$post_with_sc = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Uses SC', 'post_content' => 'Intro [sc name="promo-box" who="X"] end' ) );
			$usage = ht_e2e_call_ajax( 'horsetools_snip_usage', array( 'nonce' => $nonce, 'tag' => 'sc' ) );
			assert_json_status( $usage, true, 200 );
			assert_same( 1, $usage['data']['count'] );

			$rep_prev = ht_e2e_call_ajax( 'horsetools_snip_replace', array( 'nonce' => $nonce, 'apply' => '0' ) );
			assert_json_status( $rep_prev, true, 200 );
			assert_same( 1, $rep_prev['data']['affected'] );
			assert_same( 0, $rep_prev['data']['changed'] );

			$rep_apply = ht_e2e_call_ajax( 'horsetools_snip_replace', array( 'nonce' => $nonce, 'apply' => '1' ) );
			assert_json_status( $rep_apply, true, 200 );
			assert_same( 1, $rep_apply['data']['changed'] );
			assert_contains( '[ht-snippet name="promo-box"', get_post( $post_with_sc )->post_content );

			// Export & JSON Import (skips existing).
			$exp = ht_e2e_call_ajax( 'horsetools_snip_export', array( 'nonce' => $nonce ) );
			assert_json_status( $exp, true, 200 );
			$exported = json_decode( $exp['data']['json'], true );
			assert_true( is_array( $exported ) && count( $exported ) >= 2 );

			$import_payload = array(
				array( 'slug' => 'promo-box', 'title' => 'Overwrite', 'content' => 'NO', 'on' => 1 ),
				array( 'slug' => 'imported-new', 'title' => 'Imported New', 'content' => 'FRESH', 'on' => 1 ),
			);
			$imp_json = ht_e2e_call_ajax( 'horsetools_snip_import_json', array( 'nonce' => $nonce, 'data' => json_encode( $import_payload ) ) );
			assert_json_status( $imp_json, true, 200 );
			assert_same( 1, $imp_json['data']['added'] );
			assert_same( 1, $imp_json['data']['skipped'] );
			assert_same( 'FRESH', do_shortcode( '[ht-snippet name="imported-new"]' ) );
		},
	),
	array(
		'id'      => 'F13-T1-03',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => 'Guarded PHP Snippets: 2FA unlock, HMAC signing, wp_footer hook execution, audit log & email alert',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings'        => array( 'scuri' => 1, 'scuri-2fa1' => 1 ),
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			assert_true( function_exists( 'horsetools_2fa_verify' ), 'inc/2fa.php must load when scuri=1 and scuri-2fa1=1' );
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			$totp = horsetools_2fa_code( $secret );

			$unlock = ht_e2e_call_ajax(
				'horsetools_php_unlock',
				array(
					'php_nonce' => wp_create_nonce( 'horsetools_php' ),
					'code'      => $totp,
				)
			);
			assert_json_status( $unlock, true, 200 );
			assert_true( horsetools_php_unlocked( 1 ), 'PHP editing unlocked after valid 2FA TOTP' );

			$save = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array(
					'nonce'     => wp_create_nonce( 'horsetools_snip' ),
					'slug'      => 'php-banner',
					'title'     => 'PHP Banner',
					'content'   => '<?php echo "HELLO_GUARDED_PHP";',
					'on'        => '1',
					'php'       => '1',
					'php_hook'  => 'wp_footer',
					'php_scope' => 'front',
				)
			);
			assert_json_status( $save, true, 200 );

			$snip = horsetools_snip_read( 'php-banner' );
			assert_same( 1, $snip['php'] );
			assert_true( horsetools_php_signature_ok( $snip ), 'Saved PHP snippet carries valid HMAC signature' );

			$index = get_option( HORSETOOLS_SNIP_INDEX );
			assert_true( is_array( $index ) && ! empty( $index ) && 'php-banner' === $index[0]['slug'] );

			$log = get_option( 'horsetools_php_log', array() );
			assert_same( 'save', $log[0]['action'] );
			assert_true( count( $GLOBALS['ht_e2e_state']['mail']['sent'] ) >= 1, 'Owner email alert sent on PHP snippet save' );

			// Execute on front-end via isolated subrequest (plugins_loaded attaches wp_footer hook).
			$front = ht_e2e_subrequest(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
				),
				'ob_start(); do_action("wp_footer"); return ob_get_clean();'
			);
			assert_contains( 'HELLO_GUARDED_PHP', $front['result'] );
			$after = horsetools_snip_read( 'php-banner' );
			assert_same( 1, $after['ok'], 'First successful run marks _ht_ok = 1' );
		},
	),
	array(
		'id'      => 'F13-T1-04',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => 'All 18 UI, Data & Media shortcodes in inc/shortcodes-lib.php render expected HTML and assets',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array(
						'is_admin'    => false,
						'is_singular' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			$pid = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Lib Post',
					'post_name'    => 'lib-post',
					'post_content' => str_repeat( 'word ', 400 ),
					'post_excerpt' => 'Short summary',
					'post_author'  => 1,
					'meta_input'   => array( 'custom_price' => '199k' ),
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			do_action( 'wp_enqueue_scripts' );

			assert_contains( 'ht-alert-warning', do_shortcode( '[ht-alert type="warning"]Heads up[/ht-alert]' ) );

			$acc = do_shortcode( '[ht-accordion faq="1"][ht-item title="What?" open="1"]Answer![/ht-item][/ht-accordion]' );
			assert_contains( 'ht-accordion', $acc );
			assert_contains( '<details class="ht-acc-item" name="ht-acc-', $acc );
			assert_contains( '"@type":"FAQPage"', $acc );

			assert_contains( '<details class="ht-toggle"', do_shortcode( '[ht-toggle title="More"]Body[/ht-toggle]' ) );

			$tabs = do_shortcode( '[ht-tabs][ht-tab title="T1"]B1[/ht-tab][ht-tab title="T2"]B2[/ht-tab][/ht-tabs]' );
			assert_contains( 'class="ht-tab-btn active"', $tabs );
			assert_contains( 'B2', $tabs );

			assert_contains( 'data-copy="SAVE20"', do_shortcode( '[ht-copy]SAVE20[/ht-copy]' ) );
			assert_contains( 'ht-reveal', do_shortcode( '[ht-reveal title="Spoiler"]Hidden[/ht-reveal]' ) );
			assert_contains( 'width:75%;background:#0a0;', do_shortcode( '[ht-progress value="75" label="Done" color="#0a0"]' ) );
			assert_contains( 'class="ht-countdown"', do_shortcode( '[ht-countdown date="2099-12-31 23:59" done="Ended"]' ) );

			$btn = do_shortcode( '[ht-button url="https://example.test/buy" icon="cart" target="_blank" size="big" style="ghost" rel="nofollow"]Buy[/ht-button]' );
			assert_contains( 'class="ht-btn big ghost"', $btn );
			assert_contains( 'rel="nofollow"', $btn );

			$email = do_shortcode( '[ht-email text="Contact" subject="Hi"]hello@example.test[/ht-email]' );
			assert_contains( 'data-u="hello" data-d="example.test" data-s="Hi"', $email );

			assert_same( "Line 1\n\nLine 2\nLine 3", do_shortcode( '[ht-raw]<p>Line 1</p><p>Line 2<br />Line 3</p>[/ht-raw]' ) );
			assert_same( '1', do_shortcode( '[ht-count type="posts"]' ) );
			assert_same( '2', do_shortcode( '[ht-readingtime wpm="200"]' ) );
			assert_same( '199k', do_shortcode( '[ht-field key="custom_price"]' ) );
			assert_same( 'Lib Post', do_shortcode( '[ht-post id="' . $pid . '" field="title"]' ) );

			$loop = do_shortcode( '[ht-loop type="post" count="2" template="cards"]' );
			assert_contains( 'ht-loop-cards', $loop );
			assert_contains( 'Lib Post', $loop );

			$qr = do_shortcode( '[ht-qr data="https://example.test" size="180"]' );
			assert_contains( 'data-text="https://example.test" data-size="180"', $qr );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsetools-qr'] ) );

			$vid = do_shortcode( '[ht-video id="dQw4w9WgXcQ" type="youtube" title="Demo"]' );
			assert_contains( 'data-type="youtube" data-id="dQw4w9WgXcQ"', $vid );
			assert_true( wp_style_is( 'horsetools-sc', 'enqueued' ) );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsetools-sc'] ) );
		},
	),
	array(
		'id'      => 'F13-T1-05',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => '[ht-table] saved CRUD, formulas, #colspan#/#rowspan#, tfoot, Google Sheets pull & hourly cron sync',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true, 'now' => time() ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_tbl' );
			$rows  = array(
				array( 'Item', 'Price', 'Note' ),
				array( 'Alpha', '1.790.000', 'Top' ),
				array( 'Beta', '210.000', '#rowspan#' ),
				array( 'Total', '=SUM(B2:B3)', '#colspan#' ),
			);
			$opts = array(
				'header'  => true,
				'striped' => true,
				'footer'  => true,
				'theme'   => 'bordered',
				'hcolor'  => 'blue',
				'sort'    => true,
				'tools'   => true,
			);
			$sheet_url = 'https://docs.google.com/spreadsheets/d/SHEET123/edit#gid=0';

			$save = ht_e2e_call_ajax(
				'horsetools_tbl_save',
				array(
					'nonce' => $nonce,
					'name'  => 'Pricing',
					'data'  => json_encode( $rows ),
					'opts'  => json_encode( $opts ),
					'sheet' => $sheet_url,
					'sync'  => 'hourly',
					'css'   => '.ht-table-1 td { padding: 8px; }',
				)
			);
			assert_json_status( $save, true, 200 );
			$tid = (int) $save['data']['id'];
			assert_same( 1, $tid );
			assert_true( false !== wp_next_scheduled( 'horsetools_tables_sync' ), 'Hourly sync cron scheduled' );

			$html = do_shortcode( '[ht-table id="' . $tid . '"]' );
			assert_contains( '<thead>', $html );
			assert_contains( '<tbody>', $html );
			assert_contains( '<tfoot>', $html );
			assert_contains( 'rowspan="2"', $html );
			assert_contains( 'colspan="2"', $html );
			assert_contains( '2.000.000', $html );
			assert_contains( 'class="ht-r"', $html );
			assert_contains( 'data-ht-sort="1"', $html );
			assert_contains( 'data-ht-tools="1"', $html );

			// Duplicate table.
			$dup = ht_e2e_call_ajax( 'horsetools_tbl_duplicate', array( 'nonce' => $nonce, 'id' => $tid ) );
			assert_json_status( $dup, true, 200 );
			assert_same( 2, (int) $dup['data']['id'] );

			// Mock Google Sheets CSV export and test sheet_fetch + sync_now + cron run.
			ht_e2e_mock_http(
				'https://docs.google.com/spreadsheets/d/SHEET123/export?format=csv&gid=0',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => "Item,Price\nGamma,500\nDelta\n",
				)
			);

			$pull = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $nonce, 'url' => $sheet_url ) );
			assert_json_status( $pull, true, 200 );
			assert_count( 3, $pull['data']['data'] );
			assert_same( '', $pull['data']['data'][2][1], 'Ragged CSV row padded rectangularly' );

			$sync_now = ht_e2e_call_ajax( 'horsetools_tbl_sync_now', array( 'nonce' => $nonce, 'id' => $tid ) );
			assert_json_status( $sync_now, true, 200 );
			assert_same( 3, $sync_now['data']['rows'] );

			// Advance time past hourly interval and run cron callback.
			$GLOBALS['ht_e2e_state']['context']['now'] += HOUR_IN_SECONDS + 10;
			ht_e2e_mock_http(
				'https://docs.google.com/spreadsheets/d/SHEET123/export?format=csv&gid=0',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => "Item,Price\nEpsilon,900\n",
				)
			);
			// Reset http_routes so the newer mock takes precedence.
			$GLOBALS['ht_e2e_state']['http_routes'] = array_reverse( $GLOBALS['ht_e2e_state']['http_routes'] );
			horsetools_tables_sync_run();
			$updated = horsetools_table_get( $tid );
			assert_same( 'Epsilon', $updated['data'][1][0] );
		},
	),
	array(
		'id'      => 'F13-T1-06',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => 'Gutenberg blocks, Quicktags & Shortcode Disable Manager',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			// Registered blocks and dynamic render_callback execution.
			$blocks = $GLOBALS['ht_e2e_state']['blocks'];
			assert_array_has_key( 'horse-tools/snippet', $blocks );
			assert_array_has_key( 'horse-tools/table', $blocks );

			horsetools_snip_write( 'blk-snip', array( 'title' => 'Blk', 'content' => 'BLK_OK', 'on' => 1 ) );
			assert_same( 'BLK_OK', call_user_func( $blocks['horse-tools/snippet']['render_callback'], array( 'slug' => 'blk-snip' ) ) );
			assert_contains( 'ht-table-scroll', call_user_func( $blocks['horse-tools/table']['render_callback'], array( 'content' => '[ht-table]<table><tr><td>1</td></tr></table>[/ht-table]' ) ) );

			// Block editor + Classic Quicktags asset enqueue & localized payloads.
			do_action( 'enqueue_block_editor_assets' );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsetools-sc-block'] ) );
			assert_true( ! empty( $GLOBALS['ht_e2e_state']['enqueued']['localized']['horsetools-sc-block']['horsetoolsSC']['items'] ) );

			$GLOBALS['current_screen'] = new WP_Screen( 'post', 'post', false );
			do_action( 'admin_enqueue_scripts', 'post.php' );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsetools-sc-qt'] ) );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['horsetools-table-builder'] ) );

			// Disable manager removes selected Horse Tools shortcodes on init prio 100.
			$dis = ht_e2e_call_ajax(
				'horsetools_sc_disable_save',
				array(
					'nonce'    => wp_create_nonce( 'horsetools_snip' ),
					'disabled' => array( 'ht-alert', 'ht-toggle' ),
				)
			);
			assert_json_status( $dis, true, 200 );
			assert_same( array( 'ht-alert', 'ht-toggle' ), get_option( 'horsetools_sc_disabled' ) );

			$sub = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => false ) ),
				'return array("alert" => shortcode_exists("ht-alert"), "toggle" => shortcode_exists("ht-toggle"), "btn" => shortcode_exists("ht-button"));'
			);
			assert_false( $sub['result']['alert'], '[ht-alert] disabled' );
			assert_false( $sub['result']['toggle'], '[ht-toggle] disabled' );
			assert_true( $sub['result']['btn'], '[ht-button] remains active' );
		},
	),
	array(
		'id'      => 'F13-T1-07',
		'tier'    => 1,
		'feature' => 'F13',
		'name'    => 'One-time legacy horsetools_snippets migration and horsetools_snip_search_sql filter',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
						'horsetools_snippets'        => array(
							'old-one' => array(
								'title'   => 'Old Snippet',
								'content' => 'Legacy content',
								'on'      => 1,
								'tags'    => array( 'legacy' ),
							),
						),
					),
					'fire_admin' => true,
				)
			);

			assert_same( 1, (int) get_option( 'horsetools_snip_migrated' ) );
			assert_same( false, get_option( 'horsetools_snippets', false ), 'Old option removed after full migration' );
			$backup = get_option( 'horsetools_snippets_legacy' );
			assert_array_has_key( 'old-one', $backup );
			assert_same( 'Legacy content', do_shortcode( '[ht-snippet name="old-one"]' ) );

			// Verify horsetools_snip_search_sql searches title/excerpt/slug (not body).
			$q = new WP_Query();
			$q->query_vars = array( 'ht_snip_search' => true, 's' => 'old-one' );
			$sql = apply_filters( 'posts_search', '', $q );
			assert_contains( 'post_title LIKE', $sql );
			assert_contains( 'post_excerpt LIKE', $sql );
			assert_contains( 'post_name LIKE', $sql );
			assert_not_contains( 'post_content', $sql );
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling Tests
	 * ===================================================================== */
	array(
		'id'      => 'F13-T2-01',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => 'Capability-before-nonce and 403 JSON contract enforced across ALL F13 AJAX endpoints',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings'        => array( 'scuri' => 1, 'scuri-2fa1' => 1 ),
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f13', 'role' => 'subscriber' ) );

			$admin_only_actions = array(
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
				'horsetools_php_unlock',
				'horsetools_php_lock',
				'horsetools_tbl_sheet_fetch',
				'horsetools_tbl_sync_now',
				'horsetools_tbl_save',
				'horsetools_tbl_delete',
				'horsetools_tbl_duplicate',
			);

			// 1. Subscriber with forged nonce -> MUST return 403 JSON (cap checked before nonce).
			wp_set_current_user( $sub_id );
			foreach ( $admin_only_actions as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'bad', 'php_nonce' => 'bad' ) );
				assert_json_status( $resp, false, 403, "Subscriber calling {$act} with bad nonce must return 403 JSON" );
			}
			// Logged-out user calling snip_pick (requires edit_posts) -> 403 JSON.
			wp_set_current_user( 0 );
			$pick_anon = ht_e2e_call_ajax( 'horsetools_snip_pick', array( 'nonce' => 'bad' ) );
			assert_json_status( $pick_anon, false, 403, 'Logged-out user calling horsetools_snip_pick must return 403 JSON' );

			// 2. Administrator with forged nonce -> MUST return 403 JSON (never raw wp_die or 200).
			wp_set_current_user( 1 );
			foreach ( array_merge( array( 'horsetools_snip_pick' ), $admin_only_actions ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'forged', 'php_nonce' => 'forged' ) );
				assert_json_status( $resp, false, 403, "Admin calling {$act} with bad nonce must return 403 JSON (Contract #2)" );
			}
		},
	),
	array(
		'id'      => 'F13-T2-02',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => 'Guarded PHP: 2FA/unlock gate, syntax lint rejection, HMAC tamper rejection, kill switch & crash guard',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings'        => array( 'scuri' => 1, 'scuri-2fa1' => 1 ),
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_snip' );

			// 1. Without 2FA enabled on user -> rejected.
			$no2fa = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'php-no2fa', 'content' => 'echo 1;', 'on' => '1', 'php' => '1' )
			);
			assert_json_status( $no2fa, false );
			assert_true( null === horsetools_snip_read( 'php-no2fa' ) );

			// Enable 2FA, but NOT unlocked yet -> rejected.
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			$locked = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'php-locked', 'content' => 'echo 1;', 'on' => '1', 'php' => '1' )
			);
			assert_json_status( $locked, false );
			assert_true( null === horsetools_snip_read( 'php-locked' ) );

			// Unlock via 2FA.
			$u = ht_e2e_call_ajax(
				'horsetools_php_unlock',
				array( 'php_nonce' => wp_create_nonce( 'horsetools_php' ), 'code' => horsetools_2fa_code( $secret ) )
			);
			assert_json_status( $u, true, 200 );

			// Save valid PHP snippet first.
			$good = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'php-safe', 'content' => 'echo "SAFE_V1";', 'on' => '1', 'php' => '1' )
			);
			assert_json_status( $good, true, 200 );

			// 2. Broken syntax -> lint rejects and preserves SAFE_V1.
			$bad_syn = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'php-safe', 'content' => 'echo "UNCLOSED;', 'on' => '1', 'php' => '1' )
			);
			assert_json_status( $bad_syn, false );
			assert_same( 'SAFE_V1', do_shortcode( '[ht-snippet name="php-safe"]' ) );

			// 3. DB tamper without re-signing -> signature fails, php_bad=true, code does NOT run.
			$p = horsetools_snip_post( 'php-safe' );
			$GLOBALS['ht_e2e_state']['posts'][ $p->ID ]->post_content = 'echo "PWNED";';
			$tampered = horsetools_snip_read( 'php-safe' );
			assert_false( horsetools_php_signature_ok( $tampered ) );
			assert_same( '', do_shortcode( '[ht-snippet name="php-safe"]' ), 'Tampered PHP snippet must refuse execution' );
			$listed = horsetools_snip_list( array( 'php_only' => true ) );
			assert_true( $listed['items'][0]['php_bad'], 'horsetools_snip_list flags tampered signature as php_bad' );

			// Re-sign valid snippet for kill-switch & crash guard checks.
			ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'php-safe', 'content' => 'echo "SAFE_V2";', 'on' => '1', 'php' => '1' )
			);

			// 4. HORSETOOLS_NO_PHP constant stops execution in subrequest even with valid HMAC.
			$kill = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => false ) ),
				'define("HORSETOOLS_NO_PHP", true); return array("blocked" => horsetools_php_blocked(), "out" => do_shortcode("[ht-snippet name=\"php-safe\"]"));'
			);
			assert_same( 'constant', $kill['result']['blocked'] );
			assert_same( '', $kill['result']['out'] );

			// 5. Crash guard recovery on next admin_init disables snippet & surfaces admin notice.
			update_option( 'horsetools_php_guard', 'php-safe', false );
			do_action( 'admin_init' );
			$recovered = horsetools_snip_read( 'php-safe' );
			assert_same( 0, $recovered['on'], 'Crash guard switches crashed snippet off' );
			assert_same( '', get_option( 'horsetools_php_guard', '' ) );

			ob_start();
			do_action( 'admin_notices' );
			$notice = ob_get_clean();
			assert_contains( 'php-safe', $notice );
			assert_same( 'auto_disabled', get_option( 'horsetools_php_log' )[0]['action'] );
		},
	),
	array(
		'id'      => 'F13-T2-03',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => 'Reserved shortcode names, malformed JSON import, unfiltered_html KSES gate & disable whitelist',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'shortcode' => 1 ) ),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_snip' );

			foreach ( array( '', 'vip', 'ht-snippet', 'gget' ) as $bad_slug ) {
				$r = ht_e2e_call_ajax( 'horsetools_snip_save', array( 'nonce' => $nonce, 'slug' => $bad_slug, 'content' => 'X', 'on' => '1' ) );
				assert_json_status( $r, false, null, "Slug '{$bad_slug}' must be rejected" );
			}

			$bad_json = ht_e2e_call_ajax( 'horsetools_snip_import_json', array( 'nonce' => $nonce, 'data' => '{broken' ) );
			assert_json_status( $bad_json, false );

			// Admin without unfiltered_html: <script> stripped via wp_kses_post on save and JSON import.
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'manage_options' => true, 'unfiltered_html' => false );
			$xss_save = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array( 'nonce' => $nonce, 'slug' => 'xss-test', 'content' => '<b>Ok</b><script>alert(1)</script>', 'on' => '1' )
			);
			assert_json_status( $xss_save, true, 200 );
			assert_not_contains( '<script', horsetools_snip_read( 'xss-test' )['content'] );

			$imp = ht_e2e_call_ajax(
				'horsetools_snip_import_json',
				array(
					'nonce' => $nonce,
					'data'  => json_encode(
						array(
							array( 'slug' => 'vip', 'content' => 'HIJACK', 'on' => 1 ),
							array( 'slug' => 'imp-xss', 'content' => '<i>Safe</i><script>alert(2)</script>', 'on' => 1 ),
						)
					),
				)
			);
			assert_json_status( $imp, true, 200 );
			assert_same( 1, $imp['data']['added'] );
			assert_not_contains( '<script', horsetools_snip_read( 'imp-xss' )['content'] );
			$GLOBALS['ht_e2e_state']['caps_override'] = null;

			// Disable manager must ignore third-party shortcodes.
			$dis = ht_e2e_call_ajax(
				'horsetools_sc_disable_save',
				array( 'nonce' => $nonce, 'disabled' => array( 'woocommerce_cart', 'ht-alert' ) )
			);
			assert_json_status( $dis, true, 200 );
			assert_same( array( 'ht-alert' ), get_option( 'horsetools_sc_disabled' ) );
		},
	),
	array(
		'id'      => 'F13-T2-04',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => '[gget], [ht-field], [ht-post] and [ht-countdown] XSS, private meta & recursion boundaries',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_extend_settings'    => array( 'shortcode' => 1 ),
						'horsetools_shortcode_settings' => array( 'shortcode-s4' => 1 ),
					),
				)
			);
			add_filter( 'the_content', 'do_shortcode', 11 );

			// [gget] blocks javascript: in both aff and data-link.
			$gget = do_shortcode( '[gget aff="javascript:alert(1)" url="javascript:alert(2)"]Click[/gget]' );
			assert_not_contains( 'href="javascript:', $gget );
			assert_contains( 'data-link=""', $gget );

			// [ht-field] refuses underscore-prefixed private meta.
			$pub = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_title'  => 'Public',
					'meta_input'  => array( '_secret_token' => 'TOP_SECRET', 'public_note' => 'OK' ),
				)
			);
			assert_same( 'DENIED', do_shortcode( '[ht-field id="' . $pub . '" key="_secret_token" default="DENIED"]' ) );
			assert_same( 'OK', do_shortcode( '[ht-field id="' . $pub . '" key="public_note"]' ) );

			// [ht-post] refuses draft posts and self-embedding recursion.
			$draft = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Secret Draft', 'post_content' => 'Hidden' ) );
			assert_same( '', do_shortcode( '[ht-post id="' . $draft . '" field="content"]' ) );

			$self_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Self' ) );
			wp_update_post( array( 'ID' => $self_id, 'post_content' => 'Loop:[ht-post id="' . $self_id . '" field="content"]' ) );
			$loop_out = do_shortcode( '[ht-post id="' . $self_id . '" field="content"]' );
			assert_same( 'Loop:', $loop_out, 'Self-embedding recursion must terminate cleanly' );

			// [ht-countdown] done attribute XSS check in htsc.js via Node dom-shim.mjs.
			$cd_html = do_shortcode( '[ht-countdown date="2020-01-01 00:00" done="<img src=x onerror=alert(1)>"]' );
			$res = ht_e2e_f13_run_node(
				"const sb = createSandbox({ html: " . json_encode( $cd_html ) . " });\n"
				. "try {\n"
				. "  sb.loadScript('link/shortcode/htsc.js');\n"
				. "  sb.fireDomReady();\n"
				. "  const el = sb.env.document.querySelector('.ht-countdown');\n"
				. "  const imgCount = el.querySelectorAll('img').length;\n"
				. "  const text = el.textContent;\n"
				. "  console.log(JSON.stringify({ imgCount, text }));\n"
				. "} finally {\n"
				. "  sb.cleanup();\n"
				. "}"
			);
			assert_same( 0, $res['imgCount'], 'htsc.js must NOT parse data-done as raw HTML via innerHTML (use textContent)' );
			assert_contains( '<img src=x onerror=alert(1)>', $res['text'] );
		},
	),
	array(
		'id'      => 'F13-T2-05',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => 'Google Sheets SSRF/non-Google URL rejection, >1MB/HTML rejection, and safe-fetch redirect contract',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'shortcode' => 1 ) ),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_tbl' );

			foreach ( array(
				'http://169.254.169.254/latest/meta-data/',
				'https://evil.test/spreadsheets/d/ABC123/edit',
				'http://docs.google.com/spreadsheets/d/ABC123/edit',
				'javascript:alert(1)',
			) as $bad_url ) {
				$r = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $nonce, 'url' => $bad_url ) );
				assert_json_status( $r, false, null, "URL {$bad_url} must be rejected" );
			}

			// Login HTML response rejected.
			ht_e2e_mock_http(
				'https://docs.google.com/spreadsheets/d/PRIVATE1/export?format=csv&gid=0',
				array( 'response' => array( 'code' => 200 ), 'body' => '<html><body>Sign in</body></html>' )
			);
			$priv = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $nonce, 'url' => 'https://docs.google.com/spreadsheets/d/PRIVATE1/edit' ) );
			assert_json_status( $priv, false );

			// > 1 MB CSV rejected.
			ht_e2e_mock_http(
				'https://docs.google.com/spreadsheets/d/HUGE1/export?format=csv&gid=0',
				array( 'response' => array( 'code' => 200 ), 'body' => str_repeat( "a,b\n", 300000 ) )
			);
			$huge = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $nonce, 'url' => 'https://docs.google.com/spreadsheets/d/HUGE1/edit' ) );
			assert_json_status( $huge, false );

			// Contract: Sheet fetch MUST use wp_safe_remote_get() / horsetools_safe_fetch() (safe=true in http_log).
			$GLOBALS['ht_e2e_state']['http_log'] = array();
			ht_e2e_mock_http(
				'https://docs.google.com/spreadsheets/d/SAFE1/export?format=csv&gid=0',
				array( 'response' => array( 'code' => 200 ), 'body' => "A,B\n1,2\n" )
			);
			$ok = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $nonce, 'url' => 'https://docs.google.com/spreadsheets/d/SAFE1/edit' ) );
			assert_json_status( $ok, true, 200 );
			$last_http = end( $GLOBALS['ht_e2e_state']['http_log'] );
			assert_true( ! empty( $last_http['safe'] ), 'Google Sheets sync must use wp_safe_remote_get() / horsetools_safe_fetch() for redirect SSRF defense' );
		},
	),
	array(
		'id'      => 'F13-T2-06',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => 'CSV formula injection neutralization (ht-table-fx.js) and table CSS/cell XSS escaping',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'shortcode' => 1 ) ),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_tbl' );
			$save  = ht_e2e_call_ajax(
				'horsetools_tbl_save',
				array(
					'nonce' => $nonce,
					'name'  => 'XSS Table',
					'data'  => wp_slash(
						json_encode(
							array(
								array( 'Formula', 'Label' ),
								array( "=cmd|'/C calc'!A0", '5 < 10 & "ok"' ),
								array( '+1+1', '@SUM(1,1)' ),
							)
						)
					),
					'opts'  => wp_slash( json_encode( array( 'header' => true, 'tools' => true ) ) ),
					'css'   => 'td{color:red}</style><script>alert(9)</script>',
				)
			);
			assert_json_status( $save, true, 200 );
			$tid  = (int) $save['data']['id'];
			$html = do_shortcode( '[ht-table id="' . $tid . '"]' );

			assert_not_contains( '</style><script>', $html, '< stripped from per-table CSS' );
			assert_contains( '5 &lt; 10 &amp; &quot;ok&quot;', $html, 'Cell characters escaped via esc_html()' );
			$direct_xss = horsetools_table_render_data( array( array( '<script>alert(1)</script>' ) ), array() );
			assert_not_contains( '<script>alert(1)</script>', $direct_xss, 'Direct cell HTML escaped via esc_html()' );
			assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt;', $direct_xss );

			// Verify ht-table-fx.js csvOut() neutralizes leading =, +, -, @ formula triggers.
			$res = ht_e2e_f13_run_node(
				"const sb = createSandbox({\n"
				. "  html: '<div class=\"ht-table\" data-ht-tools=\"1\"><div class=\"ht-table-scroll\"><table>' +\n"
				. "    '<thead><tr><th>F1</th><th>F2</th></tr></thead>' +\n"
				. "    '<tbody><tr><td>=cmd|calc</td><td>+1+1</td></tr><tr><td>-2+3</td><td>@SUM(1,1)</td></tr></tbody>' +\n"
				. "    '</table></div></div>'\n"
				. "});\n"
				. "try {\n"
				. "  const blobs = [];\n"
				. "  sb.env.window.URL.createObjectURL = (b) => { blobs.push(b._content); return 'blob:csv'; };\n"
				. "  sb.loadScript('link/ht-table-fx.js');\n"
				. "  sb.fireDomReady();\n"
				. "  const btns = [...sb.env.document.querySelectorAll('.ht-t-btn')];\n"
				. "  const csvBtn = btns.find(b => b.textContent === 'CSV');\n"
				. "  csvBtn.click();\n"
				. "  console.log(JSON.stringify({ csv: blobs[0] || '' }));\n"
				. "} finally {\n"
				. "  sb.cleanup();\n"
				. "}"
			);

			$csv = $res['csv'];
			assert_contains( 'F1', $csv );
			assert_not_contains( "\"=cmd|calc\"", $csv, 'Leading = formula must be neutralized in CSV export' );
			assert_not_contains( "\"+1+1\"", $csv, 'Leading + formula must be neutralized in CSV export' );
			assert_not_contains( "\"-2+3\"", $csv, 'Leading - formula must be neutralized in CSV export' );
			assert_not_contains( "\"@SUM(1,1)\"", $csv, 'Leading @ formula must be neutralized in CSV export' );
		},
	),
	array(
		'id'      => 'F13-T2-07',
		'tier'    => 2,
		'feature' => 'F13',
		'name'    => '[ht-table] non-whitelisted formulas, orphaned #colspan#/#rowspan# and thead/tbody/tfoot merge isolation',
		'fn'      => function () {
			ht_e2e_f13_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array( 'horsetools_extend_settings' => array( 'shortcode' => 1 ) ),
				)
			);

			$data = array(
				array( 'Col A', 'Col B' ),
				array( '#colspan#', '=EXEC(A1:B2)' ),
				array( '#rowspan#', '=SUM(Z999:Z1000)' ),
				array( 'Total', '#rowspan#' ),
			);
			$html = horsetools_table_render_data( $data, array( 'header' => true, 'footer' => true ) );

			assert_contains( '=EXEC(A1:B2)', $html, 'Non-whitelisted formula is never evaluated' );
			assert_contains( '>0<', $html, 'Empty numeric range SUM renders 0' );
			assert_not_contains( 'rowspan="2"', $html, '#rowspan# must NOT cross thead->tbody or tbody->tfoot boundary' );
			assert_not_contains( 'colspan="2"', $html, 'Orphaned #colspan# at col 0 must not merge' );
			assert_not_contains( '>#colspan#<', $html, 'Orphaned #colspan# renders empty cell' );
			assert_not_contains( '>#rowspan#<', $html, 'Orphaned #rowspan# renders empty cell' );
		},
	),
);
