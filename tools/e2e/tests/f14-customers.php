<?php
/**
 * Horse Tools E2E — Feature F14: Customers (Chat, Services, WooCommerce, Notify, Ads, Tracking).
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven Tier 1 & Tier 2 tests.
 */

if ( ! function_exists( 'ht_e2e_f14_boot' ) ) {
	function ht_e2e_f14_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$map = array(
			'horsetools_settings'          => 'horsetools_options',
			'horsetools_extend_settings'   => 'horsetools_extend_options',
			'horsetools_ads_settings'      => 'horsetools_ads_options',
			'horsetools_notify_settings'   => 'horsetools_notify_options',
		);
		if ( ! empty( $config['options'] ) && is_array( $config['options'] ) ) {
			foreach ( $map as $opt => $gvar ) {
				if ( isset( $config['options'][ $opt ] ) && is_array( $config['options'][ $opt ] ) ) {
					$GLOBALS[ $gvar ] = $config['options'][ $opt ];
				}
			}
		}
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

if ( ! function_exists( 'ht_e2e_f14_script_enqueued' ) ) {
	function ht_e2e_f14_script_enqueued( $handle ) {
		return isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts'][ $handle ] );
	}
}

if ( ! function_exists( 'ht_e2e_f14_seed_post_type_labels' ) ) {
	function ht_e2e_f14_seed_post_type_labels() {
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
	}
}

if ( ! function_exists( 'ht_e2e_f14_run_isolated' ) ) {
	/**
	 * Run a snippet in an isolated PHP_BINARY child process so raw `exit;` / `die;`
	 * paths (e.g. /ads.txt) are captured cleanly instead of aborting the test worker.
	 */
	function ht_e2e_f14_run_isolated( array $boot_config, $php_code ) {
		if ( empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
			ht_e2e_reset_wp();
		}
		$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$cfg_file = $sandbox . '/ht-f14-cfg-' . uniqid( '', true ) . '.ser';
		$run_file = $sandbox . '/ht-f14-run-' . uniqid( '', true ) . '.php';
		file_put_contents( $cfg_file, serialize( $boot_config ) );

		$script = "<?php\n"
			. "require_once " . var_export( $shim, true ) . ";\n"
			. "\$cfg = unserialize(file_get_contents(" . var_export( $cfg_file, true ) . "));\n"
			. "\$__ht_done = false;\n"
			. "\$__ht_ret  = null;\n"
			. "\$__ht_err  = null;\n"
			. "register_shutdown_function(function () use (&\$__ht_done, &\$__ht_ret, &\$__ht_err) {\n"
			. "  if (\$__ht_done) { return; }\n"
			. "  \$out = '';\n"
			. "  while (ob_get_level() > 0) { \$out = ob_get_clean() . \$out; }\n"
			. "  echo '__HT_ISO__' . json_encode(array('output' => \$out, 'ret' => \$__ht_ret, 'error' => \$__ht_err, 'raw_exit' => true, 'last_response' => isset(\$GLOBALS['ht_e2e_state']['last_response']) ? \$GLOBALS['ht_e2e_state']['last_response'] : null));\n"
			. "});\n"
			. "ob_start();\n"
			. "try {\n"
			. "  ht_e2e_reset_wp(\$cfg);\n"
			. "  \$__map = array('horsetools_settings'=>'horsetools_options','horsetools_extend_settings'=>'horsetools_extend_options','horsetools_ads_settings'=>'horsetools_ads_options','horsetools_notify_settings'=>'horsetools_notify_options');\n"
			. "  if (!empty(\$cfg['options']) && is_array(\$cfg['options'])) { foreach (\$__map as \$o => \$g) { if (isset(\$cfg['options'][\$o]) && is_array(\$cfg['options'][\$o])) { \$GLOBALS[\$g] = \$cfg['options'][\$o]; } } }\n"
			. "  \$cfg['reset'] = false;\n"
			. "  ht_e2e_boot_plugin(\$cfg);\n"
			. "  \$__ht_ret = (function () {\n" . $php_code . "\n  })();\n"
			. "} catch (HtE2EExitException \$e) {\n"
			. "  \$__ht_ret = array('exit_exception' => get_class(\$e));\n"
			. "} catch (Throwable \$e) {\n"
			. "  \$__ht_err = get_class(\$e) . ': ' . \$e->getMessage();\n"
			. "}\n"
			. "\$__ht_out = '';\n"
			. "while (ob_get_level() > 0) { \$__ht_out = ob_get_clean() . \$__ht_out; }\n"
			. "\$__ht_done = true;\n"
			. "echo '__HT_ISO__' . json_encode(array('output' => \$__ht_out, 'ret' => \$__ht_ret, 'error' => \$__ht_err, 'raw_exit' => false, 'last_response' => isset(\$GLOBALS['ht_e2e_state']['last_response']) ? \$GLOBALS['ht_e2e_state']['last_response'] : null));\n";

		file_put_contents( $run_file, $script );
		$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
		$cmd     = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin ) . ' ' . escapeshellarg( $run_file );
		$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$proc    = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $proc );
		@unlink( $cfg_file );
		@unlink( $run_file );

		$pos = strpos( $stdout, '__HT_ISO__' );
		if ( false === $pos ) {
			fail_test( 'Isolated child failed: stdout=' . $stdout . ' stderr=' . $stderr );
		}
		$data = json_decode( substr( $stdout, $pos + 10 ), true );
		if ( ! is_array( $data ) ) {
			fail_test( 'Isolated child returned invalid JSON: ' . $stdout );
		}
		return $data;
	}
}

