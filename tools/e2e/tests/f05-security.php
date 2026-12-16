<?php
/**
 * Horse Tools E2E — Feature F05: Security Hardening & Login Protection.
 *
 * Covers inc/scuri.php, inc/2fa.php, main/security.php, and main/page/2scuri.php.
 * PHP 7.3.4 compatible.
 */

if ( ! function_exists( 'ht_e2e_f05_exit_subrequest' ) ) {
	/**
	 * Run a child PHP request that tolerates raw `exit;` calls (e.g. horsetools_2fa_prompt() + exit;),
	 * persisting $GLOBALS['ht_e2e_state'] and returning captured stdout via shutdown handler.
	 *
	 * @param array  $boot_config
	 * @param string $php_code
	 * @return array{output:string,error:?string}
	 */
	function ht_e2e_f05_exit_subrequest( array $boot_config, $php_code ) {
		$state      = $GLOBALS['ht_e2e_state'];
		$sandbox    = $state['sandbox_dir'];
		$state_file = $sandbox . '/ht-f05-state-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
		$boot_file  = $sandbox . '/ht-f05-boot-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
		$exec_file  = $sandbox . '/ht-f05-run-' . str_replace( '.', '', uniqid( '', true ) ) . '.php';

		$persist_keys = array(
			'sandbox_dir', 'options', 'site_options', 'transients', 'site_transients',
			'posts', 'next_post_id', 'post_meta', 'terms', 'term_taxonomy', 'object_terms',
			'next_term_id', 'comments', 'next_comment_id', 'users', 'user_meta', 'next_user_id',
			'wpdb_tables', 'cron', 'mail', 'http_log', 'cookies_set', 'rewrite_rules',
			'rewrite_flushed', 'query_vars', 'current_user_id', 'is_multisite', 'is_super_admin',
			'caps_override', 'dns_mock',
		);
		$snapshot = array();
		foreach ( $persist_keys as $k ) {
			$snapshot[ $k ] = $state[ $k ];
		}
		$snapshot['http_routes'] = isset( $boot_config['http_routes'] ) ? $boot_config['http_routes'] : array();
		file_put_contents( $state_file, serialize( $snapshot ) );
		file_put_contents( $boot_file, serialize( $boot_config ) );

		$shim_path = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$runner_php = "<?php\n"
			. "define('HT_E2E_IN_SUBREQUEST', true);\n"
			. "require_once " . var_export( $shim_path, true ) . ";\n"
			. "\$snap = unserialize(file_get_contents(" . var_export( $state_file, true ) . "));\n"
			. "\$boot = unserialize(file_get_contents(" . var_export( $boot_file, true ) . "));\n"
			. "\$boot['sandbox_dir'] = \$snap['sandbox_dir'];\n"
			. "ht_e2e_reset_wp(\$boot);\n"
			. "foreach (\$snap as \$k => \$v) { \$GLOBALS['ht_e2e_state'][\$k] = \$v; }\n"
			. "if (!empty(\$boot['options']) && is_array(\$boot['options'])) {\n"
			. "  foreach (\$boot['options'] as \$ok => \$ov) { \$GLOBALS['ht_e2e_state']['options'][\$ok] = \$ov; }\n"
			. "}\n"
			. "if (!empty(\$boot['context']) && is_array(\$boot['context'])) {\n"
			. "  foreach (\$boot['context'] as \$ck => \$cv) { \$GLOBALS['ht_e2e_state']['context'][\$ck] = \$cv; }\n"
			. "}\n"
			. "if (!empty(\$boot['server']) && is_array(\$boot['server'])) {\n"
			. "  foreach (\$boot['server'] as \$sk => \$sv) { \$_SERVER[\$sk] = \$sv; }\n"
			. "}\n"
			. "if (!empty(\$boot['post']) && is_array(\$boot['post'])) { \$_POST = \$boot['post']; }\n"
			. "if (!empty(\$boot['get']) && is_array(\$boot['get'])) { \$_GET = \$boot['get']; }\n"
			. "if (!empty(\$boot['cookie']) && is_array(\$boot['cookie'])) { \$_COOKIE = \$boot['cookie']; }\n"
			. "\$_REQUEST = array_merge(\$_GET, \$_POST);\n"
			. "if (array_key_exists('current_user_id', \$boot)) { \$GLOBALS['ht_e2e_state']['current_user_id'] = (int)\$boot['current_user_id']; }\n"
			. "\$GLOBALS['current_user'] = wp_get_current_user();\n"
			. "\$boot['reset'] = false;\n"
			. "ht_e2e_boot_plugin(\$boot);\n"
			. "\$__err = null;\n"
			. "\$__persist_keys = " . var_export( $persist_keys, true ) . ";\n"
			. "\$__state_file = " . var_export( $state_file, true ) . ";\n"
			. "ob_start();\n"
			. "register_shutdown_function(function() use (\$__persist_keys, \$__state_file, &\$__err) {\n"
			. "  \$out = '';\n"
			. "  while (ob_get_level() > 0) { \$out = ob_get_clean() . \$out; }\n"
			. "  \$out_snap = array();\n"
			. "  foreach (\$__persist_keys as \$pk) { \$out_snap[\$pk] = \$GLOBALS['ht_e2e_state'][\$pk]; }\n"
			. "  file_put_contents(\$__state_file, serialize(\$out_snap));\n"
			. "  echo '__HT_F05_EXIT__' . json_encode(array('output' => \$out, 'error' => \$__err, 'last_response' => \$GLOBALS['ht_e2e_state']['last_response']));\n"
			. "});\n"
			. "try {\n"
			. "  (function() {\n" . $php_code . "\n  })();\n"
			. "} catch (Throwable \$e) {\n"
			. "  \$__err = get_class(\$e) . ': ' . \$e->getMessage();\n"
			. "}\n";

		file_put_contents( $exec_file, $runner_php );

		$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
		$cmd     = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin )
			. ' ' . escapeshellarg( $exec_file );
		$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$proc    = proc_open(
			$cmd,
			array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes,
			HORSETOOLS_REPO_ROOT,
			null,
			$opts
		);
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$exit_code = proc_close( $proc );

		$updated = @unserialize( (string) @file_get_contents( $state_file ) );
		if ( is_array( $updated ) ) {
			foreach ( $updated as $k => $v ) {
				$GLOBALS['ht_e2e_state'][ $k ] = $v;
			}
			$GLOBALS['current_user'] = wp_get_current_user();
		}
		@unlink( $state_file );
		@unlink( $boot_file );
		@unlink( $exec_file );

		$pos = strpos( $stdout, '__HT_F05_EXIT__' );
		if ( false === $pos ) {
			throw new RuntimeException( "F05 exit-subrequest failed (exit={$exit_code}): stdout={$stdout} stderr={$stderr}" );
		}
		$payload = json_decode( substr( $stdout, $pos + 15 ), true );
		if ( ! is_array( $payload ) ) {
			throw new RuntimeException( "F05 exit-subrequest invalid JSON: {$stdout}" );
		}
		return $payload;
	}
}

