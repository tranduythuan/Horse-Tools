<?php
/**
 * Horse Tools E2E — Feature F17: Admin Tools, Code Injection & WP_DEBUG Manager.
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven Tier 1 & Tier 2 tests.
 */

if ( ! function_exists( '__return_false' ) ) {
	function __return_false() {
		return false;
	}
}

if ( ! function_exists( '__return_true' ) ) {
	function __return_true() {
		return true;
	}
}

if ( ! function_exists( 'ht_e2e_f17_boot' ) ) {
	function ht_e2e_f17_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$map = array(
			'horsetools_settings'        => 'horsetools_options',
			'horsetools_code_settings'   => 'horsetools_code_options',
			'horsetools_debug_settings'  => 'horsetools_debug_options',
			'horsetools_extend_settings' => 'horsetools_extend_options',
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

if ( ! function_exists( 'ht_e2e_f17_run_isolated' ) ) {
	/**
	 * Run a snippet in an isolated PHP_BINARY child process so constant definitions
	 * (e.g. WP_DEBUG_LOG) or raw exit/die stay isolated from other tests.
	 */
	function ht_e2e_f17_run_isolated( array $boot_config, $php_code ) {
		if ( empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
			ht_e2e_reset_wp();
		}
		$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$cfg_file = $sandbox . '/ht-f17-cfg-' . uniqid( '', true ) . '.ser';
		$run_file = $sandbox . '/ht-f17-run-' . uniqid( '', true ) . '.php';
		file_put_contents( $cfg_file, serialize( $boot_config ) );

		$script = "<?php\n"
			. "\$cfg = unserialize(file_get_contents(" . var_export( $cfg_file, true ) . "));\n"
			. "if (!empty(\$cfg['nested_abspath'])) {\n"
			. "  \$__csbx = str_replace('\\\\', '/', sys_get_temp_dir()) . '/ht-e2e-iso-' . getmypid() . '-' . str_replace('.', '', uniqid('', true));\n"
			. "  \$cfg['sandbox_dir'] = \$__csbx;\n"
			. "  \$__abs = \$__csbx . '/sub/wp/';\n"
			. "  if (!is_dir(\$__abs)) { @mkdir(\$__abs, 0777, true); }\n"
			. "  if (!defined('ABSPATH')) { define('ABSPATH', \$__abs); }\n"
			. "}\n"
			. "require_once " . var_export( $shim, true ) . ";\n"
			. "if (!function_exists('__return_false')) { function __return_false() { return false; } }\n"
			. "if (!function_exists('__return_true')) { function __return_true() { return true; } }\n"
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
			. "  \$__map = array('horsetools_settings'=>'horsetools_options','horsetools_code_settings'=>'horsetools_code_options','horsetools_debug_settings'=>'horsetools_debug_options','horsetools_extend_settings'=>'horsetools_extend_options');\n"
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
		'id'      => 'F17-T1-01',
		'tier'    => 1,
		'feature' => 'F17',
		'name'    => 'Classic Editor/Widgets, TinyMCE null-screen guard, ?open-classic lifecycle, and auto-update toggles',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'tool'         => '1',
							'tool-edit1'   => '1',
							'tool-edit11'  => '1',
							'tool-widget1' => '1',
							'tool-upload1' => '1',
							'tool-upload2' => '1',
							'tool-upload3' => '1',
							'tool-upload4' => '1',
							'tool-upload5' => '1',
						),
					),
				)
			);

			assert_false( apply_filters( 'use_block_editor_for_post', true ) );
			assert_false( apply_filters( 'use_widgets_block_editor', true ) );
			assert_false( apply_filters( 'gutenberg_use_widgets_block_editor', true ) );

			// TinyMCE buttons & null get_current_screen() guard.
			$b1 = apply_filters( 'mce_buttons', array( 'bold', 'alignright' ) );
			assert_contains( 'alignjustify', $b1 );
			assert_contains( 'unlink', $b1 );

			$GLOBALS['current_screen'] = null;
			$b2                        = apply_filters( 'mce_buttons_2', array( 'formatselect' ) );
			assert_contains( 'fontselect', $b2 );
			assert_contains( 'fontsizeselect', $b2 );
			assert_not_contains( 'horsetools_dropbutton', $b2 );

			$GLOBALS['current_screen'] = new WP_Screen( 'post', 'post' );
			$b2_post                   = apply_filters( 'mce_buttons_2', array( 'formatselect' ) );
			assert_contains( 'horsetools_dropbutton', $b2_post );

			$ext = apply_filters( 'mce_external_plugins', array() );
			assert_array_has_key( 'table', $ext );
			assert_array_has_key( 'horsetools_dropbutton', $ext );

			$b3 = apply_filters( 'mce_buttons_3', array() );
			assert_contains( 'superscript', $b3 );

			$mce_init = apply_filters( 'tiny_mce_before_init', array() );
			assert_contains( '16px', $mce_init['fontsize_formats'] );

			// Auto-update filters disabled.
			assert_false( apply_filters( 'auto_update_core', true ) );
			assert_false( apply_filters( 'allow_major_auto_core_updates', true ) );
			assert_false( apply_filters( 'allow_minor_auto_core_updates', true ) );
			assert_false( apply_filters( 'auto_update_translation', true ) );
			assert_false( apply_filters( 'auto_update_theme', true ) );
			assert_false( apply_filters( 'auto_update_plugin', true ) );

			// ?open-classic mode (when tool-edit1 is off and tool-edit12 is on).
			$iso = ht_e2e_f17_run_isolated(
				array(
					'context' => array( 'is_admin' => true ),
					'get'     => array( 'open-classic' => '1' ),
					'options' => array(
						'horsetools_settings' => array(
							'tool'        => '1',
							'tool-edit12' => '1',
						),
					),
				),
				'
				$pub = get_post(wp_insert_post(array("post_type" => "post", "post_status" => "publish", "post_title" => "A")));
				$trn = get_post(wp_insert_post(array("post_type" => "post", "post_status" => "trash", "post_title" => "T")));
				$acts_pub = apply_filters("post_row_actions", array("edit" => "<a href=\"#\">Edit</a>"), $pub);
				$acts_trn = apply_filters("post_row_actions", array("edit" => "<a href=\"#\">Edit</a>"), $trn);
				$loc      = apply_filters("redirect_post_location", "https://example.test/wp-admin/post.php?post=1");
				$blk      = apply_filters("use_block_editor_for_post_type", true, "post");
				return array("pub" => $acts_pub, "trn" => $acts_trn, "loc" => $loc, "blk" => $blk);
				'
			);
			$pub_actions_html = implode( ' ', $iso['ret']['pub'] );
			$trn_actions_html = implode( ' ', $iso['ret']['trn'] );
			assert_contains( 'open-classic', $pub_actions_html, 'Published post row actions must include ?open-classic link' );
			assert_not_contains( 'open-classic', $trn_actions_html, 'Trashed posts must not get classic row action' );
			assert_contains( 'open-classic=1', $iso['ret']['loc'] );
			assert_false( $iso['ret']['blk'], '?open-classic must disable block editor for post type' );
		},
	),
	array(
		'id'      => 'F17-T1-02',
		'tier'    => 1,
		'feature' => 'F17',
		'name'    => 'Copy attribution skips admins, tool-mana3 scopes KSES to pre_term_description, hide admin menu & plugins by md5(basename) + pu<N> migration',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'tool'        => '1',
							'tool-mana23' => '1',
							'tool-mana22' => 'Source: Example',
							'tool-mana3'  => '1',
							'tool-hiden0' => '1',
						),
					),
				)
			);

			// 1. Copy attribution: admin sees nothing; visitor sees JS.
			wp_set_current_user( 1 );
			ob_start();
			do_action( 'wp_footer' );
			assert_not_contains( 'Source: Example', ob_get_clean(), 'Copy attribution must skip admin' );

			wp_set_current_user( 0 );
			ob_start();
			do_action( 'wp_footer' );
			$visitor_footer = ob_get_clean();
			assert_contains( 'Source: Example', $visitor_footer );
			assert_contains( "on('copy'", $visitor_footer );

			// 2. tool-mana3 widens wp_kses_allowed_html ONLY for pre_term_description.
			$post_tags = array( 'p' => array() );
			$res_term  = apply_filters( 'wp_kses_allowed_html', $post_tags, 'pre_term_description' );
			assert_array_has_key( 'a', $res_term );

			// 3. Hide admin menu item by index -> CSS #item[5]{display:none;}.
			$GLOBALS['menu'] = array(
				0 => array( 'Tools', 'manage_options', 'tools.php', '', 'menu-top', 'menu-tools' ),
			);
			ob_start();
			do_action( 'admin_head' );
			assert_contains( '#menu-tools{display:none;}', ob_get_clean() );

			// 4. Deterministic plugin hiding by md5(basename) + legacy horsetools-pu<N> migration.
			$p1_key = 'alpha/alpha.php';
			$p2_key = 'beta/beta.php';
			$iso    = ht_e2e_f17_run_isolated(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'tool'           => '1',
							'horsetools-pu2' => 1,
						),
					),
				),
				'
				$GLOBALS["ht_e2e_state"]["plugins"] = array(
					' . var_export( $p1_key, true ) . ' => array("Name" => "Alpha"),
					' . var_export( $p2_key, true ) . ' => array("Name" => "Beta"),
					"horse-tools/horse-tools.php" => array("Name" => "Horse Tools"),
				);
				do_action("admin_init");
				$saved = get_option("horsetools_settings");
				// Reorder plugins array — hash hiding must still hide Beta!
				$reordered = array(
					"horse-tools/horse-tools.php" => array("Name" => "Horse Tools"),
					' . var_export( $p2_key, true ) . ' => array("Name" => "Beta"),
					' . var_export( $p1_key, true ) . ' => array("Name" => "Alpha"),
				);
				$GLOBALS["horsetools_options"] = $saved;
				$filtered = apply_filters("all_plugins", $reordered);
				return array("saved" => $saved, "filtered_keys" => array_keys($filtered));
				'
			);
			$hp_beta = 'horsetools-hp-' . md5( $p2_key );
			assert_same( 1, $iso['ret']['saved'][ $hp_beta ], 'Legacy pu2 must migrate to md5 basename hash' );
			assert_false( isset( $iso['ret']['saved']['horsetools-pu2'] ), 'Legacy pu2 must be unset after migration' );
			assert_not_contains( $p2_key, $iso['ret']['filtered_keys'], 'Beta plugin must stay hidden after array reorder' );
			assert_contains( $p1_key, $iso['ret']['filtered_keys'] );
		},
	),
	array(
		'id'      => 'F17-T1-03',
		'tier'    => 1,
		'feature' => 'F17',
		'name'    => 'Code injection renders CSS media queries, wp_head, wp_body_open, wp_footer, and login_head blocks',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_code_settings' => array(
							'code1'  => 'body{color:#111;}',
							'code11' => 'body{font-size:15px;}',
							'code12' => 'body{font-size:14px;}',
							'code2'  => '<meta name="ht-head" content="ok">',
							'code3'  => '<!-- ht-body-open -->',
							'code4'  => '<script>window.__ht_footer=1;</script>',
							'code5'  => '<style>.login h1{opacity:0.9;}</style>',
						),
					),
				)
			);

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( '<style>body{color:#111;}</style>', $head );
			assert_contains( '@media (max-width: 849px){body{font-size:15px;}}', $head );
			assert_contains( '@media (max-width: 549px){body{font-size:14px;}}', $head );
			assert_contains( '<meta name="ht-head" content="ok">', $head );

			ob_start();
			do_action( 'wp_body_open' );
			assert_contains( '<!-- ht-body-open -->', ob_get_clean() );

			ob_start();
			do_action( 'wp_footer' );
			assert_contains( 'window.__ht_footer=1', ob_get_clean() );

			ob_start();
			do_action( 'login_head' );
			assert_contains( '.login h1{opacity:0.9;}', ob_get_clean() );
		},
	),
	array(
		'id'      => 'F17-T1-04',
		'tier'    => 1,
		'feature' => 'F17',
		'name'    => 'WP_DEBUG* atomic writer updates wp-config.php, creates guarded .log.php, absorbs debug.log, skips redundant rewrites, and truncate preserves guard',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => '1' ),
						'horsetools_debug_settings'  => array(
							'debug1' => '1',
							'debug2' => '1',
							'debug3' => '1',
						),
					),
				)
			);

			$wp_config = ABSPATH . 'wp-config.php';
			file_put_contents(
				$wp_config,
				"<?php\ndefine( 'DB_NAME', 'test' );\nrequire_once ABSPATH . 'wp-settings.php';\n"
			);

			// Seed exposed wp-content/debug.log to verify adoption.
			$pub_log = WP_CONTENT_DIR . '/debug.log';
			file_put_contents( $pub_log, "[01-Jan-2026] Legacy exposed notice\n" );

			do_action( 'admin_init' );

			$updated = file_get_contents( $wp_config );
			assert_contains( "define( 'WP_DEBUG', true );", $updated );
			assert_contains( "define( 'WP_DEBUG_DISPLAY', true );", $updated );
			assert_matches( "/define\(\s*'WP_DEBUG_LOG',\s*'[^']+horsetools-logs\/debug-[a-f0-9]{16}\.log\.php'\s*\);/", $updated );

			// Verify guarded log file exists, starts with PHP exit guard, and absorbed legacy debug.log.
			$log_path = horsetools_debug_log_path();
			assert_true( file_exists( $log_path ) );
			assert_false( file_exists( $pub_log ), 'Exposed wp-content/debug.log must be removed after absorption' );
			$log_contents = file_get_contents( $log_path );
			assert_true( 0 === strpos( $log_contents, '<' . '?php' ), 'Debug log must begin with PHP exit guard' );
			assert_contains( 'Legacy exposed notice', $log_contents );

			// Second admin_init with same desired state skips rewriting wp-config.php.
			$before_second = file_get_contents( $wp_config );
			file_put_contents( $wp_config, $before_second . "\n// sentinel-unchanged\n" );
			do_action( 'admin_init' );
			assert_contains( '// sentinel-unchanged', file_get_contents( $wp_config ), 'Redundant rewrite must be skipped when horsetools_debug_applied matches' );

			// Truncate preserves PHP exit guard line while clearing log entries.
			horsetools_debug_log_truncate( $log_path );
			$after_clear = file_get_contents( $log_path );
			assert_true( 0 === strpos( $after_clear, '<' . '?php' ), 'Truncate must preserve PHP guard header' );
			assert_not_contains( 'Legacy exposed notice', $after_clear );
		},
	),
	array(
		'id'      => 'F17-T1-05',
		'tier'    => 1,
		'feature' => 'F17',
		'name'    => 'Debug log AJAX viewer strips PHP guard & escapes HTML, and clear AJAX preserves guard header',
		'fn'      => function () {
			$iso = ht_e2e_f17_run_isolated(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => '1' ),
					),
				),
				'
				$log_path = horsetools_debug_log_path();
				define("WP_DEBUG_LOG", $log_path);
				file_put_contents($log_path, "<" . "?php exit; ?" . ">\n[ERR] <script>alert(1)</script>\n");

				$get_resp = ht_e2e_call_ajax(
					"horsetools_get_debug_log",
					array("security" => wp_create_nonce("horsetools_nonce_getdebug"))
				);
				$clr_resp = ht_e2e_call_ajax(
					"horsetools_clear_debug_log",
					array("security" => wp_create_nonce("horsetools_nonce_deldebug"))
				);
				return array(
					"get" => $get_resp,
					"clr" => $clr_resp,
					"after" => file_get_contents($log_path),
				);
				'
			);

			$get = $iso['ret']['get'];
			assert_json_status( $get, true, 200 );
			assert_not_contains( '<' . '?php', $get['data'], 'Log viewer must strip PHP guard header' );
			assert_not_contains( '<script>', $get['data'], 'Log viewer must escape HTML tags' );
			assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt;', $get['data'] );

			$clr = $iso['ret']['clr'];
			assert_json_status( $clr, true, 200 );
			assert_true( 0 === strpos( $iso['ret']['after'], '<' . '?php' ), 'Clear AJAX must preserve PHP guard header' );
			assert_not_contains( 'alert(1)', $iso['ret']['after'] );
		},
	),

	// =========================================================================
	// TIER 2 — BOUNDARY, SECURITY & ERROR HANDLING
	// =========================================================================
	array(
		'id'      => 'F17-T2-01',
		'tier'    => 2,
		'feature' => 'F17',
		'name'    => 'unfiltered_html gate sanitizes code1/11/12 with wp_strip_all_tags and code2..5 with wp_kses_post',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'is_multisite'  => true,
					'caps_override' => array( 'unfiltered_html' => false ),
					'context'       => array( 'is_admin' => true ),
				)
			);

			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			$resp  = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                 => $nonce,
					'horsetools_code_settings' => array(
						'code1'  => 'body{color:red}</style><script>alert(1)</script>',
						'code11' => 'p{margin:0}<script>evil()</script>',
						'code12' => 'a{color:blue}<img src=x onerror=alert(1)>',
						'code2'  => '<meta charset="utf-8"><script>alert(2)</script><b>ok</b>',
						'code3'  => '<div>safe</div><script>alert(3)</script>',
						'code4'  => '<p onclick="evil()">hi</p><script>alert(4)</script>',
						'code5'  => '<span>login</span><script>alert(5)</script>',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved = get_option( 'horsetools_code_settings' );
			assert_not_contains( '<script', $saved['code1'] );
			assert_not_contains( '</style>', $saved['code1'] );
			assert_not_contains( '<script', $saved['code11'] );
			assert_not_contains( '<img', $saved['code12'] );

			foreach ( array( 'code2', 'code3', 'code4', 'code5' ) as $k ) {
				assert_not_contains( '<script', $saved[ $k ], "{$k} must strip <script> without unfiltered_html" );
			}
			assert_not_contains( 'onclick=', $saved['code4'] );
			assert_contains( '<b>ok</b>', $saved['code2'] );
			assert_contains( '<div>safe</div>', $saved['code3'] );
		},
	),
	array(
		'id'      => 'F17-T2-02',
		'tier'    => 2,
		'feature' => 'F17',
		'name'    => 'horsetools_chandebug ignores comment require_once, rejects ParseError, and leaves zero .bak/.tmp files',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => '1' ),
						'horsetools_debug_settings'  => array( 'debug1' => '1' ),
					),
				)
			);

			$wp_config = ABSPATH . 'wp-config.php';
			$legacy_bak = ABSPATH . 'wp-config.php.horsetools.bak';
			file_put_contents( $legacy_bak, 'legacy-secret-bak' );
			file_put_contents(
				$wp_config,
				"<?php\n// Managed host: require_once of bootstrap is below.\ndefine( 'DB_NAME', 'test' );\nrequire_once ABSPATH . 'wp-settings.php';\n"
			);

			do_action( 'admin_init' );

			// 1. Legacy .horsetools.bak must be removed, and no new .bak/.tmp files left behind.
			assert_false( file_exists( $legacy_bak ), 'Housekeeping must remove legacy .horsetools.bak' );
			$leftover_tmp = glob( ABSPATH . '.ht-cfg-*.tmp' );
			assert_true( empty( $leftover_tmp ), 'No temporary config files should remain after atomic write' );

			// 2. Comment containing require_once must remain intact; define inserted before real token.
			$written = file_get_contents( $wp_config );
			assert_contains( "// Managed host: require_once of bootstrap is below.\n", $written );
			assert_contains( "define( 'WP_DEBUG', true );", $written );
			// Verify valid PHP syntax via token_get_all(..., TOKEN_PARSE).
			$tokens = token_get_all( $written, TOKEN_PARSE );
			assert_true( is_array( $tokens ) && count( $tokens ) > 5 );

			// 3. Attempting to write syntactically broken PHP must throw Exception and preserve file.
			$before_bad  = $written;
			$transformer = new horsetools_chandebug( $wp_config );
			assert_throws(
				'Exception',
				function () use ( $transformer ) {
					$transformer->update( 'constant', 'WP_DEBUG', 'true ); {{{ invalid php', array( 'raw' => true ) );
				}
			);
			assert_same( $before_bad, file_get_contents( $wp_config ), 'Failed TOKEN_PARSE check must preserve wp-config.php untouched' );
		},
	),
	array(
		'id'      => 'F17-T2-03',
		'tier'    => 2,
		'feature' => 'F17',
		'name'    => 'WP_DEBUG writer respects non-admin/AJAX/cron/read-only guards and guard_keep scopes strictly to horsetools-logs/*.log.php',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => '1' ),
						'horsetools_debug_settings'  => array( 'debug1' => '1', 'debug2' => '1' ),
					),
				)
			);

			$wp_config = ABSPATH . 'wp-config.php';
			$orig      = "<?php\ndefine( 'DB_NAME', 'test' );\nrequire_once ABSPATH . 'wp-settings.php';\n";
			file_put_contents( $wp_config, $orig );

			// 1. AJAX request skips wp-config mutation.
			$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = true;
			do_action( 'admin_init' );
			assert_same( $orig, file_get_contents( $wp_config ), 'AJAX must not mutate wp-config.php' );
			$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = false;

			// 2. Cron request skips wp-config mutation.
			$GLOBALS['ht_e2e_state']['context']['doing_cron'] = true;
			do_action( 'admin_init' );
			assert_same( $orig, file_get_contents( $wp_config ), 'Cron must not mutate wp-config.php' );
			$GLOBALS['ht_e2e_state']['context']['doing_cron'] = false;

			// 3. Subscriber skips wp-config mutation.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_dbg', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			do_action( 'admin_init' );
			assert_same( $orig, file_get_contents( $wp_config ), 'Subscriber must not mutate wp-config.php' );
			wp_set_current_user( 1 );

			// 4. horsetools_debug_log_guard_keep() restores stripped guard inside horsetools-logs/*.log.php ONLY.
			$guarded = horsetools_debug_log_path();
			file_put_contents( $guarded, "raw line without guard\n" );
			horsetools_debug_log_guard_keep( $guarded );
			$restored = file_get_contents( $guarded );
			assert_true( 0 === strpos( $restored, '<' . '?php' ), 'guard_keep must restore PHP exit guard inside horsetools-logs/*.log.php' );
			assert_contains( 'raw line without guard', $restored );

			$external = WP_CONTENT_DIR . '/custom-owner.log';
			file_put_contents( $external, "owner log\n" );
			horsetools_debug_log_guard_keep( $external );
			assert_same( "owner log\n", file_get_contents( $external ), 'guard_keep must never modify external non-plugin log files' );
		},
	),
	array(
		'id'      => 'F17-T2-04',
		'tier'    => 2,
		'feature' => 'F17',
		'name'    => 'Debug log AJAX endpoints enforce 403 JSON cap-before-nonce on clear and get_debug_log',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => '1' ),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_dbg_ajax', 'role' => 'subscriber' ) );

			// 1. Subscriber with INVALID nonce must get 403 JSON (capability checked BEFORE nonce).
			wp_set_current_user( $sub_id );
			$r_clr_sub = ht_e2e_call_ajax( 'horsetools_clear_debug_log', array( 'security' => 'bad' ) );
			assert_json_status( $r_clr_sub, false, 403, 'Subscriber on horsetools_clear_debug_log must get 403 JSON before nonce check' );

			$r_get_sub = ht_e2e_call_ajax( 'horsetools_get_debug_log', array( 'security' => 'bad' ) );
			assert_json_status( $r_get_sub, false, 403, 'Subscriber on horsetools_get_debug_log must get 403 JSON before nonce check' );

			// 2. Admin with INVALID nonce must get 403 JSON (never raw wp_die).
			wp_set_current_user( 1 );
			$r_clr_bad = ht_e2e_call_ajax( 'horsetools_clear_debug_log', array( 'security' => 'bad' ) );
			assert_json_status( $r_clr_bad, false, 403, 'Invalid nonce on horsetools_clear_debug_log must return 403 JSON' );

			$r_get_bad = ht_e2e_call_ajax( 'horsetools_get_debug_log', array( 'security' => 'bad' ) );
			assert_json_status( $r_get_bad, false, 403, 'Invalid nonce on horsetools_get_debug_log must return 403 JSON' );
		},
	),
	array(
		'id'      => 'F17-T2-05',
		'tier'    => 2,
		'feature' => 'F17',
		'name'    => 'Copy attribution escapes JS payloads, tool-mana3 does not widen non-term KSES, and config locator checks parent wp-settings.php',
		'fn'      => function () {
			ht_e2e_f17_boot(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'options'         => array(
						'horsetools_settings' => array(
							'tool'        => '1',
							'tool-mana23' => '1',
							'tool-mana22' => "\"; alert(1); //\n</script><script>evil()</script>",
							'tool-mana3'  => '1',
						),
					),
				)
			);

			// 1. esc_js() prevents breaking out of string literal in horsetools_copyset_scripts().
			ob_start();
			do_action( 'wp_footer' );
			$footer = ob_get_clean();
			assert_false( 1 === preg_match( '/(?<!\\\\)";/', $footer ), 'Raw unescaped quote must not appear in JS string literal' );
			assert_contains( '\"; alert(1);', $footer );
			assert_not_contains( '</script><script>', $footer );
			assert_contains( '\x3c/script\x3e', $footer );

			// 2. tool-mana3 does NOT widen KSES for 'data' or 'user_description' contexts.
			$narrow = array( 'b' => array() );
			assert_same( $narrow, apply_filters( 'wp_kses_allowed_html', $narrow, 'data' ) );
			assert_same( $narrow, apply_filters( 'wp_kses_allowed_html', $narrow, 'user_description' ) );

			// 3. horsetools_get_config parent-directory fallback safety (nested inside child sandbox so sys_get_temp_dir() is never touched).
			$iso_fallback = ht_e2e_f17_run_isolated(
				array(
					'nested_abspath' => true,
					'context'        => array( 'is_admin' => true ),
					'options'        => array( 'horsetools_extend_settings' => array( 'debug' => '1' ) ),
				),
				'
				$p_cfg = dirname(ABSPATH) . "/wp-config.php";
				$p_set = dirname(ABSPATH) . "/wp-settings.php";
				@unlink(ABSPATH . "wp-config.php");
				file_put_contents($p_cfg, "<?php // parent\n");
				$c1 = new horsetools_get_config();
				file_put_contents($p_set, "<?php // sibling wp-settings\n");
				$c2 = new horsetools_get_config();
				@unlink($p_cfg);
				@unlink($p_set);
				return array("c1" => $c1->config_path, "c2" => $c2->config_path, "expected_parent" => $p_cfg, "expected_abs" => ABSPATH . "wp-config.php");
				'
			);
			$sys_tmp_cfg = rtrim( str_replace( '\\', '/', sys_get_temp_dir() ), '/' ) . '/wp-config.php';
			assert_contains( '/sub/wp-config.php', $iso_fallback['ret']['expected_parent'], 'Parent config probe must remain inside nested /sub/ directory' );
			assert_not_same( $sys_tmp_cfg, $iso_fallback['ret']['expected_parent'], 'Parent config probe must never write to shared sys_get_temp_dir()' );
			assert_same( $iso_fallback['ret']['expected_parent'], $iso_fallback['ret']['c1'], 'Parent wp-config.php allowed when wp-settings.php absent' );
			assert_same( $iso_fallback['ret']['expected_abs'], $iso_fallback['ret']['c2'], 'Parent wp-config.php must NOT be used when wp-settings.php exists alongside it' );
		},
	),
);
