<?php
/**
 * Horse Tools E2E — Feature F02: Speed Optimization.
 */

if ( ! function_exists( 'is_robots' ) ) {
	function is_robots() {
		return ! empty( $GLOBALS['ht_e2e_state']['context']['is_robots'] );
	}
}

if ( ! function_exists( 'is_trackback' ) ) {
	function is_trackback() {
		return ! empty( $GLOBALS['ht_e2e_state']['context']['is_trackback'] );
	}
}

return array(
	/* =====================================================================
	 * Tier 1 — Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F02-T1-01',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Script/CSS toggles disable jQuery Migrate, front-page block/classic CSS, Emoji, and visitor Dashicons',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false, 'is_front_page' => true ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'speed'      => 1,
							'speed-off1' => 1,
							'speed-off2' => 1,
							'speed-off3' => 1,
							'speed-off4' => 1,
							'speed-dash1'=> 1,
						),
					),
				)
			);

			// 1. speed-off1 removes jquery-migrate from jquery dependencies on frontend.
			wp_scripts()->add( 'jquery', '/wp-includes/js/jquery/jquery.min.js', array( 'jquery-core', 'jquery-migrate' ) );
			do_action( 'wp_default_scripts', wp_scripts() );
			assert_not_contains( 'jquery-migrate', wp_scripts()->registered['jquery']->deps );

			// 2. speed-off2, speed-off3, speed-dash1 dequeue styles on front page for visitor.
			wp_enqueue_style( 'wp-block-library', '/block.css' );
			wp_enqueue_style( 'wp-block-library-theme', '/block-theme.css' );
			wp_enqueue_style( 'wc-blocks-style', '/wc-blocks.css' );
			wp_enqueue_style( 'classic-theme-styles', '/classic.css' );
			wp_enqueue_style( 'dashicons', '/dashicons.css' );
			do_action( 'wp_enqueue_scripts' );

			assert_false( wp_style_is( 'wp-block-library', 'enqueued' ) );
			assert_false( wp_style_is( 'wp-block-library-theme', 'enqueued' ) );
			assert_false( wp_style_is( 'wc-blocks-style', 'enqueued' ) );
			assert_false( wp_style_is( 'classic-theme-styles', 'enqueued' ) );
			assert_false( wp_style_is( 'dashicons', 'enqueued' ) );

			// 3. Not front page + logged-in user preserves block/classic CSS and dashicons.
			$GLOBALS['ht_e2e_state']['context']['is_front_page'] = false;
			wp_set_current_user( 1 );
			wp_enqueue_style( 'wp-block-library', '/block.css' );
			wp_enqueue_style( 'classic-theme-styles', '/classic.css' );
			wp_enqueue_style( 'dashicons', '/dashicons.css' );
			do_action( 'wp_enqueue_scripts' );
			assert_true( wp_style_is( 'wp-block-library', 'enqueued' ) );
			assert_true( wp_style_is( 'classic-theme-styles', 'enqueued' ) );
			assert_true( wp_style_is( 'dashicons', 'enqueued' ) );

			// 4. speed-off4 removes wpemoji from tiny_mce_plugins and emoji hooks.
			$mce = apply_filters( 'tiny_mce_plugins', array( 'lists', 'wpemoji', 'paste' ) );
			assert_not_contains( 'wpemoji', $mce );
			assert_contains( 'paste', $mce );
		},
	),
	array(
		'id'      => 'F02-T1-02',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Heartbeat modes (slow/frontend/minimal), revision limits, and AUTOSAVE_INTERVAL apply accurately',
		'fn'      => function () {
			// 1. Minimal Heartbeat on non-editor page deregisters heartbeat, sets 60s, sets revisions=5 & autosave=4m.
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'pagenow' => 'index.php',
					'options' => array(
						'horsetools_settings' => array(
							'speed'       => 1,
							'speed-hb1'   => 1,
							'speed-hb2'   => 'minimal',
							'speed-data1' => 1,
							'speed-data11'=> '5',
							'speed-data2' => 1,
							'speed-data21'=> '4',
						),
					),
				)
			);

			assert_contains( 'heartbeat', $GLOBALS['ht_e2e_state']['enqueued']['deregistered_scripts'] );
			$hb = apply_filters( 'heartbeat_settings', array( 'interval' => 15 ) );
			assert_same( 60, $hb['interval'] );
			assert_same( 5, apply_filters( 'wp_revisions_to_keep', -1, new WP_Post() ) );
			assert_true( defined( 'AUTOSAVE_INTERVAL' ) );
			assert_same( 4 * MINUTE_IN_SECONDS, AUTOSAVE_INTERVAL );

			// 2. Minimal Heartbeat on post.php keeps heartbeat; frontend mode deregisters on !is_admin().
			$r_post = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'pagenow' => 'post.php',
					'options' => array(
						'horsetools_settings' => array(
							'speed'     => 1,
							'speed-hb1' => 1,
							'speed-hb2' => 'minimal',
						),
					),
				),
				'return $GLOBALS["ht_e2e_state"]["enqueued"]["deregistered_scripts"];'
			);
			assert_not_contains( 'heartbeat', $r_post['result'], 'minimal mode keeps heartbeat on post.php' );

			$r_front = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'speed'     => 1,
							'speed-hb1' => 1,
							'speed-hb2' => 'frontend',
						),
					),
				),
				'return $GLOBALS["ht_e2e_state"]["enqueued"]["deregistered_scripts"];'
			);
			assert_contains( 'heartbeat', $r_front['result'], 'frontend mode deregisters heartbeat for visitors' );
		},
	),
	array(
		'id'      => 'F02-T1-03',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Preconnect, Preload resource hints, Instant-page module, Smooth-scroll footer, and decoding="async" work end-to-end',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'speed'              => 1,
							'speed-pre1'         => 1,
							'speed-pre-hosts'    => "fonts.googleapis.com\nhttps://cdn.example.net/assets/app.js\nfonts.googleapis.com",
							'speed-preload1'     => 1,
							'speed-preload-urls' => "https://example.test/font.woff2\nhttps://example.test/style.css\nhttps://example.test/app.js\nhttps://example.test/hero.webp",
							'speed-link1'        => 1,
							'speed-link2'        => 1,
							'speed-lazy1'        => 1,
						),
					),
				)
			);

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();

			assert_same( 1, substr_count( $head, 'rel="preconnect" href="https://fonts.googleapis.com"' ), 'Duplicate preconnect host deduplicated' );
			assert_contains( 'rel="preconnect" href="https://cdn.example.net" crossorigin', $head );
			assert_contains( 'rel="dns-prefetch" href="https://cdn.example.net"', $head );

			assert_contains( '<link rel="preload" href="https://example.test/font.woff2" as="font" type="font/woff2" crossorigin>', $head );
			assert_contains( '<link rel="preload" href="https://example.test/style.css" as="style">', $head );
			assert_contains( '<link rel="preload" href="https://example.test/app.js" as="script">', $head );
			assert_contains( '<link rel="preload" href="https://example.test/hero.webp" as="image">', $head );

			do_action( 'wp_enqueue_scripts' );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['instantpage'] ) );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['smooth-scroll'] ) );
			assert_true( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['smooth-scroll']['in_footer'] );

			$instant_tag = apply_filters( 'script_loader_tag', '<script src="https://example.test/instantpage.js"></script>', 'instantpage' );
			assert_contains( "type='module'", $instant_tag );

			$img_in = '<p><img src="https://example.test/a.jpg" alt="Hero"></p>';
			assert_contains( '<img decoding="async" src=', apply_filters( 'the_content', $img_in ) );
			assert_contains( '<img decoding="async" src=', apply_filters( 'post_thumbnail_html', $img_in ) );
			assert_contains( '<img decoding="async" src=', apply_filters( 'widget_text', $img_in ) );
		},
	),
	array(
		'id'      => 'F02-T1-04',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Defer JS defers normal scripts while skipping jQuery, exclusions, inline companions, and transitive dependencies',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'speed'               => 1,
							'speed-defer1'        => 1,
							'speed-defer-exclude' => 'hero-slider',
						),
					),
				)
			);

			wp_enqueue_script( 'jquery', '/jquery.min.js' );
			wp_enqueue_script( 'hero-slider', '/hero-slider.js' );
			wp_enqueue_script( 'normal-app', '/normal-app.js' );
			wp_enqueue_script( 'trans-dep', '/trans-dep.js' );
			wp_enqueue_script( 'mid-dep', '/mid-dep.js', array( 'trans-dep' ) );
			wp_enqueue_script( 'inline-consumer', '/inline-consumer.js', array( 'mid-dep' ) );
			wp_add_inline_script( 'inline-consumer', 'window.initConsumer();', 'after' );

			$tag_normal = apply_filters( 'script_loader_tag', '<script src="https://example.test/normal-app.js"></script>', 'normal-app' );
			$tag_jquery = apply_filters( 'script_loader_tag', '<script src="https://example.test/jquery.min.js"></script>', 'jquery' );
			$tag_slider = apply_filters( 'script_loader_tag', '<script src="https://example.test/hero-slider.js"></script>', 'hero-slider' );
			$tag_inline = apply_filters( 'script_loader_tag', '<script src="https://example.test/inline-consumer.js"></script>', 'inline-consumer' );
			$tag_mid    = apply_filters( 'script_loader_tag', '<script src="https://example.test/mid-dep.js"></script>', 'mid-dep' );
			$tag_trans  = apply_filters( 'script_loader_tag', '<script src="https://example.test/trans-dep.js"></script>', 'trans-dep' );

			assert_contains( '<script defer src=', $tag_normal );
			assert_not_contains( ' defer', $tag_jquery, 'jQuery must never be deferred' );
			assert_not_contains( ' defer', $tag_slider, 'Excluded handle skipped' );
			assert_not_contains( ' defer', $tag_inline, 'Script with inline after companion skipped' );
			assert_not_contains( ' defer', $tag_mid, 'Direct dependency of skipped script not deferred' );
			assert_not_contains( ' defer', $tag_trans, 'Transitive dependency of skipped script not deferred' );
		},
	),
	array(
		'id'      => 'F02-T1-05',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Delay JS (listed & all modes) and HTML/JS/CSS minifier transform output safely and clean output buffers',
		'fn'      => function () {
			// 1. Listed mode + HTML minify.
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'speed'              => 1,
							'speed-delay1'       => 1,
							'speed-delay-mode'   => 'listed',
							'speed-delay-timeout'=> '5',
							'speed-zip1'         => 1,
							'speed-zip11'        => 1,
							'speed-zip12'        => 1,
							'speed-zip13'        => 1,
						),
					),
				)
			);

			$html = '<!doctype html><html><head><!-- top comment -->'
				. '<style>body { color: #000; /* css comment */ }</style>'
				. '</head><body>'
				. '<pre>  keep   pre  </pre><br />'
				. '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
				. '<script>fbq("init", "123");</script>'
				. '<script src="https://example.test/theme.js"></script>'
				. '<script>var x = 1;' . "\n" . '/* js comment */ var y = 2;</script>'
				. '</body></html>';

			$delayed = horsetools_delay_transform( $html );
			assert_contains( 'type="ht/delayed" data-ht-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $delayed );
			assert_contains( '<script type="ht/delayed">fbq("init", "123");</script>', $delayed );
			assert_contains( '<script src="https://example.test/theme.js"></script>', $delayed );
			assert_contains( '<script data-ht-delay-loader>', $delayed );
			assert_contains( 'setTimeout(load,5000)', $delayed );

			$minified = horsetools_minify_html_output( $delayed );
			assert_not_contains( 'top comment', $minified );
			assert_not_contains( 'css comment', $minified );
			assert_not_contains( 'js comment', $minified );
			assert_contains( 'body{color:#000}', $minified );
			assert_contains( '<pre>  keep   pre  </pre>', $minified );
			assert_contains( '<br>', $minified );
			assert_not_contains( '<br />', $minified );

			// 2. All mode preserves jquery.min.js and user exclusions while delaying theme.js.
			$GLOBALS['horsetools_options']['speed-delay-mode']    = 'all';
			$GLOBALS['horsetools_options']['speed-delay-exclude'] = 'cookie-consent';
			$all_in = '<html><body>'
				. '<script src="https://example.test/wp-includes/js/jquery/jquery.min.js"></script>'
				. '<script src="https://example.test/cookie-consent.js"></script>'
				. '<script src="https://example.test/theme.js"></script>'
				. '</body></html>';
			$all_out = horsetools_delay_transform( $all_in );
			assert_contains( '<script src="https://example.test/wp-includes/js/jquery/jquery.min.js"></script>', $all_out );
			assert_contains( '<script src="https://example.test/cookie-consent.js"></script>', $all_out );
			assert_contains( 'type="ht/delayed" data-ht-src="https://example.test/theme.js"', $all_out );

			// 3. Verify template_redirect opens OB and cleanly tear down before returning.
			$base_ob = ob_get_level();
			try {
				do_action( 'template_redirect' );
				assert_true( ob_get_level() > $base_ob, 'template_redirect opens speed output buffers' );
			} finally {
				while ( ob_get_level() > $base_ob ) {
					ob_end_clean();
				}
			}
		},
	),
	array(
		'id'      => 'F02-T1-06',
		'tier'    => 1,
		'feature' => 'F02',
		'name'    => 'Async CSS rewrites stylesheets with Critical CSS and Homepage Script Scanner parses external/inline scripts',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'speed'               => 1,
							'speed-acss1'         => 1,
							'speed-acss-critical' => 'body{margin:0}',
							'speed-acss-exclude'  => 'main-theme',
						),
					),
				)
			);

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( '<style id="ht-critical-css">body{margin:0}</style>', $head );

			$app_css = apply_filters(
				'style_loader_tag',
				'<link rel="stylesheet" id="app-css" href="https://example.test/app.css" media="screen" />',
				'app',
				'https://example.test/app.css',
				'screen'
			);
			assert_contains( "media='print'", $app_css );
			assert_contains( 'onload="this.media=\'screen\'"', $app_css );
			assert_contains( '<noscript><link rel="stylesheet" id="app-css"', $app_css );

			$excluded = apply_filters( 'style_loader_tag', '<link rel="stylesheet" href="theme.css" media="all" />', 'main-theme', 'theme.css', 'all' );
			assert_not_contains( "media='print'", $excluded );

			$dash = apply_filters( 'style_loader_tag', '<link rel="stylesheet" href="dash.css" media="all" />', 'dashicons', 'dash.css', 'all' );
			assert_not_contains( "media='print'", $dash );

			// Homepage script scanner AJAX (admin).
			wp_set_current_user( 1 );
			ht_e2e_mock_http(
				'https://example.test/',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><head>'
						. '<script type="application/ld+json">{"@type":"WebSite"}</script>'
						. '<script type="ht/delayed" data-ht-src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>'
						. '</head><body>'
						. '<script>gtag("js", new Date());</script>'
						. '<script data-ht-delay-loader>loader()</script>'
						. '</body></html>',
				)
			);

			$resp = ht_e2e_call_ajax(
				'horsetools_speed_scanjs',
				array( 'nonce' => wp_create_nonce( 'horsetools_speed_scanjs' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_same( 2, $resp['data']['total'], 'Skips JSON-LD and data-ht-delay-loader' );
			assert_same( 'external', $resp['data']['scripts'][0]['type'] );
			assert_true( $resp['data']['scripts'][0]['delayed'] );
			assert_same( 'www.googletagmanager.com', $resp['data']['scripts'][0]['keyword'] );
			assert_same( 'inline', $resp['data']['scripts'][1]['type'] );
			assert_same( 'gtag(', $resp['data']['scripts'][1]['keyword'] );
		},
	),

	/* =====================================================================
	 * Tier 2 — Boundary, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F02-T2-01',
		'tier'    => 2,
		'feature' => 'F02',
		'name'    => 'Delay JS never breaks JSON-LD, ES modules, speculationrules, data-ht-no-delay, document.write, empty scripts, or CSP nonce',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'speed'            => 1,
							'speed-delay1'     => 1,
							'speed-delay-mode' => 'all',
						),
					),
				)
			);

			// 1. Page with only protected scripts returns byte-for-byte unchanged HTML (no loader injected).
			$safe_only = '<html><body>'
				. '<script type="application/ld+json">{"@context":"https://schema.org"}</script>'
				. '<script type="module" src="/esm.js"></script>'
				. '<script type="speculationrules">{"prerender":[]}</script>'
				. '<script data-ht-no-delay src="/critical.js"></script>'
				. '<script>document.write("ok");</script>'
				. '<script>   </script>'
				. '</body></html>';
			assert_same( $safe_only, horsetools_delay_transform( $safe_only ), 'Protected scripts only -> unchanged HTML' );

			// 2. When a delayable script is present alongside CSP nonce, loader inherits the nonce.
			$with_csp = '<html><body>'
				. '<script nonce="cspNonceXYZ" data-ht-no-delay>window.ok=1;</script>'
				. '<script src="https://example.test/analytics.js"></script>'
				. '</body></html>';
			$out = horsetools_delay_transform( $with_csp );
			assert_contains( '<script data-ht-delay-loader nonce="cspNonceXYZ">', $out );
			assert_contains( 'data-ht-src="https://example.test/analytics.js"', $out );
		},
	),
	array(
		'id'      => 'F02-T2-02',
		'tier'    => 2,
		'feature' => 'F02',
		'name'    => 'Logged-in, admin, AJAX, and feed contexts bypass Delay JS, Minify HTML, Async CSS, Defer JS, and lazy decoding',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 1, // logged-in admin
					'options'         => array(
						'horsetools_settings' => array(
							'speed'        => 1,
							'speed-delay1' => 1,
							'speed-zip1'   => 1,
							'speed-acss1'  => 1,
							'speed-acss-critical' => 'body{margin:0}',
							'speed-defer1' => 1,
							'speed-lazy1'  => 1,
						),
					),
				)
			);

			$base_ob = ob_get_level();
			do_action( 'template_redirect' );
			assert_same( $base_ob, ob_get_level(), 'Logged-in user must not open delay/minify output buffers' );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_not_contains( 'ht-critical-css', $head, 'Logged-in user skips critical CSS' );

			$css = '<link rel="stylesheet" href="app.css" media="all" />';
			assert_same( $css, apply_filters( 'style_loader_tag', $css, 'app', 'app.css', 'all' ) );

			// Admin context bypasses defer and lazy decoding.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
			$js_tag = '<script src="app.js"></script>';
			assert_same( $js_tag, apply_filters( 'script_loader_tag', $js_tag, 'app' ) );
			$img = '<img src="a.jpg">';
			assert_same( $img, apply_filters( 'the_content', $img ) );

			// Feed context bypasses lazy decoding and output buffers even when logged out.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$GLOBALS['ht_e2e_state']['context']['is_feed']  = true;
			wp_set_current_user( 0 );
			assert_same( $img, apply_filters( 'the_content', $img ) );
			do_action( 'template_redirect' );
			assert_same( $base_ob, ob_get_level(), 'Feed request must not open speed output buffers' );
		},
	),
	array(
		'id'      => 'F02-T2-03',
		'tier'    => 2,
		'feature' => 'F02',
		'name'    => 'Malformed HTML, HTTP_HOST poisoning, XML/JSON responses, </style> breakout, and invalid preload URLs are handled safely',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'server'          => array( 'HTTP_HOST' => 'fonts.googleapis.com' ),
					'options'         => array(
						'horsetools_settings' => array(
							'speed'              => 1,
							'speed-lazy1'        => 1,
							'speed-zip1'         => 1,
							'speed-zip14'        => 1,
							'speed-acss1'        => 1,
							'speed-acss-critical'=> 'body{}</style><script>alert(1)</script>',
							'speed-preload1'     => 1,
							'speed-preload-urls' => "https://example.test/bad.exe\njavascript:alert(1)\nhttps://example.test/noext",
						),
					),
				)
			);

			// 1. img with ">" inside alt attribute + img with existing decoding="sync".
			$img_gt   = '<img src="a.jpg" alt="1 > 0">';
			$img_sync = '<img src="b.jpg" decoding="sync">';
			$out_gt   = apply_filters( 'the_content', $img_gt );
			assert_contains( 'decoding="async"', $out_gt );
			assert_contains( 'alt="1 > 0"', $out_gt );
			assert_same( $img_sync, apply_filters( 'the_content', $img_sync ), 'Existing decoding attribute not duplicated' );

			// 2. speed-zip14 uses home_url() host (example.test), NEVER forged HTTP_HOST (fonts.googleapis.com).
			$host_html = '<!doctype html><html><body>'
				. '<link href="https://fonts.googleapis.com/css2" rel="stylesheet">'
				. '<a href="https://example.test/about">About</a>'
				. '</body></html>';
			$min_host = horsetools_minify_html_output( $host_html );
			assert_contains( 'https://fonts.googleapis.com/css2', $min_host, 'Forged HTTP_HOST must not rewrite third-party URLs' );
			assert_contains( 'href="/about"', $min_host, 'Configured home_url host rewritten to relative path' );

			// 3. XML and JSON payloads untouched by minifier.
			$xml = "<?xml version=\"1.0\"?>\n<urlset>  <url/>  </urlset>";
			assert_same( $xml, horsetools_minify_html_output( $xml ) );
			$json = '{"a":  "keep   spaces"}';
			assert_same( $json, horsetools_minify_html_output( $json ) );

			// 4. Critical CSS neutralizes </style and <script; preload skips unknown extensions and javascript:.
			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_not_contains( '</style><script>', $head );
			assert_contains( '<\/style>', $head );
			assert_not_contains( 'bad.exe', $head );
			assert_not_contains( 'javascript:', $head );
			assert_not_contains( 'noext', $head );
		},
	),
	array(
		'id'      => 'F02-T2-04',
		'tier'    => 2,
		'feature' => 'F02',
		'name'    => 'wp_ajax_horsetools_speed_scanjs enforces 403 JSON on cap failure before nonce, bad nonce, and reports HTTP failures',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'speed' => 1 ),
					),
				)
			);

			// 1. Subscriber WITH bad nonce -> capability checked BEFORE nonce -> 403 JSON error.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_speed', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$resp_sub = ht_e2e_call_ajax( 'horsetools_speed_scanjs', array( 'nonce' => 'bad-nonce' ) );
			assert_json_status( $resp_sub, false, 403 );
			assert_same( 'Not allowed.', $resp_sub['data']['msg'] );

			// 2. Admin WITH bad nonce -> 403 JSON error (never raw wp_die), distinct from cap denial.
			wp_set_current_user( 1 );
			$resp_bad_nonce = ht_e2e_call_ajax( 'horsetools_speed_scanjs', array( 'nonce' => 'wrong' ) );
			assert_json_status( $resp_bad_nonce, false, 403 );
			assert_same( 'Invalid security token.', $resp_bad_nonce['data']['msg'] );
			assert_not_same( $resp_bad_nonce['data'], $resp_sub['data'], 'Capability check must precede nonce check' );

			// 3. HTTP 500 from homepage -> JSON error with diagnostic msg.
			ht_e2e_mock_http(
				'https://example.test/',
				array(
					'response' => array( 'code' => 500 ),
					'body'     => 'Server Error',
				)
			);
			$resp_500 = ht_e2e_call_ajax(
				'horsetools_speed_scanjs',
				array( 'nonce' => wp_create_nonce( 'horsetools_speed_scanjs' ) )
			);
			assert_json_status( $resp_500, false );
			assert_contains( 'HTTP 500', $resp_500['data']['msg'] );
		},
	),
	array(
		'id'      => 'F02-T2-05',
		'tier'    => 2,
		'feature' => 'F02',
		'name'    => 'Defer JS handles circular dependencies without infinite loop and Delay JS clamps out-of-range timeout',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_settings' => array(
							'speed'               => 1,
							'speed-defer1'        => 1,
							'speed-delay1'        => 1,
							'speed-delay-mode'    => 'all',
							'speed-delay-timeout' => '180',
						),
					),
				)
			);

			// Circular dependency: cyc-a -> cyc-b -> cyc-a with inline script on cyc-a.
			wp_enqueue_script( 'cyc-a', '/cyc-a.js', array( 'cyc-b' ) );
			wp_enqueue_script( 'cyc-b', '/cyc-b.js', array( 'cyc-a' ) );
			wp_add_inline_script( 'cyc-a', 'window.cyc=1;', 'before' );

			$blocked = horsetools_defer_blocked_handles();
			assert_true( isset( $blocked['cyc-b'] ) && isset( $blocked['cyc-a'] ), 'Circular dependency resolved cleanly' );
			$tag_b = apply_filters( 'script_loader_tag', '<script src="/cyc-b.js"></script>', 'cyc-b' );
			assert_not_contains( ' defer', $tag_b );

			// Timeout clamped to max 60s (60000ms), and negative clamped to 0 (no setTimeout).
			$out_max = horsetools_delay_transform( '<html><body><script src="/a.js"></script></body></html>' );
			assert_contains( 'setTimeout(load,60000)', $out_max );

			$GLOBALS['horsetools_options']['speed-delay-timeout'] = '-10';
			$out_min = horsetools_delay_transform( '<html><body><script src="/a.js"></script></body></html>' );
			assert_not_contains( 'setTimeout(load', $out_min );
		},
	),
);