return array(
	// =========================================================================
	// TIER 1 — HAPPY-PATH FUNCTIONAL E2E
	// =========================================================================
	array(
		'id'      => 'F14-T1-01',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'Floating chat renders channels, prefill msg, target=_blank, business hours, and skins',
		'fn'      => function () {
			ht_e2e_f14_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'chat'             => '1',
							'chat-nut1'        => '1',
							'chat-nut-skin'    => 'Card',
							'chat-nut-new'     => '1',
							'chat-msg'         => 'Hello Horse Tools',
							'chat-qr'          => '1',
							'chat-bubble'      => '1',
							'chat-bubble-text' => 'Need help?',
							'chat-bubble-delay'=> '2',
							'chat-avatar'      => 'https://example.test/avatar.png',
							'chat-greet'       => 'Welcome!',
							'chat-quick'       => "Pricing|https://example.test/pricing\nContact|tel:0901234567",
							'chat-bh'          => '1',
							'chat-bh-open'     => '00:00',
							'chat-bh-close'    => '23:59',
							'chat-bh-days'     => array( 0, 1, 2, 3, 4, 5, 6 ),
							'chat-nut11'       => 'Phone',
							'chat-nut21'       => 'Call Us',
							'chat-nut31'       => '0901234567',
							'chat-nut12'       => 'Whatsapp',
							'chat-nut22'       => 'WA Support',
							'chat-nut32'       => '84901234567',
							'chat-nut13'       => 'SMS',
							'chat-nut23'       => 'Text Us',
							'chat-nut33'       => '0901234567',
							'chat-nut14'       => 'Line',
							'chat-nut24'       => 'Line Chat',
							'chat-nut34'       => '@myline',
						),
					),
				)
			);

			do_action( 'wp_enqueue_scripts' );
			assert_true( ht_e2e_f14_script_enqueued( 'chat-js' ), 'chat-js should be enqueued' );
			assert_true( wp_style_is( 'chat-css', 'enqueued' ), 'chat-css should be enqueued' );
			assert_true( ht_e2e_f14_script_enqueued( 'horsetools-qr' ), 'horsetools-qr should be enqueued when chat-qr is set' );
			assert_true( horsetools_chat_is_open(), 'Business hours 00:00-23:59 on all days should be open' );

			ob_start();
			do_action( 'wp_footer' );
			$html = ob_get_clean();

			assert_contains( 'tel:0901234567', $html );
			assert_contains( 'https://wa.me/84901234567?text=Hello%20Horse%20Tools', $html );
			assert_contains( 'sms:0901234567?body=Hello%20Horse%20Tools', $html );
			assert_contains( 'https://line.me/ti/p/~myline', $html );
			assert_contains( 'target="_blank"', $html );
			assert_contains( 'id="ht-greet"', $html );
			assert_contains( 'Need help?', $html );
			assert_contains( 'ht-card-panel', $html );
			assert_contains( 'We reply quickly', $html );

			// Also verify Livechat skin renders greeting and quick-reply chips cleanly.
			$GLOBALS['horsetools_options']['chat-nut-skin'] = 'Livechat';
			ob_start();
			horsetools_add_chat();
			$lc_html = ob_get_clean();
			assert_contains( 'ht-lc', $lc_html );
			assert_contains( 'Call Us', $lc_html );
			assert_contains( 'Welcome!', $lc_html );
			assert_contains( 'https://example.test/pricing', $lc_html );
		},
	),
	array(
		'id'      => 'F14-T1-02',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'Mobile bottom navigation bar renders configured slots, skips empty slots, and hides on excluded pages',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_page' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'chat'          => '1',
							'chat-nav1'     => '1',
							'chat-nav-skin' => 'Momo',
							'chat-nav01'    => '<svg viewBox="0 0 10 10"><circle cx="5" cy="5" r="4"/></svg>',
							'chat-nav02'    => 'Menu',
							'chat-nav03'    => 'https://example.test/menu',
							'chat-nav04'    => '#horsenavi',
							'chat-nav21'    => 'Services',
							'chat-nav41'    => '#ht-services',
							// Slot 2 intentionally blank -> must be skipped by horsetools_navi_button.
							'chat-nav23'    => 'Call',
							'chat-nav33'    => 'tel:090999888',
							'chat-nav-hi'   => 'checkout',
						),
					),
				)
			);

			ob_start();
			horsetools_add_chat();
			$html = ob_get_clean();

			assert_contains( 'ht-boxnavi', $html );
			assert_contains( 'navi-skin1', $html );
			assert_contains( 'id="horsenavi"', $html );
			assert_contains( 'id="ht-services"', $html );
			assert_contains( 'href="tel:090999888"', $html );
			assert_contains( 'id="ht-navi-menu"', $html );
			// Only 3 side-slot buttons (slot 1, 3) plus center; slot 2 & 4 must not render anchor tags.
			assert_not_contains( 'Demo', $html, 'Empty side slots must not render placeholder Demo buttons' );

			// Suppress on hidden page slug 'checkout'.
			$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'checkout', 'post_title' => 'Checkout' ) );
			$GLOBALS['ht_e2e_state']['context']['is_page']        = true;
			$GLOBALS['ht_e2e_state']['context']['queried_object'] = get_post( $page_id );
			$GLOBALS['post'] = get_post( $page_id );

			ob_start();
			horsetools_add_chat();
			$hidden_html = ob_get_clean();
			assert_not_contains( 'ht-boxnavi', $hidden_html, 'Mobile nav bar must be suppressed on chat-nav-hi page' );
		},
	),
	array(
		'id'      => 'F14-T1-03',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'Services panel AJAX save stores sanitized items and renders dialog + launcher in footer',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'chat'         => '1',
							'chat-bh'      => '1',
							'chat-bh-open' => '00:00',
							'chat-bh-close'=> '23:59',
						),
					),
				)
			);

			$payload = array(
				'on'            => 1,
				'title'         => 'Our Services',
				'layout'        => 'coupon',
				'color'         => 'blue',
				'display'       => 'modal',
				'launcher'      => 1,
				'launcher_text' => 'Deals',
				'launcher_icon' => 'gift',
				'items'         => array(
					array(
						'icon'        => 'ticket',
						'img'         => '',
						'title'       => 'Save 20%',
						'sub'         => 'HORSE20',
						'link'        => 'https://example.test/deals',
						'badge'       => 'HOT',
						'badge_color' => 'red',
					),
				),
			);

			$resp = ht_e2e_call_ajax(
				'horsetools_services_save',
				array(
					'nonce' => wp_create_nonce( 'horsetools_services' ),
					'data'  => wp_json_encode( $payload ),
				)
			);
			assert_json_status( $resp, true, 200 );

			$saved = get_option( 'horsetools_services' );
			assert_same( 1, $saved['on'] );
			assert_same( 'coupon', $saved['layout'] );
			assert_same( 'HORSE20', $saved['items'][0]['sub'] );

			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			do_action( 'wp_enqueue_scripts' );
			assert_true( ht_e2e_f14_script_enqueued( 'ht-services' ), 'services.js should be enqueued' );

			ob_start();
			do_action( 'wp_footer' );
			$footer = ob_get_clean();
			assert_contains( 'id="ht-services-panel"', $footer );
			assert_contains( 'data-code="HORSE20"', $footer );
			assert_contains( 'ht-svc-launch', $footer );
			assert_contains( 'Deals', $footer );
			assert_contains( 'ht-svc-open', $footer );
		},
	),
	array(
		'id'      => 'F14-T1-04',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'WooCommerce button labels, zero/out-of-stock prices, currency symbol, and Telegram order alert',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'woocommerce' => true,
					'context'     => array( 'is_admin' => false ),
					'options'     => array(
						'woocommerce_currency' => 'VND',
						'horsetools_settings'  => array(
							'woo'        => '1',
							'woo-text1'  => 'Buy Now',
							'woo-text2'  => 'Order',
							'woo-text3'  => 'Contact for Price',
							'woo-text4'  => 'Sold Out',
							'woo-cy1'    => 'VNĐ',
							'woo-tele1'  => '1',
							'woo-tele11' => '12345:BOTTOKEN',
							'woo-tele12' => '-100999888',
						),
					),
				)
			);

			assert_same( 'Buy Now', apply_filters( 'woocommerce_product_single_add_to_cart_text', 'Add to cart' ) );
			assert_same( 'Order', apply_filters( 'woocommerce_product_add_to_cart_text', 'Add to cart' ) );
			assert_same( 'VNĐ', apply_filters( 'woocommerce_currency_symbol', '₫', 'VND' ) );
			assert_same( '$', apply_filters( 'woocommerce_currency_symbol', '$', 'USD' ) );

			$zero_product = new class {
				public function get_price() { return 0; }
				public function is_on_sale() { return false; }
				public function get_regular_price() { return 0; }
				public function is_in_stock() { return true; }
			};
			$zero_html = apply_filters( 'woocommerce_get_price_html', '0', $zero_product );
			assert_contains( 'Contact for Price', $zero_html );

			$oos_product = new class {
				public function get_price() { return 500; }
				public function is_on_sale() { return false; }
				public function get_regular_price() { return 500; }
				public function is_in_stock() { return false; }
			};
			$oos_html = apply_filters( 'woocommerce_get_price_html', '500', $oos_product );
			assert_contains( 'Sold Out', $oos_html );

			$GLOBALS['ht_e2e_state']['wc_orders'][42] = new class {
				public function get_data() {
					return array(
						'billing' => array(
							'first_name' => 'An',
							'last_name'  => 'Nguyen',
							'phone'      => '090111222',
						),
					);
				}
			};
			ht_e2e_mock_http(
				'https://api.telegram.org/',
				array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' )
			);

			do_action( 'woocommerce_checkout_order_processed', 42 );
			$http_log = $GLOBALS['ht_e2e_state']['http_log'];
			assert_count( 1, $http_log, 'Telegram alert should make 1 HTTP POST' );
			assert_contains( 'api.telegram.org/bot12345%3ABOTTOKEN/sendMessage', $http_log[0]['url'] );
			assert_contains( 'Nguyen An', $http_log[0]['args']['body']['text'] );
			assert_contains( '090111222', $http_log[0]['args']['body']['text'] );
		},
	),
	array(
		'id'      => 'F14-T1-05',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'AdSense content/head injection, /ads.txt rewrite & output, and Notify/Cookie/Popup rendering',
		'fn'      => function () {
			$boot = array(
				'current_user_id' => 0,
				'context' => array(
					'is_admin'    => false,
					'is_singular' => true,
					'in_the_loop' => true,
					'is_main_query' => true,
					'is_feed'     => false,
				),
				'options' => array(
					'horsetools_extend_settings' => array(
						'ads'    => '1',
						'notify' => '1',
					),
					'horsetools_ads_settings'    => array(
						'ads-sense1'  => '1',
						'ads-sense11' => '<meta name="google-adsense-account" content="ca-pub-1234">',
						'posttype'    => array( 'post' ),
						'ads-sense-p1'=> '<div class="ad-top">TOP</div>',
						'ads-sense-p2'=> '<div class="ad-bot">BOT</div>',
						'ads-sense-c1'=> 'p',
						'ads-sense-c2'=> '2',
						'ads-sense-c3'=> '<div class="ad-mid">MID</div>',
						'ads-adstxt1' => '1',
						'ads-adstxt2' => "google.com, pub-1234, DIRECT, f08c47fec0942fa0",
					),
					'horsetools_notify_settings' => array(
						'notify-block1'   => '1',
						'notify-block12'  => 'Adblock On',
						'notify-notis1'   => '1',
						'notify-notis11'  => 'Flash Sale Today',
						'notify-cookie1'  => '1',
						'notify-cookie-c2'=> 'Bar',
						'notify-cookie2'  => '1',
						'notify-popup1'   => '1',
						'notify-popup12'  => 'Promo',
						'notify-popup13'  => 'Code: [ht_e2e_promo]',
						'notify-popup-c1' => '24',
					),
				),
			);
			ht_e2e_f14_boot( $boot );

			add_shortcode( 'ht_e2e_promo', function () { return 'PROMO50'; } );
			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Ad Post', 'post_content' => '<p>1</p><p>2</p><p>3</p>' ) );
			$GLOBALS['post'] = get_post( $pid );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( 'ca-pub-1234', $head );

			$filtered = apply_filters( 'the_content', '<p>One</p><p>Two</p><p>Three</p>' );
			assert_contains( '<div class="ad-top">TOP</div><p>One</p>', $filtered );
			assert_contains( '<p>Two</p><div class="ad-mid">MID</div>', $filtered );
			assert_contains( '<div class="ad-bot">BOT</div>', $filtered );

			assert_array_has_key( '^ads\.txt$', $GLOBALS['ht_e2e_state']['rewrite_rules'] );
			assert_contains( 'ads_txt', apply_filters( 'query_vars', array() ) );

			do_action( 'wp_enqueue_scripts' );
			assert_true( ht_e2e_f14_script_enqueued( 'horseblocker' ) );
			assert_true( ht_e2e_f14_script_enqueued( 'horsecookie' ) );
			assert_true( ht_e2e_f14_script_enqueued( 'horsepopup' ) );

			ob_start();
			do_action( 'wp_body_open' );
			do_action( 'wp_footer' );
			$body_footer = ob_get_clean();
			assert_contains( 'id="googleads"', $body_footer );
			assert_contains( 'id="ht-blocker"', $body_footer );
			assert_contains( 'Flash Sale Today', $body_footer );
			assert_contains( 'ht-cookie-bar', $body_footer );
			assert_contains( 'ht-cookie-no', $body_footer );
			assert_contains( 'Code: PROMO50', $body_footer );

			// Test /ads.txt output via isolated child so raw exit; in inc/ads.php does not kill worker.
			$boot['server'] = array( 'REQUEST_URI' => '/ads.txt' );
			$iso = ht_e2e_f14_run_isolated(
				$boot,
				'$GLOBALS["ht_e2e_state"]["query_vars"]["ads_txt"] = "1"; do_action("template_redirect");'
			);
			assert_same( 'google.com, pub-1234, DIRECT, f08c47fec0942fa0', $iso['output'] );
		},
	),
	array(
		'id'      => 'F14-T1-06',
		'tier'    => 1,
		'feature' => 'F14',
		'name'    => 'Contact click tracking enqueues horsetrack.js, probes GA4/GTM via AJAX, and recheck clears transients',
		'fn'      => function () {
			ht_e2e_f14_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array( 'track-contact1' => '1' ),
						'my_analytics_opt'    => 'gtag("config", "G-ABC123456");',
					),
				)
			);

			do_action( 'wp_enqueue_scripts' );
			assert_true( ht_e2e_f14_script_enqueued( 'horsetools-track' ), 'horsetrack.js should enqueue on frontend' );

			$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
			ht_e2e_mock_http(
				'https://example.test/',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><head><title>example.test</title>' . str_repeat( ' ', 600 ) . '<script src="https://www.googletagmanager.com/gtag/js?id=G-ABC123456"></script></head><body></body></html>',
				)
			);

			$resp = ht_e2e_call_ajax(
				'horsetools_track_probe',
				array( '_ajax_nonce' => wp_create_nonce( 'horsetools_track_probe' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_true( $resp['data']['found'] );
			assert_same( 'G-ABC123456', $resp['data']['id'] );
			assert_same( 'gtag', $resp['data']['route'] );
			assert_true( is_array( get_transient( 'horsetools_track_detect' ) ) );

			// Trigger recheck on admin_init.
			$_GET['horsetools-track-recheck'] = '1';
			$_GET['_wpnonce']                 = wp_create_nonce( 'horsetools_track_recheck' );
			$_REQUEST                         = $_GET;
			assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'admin_init' );
				}
			);
			assert_false( get_transient( 'horsetools_track_detect' ), 'Recheck must delete cached detection transient' );
		},
	),

	// =========================================================================
	// TIER 2 — BOUNDARY, SECURITY & ERROR HANDLING
	// =========================================================================
	array(
		'id'      => 'F14-T2-01',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => 'SVG sanitization strips script/onload/remote-use in chat-nut41 and chat-nav01/11 EVEN with unfiltered_html',
		'fn'      => function () {
			$dirty_svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><use href="https://evil.test/x.svg#a"/><path d="M0 0"/></svg>';

			// 1. Single-site admin WITH unfiltered_html (Contract #3: MUST still sanitize SVGs!).
			ht_e2e_f14_boot(
				array(
					'is_multisite'  => false,
					'caps_override' => array( 'unfiltered_html' => true ),
					'context'       => array( 'is_admin' => true ),
				)
			);
			$nonce2 = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			try {
				ht_e2e_call_admin_post(
					HORSETOOLS_SAVE_ACTION,
					array(
						'_wpnonce'            => $nonce2,
						'horsetools_settings' => array(
							'__ht_scope' => 'chat,chat-nut1,chat-nut11,chat-nut31,chat-nut41,chat-nav1,chat-nav01,chat-nav03,chat-nav11,chat-nav21,chat-nav31',
							'chat'       => '1',
							'chat-nut1'  => '1',
							'chat-nut11' => 'Custom',
							'chat-nut31' => 'https://example.test/c',
							'chat-nut41' => $dirty_svg,
							'chat-nav1'  => '1',
							'chat-nav01' => $dirty_svg,
							'chat-nav03' => 'https://example.test/c',
							'chat-nav11' => $dirty_svg,
							'chat-nav21' => 'S1',
							'chat-nav31' => 'https://example.test/s1',
						),
					)
				);
			} catch ( RuntimeException $e ) {
				fail_test( 'SVG sanitizer failed: ' . $e->getMessage() );
			}

			$saved_uh = get_option( 'horsetools_settings' );
			$iso      = ht_e2e_f14_run_isolated(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array( 'horsetools_settings' => $saved_uh ),
				),
				'ob_start(); horsetools_add_chat(); return ob_get_clean();'
			);
			$rendered = (string) $iso['ret'];

			assert_not_contains( '<script', $rendered, 'Rendered chat/nav SVG must never contain <script> even for unfiltered_html admins' );
			assert_not_contains( 'onload=', $rendered, 'Rendered chat/nav SVG must never contain onload= even for unfiltered_html admins' );
			assert_not_contains( 'https://evil.test/', $rendered, 'Rendered chat/nav SVG must strip remote <use href>' );

			// 2. Subsite admin WITHOUT unfiltered_html (run in isolated child so re-boot is clean).
			$iso_no_uh = ht_e2e_f14_run_isolated(
				array(
					'is_multisite'  => true,
					'caps_override' => array( 'unfiltered_html' => false ),
					'context'       => array( 'is_admin' => true ),
				),
				'
				$nonce = wp_create_nonce(HORSETOOLS_SAVE_ACTION);
				try {
					ht_e2e_call_admin_post(
						HORSETOOLS_SAVE_ACTION,
						array(
							"_wpnonce" => $nonce,
							"horsetools_settings" => array(
								"__ht_scope" => "chat,chat-nut1,chat-nut11,chat-nut31,chat-nut41,chat-nav1,chat-nav01,chat-nav03,chat-nav11,chat-nav21,chat-nav31",
								"chat" => "1", "chat-nut1" => "1", "chat-nut11" => "Custom", "chat-nut31" => "https://example.test/c",
								"chat-nut41" => ' . var_export( $dirty_svg, true ) . ',
								"chat-nav1" => "1", "chat-nav01" => ' . var_export( $dirty_svg, true ) . ',
								"chat-nav03" => "https://example.test/c", "chat-nav11" => ' . var_export( $dirty_svg, true ) . ',
								"chat-nav21" => "S1", "chat-nav31" => "https://example.test/s1",
							),
						)
					);
				} catch (RuntimeException $e) {
					return array("err" => $e->getMessage());
				}
				return array("saved" => get_option("horsetools_settings"));
				'
			);
			if ( ! empty( $iso_no_uh['ret']['err'] ) ) {
				fail_test( 'SVG sanitizer failed without unfiltered_html: ' . $iso_no_uh['ret']['err'] );
			}
			$saved_no_uh = $iso_no_uh['ret']['saved'];
			assert_not_contains( '<script', $saved_no_uh['chat-nut41'] );
			assert_not_contains( 'onload=', $saved_no_uh['chat-nut41'] );
			assert_not_contains( '<script', $saved_no_uh['chat-nav01'] );
			assert_not_contains( 'onload=', $saved_no_uh['chat-nav11'] );
		},
	),
	array(
		'id'      => 'F14-T2-02',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => 'Services & Track AJAX enforce 403 JSON cap-before-nonce, reject bad JSON, and block javascript: links',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'chat' => '1', 'track-contact1' => '1' ),
						'horsetools_services' => array( 'on' => 1, 'title' => 'KeepMe', 'items' => array() ),
					),
				)
			);

			// 1. Subscriber with INVALID nonce must still receive 403 JSON (cap checked BEFORE nonce).
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f14', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );

			$r_svc_sub = ht_e2e_call_ajax( 'horsetools_services_save', array( 'nonce' => 'bad', 'data' => '{}' ) );
			assert_json_status( $r_svc_sub, false, 403, 'Subscriber must get 403 JSON on services_save before nonce check' );

			$r_trk_sub = ht_e2e_call_ajax( 'horsetools_track_probe', array( '_ajax_nonce' => 'bad' ) );
			assert_json_status( $r_trk_sub, false, 403, 'Subscriber must get 403 JSON on track_probe before nonce check' );

			// 2. Admin with INVALID nonce must receive 403 JSON (not raw wp_die).
			wp_set_current_user( 1 );
			$r_svc_bad_nonce = ht_e2e_call_ajax( 'horsetools_services_save', array( 'nonce' => 'bad', 'data' => '{}' ) );
			assert_json_status( $r_svc_bad_nonce, false, 403, 'Invalid nonce on services_save must return 403 JSON' );

			$r_trk_bad_nonce = ht_e2e_call_ajax( 'horsetools_track_probe', array( '_ajax_nonce' => 'bad' ) );
			assert_json_status( $r_trk_bad_nonce, false, 403, 'Invalid nonce on track_probe must return 403 JSON' );

			// 3. Malformed JSON must fail cleanly without wiping existing horsetools_services.
			$r_bad_json = ht_e2e_call_ajax(
				'horsetools_services_save',
				array( 'nonce' => wp_create_nonce( 'horsetools_services' ), 'data' => '{not-json' )
			);
			assert_json_status( $r_bad_json, false );
			assert_same( 'KeepMe', get_option( 'horsetools_services' )['title'] );

			// 4. javascript: URL in service item must be stripped on save.
			$r_xss_link = ht_e2e_call_ajax(
				'horsetools_services_save',
				array(
					'nonce' => wp_create_nonce( 'horsetools_services' ),
					'data'  => wp_json_encode(
						array(
							'on'    => 1,
							'title' => 'Svc',
							'items' => array(
								array( 'title' => 'Bad Link', 'link' => 'javascript:alert(1)', 'img' => 'javascript:alert(2)' ),
							),
						)
					),
				)
			);
			assert_json_status( $r_xss_link, true, 200 );
			$saved = get_option( 'horsetools_services' );
			assert_not_contains( 'javascript:', $saved['items'][0]['link'] );
			assert_not_contains( 'javascript:', $saved['items'][0]['img'] );
		},
	),
	array(
		'id'      => 'F14-T2-03',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => 'Notify/Popup/Cookie strip script/onerror XSS and clamp out-of-range numeric boundaries',
		'fn'      => function () {
			ht_e2e_f14_boot(
				array(
					'current_user_id' => 1,
					'context'         => array( 'is_admin' => true ),
					'options'         => array(
						'horsetools_extend_settings' => array( 'notify' => '1' ),
						'horsetools_notify_settings' => array(
							'notify-block1'   => '1',
							'notify-block12'  => 'Title <script>alert(1)</script>',
							'notify-block13'  => '<p>Body</p><script>evil()</script><img src=x onerror=alert(1)>',
							'notify-notis1'   => '1',
							'notify-notis11'  => '<b>Hi</b><script>xss()</script>',
							'notify-cookie1'  => '1',
							'notify-cookie12' => 'Cookie <script>c()</script>',
							'notify-cookie-l1'=> 'javascript:alert(1)',
							'notify-popup1'   => '1',
							'notify-popup13'  => 'Popup <script>p()</script>',
							'notify-popup-c1' => '-10',
							'notify-popup-m1' => '99999',
							'notify-popup-m2' => '-50',
						),
					),
				)
			);

			// Verify sanitizer clamps notify-popup-c1 / m1 / m2.
			$san = horsetools_sanitize_notify(
				array(
					'notify-popup-c1' => '-10',
					'notify-popup-m1' => '99999',
					'notify-popup-m2' => '-50',
				)
			);
			assert_true( (int) $san['notify-popup-c1'] >= 0, 'Cooldown hours must clamp negative input to >= 0' );
			assert_same( '200', (string) $san['notify-popup-m1'], 'Popup radius notify-popup-m1 must clamp 99999 to 200' );
			assert_same( '0', (string) $san['notify-popup-m2'], 'Popup max width notify-popup-m2 must clamp -50 to 0' );

			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			wp_set_current_user( 0 );
			ob_start();
			do_action( 'wp_footer' );
			$html = ob_get_clean();

			assert_not_contains( '<script>', $html );
			assert_not_contains( 'onerror=', $html );
			assert_not_contains( 'javascript:alert(1)', $html );
			assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		},
	),
	array(
		'id'      => 'F14-T2-04',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => '/ads.txt rejects non-root paths, legacy ads-click* stays inert, and AdSense respects singular/main-query/non-feed guard',
		'fn'      => function () {
			$boot = array(
				'context' => array(
					'is_admin'      => false,
					'is_singular'   => false,
					'in_the_loop'   => true,
					'is_main_query' => true,
					'is_feed'       => false,
				),
				'options' => array(
					'horsetools_extend_settings' => array( 'ads' => '1' ),
					'horsetools_ads_settings'    => array(
						'ads-sense1'   => '1',
						'posttype'     => array( 'post' ),
						'ads-sense-p1' => '<div class="ad-top">AD</div>',
						'ads-adstxt1'  => '1',
						'ads-adstxt2'  => 'google.com, pub-9999, DIRECT',
						'ads-click1'   => '1',
						'ads-click11'  => 'https://spam.example.test',
					),
				),
				'server'  => array( 'REQUEST_URI' => '/some-404-page/?ads_txt=1' ),
			);
			ht_e2e_f14_boot( $boot );

			// 1. Non-/ads.txt path with ?ads_txt=1 must return early without outputting ads.txt body.
			$GLOBALS['ht_e2e_state']['query_vars']['ads_txt'] = '1';
			ob_start();
			do_action( 'template_redirect' );
			$out = ob_get_clean();
			assert_same( '', $out, 'Non-/ads.txt REQUEST_URI must not serve ads.txt' );

			// 2. Legacy ads-click* must not enqueue any scripts or output click-hijack listeners.
			do_action( 'wp_enqueue_scripts' );
			ob_start();
			do_action( 'wp_footer' );
			$footer = ob_get_clean();
			assert_not_contains( 'spam.example.test', $footer );

			// 3. the_content AdSense MUST NOT inject in archive (is_singular=false) or RSS feed (is_feed=true).
			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'P1' ) );
			$GLOBALS['post'] = get_post( $pid );

			$archive_content = apply_filters( 'the_content', '<p>Archive excerpt</p>' );
			assert_not_contains( 'ad-top', $archive_content, 'AdSense must not inject when is_singular() is false' );

			$GLOBALS['ht_e2e_state']['context']['is_singular'] = true;
			$GLOBALS['ht_e2e_state']['context']['is_feed']     = true;
			$feed_content = apply_filters( 'the_content', '<p>Feed body</p>' );
			assert_not_contains( 'ad-top', $feed_content, 'AdSense must not inject inside RSS feeds (is_feed() === true)' );
		},
	),
	array(
		'id'      => 'F14-T2-05',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => 'WooCommerce Telegram guards missing/null order & empty token, and chat business hours handle overnight range',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'woocommerce' => true,
					'context'     => array( 'is_admin' => false ),
					'options'     => array(
						'horsetools_settings' => array(
							'chat'          => '1',
							'chat-bh'       => '1',
							'chat-bh-open'  => '22:00',
							'chat-bh-close' => '06:00',
							'chat-bh-days'  => array( (int) gmdate( 'w' ) ),
							'woo'           => '1',
							'woo-tele1'     => '1',
							'woo-tele11'    => '12345:BOTTOKEN',
							'woo-tele12'    => '-100999888',
						),
					),
				)
			);

			// 1. Order ID 0 or missing order ID (wc_get_order returns false) must not fatal or send HTTP.
			horsetools_woo_telegram( 0 );
			try {
				horsetools_woo_telegram( 999999 );
			} catch ( Throwable $e ) {
				fail_test( 'horsetools_woo_telegram(999999) crashed on missing/false order: ' . $e->getMessage() );
			}
			assert_count( 0, $GLOBALS['ht_e2e_state']['http_log'], 'Missing order must make zero Telegram HTTP requests' );

			// 2. Empty token/chatID skips HTTP even for a valid order.
			$GLOBALS['ht_e2e_state']['wc_orders'][77] = new class {
				public function get_data() {
					return array( 'billing' => array( 'first_name' => 'A', 'last_name' => 'B', 'phone' => '1' ) );
				}
			};
			$GLOBALS['horsetools_options']['woo-tele11'] = '';
			horsetools_woo_telegram( 77 );
			assert_count( 0, $GLOBALS['ht_e2e_state']['http_log'], 'Empty bot token must make zero Telegram HTTP requests' );

			// 3. Business hours: inactive weekday returns false; overnight check evaluates cleanly.
			$today = (int) current_time( 'w' );
			$other = ( $today + 1 ) % 7;
			$GLOBALS['horsetools_options']['chat-bh-days'] = array( $other );
			assert_false( horsetools_chat_is_open(), 'Inactive day must report closed' );

			$GLOBALS['horsetools_options']['chat-bh-days'] = array( $today );
			$now = current_time( 'H:i' );
			$expected_overnight = ( $now >= '22:00' || $now < '06:00' );
			assert_same( $expected_overnight, horsetools_chat_is_open(), 'Overnight schedule must evaluate accurately' );
		},
	),
	array(
		'id'      => 'F14-T2-06',
		'tier'    => 2,
		'feature' => 'F14',
		'name'    => 'Customers grouped admin screen has zero duplicate DOM IDs and zero untyped buttons',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'notify' => '1', 'ads' => '1' ),
					),
					'fire_admin' => true,
				)
			);
			ht_e2e_f14_seed_post_type_labels();

			ob_start();
			horsetools_customers_page();
			$html = ob_get_clean();

			assert_contains( 'cu-tab1', $html );
			assert_contains( 'cu-tab10', $html );

			// Parse exact id="..." attributes (avoid matching data-input-id="...").
			preg_match_all( '/(?<![a-zA-Z0-9_-])id\s*=\s*"([^"]+)"/i', $html, $id_matches );
			$counts = array_count_values( $id_matches[1] );
			$dups   = array();
			foreach ( $counts as $id => $cnt ) {
				if ( $cnt > 1 ) {
					$dups[] = $id . ' (' . $cnt . 'x)';
				}
			}
			assert_same( array(), $dups, 'Customers screen must have zero duplicate DOM IDs' );

			// Check every <button ...> inside <form> has explicit type="...".
			preg_match_all( '/<button\b([^>]*)>/i', $html, $btn_matches );
			$untyped = array();
			foreach ( $btn_matches[1] as $attrs ) {
				if ( ! preg_match( '/\btype\s*=/i', $attrs ) ) {
					$untyped[] = '<button' . trim( $attrs ) . '>';
				}
			}
			assert_same( array(), $untyped, 'Every <button> on Customers screen must declare type="..."' );
		},
	),
);
