<?php
/**
 * Horse Tools E2E — Feature F07: Site Watchdogs, Integrity Anchor, Health & Link Guard.
 *
 * Covers inc/health.php, inc/anchor.php, inc/alert.php, inc/salt.php, inc/server.php,
 * inc/watch-scan.php, inc/watch-contact.php, inc/watch-links.php, inc/watch-exposure.php,
 * inc/watch-heartbeat.php, inc/link-list.php, inc/link-guard.php.
 * PHP 7.3.4 compatible.
 */

return array(
	/* =====================================================================
	 * TIER 1: Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F07-T1-01',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Site Health report & card score rises on hardened configuration, sorts worst-first, and builds #ht-jump links',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array() ),
				)
			);

			$weak = horsetools_health_report();
			assert_true( $weak['score'] < 75, 'Unconfigured site health score must be below Grade B (<75), got ' . $weak['score'] );
			assert_true( $weak['counts']['fail'] > 0, 'Unconfigured site has failing checks' );

			// Verify worst-first ordering: fail (0) <= warn (1) <= pass (2).
			$rank = array( 'fail' => 0, 'warn' => 1, 'pass' => 2 );
			$prev = 0;
			$login_fix_url = '';
			foreach ( $weak['checks'] as $c ) {
				$cur = $rank[ $c['status'] ];
				assert_true( $cur >= $prev, 'Checks must be sorted worst-first' );
				$prev = $cur;
				if ( 'login' === $c['id'] ) {
					$login_fix_url = $c['fix_url'];
				}
			}
			assert_contains( 'page=horsetools-security-options#ht-jump=', $login_fix_url );

			// Now harden all configurable checks.
			update_option(
				'horsetools_settings',
				array(
					'scuri'           => 1,
					'scuri-login1'    => 1,
					'scuri-fileedit1' => 1,
					'scuri-enum1'     => 1,
					'scuri-off2'      => 1,
					'scuri-head1'     => 1,
					'scuri-gfont1'    => 1,
					'watch-hb'        => 1,
					'speed'           => 1,
					'speed-lazy1'     => 1,
					'media'           => 1,
					'media-zip1'      => 1,
				),
				false
			);
			$GLOBALS['horsetools_options'] = get_option( 'horsetools_settings' );
			if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
				define( 'DISALLOW_FILE_EDIT', true );
			}
			update_option( 'horsetools_gfont_seen', array(), false );
			update_option( 'horsetools_content_scan', array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 0, 'since' => current_time( 'mysql' ), 'total' => 0 ), false );
			update_option( 'horsetools_contact_baseline', array(), false );
			update_option( 'horsetools_contact_baseline_content', array(), false );
			update_option( 'horsetools_link_approved', array(), false );
			update_option( 'horsetools_heartbeat', array( 'seq' => 1, 'sent' => time(), 'ok' => true, 'channel' => 'email', 'fell_back' => false, 'error' => '' ), false );
			update_option( HORSETOOLS_MAIL_PROOF, array( 'state' => 'inbox', 'when' => time(), 'to' => 'admin@example.test', 'mark' => horsetools_mail_config_mark() ), false );
			horsetools_link_guard_set( 'nofollow' );
			horsetools_anchor_write();

			$hardened = horsetools_health_report();
			assert_true( $hardened['score'] >= 90, 'Hardened site score must be >= 90 (Grade A), got ' . $hardened['score'] );
			assert_same( 'A', $hardened['grade'] );
			foreach ( $hardened['checks'] as $c ) {
				if ( 'php' === $c['id'] ) {
					continue; // Depends on CLI PHP runtime version (7.3 vs 8.2+).
				}
				assert_same( 'pass', $c['status'], 'Check ' . $c['id'] . ' must pass on hardened config' );
			}

			ob_start();
			horsetools_health_card();
			$card_html = ob_get_clean();
			assert_contains( 'class="ht-health"', $card_html );
			assert_contains( '<svg', $card_html );
			assert_contains( 'Grade A', $card_html );
		},
	),
	array(
		'id'      => 'F07-T1-02',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Integrity Anchor writes guarded PHP file, prevents mismatch laundering across unrelated touches, and realigns via AJAX',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'watch-hb' => 1 ),
					),
				)
			);

			assert_same( 'none', horsetools_anchor_status()['state'] );

			// Confirm contacts and links -> anchor file created with PHP guard, index.php, and .htaccess.
			horsetools_contact_confirm();
			horsetools_link_approve( array( 'zalo.me' ) );
			assert_same( 'ok', horsetools_anchor_status()['state'] );

			$anchor_file = horsetools_anchor_file();
			assert_true( '' !== $anchor_file && file_exists( $anchor_file ) );
			$raw = file_get_contents( $anchor_file );
			assert_true( 0 === strpos( $raw, "<?php exit; ?>\n" ), 'Anchor file must begin with <?php exit; ?> guard' );
			assert_true( file_exists( horsetools_anchor_dir() . '/index.php' ) );
			assert_true( file_exists( horsetools_anchor_dir() . '/.htaccess' ) );

			// Tamper approved links directly in DB (bypassing horsetools_link_approve).
			$tampered = get_option( HORSETOOLS_LINK_OK, array() );
			$tampered['nhacai.xyz'] = time();
			update_option( HORSETOOLS_LINK_OK, $tampered, false );
			$st = horsetools_anchor_status();
			assert_same( 'mismatch', $st['state'] );
			assert_same( array( HORSETOOLS_LINK_OK ), $st['off'] );

			// Touching @switches via guard toggle or settings update MUST NOT launder the link mismatch.
			horsetools_link_guard_set( 'nofollow' );
			$opts = get_option( 'horsetools_settings', array() );
			$opts['watch-hb'] = 0;
			update_option( 'horsetools_settings', $opts );

			$st_after_touch = horsetools_anchor_status();
			assert_same( 'mismatch', $st_after_touch['state'], 'Unrelated @switches touch must not launder DB tampering' );
			assert_contains( HORSETOOLS_LINK_OK, $st_after_touch['off'] );

			// Acknowledge via AJAX -> realigns anchor.
			$resp = ht_e2e_call_ajax(
				'horsetools_anchor_ok',
				array( 'nonce' => wp_create_nonce( 'horsetools_anchor' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_same( 'ok', horsetools_anchor_status()['state'] );
		},
	),
	array(
		'id'      => 'F07-T1-03',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Shared content scan batches posts, normalizes VN/intl contacts, ignores prices/SVGs, and detects post-confirm changes',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'chat-nut31' => '0988.34.34.12' ),
					),
				)
			);

			// Seed 5 posts: 3 VN variants of same hotline, intl +1, zalo, mailto, price, and SVG path.
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'P1', 'post_content' => 'Call 0988.34.34.12 or price 1.790.000đ' ) );
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'P2', 'post_content' => 'Hotline +84988343412' ) );
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'P3', 'post_content' => '<a href="tel:84988343412">Call</a> and <svg viewBox="0 0 24 24"><path d="M4 5h16v10H8l-4 4z"/></svg>' ) );
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'P4', 'post_content' => 'US office +1 415 555 0123 and https://zalo.me/shopvn' ) );
			$p5 = wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'P5', 'post_content' => 'Email mailto:support@example.test' ) );

			assert_false( horsetools_scan_finished() );
			$b1 = horsetools_scan_batch( 2 );
			assert_false( $b1['done'] );
			assert_same( 2, $b1['scanned'] );

			$b2 = horsetools_scan_batch( 2 );
			assert_false( $b2['done'] );
			assert_same( 2, $b2['scanned'] );

			$b3 = horsetools_scan_batch( 2 );
			assert_true( $b3['done'] );
			assert_same( 1, $b3['scanned'] );
			assert_true( horsetools_scan_finished() );

			$found = horsetools_contact_content_found();
			assert_array_has_key( 'phone:0988343412', $found );
			assert_same( 3, $found['phone:0988343412']['count'], 'All 3 VN phone variants collapse to phone:0988343412' );
			assert_array_has_key( 'phone:+14155550123', $found );
			assert_array_has_key( 'zalo:shopvn', $found );
			assert_array_has_key( 'email:support@example.test', $found );
			assert_false( array_key_exists( 'phone:1790000', $found ), 'Price must not be extracted as phone' );
			assert_count( 4, $found, 'SVG digits and price rejected; only 4 real contact identities' );

			// Confirm both settings & content via AJAX.
			$resp = ht_e2e_call_ajax(
				'horsetools_contact_confirm',
				array( 'nonce' => wp_create_nonce( 'horsetools_contact' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_same( 'clean', horsetools_contact_status()['state'] );
			assert_same( 'clean', horsetools_contact_content_status()['state'] );

			// Mutate hotline in settings -> settings status becomes 'changed'.
			update_option( 'horsetools_settings', array( 'chat-nut31' => '0901234567' ) );
			$cs = horsetools_contact_status();
			assert_same( 'changed', $cs['state'] );
			assert_array_has_key( 'phone:0901234567', $cs['added'] );

			// Edit post p5 with newer post_modified adding a new phone -> steady-state scan catches it.
			$GLOBALS['ht_e2e_state']['posts'][ $p5 ]->post_content  = 'New hotline 0912345678';
			$GLOBALS['ht_e2e_state']['posts'][ $p5 ]->post_modified = gmdate( 'Y-m-d H:i:s', time() + 60 );
			horsetools_scan_batch( 25 );
			$ccs = horsetools_contact_content_status();
			assert_same( 'changed', $ccs['state'] );
			assert_array_has_key( 'phone:0912345678', $ccs['added'] );
		},
	),
	array(
		'id'      => 'F07-T1-04',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'External link scanner extracts links/embeds/bare URLs, sorts rarest-first, approves/revokes via screen POST, and refreshes stale links',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);

			wp_insert_post( array(
				'post_status'  => 'publish',
				'post_title'   => 'Post 1',
				'post_content' => '<a href="https://rare.test/a">Rare Anchor</a> '
					. '<a href="//proto.test/b">Proto</a> '
					. '<a href="https://unclosed.test/c">Unclosed '
					. '<script src="https://cdn.evil.test/x.js"></script>'
					. '<iframe src="https://frame.test/f"></iframe>'
					. "\nhttps://bare.test/url\n"
					. '<a href="https://common.test/1">C1</a>',
			) );
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Post 2', 'post_content' => '<a href="https://common.test/2">C2</a>' ) );
			wp_insert_post( array( 'post_status' => 'publish', 'post_title' => 'Post 3', 'post_content' => '<a href="https://common.test/3">C3</a>' ) );

			horsetools_scan_batch( 25 );
			$found = horsetools_link_found();
			foreach ( array( 'rare.test', 'proto.test', 'unclosed.test', 'cdn.evil.test', 'frame.test', 'bare.test', 'common.test' ) as $h ) {
				assert_array_has_key( $h, $found, "Extracted host {$h}" );
			}
			assert_true( $found['cdn.evil.test']['embed'] >= 1 );
			assert_true( $found['frame.test']['embed'] >= 1 );

			// Rarest-first sorting puts 1-post rare.test before 3-post common.test.
			$sorted_keys = array_keys( horsetools_link_sort( $found ) );
			assert_true(
				array_search( 'rare.test', $sorted_keys, true ) < array_search( 'common.test', $sorted_keys, true ),
				'Rarest hosts must sort before common hosts'
			);

			$nonce = wp_create_nonce( 'horsetools_links' );

			// 1. Approve rare.test via screen POST.
			$_POST = array( 'ht_links_nonce' => $nonce, 'do' => 'approve', 'pick' => array( 'rare.test' ) );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			ob_end_clean();
			assert_array_has_key( 'rare.test', horsetools_link_approved() );
			assert_same( 'changed', horsetools_link_status()['state'] );

			// 2. Revoke rare.test via screen POST.
			$_POST = array( 'ht_links_nonce' => $nonce, 'do' => 'revoke', 'pick' => array( 'rare.test' ) );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			ob_end_clean();
			assert_false( array_key_exists( 'rare.test', horsetools_link_approved() ) );

			// 3. Approve all via screen POST.
			$_POST = array( 'ht_links_nonce' => $nonce, 'do' => 'approve_all' );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			ob_end_clean();
			assert_same( 'clean', horsetools_link_status()['state'] );

			// 4. Stale detection (>365 days and <=2 posts) and refresh.
			$old_ts = time() - ( 400 * DAY_IN_SECONDS );
			$appr   = horsetools_link_approved();
			$appr['rare.test']   = $old_ts;
			$appr['common.test'] = $old_ts;
			update_option( HORSETOOLS_LINK_OK, $appr, false );

			$stale = horsetools_link_stale( $found );
			assert_array_has_key( 'rare.test', $stale, '1-post >365d domain is stale' );
			assert_false( array_key_exists( 'common.test', $stale ), '3-post domain excluded from stale list' );

			$_POST = array( 'ht_links_nonce' => $nonce, 'do' => 'refresh', 'pick' => array( 'rare.test' ) );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			ob_end_clean();
			assert_same( array(), horsetools_link_stale( $found ), 'Refreshed domain no longer stale' );
		},
	),
	array(
		'id'      => 'F07-T1-05',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Front-end Link Guard adds rel="nofollow" or strips unapproved outbound links while preserving approved/self/special links',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_link_approved' => array( 'doitac.vn' => time() ),
						'horsetools_link_guard'    => 'nofollow',
					),
				)
			);

			$html = '<p>'
				. '<a href="https://nhacai.xyz/bet"><b>Bet</b></a> '
				. '<a href="https://doitac.vn/ok">Partner</a> '
				. '<a href="https://example.test/about">Self</a> '
				. '<a href="/local">Rel</a> '
				. '<a href="#top">Hash</a> '
				. '<a href="tel:0909123456">Tel</a> '
				. '<a href="mailto:hi@example.test">Mail</a> '
				. '<a href="javascript:void(0)">JS</a> '
				. '<a href="https://casino.test/x" rel="noopener">RelCheck</a>'
				. '</p>';

			$nf = apply_filters( 'the_content', $html );
			assert_contains( '<a href="https://nhacai.xyz/bet" rel="nofollow">', $nf );
			assert_contains( 'rel="noopener nofollow"', $nf );
			assert_contains( '<a href="https://doitac.vn/ok">Partner</a>', $nf );
			assert_contains( '<a href="https://example.test/about">Self</a>', $nf );
			assert_contains( '<a href="/local">Rel</a>', $nf );
			assert_contains( '<a href="#top">Hash</a>', $nf );
			assert_contains( '<a href="tel:0909123456">Tel</a>', $nf );
			assert_contains( '<a href="mailto:hi@example.test">Mail</a>', $nf );
			assert_contains( '<a href="javascript:void(0)">JS</a>', $nf );

			// Strip mode unwraps closed unapproved links keeping inner markup, and adds nofollow to unclosed ones.
			update_option( HORSETOOLS_LINK_GUARD, 'strip', false );
			$stripped = apply_filters( 'the_content', $html . ' <a href="https://unclosed.evil/p">Open' );
			assert_not_contains( 'https://nhacai.xyz/bet', $stripped );
			assert_contains( '<b>Bet</b>', $stripped );
			assert_contains( '<a href="https://doitac.vn/ok">Partner</a>', $stripped );
			assert_contains( '<a href="https://unclosed.evil/p" rel="nofollow">Open', $stripped );
		},
	),
	array(
		'id'      => 'F07-T1-06',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Heartbeat schedules daily cron, routes alerts by channel priority, runs cron-only subrequest, and fires AJAX test',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'watch-hb'   => 1,
							'woo-tele11' => 'bot-tok-1',
							'watch-tg'   => '111',
							'woo-tele12' => '222',
						),
					),
				)
			);

			// Run admin_init to schedule cron while temporarily holding hb_lock so beat #1 fires from cron below.
			set_transient( 'horsetools_hb_lock', 1, 300 );
			do_action( 'admin_menu' );
			do_action( 'admin_init' );
			delete_transient( 'horsetools_hb_lock' );

			assert_true( false !== wp_next_scheduled( 'horsetools_heartbeat_cron' ), 'Daily heartbeat cron scheduled on admin_init' );
			assert_same( '111', horsetools_alert_chat(), 'watch-tg takes priority over woo-tele12' );

			// Remove watch-tg -> falls back to woo-tele12, then paired admin 2FA chat.
			$GLOBALS['horsetools_options']['watch-tg'] = '';
			assert_same( '222', horsetools_alert_chat() );
			$GLOBALS['horsetools_options']['woo-tele12'] = '';
			update_user_meta( 1, '_horsetools_2fa_tg_chat', '333' );
			assert_same( '333', horsetools_alert_chat() );
			$GLOBALS['horsetools_options']['watch-tg'] = '111';

			// Cron-only subrequest (is_admin=false, doing_cron=true) loads watchers and sends beat #1.
			$sub = ht_e2e_subrequest(
				array(
					'context'     => array( 'is_admin' => false, 'doing_cron' => true ),
					'http_routes' => array(
						array(
							'api.telegram.org/bot',
							array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'ok' => true ) ) ),
						),
					),
				),
				'
				do_action("horsetools_heartbeat_cron");
				return array(
					"watchers_loaded" => function_exists("horsetools_contact_status"),
					"hb"              => horsetools_hb_state(),
				);
				'
			);
			assert_true( $sub['result']['watchers_loaded'], 'Cron handler must dynamically load watchers' );
			assert_same( 1, $sub['result']['hb']['seq'] );
			assert_true( $sub['result']['hb']['ok'] );
			assert_same( 'telegram', $sub['result']['hb']['channel'] );

			// Test button AJAX fires beat #2.
			ht_e2e_mock_http(
				'https://api.telegram.org/botbot-tok-1/sendMessage',
				array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'ok' => true ) ) )
			);
			$resp = ht_e2e_call_ajax( 'horsetools_hb_test', array( 'nonce' => wp_create_nonce( 'horsetools_hb' ) ) );
			assert_json_status( $resp, true, 200 );
			assert_same( 2, horsetools_hb_state()['seq'] );
		},
	),
	array(
		'id'      => 'F07-T1-07',
		'tier'    => 1,
		'feature' => 'F07',
		'name'    => 'Exposure check detects web-root secrets, sorts grave first, correlates 404 probes, and prints notice banner',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'get'        => array( 'page' => 'horsetools-options' ),
					'options'    => array(
						'horsetools_extend_settings'    => array( 'redirect' => 1 ),
						'horsetools_redirects_settings' => array( 'redi-404log' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			file_put_contents( ABSPATH . '.env', "DB_PASS=secret\n" );
			file_put_contents( WP_CONTENT_DIR . '/debug.log', "PHP Notice: leak\n" );

			global $wpdb;
			$table = $wpdb->prefix . 'horsetools_404';
			$wpdb->insert( $table, array( 'url_hash' => md5( '/.env' ), 'url' => '/.env', 'hits' => 12, 'last_seen' => '2026-06-01 00:00:00', 'status' => 'new' ) );
			$wpdb->insert( $table, array( 'url_hash' => md5( '/wp-content/debug.log' ), 'url' => '/wp-content/debug.log', 'hits' => 3, 'last_seen' => '2026-06-02 00:00:00', 'status' => 'new' ) );
			delete_transient( 'horsetools_exposure' );

			$st = horsetools_exposure_status();
			assert_count( 2, $st['found'] );
			assert_same( '.env', $st['found'][0]['path'], 'Grave finding (.env) must sort before non-grave debug.log' );
			assert_true( $st['found'][0]['grave'] );
			assert_same( 'wp-content/debug.log', $st['found'][1]['path'] );
			assert_false( $st['found'][1]['grave'] );
			assert_same( 15, $st['probes']['total'] );

			ob_start();
			do_action( 'admin_notices' );
			$notice_html = ob_get_clean();
			assert_contains( '.env', $notice_html );
			assert_contains( '12 times', $notice_html );
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F07-T2-01',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'F07 AJAX endpoints enforce capability before nonce (403 JSON) and link screen ignores unverified POSTs',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f07', 'role' => 'subscriber' ) );

			$endpoints = array(
				'horsetools_anchor_ok'       => 'horsetools_anchor',
				'horsetools_scan_rescan'     => 'horsetools_scan',
				'horsetools_contact_confirm' => 'horsetools_contact',
				'horsetools_hb_test'         => 'horsetools_hb',
			);
			foreach ( $endpoints as $action => $nonce_action ) {
				wp_set_current_user( $sub_id );
				$r_cap = ht_e2e_call_ajax( $action, array( 'nonce' => wp_create_nonce( $nonce_action ) ) );
				assert_json_status( $r_cap, false, 403, "Subscriber must get 403 JSON on {$action}" );

				$r_cap_bad = ht_e2e_call_ajax( $action, array( 'nonce' => 'bad' ) );
				assert_json_status( $r_cap_bad, false, 403, "Capability check must precede nonce check on {$action}" );

				wp_set_current_user( 1 );
				$r_nonce = ht_e2e_call_ajax( $action, array( 'nonce' => 'invalid_nonce' ) );
				assert_json_status( $r_nonce, false, 403, "Invalid nonce must return 403 JSON on {$action}" );

				assert_same( $r_cap['data'], $r_cap_bad['data'], "Cap error payload must match regardless of nonce on {$action}" );
				assert_not_same( $r_nonce['data'], $r_cap_bad['data'], "Cap failure payload must differ from nonce failure payload (cap must precede nonce) on {$action}" );
			}

			// Link review screen rejects invalid ht_links_nonce POST.
			update_option( HORSETOOLS_LINK_HOSTS, array( 'evil.test' => array( 'host' => 'evil.test', 'count' => 1, 'posts' => array() ) ), false );
			update_option( 'horsetools_content_scan', array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 0, 'since' => '', 'total' => 0 ), false );
			$_POST = array( 'ht_links_nonce' => 'forged', 'do' => 'approve_all', 'guard' => 'strip' );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			$screen_html = ob_get_clean();
			assert_contains( 'Security check failed', $screen_html );
			assert_false( horsetools_link_reviewed() );
			assert_same( 'off', horsetools_link_guard_mode() );
		},
	),
	array(
		'id'      => 'F07-T2-02',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Integrity Anchor detects DB switch tampering, handles corrupt/deleted anchor files, and reports unwritable wp-content',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'watch-hb' => 1 ),
					),
				)
			);

			horsetools_link_guard_set( 'nofollow' );
			horsetools_link_approve( array( 'good.test' ) );
			assert_same( 'ok', horsetools_anchor_status()['state'] );

			// 1. Direct DB write turning link guard off without anchor_touch -> @switches mismatch.
			update_option( HORSETOOLS_LINK_GUARD, 'off', false );
			$st = horsetools_anchor_status();
			assert_same( 'mismatch', $st['state'] );
			assert_same( array( '@switches' ), $st['off'] );

			// 2. Corrupt JSON in anchor file -> state 'none'.
			$file = horsetools_anchor_file();
			file_put_contents( $file, "<?php exit; ?>\n{corrupt-json" );
			assert_same( 'none', horsetools_anchor_status()['state'] );

			// 3. Deleted anchor dir and blocked by regular file -> unwritable.
			@unlink( $file );
			@unlink( horsetools_anchor_dir() . '/index.php' );
			@unlink( horsetools_anchor_dir() . '/.htaccess' );
			@rmdir( horsetools_anchor_dir() );
			file_put_contents( horsetools_anchor_dir(), 'not-a-directory' );

			assert_false( horsetools_anchor_write() );
			assert_same( 'unwritable', horsetools_anchor_status()['state'] );
		},
	),
	array(
		'id'      => 'F07-T2-03',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Link Guard fails open when unreviewed/admin/off, guards all on empty approval, and keeps subdomains distinct',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);

			$sample = '<p><a href="https://nhacai.xyz">Evil</a> <a href="https://doitac.vn">Root</a> <a href="https://www.doitac.vn">WWW</a> <a href="https://sub.doitac.vn">Sub</a></p>';

			// 1. Saving guard='nofollow' alone via screen WITHOUT approving must NOT mark reviewed=true.
			$_POST = array( 'ht_links_nonce' => wp_create_nonce( 'horsetools_links' ), 'guard' => 'nofollow' );
			$_REQUEST = $_POST;
			ob_start();
			horsetools_link_screen();
			ob_end_clean();
			assert_same( 'nofollow', horsetools_link_guard_mode() );
			assert_false( horsetools_link_reviewed(), 'Saving guard mode alone must not mark site reviewed' );

			// Switch to frontend: unreviewed -> fail open (HTML untouched).
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			assert_same( $sample, apply_filters( 'the_content', $sample ), 'Unreviewed site must fail open' );

			// 2. Empty approval [] marks reviewed=true and guards all external links.
			horsetools_link_approve( array() );
			assert_true( horsetools_link_reviewed() );
			$all_guarded = apply_filters( 'the_content', $sample );
			assert_contains( '<a href="https://doitac.vn" rel="nofollow">', $all_guarded );

			// 3. Approving doitac.vn approves www.doitac.vn, but NOT sub.doitac.vn.
			horsetools_link_approve( array( 'doitac.vn' ) );
			$sub_res = apply_filters( 'the_content', $sample );
			assert_contains( '<a href="https://doitac.vn">Root</a>', $sub_res );
			assert_contains( '<a href="https://www.doitac.vn">WWW</a>', $sub_res );
			assert_contains( '<a href="https://sub.doitac.vn" rel="nofollow">Sub</a>', $sub_res );

			// 4. is_admin()=true never modifies HTML; guard='off' never modifies HTML.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
			assert_same( $sample, apply_filters( 'the_content', $sample ) );
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			horsetools_link_guard_set( 'off' );
			assert_same( $sample, apply_filters( 'the_content', $sample ) );
		},
	),
	array(
		'id'      => 'F07-T2-04',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Link inventory flags 2000-host truncation in health report, resets on collector signature change, and clears via rescan AJAX',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);

			// Seed 2000 hosts in HORSETOOLS_LINK_HOSTS.
			$hosts = array();
			for ( $i = 0; $i < HORSETOOLS_LINK_MAX; $i++ ) {
				$h = 'host-' . $i . '.test';
				$hosts[ $h ] = array( 'host' => $h, 'count' => 1, 'anchor' => '', 'link' => 1, 'embed' => 0, 'dofollow' => 1, 'posts' => array( 1 ) );
			}
			update_option( HORSETOOLS_LINK_HOSTS, $hosts, false );
			update_option( 'horsetools_content_scan', array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 1, 'since' => '', 'total' => 1 ), false );

			// Collecting a 2001st host triggers HORSETOOLS_LINK_FULL and fails health 'links' check.
			$row = (object) array( 'ID' => 99, 'post_content' => '<a href="https://overflow-2001.test/x">Overflow</a>' );
			horsetools_link_collect( array( $row ) );
			assert_true( horsetools_link_truncated() );

			$rep = horsetools_health_report();
			$links_check = null;
			foreach ( $rep['checks'] as $c ) {
				if ( 'links' === $c['id'] ) {
					$links_check = $c;
					break;
				}
			}
			assert_same( 'fail', $links_check['status'] );

			// Rescan AJAX clears hosts & truncated flag.
			$res = ht_e2e_call_ajax( 'horsetools_scan_rescan', array( 'nonce' => wp_create_nonce( 'horsetools_scan' ) ) );
			assert_json_status( $res, true, 200 );
			assert_false( horsetools_link_truncated() );
			assert_same( array(), get_option( HORSETOOLS_LINK_HOSTS, array() ) );

			// Collector signature change triggers horsetools_scan_reset().
			horsetools_scan_batch( 25 );
			$sig1 = horsetools_scan_signature();
			add_filter(
				'horsetools_scan_collectors',
				function ( $c ) {
					$c['extra_test'] = array(
						'batch' => function () {},
						'reset' => function () {
							update_option( 'ht_extra_reset_called', 1, false );
						},
					);
					return $c;
				}
			);
			$sig2 = horsetools_scan_signature();
			assert_not_same( $sig1, $sig2 );
			horsetools_scan_batch( 25 );
			assert_same( 1, get_option( 'ht_extra_reset_called' ) );
			assert_same( $sig2, horsetools_scan_state()['sig'] );
		},
	),
	array(
		'id'      => 'F07-T2-05',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Heartbeat handles loud Telegram->email failover, increments seq on total failure without retry storm, and respects lock',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'watch-hb'   => 1,
							'woo-tele11' => 'bot-tok',
							'watch-tg'   => '999',
						),
					),
				)
			);

			// 1. Telegram 403 -> loud failover to email, hb-fallback gap reported.
			ht_e2e_mock_http(
				'https://api.telegram.org/botbot-tok/sendMessage',
				array(
					'response' => array( 'code' => 403 ),
					'body'     => json_encode( array( 'ok' => false, 'description' => 'Forbidden: bot was blocked by the user' ) ),
				)
			);
			$r1 = horsetools_hb_fire( true );
			assert_true( $r1 );
			assert_count( 1, $GLOBALS['ht_e2e_state']['mail']['sent'] );
			$mail_body = $GLOBALS['ht_e2e_state']['mail']['sent'][0]['message'];
			assert_contains( '[!] This went by email because Telegram would not send: Forbidden: bot was blocked by the user', $mail_body );

			$st1 = horsetools_hb_state();
			assert_same( 1, $st1['seq'] );
			assert_true( $st1['ok'] );
			assert_true( $st1['fell_back'] );
			$gaps1 = array_column( horsetools_watch_gaps(), 'key' );
			assert_contains( 'hb-fallback', $gaps1 );

			// 2. Both Telegram and wp_mail fail -> seq STILL advances, hb_due() becomes false (no retry loop).
			$GLOBALS['ht_e2e_state']['mail']['return'] = false;
			$r2 = horsetools_hb_fire( true );
			assert_true( is_wp_error( $r2 ) );
			assert_same( 'horsetools_hb_send', $r2->get_error_code() );
			$st2 = horsetools_hb_state();
			assert_same( 2, $st2['seq'], 'seq must increment even on send failure' );
			assert_false( $st2['ok'] );
			assert_false( horsetools_hb_due(), 'Must not stay due after failure attempt (prevents retry storm)' );
			$gaps2 = array_column( horsetools_watch_gaps(), 'key' );
			assert_contains( 'hb-fail', $gaps2 );

			// 3. horsetools_hb_lock prevents duplicate beat when due.
			$hb_opt = get_option( HORSETOOLS_HB );
			$hb_opt['sent'] = time() - ( 10 * DAY_IN_SECONDS );
			update_option( HORSETOOLS_HB, $hb_opt, false );
			assert_true( horsetools_hb_due() );
			set_transient( 'horsetools_hb_lock', 1, 300 );
			horsetools_hb_tick();
			assert_same( 2, horsetools_hb_state()['seq'], 'Lock transient must block duplicate beat' );
		},
	),
	array(
		'id'      => 'F07-T2-06',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Server-aware exposure ignores .log on Apache, flags plain .log on nginx without ABSPATH leak, and detects DB/partial salts',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'server'  => array( 'SERVER_SOFTWARE' => 'Apache/2.4.58 (Unix)' ),
				)
			);

			$log_dir = WP_CONTENT_DIR . '/horsetools-logs';
			wp_mkdir_p( $log_dir );
			file_put_contents( $log_dir . '/old-error.log', "secret\n" );
			file_put_contents( $log_dir . '/guarded.log.php', "<?php exit; ?>\nsecret\n" );

			// 1. Apache honours .htaccess -> unguarded() returns empty.
			assert_false( horsetools_htaccess_ignored() );
			assert_same( array(), horsetools_exposure_unguarded() );

			// 2. Nginx ignores .htaccess -> plain .log flagged with relative path, .php ignored.
			$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';
			assert_true( horsetools_htaccess_ignored() );
			$unguarded = horsetools_exposure_unguarded();
			assert_count( 1, $unguarded );
			assert_same( 'wp-content/horsetools-logs/old-error.log', $unguarded[0]['path'] );
			assert_not_contains( ABSPATH, $unguarded[0]['path'] );

			// 3. Salt location detection: file vs db vs partial.
			assert_same( 'file', horsetools_salt_location() );

			$GLOBALS['ht_e2e_state']['site_options']['auth_key']  = 'ht-e2e-file-salt-';
			$GLOBALS['ht_e2e_state']['site_options']['auth_salt'] = '';
			assert_same( 'partial', horsetools_salt_location(), 'One half in DB returns partial' );

			$GLOBALS['ht_e2e_state']['site_options']['auth_key']  = 'db_key_val';
			$GLOBALS['ht_e2e_state']['site_options']['auth_salt'] = 'db_salt_val';
			assert_same( 'db', horsetools_salt_location(), 'Both halves from DB returns db' );
		},
	),
	array(
		'id'      => 'F07-T2-07',
		'tier'    => 2,
		'feature' => 'F07',
		'name'    => 'Heartbeat interval clamps invalid watch-hb-days to 7 days and disabled watch-hb suppresses cron and reports hb-off gap',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'fire_admin' => true,
					'options'    => array(
						'horsetools_settings' => array(
							'watch-hb'      => 1,
							'watch-hb-days' => '9999',
						),
					),
				)
			);

			assert_same( 7 * DAY_IN_SECONDS, horsetools_hb_interval() );
			$GLOBALS['horsetools_options']['watch-hb-days'] = '0';
			assert_same( 7 * DAY_IN_SECONDS, horsetools_hb_interval() );
			$GLOBALS['horsetools_options']['watch-hb-days'] = 'bad';
			assert_same( 7 * DAY_IN_SECONDS, horsetools_hb_interval() );
			$GLOBALS['horsetools_options']['watch-hb-days'] = '14';
			assert_same( 14 * DAY_IN_SECONDS, horsetools_hb_interval() );
			$GLOBALS['horsetools_options']['watch-hb-days'] = '30';
			assert_same( 30 * DAY_IN_SECONDS, horsetools_hb_interval() );

			// Disabling watch-hb clears scheduled cron, makes hb_due false, and reports hb-off gap.
			update_option( 'horsetools_settings', array( 'watch-hb' => 0 ) );
			assert_false( horsetools_hb_enabled() );
			assert_false( horsetools_hb_due() );
			assert_false( wp_next_scheduled( 'horsetools_heartbeat_cron' ) );

			$mail_before = count( $GLOBALS['ht_e2e_state']['mail']['sent'] );
			$http_before = count( $GLOBALS['ht_e2e_state']['http_log'] );
			do_action( 'horsetools_heartbeat_cron' );
			assert_same( $mail_before, count( $GLOBALS['ht_e2e_state']['mail']['sent'] ) );
			assert_same( $http_before, count( $GLOBALS['ht_e2e_state']['http_log'] ) );

			$gaps = array_column( horsetools_watch_gaps(), 'key' );
			assert_contains( 'hb-off', $gaps );
		},
	),
);
