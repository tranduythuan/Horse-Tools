<?php
/**
 * Horse Tools E2E — Tier 3: Pairwise Cross-Feature Interactions (T3-01..T3-16).
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven tests exercising
 * cross-module contracts across Features F01–F18.
 */

if ( ! function_exists( 'ht_e2e_t3_boot_all' ) ) {
	/**
	 * Boot Horse Tools with pre-populated global option aliases so top-level
	 * guards in modal/modal.php and inc/*.php see exact option state cleanly.
	 *
	 * @param array $config Boot configuration for ht_e2e_reset_wp / ht_e2e_boot_plugin.
	 */
	function ht_e2e_t3_boot_all( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$map = array(
			'horsetools_settings'           => 'horsetools_options',
			'horsetools_code_settings'      => 'horsetools_code_options',
			'horsetools_extend_settings'    => 'horsetools_extend_options',
			'horsetools_fontset_settings'   => 'horsetools_fontset_options',
			'horsetools_redirects_settings' => 'horsetools_redirects_options',
			'horsetools_gindex_settings'    => 'horsetools_gindex_options',
			'horsetools_toc_settings'       => 'horsetools_toc_options',
			'horsetools_ads_settings'       => 'horsetools_ads_options',
			'horsetools_notify_settings'    => 'horsetools_notify_options',
			'horsetools_shortcode_settings' => 'horsetools_shortcode_options',
			'horsetools_search_settings'    => 'horsetools_search_options',
			'horsetools_debug_settings'     => 'horsetools_debug_options',
			'horsetools_clean_settings'     => 'horsetools_clean_options',
		);
		if ( ! empty( $config['options'] ) && is_array( $config['options'] ) ) {
			foreach ( $map as $opt => $gvar ) {
				if ( isset( $config['options'][ $opt ] ) && is_array( $config['options'][ $opt ] ) ) {
					$GLOBALS[ $gvar ] = $config['options'][ $opt ];
				}
			}
		}
		if ( isset( $GLOBALS['ht_e2e_state']['post_types'] ) && is_array( $GLOBALS['ht_e2e_state']['post_types'] ) ) {
			foreach ( $GLOBALS['ht_e2e_state']['post_types'] as $pt => $obj ) {
				if ( is_object( $obj ) && ! isset( $obj->labels ) ) {
					$label       = isset( $obj->label ) ? $obj->label : ucfirst( (string) $pt );
					$obj->labels = (object) array(
						'name'          => $label,
						'singular_name' => $label,
					);
				}
			}
		}
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

if ( ! function_exists( 'ht_e2e_t3_preload_svg_sanitize' ) ) {
	/**
	 * Preload enshrined/svg-sanitize classes on PHP < 8.1.0 where Composer's
	 * platform_check.php throws RuntimeException after autoload.php is marked included.
	 */
	function ht_e2e_t3_preload_svg_sanitize() {
		if ( PHP_VERSION_ID >= 80100 || class_exists( '\\enshrined\\svgSanitize\\Sanitizer', false ) ) {
			return;
		}
		$vendor_dir = HORSETOOLS_REPO_ROOT . '/link/svg-sanitize/vendor';
		$autoload   = $vendor_dir . '/autoload.php';
		if ( ! file_exists( $autoload ) ) {
			return;
		}
		$prev_disp = ini_get( 'display_errors' );
		ini_set( 'display_errors', '1' );
		try {
			require_once $autoload;
		} catch ( RuntimeException $e ) {
			// Expected on PHP 7.3.4 CLI.
		}
		ini_set( 'display_errors', false === $prev_disp ? '0' : (string) $prev_disp );

		if ( ! class_exists( '\\Composer\\Autoload\\ClassLoader', false ) && file_exists( $vendor_dir . '/composer/ClassLoader.php' ) ) {
			require_once $vendor_dir . '/composer/ClassLoader.php';
		}
		if ( file_exists( $vendor_dir . '/composer/autoload_static.php' ) ) {
			require_once $vendor_dir . '/composer/autoload_static.php';
		}
		if ( class_exists( '\\Composer\\Autoload\\ClassLoader', false ) && class_exists( '\\Composer\\Autoload\\ComposerStaticInita7cba769e0db9486c7db1f897c281d0f', false ) ) {
			$loader = new \Composer\Autoload\ClassLoader( $vendor_dir );
			call_user_func( \Composer\Autoload\ComposerStaticInita7cba769e0db9486c7db1f897c281d0f::getInitializer( $loader ) );
			$loader->register( true );
		}
	}
}

if ( ! function_exists( 'ht_e2e_t3_stub_google_sdk' ) ) {
	/**
	 * Stub \Google\Client & \Google\Service\Oauth2 on PHP < 8.1.0 before inc/goo.php runs.
	 */
	function ht_e2e_t3_stub_google_sdk() {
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
				// Expected on PHP 7.3.4 CLI.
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
		private $authConfig = null;
		private $scopes = array();
		public function setClientId($v) {}
		public function setClientSecret($v) {}
		public function setApplicationName($v) {}
		public function setRedirectUri($v) {}
		public function setScopes($v) {}
		public function setState($s) { $this->state = (string) $s; }
		public function setAuthConfig($c) { $this->authConfig = $c; }
		public function addScope($s) { $this->scopes[] = $s; }
		public function authorize() {
			return new class {
				public function post($url, $options = array()) {
					$args = array(
						'body'    => isset($options['body']) ? $options['body'] : '',
						'headers' => isset($options['headers']) ? $options['headers'] : array('Content-Type' => 'application/json'),
					);
					$res = wp_remote_post($url, $args);
					if (is_wp_error($res)) {
						throw new \Exception($res->get_error_message());
					}
					$body = wp_remote_retrieve_body($res);
					return new class($body) {
						private $b;
						public function __construct($b) { $this->b = (string) $b; }
						public function getBody() { return $this->b; }
					};
				}
				public function get($url, $options = array()) {
					$res = wp_remote_get($url, is_array($options) ? $options : array());
					if (is_wp_error($res)) {
						throw new \Exception($res->get_error_message());
					}
					$body = wp_remote_retrieve_body($res);
					return new class($body) {
						private $b;
						public function __construct($b) { $this->b = (string) $b; }
						public function getBody() { return $this->b; }
					};
				}
			};
		}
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

if ( ! function_exists( 'ht_e2e_t3_call_admin_post' ) ) {
	/**
	 * Dispatch an admin-post.php action and return the captured response array.
	 */
	function ht_e2e_t3_call_admin_post( $action, array $post = array() ) {
		$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
		$GLOBALS['ht_e2e_state']['last_response']       = array(
			'type'    => null,
			'success' => null,
			'data'    => null,
			'status'  => 200,
			'url'     => '',
			'message' => '',
		);
		$_POST    = $post;
		$_REQUEST = $post;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		try {
			do_action( 'admin_post_' . $action );
		} catch ( HtE2EExitException $e ) {
			// Captured via last_response.
		}
		$last = $GLOBALS['ht_e2e_state']['last_response'];
		return array(
			'exit_type' => $last['type'],
			'success'   => $last['success'],
			'data'      => $last['data'],
			'status'    => $last['status'],
			'location'  => $last['url'],
			'message'   => $last['message'],
		);
	}
}

if ( ! function_exists( 'ht_e2e_t3_sample_png' ) ) {
	function ht_e2e_t3_sample_png() {
		return base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
		);
	}
}

return array(
	/* =====================================================================
	 * T3-01: F01 + F02 + F05 + F08 + F14 + F18
	 * ===================================================================== */
	array(
		'id'      => 'T3-01',
		'tier'    => 3,
		'feature' => 'F01',
		'name'    => 'horsetools_scope_merge preserves sibling screen keys, invalidates horsetools_opt cache, and rebuilds global search index on extend toggle',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					),
					'fire_admin' => true,
					'options' => array(
						'horsetools_settings' => array(
							'speed'        => '1',
							'speed-off1'   => '1',
							'scuri'        => '1',
							'scuri-login1' => '1',
							'chat'         => '1',
							'chat-nut1'    => '1',
							'post-link1'   => '1',
						),
						'horsetools_extend_settings' => array(),
					),
				)
			);

			// Prime horsetools_opt() cache before save.
			assert_same( '1', horsetools_opt( 'main', 'speed-off1' ) );
			assert_same( '1', horsetools_opt( 'main', 'post-link1' ) );

			// 1. Save SEO screen partial scope (unticking post-link1, enabling faq-schema1).
			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			$resp  = ht_e2e_t3_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => $nonce,
					'horsetools_settings' => array(
						'__ht_scope'  => 'post-link1,post-html1,faq-schema1',
						'faq-schema1' => '1',
						'post-html1'  => '1',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			// Sibling keys from Speed, Security, Customers survive; unticked SEO key removed; cache invalidated.
			$saved = get_option( 'horsetools_settings' );
			assert_same( '1', $saved['speed-off1'] );
			assert_same( '1', $saved['scuri-login1'] );
			assert_same( '1', $saved['chat-nut1'] );
			assert_false( isset( $saved['post-link1'] ), 'Unticked in-scope key post-link1 must be removed' );
			assert_same( '1', horsetools_opt( 'main', 'faq-schema1' ), 'horsetools_opt cache invalidated on update' );

			// 2. Build search index without toc/redirect, then enable them and verify rebuild.
			$idx_before = horsetools_global_field_index();
			assert_true( is_array( $idx_before ) && count( $idx_before ) > 20, 'Global index covers grouped screens' );
			$ids_before = array_column( $idx_before, 'id' );
			assert_not_contains( 'ht-toc-toc1', $ids_before );

			// Toggle toc and redirect in horsetools_extend_settings via update_option (triggers horsetools_invalidate_search_index).
			update_option( 'horsetools_extend_settings', array( 'toc' => 1, 'redirect' => 1 ) );
			assert_same( null, get_option( 'horsetools_search_index', null ), 'Search index invalidated when extend changes' );
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings' );
			include HORSETOOLS_REPO_ROOT . '/main/toc.php';
			include HORSETOOLS_REPO_ROOT . '/main/redirects.php';

			$idx_after = horsetools_global_field_index();
			$ids_after = array_column( $idx_after, 'id' );
			assert_contains( 'ht-toc-toc1', $ids_after );
			assert_contains( 'ht-redirect-redi1', $ids_after );
		},
	),

	/* =====================================================================
	 * T3-02: F04 + F07 + F01
	 * ===================================================================== */
	array(
		'id'      => 'T3-02',
		'tier'    => 3,
		'feature' => 'F04',
		'name'    => 'Cleanup (revisions + hold/spam comments) spares watchdog baselines/anchor and scan_tick ignores non-published posts',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
						'horsetools_settings'        => array(
							'chat'       => 1,
							'chat-nut31' => '0901234567',
							'watch-hb'   => 1,
						),
					),
				)
			);

			// Establish watchdog baselines + anchor.
			horsetools_contact_confirm();
			horsetools_link_approve( array( 'trusted.test' ) );
			assert_same( 'ok', horsetools_anchor_status()['state'] );

			// Create published post, old revision (>30d), and trashed post containing an unapproved domain.
			$pub_id = wp_insert_post(
				array(
					'post_title'   => 'Published Article',
					'post_content' => '<p>Clean link <a href="https://trusted.test/ok">ok</a></p>',
					'post_status'  => 'publish',
					'post_type'    => 'post',
				)
			);
			$old_ts = date( 'Y-m-d H:i:s', time() - 35 * DAY_IN_SECONDS );
			$rev_id = wp_insert_post(
				array(
					'post_title'        => 'Old Rev',
					'post_content'      => '<a href="https://rev-bad.test/x">x</a>',
					'post_type'         => 'revision',
					'post_status'       => 'inherit',
					'post_parent'       => $pub_id,
					'post_date'         => $old_ts,
					'post_date_gmt'     => $old_ts,
					'post_modified'     => $old_ts,
					'post_modified_gmt' => $old_ts,
				)
			);
			$trash_id = wp_insert_post(
				array(
					'post_title'   => 'Trashed Bad Post',
					'post_content' => '<a href="https://trash-bad.test/x">x</a>',
					'post_status'  => 'trash',
					'post_type'    => 'post',
				)
			);

			// Seed hold, spam, and approved comments.
			$add_c = function ( $status, $body ) use ( $pub_id ) {
				$cid = $GLOBALS['ht_e2e_state']['next_comment_id']++;
				$GLOBALS['ht_e2e_state']['comments'][ $cid ] = (object) array(
					'comment_ID'         => $cid,
					'comment_post_ID'    => $pub_id,
					'comment_approved'   => (string) $status,
					'comment_content'    => $body,
					'comment_author_url' => '',
				);
				return $cid;
			};
			$c_hold = $add_c( '0', 'Hold me' );
			$c_spam = $add_c( 'spam', 'Buy now' );
			$c_ok   = $add_c( '1', 'Great article' );

			// Purge revisions and hold/spam comments via AJAX.
			$r_rev = ht_e2e_call_ajax( 'horsetools_delete_revisions', array( 'security' => wp_create_nonce( 'horsetools_post_revisions' ) ) );
			assert_json_status( $r_rev, true, 200 );
			assert_same( 1, $r_rev['data']['deleted_count'] );
			assert_same( null, get_post( $rev_id ) );

			$r_pend = ht_e2e_call_ajax( 'horsetools_del_comenpend', array( 'security' => wp_create_nonce( 'horsetools_del_comenpend_nonce' ) ) );
			assert_json_status( $r_pend, true, 200 );
			assert_same( 1, $r_pend['data']['deleted_count'] );
			assert_same( null, get_comment( $c_hold ) );

			$r_spam = ht_e2e_call_ajax( 'horsetools_del_comenspam', array( 'security' => wp_create_nonce( 'horsetools_del_comenspam_nonce' ) ) );
			assert_json_status( $r_spam, true, 200 );
			assert_same( 1, $r_spam['data']['deleted_count'] );
			assert_same( null, get_comment( $c_spam ) );

			// Approved comment, published post, trashed post (not yet purged), contact baseline, and anchor survive intact.
			assert_true( null !== get_comment( $c_ok ) );
			assert_true( null !== get_post( $pub_id ) );
			assert_true( null !== get_post( $trash_id ) );
			assert_same( 'ok', horsetools_anchor_status()['state'] );
			assert_same( 'clean', horsetools_contact_status()['state'] );

			// Scan tick only collects from publish posts (ignores trash-bad.test).
			delete_transient( 'horsetools_scan_tick' );
			horsetools_scan_tick();
			$hosts = horsetools_link_found();
			assert_array_has_key( 'trusted.test', $hosts );
			assert_false( isset( $hosts['trash-bad.test'] ), 'Trashed post links must not be scanned' );
			assert_false( isset( $hosts['rev-bad.test'] ), 'Deleted revision links must not be scanned' );
		},
	),

	/* =====================================================================
	 * T3-03: F02 + F09 + F12 + F13
	 * ===================================================================== */
	array(
		'id'      => 'T3-03',
		'tier'    => 3,
		'feature' => 'F02',
		'name'    => 'Speed Delay JS + HTML Minifier preserve FAQPage JSON-LD, Vietnamese UTF-8, [ht-table], and #ht-toc while delaying GTM',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array(
							'toc'       => 1,
							'shortcode' => 1,
						),
						'horsetools_settings' => array(
							'speed'              => 1,
							'speed-delay1'       => 1,
							'speed-delay-mode'   => 'listed',
							'speed-delay-timeout'=> '5',
							'speed-zip1'         => 1,
							'speed-zip11'        => 1,
							'speed-zip12'        => 1,
							'speed-zip16'        => 1,
							'faq-schema1'        => 1,
						),
						'horsetools_toc_settings' => array(
							'toc1'      => 1,
							'posttype'  => array( 'post' ),
							'shortcode' => 1,
						),
						'horsetools_tables' => array(
							1 => array(
								'id'   => 1,
								'name' => 'Bảng giá',
								'data' => array(
									array( 'Gói', 'Giá' ),
									array( 'Cơ bản', '100' ),
								),
								'opts' => array(
									'header' => true,
									'sort'   => true,
								),
							),
						),
					),
				)
			);

			$content_raw = "[horsetoc]\n\n"
				. "<h2>Câu hỏi thường gặp</h2>\n\n"
				. '<p>Giải đáp chi tiết.</p>'
				. '<h3>Phí vận chuyển là bao nhiêu?</h3><p>Miễn phí toàn quốc.</p>'
				. '[ht-accordion]'
				. '[ht-item title="Bảo hành bao lâu?"]Bảo hành 12 tháng.[/ht-item]'
				. "[/ht-accordion]\n\n"
				. '[ht-table id="1"]';
			$pid = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Hướng dẫn đặt hàng',
					'post_content' => $content_raw,
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			ob_start();
			do_action( 'wp_head' );
			$head_html = ob_get_clean();

			$body_html = do_shortcode( apply_filters( 'the_content', $content_raw ) );
			$full_html = "<!doctype html>\n<html><head><meta charset=\"utf-8\">"
				. $head_html
				. '<script src="https://www.googletagmanager.com/gtag/js?id=G-TEST"></script>'
				. "</head><body>\n<!-- html comment -->\n"
				. $body_html
				. "\n</body></html>";

			$transformed = horsetools_minify_html_output( horsetools_delay_transform( $full_html ) );

			// JSON-LD FAQPage preserved intact and decodable.
			assert_true( 1 === preg_match( '~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $transformed, $m ), 'JSON-LD tag preserved' );
			$ld = json_decode( $m[1], true );
			assert_true( is_array( $ld ) && 'FAQPage' === $ld['@type'], 'Valid FAQPage schema JSON' );
			assert_contains( 'Phí vận chuyển là bao nhiêu?', $m[1] );

			// GTM delayed with ht/delayed + loader injected; UTF-8 Vietnamese, TOC, and table preserved.
			assert_contains( 'type="ht/delayed"', $transformed );
			assert_contains( 'data-ht-delay-loader', $transformed );
			assert_contains( 'Giải đáp chi tiết.', $transformed );
			assert_contains( 'ht-toc-placeholder', $transformed );
			assert_contains( 'id="ht-toc"', $transformed );
			assert_contains( 'ht-table', $transformed );
			assert_contains( 'Cơ bản', $transformed );
		},
	),

	/* =====================================================================
	 * T3-04: F02 + F08 + F14
	 * ===================================================================== */
	array(
		'id'      => 'T3-04',
		'tier'    => 3,
		'feature' => 'F02',
		'name'    => 'the_content priority chain (lightbox + decoding=async) and notify-block1 #googleads stays out of wp_head',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'current_user_id' => 0,
					'context'         => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'notify' => 1 ),
						'horsetools_settings'        => array(
							'speed'       => 1,
							'speed-lazy1' => 1,
							'post'        => 1,
							'post-fancy1' => 1,
							'faq-schema1' => 1,
						),
						'horsetools_notify_settings' => array(
							'notify-block1' => 1,
						),
					),
				)
			);

			$pid = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Gallery & FAQ',
					'post_content' => "<h2>Câu hỏi thường gặp</h2>\n\n<h3>Q1?</h3>\n\n<p>A1.</p>\n\n<h3>Q2?</h3>\n\n<p>A2.</p>\n\n<p><img src=\"https://example.test/wp-content/uploads/a.jpg\" alt=\"a\"></p>",
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			$content_out = apply_filters( 'the_content', $GLOBALS['post']->post_content );
			assert_contains( 'ht-lightbox', $content_out );
			assert_same( 1, substr_count( $content_out, 'decoding="async"' ), 'decoding="async" added once' );

			ob_start();
			do_action( 'wp_head' );
			$head_out = ob_get_clean();
			assert_not_contains( 'id="googleads"', $head_out, 'notify-block1 bait div must never print in wp_head' );
			assert_contains( 'application/ld+json', $head_out );

			ob_start();
			if ( function_exists( 'wp_body_open' ) ) {
				do_action( 'wp_body_open' );
			}
			do_action( 'wp_footer' );
			$body_footer_out = ob_get_clean();
			assert_contains( 'id="googleads"', $body_footer_out );
			assert_contains( 'id="ht-blocker"', $body_footer_out );
		},
	),

	/* =====================================================================
	 * T3-05: F02 + F15 + F18
	 * ===================================================================== */
	array(
		'id'      => 'T3-05',
		'tier'    => 3,
		'feature' => 'F02',
		'name'    => 'horsetools_defer_scripts respects inline before/after dependency closure while deferring standalone frontend scripts',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_extend_settings' => array( 'search' => 1 ),
						'horsetools_settings'        => array(
							'speed'        => 1,
							'speed-defer1' => 1,
							'main'         => 1,
							'main-font1'   => 1,
						),
						'horsetools_search_settings' => array(
							'search1' => 1,
						),
					),
				)
			);

			// Register dependency chain: standalone dep-base <- horsetools-search (with inline data) + standalone pure-widget.
			wp_enqueue_script( 'jquery' );
			wp_register_script( 'ht-dep-base', 'https://example.test/dep-base.js', array(), '1.0', true );
			wp_enqueue_script( 'ht-search-cfg', 'https://example.test/search-cfg.js', array( 'ht-dep-base' ), '1.0', true );
			wp_add_inline_script( 'ht-search-cfg', 'var htSearchCfg = {ok:true};', 'before' );
			wp_enqueue_script( 'ht-pure-widget', 'https://example.test/pure-widget.js', array(), '1.0', true );

			$jq_tag = apply_filters( 'script_loader_tag', '<script src="https://example.test/jquery.js"></script>', 'jquery', 'https://example.test/jquery.js' );
			$dep_tag = apply_filters( 'script_loader_tag', '<script src="https://example.test/dep-base.js"></script>', 'ht-dep-base', 'https://example.test/dep-base.js' );
			$cfg_tag = apply_filters( 'script_loader_tag', '<script src="https://example.test/search-cfg.js"></script>', 'ht-search-cfg', 'https://example.test/search-cfg.js' );
			$pure_tag = apply_filters( 'script_loader_tag', '<script src="https://example.test/pure-widget.js"></script>', 'ht-pure-widget', 'https://example.test/pure-widget.js' );

			assert_not_contains( ' defer', $jq_tag, 'jquery must never be deferred' );
			assert_not_contains( ' defer', $dep_tag, 'Dependency of script with inline data must not be deferred' );
			assert_not_contains( ' defer', $cfg_tag, 'Script with inline before/after data must not be deferred' );
			assert_contains( ' defer', $pure_tag, 'Standalone frontend script must receive defer' );
		},
	),

	/* =====================================================================
	 * T3-06: F03 + F08 + F01
	 * ===================================================================== */
	array(
		'id'      => 'T3-06',
		'tier'    => 3,
		'feature' => 'F03',
		'name'    => 'Remote image sideload enforces SSRF safe_fetch, runs 8-bit->32-bit PNG fix, sets auto-alt, and purges on post force-delete',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'     => 1,
							'media-png' => 1,
							'post'      => 1,
							'post-up1'  => 1,
							'post-alt1' => 1,
							'post-del1' => 1,
						),
					),
				)
			);

			$png = ht_e2e_t3_sample_png();
			ht_e2e_mock_http(
				'https://93.184.216.34/remote-pic.png',
				array(
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'image/png' ),
					'body'     => $png,
				)
			);

			$pid = wp_insert_post(
				array(
					'post_title'   => 'Sideload Pipeline Post',
					'post_content' => 'init',
					'post_status'  => 'publish',
					'post_type'    => 'post',
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			$raw = '<p><img src="http://169.254.169.254/latest/meta-data"><img src="https://93.184.216.34/remote-pic.png"></p>';
			$out = apply_filters( 'content_save_pre', $raw );

			// SSRF metadata URL stays unsideloaded while valid public image is sideloaded.
			assert_contains( '169.254.169.254', $out, 'SSRF metadata URL must be blocked by safe_fetch' );
			assert_not_contains( '93.184.216.34', $out, 'Public remote image URL replaced by local upload' );

			$atts = get_attached_media( 'image', $pid );
			assert_count( 1, $atts );
			$att = reset( $atts );
			do_action( 'add_attachment', $att->ID );
			assert_same( 'Sideload Pipeline Post', get_post_meta( $att->ID, '_wp_attachment_image_alt', true ), 'post-alt1 sets alt from parent title' );
			$file = get_attached_file( $att->ID );
			assert_true( is_string( $file ) && file_exists( $file ) );

			// Force delete post -> post-del1 purges attachment record and file.
			wp_delete_post( $pid, true );
			assert_same( null, get_post( $att->ID ) );
			assert_false( file_exists( $file ) );
		},
	),

	/* =====================================================================
	 * T3-07: F05 + F06
	 * ===================================================================== */
	array(
		'id'      => 'T3-07',
		'tier'    => 3,
		'feature' => 'F05',
		'name'    => 'reCAPTCHA failure bypasses generic login error masking, failed 2FA increments lockout, and Google OAuth hands off to 2FA',
		'fn'      => function () {
			ht_e2e_t3_stub_google_sdk();
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => false ),
					'server'  => array( 'REMOTE_ADDR' => '198.51.100.55' ),
					'options' => array(
						'horsetools_settings' => array(
							'scuri'           => 1,
							'scuri-enum1'     => 1,
							'scuri-login1'    => 1,
							'scuri-login-max' => 2,
							'scuri-login-mins'=> 15,
							'scuri-2fa1'      => 1,
							'goo'             => 1,
							'goo-cap1'        => 'V2',
							'goo-cap11'       => 'v2-site',
							'goo-cap12'       => 'v2-secret',
							'goo-log1'        => 1,
							'goo-log11'       => 'gid',
							'goo-log12'       => 'gsec',
						),
					),
				)
			);

			$admin = get_user_by( 'id', 1 );
			// 1. Empty reCAPTCHA token sets horsetools_recaptcha_failed so scuri-enum1 does not mask it.
			$_POST = array();
			$auth_res = apply_filters( 'wp_authenticate_user', $admin, 'admin123' );
			assert_true( is_wp_error( $auth_res ) );
			assert_true( ! empty( $GLOBALS['horsetools_recaptcha_failed'] ) );
			$filtered_err = apply_filters( 'login_errors', 'reCAPTCHA check failed.' );
			assert_same( 'reCAPTCHA check failed.', $filtered_err, 'scuri-enum1 must preserve reCAPTCHA error' );

			// 2. Enroll admin in 2FA and feed failed 2FA attempts into IP limiter.
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			horsetools_2fa_store_backup( 1, array( 'abcd1234' ) );

			// login_form_horsetools_2fa calls horsetools_2fa_prompt() then raw `exit;` on invalid code;
			// run in subrequest with a shutdown handler so raw `exit;` returns captured prompt + persists transients.
			$run_bad_2fa = function () {
				return ht_e2e_subrequest(
					array(
						'server' => array( 'REMOTE_ADDR' => '198.51.100.55' ),
						'post'   => array(
							'horsetools_2fa_pending' => horsetools_2fa_pending_token( 1 ),
							'horsetools_2fa_code'    => '000000',
						),
					),
					'$__done = false;
					register_shutdown_function(function() use (&$__done) {
						if ($__done) { return; }
						$out = "";
						while (ob_get_level() > 0) { $out = ob_get_clean() . $out; }
						$snap = array();
						foreach (array("sandbox_dir","options","site_options","transients","site_transients","posts","next_post_id","post_meta","terms","term_taxonomy","object_terms","next_term_id","comments","next_comment_id","users","user_meta","next_user_id","wpdb_tables","cron","mail","http_log","cookies_set","rewrite_rules","rewrite_flushed","query_vars","current_user_id","is_multisite","is_super_admin","caps_override","dns_mock") as $pk) {
							$snap[$pk] = $GLOBALS["ht_e2e_state"][$pk];
						}
						foreach (glob($GLOBALS["ht_e2e_state"]["sandbox_dir"] . "/ht-subreq-state-*.ser") as $sf) {
							file_put_contents($sf, serialize($snap));
						}
						echo "__HT_SUBREQ__" . json_encode(array("result" => array("prompt" => $out), "output" => $out, "error" => null, "last_response" => $GLOBALS["ht_e2e_state"]["last_response"]));
					});
					$_POST["horsetools_2fa_pending"] = horsetools_2fa_pending_token(1);
					$_POST["horsetools_2fa_code"] = "000000";
					do_action("login_form_horsetools_2fa");
					$__done = true;
					return array("prompt" => "");'
				);
			};

			$sub1 = $run_bad_2fa();
			assert_contains( 'Invalid code', $sub1['output'] . ( isset( $sub1['result']['prompt'] ) ? $sub1['result']['prompt'] : '' ) );
			$run_bad_2fa();

			// 2 failed 2FA codes reached scuri-login-max=2 -> IP locked.
			$locked = apply_filters( 'authenticate', null, 'admin', 'wrong' );
			assert_true( is_wp_error( $locked ) );
			assert_same( 'horsetools_locked', $locked->get_error_code() );

			// 3. Google OAuth for 2FA-enabled user redirects to 2FA handoff URL instead of setting auth cookie.
			$oauth_redir = assert_throws(
				'HtE2ERedirectException',
				function () use ( $admin ) {
					horsetools_google_finish_login( $admin );
				}
			);
			assert_contains( 'action=horsetools_2fa', $oauth_redir->location );
			assert_contains( 'ht2fa=', $oauth_redir->location );
		},
	),

	/* =====================================================================
	 * T3-08: F05 + F15 + F17 (EXPECTED FAIL PRE-M3/M6 FIX)
	 * ===================================================================== */
	array(
		'id'      => 'T3-08',
		'tier'    => 3,
		'feature' => 'F15',
		'name'    => 'Custom login slug renders login head CSS/redirect_login and must allow 2FA challenge submission without redirecting to home_url',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'pagenow'         => 'wp-login.php',
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'server'          => array(
						'REQUEST_URI'  => '/wp-login.php?secret-door',
						'QUERY_STRING' => 'secret-door',
					),
					'options'         => array(
						'horsetools_extend_settings' => array( 'code' => 1 ),
						'horsetools_settings'        => array(
							'scuri'         => 1,
							'scuri-2fa1'    => 1,
							'custom'        => 1,
							'custom-chan1'  => 1,
							'custom-chan11' => 'secret-door',
							'custom-ad1'    => 1,
							'custom-bg1'    => 'Color',
							'custom-bg11'   => '#123456',
						),
						'horsetools_code_settings'   => array(
							'code5' => '/* ht-login-css */ body.login{background:#fafafa;}',
						),
					),
				)
			);

			// 1. /wp-login.php?secret-door passes login_init and emits custom-ad1, code5, and redirect_login.
			do_action( 'login_init' );
			ob_start();
			do_action( 'login_enqueue_scripts' );
			do_action( 'login_head' );
			do_action( 'login_form' );
			$login_html = ob_get_clean();
			assert_contains( '/* ht-login-css */', $login_html );
			assert_contains( '#123456', $login_html );
			assert_contains( 'name="redirect_login" value="secret-door"', $login_html );

			// 2. Render horsetools_2fa_prompt() and submit its form action through login_init.
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			ob_start();
			horsetools_2fa_prompt( get_user_by( 'id', 1 ), admin_url(), false );
			$form_html = ob_get_clean();
			assert_true( 1 === preg_match( '~action=["\']([^"\']+)["\']~i', $form_html, $am ), '2FA prompt emits form action' );
			$action_url = html_entity_decode( $am[1], ENT_QUOTES );
			$parts      = wp_parse_url( $action_url );
			$_SERVER['REQUEST_URI'] = ( isset( $parts['path'] ) ? $parts['path'] : '/wp-login.php' )
				. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
			$_POST = array(
				'horsetools_2fa_pending' => horsetools_2fa_pending_token( 1 ),
				'horsetools_2fa_code'    => horsetools_2fa_code( $secret ),
			);
			// If horsetools_2fa_prompt() preserved redirect_login or slug, mirror its hidden input if present.
			if ( preg_match( '~name=["\']redirect_login["\'][^>]*value=["\']([^"\']*)["\']~i', $form_html, $rm ) ) {
				$_POST['redirect_login'] = $rm[1];
			}

			// Strict contract: submitting the 2FA form rendered by horsetools_2fa_prompt() MUST NOT be bounced to home_url() by login_init.
			try {
				do_action( 'login_init' );
			} catch ( HtE2ERedirectException $e ) {
				fail_test( 'login_init on 2FA prompt action unexpectedly redirected to ' . $e->location );
			}
		},
	),

	/* =====================================================================
	 * T3-09: F05 + F10 + F15
	 * ===================================================================== */
	array(
		'id'      => 'T3-09',
		'tier'    => 3,
		'feature' => 'F10',
		'name'    => 'Maintenance/301 exemptions honor custom login slug & admin, author enum blocked on template_redirect, and 404 logger records dead URLs',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => false ),
					'server'          => array( 'REQUEST_URI' => '/wp-login.php?secret-door&redirect=false' ),
					'options'         => array(
						'horsetools_extend_settings'    => array( 'redirect' => 1 ),
						'horsetools_settings'           => array(
							'scuri'         => 1,
							'scuri-enum1'   => 1,
							'custom-chan1'  => 1,
							'custom-chan11' => 'secret-door',
						),
						'horsetools_redirects_settings' => array(
							'redi11'      => 1,
							'redi12'      => 'https://moved.example/',
							'redi-404log' => 1,
						),
					),
				)
			);

			// Custom login slug exempt from full-site 301 / 503.
			$_SERVER['REQUEST_URI'] = '/secret-door';
			assert_true( horsetools_redirect_is_exempt(), 'Custom login slug exempt from redi11/redi3' );

			// Admin exempt.
			wp_set_current_user( 1 );
			$_SERVER['REQUEST_URI'] = '/any-page';
			assert_true( horsetools_redirect_is_exempt() );

			// Visitor on normal path not exempt and receives 301.
			wp_set_current_user( 0 );
			assert_false( horsetools_redirect_is_exempt() );
			$lvl = ob_get_level();
			$r301 = assert_throws(
				'HtE2ERedirectException',
				function () use ( $lvl ) {
					ob_start();
					try {
						horsetools_redirect_to_301();
					} finally {
						if ( ob_get_level() > $lvl ) {
							ob_end_clean();
						}
					}
				}
			);
			assert_same( 301, $r301->status );

			// Author enumeration query blocked on template_redirect.
			$_GET['author'] = '1';
			$r_enum = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $r_enum->status );
			unset( $_GET['author'] );

			// 404 logger records anonymous GET 404.
			horsetools_404_install();
			$GLOBALS['ht_e2e_state']['context']['is_404'] = true;
			$_SERVER['REQUEST_URI'] = '/dead-promo-link';
			do_action( 'template_redirect' );
			$rows = horsetools_404_recent( 10 );
			assert_count( 1, $rows );
			assert_same( '/dead-promo-link', $rows[0]->url );

			// Verify page/503.php template has zero external CDN/font URLs.
			ob_start();
			include HORSETOOLS_REPO_ROOT . '/page/503.php';
			$html_503 = ob_get_clean();
			assert_not_contains( 'fonts.googleapis.com', $html_503 );
			assert_not_contains( 'cdn.jsdelivr.net', $html_503 );
		},
	),

	/* =====================================================================
	 * T3-10: F08 + F10
	 * ===================================================================== */
	array(
		'id'      => 'T3-10',
		'tier'    => 3,
		'feature' => 'F08',
		'name'    => '.html page permalink, category base stripping, auto-slug 301 on slug change, and 404 query preservation work together',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'fire_init'       => false,
					'current_user_id' => 1,
					'context'         => array( 'is_admin' => false ),
					'options'         => array(
						'horsetools_extend_settings'    => array( 'redirect' => 1 ),
						'horsetools_settings'           => array(
							'post'       => 1,
							'post-html1' => 1,
							'post-link1' => 1,
						),
						'horsetools_redirects_settings' => array(
							'redi-autoslug' => 1,
							'redi2'         => 1,
						),
					),
				)
			);

			$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite {
				public $page_structure = '/%pagename%/';
				public function get_page_permastruct() {
					return $this->page_structure;
				}
			};
			// Reflect page_structure .html in get_permalink() for pages inside shim.
			add_filter(
				'post_link',
				function ( $url, $p ) {
					if ( isset( $p->post_type ) && 'page' === $p->post_type && false !== strpos( $GLOBALS['wp_rewrite']->page_structure, '.html' ) ) {
						return home_url( '/' . $p->post_name . '.html' );
					}
					return $url;
				},
				10,
				2
			);

			do_action( 'plugins_loaded' );
			do_action( 'init' );
			assert_same( '/%pagename%/.html', $GLOBALS['wp_rewrite']->page_structure );

			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Pricing',
					'post_name'   => 'old-pricing',
				)
			);
			do_action( 'pre_post_update', $page_id, array( 'ID' => $page_id, 'post_name' => 'new-pricing' ) );
			wp_update_post(
				array(
					'ID'        => $page_id,
					'post_name' => 'new-pricing',
				)
			);

			$map = horsetools_autoslug_list();
			assert_count( 1, $map );
			$entry = reset( $map );
			assert_same( '/old-pricing.html', $entry['from'] );
			assert_same( '/new-pricing.html', $entry['to'] );

			// 404 hit on /old-pricing.html?gclid=123 redirects 301 to /new-pricing.html?gclid=123.
			wp_set_current_user( 0 );
			$GLOBALS['ht_e2e_state']['context']['is_404'] = true;
			$_SERVER['REQUEST_URI']  = '/old-pricing.html?gclid=123';
			$_SERVER['QUERY_STRING'] = 'gclid=123';
			$r_page = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $r_page->status );
			assert_contains( '/new-pricing.html?gclid=123', $r_page->location );

			// /category/news 301 redirects to /news.
			$GLOBALS['ht_e2e_state']['context']['is_404']      = false;
			$GLOBALS['ht_e2e_state']['context']['is_category'] = true;
			$_SERVER['REQUEST_URI'] = '/category/news/';
			$r_cat = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $r_cat->status );
			assert_same( 'https://example.test/news/', $r_cat->location );
		},
	),

	/* =====================================================================
	 * T3-11: F09 + F12 + F13
	 * ===================================================================== */
	array(
		'id'      => 'T3-11',
		'tier'    => 3,
		'feature' => 'F09',
		'name'    => 'FAQPage JSON-LD extracts [ht-accordion faq="1"], TOC guards main singular query, and save_post invalidates _ht_faq_stamp',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1, 'shortcode' => 1 ),
						'horsetools_settings'        => array( 'faq-schema1' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1, 'posttype' => array( 'post' ), 'shortcode' => 1 ),
					),
				)
			);

			$body = "[horsetoc]\n\n<h2>Câu hỏi thường gặp</h2>\n\n<p>Tổng quan.</p>"
				. '<h3>Does it support shortcodes?</h3><p>Yes, natively.</p>'
				. '[ht-accordion]'
				. '[ht-item title="Is cache cleared on save?"]Yes, immediately.[/ht-item]'
				. '[/ht-accordion]';
			$main_id = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Main Singular',
					'post_content' => $body,
				)
			);
			$sec_id = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Secondary Loop Post',
					'post_content' => '<h2>Related</h2><p>Excerpt.</p>',
				)
			);
			$GLOBALS['post'] = get_post( $main_id );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( 'FAQPage', $head );
			assert_contains( 'Does it support shortcodes?', $head );
			assert_contains( 'Is cache cleared on save?', $head );
			assert_true( '' !== get_post_meta( $main_id, '_ht_faq_stamp', true ), 'FAQ cache stamp populated' );

			// [ht-accordion faq="1"] also emits FAQPage JSON-LD directly via shortcode.
			$faq_sc_html = do_shortcode( '[ht-accordion faq="1"][ht-item title="Inline accordion FAQ?"]Supported.[/ht-item][/ht-accordion]' );
			assert_contains( 'FAQPage', $faq_sc_html );
			assert_contains( 'Inline accordion FAQ?', $faq_sc_html );

			// Main post renders TOC.
			$main_out = do_shortcode( apply_filters( 'the_content', $body ) );
			assert_contains( 'id="ht-toc"', $main_out );
			assert_contains( 'ht-toc-placeholder', $main_out );

			// Secondary query (is_main_query=false) must NOT receive #ht-toc wrapper.
			$GLOBALS['ht_e2e_state']['context']['is_main_query'] = false;
			$GLOBALS['post'] = get_post( $sec_id );
			$sec_out = do_shortcode( apply_filters( 'the_content', '<h2>Related</h2><p>Excerpt.</p>' ) );
			assert_not_contains( 'id="ht-toc"', $sec_out );

			// Saving main post invalidates _ht_faq_stamp.
			$GLOBALS['ht_e2e_state']['context']['is_main_query'] = true;
			wp_update_post( array( 'ID' => $main_id, 'post_title' => 'Main Updated' ) );
			assert_same( '', get_post_meta( $main_id, '_ht_faq_stamp', true ), 'save_post clears _ht_faq_stamp' );
		},
	),

	/* =====================================================================
	 * T3-12: F07 + F13 + F14
	 * ===================================================================== */
	array(
		'id'      => 'T3-12',
		'tier'    => 3,
		'feature' => 'F07',
		'name'    => 'Link Guard filters shortcode-expanded links at priority 99 and chat hotline drift triggers contact watchdog + health drop',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
						'horsetools_settings'        => array(
							'chat'       => 1,
							'chat-nut31' => '0901234567',
							'watch-hb'   => 1,
						),
					),
				)
			);

			// Approve partner.test, leave evil.test unapproved, enable nofollow guard.
			horsetools_contact_confirm();
			horsetools_link_approve( array( 'partner.test' ) );
			horsetools_link_guard_set( 'nofollow' );
			update_option( 'horsetools_content_scan', array( 'sig' => horsetools_scan_signature(), 'done' => true, 'offset' => 0, 'since' => current_time( 'mysql' ), 'total' => 0 ), false );

			$baseline_health = horsetools_health_report();
			assert_same( 'clean', horsetools_contact_status()['state'] );

			// Switch to frontend visitor and filter content containing [ht-button] shortcodes.
			// WordPress core registers do_shortcode on the_content at priority 11 before link_guard at 99.
			add_filter( 'the_content', 'do_shortcode', 11 );
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$html_in = '[ht-button url="https://partner.test/go"]Partner[/ht-button] [ht-button url="https://evil-casino.test/bet"]Unapproved[/ht-button]';
			$out_nf  = apply_filters( 'the_content', $html_in );
			assert_true( 1 === preg_match( '~<a[^>]+href="https://evil-casino\.test/bet"[^>]*>~i', $out_nf, $em ), 'Evil link rendered' );
			assert_contains( 'nofollow', $em[0], 'Unapproved shortcode link receives rel=nofollow' );
			assert_true( 1 === preg_match( '~<a[^>]+href="https://partner\.test/go"[^>]*>~i', $out_nf, $pm ), 'Partner link rendered' );
			assert_not_contains( 'nofollow', $pm[0], 'Approved shortcode link stays clean' );

			// Strip mode removes unapproved link wrapper while keeping anchor text.
			update_option( HORSETOOLS_LINK_GUARD, 'strip', false );
			$out_strip = apply_filters( 'the_content', $html_in );
			assert_not_contains( 'evil-casino.test', $out_strip );
			assert_contains( 'Unapproved', $out_strip );
			assert_contains( 'https://partner.test/go', $out_strip );

			// Mutate chat-nut31 directly in DB -> contact status changes and health score drops.
			$o = get_option( 'horsetools_settings' );
			$o['chat-nut31'] = '0988777666';
			update_option( 'horsetools_settings', $o );
			$GLOBALS['horsetools_options'] = $o;

			assert_same( 'changed', horsetools_contact_status()['state'] );
			$drifted_health = horsetools_health_report();
			assert_true( $drifted_health['score'] < $baseline_health['score'], 'Health score drops after unconfirmed contact drift' );
		},
	),

	/* =====================================================================
	 * T3-13: F01 + F03 + F12 + F14 (EXPECTED FAIL PRE-M1/M2 F01-T2-07)
	 * ===================================================================== */
	array(
		'id'      => 'T3-13',
		'tier'    => 3,
		'feature' => 'F14',
		'name'    => 'Multisite unfiltered_html=false strips scripts on save, horsetools_toc_clean_svg strips XSS, and horsetools_sanitize_svg strips remote refs even with media off',
		'fn'      => function () {
			ht_e2e_t3_preload_svg_sanitize();
			$subadmin = new WP_User(
				array(
					'ID'         => 2,
					'user_login' => 'ms_admin',
					'roles'      => array( 'administrator' ),
					'allcaps'    => array_merge( ht_e2e_role_caps( 'administrator' ), array( 'unfiltered_html' => false ) ),
				)
			);
			ht_e2e_t3_boot_all(
				array(
					'is_multisite'    => true,
					'is_super_admin'  => false,
					'current_user_id' => 2,
					'users'           => array( 2 => $subadmin ),
					'context'         => array( 'is_admin' => true ),
					'options'         => array(
						'horsetools_extend_settings' => array( 'code' => 1, 'toc' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1 ),
						'horsetools_settings'        => array( 'chat' => 1 ), // media deliberately OFF.
					),
				)
			);

			// 1. Save code/footer/critical CSS without unfiltered_html -> stripped.
			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			ht_e2e_t3_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => $nonce,
					'horsetools_settings' => array(
						'__ht_scope'          => 'speed-acss-critical,custom-foo11',
						'speed-acss-critical' => '</style><script>alert(1)</script>body{color:red}',
						'custom-foo11'        => '<p>Footer</p><script>evil()</script>',
					),
					'horsetools_code_settings' => array(
						'__ht_scope' => 'code1,code2,code4',
						'code1'      => '<b>tag</b>body{margin:0}',
						'code2'      => '<meta name="v" content="1"><script>steal()</script>',
						'code4'      => '<div>Foot</div><script>x()</script>',
					),
				)
			);
			$saved_main = get_option( 'horsetools_settings' );
			$saved_code = get_option( 'horsetools_code_settings' );
			assert_not_contains( '<script', $saved_main['custom-foo11'] );
			assert_not_contains( '<script', $saved_main['speed-acss-critical'] );
			assert_not_contains( '<script', $saved_code['code2'] );
			assert_not_contains( '<script', $saved_code['code4'] );
			assert_not_contains( '<b>', $saved_code['code1'] );

			// 2. horsetools_toc_clean_svg() strips script and onload handlers.
			$toc_svg = horsetools_toc_clean_svg( '<svg onload="alert(1)"><script>x()</script><path d="M0 0"/></svg>' );
			assert_not_contains( '<script', $toc_svg );
			assert_not_contains( 'onload=', $toc_svg );
			assert_contains( '<path', $toc_svg );

			// 3. Strict: horsetools_sanitize_svg() MUST strip external SVG refs on chat-nut41 even when media module is OFF (F01-T2-07).
			$chat_svg = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><image xlink:href="https://evil.test/t.png"/><path d="M1 1"/></svg>' );
			assert_not_contains( 'evil.test', $chat_svg, 'horsetools_sanitize_svg must strip remote hrefs even when media module is off' );
		},
	),

	/* =====================================================================
	 * T3-14: F05 + F13 + F17
	 * ===================================================================== */
	array(
		'id'      => 'T3-14',
		'tier'    => 3,
		'feature' => 'F13',
		'name'    => 'DISALLOW_FILE_EDIT allows 2FA-unlocked signed PHP snippets while HORSETOOLS_NO_PHP blocks and HMAC rejects tampered sig',
		'fn'      => function () {
			ht_e2e_t3_boot_all(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
						'horsetools_settings'        => array(
							'scuri'           => 1,
							'scuri-2fa1'      => 1,
							'scuri-fileedit1' => 1,
						),
					),
				)
			);

			if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
				define( 'DISALLOW_FILE_EDIT', true );
			}
			assert_same( '', horsetools_php_user_blocked( 1 ) === 'no2fa_user' ? '' : 'unexpected' );
			assert_same( 'file_edit', horsetools_php_notice_reason() );

			// Enroll user 1 in 2FA and unlock PHP editing via AJAX.
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			update_user_meta( 1, '_horsetools_2fa_enabled', 1 );
			assert_same( '', horsetools_php_user_blocked( 1 ) );

			$r_unlock = ht_e2e_call_ajax(
				'horsetools_php_unlock',
				array(
					'php_nonce' => wp_create_nonce( 'horsetools_php' ),
					'code'      => horsetools_2fa_code( $secret ),
				)
			);
			assert_json_status( $r_unlock, true, 200 );
			assert_true( horsetools_php_unlocked( 1 ) );

			// Save signed PHP snippet attached to the_content_after (front).
			$r_save = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array(
					'nonce'     => wp_create_nonce( 'horsetools_snip' ),
					'title'     => 'Promo After',
					'slug'      => 'promo-after',
					'content'   => '<?php echo "[HT_PHP_OK]";',
					'on'        => '1',
					'php'       => '1',
					'php_hook'  => 'the_content_after',
					'php_scope' => 'front',
				)
			);
			assert_json_status( $r_save, true, 200 );
			$snip = horsetools_snip_read( 'promo-after' );
			assert_true( is_array( $snip ) && '' !== (string) $snip['sig'], 'Saved PHP snippet carries HMAC signature' );

			// Front-end singular main query triggers the_content_after (hooked on plugins_loaded).
			$pid = wp_insert_post( array( 'post_title' => 'Target', 'post_status' => 'publish' ) );
			$front = ht_e2e_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
				),
				'$GLOBALS["post"] = get_post(' . $pid . '); return apply_filters("the_content", "<p>Body</p>");'
			);
			assert_contains( '[HT_PHP_OK]', $front['result'] );

			// Tampering HMAC signature causes horsetools_php_exec to refuse execution.
			horsetools_snip_set( 'promo-after', 'sig', str_repeat( '0', 64 ) );
			$tampered_snip = horsetools_snip_read( 'promo-after' );
			assert_same( '', horsetools_php_exec( 'promo-after', $tampered_snip ) );

			// Restore signature, then verify HORSETOOLS_NO_PHP hard-blocks in isolated subrequest.
			horsetools_snip_set( 'promo-after', 'sig', horsetools_php_sign( '<?php echo "[HT_PHP_OK]";' ) );
			$sub = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true, 'in_the_loop' => true, 'is_main_query' => true ),
				),
				'define("HORSETOOLS_NO_PHP", true); $s = horsetools_snip_read("promo-after"); return array("blocked" => horsetools_php_blocked(), "out" => horsetools_php_exec("promo-after", $s));'
			);
			assert_same( 'constant', $sub['result']['blocked'] );
			assert_same( '', $sub['result']['out'] );
		},
	),

	/* =====================================================================
	 * T3-15: F05 + F16 + F17
	 * ===================================================================== */
	array(
		'id'      => 'T3-15',
		'tier'    => 3,
		'feature' => 'F16',
		'name'    => 'Non-admin wp-admin block skips DOING_AJAX, author-only scoping applies, anonymous REST blocked (401), and SMTP migrates starttls->tls',
		'fn'      => function () {
			$sub_user = new WP_User(
				array(
					'ID'         => 2,
					'user_login' => 'author_bob',
					'roles'      => array( 'author' ),
					'allcaps'    => ht_e2e_role_caps( 'author' ),
				)
			);
			ht_e2e_t3_boot_all(
				array(
					'current_user_id' => 2,
					'users'           => array( 2 => $sub_user ),
					'context'         => array( 'is_admin' => true, 'doing_ajax' => false ),
					'pagenow'         => 'edit.php',
					'server'          => array( 'REQUEST_URI' => '/wp-admin/edit.php' ),
					'options'         => array(
						'horsetools_settings' => array(
							'scuri'        => 1,
							'scuri-off1'   => 1,
							'user'         => 1,
							'user-wp1'     => 1,
							'user-post1'   => 1,
							'mail'         => 1,
							'mail-gsmtp1'  => 1,
							'mail-gsmtp15' => 'smtp.example.test',
							'mail-gsmtp16' => '587',
							'mail-gsmtp17' => 'starttls',
							'mail-gsmtp18' => 1,
						),
					),
				)
			);

			// 1. user-wp1 redirects non-admin on normal admin_init, but spares DOING_AJAX.
			$r_admin = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'admin_init' );
				}
			);
			assert_same( 'https://example.test/', $r_admin->location );

			$sub_ajax = ht_e2e_subrequest(
				array(
					'current_user_id' => 2,
					'context'         => array( 'is_admin' => true, 'doing_ajax' => true ),
				),
				'define("DOING_AJAX", true); do_action("admin_init"); return "ok";'
			);
			assert_same( 'ok', $sub_ajax['result'], 'DOING_AJAX must not redirect non-admin' );

			// 2. user-post1 scopes edit.php query and media modal attachments to current author.
			$q = new WP_Query();
			$q->is_main = true;
			$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = false;
			do_action( 'parse_query', $q );
			assert_same( 2, $q->get( 'author' ) );
			$att_args = apply_filters( 'ajax_query_attachments_args', array() );
			assert_same( 2, $att_args['author'] );

			// 3. scuri-off3 blocks anonymous REST requests (401 rest_not_logged_in).
			wp_set_current_user( 0 );
			$rest_err = apply_filters( 'rest_authentication_errors', null );
			assert_true( is_wp_error( $rest_err ) );
			assert_same( 'rest_not_logged_in', $rest_err->get_error_code() );
			$rest_data = $rest_err->get_error_data();
			assert_same( 401, $rest_data['status'] );

			// 4. mail-gsmtp1 migrates 'starttls' -> 'tls' on phpmailer_init.
			$phpmailer = new stdClass();
			do_action( 'phpmailer_init', $phpmailer );
			assert_same( 'smtp', $phpmailer->Mailer );
			assert_same( 'tls', $phpmailer->SMTPSecure );
		},
	),

	/* =====================================================================
	 * T3-16: F11 + F01 + F08
	 * ===================================================================== */
	array(
		'id'      => 'T3-16',
		'tier'    => 3,
		'feature' => 'F11',
		'name'    => 'Google Indexing API (F11) integrates with horsetools_scope_merge/horsetoolsRegistry (F01) and post-html1 .html permalinks (F08) via mocked HTTP',
		'fn'      => function () {
			if ( PHP_VERSION_ID < 80100 ) {
				ht_e2e_t3_stub_google_sdk();
			}
			$sa_json = '{"type":"service_account","project_id":"ht-e2e-proj","private_key":"DUMMY","client_email":"idx@ht-e2e-proj.iam.gserviceaccount.com"}';

			ht_e2e_t3_boot_all(
				array(
					'context'    => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					),
					'fire_admin' => true,
					'options'    => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_settings'        => array(
							'speed'      => '1',
							'speed-off1' => '1',
							'post'       => '1',
						),
					),
				)
			);

			// 1. F01 + F11: SEO grouped screen renders Index now tab with scope declarations for both options and populates horsetoolsRegistry.
			$_GET['page'] = 'horsetools-seo-options';
			ob_start();
			horsetools_seo_page();
			$seo_html = ob_get_clean();
			assert_contains( 'id="seo-tab5"', $seo_html, 'SEO grouped screen renders Index now tab when extend[index]=1' );
			assert_contains( 'name="horsetools_settings[__ht_scope]"', $seo_html );
			assert_contains( 'name="horsetools_gindex_settings[__ht_scope]"', $seo_html );

			$idx_fields = horsetools_global_field_index();
			$idx_ids    = array_column( $idx_fields, 'id' );
			assert_contains( 'ht-main-post-html1', $idx_ids, 'horsetoolsRegistry indexes F08 post-html1 on SEO screen when F11 extend[index] is active' );

			// 2. F01 + F08 + F11: Scoped save writes both post-html1 and gindex settings (even without unfiltered_html) while preserving sibling speed-off1.
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'manage_options' => true, 'unfiltered_html' => false );
			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			$resp  = ht_e2e_t3_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                   => $nonce,
					'horsetools_settings'        => array(
						'__ht_scope' => 'post-html1,post-link1',
						'post-html1' => '1',
					),
					'horsetools_gindex_settings' => wp_slash(
						array(
							'__ht_scope' => 'posttype,json1',
							'posttype'   => array( 'page', 'post' ),
							'json1'      => $sa_json,
						)
					),
				)
			);
			$GLOBALS['ht_e2e_state']['caps_override'] = null;
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved_main   = get_option( 'horsetools_settings', array() );
			$saved_gindex = get_option( 'horsetools_gindex_settings', array() );
			assert_same( '1', $saved_main['speed-off1'], 'Sibling speed key preserved by horsetools_scope_merge' );
			assert_same( '1', $saved_main['post-html1'], 'F08 post-html1 saved via grouped SEO form' );
			assert_same( array( 'page', 'post' ), $saved_gindex['posttype'], 'F11 posttype saved via grouped SEO form' );
			assert_same( $sa_json, $saved_gindex['json1'], 'F11 service account json1 preserved verbatim' );

			// 3. F08 + F11: In a fresh isolated PHP process booted with the persisted options from step 2, init + row_actions bind; verify .html permalink + row action + mocked Google Indexing API call.
			$persisted_cfg = array(
				'context'         => array( 'is_admin' => true ),
				'current_user_id' => 1,
				'options'         => array(
					'horsetools_extend_settings' => get_option( 'horsetools_extend_settings', array() ),
					'horsetools_settings'        => $saved_main,
					'horsetools_gindex_settings' => $saved_gindex,
				),
			);
			$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
			$cfg_file = $sandbox . '/ht-t316-cfg.json';
			$run_file = $sandbox . '/ht-t316-run.php';
			file_put_contents( $cfg_file, json_encode( $persisted_cfg ) );

			$sub_code = <<<'PHP'
