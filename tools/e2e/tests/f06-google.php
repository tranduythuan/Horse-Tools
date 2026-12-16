<?php
/**
 * Horse Tools E2E — Feature F06: Google reCAPTCHA & Google OAuth Login.
 *
 * Covers inc/goo.php, main/accounts.php, main/page/11google.php, main/section/sec-recaptcha.php.
 * PHP 7.3.4 compatible.
 */

if ( ! function_exists( 'ht_e2e_f06_stub_google_sdk' ) ) {
	/**
	 * Define lightweight \Google\Client and \Google\Service\Oauth2 stubs in the
	 * current isolated test process before inc/goo.php loads vendor/autoload.php.
	 */
	function ht_e2e_f06_stub_google_sdk() {
		if ( ! function_exists( 'username_exists' ) ) {
			function username_exists( $username ) {
				$u = get_user_by( 'login', $username );
				return $u ? (int) $u->ID : false;
			}
		}
		$autoload = HORSETOOLS_REPO_ROOT . '/link/google-api/vendor/autoload.php';
		if ( PHP_VERSION_ID < 80100 && file_exists( $autoload ) ) {
			$prev_disp = ini_get( 'display_errors' );
			ini_set( 'display_errors', '1' );
			try {
				require_once $autoload;
			} catch ( RuntimeException $e ) {
				// Expected under PHP 7.3.4 CLI: platform_check.php throws after autoload.php
				// is marked included, allowing stubbed \Google\* classes below to satisfy inc/goo.php.
			}
			ini_set( 'display_errors', false === $prev_disp ? '0' : (string) $prev_disp );
		}
		if ( class_exists( 'Google_Client', false ) ) {
			return;
		}
		$code = <<<'PHP'
namespace {
	class Google_Client {}
}
namespace Google {
	class Client {
		private $state = '';
		public function setClientId($v) {}
		public function setClientSecret($v) {}
		public function setApplicationName($v) {}
		public function setRedirectUri($v) {}
		public function setScopes($v) {}
		public function setState($s) { $this->state = (string) $s; }
		public function createAuthUrl() {
			return 'https://accounts.google.com/o/oauth2/auth?state=' . rawurlencode($this->state);
		}
		public function fetchAccessTokenWithAuthCode($code) {
			$mock = isset($GLOBALS['ht_e2e_google_mock']) ? $GLOBALS['ht_e2e_google_mock'] : array();
			return isset($mock['token']) ? $mock['token'] : array('access_token' => 'mock-tok');
		}
	}
}
namespace Google\Service {
	class Oauth2 {
		public $userinfo_v2_me;
		public function __construct($client) {
			$this->userinfo_v2_me = new class {
				public function get() {
					$mock = isset($GLOBALS['ht_e2e_google_mock']) ? $GLOBALS['ht_e2e_google_mock'] : array();
					return new class($mock) {
						private $m;
						public function __construct($m) { $this->m = $m; }
						public function getEmail() { return isset($this->m['email']) ? $this->m['email'] : ''; }
						public function getVerifiedEmail() { return isset($this->m['verified']) ? $this->m['verified'] : false; }
						public function getGivenName() { return isset($this->m['given']) ? $this->m['given'] : 'Test'; }
						public function getFamilyName() { return isset($this->m['family']) ? $this->m['family'] : 'User'; }
					};
				}
			};
		}
	}
}
PHP;
		eval( $code );
	}
}

