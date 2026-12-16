<?php
/**
 * Horse Tools E2E — Feature F15: Appearance, Custom Login/Admin, Live Search & Custom Fonts.
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven Tier 1 & Tier 2 tests.
 */

if ( ! function_exists( 'ht_e2e_f15_boot' ) ) {
	function ht_e2e_f15_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$map = array(
			'horsetools_settings'         => 'horsetools_options',
			'horsetools_extend_settings'  => 'horsetools_extend_options',
			'horsetools_search_settings'  => 'horsetools_search_options',
			'horsetools_fontset_settings' => 'horsetools_fontset_options',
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

if ( ! function_exists( 'ht_e2e_f15_script_enqueued' ) ) {
	function ht_e2e_f15_script_enqueued( $handle ) {
		return isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts'][ $handle ] );
	}
}

if ( ! function_exists( 'ht_e2e_f15_seed_post_type_labels' ) ) {
	function ht_e2e_f15_seed_post_type_labels() {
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

if ( ! function_exists( 'ht_e2e_f15_run_isolated' ) ) {
	/**
	 * Run code in an isolated PHP_BINARY child process so raw `exit;` / `die;`
	 * calls inside unpatched handlers turn into clean assertions instead of worker errors.
	 */
	function ht_e2e_f15_run_isolated( array $boot_config, $php_code ) {
		if ( empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
			ht_e2e_reset_wp();
		}
		$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$cfg_file = $sandbox . '/ht-f15-cfg-' . uniqid( '', true ) . '.ser';
		$run_file = $sandbox . '/ht-f15-run-' . uniqid( '', true ) . '.php';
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
			. "  \$__map = array('horsetools_settings'=>'horsetools_options','horsetools_extend_settings'=>'horsetools_extend_options','horsetools_search_settings'=>'horsetools_search_options','horsetools_fontset_settings'=>'horsetools_fontset_options');\n"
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
		'id'      => 'F15-T1-01',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Appearance front-end assets: FontAwesome, seasonal hover, scrollbar CSS, and dark mode [horsedark]',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'main'         => '1',
							'main-add1'    => '1',
							'main-hover1'  => 'Vietnam',
							'main-scroll1' => '1',
							'main-scroll11'=> '#111111',
							'main-scroll12'=> '#ffcc00',
							'main-scroll13'=> '10',
							'main-scroll14'=> '5',
							'main-mode1'   => '1',
							'main-mode10'  => 'Toggle',
							'main-mode-c1' => '#333333',
							'main-mode-s1' => '1',
						),
					),
				)
			);

			do_action( 'wp_enqueue_scripts' );
			assert_true( wp_style_is( 'horsetools-icon', 'enqueued' ), 'FontAwesome style should be enqueued' );
			assert_true( ht_e2e_f15_script_enqueued( 'horsedark-js1' ), 'horsedark1.js should be enqueued' );
			assert_true( ht_e2e_f15_script_enqueued( 'horsedark-js3' ), 'horsedark3.js should be enqueued for Toggle mode' );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( '::-webkit-scrollbar', $head );
			assert_contains( '#ffcc00', $head );

			ob_start();
			do_action( 'wp_footer' );
			$footer = ob_get_clean();
			assert_true( ht_e2e_f15_script_enqueued( 'hover' ), 'Hover script should enqueue in footer' );
			assert_contains( 'hover-style-vietnam.js', $GLOBALS['wp_scripts']->registered['hover']->src );
			assert_contains( '.ht-toggle-switch', $footer );

			$sc = do_shortcode( '[horsedark]' );
			assert_contains( 'ht-darkmode-toggle', $sc );
			assert_contains( 'type="checkbox"', $sc );
		},
	),
	array(
		'id'      => 'F15-T1-02',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Custom admin bar logo, admin footer HTML, dashboard widget removal, and custom welcome widget',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'        => '1',
							'custom-logbar1'=> '1',
							'custom-logbar2'=> '1',
							'custom-logbar21'=> 'https://example.test/brand.png',
							'custom-foo1'   => '1',
							'custom-foo11'  => '<span>Powered by Horse</span>',
							'custom-home1'  => '1',
							'custom-home6'  => '1',
							'custom-wid1'   => '1',
							'custom-wid11'  => 'Agency Support',
							'custom-wid12'  => '<p>Call <strong>090123</strong></p>',
						),
					),
				)
			);

			global $wp_admin_bar;
			$wp_admin_bar->add_node( array( 'id' => 'wp-logo', 'title' => 'WP' ) );
			ob_start();
			do_action( 'wp_before_admin_bar_render' );
			$admin_bar_css = ob_get_clean();
			assert_false( isset( $wp_admin_bar->nodes['wp-logo'] ), 'wp-logo node should be removed' );
			assert_contains( 'https://example.test/brand.png', $admin_bar_css );

			ob_start();
			apply_filters( 'admin_footer_text', 'Default footer' );
			$footer_text = ob_get_clean();
			assert_contains( 'Powered by Horse', $footer_text );

			do_action( 'wp_dashboard_setup' );
			$removed_ids = array_column( $GLOBALS['ht_e2e_state']['menus']['meta_boxes_removed'], 'id' );
			assert_contains( 'dashboard_right_now', $removed_ids, 'dashboard_right_now should be removed' );
			assert_contains( 'dashboard_site_health', $removed_ids, 'dashboard_site_health should be removed' );
			assert_array_has_key( 'custom_help_widget', $GLOBALS['ht_e2e_state']['menus']['dashboard_widgets'] );

			ob_start();
			horsetools_widtit();
			$wid_html = ob_get_clean();
			assert_contains( '<strong>090123</strong>', $wid_html );
		},
	),
	array(
		'id'      => 'F15-T1-03',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Custom login slug filters lostpassword/register URLs, emits hidden field, and renders login CSS',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'        => '1',
							'custom-ad1'    => '1',
							'custom-logo1'  => 'https://example.test/login-logo.png',
							'custom-bg1'    => 'Color',
							'custom-bg11'   => '#223344',
							'custom-main1'  => '1',
							'custom-main11' => '#ffffff',
							'custom-main18' => '12',
							'custom-chan1'  => '1',
							'custom-chan11' => 'secret-door',
						),
					),
				)
			);

			$lost = apply_filters( 'lostpassword_url', 'https://example.test/wp-login.php?action=lostpassword', '' );
			$reg  = apply_filters( 'register_url', 'https://example.test/wp-login.php?action=register' );
			assert_contains( 'secret-door', $lost );
			assert_contains( 'secret-door', $reg );

			ob_start();
			do_action( 'login_form' );
			$form = ob_get_clean();
			assert_contains( 'name="redirect_login"', $form );
			assert_contains( 'value="secret-door"', $form );

			ob_start();
			do_action( 'login_enqueue_scripts' );
			do_action( 'login_head' );
			$login_head = ob_get_clean();
			assert_contains( 'https://example.test/login-logo.png', $login_head );
			assert_contains( '#223344', $login_head );
			assert_contains( 'border-radius:12px', $login_head );

			// Accessing the secret login slug redirects cleanly to wp-login.php?secret-door&redirect=false.
			$iso = ht_e2e_f15_run_isolated(
				array(
					'context' => array( 'is_admin' => false ),
					'server'  => array( 'REQUEST_URI' => '/secret-door', 'QUERY_STRING' => '' ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'        => '1',
							'custom-chan1'  => '1',
							'custom-chan11' => 'secret-door',
						),
					),
				),
				'return true;'
			);
			assert_same( 'redirect', $iso['last_response']['type'] );
			assert_contains( 'wp-login.php?secret-door&redirect=false', $iso['last_response']['url'] );
		},
	),
	array(
		'id'      => 'F15-T1-04',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Live search builds/deletes uploads/json/data-search.json + silencer and renders [horsesearch]',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'search' => '1' ),
						'horsetools_search_settings' => array(
							'main-search1'          => '1',
							'main-search-c1'        => '5',
							'main-search-c2'        => '#0088cc',
							'main-search-s1'        => 'Dark',
							'main-search-code1'     => '1',
							'main-search-code2'     => '#ff5500',
							'main-search-posttype'  => array( 'post' ),
						),
					),
				)
			);
			ht_e2e_f15_seed_post_type_labels();

			$pid = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_title'  => 'Live Search Item',
					'post_content'=> 'Body',
				)
			);
			do_action( 'wp_insert_post', $pid, get_post( $pid ), false );

			$upload_dir = wp_upload_dir();
			$json_file  = $upload_dir['basedir'] . '/json/data-search.json';
			assert_true( file_exists( $json_file ), 'data-search.json should be created on publish' );
			assert_true( file_exists( $upload_dir['basedir'] . '/json/index.php' ), 'index.php silencer should exist' );

			$decoded = json_decode( file_get_contents( $json_file ), true );
			assert_count( 1, $decoded );
			assert_same( 'Live Search Item', $decoded[0]['title'] );

			// Delete post removes entry.
			$post_obj = get_post( $pid );
			wp_delete_post( $pid, true );
			do_action( 'delete_post', $pid, $post_obj );
			$after_del = json_decode( file_get_contents( $json_file ), true );
			assert_count( 0, $after_del );

			// Recreate post and test AJAX rebuild + delete.
			$pid2 = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_title'  => 'Rebuilt Post',
				)
			);
			do_action( 'wp_insert_post', $pid2, get_post( $pid2 ), false );
			$ajax_get = ht_e2e_call_ajax(
				'horsetools_json_get',
				array(
					'security' => wp_create_nonce( 'horsetools_search_get' ),
					'page'     => '1',
				)
			);
			assert_same( 'die', $ajax_get['exit_type'] );
			$get_payload = json_decode( $ajax_get['output'], true );
			assert_same( 2, $get_payload['page'] );
			assert_same( 1, $get_payload['count'] );

			// Shortcode and footer box render base64 JSON URL.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$sc = do_shortcode( '[horsesearch]' );
			assert_contains( 'htopensearch', $sc );
			assert_contains( 'fill:#ff5500', $sc );

			ob_start();
			do_action( 'wp_footer' );
			$footer = ob_get_clean();
			assert_contains( 'id="ht-sbox"', $footer );
			assert_contains( 'Enter keywords to search', $footer );
			assert_true( 1 === preg_match( '/data-json="([^"]+)"/', $footer, $jm ), 'data-json attribute must exist on #ht-show' );
			assert_contains( '/wp-content/uploads/json/data-search.json?ver=', base64_decode( $jm[1] ) );

			// Delete JSON folder via AJAX.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
			$ajax_del = ht_e2e_call_ajax(
				'horsetools_json_del',
				array( 'security' => wp_create_nonce( 'horsetools_search_del' ) )
			);
			assert_same( 'die', $ajax_del['exit_type'] );
			assert_false( is_dir( $upload_dir['basedir'] . '/json' ), 'JSON folder should be deleted' );
		},
	),
	array(
		'id'      => 'F15-T1-05',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Custom font upload saves .woff2, generates horsetools-fonts.css, applies tag typography, and deletes cleanly',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings'  => array( 'font' => '1' ),
						'horsetools_fontset_settings' => array(
							'font2'  => 'My Custom Font',
							'font14' => 'My Custom Font',
						),
					),
				)
			);

			$tmp = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/sample.woff2';
			file_put_contents( $tmp, "wOF2\x00\x01\x00\x00" );
			$_POST['horsetools_font_name'] = 'My Custom Font';

			ob_start();
			horsetools_upload_font(
				array(
					'name'     => 'sample.woff2',
					'type'     => 'font/woff2',
					'tmp_name' => $tmp,
					'error'    => 0,
					'size'     => 8,
				)
			);
			$upload_out = ob_get_clean();
			assert_same( '1', $upload_out );

			$fonts = horsetools_get_uploaded_font_data();
			assert_true( is_array( $fonts ) && count( $fonts ) === 1 );
			$keys = array_keys( $fonts );
			$key  = $keys[0];
			assert_same( 'my-custom-font', $fonts[ $key ]['font_name'] );
			assert_true( file_exists( $fonts[ $key ]['font_path'] ) );

			$css_path = wp_upload_dir()['basedir'] . '/horsetools-fonts/horsetools-fonts.css';
			assert_true( file_exists( $css_path ) );
			assert_contains( "@font-face", file_get_contents( $css_path ) );
			assert_contains( "my-custom-font", file_get_contents( $css_path ) );

			do_action( 'admin_head' );
			assert_true( wp_style_is( 'horsetools-fonts', 'enqueued' ) );

			ob_start();
			do_action( 'wp_head' );
			$head_css = ob_get_clean();
			assert_contains( "body p{ font-family: 'Dashicons', My Custom Font !important;}", $head_css );

			// Verify horsetools_font_upload_dir filter points to horsetools-fonts.
			$filtered_dir = horsetools_font_upload_dir( wp_upload_dir() );
			assert_contains( '/horsetools-fonts', $filtered_dir['path'] );

			// TinyMCE editor fonts include custom font.
			$mce = apply_filters( 'tiny_mce_before_init', array() );
			assert_contains( 'my-custom-font=my-custom-font, sans-serif', $mce['font_formats'] );

			// Place font file inside uploads/horsetools-fonts/ (since wp-shim wp_upload_dir ignores upload_dir filter) and delete with valid nonce.
			$custom_dir = wp_upload_dir()['basedir'] . '/horsetools-fonts';
			$font_dest  = $custom_dir . '/' . basename( $fonts[ $key ]['font_path'] );
			if ( $fonts[ $key ]['font_path'] !== $font_dest ) {
				@rename( $fonts[ $key ]['font_path'], $font_dest );
				$fonts[ $key ]['font_path'] = $font_dest;
				update_option( 'horsetools_font_settings', json_encode( $fonts ) );
			}
			$_GET['delete_font_key'] = $key;
			$_GET['_wpnonce']        = wp_create_nonce( 'horsetools_delete_font_' . $key );
			$_REQUEST                = $_GET;
			$del = horsetools_delete_font();
			assert_contains( 'Deleted', $del['status'] );
			assert_false( file_exists( $font_dest ) );
		},
	),
	array(
		'id'      => 'F15-T1-06',
		'tier'    => 1,
		'feature' => 'F15',
		'name'    => 'Appearance seasonal hover variants & darkmode script modes map to exact expected JS files',
		'fn'      => function () {
			$modes = array(
				'Default' => 'horsedark-js2',
				'Toggle'  => 'horsedark-js3',
				'System'  => 'horsedark-js4',
				'Time'    => 'horsedark-js5',
			);
			$hover_variants = array(
				'Snow1'     => 'hover-style-1.js',
				'Snow2'     => 'hover-style-2.js',
				'Lunar1'    => 'hover-style-lunar-1.js',
				'Lunar2'    => 'hover-style-lunar-2.js',
				'Vietnam'   => 'hover-style-vietnam.js',
				'Indonesia' => 'hover-style-indonesia.js',
			);
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'main'        => '1',
							'main-mode1'  => '1',
							'main-mode10' => 'Default',
							'main-hover1' => 'Snow2',
						),
					),
				)
			);
			foreach ( $modes as $mode => $handle ) {
				$GLOBALS['horsetools_options']['main-mode10']               = $mode;
				$GLOBALS['ht_e2e_state']['enqueued']['scripts']            = array();
				$GLOBALS['ht_e2e_state']['enqueued']['registered_scripts'] = array();
				$GLOBALS['wp_scripts']                                     = new WP_Scripts();
				do_action( 'wp_enqueue_scripts' );
				assert_true( ht_e2e_f15_script_enqueued( $handle ), "Mode {$mode} must enqueue {$handle}" );
			}
			foreach ( $hover_variants as $variant => $expected_js ) {
				$GLOBALS['horsetools_options']['main-hover1']              = $variant;
				$GLOBALS['ht_e2e_state']['enqueued']['scripts']            = array();
				$GLOBALS['ht_e2e_state']['enqueued']['registered_scripts'] = array();
				$GLOBALS['wp_scripts']                                     = new WP_Scripts();
				ob_start();
				do_action( 'wp_footer' );
				ob_end_clean();
				assert_true( ht_e2e_f15_script_enqueued( 'hover' ), "Hover variant {$variant} must enqueue hover script on wp_footer" );
				assert_array_has_key( 'hover', $GLOBALS['wp_scripts']->registered, "Hover variant {$variant} must register hover script" );
				assert_contains( $expected_js, (string) $GLOBALS['wp_scripts']->registered['hover']->src, "Hover variant {$variant} must map to {$expected_js}" );
			}
		},
	),

	// =========================================================================
	// TIER 2 — BOUNDARY, SECURITY & ERROR HANDLING
	// =========================================================================
	array(
		'id'      => 'F15-T2-01',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'Live search excludes draft/private/password posts, prunes unpublished posts, and enforces 403 JSON cap-before-nonce',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'search' => '1' ),
						'horsetools_search_settings' => array(
							'main-search1'         => '1',
							'main-search-posttype' => array( 'post' ),
						),
					),
				)
			);
			ht_e2e_f15_seed_post_type_labels();

			$pub_id  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Public Post' ) );
			do_action( 'wp_insert_post', $pub_id, get_post( $pub_id ), false );
			$dft_id  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Secret Draft' ) );
			do_action( 'wp_insert_post', $dft_id, get_post( $dft_id ), false );
			$prv_id  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'private', 'post_title' => 'Private Post' ) );
			do_action( 'wp_insert_post', $prv_id, get_post( $prv_id ), false );
			$pwd_id  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '1234', 'post_title' => 'Protected Post' ) );
			do_action( 'wp_insert_post', $pwd_id, get_post( $pwd_id ), false );

			$json_file = wp_upload_dir()['basedir'] . '/json/data-search.json';
			$items     = json_decode( file_get_contents( $json_file ), true );
			$titles    = array_column( $items, 'title' );
			assert_contains( 'Public Post', $titles );
			assert_not_contains( 'Secret Draft', $titles );
			assert_not_contains( 'Private Post', $titles );
			assert_not_contains( 'Protected Post', $titles );

			// Full rebuild horsetools_search() must exclude draft/private posts (note: wp-shim WP_Query lacks has_password filtering, though inc/search.php passes has_password => false).
			$rebuilt = horsetools_search( 1 );
			$rebuilt_titles = array_column( $rebuilt, 'title' );
			assert_contains( 'Public Post', $rebuilt_titles );
			assert_not_contains( 'Secret Draft', $rebuilt_titles );
			assert_not_contains( 'Private Post', $rebuilt_titles );

			// Transitioning published post to draft must prune it from data-search.json.
			wp_update_post( array( 'ID' => $pub_id, 'post_status' => 'draft' ) );
			do_action( 'wp_insert_post', $pub_id, get_post( $pub_id ), true );
			$after_prune = json_decode( file_get_contents( $json_file ), true );
			assert_not_contains( 'Public Post', array_column( $after_prune, 'title' ) );

			// Empty main-search-posttype must not fatal in horsetools_search().
			$GLOBALS['horsetools_search_options']['main-search-posttype'] = array();
			try {
				$empty_res = horsetools_search( 1 );
				assert_same( array(), $empty_res, 'Empty posttype list should return empty array without crashing' );
			} catch ( Throwable $e ) {
				fail_test( 'horsetools_search() with empty posttype crashed: ' . $e->getMessage() );
			}

			// Contract #2: Subscriber & bad-nonce calls to horsetools_json_get & horsetools_json_del must return 403 JSON (cap before nonce).
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f15', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$r_get_sub = ht_e2e_call_ajax( 'horsetools_json_get', array( 'security' => 'bad' ) );
			assert_json_status( $r_get_sub, false, 403, 'Subscriber on horsetools_json_get must return 403 JSON before nonce' );

			$r_del_sub = ht_e2e_call_ajax( 'horsetools_json_del', array( 'security' => 'bad' ) );
			assert_json_status( $r_del_sub, false, 403, 'Subscriber on horsetools_json_del must return 403 JSON before nonce' );

			wp_set_current_user( 1 );
			$r_get_bad = ht_e2e_call_ajax( 'horsetools_json_get', array( 'security' => 'bad' ) );
			assert_json_status( $r_get_bad, false, 403, 'Invalid nonce on horsetools_json_get must return 403 JSON' );
		},
	),
	array(
		'id'      => 'F15-T2-02',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'Font uploader rejects .php/.html/.js, blocks path traversal on delete, and enforces 403 JSON auth on AJAX',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'font' => '1' ),
					),
				)
			);

			$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			$_POST['horsetools_font_name'] = 'EvilFont';
			foreach ( array( 'shell.php', 'xss.html', 'bad.js', 'shell.phtml' ) as $bad_name ) {
				$tmp = $sandbox . '/' . $bad_name;
				file_put_contents( $tmp, '<?php echo 1;' );
				ob_start();
				horsetools_upload_font(
					array( 'name' => $bad_name, 'type' => 'text/plain', 'tmp_name' => $tmp, 'error' => 0, 'size' => 12 )
				);
				$out = ob_get_clean();
				assert_not_same( '1', $out, "Disallowed extension {$bad_name} must not succeed" );
			}
			assert_false( (bool) horsetools_get_uploaded_font_data(), 'No disallowed font should be saved in DB' );

			// Path traversal guard on horsetools_delete_font().
			wp_mkdir_p( wp_upload_dir()['basedir'] . '/horsetools-fonts' );
			$victim = $sandbox . '/wp-config.php';
			file_put_contents( $victim, '<?php // keep me' );
			update_option(
				'horsetools_font_settings',
				json_encode(
					array(
						'evilkey' => array(
							'font_name' => 'evil',
							'font_url'  => 'https://example.test/wp-config.php',
							'font_path' => $victim,
						),
					)
				)
			);
			$_GET['delete_font_key'] = 'evilkey';
			$_GET['_wpnonce']        = wp_create_nonce( 'horsetools_delete_font_evilkey' );
			$_REQUEST                = $_GET;
			$del_res = horsetools_delete_font();
			assert_true( file_exists( $victim ), 'Path traversal must never unlink file outside horsetools-fonts/' );
			assert_contains( 'invalid', strtolower( $del_res['status'] ) );

			// Contract #2: horsetools_upload_fonts AJAX must return 403 JSON for subscriber BEFORE nonce check.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_font', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$iso = ht_e2e_f15_run_isolated(
				array(
					'context'         => array( 'is_admin' => true, 'doing_ajax' => true ),
					'current_user_id' => $sub_id,
					'users'           => array(
						1       => array( 'ID' => 1, 'user_login' => 'admin', 'roles' => array( 'administrator' ), 'allcaps' => ht_e2e_role_caps( 'administrator' ) ),
						$sub_id => array( 'ID' => $sub_id, 'user_login' => 'sub_font', 'roles' => array( 'subscriber' ), 'allcaps' => ht_e2e_role_caps( 'subscriber' ) ),
					),
					'options'         => array( 'horsetools_extend_settings' => array( 'font' => '1' ) ),
				),
				'$_POST = array("security" => "bad"); do_action("wp_ajax_horsetools_upload_fonts");'
			);
			assert_same( 'json', $iso['last_response']['type'], 'Subscriber on horsetools_upload_fonts must return JSON error' );
			assert_same( 403, (int) $iso['last_response']['status'], 'Subscriber on horsetools_upload_fonts must return HTTP 403 before nonce check' );
		},
	),
	array(
		'id'      => 'F15-T2-03',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'Custom login blocks percent-encoded /wp-login%2Ephp bypass, avoids external picsum CDN, and escapes JS strings',
		'fn'      => function () {
			// 1. Percent-encoded /wp-login%2Ephp without secret slug must redirect to home_url().
			$iso = ht_e2e_f15_run_isolated(
				array(
					'context' => array( 'is_admin' => false ),
					'server'  => array( 'REQUEST_URI' => '/wp-login%2Ephp', 'QUERY_STRING' => '' ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'        => '1',
							'custom-chan1'  => '1',
							'custom-chan11' => 'hidden-gate',
						),
					),
				),
				'do_action("login_init");'
			);
			assert_same( 'redirect', $iso['last_response']['type'] );
			assert_same( 'https://example.test/', $iso['last_response']['url'] );

			// 2. custom-bg1 == 'Auto' must NOT emit external picsum.photos CDN request (Contract #5).
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'     => '1',
							'custom-ad1' => '1',
							'custom-bg1' => 'Auto',
						),
					),
				)
			);
			ob_start();
			do_action( 'login_enqueue_scripts' );
			$login_css = ob_get_clean();

			// 3. horsetools_custom_login_scripts() must escape quotes via esc_js()/wp_json_encode() so translated quotes cannot break JS.
			// Run in an isolated PHP child without wp-shim.php (whose __() ignores gettext filters) so __() genuinely returns 'User "Account"'.
			$sandbox    = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			$probe_file = $sandbox . '/ht-f15-js-probe-' . uniqid( '', true ) . '.php';
			$custom_php = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/inc/custom.php' );
			$probe_code = "<?php\n"
				. "define('ABSPATH', " . var_export( $sandbox . '/', true ) . ");\n"
				. "\$GLOBALS['horsetools_options'] = array('custom-ad1' => '1');\n"
				. "\$GLOBALS['__ht_hooks'] = array();\n"
				. "function add_action(\$t, \$cb, \$p = 10, \$a = 1) { \$GLOBALS['__ht_hooks'][\$t][] = \$cb; }\n"
				. "function add_filter(\$t, \$cb, \$p = 10, \$a = 1) {}\n"
				. "function do_action(\$t) { if (!empty(\$GLOBALS['__ht_hooks'][\$t])) { foreach (\$GLOBALS['__ht_hooks'][\$t] as \$cb) { call_user_func(\$cb); } } }\n"
				. "function __(\$text, \$domain = 'default') {\n"
				. "  if ('horse-tools' === \$domain) {\n"
				. "    if ('Account' === \$text) { return 'User \"Account\"'; }\n"
				. "    if ('Password' === \$text) { return 'User \"Password\"'; }\n"
				. "    if ('Email' === \$text) { return 'User \"Email\"'; }\n"
				. "  }\n"
				. "  return (string) \$text;\n"
				. "}\n"
				. "function esc_js(\$text) { return str_replace(array('\\\\', \"'\", '\"', \"\\n\", \"\\r\", '<', '>', '&'), array('\\\\\\\\', \"\\\\'\", '\\\\\"', '\\\\n', '\\\\r', '\\\\x3c', '\\\\x3e', '\\\\x26'), (string) \$text); }\n"
				. "function esc_html(\$text) { return htmlspecialchars((string) \$text, ENT_QUOTES, 'UTF-8'); }\n"
				. "function esc_attr(\$text) { return htmlspecialchars((string) \$text, ENT_QUOTES, 'UTF-8'); }\n"
				. "function esc_url(\$url) { return htmlspecialchars((string) \$url, ENT_QUOTES, 'UTF-8'); }\n"
				. "function esc_html__(\$t, \$d = 'default') { return esc_html(__(\$t, \$d)); }\n"
				. "function esc_attr__(\$t, \$d = 'default') { return esc_attr(__(\$t, \$d)); }\n"
				. "function wp_json_encode(\$data, \$opt = 0, \$depth = 512) { return json_encode(\$data, \$opt, \$depth); }\n"
				. "function horsetools_css_color(\$v, \$d = '') { return (string) \$v; }\n"
				. "function horsetools_css_number(\$v, \$d = '0') { return (string) \$v; }\n"
				. "require_once " . var_export( $custom_php, true ) . ";\n"
				. "ob_start();\n"
				. "do_action('login_head');\n"
				. "echo '__HT_JS__' . json_encode(ob_get_clean());\n";
			file_put_contents( $probe_file, $probe_code );

			$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
			$cmd     = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin ) . ' ' . escapeshellarg( $probe_file );
			$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
			$proc    = proc_open( $cmd, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			proc_close( $proc );
			@unlink( $probe_file );

			$pos = strpos( $stdout, '__HT_JS__' );
			if ( false === $pos ) {
				fail_test( 'Isolated login_head JS probe failed: stdout=' . $stdout . ' stderr=' . $stderr );
			}
			$login_js = json_decode( substr( $stdout, $pos + 9 ), true );
			assert_true( is_string( $login_js ) && '' !== $login_js, 'login_head probe must capture emitted <script>' );

			$failures = array();
			if ( false !== strpos( $login_css, 'picsum.photos' ) ) {
				$failures[] = 'Login background Auto must not leak external picsum.photos CDN';
			}
			if ( false !== strpos( $login_js, 'placeholder = "User "Account""' ) ) {
				$failures[] = 'Translated quote inside login placeholder JS must not emit unescaped placeholder = "User "Account""';
			}
			$has_escaped_account = ( false !== strpos( $login_js, 'User \\"Account\\"' ) ) || ( false !== strpos( $login_js, 'User \u0022Account\u0022' ) );
			if ( ! $has_escaped_account ) {
				$failures[] = 'Translated quote inside login placeholder JS must be esc_js/wp_json_encode-escaped (User \\"Account\\")';
			}
			if ( ! empty( $failures ) ) {
				fail_test( implode( ' | ', $failures ) );
			}
		},
	),
	array(
		'id'      => 'F15-T2-04',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'unfiltered_html gate sanitizes custom-foo11 and orphan key map tracks custom-chan1',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'is_multisite'  => true,
					'caps_override' => array( 'unfiltered_html' => false ),
					'context'       => array( 'is_admin' => true ),
				)
			);

			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => $nonce,
					'horsetools_settings' => array(
						'__ht_scope'   => 'custom,custom-foo1,custom-foo11',
						'custom'       => '1',
						'custom-foo1'  => '1',
						'custom-foo11' => '<b>Footer</b><script>alert(1)</script>',
					),
				)
			);
			$saved = get_option( 'horsetools_settings' );
			assert_contains( '<b>Footer</b>', $saved['custom-foo11'] );
			assert_not_contains( '<script', $saved['custom-foo11'], 'custom-foo11 must strip <script> without unfiltered_html' );

			// Verify orphan keys map loads inc/custom.php for custom-chan1 even when custom master toggle is off.
			$iso_orphan = ht_e2e_f15_run_isolated(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'custom-chan1'  => '1',
							'custom-chan11' => 'secret-door',
						),
					),
				),
				'return apply_filters("lostpassword_url", "https://example.test/wp-login.php?action=lostpassword", "");'
			);
			assert_contains( 'secret-door', (string) $iso_orphan['ret'], 'custom-chan1 should be registered under custom orphan keys so inc/custom.php loads without custom master key' );
		},
	),
	array(
		'id'      => 'F15-T2-05',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'Typography CSS injection payload is stripped and font14 outputs valid body h6 selector',
		'fn'      => function () {
			ht_e2e_f15_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_extend_settings'  => array( 'font' => '1' ),
						'horsetools_font_settings'    => json_encode(
							array(
								'260101000000' => array(
									'font_name' => 'safe-font',
									'font_url'  => 'https://example.test/wp-content/uploads/horsetools-fonts/safe.woff2',
									'font_path' => '/tmp/safe.woff2',
								),
							)
						),
						'horsetools_fontset_settings' => array(
							'font1'  => 'Arial; } body { background: url(https://evil.test) } <script>alert(1)</script>',
							'font14' => 'safe-font',
						),
					),
				)
			);

			ob_start();
			do_action( 'wp_head' );
			$css = ob_get_clean();

			assert_not_contains( '<script', $css );
			assert_not_contains( 'url(', $css, 'CSS breakout characters () must be stripped from font values' );
			assert_not_contains( 'Arial;', $css, 'CSS semicolon must be stripped from font values' );
			assert_contains( "body h6{ font-family: 'Dashicons', safe-font !important;}", $css, 'font14 must emit valid selector body h6 (not typo bdy h6)' );
		},
	),
	array(
		'id'      => 'F15-T2-06',
		'tier'    => 2,
		'feature' => 'F15',
		'name'    => 'Appearance grouped screen renders cleanly without duplicate IDs or untyped buttons',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'options'    => array(
						'horsetools_extend_settings' => array( 'search' => '1', 'font' => '1' ),
					),
					'fire_admin' => true,
				)
			);
			ht_e2e_f15_seed_post_type_labels();

			ob_start();
			horsetools_display_page();
			$html = ob_get_clean();

			assert_contains( 'dp-tab1', $html );
			assert_contains( 'dp-tab5', $html );

			preg_match_all( '/(?<![a-zA-Z0-9_-])id\s*=\s*"([^"]+)"/i', $html, $id_matches );
			$dups = array();
			foreach ( array_count_values( $id_matches[1] ) as $id => $cnt ) {
				if ( $cnt > 1 ) {
					$dups[] = $id . ' (' . $cnt . 'x)';
				}
			}
			assert_same( array(), $dups, 'Appearance screen must have zero duplicate DOM IDs' );

			preg_match_all( '/<button\b([^>]*)>/i', $html, $btn_matches );
			$untyped = array();
			foreach ( $btn_matches[1] as $attrs ) {
				if ( ! preg_match( '/\btype\s*=/i', $attrs ) ) {
					$untyped[] = '<button' . trim( $attrs ) . '>';
				}
			}
			assert_same( array(), $untyped, 'Every <button> on Appearance screen must declare type="..."' );
		},
	),
);