if ( PHP_VERSION_ID < 80100 ) {
	$autoload = HORSETOOLS_REPO_ROOT . '/link/google-api/vendor/autoload.php';
	if ( file_exists( $autoload ) ) {
		$prev_disp = ini_get( 'display_errors' );
		ini_set( 'display_errors', '1' );
		try {
			require_once $autoload;
		} catch ( RuntimeException $e ) {
		}
		ini_set( 'display_errors', false === $prev_disp ? '0' : (string) $prev_disp );
	}
	if ( ! class_exists( '\\Google\\Client', false ) ) {
		eval( 'namespace Google { class Client {
			public function setAuthConfig($c) {}
			public function addScope($s) {}
			public function authorize() {
				return new class {
					public function post($url, $options = array()) {
						$res = wp_remote_post($url, array("body" => isset($options["body"]) ? $options["body"] : "", "headers" => array("Content-Type" => "application/json")));
						if (is_wp_error($res)) { throw new \Exception($res->get_error_message()); }
						$body = wp_remote_retrieve_body($res);
						return new class($body) { private $b; public function __construct($b) { $this->b = (string)$b; } public function getBody() { return $this->b; } };
					}
					public function get($url, $options = array()) {
						$res = wp_remote_get($url, is_array($options) ? $options : array());
						if (is_wp_error($res)) { throw new \Exception($res->get_error_message()); }
						$body = wp_remote_retrieve_body($res);
						return new class($body) { private $b; public function __construct($b) { $this->b = (string)$b; } public function getBody() { return $this->b; } };
					}
				};
			}
		} }' );
	}
}