return array(
	/* =====================================================================
	 * TIER 1: Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F05-T1-01',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'Settings save via scope merge activates DISALLOW_FILE_EDIT, REST/XML-RPC/feed/generator hardening while preserving sibling keys',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-security-options',
					),
					'options' => array(
						'horsetools_settings' => array(
							'speed-off1' => '1',
							'scuri-off3' => '1',
						),
					),
				)
			);

			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			$resp  = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => $nonce,
					'_wp_http_referer'    => 'https://example.test/wp-admin/admin.php?page=horsetools-security-options',
					'horsetools_settings' => array(
						'__ht_scope'      => 'scuri,scuri-fileedit1,scuri-off1,scuri-off2,scuri-off3,scuri-off4,scuri-off6,scuri-verof2',
						'scuri'           => '1',
						'scuri-fileedit1' => '1',
						'scuri-off1'      => '1',
						'scuri-off2'      => '1',
						'scuri-off4'      => '1',
						'scuri-off6'      => '1',
						'scuri-verof2'    => '1',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved = get_option( 'horsetools_settings' );
			assert_same( '1', $saved['speed-off1'], 'Sibling key outside scope must survive save' );
			assert_false( array_key_exists( 'scuri-off3', $saved ), 'Unchecked key inside scope must be removed' );
			assert_same( '1', $saved['scuri-fileedit1'] );

			// Boot a visitor subrequest with the newly saved options.
			$sub = ht_e2e_subrequest(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
				),
				'
				if ( ! function_exists( "__return_false" ) ) {
					function __return_false() { return false; }
				}
				if ( ! function_exists( "__return_empty_string" ) ) {
					function __return_empty_string() { return ""; }
				}
				$rest_anon = apply_filters("rest_authentication_errors", null);
				wp_set_current_user(1);
				$rest_auth = apply_filters("rest_authentication_errors", null);
				wp_set_current_user(0);

				$feed_status = null;
				try {
					do_action("do_feed_rss2");
				} catch (HtE2EDieException $e) {
					$feed_status = $e->status;
				}

				$headers = apply_filters("wp_headers", array("X-Pingback" => "https://example.test/xmlrpc.php", "Content-Type" => "text/html"));

				return array(
					"file_edit"   => defined("DISALLOW_FILE_EDIT") ? DISALLOW_FILE_EDIT : null,
					"rest_anon"   => is_wp_error($rest_anon) ? array("code" => $rest_anon->get_error_code(), "data" => $rest_anon->get_error_data()) : null,
					"rest_auth"   => $rest_auth,
					"xmlrpc_en"   => apply_filters("xmlrpc_enabled", true),
					"xmlrpc_cls"  => apply_filters("wp_xmlrpc_server_class", "wp_xmlrpc_server"),
					"generator"   => apply_filters("the_generator", "<meta name=\"generator\" content=\"WordPress 6.6\" />"),
					"feed_status" => $feed_status,
					"headers"     => $headers,
				);
				'
			);
			$r = $sub['result'];
			assert_true( $r['file_edit'], 'DISALLOW_FILE_EDIT must be defined true' );
			assert_same( 'rest_not_logged_in', $r['rest_anon']['code'] );
			assert_same( 401, $r['rest_anon']['data']['status'] );
			assert_same( null, $r['rest_auth'], 'Logged-in user passes rest_authentication_errors' );
			assert_false( $r['xmlrpc_en'], 'xmlrpc_enabled must be false' );
			assert_false( $r['xmlrpc_cls'], 'wp_xmlrpc_server_class must be false' );
			assert_same( '', $r['generator'], 'the_generator must be empty' );
			assert_same( 410, $r['feed_status'], 'Disabled RSS2 feed must return 410' );
			assert_false( array_key_exists( 'X-Pingback', $r['headers'] ), 'X-Pingback header stripped' );
			assert_same( 'text/html', $r['headers']['Content-Type'] );
		},
	),
	array(
		'id'      => 'F05-T1-02',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'Login attempt limiter locks out direct IP after max failures, emails admin, and resets via AJAX and wp_login',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'server'  => array( 'REMOTE_ADDR' => '203.0.113.50' ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'            => 1,
							'scuri-login1'     => 1,
							'scuri-login-max'  => 3,
							'scuri-login-mins' => 15,
							'scuri-login-unit' => 'hours',
							'scuri-login-mail' => 1,
						),
					),
				)
			);

			do_action( 'wp_login_failed', 'admin' );
			do_action( 'wp_login_failed', 'admin' );
			// Before 3rd failure, login is not locked yet.
			$pre = apply_filters( 'authenticate', null, 'admin', 'pw' );
			assert_same( null, $pre );

			// 3rd failure triggers lockout and mail alert.
			do_action( 'wp_login_failed', 'admin' );
			$locked = apply_filters( 'authenticate', null, 'admin', 'pw' );
			assert_true( is_wp_error( $locked ), 'Must return WP_Error on lockout' );
			assert_same( 'horsetools_locked', $locked->get_error_code() );

			$idx = get_option( 'horsetools_lla_index', array() );
			assert_array_has_key( '203.0.113.50', $idx );
			assert_count( 1, $GLOBALS['ht_e2e_state']['mail']['sent'], 'Admin lockout email sent' );
			assert_contains( '203.0.113.50', $GLOBALS['ht_e2e_state']['mail']['sent'][0]['message'] );

			// Admin resets all lockouts via AJAX.
			wp_set_current_user( 1 );
			$resp = ht_e2e_call_ajax(
				'horsetools_lla_reset',
				array( 'nonce' => wp_create_nonce( 'horsetools_lla' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_false( get_option( 'horsetools_lla_index', false ), 'Lockout index cleared' );

			$after_reset = apply_filters( 'authenticate', null, 'admin', 'pw' );
			assert_same( null, $after_reset, 'Authenticate allowed after reset' );

			// Partial failures cleared upon successful wp_login.
			do_action( 'wp_login_failed', 'admin' );
			do_action( 'wp_login_failed', 'admin' );
			do_action( 'wp_login', 'admin', get_user_by( 'id', 1 ) );
			assert_false( get_transient( 'horsetools_lla_' . md5( '203.0.113.50' ) ), 'Transient cleared on wp_login' );
			do_action( 'wp_login_failed', 'admin' );
			assert_same( null, apply_filters( 'authenticate', null, 'admin', 'pw' ), 'Counter restarted from 0 after wp_login' );
		},
	),
	array(
		'id'      => 'F05-T1-03',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'Login security question renders on login_form and matches Vietnamese UTF-8 case/NFC/whitespace variants',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'pagenow' => 'wp-login.php',
					'options' => array(
						'horsetools_settings' => array(
							'scuri'      => 1,
							'scuri-lq1'  => 1,
							'scuri-lq-q' => 'Biệt danh của bạn?',
							'scuri-lq-a' => 'Đào   Đỏ',
						),
					),
				)
			);

			ob_start();
			do_action( 'login_form' );
			$form_html = ob_get_clean();
			assert_contains( 'name="horsetools_lq"', $form_html );
			assert_contains( 'Biệt danh của bạn?', $form_html );

			$admin = get_user_by( 'id', 1 );

			// Lowercase + extra spaces.
			$_POST['horsetools_lq'] = '  đào  đỏ  ';
			assert_same( $admin, apply_filters( 'authenticate', $admin, 'admin', 'pw' ) );

			// Uppercase.
			$_POST['horsetools_lq'] = 'ĐÀO ĐỎ';
			assert_same( $admin, apply_filters( 'authenticate', $admin, 'admin', 'pw' ) );

			// NFD decomposed combining marks when ext-intl Normalizer is available.
			if ( class_exists( 'Normalizer' ) ) {
				$_POST['horsetools_lq'] = Normalizer::normalize( 'đào đỏ', Normalizer::FORM_D );
				assert_same( $admin, apply_filters( 'authenticate', $admin, 'admin', 'pw' ), 'NFD decomposed Vietnamese input must match NFC stored answer' );
			}
		},
	),
	array(
		'id'      => 'F05-T1-04',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'TOTP 2FA enrollment, login interruption, TOTP verification, and 30-day trusted device cookie',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => true ),
					'current_user_id' => 1,
					'options'         => array(
						'horsetools_settings' => array(
							'scuri'      => 1,
							'scuri-2fa1' => 1,
						),
					),
				)
			);

			$admin = get_user_by( 'id', 1 );

			// 1. Render user profile to generate pending secret.
			ob_start();
			do_action( 'show_user_profile', $admin );
			$profile_html = ob_get_clean();
			assert_contains( 'id="ht-2fa-qr"', $profile_html );
			$pending = (string) get_user_meta( 1, '_horsetools_2fa_pending', true );
			assert_true( strlen( $pending ) >= 16, 'Pending TOTP secret generated' );

			// 2. Submit valid TOTP code on personal_options_update to enroll.
			$_POST = array(
				'horsetools_2fa_nonce'   => wp_create_nonce( 'horsetools_2fa_1' ),
				'horsetools_2fa_confirm' => horsetools_2fa_code( $pending ),
			);
			$_REQUEST = $_POST;
			do_action( 'personal_options_update', 1 );

			assert_true( horsetools_2fa_enabled( 1 ), '2FA enabled after valid confirm code' );
			assert_same( $pending, horsetools_2fa_secret( 1 ) );
			assert_same( '', (string) get_user_meta( 1, '_horsetools_2fa_pending', true ), 'Pending meta cleared' );
			$backup_hashes = get_user_meta( 1, '_horsetools_2fa_backup', true );
			assert_count( 10, $backup_hashes, '10 hashed backup codes stored' );
			$fresh_codes = get_transient( 'horsetools_2fa_show_1' );
			assert_count( 10, $fresh_codes, '10 plain backup codes queued for one-time display' );

			// 3. Password login triggers wp_login -> horsetools_2fa_after_login clears cookie & prompts for code.
			$sub = ht_e2e_f05_exit_subrequest(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 1,
					'post'            => array( 'redirect_to' => 'https://example.test/wp-admin/', 'rememberme' => '1' ),
				),
				'
				$u = get_user_by("id", 1);
				wp_set_auth_cookie(1, true);
				do_action("wp_login", $u->user_login, $u);
				'
			);
			assert_contains( 'name="horsetools_2fa_code"', $sub['output'] );
			assert_contains( 'name="horsetools_2fa_pending"', $sub['output'] );
			$last_cookie = end( $GLOBALS['ht_e2e_state']['cookies_set'] );
			assert_true( ! empty( $last_cookie['cleared'] ), 'Auth cookie must be cleared pending 2FA' );

			// Extract pending token from rendered form.
			assert_true( 1 === preg_match( '/name="horsetools_2fa_pending" value="([^"]+)"/', $sub['output'], $m ), 'Pending token present in form' );
			$pending_tok = html_entity_decode( $m[1], ENT_QUOTES );

			// 4. Verify TOTP code + trust device via login_form_horsetools_2fa.
			$GLOBALS['ht_e2e_state']['cookies_set'] = array();
			$_POST = array(
				'horsetools_2fa_pending' => $pending_tok,
				'horsetools_2fa_code'    => horsetools_2fa_code( horsetools_2fa_secret( 1 ) ),
				'horsetools_2fa_trust'   => '1',
				'redirect_to'            => 'https://example.test/wp-admin/',
			);
			$redir = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
			assert_contains( '/wp-admin/', $redir->location );
			$auth_cookie = end( $GLOBALS['ht_e2e_state']['cookies_set'] );
			assert_same( 1, $auth_cookie['user_id'], 'Auth cookie issued after 2FA verify' );

			// 5. Simulate valid trusted device cookie -> second_factor_due returns false.
			$exp = time() + 30 * DAY_IN_SECONDS;
			$sig = horsetools_2fa_sign( '2fa-trust|1|' . $exp . '|' . horsetools_2fa_trust_secret( 1 ) );
			$_COOKIE['horsetools_2fa_trust'] = '1|' . $exp . '|' . $sig;
			assert_true( horsetools_2fa_device_trusted( 1 ), 'Trusted device cookie accepted' );
			assert_false( horsetools_2fa_second_factor_due( 1 ), '2FA not due when trusted device cookie valid' );
		},
	),
	array(
		'id'      => 'F05-T1-05',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => '2FA single-use backup code and email/Telegram recovery code flows succeed end-to-end',
		'fn'      => function () {
			$codes = array( 'aa11bb22', 'cc33dd44' );
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 1,
					'options'         => array(
						'horsetools_settings' => array(
							'scuri'           => 1,
							'scuri-2fa1'      => 1,
							'scuri-2fa-email' => 1,
							'scuri-2fa-tg'    => 1,
							'woo-tele11'      => 'bot-token-123',
						),
					),
				)
			);
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			update_user_meta( 1, '_horsetools_2fa_secret', horsetools_2fa_new_secret() );
			horsetools_2fa_store_backup( 1, $codes );
			update_user_meta( 1, '_horsetools_2fa_tg_chat', '555666777' );

			$tok = horsetools_2fa_pending_token( 1 );

			// 1. Backup code works once, then fails on replay.
			$_POST = array(
				'horsetools_2fa_pending' => $tok,
				'horsetools_2fa_code'    => 'aa11bb22',
				'redirect_to'            => 'https://example.test/wp-admin/',
			);
			$redir = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
			assert_contains( '/wp-admin/', $redir->location );

			// Replay same backup code -> rejected with error message in prompt.
			$replay = ht_e2e_f05_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false ),
					'post'    => array(
						'horsetools_2fa_pending' => $tok,
						'horsetools_2fa_code'    => 'aa11bb22',
					),
				),
				'do_action("login_form_horsetools_2fa");'
			);
			assert_contains( 'Invalid code', $replay['output'] );

			// 2. Email recovery sends 6-digit code accepted by login_form_horsetools_2fa.
			$email_step = ht_e2e_f05_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false ),
					'post'    => array( 'horsetools_2fa_pending' => $tok ),
				),
				'do_action("login_form_horsetools_2fa_email");'
			);
			assert_contains( 'A one-time code has been sent', $email_step['output'] );
			assert_count( 1, $GLOBALS['ht_e2e_state']['mail']['sent'] );
			assert_true( 1 === preg_match( '/\b(\d{6})\b/', $GLOBALS['ht_e2e_state']['mail']['sent'][0]['message'], $em ) );

			$_POST = array(
				'horsetools_2fa_pending' => $tok,
				'horsetools_2fa_code'    => $em[1],
				'redirect_to'            => 'https://example.test/wp-admin/',
			);
			assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
			assert_false( get_transient( 'horsetools_2fa_rec_1' ), 'Email recovery code consumed' );

			// 3. Telegram recovery sends 6-digit code via Telegram API and is accepted.
			$tg_step = ht_e2e_f05_exit_subrequest(
				array(
					'context'     => array( 'is_admin' => false ),
					'post'        => array( 'horsetools_2fa_pending' => $tok ),
					'http_routes' => array(
						array(
							'api.telegram.org/bot',
							array(
								'response' => array( 'code' => 200 ),
								'body'     => json_encode( array( 'ok' => true ) ),
							),
						),
					),
				),
				'do_action("login_form_horsetools_2fa_tg");'
			);
			assert_contains( 'A one-time code has been sent', $tg_step['output'] );
			$tg_log = end( $GLOBALS['ht_e2e_state']['http_log'] );
			assert_contains( '/sendMessage', $tg_log['url'] );
			assert_same( '555666777', $tg_log['args']['body']['chat_id'] );
			assert_true( 1 === preg_match( '/\b(\d{6})\b/', $tg_log['args']['body']['text'], $tm ) );

			$_POST = array(
				'horsetools_2fa_pending' => $tok,
				'horsetools_2fa_code'    => $tm[1],
				'redirect_to'            => 'https://example.test/wp-admin/',
			);
			assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
		},
	),
	array(
		'id'      => 'F05-T1-06',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'User enumeration protection blocks ?author=N, hides REST users & oEmbed authors, and preserves lq/recaptcha login errors',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'scuri'       => 1,
							'scuri-enum1' => 1,
						),
					),
				)
			);

			// 1. ?author=1 redirects 301 to home_url('/').
			$_GET['author'] = '1';
			$redir = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $redir->status );
			assert_same( 'https://example.test/', $redir->location );

			// 2. REST endpoints stripped for anon, preserved for logged-in user.
			$routes = array(
				'/wp/v2/posts'               => array( 'cb' => 'posts' ),
				'/wp/v2/users'               => array( 'cb' => 'users' ),
				'/wp/v2/users/(?P<id>[\d]+)' => array( 'cb' => 'user' ),
			);
			$anon_routes = apply_filters( 'rest_endpoints', $routes );
			assert_false( array_key_exists( '/wp/v2/users', $anon_routes ) );
			assert_false( array_key_exists( '/wp/v2/users/(?P<id>[\d]+)', $anon_routes ) );
			assert_array_has_key( '/wp/v2/posts', $anon_routes );

			wp_set_current_user( 1 );
			$auth_routes = apply_filters( 'rest_endpoints', $routes );
			assert_array_has_key( '/wp/v2/users', $auth_routes );
			wp_set_current_user( 0 );

			// 3. oEmbed strips author_url and author_name.
			$oembed = apply_filters(
				'oembed_response_data',
				array(
					'title'       => 'Post',
					'author_url'  => 'https://example.test/author/admin/',
					'author_name' => 'Admin',
				)
			);
			assert_false( array_key_exists( 'author_url', $oembed ) );
			assert_false( array_key_exists( 'author_name', $oembed ) );
			assert_same( 'Post', $oembed['title'] );

			// 4. login_errors masks generic errors but preserves lq & recaptcha errors.
			unset( $GLOBALS['horsetools_lq_failed'], $GLOBALS['horsetools_recaptcha_failed'] );
			$masked = apply_filters( 'login_errors', 'Invalid password for user admin.' );
			assert_not_contains( 'admin', $masked );

			$GLOBALS['horsetools_lq_failed'] = true;
			assert_same( 'Wrong answer to the security question.', apply_filters( 'login_errors', 'Wrong answer to the security question.' ) );
			unset( $GLOBALS['horsetools_lq_failed'] );

			$GLOBALS['horsetools_recaptcha_failed'] = true;
			assert_same( 'reCAPTCHA did not run.', apply_filters( 'login_errors', 'reCAPTCHA did not run.' ) );
		},
	),
	array(
		'id'      => 'F05-T1-07',
		'tier'    => 1,
		'feature' => 'F05',
		'name'    => 'Privacy scanner discovers external hosts and Google Fonts rewrite replaces enqueued font URLs and strips hints',
		'fn'      => function () {
			if ( ! class_exists( 'WP_Styles', false ) ) {
				eval( 'class WP_Styles extends WP_Scripts {}' );
			}
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'        => 1,
							'scuri-gfont1' => 1,
						),
					),
				)
			);

			// 1. Privacy scan via AJAX against mocked homepage HTML.
			ht_e2e_mock_http(
				'https://example.test/',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><head>'
						. '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400&display=swap">'
						. '<script src="https://www.google-analytics.com/analytics.js"></script>'
						. '<link rel="stylesheet" href="https://example.test/wp-content/themes/t/style.css">'
						. '</head></html>',
				)
			);

			$scan = ht_e2e_call_ajax(
				'horsetools_privacy_scan',
				array( 'nonce' => wp_create_nonce( 'horsetools_privacy' ) )
			);
			assert_json_status( $scan, true, 200 );
			assert_same( 1, $scan['data']['gfonts'] );
			assert_same( 2, $scan['data']['total'], 'Same-origin example.test excluded; 2 external hosts reported' );

			$seen = get_option( 'horsetools_gfont_seen', array() );
			$font_url = 'https://fonts.googleapis.com/css2?family=Inter:wght@400&display=swap';
			assert_contains( $font_url, $seen );

			// 2. Seed localised font map and verify WP_Styles rewrite + resource hints filtering.
			$norm = horsetools_gfont_normalise_url( $font_url );
			update_option( 'horsetools_gfont_local', array( $norm => 'inter-local.css' ), false );
			update_option( 'horsetools_gfont_ver', 3, false );

			$GLOBALS['wp_styles'] = new WP_Styles();
			$GLOBALS['wp_styles']->add( 'theme-inter', $font_url, array( 'other-dep' ) );
			$GLOBALS['wp_styles']->add( 'theme-main', 'https://example.test/style.css', array() );

			do_action( 'wp_enqueue_scripts' );
			$rewritten = $GLOBALS['wp_styles']->registered['theme-inter'];
			assert_contains( '/uploads/horsetools-gfonts/inter-local.css?v=3', $rewritten->src );
			assert_same( array(), $rewritten->deps );
			assert_same( 'https://example.test/style.css', $GLOBALS['wp_styles']->registered['theme-main']->src );

			$hints = apply_filters(
				'wp_resource_hints',
				array(
					'https://fonts.googleapis.com',
					array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' => 'anonymous' ),
					'https://cdn.example.test',
				),
				'preconnect'
			);
			assert_count( 1, $hints );
			assert_contains( 'https://cdn.example.test', $hints );
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F05-T2-01',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'F05 AJAX endpoints enforce capability before nonce and return 403 JSON on cap or nonce failure',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'      => 1,
							'scuri-2fa1' => 1,
						),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f05', 'role' => 'subscriber' ) );

			// 1. Privileged endpoints: subscriber with VALID nonce (and bad nonce) must get 403 JSON.
			$priv = array(
				'horsetools_lla_reset'       => 'horsetools_lla',
				'horsetools_privacy_scan'    => 'horsetools_privacy',
				'horsetools_gfonts_localise' => 'horsetools_privacy',
			);
			foreach ( $priv as $action => $nonce_action ) {
				wp_set_current_user( $sub_id );
				$sub_valid_nonce = wp_create_nonce( $nonce_action );
				$r_cap = ht_e2e_call_ajax( $action, array( 'nonce' => $sub_valid_nonce ) );
				assert_json_status( $r_cap, false, 403, "Subscriber must get 403 JSON on {$action}" );

				$r_cap_bad = ht_e2e_call_ajax( $action, array( 'nonce' => 'bad' ) );
				assert_json_status( $r_cap_bad, false, 403, "Cap check must precede nonce check on {$action}" );

				wp_set_current_user( 1 );
				$r_nonce = ht_e2e_call_ajax( $action, array( 'nonce' => 'invalid_nonce' ) );
				assert_json_status( $r_nonce, false, 403, "Admin bad nonce must return 403 JSON on {$action}" );

				assert_same( $r_cap['data'], $r_cap_bad['data'], "Cap error payload must match regardless of nonce on {$action}" );
				assert_not_same( $r_nonce['data'], $r_cap_bad['data'], "Cap failure payload must differ from nonce failure payload (cap must precede nonce) on {$action}" );
			}

			// 2. horsetools_2fa_getchat: logged-out -> 403 JSON (auth check precedes nonce); logged-in bad nonce -> 403 JSON.
			wp_set_current_user( 0 );
			$r_anon = ht_e2e_call_ajax( 'horsetools_2fa_getchat', array( 'nonce' => wp_create_nonce( 'horsetools_2fa_getchat' ) ) );
			assert_json_status( $r_anon, false, 403, 'Logged-out user must get 403 JSON on horsetools_2fa_getchat' );

			$r_anon_bad = ht_e2e_call_ajax( 'horsetools_2fa_getchat', array( 'nonce' => 'bad' ) );
			assert_json_status( $r_anon_bad, false, 403, 'Logged-out auth check must precede nonce check on horsetools_2fa_getchat' );

			wp_set_current_user( $sub_id );
			$r_sub_bad = ht_e2e_call_ajax( 'horsetools_2fa_getchat', array( 'nonce' => 'bad' ) );
			assert_json_status( $r_sub_bad, false, 403, 'Bad nonce must get 403 JSON on horsetools_2fa_getchat' );

			assert_same( $r_anon['data'], $r_anon_bad['data'], 'Logged-out error payload must match regardless of nonce on horsetools_2fa_getchat' );
			assert_not_same( $r_sub_bad['data'], $r_anon_bad['data'], 'Auth failure payload must differ from nonce failure payload on horsetools_2fa_getchat' );
		},
	),
	array(
		'id'      => 'F05-T2-02',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'Proxy IP spoofing is blocked when scuri-login-proxy is off, validated when on, and login limits are clamped',
		'fn'      => function () {
			// 1. Proxy OFF: forged headers ignored, uses REMOTE_ADDR.
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'server'  => array(
						'REMOTE_ADDR'           => '203.0.113.10',
						'HTTP_X_FORWARDED_FOR'  => '198.51.100.99',
						'HTTP_CF_CONNECTING_IP' => '198.51.100.88',
					),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'            => 1,
							'scuri-login1'     => 1,
							'scuri-login-max'  => 2,
						),
					),
				)
			);
			assert_same( '203.0.113.10', horsetools_login_ip() );
			do_action( 'wp_login_failed', 'admin' );
			do_action( 'wp_login_failed', 'admin' );
			assert_array_has_key( '203.0.113.10', get_option( 'horsetools_lla_index', array() ) );
			assert_false( array_key_exists( '198.51.100.88', get_option( 'horsetools_lla_index', array() ) ) );

			// 2. Proxy ON: takes first valid IP; falls back to REMOTE_ADDR if header value invalid.
			$GLOBALS['horsetools_options']['scuri-login-proxy'] = 1;
			unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
			$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77, 10.0.0.1';
			assert_same( '198.51.100.77', horsetools_login_ip() );

			$_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip, 198.51.100.77';
			assert_same( '203.0.113.10', horsetools_login_ip(), 'Invalid first IP in forwarded header falls back to REMOTE_ADDR' );

			// 3. Sanitizer clamping for scuri-login-max (1..50) and scuri-login-mins (1..1440).
			$clamped_low = horsetools_sanitize_main(
				array(
					'scuri-login-max'  => '0',
					'scuri-login-mins' => '-5',
				)
			);
			assert_same( 1, (int) $clamped_low['scuri-login-max'] );
			assert_same( 1, (int) $clamped_low['scuri-login-mins'] );

			$clamped_high = horsetools_sanitize_main(
				array(
					'scuri-login-max'  => '999',
					'scuri-login-mins' => '9999',
				)
			);
			assert_same( 50, (int) $clamped_high['scuri-login-max'] );
			assert_same( 1440, (int) $clamped_high['scuri-login-mins'] );
		},
	),
	array(
		'id'      => 'F05-T2-03',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'Security question rejects empty or diacritic-stripped answers on wp-login.php and bypasses XML-RPC/page loads',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'pagenow' => 'wp-login.php',
					'options' => array(
						'horsetools_settings' => array(
							'scuri'      => 1,
							'scuri-lq1'  => 1,
							'scuri-lq-q' => 'Tên?',
							'scuri-lq-a' => 'Đào',
						),
					),
				)
			);
			$admin = get_user_by( 'id', 1 );

			// 1. Empty answer rejected + global flag set.
			unset( $_POST['horsetools_lq'], $GLOBALS['horsetools_lq_failed'] );
			$err_empty = apply_filters( 'authenticate', $admin, 'admin', 'pw' );
			assert_true( is_wp_error( $err_empty ) );
			assert_same( 'horsetools_lq', $err_empty->get_error_code() );
			assert_true( ! empty( $GLOBALS['horsetools_lq_failed'] ) );

			// 2. Diacritic-stripped 'dao' must NOT match 'Đào'.
			unset( $GLOBALS['horsetools_lq_failed'] );
			$_POST['horsetools_lq'] = 'dao';
			$err_nodiac = apply_filters( 'authenticate', $admin, 'admin', 'pw' );
			assert_true( is_wp_error( $err_nodiac ) );
			assert_same( 'horsetools_lq', $err_nodiac->get_error_code() );

			// 3. Empty $username (page load) skips check.
			assert_same( null, apply_filters( 'authenticate', null, '', '' ) );

			// 4. Non-wp-login.php (e.g. xmlrpc.php) bypasses security question check.
			$GLOBALS['pagenow'] = 'xmlrpc.php';
			assert_same( $admin, apply_filters( 'authenticate', $admin, 'admin', 'pw' ) );
		},
	),
	array(
		'id'      => 'F05-T2-04',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => '2FA enforces pending token integrity, 10-failure cap, XML-RPC block, admin reset, and password-change cookie invalidation',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => true ),
					'current_user_id' => 1,
					'options'         => array(
						'horsetools_settings' => array(
							'scuri'      => 1,
							'scuri-2fa1' => 1,
						),
					),
				)
			);
			$sub_id = wp_insert_user( array( 'user_login' => 'bob2fa', 'user_pass' => wp_hash_password( 'pw1' ), 'role' => 'subscriber' ) );
			$secret = horsetools_2fa_new_secret();
			update_user_meta( $sub_id, '_horsetools_2fa_enabled', 1 );
			update_user_meta( $sub_id, '_horsetools_2fa_secret', $secret );
			update_user_meta( $sub_id, '_horsetools_2fa_backup', array( wp_hash_password( '11223344' ) ) );

			// 1. Tampered and expired pending tokens redirect to wp_login_url().
			$_POST = array( 'horsetools_2fa_pending' => $sub_id . '|' . ( time() + 300 ) . '|forgedsig' );
			$r_tamp = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
			assert_contains( 'wp-login.php', $r_tamp->location );

			$_GET['ht2fa'] = $sub_id . '|' . ( time() - 10 ) . '|' . horsetools_2fa_sign( '2fa-pending|' . $sub_id . '|' . ( time() - 10 ) );
			$r_exp = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa_start' );
				}
			);
			assert_contains( 'wp-login.php', $r_exp->location );

			// 2. 10 failed attempts reject even a valid TOTP code.
			set_transient( 'horsetools_2fa_fail_' . $sub_id, 10, 900 );
			$_POST = array(
				'horsetools_2fa_pending' => horsetools_2fa_pending_token( $sub_id ),
				'horsetools_2fa_code'    => horsetools_2fa_code( $secret ),
			);
			$r_cap = assert_throws(
				HtE2ERedirectException::class,
				function () {
					do_action( 'login_form_horsetools_2fa' );
				}
			);
			assert_contains( 'wp-login.php', $r_cap->location );
			assert_same( array(), $GLOBALS['ht_e2e_state']['cookies_set'], 'No auth cookie issued after brute-force cap' );

			// 3. Trusted device cookie becomes invalid when user_pass changes.
			$exp = time() + 30 * DAY_IN_SECONDS;
			$sig = horsetools_2fa_sign( '2fa-trust|' . $sub_id . '|' . $exp . '|' . horsetools_2fa_trust_secret( $sub_id ) );
			$_COOKIE['horsetools_2fa_trust'] = $sub_id . '|' . $exp . '|' . $sig;
			assert_true( horsetools_2fa_device_trusted( $sub_id ) );
			$GLOBALS['ht_e2e_state']['users'][ $sub_id ]->user_pass = wp_hash_password( 'new-pw2' );
			assert_false( horsetools_2fa_device_trusted( $sub_id ), 'Password change must invalidate trusted device cookie' );

			// 4. XMLRPC_REQUEST blocks 2FA-enabled user at authenticate.
			if ( ! defined( 'XMLRPC_REQUEST' ) ) {
				define( 'XMLRPC_REQUEST', true );
			}
			$xml_err = apply_filters( 'authenticate', get_user_by( 'id', $sub_id ), 'bob2fa', 'new-pw2' );
			assert_true( is_wp_error( $xml_err ) );
			assert_same( 'horsetools_2fa_xmlrpc', $xml_err->get_error_code() );

			// 5. Admin resetting another user's 2FA deletes meta.
			wp_set_current_user( 1 );
			$_POST = array(
				'horsetools_2fa_admin_reset' => '1',
				'horsetools_2fa_admin_nonce' => wp_create_nonce( 'horsetools_2fa_admin_' . $sub_id ),
			);
			do_action( 'edit_user_profile_update', $sub_id );
			assert_false( horsetools_2fa_enabled( $sub_id ) );
			assert_same( '', horsetools_2fa_secret( $sub_id ) );
			assert_same( '', get_user_meta( $sub_id, '_horsetools_2fa_backup', true ) );
		},
	),
	array(
		'id'      => 'F05-T2-05',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'Telegram pairing isolates chat IDs across users, handles negative channel IDs, and consumes pairing code once',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'        => 1,
							'scuri-2fa1'   => 1,
							'scuri-2fa-tg' => 1,
							'woo-tele11'   => 'bot-token-xyz',
						),
					),
				)
			);

			$ua = wp_insert_user( array( 'user_login' => 'user_a', 'role' => 'subscriber' ) );
			$ub = wp_insert_user( array( 'user_login' => 'user_b', 'role' => 'subscriber' ) );
			$code_a = horsetools_2fa_tg_pair_code( $ua, true );
			$code_b = horsetools_2fa_tg_pair_code( $ub, true );
			assert_not_same( $code_a, $code_b );

			$updates = array(
				array( 'message' => array( 'chat' => array( 'id' => 222222, 'username' => 'bob' ), 'text' => $code_b ) ),
				array( 'channel_post' => array( 'chat' => array( 'id' => -100333444 ), 'text' => 'Pair: ' . $code_a ) ),
			);
			// Empty/whitespace code must never match.
			assert_same( '', horsetools_2fa_tg_match_chat( $updates, '' ) );
			assert_same( '', horsetools_2fa_tg_match_chat( $updates, '   ' ) );
			assert_same( '-100333444', horsetools_2fa_tg_match_chat( $updates, $code_a ) );

			ht_e2e_mock_http(
				'https://api.telegram.org/botbot-token-xyz/getUpdates',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'ok' => true, 'result' => $updates ) ),
				)
			);

			wp_set_current_user( $ua );
			$nonce = wp_create_nonce( 'horsetools_2fa_getchat' );
			$res1  = ht_e2e_call_ajax( 'horsetools_2fa_getchat', array( 'nonce' => $nonce ) );
			assert_json_status( $res1, true, 200 );
			assert_same( '-100333444', $res1['data']['id'] );
			assert_false( get_transient( 'horsetools_2fa_pair_' . $ua ), 'Pairing transient consumed on success' );

			// Replay fails because code is spent.
			$res2 = ht_e2e_call_ajax( 'horsetools_2fa_getchat', array( 'nonce' => $nonce ) );
			assert_json_status( $res2, false, 200 );
		},
	),
	array(
		'id'      => 'F05-T2-06',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'Security headers sanitize CR/LF in CSP, hook send_headers, and safely handle non-SSL / admin contexts',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_ssl' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'             => 1,
							'scuri-head1'       => 1,
							'scuri-head-xfo'    => 1,
							'scuri-head-nosniff'=> 1,
							'scuri-head-ref'    => 1,
							'scuri-head-perm'   => 1,
							'scuri-head-hsts'   => 1,
							'scuri-head-csp'    => "default-src 'self'\r\nX-Injected: bad",
						),
					),
				)
			);

			assert_true( false !== has_action( 'send_headers', 'horsetools_security_headers' ) );

			// Sanitizer must strip CR/LF from scuri-head-csp so header injection is impossible.
			// inc/sanitize.php is loaded in backend/admin contexts (horsetools_is_backend()).
			$san_sub = ht_e2e_subrequest(
				array(
					'context'         => array( 'is_admin' => true ),
					'current_user_id' => 1,
				),
				'
				return horsetools_sanitize_main(
					array( "scuri-head-csp" => "default-src \x27self\x27\r\nX-Injected: bad" )
				);
				'
			);
			$clean = $san_sub['result'];
			assert_not_contains( "\r", $clean['scuri-head-csp'] );
			assert_not_contains( "\n", $clean['scuri-head-csp'] );

			// Invoke send_headers cleanly under non-SSL and SSL contexts without errors.
			do_action( 'send_headers' );
			$GLOBALS['ht_e2e_state']['context']['is_ssl'] = true;
			do_action( 'send_headers' );
			assert_true( true );
		},
	),
	array(
		'id'      => 'F05-T2-07',
		'tier'    => 2,
		'feature' => 'F05',
		'name'    => 'Google Fonts localizer and privacy scanner reject missing scan, empty HTML, SSRF targets, and non-font payloads',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'scuri' => 1 ),
					),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_privacy' );

			// 1. Localise before scanning -> error.
			$no_scan = ht_e2e_call_ajax( 'horsetools_gfonts_localise', array( 'nonce' => $nonce ) );
			assert_json_status( $no_scan, false, 200 );

			// 2. Empty homepage body -> privacy scan error.
			ht_e2e_mock_http(
				'https://example.test/',
				array( 'response' => array( 'code' => 200 ), 'body' => '   ' )
			);
			$empty_scan = ht_e2e_call_ajax( 'horsetools_privacy_scan', array( 'nonce' => $nonce ) );
			assert_json_status( $empty_scan, false, 200 );

			// 3. Font binary signature checks.
			assert_false( horsetools_is_font_binary( '<html>not font</html>' ) );
			assert_true( horsetools_is_font_binary( "wOF2\x00\x01\x00\x00" ) );
			assert_true( horsetools_is_font_binary( "wOFF\x00\x01\x00\x00" ) );

			// 4. SSRF blocked target.
			$ssrf = horsetools_gfont_localise_one( 'http://169.254.169.254/css2' );
			assert_true( is_wp_error( $ssrf ) );
			assert_same( 'horsetools_blocked_url', $ssrf->get_error_code() );

			// 5. Literal public IP mocked HTTP errors: non-200, missing @font-face, missing font URLs.
			ht_e2e_mock_http(
				'https://93.184.216.34/bad-status',
				array( 'response' => array( 'code' => 404 ), 'body' => 'Not found' )
			);
			$err_http = horsetools_gfont_localise_one( 'https://93.184.216.34/bad-status' );
			assert_true( is_wp_error( $err_http ) );
			assert_same( 'http', $err_http->get_error_code() );

			ht_e2e_mock_http(
				'https://93.184.216.34/no-css',
				array( 'response' => array( 'code' => 200 ), 'body' => '<html>hello</html>' )
			);
			$err_nocss = horsetools_gfont_localise_one( 'https://93.184.216.34/no-css' );
			assert_true( is_wp_error( $err_nocss ) );
			assert_same( 'nocss', $err_nocss->get_error_code() );

			ht_e2e_mock_http(
				'https://93.184.216.34/no-files',
				array( 'response' => array( 'code' => 200 ), 'body' => "@font-face { font-family: 'X'; src: url(https://evil.test/x.woff2); }" )
			);
			$err_nofiles = horsetools_gfont_localise_one( 'https://93.184.216.34/no-files' );
			assert_true( is_wp_error( $err_nofiles ) );
			assert_same( 'nofiles', $err_nofiles->get_error_code() );
		},
	),
);
