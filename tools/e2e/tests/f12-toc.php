<?php
/**
 * Horse Tools E2E — Feature F12: Table of Contents (inc/toc.php, main/toc.php, seo-toc.php, link/toc/horsetoc.js).
 * PHP 7.3.4+ compatible.
 */

if ( ! function_exists( 'ht_e2e_f12_boot' ) ) {
	function ht_e2e_f12_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
		$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
		$GLOBALS['horsetools_toc_options']    = get_option( 'horsetools_toc_settings', array() );
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

if ( ! function_exists( 'ht_e2e_f12_run_node' ) ) {
	/**
	 * Execute a temporary ESM test script in an isolated Node subprocess against js-runner.mjs.
	 *
	 * @param string $js_body ESM script body (receives createSandbox & pathToFileURL).
	 * @return array Decoded JSON output from stdout.
	 */
	function ht_e2e_f12_run_node( $js_body ) {
		$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$script  = $sandbox . '/ht-f12-node-' . str_replace( '.', '', uniqid( '', true ) ) . '.mjs';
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
				fail_test( 'Failed to spawn Node process for horsetoc.js verification' );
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
		'id'      => 'F12-T1-01',
		'tier'    => 1,
		'feature' => 'F12',
		'name'    => 'Auto TOC insertion in singular the_content and asset enqueueing (htoc-css / htoc-js)',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
						'is_feed'       => false,
						'is_page'       => false,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'     => 1,
							'posttype' => array( 'post' ),
							'tit-c1'   => 'Contents',
							'tit_h2'   => 1,
							'tit_h3'   => 1,
						),
					),
				)
			);

			$pid = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'TOC Post',
					'post_content' => '<h2>Intro</h2><p>Body</p>',
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			do_action( 'wp_enqueue_scripts' );
			assert_true( wp_style_is( 'htoc-css', 'enqueued' ), 'htoc-css must be enqueued' );
			assert_true( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['htoc-js'] ), 'htoc-js must be enqueued' );

			$rendered = apply_filters( 'the_content', '<h2>Intro</h2><p>Body</p>' );
			assert_contains( '<div class="ht-toc-placeholder"', $rendered );
			assert_contains( 'data-h="h2, h3"', $rendered );
			assert_contains( 'data-on="on"', $rendered );
			assert_contains( 'Contents', $rendered );
			assert_contains( '<div id="ht-toc"><h2>Intro</h2><p>Body</p></div>', $rendered );
		},
	),
	array(
		'id'      => 'F12-T1-02',
		'tier'    => 1,
		'feature' => 'F12',
		'name'    => '[horsetoc] manual shortcode mode and custom Nth-heading insertion (tag/tag1/tag2)',
		'fn'      => function () {
			// Part A: Manual shortcode mode.
			ht_e2e_f12_boot(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'      => 1,
							'posttype'  => array( 'post' ),
							'shortcode' => 1,
						),
					),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Manual TOC' ) );
			$GLOBALS['post'] = get_post( $pid );

			$auto_out = apply_filters( 'the_content', '<h2>First</h2><p>Text</p>' );
			assert_not_contains( 'ht-toc-placeholder', $auto_out, 'Manual shortcode mode must not prepend TOC automatically' );
			assert_contains( '<div id="ht-toc"><h2>First</h2><p>Text</p></div>', $auto_out );

			$sc_out = do_shortcode( '[horsetoc]' );
			assert_contains( '<div class="ht-toc-placeholder"', $sc_out, '[horsetoc] renders TOC in shortcode mode' );

			// Part B: Custom insertion before 2nd <h2>.
			$GLOBALS['horsetools_toc_options'] = array(
				'toc1'     => 1,
				'posttype' => array( 'post' ),
				'tag'      => 1,
				'tag1'     => 'h2',
				'tag2'     => 2,
			);
			$html_in = '<h2>One</h2><p>A</p><h2>Two</h2><p>B</p><h2>Three</h2>';
			$nth_out = apply_filters( 'the_content', $html_in );
			$pos_toc = strpos( $nth_out, '<div class="ht-toc-placeholder"' );
			$pos_h1  = strpos( $nth_out, '<h2>One</h2>' );
			$pos_h2  = strpos( $nth_out, '<h2>Two</h2>' );
			$pos_h3  = strpos( $nth_out, '<h2>Three</h2>' );
			assert_true( false !== $pos_toc && $pos_h1 < $pos_toc && $pos_toc < $pos_h2 && $pos_h2 < $pos_h3, 'TOC inserted immediately before 2nd h2' );
		},
	),
	array(
		'id'      => 'F12-T1-03',
		'tier'    => 1,
		'feature' => 'F12',
		'name'    => 'Default heading tags (h2..h6), visibility toggles (tit-c3..6), and built-in Icon1..Icon6 selection',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true, 'in_the_loop' => true, 'is_main_query' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'     => 1,
							'posttype' => array( 'post' ),
						),
					),
				)
			);

			$default_html = horsetools_toc_fun();
			assert_contains( 'data-h="h2, h3, h4, h5, h6"', $default_html );
			assert_contains( 'data-on="on"', $default_html );
			assert_contains( 'Table of Contents', $default_html );
			assert_contains( '<svg', $default_html );

			// Enable all visibility toggles and Icon3.
			$GLOBALS['horsetools_toc_options'] = array(
				'toc1'     => 1,
				'posttype' => array( 'post' ),
				'tit-c3'   => 1,
				'tit-c4'   => 1,
				'tit-c5'   => 1,
				'tit-c6'   => 1,
				'main-ico' => 'Icon3',
			);
			$custom_html = horsetools_toc_fun();
			assert_contains( 'ht-toc-main-open', $custom_html );
			assert_not_contains( 'data-on="on"', $custom_html, 'tit-c4 disables numbered prefix' );
			assert_contains( 'id="ht-toc-list" style="display:none"', $custom_html, 'tit-c5 hides list by default' );
			assert_contains( 'data-ico="off"', $custom_html, 'tit-c6 hides minimized icon' );
			assert_contains( 'bi-list-ol', $custom_html, 'Icon3 renders list-ol SVG' );

			foreach ( array( 'Icon1', 'Icon2', 'Icon3', 'Icon4', 'Icon5', 'Icon6' ) as $ico ) {
				$GLOBALS['horsetools_toc_options']['main-ico'] = $ico;
				assert_contains( '<svg', horsetools_toc_fun(), "{$ico} renders SVG" );
			}
		},
	),
	array(
		'id'      => 'F12-T1-04',
		'tier'    => 1,
		'feature' => 'F12',
		'name'    => 'Custom colors and geometry CSS variables render via wp_footer',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'       => 1,
							'posttype'   => array( 'post' ),
							'main-color' => 1,
							'main-c1'    => '#ffffff',
							'main-c2'    => 'rgba(0,0,0,0.2)',
							'main-c7'    => '#ff0000',
							'main-c8'    => '#112233',
							'main-si1'   => '18',
							'main-r1'    => '12',
							'main-r2'    => '8',
							'main-her1'  => 'Left',
							'main-her2'  => '40',
							'main-her3'  => '70',
						),
					),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Color TOC' ) );
			$GLOBALS['post'] = get_post( $pid );

			ob_start();
			do_action( 'wp_footer' );
			$footer_css = ob_get_clean();

			assert_contains( '<style>', $footer_css );
			assert_contains( '--tocbgr:#ffffff;', $footer_css );
			assert_contains( '--tocbor:rgba(0,0,0,0.2);', $footer_css );
			assert_contains( '--toclight:#ff0000;', $footer_css );
			assert_contains( '--tocico:#112233;', $footer_css );
			assert_contains( '--tocsize:18px;', $footer_css );
			assert_contains( '--tocradius:12px;', $footer_css );
			assert_contains( '--tocnutradius:8px;', $footer_css );
			assert_contains( '.ht-toc-close {top: 40%;}', $footer_css );
			assert_contains( '.ht-toc-close {right: -70px;left: unset}', $footer_css );
		},
	),
	array(
		'id'      => 'F12-T1-05',
		'tier'    => 1,
		'feature' => 'F12',
		'name'    => 'Metabox save disables TOC per post and horsetoc.js generates Vietnamese slugs and ItemList JSON-LD',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array(
						'is_admin'      => true,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1, 'posttype' => array( 'post' ) ),
					),
				)
			);

			do_action( 'add_meta_boxes', 'post', null );
			assert_array_has_key( 'toc_metabox', $GLOBALS['ht_e2e_state']['menus']['meta_boxes'] );

			$editor_id = wp_insert_user( array( 'user_login' => 'ed_f12', 'role' => 'editor' ) );
			wp_set_current_user( $editor_id );
			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Per-post TOC' ) );
			$post = get_post( $pid );
			$GLOBALS['post'] = $post;

			// Render metabox HTML.
			ob_start();
			horsetools_render_toc_metabox( $post );
			$mb_html = ob_get_clean();
			assert_contains( 'horsetools_toc_metabox_nonce', $mb_html );

			// Save toc_status = disabled via save_post.
			$_POST['horsetools_toc_metabox_nonce'] = wp_create_nonce( 'horsetools_save_toc_metabox' );
			$_POST['toc_status'] = 'disabled';
			do_action( 'save_post', $pid, $post, true );
			assert_same( 'disabled', get_post_meta( $pid, 'toc_status', true ) );

			$suppressed = apply_filters( 'the_content', '<h2>Should Hide</h2>' );
			assert_same( '<h2>Should Hide</h2>', $suppressed, 'Disabled toc_status suppresses TOC' );

			// Verify link/toc/horsetoc.js in Node dom-shim.mjs.
			$res = ht_e2e_f12_run_node(
				"const sb = createSandbox({\n"
				. "  url: 'https://example.test/vn-post/',\n"
				. "  html: '<div class=\"ht-toc-placeholder\" data-h=\"h2, h3\" data-on=\"on\" data-ico=\"on\">' +\n"
				. "    '<div class=\"ht-toc-main\"><div class=\"ht-toc-tit-hi\"></div><span class=\"ht-toc-close\"></span><ol id=\"ht-toc-list\"></ol></div>' +\n"
				. "    '</div>' +\n"
				. "    '<div id=\"ht-toc\"><h2>Đường đến thành công</h2><h2>Bước 2</h2><h2>Bước 2</h2><h3>日本語</h3></div>'\n"
				. "});\n"
				. "try {\n"
				. "  sb.loadScript('link/toc/horsetoc.js');\n"
				. "  sb.fireDomReady();\n"
				. "  const headings = [...sb.env.document.querySelectorAll('#ht-toc h2, #ht-toc h3')].map(h => h.id);\n"
				. "  const hrefs = [...sb.env.document.querySelectorAll('#ht-toc-list a')].map(a => a.getAttribute('href'));\n"
				. "  const ldEl = sb.env.document.head.querySelector('script[type=\"application/ld+json\"]');\n"
				. "  const ld = ldEl ? JSON.parse(ldEl.textContent) : null;\n"
				. "  console.log(JSON.stringify({ headings, hrefs, ld }));\n"
				. "} finally {\n"
				. "  sb.cleanup();\n"
				. "}"
			);

			assert_same( array( 'duong-den-thanh-cong', 'buoc-2', 'buoc-2-1', 'toc-3' ), $res['headings'] );
			assert_same( array( '#duong-den-thanh-cong', '#buoc-2', '#buoc-2-1', '#toc-3' ), $res['hrefs'] );
			assert_same( 'ItemList', $res['ld']['@type'] );
			assert_count( 4, $res['ld']['itemListElement'] );
			assert_same( 1, $res['ld']['itemListElement'][0]['position'] );
			assert_same( 'https://example.test/vn-post/#duong-den-thanh-cong', $res['ld']['itemListElement'][0]['item'] );
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling Tests
	 * ===================================================================== */
	array(
		'id'      => 'F12-T2-01',
		'tier'    => 2,
		'feature' => 'F12',
		'name'    => 'Custom SVG sanitization (horsetools_toc_clean_svg and main-icosvg settings save roundtrip)',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1 ),
					),
				)
			);

			$dirty_svg = '<svg viewBox="0 0 24 24" onload="alert(1)"><script>alert(2)</script>'
				. '<path d="M0 0" onmouseover="alert(3)"/>'
				. '<a href="javascript:alert(4)"><rect width="10" height="10"/></a>'
				. '<foreignObject><iframe src="https://evil.test"></iframe></foreignObject></svg>';

			$cleaned = horsetools_toc_clean_svg( $dirty_svg );
			assert_contains( '<svg', $cleaned );
			assert_contains( '<path', $cleaned );
			assert_not_contains( '<script', $cleaned );
			assert_not_contains( 'onload', $cleaned );
			assert_not_contains( 'onmouseover', $cleaned );
			assert_not_contains( 'javascript:', $cleaned );
			assert_not_contains( '<foreignObject', $cleaned );
			assert_not_contains( '<iframe', $cleaned );
			assert_same( '', horsetools_toc_clean_svg( '<div>not svg</div>' ), 'Non-SVG markup rejected' );

			if ( PHP_VERSION_ID >= 80100 ) {
				$san = horsetools_sanitize_svg( $dirty_svg );
				assert_not_contains( '<script', $san );
				assert_not_contains( 'onload', $san );
			}

			// Contract: main-icosvg saved through horsetools_sanitize_toc() must preserve safe SVG markup,
			// not strip it via default sanitize_text_field().
			$safe_svg = '<svg viewBox="0 0 24 24"><path d="M2 4h20v2H2z"/></svg>';
			$saved    = horsetools_sanitize_toc( array( 'toc1' => 1, 'main-icosvg' => $safe_svg ) );
			assert_contains( '<svg', isset( $saved['main-icosvg'] ) ? $saved['main-icosvg'] : '', 'main-icosvg must survive horsetools_sanitize_toc() save roundtrip' );
			assert_contains( '<path', $saved['main-icosvg'] );
		},
	),
	array(
		'id'      => 'F12-T2-02',
		'tier'    => 2,
		'feature' => 'F12',
		'name'    => 'the_content context guards (archive, feed, non-main, out-of-loop) and empty toc-page-hi page guard',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
						'is_feed'       => false,
						'is_page'       => false,
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'        => 1,
							'posttype'    => array( 'post', 'page' ),
							'toc-page-hi' => '',
						),
					),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Guard Post' ) );
			$GLOBALS['post'] = get_post( $pid );
			$raw = '<h2>Heading</h2><p>Body</p>';

			foreach ( array( 'is_singular' => false, 'in_the_loop' => false, 'is_main_query' => false, 'is_feed' => true ) as $flag => $val ) {
				$prev = $GLOBALS['ht_e2e_state']['context'][ $flag ];
				$GLOBALS['ht_e2e_state']['context'][ $flag ] = $val;
				assert_same( $raw, apply_filters( 'the_content', $raw ), "TOC must not render when {$flag}=" . var_export( $val, true ) );
				$GLOBALS['ht_e2e_state']['context'][ $flag ] = $prev;
			}

			// Empty toc-page-hi must NOT hide TOC on Pages!
			$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Normal Page', 'post_name' => 'normal-page' ) );
			$GLOBALS['post'] = get_post( $page_id );
			$GLOBALS['ht_e2e_state']['context']['is_page'] = true;
			$page_out = apply_filters( 'the_content', $raw );
			assert_contains( 'ht-toc-placeholder', $page_out, 'Empty toc-page-hi must not pass array("") to is_page() and hide TOC on all pages' );

			// Non-empty toc-page-hi hides TOC when is_page() matches.
			$GLOBALS['horsetools_toc_options']['toc-page-hi'] = "normal-page\n";
			assert_same( $raw, apply_filters( 'the_content', $raw ), 'Configured excluded page suppresses TOC' );
		},
	),
	array(
		'id'      => 'F12-T2-03',
		'tier'    => 2,
		'feature' => 'F12',
		'name'    => 'CSS color and number injection neutralization and tag1 regex safety',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => true, 'is_singular' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1, 'posttype' => array( 'post' ) ),
					),
				)
			);

			$san = horsetools_sanitize_toc(
				array(
					'toc1'       => 1,
					'main-color' => 1,
					'main-c1'    => 'red; } body { background:url(javascript:alert(1))',
					'main-c8'    => 'blue;}</style><script>alert(1)</script>',
					'main-si1'   => '9999',
					'main-her2'  => '-50',
					'tag2'       => '99999',
				)
			);
			assert_same( 100, (int) $san['main-si1'], 'main-si1 clamped to max 100' );
			assert_same( 0, (int) $san['main-her2'], 'main-her2 clamped to min 0' );
			assert_same( 1000, (int) $san['tag2'], 'tag2 clamped to max 1000' );
			assert_same( '', $san['main-c1'], 'Invalid CSS injection in main-c1 cleared' );

			$GLOBALS['horsetools_toc_options'] = array(
				'toc1'       => 1,
				'posttype'   => array( 'post' ),
				'main-color' => 1,
				'main-c1'    => 'red; } body { background:url(javascript:alert(1))',
				'main-c8'    => 'blue;}</style><script>alert(1)</script>',
				'tag1'       => 'h2><script>alert(1)</script>',
			);
			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'CSS Guard' ) );
			$GLOBALS['post'] = get_post( $pid );

			ob_start();
			do_action( 'wp_footer' );
			$css = ob_get_clean();
			assert_not_contains( 'javascript:', $css );
			assert_not_contains( '<script', $css );
			assert_not_contains( '</style><script', $css );

			// tag1 sanitized via preg_replace('/[^a-z0-9]/i', '') without crashing.
			$body = '<h2>Heading</h2><p>Body</p>';
			assert_same( $body, horsetools_toc_after( '<div>TOC</div>', 1, $body ) );
		},
	),
	array(
		'id'      => 'F12-T2-04',
		'tier'    => 2,
		'feature' => 'F12',
		'name'    => 'Metabox save_post rejects missing nonce, forged nonce, and unauthorized subscriber',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array( 'toc1' => 1, 'posttype' => array( 'post' ) ),
					),
				)
			);

			$pid  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Locked Post' ) );
			$post = get_post( $pid );

			// 1. Missing nonce.
			$_POST = array( 'toc_status' => 'disabled' );
			horsetools_save_toc_metabox( $pid );
			assert_same( '', get_post_meta( $pid, 'toc_status', true ) );

			// 2. Forged nonce.
			$_POST = array(
				'horsetools_toc_metabox_nonce' => 'forged-nonce',
				'toc_status'                   => 'disabled',
			);
			horsetools_save_toc_metabox( $pid );
			assert_same( '', get_post_meta( $pid, 'toc_status', true ) );

			// 3. Subscriber with valid nonce (cannot edit_post).
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f12', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$_POST = array(
				'horsetools_toc_metabox_nonce' => wp_create_nonce( 'horsetools_save_toc_metabox' ),
				'toc_status'                   => 'disabled',
			);
			horsetools_save_toc_metabox( $pid );
			assert_same( '', get_post_meta( $pid, 'toc_status', true ) );
		},
	),
	array(
		'id'      => 'F12-T2-05',
		'tier'    => 2,
		'feature' => 'F12',
		'name'    => 'XSS title escaping and horsetoc.js zero-heading hiding & sequential ItemList positions',
		'fn'      => function () {
			ht_e2e_f12_boot(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1 ),
						'horsetools_toc_settings'    => array(
							'toc1'     => 1,
							'posttype' => array( 'post' ),
							'tit-c1'   => '<script>alert(1)</script>Mục lục',
						),
					),
				)
			);

			$toc_html = horsetools_toc_fun();
			assert_not_contains( '<script>alert(1)</script>', $toc_html, 'TOC title must escape script tags' );
			assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt;Mục lục', $toc_html );

			$res = ht_e2e_f12_run_node(
				"// 1. Zero headings hides .ht-toc-main\n"
				. "const sbEmpty = createSandbox({\n"
				. "  url: 'https://example.test/no-headings/',\n"
				. "  html: '<div class=\"ht-toc-placeholder\" data-h=\"h2, h3\" data-on=\"on\"><div class=\"ht-toc-main\"><div class=\"ht-toc-tit-hi\"></div><span class=\"ht-toc-close\"></span><ol id=\"ht-toc-list\"></ol></div></div><div id=\"ht-toc\"><p>Plain text</p></div>'\n"
				. "});\n"
				. "let emptyDisplay = '';\n"
				. "try {\n"
				. "  sbEmpty.loadScript('link/toc/horsetoc.js');\n"
				. "  sbEmpty.fireDomReady();\n"
				. "  emptyDisplay = sbEmpty.env.document.querySelector('.ht-toc-main').style.display;\n"
				. "} finally {\n"
				. "  sbEmpty.cleanup();\n"
				. "}\n"
				. "// 2. Skipped empty/TOC headings should still produce sequential ItemList positions (1, 2...)\n"
				. "const sbGap = createSandbox({\n"
				. "  url: 'https://example.test/skip-headings/',\n"
				. "  html: '<div class=\"ht-toc-placeholder\" data-h=\"h2\" data-on=\"on\"><div class=\"ht-toc-main\"><div class=\"ht-toc-tit-hi\"></div><span class=\"ht-toc-close\"></span><ol id=\"ht-toc-list\"></ol></div></div><div id=\"ht-toc\"><h2>   </h2><h2>Table of Contents</h2><h2>Real Heading</h2></div>'\n"
				. "});\n"
				. "let gapPositions = [];\n"
				. "let listCount = 0;\n"
				. "try {\n"
				. "  sbGap.loadScript('link/toc/horsetoc.js');\n"
				. "  sbGap.fireDomReady();\n"
				. "  listCount = sbGap.env.document.querySelectorAll('#ht-toc-list li').length;\n"
				. "  const ldEl = sbGap.env.document.head.querySelector('script[type=\"application/ld+json\"]');\n"
				. "  const ld = ldEl ? JSON.parse(ldEl.textContent) : { itemListElement: [] };\n"
				. "  gapPositions = ld.itemListElement.map(x => x.position);\n"
				. "} finally {\n"
				. "  sbGap.cleanup();\n"
				. "}\n"
				. "console.log(JSON.stringify({ emptyDisplay, listCount, gapPositions }));"
			);

			assert_same( 'none', $res['emptyDisplay'], 'Zero headings hides .ht-toc-main' );
			assert_same( 1, $res['listCount'], 'Only Real Heading rendered in #ht-toc-list' );
			assert_same( array( 1 ), $res['gapPositions'], 'ItemList position must be sequential starting at 1 without gaps from skipped headings' );
		},
	),
);