add_filter(
	'post_link',
	function ( $url, $post ) {
		if ( $post && 'page' === $post->post_type && false !== strpos( $GLOBALS['wp_rewrite']->page_structure, '.html' ) ) {
			return home_url( '/' . $post->post_name . '.html' );
		}
		return $url;
	},
	10,
	2
);

$page_id = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_title'  => 'About SEO',
		'post_name'   => 'about-seo',
	)
);
$page_url    = get_permalink( $page_id );
$row_actions = apply_filters( 'page_row_actions', array( 'edit' => '<a>Edit</a>' ), get_post( $page_id ) );

$out = array(
	'page_structure' => $GLOBALS['wp_rewrite']->page_structure,
	'page_url'       => $page_url,
	'row_action'     => isset( $row_actions['index'] ) ? $row_actions['index'] : '',
);

if ( PHP_VERSION_ID < 80100 ) {
	ht_e2e_mock_http(
		'https://indexing.googleapis.com/v3/urlNotifications:publish',
		function ( $url, $args ) use ( $page_url ) {
			$payload = json_decode( (string) ( $args['body'] ?? '' ), true );
			$sent    = isset( $payload['url'] ) ? $payload['url'] : $page_url;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'urlNotificationMetadata' => array(
							'url'          => $sent,
							'latestUpdate' => array(
								'type'       => 'URL_UPDATED',
								'notifyTime' => '2026-12-03T12:00:00Z',
							),
						),
					)
				),
			);
		}
	);
	$out['r_post'] = ht_e2e_call_ajax(
		'horsetools_index_post',
		array(
			'nonce'   => wp_create_nonce( 'horsetools_index_now_nonce' ),
			'post_id' => $page_id,
			'url'     => 'https://attacker.test/hijack',
		)
	);
	$out['count_after_post']  = (int) get_transient( 'horsetools_index_count' );
	$out['http_log']          = $GLOBALS['ht_e2e_state']['http_log'];
	$out['r_batch']           = ht_e2e_call_ajax(
		'horsetools_index_now_ajax',
		array(
			'ajax_nonce'  => wp_create_nonce( 'horsetools_index_now_nonce' ),
			'ajax_action' => 'update',
			'url'         => $page_url,
		)
	);
	$out['count_after_batch'] = (int) get_transient( 'horsetools_index_count' );
} else {
	$out['valid_url'] = horsetools_valid_url( $page_url );
	$author_id        = wp_insert_user( array( 'user_login' => 'author_t316', 'role' => 'author' ) );
	wp_set_current_user( $author_id );
	$out['r_idor']    = ht_e2e_call_ajax(
		'horsetools_index_post',
		array(
			'nonce'   => wp_create_nonce( 'horsetools_index_now_nonce' ),
			'post_id' => $page_id,
		)
	);
}
echo '__HT_T316__' . json_encode( $out );
PHP;

			$wrapper = "<?php\n"
				. "define('HT_E2E_IN_SUBREQUEST', true);\n"
				. "require_once " . var_export( $shim, true ) . ";\n"
				. "\$cfg = json_decode(file_get_contents(" . var_export( $cfg_file, true ) . "), true);\n"
				. "\$cfg['sandbox_dir'] = " . var_export( $sandbox, true ) . ";\n"
				. "ht_e2e_reset_wp(\$cfg);\n"
				. "\$GLOBALS['horsetools_options'] = \$cfg['options']['horsetools_settings'];\n"
				. "\$GLOBALS['horsetools_extend_options'] = \$cfg['options']['horsetools_extend_settings'];\n"
				. "\$GLOBALS['horsetools_gindex_options'] = \$cfg['options']['horsetools_gindex_settings'];\n"
				. "\$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite { public \$page_structure = '/%pagename%/'; public function get_page_permastruct() { return \$this->page_structure; } };\n"
				. "\$cfg['reset'] = false;\n"
				. "ht_e2e_boot_plugin(\$cfg);\n"
				. $sub_code . "\n";
			file_put_contents( $run_file, $wrapper );

			$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
			$cmd     = ( false !== strpos( $php_bin, ' ' ) ? '"' . $php_bin . '"' : $php_bin ) . ' "' . $run_file . '"';
			$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
			$proc    = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
			assert_true( is_resource( $proc ), 'Failed to spawn T3-16 isolated PHP process' );
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$exit = proc_close( $proc );
			@unlink( $cfg_file );
			@unlink( $run_file );
			assert_same( 0, $exit, 'T3-16 child process exited ' . $exit . ': ' . $stderr . ' ' . $stdout );
			$pos = strrpos( $stdout, '__HT_T316__' );
			assert_true( false !== $pos, 'T3-16 child marker missing: ' . $stdout );
			$res = json_decode( substr( $stdout, $pos + 11 ), true );
			assert_true( is_array( $res ), 'T3-16 child JSON invalid' );

			assert_same( '/%pagename%/.html', $res['page_structure'], 'F08 post-html1 appends .html to page_structure' );
			assert_same( 'https://example.test/about-seo.html', $res['page_url'], 'Published page uses .html permalink' );
			assert_contains( 'horseindex-', $res['row_action'], 'F11 adds Index now row action to published page' );
			assert_contains( 'data-link="' . esc_url( $res['page_url'] ) . '"', $res['row_action'] );

			if ( PHP_VERSION_ID < 80100 ) {
				assert_json_status( $res['r_post'], true, 200, 'horsetools_index_post succeeds via mocked Google Indexing API' );
				assert_same( 1, (int) $res['count_after_post'], 'Quota counter increments on horsetools_index_post' );

				assert_true( count( $res['http_log'] ) >= 1, 'Mocked Google Indexing publish endpoint was called' );
				$last_http = end( $res['http_log'] );
				assert_same( 'https://indexing.googleapis.com/v3/urlNotifications:publish', $last_http['url'] );
				assert_contains( 'about-seo.html', (string) $last_http['args']['body'] );
				assert_not_contains( 'attacker.test', (string) $last_http['args']['body'] );

				assert_contains( 'Already declared', (string) $res['r_batch']['output'] );
				assert_contains( 'about-seo.html', (string) $res['r_batch']['output'] );
				assert_same( 2, (int) $res['count_after_batch'], 'Quota counter increments on horsetools_index_now_ajax' );
			} else {
				assert_true( (bool) $res['valid_url'], '.html permalink passes horsetools_valid_url()' );
				assert_json_status( $res['r_idor'], false, 403 );
			}
		},
	),
);