return array(
	/* =====================================================================
	 * TIER 1: Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F06-T1-01',
		'tier'    => 1,
		'feature' => 'F06',
		'name'    => 'reCAPTCHA v2 renders on login/register/Woo forms and verifies valid tokens',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-cap1'  => 'V2',
							'goo-cap11' => 'v2-site-key',
							'goo-cap12' => 'v2-secret-key',
						),
					),
				)
			);

			foreach ( array( 'login_form', 'register_form', 'woocommerce_login_form', 'woocommerce_register_form' ) as $hook ) {
				ob_start();
				do_action( $hook );
				$out = ob_get_clean();
				assert_contains( 'class="g-recaptcha"', $out, "Widget rendered on {$hook}" );
				assert_contains( 'data-sitekey="v2-site-key"', $out, "Site key present on {$hook}" );
			}
			$middle = apply_filters( 'login_form_middle', '<p>Existing</p>' );
			assert_contains( '<p>Existing</p>', $middle );
			assert_contains( 'class="g-recaptcha"', $middle );

			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test' ) ),
				)
			);

			$_POST['g-recaptcha-response'] = 'valid-v2-token';
			$admin = get_user_by( 'id', 1 );
			$auth_res = apply_filters( 'wp_authenticate_user', $admin, 'admin' );
			assert_same( $admin, $auth_res, 'Valid v2 token passes wp_authenticate_user' );

			$reg_err = apply_filters( 'registration_errors', new WP_Error() );
			assert_false( $reg_err->has_errors(), 'Valid v2 token passes registration_errors' );

			$woo_err = apply_filters( 'woocommerce_process_registration_errors', new WP_Error(), 'u', 'p' );
			assert_false( $woo_err->has_errors(), 'Valid v2 token passes WooCommerce registration' );
		},
	),
	array(
		'id'      => 'F06-T1-02',
		'tier'    => 1,
		'feature' => 'F06',
		'name'    => 'reCAPTCHA v3 separates login/register actions and enforces score threshold',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-cap1'  => 'V3',
							'goo-cap11' => 'v3-site-key',
							'goo-cap12' => 'v3-secret-key',
							'goo-cap13' => '0.6',
						),
					),
				)
			);

			ob_start();
			do_action( 'login_form' );
			$login_html = ob_get_clean();
			assert_contains( 'api.js?render=v3-site-key', $login_html );
			assert_contains( '"login"', $login_html );

			ob_start();
			do_action( 'register_form' );
			$reg_html = ob_get_clean();
			assert_contains( '"register"', $reg_html );

			$admin = get_user_by( 'id', 1 );
			$_POST['g-recaptcha-response'] = 'valid-v3-token';

			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				function ( $url, $args ) {
					static $step = 0;
					$step++;
					if ( 1 === $step ) {
						return array(
							'response' => array( 'code' => 200 ),
							'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.8 ) ),
						);
					}
					return array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'register', 'score' => 0.7 ) ),
					);
				}
			);

			assert_same( $admin, apply_filters( 'wp_authenticate_user', $admin, 'admin' ) );
			$reg_err = apply_filters( 'registration_errors', new WP_Error() );
			assert_false( $reg_err->has_errors() );

			// Threshold filter override (0.9 rejects score 0.8).
			add_filter( 'horsetools_recaptcha_threshold', function () { return 0.9; } );
			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.8 ) ),
				)
			);
			// Route order is FIFO, so reset http_routes for clean threshold override check.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.8 ) ),
					),
				),
			);
			$strict_res = apply_filters( 'wp_authenticate_user', $admin, 'admin' );
			assert_true( is_wp_error( $strict_res ), 'Filtered threshold 0.9 must reject score 0.8' );
		},
	),
	array(
		'id'      => 'F06-T1-03',
		'tier'    => 1,
		'feature' => 'F06',
		'name'    => 'reCAPTCHA key tester AJAX succeeds when loader returns 200 and siteverify accepts secret',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'goo' => 1 ),
					),
				)
			);

			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api.js?render=v3site',
				array( 'response' => array( 'code' => 200 ), 'body' => '/* grecaptcha */' )
			);
			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'success' => false, 'error-codes' => array( 'invalid-input-response' ) ) ),
				)
			);

			$resp = ht_e2e_call_ajax(
				'horsetools_cap_check',
				array(
					'nonce'  => wp_create_nonce( 'horsetools_cap_check' ),
					'mode'   => 'V3',
					'site'   => 'v3site',
					'secret' => 'v3secret',
				)
			);
			assert_json_status( $resp, true, 200 );
			assert_contains( 'Google accepts both keys', $resp['data']['message'] );
		},
	),
	array(
		'id'      => 'F06-T1-04',
		'tier'    => 1,
		'feature' => 'F06',
		'name'    => '[google-login] shortcode renders start URL and single-use OAuth state binds to cookie and transient',
		'fn'      => function () {
			ht_e2e_f06_stub_google_sdk();
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-log1'  => 1,
							'goo-log11' => 'cid-123',
							'goo-log12' => 'csec-456',
						),
					),
				)
			);

			$out_anon = do_shortcode( '[google-login]' );
			assert_contains( 'Sign in with Google', $out_anon );
			assert_contains( 'action=horsetools_google_start', $out_anon );

			// Start flow issues state transient and redirects to accounts.google.com.
			$start_resp = ht_e2e_call_ajax( 'horsetools_google_start', array(), array(), true );
			assert_redirected( $start_resp, 'accounts.google.com', 302 );
			assert_true( 1 === preg_match( '/[?&]state=([^&]+)/', $start_resp['location'], $m ) );
			$state = rawurldecode( $m[1] );
			assert_same( 1, get_transient( 'horsetools_oauth_' . $state ) );

			// Single-use state consumption requires matching cookie and transient.
			$_COOKIE['horsetools_oauth_state'] = $state;
			assert_true( horsetools_consume_oauth_state( $state ), 'Valid matching state succeeds once' );
			assert_false( horsetools_consume_oauth_state( $state ), 'Replaying consumed state must fail' );

			// Logged-in user sees Log out link.
			wp_set_current_user( 1 );
			$out_auth = do_shortcode( '[google-login]' );
			assert_contains( 'Log out', $out_auth );
		},
	),
	array(
		'id'      => 'F06-T1-05',
		'tier'    => 1,
		'feature' => 'F06',
		'name'    => 'Google OAuth completion sets cookie & fires wp_login for non-2FA users, respects WooCommerce redirect, and hands off 2FA users',
		'fn'      => function () {
			ht_e2e_f06_stub_google_sdk();
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'goo'        => 1,
							'goo-log1'   => 1,
							'goo-log11'  => 'cid',
							'goo-log12'  => 'csec',
							'scuri'      => 1,
							'scuri-2fa1' => 1,
						),
					),
				)
			);

			$bob_id = wp_insert_user(
				array(
					'user_login' => 'bob_google',
					'user_email' => 'bob@example.test',
					'role'       => 'subscriber',
				)
			);
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			update_user_meta( 1, '_horsetools_2fa_secret', horsetools_2fa_new_secret() );

			// Track order of auth cookie vs wp_login hook.
			$events = array();
			add_action(
				'wp_login',
				function ( $login, $u ) use ( &$events ) {
					$events[] = array(
						'hook'    => 'wp_login',
						'user_id' => (int) $u->ID,
						'cookies' => count( $GLOBALS['ht_e2e_state']['cookies_set'] ),
					);
				},
				10,
				2
			);

			// 1. Non-2FA user OAuth callback -> cookie set before wp_login, redirects to admin_url().
			$st1 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st1;
			$GLOBALS['ht_e2e_google_mock'] = array(
				'token'    => array( 'access_token' => 'ok' ),
				'email'    => 'bob@example.test',
				'verified' => true,
			);
			$r_bob = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st1, 'code' => 'c1' ), true );
			assert_redirected( $r_bob, '/wp-admin/', 302 );
			assert_count( 1, $events );
			assert_same( $bob_id, $events[0]['user_id'] );
			assert_true( $events[0]['cookies'] >= 1, 'Auth cookie must be set before wp_login fires' );

			// 2. 2FA-enabled admin OAuth callback -> NO cookie set, wp_login NOT fired, redirects to 2FA start.
			wp_set_current_user( 0 );
			$GLOBALS['ht_e2e_state']['cookies_set'] = array();
			$events = array();
			$st2 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st2;
			$GLOBALS['ht_e2e_google_mock'] = array(
				'token'    => array( 'access_token' => 'ok' ),
				'email'    => 'admin@example.test',
				'verified' => true,
			);
			$r_2fa = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st2, 'code' => 'c2' ), true );
			assert_redirected( $r_2fa, 'action=horsetools_2fa_start', 302 );
			assert_contains( 'ht2fa=', $r_2fa['location'] );
			assert_same( array(), $GLOBALS['ht_e2e_state']['cookies_set'], '2FA user must receive NO auth cookie from OAuth callback' );
			assert_same( array(), $events, 'wp_login must NOT fire before 2FA verification' );

			// 3. WooCommerce active -> redirects to myaccount (or passes myaccount as redirect_to in 2FA handoff).
			$sub = ht_e2e_subrequest(
				array(
					'woocommerce'     => true,
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
				),
				'
				$bob = get_user_by("id", ' . $bob_id . ');
				$adm = get_user_by("id", 1);
				$u1 = "";
				try { horsetools_google_finish_login($bob); } catch (HtE2ERedirectException $e) { $u1 = $e->location; }
				$u2 = "";
				try { horsetools_google_finish_login($adm); } catch (HtE2ERedirectException $e) { $u2 = $e->location; }
				return array("bob_dest" => $u1, "adm_dest" => $u2);
				'
			);
			assert_contains( '/myaccount/', $sub['result']['bob_dest'] );
			assert_contains( 'action=horsetools_2fa_start', $sub['result']['adm_dest'] );
			assert_contains( 'myaccount', urldecode( $sub['result']['adm_dest'] ) );
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F06-T2-01',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'reCAPTCHA fails open on missing secret, transport WP_Error, and malformed JSON',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-cap1'  => 'V2',
							'goo-cap11' => 'site',
							'goo-cap12' => '',
						),
					),
				)
			);

			// 1. Missing secret fails open even with empty token.
			assert_true( horsetools_recaptcha_verify( '' ) );

			// 2. Transport WP_Error fails open.
			$GLOBALS['horsetools_options']['goo-cap12'] = 'secret-1';
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ),
				),
			);
			assert_true( horsetools_recaptcha_verify( 'tok' ) );

			// 3. Non-JSON body fails open.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array( 'response' => array( 'code' => 200 ), 'body' => '<html>502 Bad Gateway</html>' ),
				),
			);
			assert_true( horsetools_recaptcha_verify( 'tok' ) );
		},
	),
	array(
		'id'      => 'F06-T2-02',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'reCAPTCHA rejects empty token, wrong hostname, mismatched v3 action, low score, and success=false',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-cap1'  => 'V3',
							'goo-cap11' => 'site',
							'goo-cap12' => 'secret',
						),
					),
				)
			);

			// 1. Empty token sets global flag and returns recaptcha_error.
			unset( $GLOBALS['horsetools_recaptcha_failed'] );
			$e_empty = horsetools_recaptcha_verify( '' );
			assert_true( is_wp_error( $e_empty ) );
			assert_same( 'recaptcha_error', $e_empty->get_error_code() );
			assert_true( ! empty( $GLOBALS['horsetools_recaptcha_failed'] ) );

			// 2. Hostname mismatch rejected.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => true, 'hostname' => 'evil.test', 'action' => 'login', 'score' => 0.9 ) ),
					),
				),
			);
			$e_host = horsetools_recaptcha_verify( 'tok', 'login', 0.5 );
			assert_true( is_wp_error( $e_host ) );
			assert_same( 'recaptcha_error', $e_host->get_error_code() );

			// 3. Action mismatch (register token replayed on login) rejected.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'register', 'score' => 0.9 ) ),
					),
				),
			);
			$e_act = horsetools_recaptcha_verify( 'tok', 'login', 0.5 );
			assert_true( is_wp_error( $e_act ) );

			// 4. Score below threshold rejected.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.2 ) ),
					),
				),
			);
			$e_score = horsetools_recaptcha_verify( 'tok', 'login', 0.5 );
			assert_true( is_wp_error( $e_score ) );

			// 5. success=false rejected.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'response' => array( 'code' => 200 ),
						'body'     => json_encode( array( 'success' => false ) ),
					),
				),
			);
			$e_fail = horsetools_recaptcha_verify( 'tok' );
			assert_true( is_wp_error( $e_fail ) );
		},
	),
	array(
		'id'      => 'F06-T2-03',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'horsetools_cap_check enforces capability before nonce (403 JSON) and diagnoses misconfigured keys',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'goo' => 1 ),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f06', 'role' => 'subscriber' ) );

			// 1. Subscriber with valid (and bad) nonce -> 403 JSON.
			wp_set_current_user( $sub_id );
			$r_cap = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => wp_create_nonce( 'horsetools_cap_check' ) ) );
			assert_json_status( $r_cap, false, 403 );
			$r_cap_bad = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => 'bad' ) );
			assert_json_status( $r_cap_bad, false, 403 );

			// 2. Admin with bad nonce -> 403 JSON.
			wp_set_current_user( 1 );
			$r_nonce = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => 'bad' ) );
			assert_json_status( $r_nonce, false, 403 );
			assert_same( $r_cap['data'], $r_cap_bad['data'], 'Cap error payload must match regardless of nonce on horsetools_cap_check' );
			assert_not_same( $r_nonce['data'], $r_cap_bad['data'], 'Cap failure payload must differ from nonce failure payload (cap must precede nonce) on horsetools_cap_check' );

			$nonce = wp_create_nonce( 'horsetools_cap_check' );

			// 3. Mode None / empty site / empty secret.
			assert_json_status( ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => $nonce, 'mode' => 'None', 'site' => 's', 'secret' => 'x' ) ), false, 200 );
			assert_json_status( ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => $nonce, 'mode' => 'V2', 'site' => '', 'secret' => 'x' ) ), false, 200 );
			$r_nosec = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => $nonce, 'mode' => 'V2', 'site' => 's', 'secret' => '' ) );
			assert_json_status( $r_nosec, false, 200 );
			assert_contains( 'Secret key', $r_nosec['data']['message'] );

			// 4. V3 mode with loader HTTP 400 -> v2-in-v3 diagnosis.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array( 'https://www.google.com/recaptcha/api.js?render=v2inv3', array( 'response' => array( 'code' => 400 ), 'body' => '' ) ),
				array( 'https://www.google.com/recaptcha/api/siteverify', array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'error-codes' => array( 'invalid-input-response' ) ) ) ) ),
			);
			$r_v2v3 = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => $nonce, 'mode' => 'V3', 'site' => 'v2inv3', 'secret' => 'sec' ) );
			assert_json_status( $r_v2v3, false, 200 );
			assert_contains( 'v2 key', $r_v2v3['data']['message'] );

			// 5. invalid-input-secret diagnosis.
			$GLOBALS['ht_e2e_state']['http_routes'] = array(
				array( 'https://www.google.com/recaptcha/api/siteverify', array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'error-codes' => array( 'invalid-input-secret' ) ) ) ) ),
			);
			$r_badsec = ht_e2e_call_ajax( 'horsetools_cap_check', array( 'nonce' => $nonce, 'mode' => 'V2', 'site' => 'v2s', 'secret' => 'badsec' ) );
			assert_json_status( $r_badsec, false, 200 );
			assert_contains( 'Secret key', $r_badsec['data']['message'] );
		},
	),
	array(
		'id'      => 'F06-T2-04',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'OAuth callback rejects missing/mismatched state CSRF attacks and missing authorization code',
		'fn'      => function () {
			ht_e2e_f06_stub_google_sdk();
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'goo'      => 1,
							'goo-log1' => 1,
						),
					),
				)
			);

			// 1. Missing state -> wp_die (500).
			$r1 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array(), true );
			assert_same( 'die', $r1['exit_type'] );
			assert_contains( 'Security check failed', $r1['message'] );

			// 2. Valid transient state, missing cookie -> wp_die (500).
			$st = horsetools_issue_oauth_state();
			unset( $_COOKIE['horsetools_oauth_state'] );
			$r2 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st ), true );
			assert_same( 'die', $r2['exit_type'] );

			// 3. Mismatched cookie -> wp_die (500).
			$_COOKIE['horsetools_oauth_state'] = 'different-cookie-state';
			$r3 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st ), true );
			assert_same( 'die', $r3['exit_type'] );

			// 4. Matching state & cookie, missing code -> safe redirect to home_url().
			$_COOKIE['horsetools_oauth_state'] = $st;
			$r4 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st ), true );
			assert_redirected( $r4, 'https://example.test', 302 );
		},
	),
	array(
		'id'      => 'F06-T2-05',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'OAuth callback refuses unverified Google email and blocks new user creation when registration is disabled',
		'fn'      => function () {
			ht_e2e_f06_stub_google_sdk();
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'users_can_register'  => 0,
						'horsetools_settings' => array(
							'goo'      => 1,
							'goo-log1' => 1,
						),
					),
				)
			);

			// 1. Unverified email -> wp_die.
			$st1 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st1;
			$GLOBALS['ht_e2e_google_mock'] = array(
				'token'    => array( 'access_token' => 'ok' ),
				'email'    => 'admin@example.test',
				'verified' => false,
			);
			$r_unver = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st1, 'code' => 'c1' ), true );
			assert_same( 'die', $r_unver['exit_type'] );
			assert_contains( 'not verified', $r_unver['message'] );

			// 2. Verified email for unknown account when users_can_register=0 -> wp_die('Registration is disabled...').
			$st2 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st2;
			$GLOBALS['ht_e2e_google_mock'] = array(
				'token'    => array( 'access_token' => 'ok' ),
				'email'    => 'stranger@example.test',
				'verified' => true,
			);
			$r_noreg = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st2, 'code' => 'c2' ), true );
			assert_same( 'die', $r_noreg['exit_type'] );
			assert_contains( 'Registration is disabled', $r_noreg['message'] );
			assert_false( email_exists( 'stranger@example.test' ), 'User must not be created when registration disabled' );
		},
	),
	array(
		'id'      => 'F06-T2-06',
		'tier'    => 2,
		'feature' => 'F06',
		'name'    => 'OAuth new-user role mapping blocks administrator escalation and invalid roles, falling back to subscriber',
		'fn'      => function () {
			ht_e2e_f06_stub_google_sdk();
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'users_can_register'  => 1,
						'horsetools_settings' => array(
							'goo'       => 1,
							'goo-log1'  => 1,
							'goo-role1' => 'administrator',
						),
					),
				)
			);

			// 1. administrator in goo-role1 must be downgraded to subscriber.
			$st1 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st1;
			$GLOBALS['ht_e2e_google_mock'] = array(
				'token'    => array( 'access_token' => 'ok' ),
				'email'    => 'escalate@example.test',
				'verified' => true,
			);
			$r1 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st1, 'code' => 'c1' ), true );
			assert_redirected( $r1, '', 302 );
			$u1 = get_user_by( 'email', 'escalate@example.test' );
			assert_true( $u1 instanceof WP_User );
			assert_same( array( 'subscriber' ), $u1->roles, 'Administrator role must be forbidden for OAuth signup' );
			assert_false( $u1->has_cap( 'manage_options' ) );

			// 2. Unknown role 'superhacker' also falls back to subscriber.
			wp_set_current_user( 0 );
			$GLOBALS['horsetools_options']['goo-role1'] = 'superhacker';
			$st2 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st2;
			$GLOBALS['ht_e2e_google_mock']['email'] = 'hacker@example.test';
			$r2 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st2, 'code' => 'c2' ), true );
			assert_redirected( $r2, '', 302 );
			$u2 = get_user_by( 'email', 'hacker@example.test' );
			assert_same( array( 'subscriber' ), $u2->roles );

			// 3. Valid non-admin role 'editor' is respected.
			wp_set_current_user( 0 );
			$GLOBALS['horsetools_options']['goo-role1'] = 'editor';
			$st3 = horsetools_issue_oauth_state();
			$_COOKIE['horsetools_oauth_state'] = $st3;
			$GLOBALS['ht_e2e_google_mock']['email'] = 'writer@example.test';
			$r3 = ht_e2e_call_ajax( 'horsetools_login_google', array(), array( 'state' => $st3, 'code' => 'c3' ), true );
			assert_redirected( $r3, '', 302 );
			$u3 = get_user_by( 'email', 'writer@example.test' );
			assert_same( array( 'editor' ), $u3->roles );
		},
	),
);
