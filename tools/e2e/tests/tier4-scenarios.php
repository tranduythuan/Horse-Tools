<?php
/**
 * Horse Tools E2E — Tier 4: Full Multi-Step End-to-End Scenarios (T4-01..T4-10).
 *
 * PHP 7.3.4 compatible. Genuine multi-step user journeys spanning admin save,
 * persistence across subrequests, frontend/backend integration, Node JS/DOM
 * execution, rollback/uninstall, and strict opaque-box security contracts.
 */

if ( ! function_exists( 'ht_e2e_t4_boot_all' ) ) {
	/**
	 * Reset WP shim and pre-populate all global option aliases before booting
	 * the plugin so top-level guards in modal/modal.php and inc/*.php match
	 * real WordPress runtime state.
	 *
	 * @param array $config Boot configuration.
	 */
	function ht_e2e_t4_boot_all( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
			$_SERVER['QUERY_STRING'] = '';
		}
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
			'horsetools_font_settings'      => 'horsetools_font_options',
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
		if ( ! method_exists( $GLOBALS['wp_rewrite'], 'get_page_permastruct' ) ) {
			$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite {
				public $page_structure = '/%pagename%/';
				public function get_page_permastruct() {
					return $this->page_structure;
				}
			};
		}
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

if ( ! function_exists( 'ht_e2e_t4_run_node' ) ) {
	/**
	 * Execute a temporary ESM test script in an isolated Node subprocess against
	 * tools/e2e/lib/js-runner.mjs and return decoded JSON from stdout.
	 *
	 * @param string $js_body ESM script body (receives createSandbox, pathToFileURL, domShim).
	 * @return array Decoded JSON payload.
	 */
	function ht_e2e_t4_run_node( $js_body ) {
		$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$script  = $sandbox . '/ht-t4-node-' . str_replace( '.', '', uniqid( '', true ) ) . '.mjs';
		$runner  = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/js-runner.mjs' );
		$shim    = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/dom-shim.mjs' );
		$code    = "import { pathToFileURL } from 'node:url';\n"
			. "const { createSandbox } = await import(pathToFileURL(" . json_encode( $runner ) . ").href);\n"
			. "const domShim = await import(pathToFileURL(" . json_encode( $shim ) . ").href);\n"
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
				fail_test( 'Failed to spawn Node process for Tier 4 JS verification' );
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

if ( ! function_exists( 'ht_e2e_t4_run_php_isolated' ) ) {
	/**
	 * Execute a standalone PHP snippet against wp-shim.php (plus optional `-n`
	 * flag to disable extensions such as GD) in a fresh child process.
	 *
	 * @param array  $boot_config Options/context passed to ht_e2e_t4_boot_all() or ht_e2e_boot_plugin().
	 * @param string $php_body    PHP snippet returning JSON-serializable result.
	 * @param bool   $no_ini      True to pass `-n` to PHP binary.
	 * @return array Decoded response array (`ok`, `result`, `output`, `exit_code`).
	 */
	function ht_e2e_t4_run_php_isolated( array $boot_config, $php_body, $no_ini = false ) {
		if ( empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
			ht_e2e_reset_wp();
		}
		$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$script   = $sandbox . '/ht-t4-php-' . str_replace( '.', '', uniqid( '', true ) ) . '.php';
		$cfg_file = $sandbox . '/ht-t4-cfg-' . str_replace( '.', '', uniqid( '', true ) ) . '.json';
		file_put_contents( $cfg_file, json_encode( $boot_config ) );

		$src = "<?php\n"
			. "define('HT_E2E_IN_SUBREQUEST', true);\n"
			. "require_once " . var_export( $shim, true ) . ";\n"
			. "\$cfg = json_decode(file_get_contents(" . var_export( $cfg_file, true ) . "), true);\n"
			. "if (!is_array(\$cfg)) { \$cfg = array(); }\n"
			. "\$cfg['sandbox_dir'] = " . var_export( $sandbox, true ) . ";\n"
			. "ht_e2e_reset_wp(\$cfg);\n"
			. "\$map = array(\n"
			. "  'horsetools_settings'=>'horsetools_options','horsetools_code_settings'=>'horsetools_code_options',\n"
			. "  'horsetools_extend_settings'=>'horsetools_extend_options','horsetools_fontset_settings'=>'horsetools_fontset_options',\n"
			. "  'horsetools_redirects_settings'=>'horsetools_redirects_options','horsetools_gindex_settings'=>'horsetools_gindex_options',\n"
			. "  'horsetools_toc_settings'=>'horsetools_toc_options','horsetools_ads_settings'=>'horsetools_ads_options',\n"
			. "  'horsetools_notify_settings'=>'horsetools_notify_options','horsetools_shortcode_settings'=>'horsetools_shortcode_options',\n"
			. "  'horsetools_search_settings'=>'horsetools_search_options','horsetools_debug_settings'=>'horsetools_debug_options',\n"
			. "  'horsetools_clean_settings'=>'horsetools_clean_options'\n"
			. ");\n"
			. "if (!empty(\$cfg['options']) && is_array(\$cfg['options'])) {\n"
			. "  foreach (\$map as \$o=>\$g) { if (isset(\$cfg['options'][\$o]) && is_array(\$cfg['options'][\$o])) { \$GLOBALS[\$g] = \$cfg['options'][\$o]; } }\n"
			. "}\n"
			. "\$cfg['reset'] = false;\n"
			. "ht_e2e_boot_plugin(\$cfg);\n"
			. "\$fn = function() {\n" . $php_body . "\n};\n"
			. "ob_start();\n"
			. "\$res = \$fn();\n"
			. "\$out = ob_get_clean();\n"
			. "echo '__HT_T4_ISO__' . json_encode(array('ok' => true, 'result' => \$res, 'output' => \$out));\n";
		file_put_contents( $script, $src );

		$php_bin = PHP_BINARY;
		$quote   = function ( $arg ) {
			if ( DIRECTORY_SEPARATOR === '\\' ) {
				$s = (string) $arg;
				if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
					return $s;
				}
				return '"' . str_replace( '"', '\"', $s ) . '"';
			}
			return escapeshellarg( (string) $arg );
		};
		$flags = $no_ini ? ' -n' : '';
		$cmd   = $quote( $php_bin ) . $flags . ' ' . $quote( $script );
		$opts  = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$desc  = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) );

		try {
			$proc = proc_open( $cmd, $desc, $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
			if ( ! is_resource( $proc ) ) {
				fail_test( 'Failed to spawn isolated PHP process' );
			}
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$exit = proc_close( $proc );
			$pos  = strrpos( $stdout, '__HT_T4_ISO__' );
			if ( false === $pos ) {
				fail_test( "Isolated PHP exited {$exit} without marker: {$stderr} {$stdout}" );
			}
			$decoded = json_decode( substr( $stdout, $pos + 13 ), true );
			if ( ! is_array( $decoded ) ) {
				fail_test( "Invalid JSON from isolated PHP: {$stdout}" );
			}
			$decoded['exit_code'] = $exit;
			return $decoded;
		} finally {
			@unlink( $script );
			@unlink( $cfg_file );
		}
	}
}

if ( ! function_exists( 'ht_e2e_t4_exit_subrequest' ) ) {
	/**
	 * Run a subrequest that persists state back into the parent sandbox even
	 * when plugin code terminates via raw `exit;` (e.g., 503 page, 2FA prompt).
	 *
	 * @param array  $config Boot overrides for subrequest.
	 * @param string $code   PHP snippet to execute inside the subrequest.
	 * @return object{status:int,location:string,output:string,headers:array,exit_code:int}
	 */
	function ht_e2e_t4_exit_subrequest( array $config, $code ) {
		$sandbox    = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$state_file = $sandbox . '/ht-t4-state-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
		$cfg_file   = $sandbox . '/ht-t4-subcfg-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
		$script     = $sandbox . '/ht-t4-sub-' . str_replace( '.', '', uniqid( '', true ) ) . '.php';
		$shim       = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );

		$persist_keys = array(
			'sandbox_dir', 'options', 'transients', 'site_transients', 'users', 'user_meta',
			'posts', 'post_meta', 'terms', 'term_relationships', 'comments', 'comment_meta',
			'wpdb_tables', 'cron', 'mail', 'http_log', 'cookies_set', 'rewrite_rules',
			'rewrite_flushed', 'query_vars', 'current_user_id', 'is_multisite', 'is_super_admin',
			'caps_override', 'dns_mock',
		);
		$snap = array();
		foreach ( $persist_keys as $k ) {
			if ( isset( $GLOBALS['ht_e2e_state'][ $k ] ) ) {
				$snap[ $k ] = $GLOBALS['ht_e2e_state'][ $k ];
			}
		}
		file_put_contents( $state_file, serialize( $snap ) );
		file_put_contents( $cfg_file, serialize( $config ) );

		$src = "<?php\n"
			. "define('HT_E2E_IN_SUBREQUEST', true);\n"
			. "require_once " . var_export( $shim, true ) . ";\n"
			. "\$__snap = unserialize(file_get_contents(" . var_export( $state_file, true ) . "));\n"
			. "\$__cfg  = unserialize(file_get_contents(" . var_export( $cfg_file, true ) . "));\n"
			. "if (!is_array(\$__cfg)) { \$__cfg = array(); }\n"
			. "\$__cfg['sandbox_dir'] = \$__snap['sandbox_dir'];\n"
			. "ht_e2e_reset_wp(\$__cfg);\n"
			. "foreach (\$__snap as \$__k => \$__v) { \$GLOBALS['ht_e2e_state'][\$__k] = \$__v; }\n"
			. "if (!empty(\$__cfg['context']) && is_array(\$__cfg['context'])) { \$GLOBALS['ht_e2e_state']['context'] = array_merge(\$GLOBALS['ht_e2e_state']['context'], \$__cfg['context']); }\n"
			. "if (!empty(\$__cfg['options']) && is_array(\$__cfg['options'])) { foreach (\$__cfg['options'] as \$__ok => \$__ov) { \$GLOBALS['ht_e2e_state']['options'][\$__ok] = \$__ov; } }\n"
			. "if (array_key_exists('current_user_id', \$__cfg)) { \$GLOBALS['ht_e2e_state']['current_user_id'] = (int)\$__cfg['current_user_id']; }\n"
			. "elseif (!empty(\$__cfg['context']) && is_array(\$__cfg['context']) && array_key_exists('current_user_id', \$__cfg['context'])) { \$GLOBALS['ht_e2e_state']['current_user_id'] = (int)\$__cfg['context']['current_user_id']; }\n"
			. "\$GLOBALS['current_user'] = wp_get_current_user();\n"
			. "if (isset(\$__cfg['server']) && is_array(\$__cfg['server'])) { foreach (\$__cfg['server'] as \$__sk => \$__sv) { \$_SERVER[\$__sk] = \$__sv; } }\n"
			. "if (!isset(\$_SERVER['QUERY_STRING'])) { \$_SERVER['QUERY_STRING'] = ''; }\n"
			. "if (isset(\$__cfg['get']) && is_array(\$__cfg['get'])) { \$_GET = \$__cfg['get']; }\n"
			. "if (isset(\$__cfg['post']) && is_array(\$__cfg['post'])) { \$_POST = \$__cfg['post']; }\n"
			. "if (isset(\$__cfg['request']) && is_array(\$__cfg['request'])) { \$_REQUEST = \$__cfg['request']; }\n"
			. "if (isset(\$__cfg['cookie']) && is_array(\$__cfg['cookie'])) { \$_COOKIE = \$__cfg['cookie']; }\n"
			. "\$__map = array('horsetools_settings'=>'horsetools_options','horsetools_redirects_settings'=>'horsetools_redirects_options','horsetools_extend_settings'=>'horsetools_extend_options','horsetools_toc_settings'=>'horsetools_toc_options');\n"
			. "foreach (\$__map as \$__o => \$__g) { \$GLOBALS[\$__g] = get_option(\$__o, array()); }\n"
			. "if (!method_exists(\$GLOBALS['wp_rewrite'], 'get_page_permastruct')) { \$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite { public \$page_structure = '/%pagename%/'; public function get_page_permastruct() { return \$this->page_structure; } }; }\n"
			. "\$GLOBALS['ht_e2e_state']['last_response'] = array('type'=>'','success'=>null,'data'=>null,'status'=>200,'url'=>'','message'=>'');\n"
			. "register_shutdown_function(function () {\n"
			. "  \$out = ''; while (ob_get_level() > 0) { \$out = ob_get_clean() . \$out; }\n"
			. "  \$out_snap = array();\n"
			. "  foreach (" . var_export( $persist_keys, true ) . " as \$__pk) { if (isset(\$GLOBALS['ht_e2e_state'][\$__pk])) { \$out_snap[\$__pk] = \$GLOBALS['ht_e2e_state'][\$__pk]; } }\n"
			. "  file_put_contents(" . var_export( $state_file, true ) . ", serialize(\$out_snap));\n"
			. "  \$lr = isset(\$GLOBALS['ht_e2e_state']['last_response']) ? \$GLOBALS['ht_e2e_state']['last_response'] : array();\n"
			. "  \$st = !empty(\$lr['status']) ? (int)\$lr['status'] : 200;\n"
			. "  if (empty(\$lr['type'])) {\n"
			. "    if (!empty(\$GLOBALS['ht_e2e_state']['status_header']) && 200 !== (int)\$GLOBALS['ht_e2e_state']['status_header']) {\n"
			. "      \$st = (int)\$GLOBALS['ht_e2e_state']['status_header'];\n"
			. "    } elseif (function_exists('http_response_code')) {\n"
			. "      \$hc = http_response_code();\n"
			. "      if (is_int(\$hc) && \$hc > 0 && 200 !== \$hc) { \$st = \$hc; }\n"
			. "    }\n"
			. "  }\n"
			. "  if (!empty(\$GLOBALS['ht_e2e_state']['headers']['status'])) { \$st = (int)\$GLOBALS['ht_e2e_state']['headers']['status']; }\n"
			. "  \$hdrs = isset(\$GLOBALS['ht_e2e_state']['headers']) ? \$GLOBALS['ht_e2e_state']['headers'] : array();\n"
			. "  echo '__HT_T4_EXIT__' . json_encode(array('status' => \$st, 'location' => (string)(\$lr['url'] ?? ''), 'output' => \$out, 'headers' => \$hdrs));\n"
			. "});\n"
			. "ob_start();\n"
			. "try {\n"
			. "  ht_e2e_boot_plugin(array('reset' => false));\n"
			. $code . "\n"
			. "} catch (HtE2EExitException \$e) {}\n";
		file_put_contents( $script, $src );

		$quote = function ( $arg ) {
			if ( DIRECTORY_SEPARATOR === '\\' ) {
				$s = (string) $arg;
				if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
					return $s;
				}
				return '"' . str_replace( '"', '\"', $s ) . '"';
			}
			return escapeshellarg( (string) $arg );
		};
		$cmd  = $quote( PHP_BINARY ) . ' ' . $quote( $script );
		$opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$desc = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) );

		try {
			$proc = proc_open( $cmd, $desc, $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
			if ( ! is_resource( $proc ) ) {
				fail_test( 'Failed to spawn exit-safe subrequest' );
			}
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$exit = proc_close( $proc );
			$pos  = strrpos( $stdout, '__HT_T4_EXIT__' );
			if ( false === $pos ) {
				fail_test( "Subrequest exited {$exit} without marker: {$stderr} {$stdout}" );
			}
			$decoded = json_decode( substr( $stdout, $pos + 14 ), true );
			if ( ! is_array( $decoded ) ) {
				fail_test( "Invalid JSON from subrequest: {$stdout}" );
			}
			$updated = @unserialize( (string) @file_get_contents( $state_file ) );
			if ( is_array( $updated ) ) {
				foreach ( $updated as $k => $v ) {
					$GLOBALS['ht_e2e_state'][ $k ] = $v;
				}
				$GLOBALS['current_user'] = wp_get_current_user();
			}
			return (object) array(
				'status'    => (int) $decoded['status'],
				'location'  => (string) $decoded['location'],
				'output'    => (string) $decoded['output'],
				'headers'   => isset( $decoded['headers'] ) ? $decoded['headers'] : array(),
				'exit_code' => $exit,
			);
		} finally {
			@unlink( $script );
			@unlink( $cfg_file );
			@unlink( $state_file );
		}
	}
}

if ( ! function_exists( 'ht_e2e_t4_preload_svg_sanitize' ) ) {
	function ht_e2e_t4_preload_svg_sanitize() {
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

if ( ! function_exists( 'ht_e2e_t4_sample_png' ) ) {
	/**
	 * Create a valid PNG image inside the sandbox uploads dir.
	 *
	 * @param string $path Destination file path.
	 * @param int    $w    Width.
	 * @param int    $h    Height.
	 */
	function ht_e2e_t4_sample_png( $path, $w = 40, $h = 40 ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) ) {
			$im = imagecreatetruecolor( $w, $h );
			$bg = imagecolorallocate( $im, 34, 113, 177 );
			imagefill( $im, 0, 0, $bg );
			imagepng( $im, $path );
			imagedestroy( $im );
			return;
		}
		// Fallback 1x1 transparent PNG.
		$raw = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
		file_put_contents( $path, $raw );
	}
}

return array(
	/* =====================================================================
	 * T4-01: Multi-Step Admin Onboarding, Scope-Preserving Saves, and Registry Jump-Link Flow (F01, F15, F18)
	 * ===================================================================== */
	array(
		'id'      => 'T4-01',
		'tier'    => 4,
		'feature' => 'F01',
		'name'    => 'Multi-step activation migration (foxtool_* -> horsetools_*), scope-preserving saves, search JSON rebuild, and registry jump-link UI',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'foxtool_settings'        => array( 'speed' => 1, 'speed-lazy1' => 1, 'chat-nut11' => '0900111222' ),
						'foxtool_extend_settings' => array( 'toc' => 1, 'shortcode' => 1 ),
						'foxtool_code_settings'   => array( 'code-css1' => 'body{margin:0}' ),
					),
				)
			);

			// 1. Fresh activation migrates legacy foxtool_* options without deleting originals.
			horsetools_activation();
			$main = get_option( 'horsetools_settings', array() );
			$ext  = get_option( 'horsetools_extend_settings', array() );
			$code = get_option( 'horsetools_code_settings', array() );
			assert_same( 1, (int) ( $main['speed'] ?? 0 ) );
			assert_same( '0900111222', (string) ( $main['chat-nut11'] ?? '' ) );
			assert_same( 1, (int) ( $ext['toc'] ?? 0 ) );
			assert_same( 'body{margin:0}', (string) ( $code['code-css1'] ?? '' ) );
			assert_same( '0900111222', (string) get_option( 'foxtool_settings' )['chat-nut11'], 'Legacy foxtool_settings preserved untouched' );

			// 2. Subrequest A saves speed scope via admin_post_horsetools_save; Subrequest B saves chat scope; sibling keys survive.
			ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1, 'referer' => 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options' ),
					'server'  => array( 'REQUEST_METHOD' => 'POST' ),
				),
				'$_POST = array("_wpnonce" => wp_create_nonce(HORSETOOLS_SAVE_ACTION), "horsetools_settings" => array("__ht_scope" => "speed,speed-lazy1,speed-defer1", "speed" => "1", "speed-lazy1" => "1", "speed-defer1" => "1")); $_REQUEST = $_POST; try { do_action("admin_post_" . HORSETOOLS_SAVE_ACTION); } catch (HtE2eRedirectException $e) {}'
			);
			ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1, 'referer' => 'https://example.test/wp-admin/admin.php?page=horsetools-customers-options' ),
					'server'  => array( 'REQUEST_METHOD' => 'POST' ),
				),
				'$_POST = array("_wpnonce" => wp_create_nonce(HORSETOOLS_SAVE_ACTION), "horsetools_settings" => array("__ht_scope" => "chat,chat-nut11", "chat" => "1", "chat-nut11" => "0988777666")); $_REQUEST = $_POST; try { do_action("admin_post_" . HORSETOOLS_SAVE_ACTION); } catch (HtE2eRedirectException $e) {}'
			);
			ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true ) ),
				'$e = get_option("horsetools_extend_settings", array()); $e["search"] = 1; update_option("horsetools_extend_settings", $e); update_option("horsetools_search_settings", array("main-search1" => 1, "main-search-posttype" => array("post")));'
			);

			$reloaded = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true ) ),
				'$GLOBALS["horsetools_options"] = get_option("horsetools_settings", array()); $GLOBALS["horsetools_extend_options"] = get_option("horsetools_extend_settings", array()); return array("defer" => horsetools_opt("main", "speed-defer1", 0), "lazy" => horsetools_opt("main", "speed-lazy1", 0), "hotline" => horsetools_opt("main", "chat-nut11", ""), "search" => horsetools_opt("extend", "search", 0));'
			);
			assert_same( 1, (int) $reloaded['result']['defer'] );
			assert_same( 1, (int) $reloaded['result']['lazy'] );
			assert_same( '0988777666', (string) $reloaded['result']['hotline'] );
			assert_same( 1, (int) $reloaded['result']['search'] );

			// 3. Seed published post in a booted process so horsetools_add_search_auto_whenpublish() builds data-search.json + Speed registry jump-link UI.
			$search_res = ht_e2e_t4_run_php_isolated(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings' => array( 'search' => 1 ),
						'horsetools_search_settings' => array(
							'main-search1'         => 1,
							'main-search-posttype' => array( 'post' ),
						),
					),
				),
				'$pid = wp_insert_post(array("post_type" => "post", "post_status" => "publish", "post_title" => "T4-01 Indexed Post", "post_content" => "Searchable body")); do_action("wp_insert_post", $pid, get_post($pid), false); return $pid;'
			);
			assert_true( ! empty( $search_res['result'] ), 'Published post created in isolated search boot' );
			$json_path = WP_CONTENT_DIR . '/uploads/json/data-search.json';
			assert_true( file_exists( $json_path ), 'data-search.json must be created on post publish when main-search1 is active' );
			assert_contains( 'T4-01 Indexed Post', file_get_contents( $json_path ) );

			$_GET['page'] = 'horsetools-speed-options';
			$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
			ob_start();
			horsetools_speed_page();
			$screen_html = ob_get_clean();
			ob_start();
			do_action( 'admin_footer' );
			$footer_html = ob_get_clean();
			assert_contains( 'id="horsetools-registry"', $footer_html );

			$res = ht_e2e_t4_run_node(
				'const fullHtml = ' . json_encode( $screen_html . "\n" . $footer_html ) . ";\n"
				. "const sb = createSandbox({ url: 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options#ht-jump=ht-main-speed-lazy1', html: fullHtml });\n"
				. "try {\n"
				. "  sb.runHtmlScripts();\n"
				. "  sb.loadScript('link/htadmin.js');\n"
				. "  sb.fireDomReady();\n"
				. "  const doc = sb.env.document;\n"
				. "  const reg = sb.env.window.horsetoolsRegistry;\n"
				. "  const search = doc.querySelector('.ht-side-search');\n"
				. "  search.value = 'lazy';\n"
				. "  search.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));\n"
				. "  const hits = doc.querySelectorAll('.ht-sidebar .ht-side-list button').length;\n"
				. "  const tab1Visible = doc.getElementById('sp-tab1')?.style.display !== 'none';\n"
				. "  console.log(JSON.stringify({ fields: reg?.fields?.length || 0, hits, tab1Visible }));\n"
				. "} finally { sb.cleanup(); }\n"
			);
			assert_true( $res['fields'] > 20, 'horsetoolsRegistry fields populated' );
			assert_true( $res['hits'] > 0, 'Registry sidebar search returns hits' );
			assert_true( (bool) $res['tab1Visible'], '#ht-jump opens target tab sp-tab1' );
		},
	),

	/* =====================================================================
	 * T4-02: Hardened Auth Journey: Custom Login URL + reCAPTCHA v3 + 2FA TOTP + Backup Codes (F05, F06, F15)
	 * ===================================================================== */
	array(
		'id'      => 'T4-02',
		'tier'    => 4,
		'feature' => 'F05',
		'name'    => 'Hardened auth journey: custom login URL blocks wp-login.php, reCAPTCHA v3 failure vs pass, and 2FA pending challenge + single-use backup code',
		'fn'      => function () {
			if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
				$_SERVER['QUERY_STRING'] = '';
			}
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'options' => array(
						'horsetools_settings' => array(
							'custom'       => 1,
							'custom-chan1' => 1,
							'custom-chan11'=> 'secret-door',
							'goo'          => 1,
							'goo-cap1'     => 'V3',
							'goo-cap11'    => 'v3-site-key',
							'goo-cap12'    => 'v3-secret-key',
							'goo-cap13'    => '0.6',
							'scuri'        => 1,
							'scuri-log1'   => 1,
							'scuri-2fa1'   => 1,
						),
					),
				)
			);

			$uid    = wp_insert_user(
				array(
					'user_login' => 't4auth',
					'user_pass'  => 'StrongPass#2026',
					'user_email' => 't4auth@example.test',
					'role'       => 'administrator',
				)
			);
			$secret = horsetools_2fa_new_secret();
			update_user_meta( $uid, '_horsetools_2fa_enabled', '1' );
			update_user_meta( $uid, '_horsetools_2fa_secret', $secret );
			$plain_codes = array( '11112222', '33334444' );
			horsetools_2fa_store_backup( $uid, $plain_codes );

			// 1. Default wp-login.php is blocked for unauthenticated users while custom /secret-door/ renders v3 script.
			$r_blocked = ht_e2e_t4_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/wp-login.php', 'QUERY_STRING' => '' ),
				),
				'do_action("login_init");'
			);
			assert_true( in_array( $r_blocked->status, array( 301, 302, 403, 404 ), true ) || '' !== $r_blocked->location, 'Default wp-login.php blocked when custom-chan1 active' );

			$r_door = ht_e2e_t4_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/wp-login.php?secret-door&redirect=false', 'QUERY_STRING' => 'secret-door&redirect=false' ),
				),
				'do_action("login_form");'
			);
			assert_contains( 'api.js?render=v3-site-key', $r_door->output );

			// 2. reCAPTCHA v3 failure keeps explicit captcha error even with scuri-log1 generic masking.
			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'success' => false, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.1 ) ),
				)
			);
			$_POST['g-recaptcha-response'] = 'bad-v3-tok';
			$user_obj  = get_user_by( 'id', $uid );
			$auth_fail = apply_filters( 'wp_authenticate_user', $user_obj, 'StrongPass#2026' );
			assert_true( is_wp_error( $auth_fail ), 'reCAPTCHA v3 failure must return WP_Error' );
			$login_err = apply_filters( 'login_errors', $auth_fail->get_error_message() );
			assert_true( false === strpos( $login_err, 'incorrect' ) && '' !== $login_err, 'reCAPTCHA error must not be replaced by generic scuri-log1 mask' );

			// 3. Valid reCAPTCHA v3 passes through wp_authenticate_user; 2FA hands off via pending token + challenge screen.
			$GLOBALS['ht_e2e_state']['http_routes'] = array();
			unset( $GLOBALS['horsetools_recaptcha_failed'] );
			ht_e2e_mock_http(
				'https://www.google.com/recaptcha/api/siteverify',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode( array( 'success' => true, 'hostname' => 'example.test', 'action' => 'login', 'score' => 0.9 ) ),
				)
			);
			$_POST['g-recaptcha-response'] = 'good-v3-tok';
			$auth_ok = apply_filters( 'wp_authenticate_user', $user_obj, 'StrongPass#2026' );
			assert_false( is_wp_error( $auth_ok ), 'Valid reCAPTCHA v3 succeeds' );

			$r_challenge = ht_e2e_t4_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/wp-login.php?secret-door&redirect=false', 'QUERY_STRING' => 'secret-door&redirect=false', 'REQUEST_METHOD' => 'POST' ),
				),
				'do_action("wp_login", "t4auth", get_user_by("id", ' . (int) $uid . '));'
			);
			assert_contains( 'horsetools_2fa_pending', $r_challenge->output );
			assert_true( 1 === preg_match( '/name="horsetools_2fa_pending"[^>]*value="([^"]+)"/', $r_challenge->output, $tm ), 'Pending 2FA token emitted in form' );
			$pending_token = $tm[1];

			// 4. Invalid TOTP increments 2FA failure counter; valid backup code succeeds once and cannot be reused.
			$r_bad_otp = ht_e2e_t4_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/wp-login.php?secret-door&action=horsetools_2fa', 'QUERY_STRING' => 'secret-door&action=horsetools_2fa', 'REQUEST_METHOD' => 'POST' ),
					'get'     => array( 'action' => 'horsetools_2fa' ),
					'post'    => array( 'horsetools_2fa_pending' => $pending_token, 'horsetools_2fa_code' => '000000' ),
				),
				'do_action("login_form_horsetools_2fa");'
			);
			assert_true( (int) get_transient( 'horsetools_2fa_fail_' . $uid ) >= 1, 'Invalid OTP increments 2FA lockout counter' );
			assert_same( '', $r_bad_otp->location );

			$r_backup = ht_e2e_t4_exit_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/wp-login.php?secret-door&action=horsetools_2fa', 'QUERY_STRING' => 'secret-door&action=horsetools_2fa', 'REQUEST_METHOD' => 'POST' ),
					'get'     => array( 'action' => 'horsetools_2fa' ),
					'post'    => array( 'horsetools_2fa_pending' => $pending_token, 'horsetools_2fa_code' => '11112222' ),
				),
				'do_action("login_form_horsetools_2fa");'
			);
			assert_not_same( '', $r_backup->location, 'Valid single-use backup code completes 2FA redirect' );

			assert_false( horsetools_2fa_use_backup( $uid, '11112222' ), 'Consumed backup code cannot be reused' );
		},
	),

	/* =====================================================================
	 * T4-03: Speed Optimization Stack + TOC + Tables Frontend Delivery (F02, F12, F13)
	 * ===================================================================== */
	array(
		'id'      => 'T4-03',
		'tier'    => 4,
		'feature' => 'F02',
		'name'    => 'Optimize-Safe Speed preset + Delay JS + HTML Minifier + [horsetoc] + [ht-table] execute together in PHP and Node DOM',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true, 'in_the_loop' => true, 'is_main_query' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'toc' => 1, 'shortcode' => 1 ),
						'horsetools_settings'        => array(
							'speed'              => 1,
							'speed-off1'         => 1,
							'speed-off4'         => 1,
							'speed-link1'        => 1,
							'speed-lazy1'        => 1,
							'speed-dash1'        => 1,
							'speed-hb1'          => 1,
							'speed-hb2'          => 'slow',
							'speed-defer1'       => 1,
							'speed-delay1'       => 1,
							'speed-delay-mode'   => 'listed',
							'speed-delay-timeout'=> '5',
							'speed-zip1'         => 1,
							'speed-zip11'        => 1,
							'speed-zip12'        => 1,
						),
						'horsetools_toc_settings' => array(
							'toc1'      => 1,
							'posttype'  => array( 'post' ),
							'shortcode' => 1,
						),
					),
				)
			);

			// Create sortable/searchable [ht-table id="1"] via admin AJAX handler.
			$GLOBALS['ht_e2e_state']['context']['current_user_id'] = 1;
			wp_set_current_user( 1 );
			$tbl_save = ht_e2e_call_ajax(
				'horsetools_tbl_save',
				array(
					'nonce' => wp_create_nonce( 'horsetools_tbl' ),
					'name'  => 'Pricing Matrix',
					'data'  => json_encode( array( array( 'Plan', 'Price' ), array( 'Beta', '200' ), array( 'Alpha', '100' ) ) ),
					'opts'  => json_encode( array( 'header' => true, 'sort' => true, 'search' => true, 'tools' => true ) ),
				)
			);
			assert_json_status( $tbl_save, true, 200 );
			$tbl_id = (int) $tbl_save['data']['id'];

			$raw_content = "[horsetoc]\n\n<h2>Overview Section</h2>\n\n<p>First paragraph.</p>\n\n<h2>Pricing Breakdown</h2>\n\n[ht-table id=\"{$tbl_id}\"]";
			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Speed + TOC + Table', 'post_content' => $raw_content ) );
			$GLOBALS['post'] = get_post( $pid );

			$body_html = do_shortcode( apply_filters( 'the_content', $raw_content ) );
			$full_html = '<!doctype html><html><head><meta charset="utf-8">'
				. '<script src="https://www.googletagmanager.com/gtag/js?id=G-T403"></script>'
				. '</head><body>' . $body_html . '</body></html>';

			$delivered = horsetools_minify_html_output( horsetools_delay_transform( $full_html ) );
			assert_contains( 'type="ht/delayed"', $delivered );
			assert_contains( 'data-ht-delay-loader', $delivered );
			assert_contains( 'id="ht-toc"', $delivered );
			assert_contains( 'ht-toc-placeholder', $delivered );
			assert_contains( 'class="ht-table', $delivered );

			$dom_res = ht_e2e_t4_run_node(
				'const html = ' . json_encode( $body_html ) . ";\n"
				. "const sb = createSandbox({ url: 'https://example.test/speed-toc/', html });\n"
				. "try {\n"
				. "  sb.loadScript('link/toc/horsetoc.js');\n"
				. "  sb.loadScript('link/ht-table-fx.js');\n"
				. "  sb.loadScript('link/index.js');\n"
				. "  sb.fireDomReady();\n"
				. "  const doc = sb.env.document;\n"
				. "  const tocItems = doc.querySelectorAll('#ht-toc-list li').length;\n"
				. "  const ld = doc.head.querySelector('script[type=\"application/ld+json\"]')?.textContent || '';\n"
				. "  const inp = doc.querySelector('.ht-t-search');\n"
				. "  inp.value = 'Alpha';\n"
				. "  inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));\n"
				. "  const rows = [...doc.querySelectorAll('.ht-table tbody tr')].map(r => r.textContent.trim());\n"
				. "  console.log(JSON.stringify({ tocItems, hasItemList: ld.includes('ItemList'), rows }));\n"
				. "} finally { sb.cleanup(); }\n"
			);
			assert_true( $dom_res['tocItems'] >= 2, 'horsetoc.js renders >= 2 TOC list entries' );
			assert_true( (bool) $dom_res['hasItemList'], 'horsetoc.js emits ItemList JSON-LD' );
			assert_count( 1, $dom_res['rows'] );
			assert_contains( 'Alpha', $dom_res['rows'][0] );
		},
	),

	/* =====================================================================
	 * T4-04: Media & Upload Hardening Pipeline: SVG Sanitize + GD + Auto-Alt + No-GD Fail-Safe (F03)
	 * ===================================================================== */
	array(
		'id'      => 'T4-04',
		'tier'    => 4,
		'feature' => 'F03',
		'name'    => 'Media pipeline: SVG XSS rejection/sanitization, GD resize/WebP/watermark, auto-alt, cleanup on force-delete, and php -n no-GD safety',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-up3'   => 1,
							'post'        => 1,
							'post-alt1'   => 1,
							'media-zip2'  => 1,
							'media-zip21' => '20',
							'media-zip22' => '20',
							'media-webp1' => 1,
						),
					),
				)
			);

			// 1. SVG XSS sanitization strips scripts, on* handlers, javascript:, and external hrefs.
			$evil_svg = WP_CONTENT_DIR . '/uploads/evil-t404.svg';
			@mkdir( dirname( $evil_svg ), 0777, true );
			file_put_contents(
				$evil_svg,
				'<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
				. '<script>alert(1)</script><image xlink:href="https://evil.test/x.png"/>'
				. '<a xlink:href="javascript:alert(1)"><rect width="10" height="10" onload="alert(2)"/></a>'
				. '</svg>'
			);
			$pre = apply_filters( 'wp_handle_upload_prefilter', array( 'name' => 'evil-t404.svg', 'type' => 'image/svg+xml', 'tmp_name' => $evil_svg, 'size' => filesize( $evil_svg ) ) );
			if ( empty( $pre['error'] ) ) {
				$scrubbed = file_get_contents( $evil_svg );
				assert_not_contains( '<script', $scrubbed );
				assert_not_contains( 'onload=', $scrubbed );
				assert_not_contains( 'javascript:', $scrubbed );
				assert_not_contains( 'evil.test', $scrubbed );
			}

			// 2. Upload valid 40x40 PNG -> resize (media-zip2/21/22) + auto-alt + attachment deletion cleanup + WebP conversion.
			$parent_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Sample Brand Product' ) );
			$png_path  = WP_CONTENT_DIR . '/uploads/2026/05/sample-brand-photo.png';
			ht_e2e_t4_sample_png( $png_path, 40, 40 );
			if ( extension_loaded( 'gd' ) && function_exists( 'imagecreatefrompng' ) ) {
				apply_filters(
					'wp_handle_upload_prefilter',
					array(
						'name'     => 'sample-brand-photo.png',
						'type'     => 'image/png',
						'tmp_name' => $png_path,
						'size'     => filesize( $png_path ),
					)
				);
				$dims = @getimagesize( $png_path );
				assert_true( is_array( $dims ) && 20 === (int) $dims[0] && 20 === (int) $dims[1], 'media-zip2 resizes 40x40 PNG to 20x20' );
			}
			$att_id = wp_insert_attachment(
				array( 'post_title' => 'Sample Brand Photo', 'post_mime_type' => 'image/png', 'post_status' => 'inherit', 'post_parent' => $parent_id ),
				$png_path
			);
			update_post_meta( $att_id, '_wp_attached_file', '2026/05/sample-brand-photo.png' );
			$meta = wp_generate_attachment_metadata( $att_id, $png_path );
			$meta = apply_filters( 'wp_generate_attachment_metadata', $meta, $att_id );
			wp_update_attachment_metadata( $att_id, $meta );
			do_action( 'add_attachment', $att_id );

			$alt = get_post_meta( $att_id, '_wp_attachment_image_alt', true );
			assert_same( 'Sample Brand Product', (string) $alt, 'Auto-alt populated from parent post title on add_attachment' );

			wp_delete_attachment( $att_id, true );
			assert_false( file_exists( $png_path ), 'Original upload deleted when attachment force-deleted' );

			if ( extension_loaded( 'gd' ) && function_exists( 'imagewebp' ) ) {
				$webp_src = WP_CONTENT_DIR . '/uploads/2026/05/sample-brand-webp.png';
				ht_e2e_t4_sample_png( $webp_src, 20, 20 );
				$webp_upload = horsetools_convert_to_webp(
					array(
						'file' => $webp_src,
						'url'  => 'https://example.test/wp-content/uploads/2026/05/sample-brand-webp.png',
						'type' => 'image/png',
					)
				);
				assert_true( is_array( $webp_upload ) && ! empty( $webp_upload['file'] ), 'horsetools_convert_to_webp returns upload array' );
				assert_same( 'image/webp', (string) ( $webp_upload['type'] ?? '' ) );
				assert_true( '.webp' === substr( $webp_upload['file'], -5 ), 'Converted file uses .webp extension' );
				assert_true( file_exists( $webp_upload['file'] ), 'GD WebP derivative generated on disk' );
				assert_true( filesize( $webp_upload['file'] ) > 0, 'GD WebP derivative is non-empty' );
			}

			// 3. No-GD environment (`php -n`) never fatals and reports horsetools_gd_available() === false.
			$no_gd = ht_e2e_t4_run_php_isolated(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array( 'media' => 1, 'media-webp1' => 1, 'media-zip2' => 1 ) ),
				),
				'return array("gd_ext" => extension_loaded("gd"), "gd_avail" => horsetools_gd_available());',
				true
			);
			assert_false( (bool) $no_gd['result']['gd_ext'], 'php -n has GD unloaded' );
			assert_false( (bool) $no_gd['result']['gd_avail'], 'horsetools_gd_available() returns false without GD' );
		},
	),

	/* =====================================================================
	 * T4-05: Shortcodes, Guarded PHP Snippet, Legacy Migration & Google Sheet Table Sync (F13, F05)
	 * ===================================================================== */
	array(
		'id'      => 'T4-05',
		'tier'    => 4,
		'feature' => 'F13',
		'name'    => 'Guarded PHP 2FA unlock, HMAC-signed snippet execution, legacy [sc] import, and Google Sheets CSV sync (strict pre-M5 check)',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
						'horsetools_settings'        => array( 'scuri' => 1, 'scuri-2fa1' => 1 ),
					),
				)
			);

			// 1. Setup 2FA secret + backup code and unlock PHP editing via AJAX.
			$secret = horsetools_2fa_new_secret();
			update_user_meta( 1, '_horsetools_2fa_enabled', '1' );
			update_user_meta( 1, '_horsetools_2fa_secret', $secret );
			horsetools_2fa_store_backup( 1, array( '55556666' ) );

			$unlock = ht_e2e_call_ajax(
				'horsetools_php_unlock',
				array(
					'php_nonce' => wp_create_nonce( 'horsetools_php' ),
					'code'      => '55556666',
				)
			);
			assert_json_status( $unlock, true, 200 );
			assert_true( horsetools_php_unlocked( 1 ) );

			// 2. Save guarded PHP snippet, verify HMAC signature, and execute output.
			$snip_nonce = wp_create_nonce( 'horsetools_snip' );
			$save = ht_e2e_call_ajax(
				'horsetools_snip_save',
				array(
					'nonce'   => $snip_nonce,
					'slug'    => 't4-php-snip',
					'title'   => 'T4 PHP Snip',
					'content' => '<?php echo "HELLO_T405";',
					'on'      => '1',
					'php'     => '1',
				)
			);
			assert_json_status( $save, true, 200 );
			$snip = horsetools_snip_read( 't4-php-snip' );
			assert_true( is_array( $snip ) && horsetools_php_signature_ok( $snip ), 'Saved PHP snippet carries valid HMAC signature' );
			assert_same( 'HELLO_T405', do_shortcode( '[ht-snippet name="t4-php-snip"]' ) );

			// 3. Import legacy shortcoder CPT and verify [sc] works.
			wp_insert_post( array( 'post_type' => 'shortcoder', 'post_status' => 'publish', 'post_title' => 'Legacy SC', 'post_name' => 't4-legacy-sc', 'post_content' => 'LEGACY_T405_OK' ) );
			$imp = ht_e2e_call_ajax( 'horsetools_snip_import_sc', array( 'nonce' => $snip_nonce, 'post_type' => 'shortcoder' ) );
			assert_json_status( $imp, true, 200 );
			assert_same( 1, (int) $imp['data']['imported'] );
			assert_same( 'LEGACY_T405_OK', do_shortcode( '[sc name="t4-legacy-sc"]' ) );

			// 4. Save table with Google Sheet URL + pull/sync CSV (expected strict FAIL pre-M5 on fgetcsv null length in PHP 7.3).
			$tbl_nonce = wp_create_nonce( 'horsetools_tbl' );
			$sheet_url = 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/edit#gid=0';
			$tbl_res   = ht_e2e_call_ajax(
				'horsetools_tbl_save',
				array(
					'nonce' => $tbl_nonce,
					'name'  => 'Synced Sheet',
					'data'  => json_encode( array( array( 'Col1', 'Col2' ), array( 'Init', '0' ) ) ),
					'opts'  => json_encode( array( 'header' => true ) ),
					'sheet' => $sheet_url,
					'sync'  => 'hourly',
				)
			);
			assert_json_status( $tbl_res, true, 200 );
			$tbl_id = (int) $tbl_res['data']['id'];

			$csv_body = "Item,Price\nWidget,10\nGadget,25\n";
			$GLOBALS['ht_e2e_state']['http_routes'] = array();
			ht_e2e_mock_http(
				function ( $url ) {
					return false !== strpos( $url, 'docs.google.com/spreadsheets' );
				},
				array(
					'response' => array( 'code' => 200 ),
					'body'     => $csv_body,
				)
			);
			$fetch = ht_e2e_call_ajax( 'horsetools_tbl_sheet_fetch', array( 'nonce' => $tbl_nonce, 'url' => $sheet_url ) );
			assert_json_status( $fetch, true, 200, 'Google Sheet CSV pull must succeed' );
			assert_same( 'Widget', $fetch['data']['data'][1][0] );

			$sync = ht_e2e_call_ajax( 'horsetools_tbl_sync_now', array( 'nonce' => $tbl_nonce, 'id' => $tbl_id ) );
			assert_json_status( $sync, true, 200, 'Google Sheet sync_now must succeed' );
			assert_same( 3, (int) $sync['data']['rows'] );
		},
	),

	/* =====================================================================
	 * T4-06: Customer Conversion Funnel: Cookie Consent -> Popup Cooldown -> Chat -> Services -> GA4 (F14, F07)
	 * ===================================================================== */
	array(
		'id'      => 'T4-06',
		'tier'    => 4,
		'feature' => 'F14',
		'name'    => 'Customer conversion funnel: admin Services/Chat/Notify config, strict XSS sanitization on render, and full Node consent/popup/chat/GA4 flow',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings' => array( 'notify' => 1 ),
						'horsetools_settings'        => array(
							'chat'          => 1,
							'chat-nut1'     => 1,
							'chat-nut11'    => '0901234567',
							'chat-nut31'    => '0901234567',
							'chat-nut41'    => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><path d="M0 0"/></svg>',
							'chat-nav1'     => 1,
							'chat-nav01'    => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><path d="M0 0"/></svg>',
							'chat-nav03'    => 'https://example.test/c',
							'track-contact1'=> 1,
						),
						'horsetools_notify_settings' => array(
							'notify-cookie1' => 1,
							'notify-popup1'  => 1,
							'notify-popup13' => '24',
						),
					),
				)
			);

			$svc_res = ht_e2e_call_ajax(
				'horsetools_services_save',
				array(
					'nonce' => wp_create_nonce( 'horsetools_services' ),
					'data'  => json_encode(
						array(
							'on'       => 1,
							'title'    => 'Quick Services',
							'launcher' => 1,
							'display'  => 'modal',
							'items'    => array(
								array( 'title' => 'Support', 'link' => 'https://example.test/support/', 'icon' => 'phone' ),
							),
						)
					),
				)
			);
			assert_json_status( $svc_res, true, 200 );

			// Strict F14-T2 XSS check on rendered frontend footer (expected strict FAIL pre-M6).
			$r_front = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => false, 'current_user_id' => 0 ) ),
				'ob_start(); do_action("wp_footer"); return ob_get_clean();'
			);
			$footer = (string) $r_front['result'];
			assert_not_contains( '<script', $footer, 'chat-nut41/chat-nav01 must not inject unescaped <script>' );
			assert_not_contains( 'onload=', $footer, 'chat-nut41/chat-nav01 must strip onload event handlers' );

			// Also verify clean frontend scripts end-to-end in Node DOM sandbox.
			$dom = ht_e2e_t4_run_node(
				"const html = `\n"
				. "  <div id=\"ht-cookie\"><button type=\"button\" class=\"ht-cookie-oke\">Accept</button></div>\n"
				. "  <div id=\"ht-popup-root\" data-time=\"24\" data-trig=\"load\" data-trigval=\"0\" style=\"display:none\"><button type=\"button\" data-ht-popup-close>Close</button></div>\n"
				. "  <div class=\"ht-chatbox\"><a href=\"tel:0901234567\" class=\"ht-ctel\">Call</a></div>\n"
				. "  <button type=\"button\" class=\"ht-svc-launch\">Services</button>\n"
				. "  <div id=\"ht-services-panel\" data-mode=\"modal\" style=\"display:none\"><div class=\"ht-svc-backdrop\"></div><div class=\"ht-svc-sheet\"><button type=\"button\" data-svc-close>Close</button><button type=\"button\" class=\"ht-svc-copy\" data-code=\"SAVE10\">Copy</button></div></div>\n"
				. "`;\n"
				. "let savedLs = {}, savedCookie = '';\n"
				. "let firstStats = {};\n"
				. "const sb1 = createSandbox({ url: 'https://example.test/', html });\n"
				. "try {\n"
				. "  const dl = []; sb1.env.window.dataLayer = dl;\n"
				. "  sb1.env.window.navigator.clipboard = { writeText: () => Promise.resolve() };\n"
				. "  sb1.loadScript('link/notify/horsecookie.js');\n"
				. "  sb1.loadScript('link/notify/horsepopup.js');\n"
				. "  sb1.loadScript('link/chat/horsechat.js');\n"
				. "  sb1.loadScript('link/chat/services.js');\n"
				. "  sb1.loadScript('link/chat/horsetrack.js');\n"
				. "  sb1.fireDomReady();\n"
				. "  const d = sb1.env.document;\n"
				. "  d.querySelector('.ht-cookie-oke').click();\n"
				. "  d.querySelector('[data-ht-popup-close]').click();\n"
				. "  d.querySelector('.ht-svc-launch').click();\n"
				. "  const svcOpen = d.getElementById('ht-services-panel').style.display === 'flex';\n"
				. "  d.querySelector('.ht-ctel').click();\n"
				. "  savedLs = { htcookie: sb1.env.window.localStorage.getItem('htcookie'), htpopup: sb1.env.window.localStorage.getItem('htpopup') };\n"
				. "  savedCookie = d.cookie;\n"
				. "  firstStats = { svcOpen, dlCount: dl.length, cookieHidden: !d.getElementById('ht-cookie').classList.contains('ht-cookie-show') };\n"
				. "} finally { sb1.cleanup(); }\n"
				. "const sb2 = createSandbox({ url: 'https://example.test/', html, localStorageData: savedLs });\n"
				. "try {\n"
				. "  sb2.env.document.cookie = savedCookie;\n"
				. "  sb2.loadScript('link/notify/horsecookie.js');\n"
				. "  sb2.loadScript('link/notify/horsepopup.js');\n"
				. "  sb2.fireDomReady();\n"
				. "  const d2 = sb2.env.document;\n"
				. "  console.log(JSON.stringify({ ...firstStats, reloadCookieHidden: !d2.getElementById('ht-cookie').classList.contains('ht-cookie-show'), reloadPopupHidden: !d2.getElementById('ht-popup-root').classList.contains('show') }));\n"
				. "} finally { sb2.cleanup(); }\n"
			);
			assert_true( (bool) $dom['svcOpen'] );
			assert_true( (bool) $dom['cookieHidden'] );
			assert_true( $dom['dlCount'] >= 1, 'Contact click recorded in dataLayer' );
			assert_true( (bool) $dom['reloadCookieHidden'], 'Consent persists across reload' );
			assert_true( (bool) $dom['reloadPopupHidden'], 'Popup cooldown suppresses re-display across reload' );
		},
	),

	/* =====================================================================
	 * T4-07: Security Watchdogs, Scanner Batching, Health Score & Heartbeat Alerting (F07, F10, F18)
	 * ===================================================================== */
	array(
		'id'      => 'T4-07',
		'tier'    => 4,
		'feature' => 'F07',
		'name'    => 'Watchdogs + scanner batch + exposure + health score drop + #ht-jump links + Telegram-to-email heartbeat failover',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings'    => array( 'redirect' => 1, 'debug' => 1 ),
						'horsetools_redirects_settings' => array( 'redi-404log' => 1 ),
						'horsetools_settings'           => array(
							'chat'             => 1,
							'chat-nut11'       => '0901112222',
							'chat-nut31'       => '0901112222',
							'scuri'            => 1,
							'watch-hb'         => 1,
							'woo-tele11'       => 'bot-tok-t407',
							'watch-tg'         => '123456',
						),
					),
				)
			);

			// 1. Clean baseline: contact confirm, approved host, link guard active.
			wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Approved Link Post', 'post_content' => '<a href="https://good.test/">Good</a>' ) );
			horsetools_contact_confirm();
			horsetools_link_approve( array( 'good.test' ) );
			horsetools_link_guard_set( 'nofollow' );
			horsetools_scan_batch( 50 );
			$clean_report = horsetools_health_report();
			assert_true( $clean_report['score'] >= 70, 'Baseline health score is healthy (' . $clean_report['score'] . ')' );

			// 2. Simulate tamper: change hotline in DB directly, disable link guard, add unapproved link & .env exposure.
			$opts               = get_option( 'horsetools_settings', array() );
			$opts['chat-nut31'] = '0999888777';
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;
			delete_transient( 'horsetools_contact_now' );

			horsetools_link_guard_set( 'off' );
			wp_insert_post(
				array(
					'post_type'     => 'post',
					'post_status'   => 'publish',
					'post_title'    => 'Evil Link Post',
					'post_content'  => '<a href="https://evil.test/">Bad</a>',
					'post_modified' => gmdate( 'Y-m-d H:i:s', time() + 60 ),
				)
			);
			file_put_contents( ABSPATH . '.env', "APP_SECRET=12345\n" );
			horsetools_404_install();
			global $wpdb;
			$wpdb->insert(
				$wpdb->prefix . 'horsetools_404',
				array(
					'url_hash'  => md5( '/.env' ),
					'url'       => '/.env',
					'hits'      => 3,
					'last_seen' => '2026-06-01 00:00:00',
					'status'    => 'new',
				)
			);
			delete_transient( 'horsetools_exposure' );

			// Inspect drifted state in a fresh subrequest so static memoization in watch-exposure.php resets naturally.
			$r_watch = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true, 'current_user_id' => 1 ) ),
				'$GLOBALS["horsetools_options"] = get_option("horsetools_settings", array());'
				. '$GLOBALS["horsetools_extend_options"] = get_option("horsetools_extend_settings", array());'
				. '$GLOBALS["horsetools_redirects_options"] = get_option("horsetools_redirects_settings", array());'
				. 'horsetools_scan_reset(); horsetools_scan_batch(50);'
				. '$drift = horsetools_contact_status();'
				. '$link_st = horsetools_link_status();'
				. '$exp_st = horsetools_exposure_status();'
				. '$degraded = horsetools_health_report();'
				. 'ob_start(); horsetools_health_card(); $card_html = ob_get_clean();'
				. 'ob_start(); horsetools_security_page(); $sec_html = ob_get_clean();'
				. 'return array("drift" => $drift, "link_st" => $link_st, "exp_st" => $exp_st, "score" => $degraded["score"], "card" => $card_html, "sec" => $sec_html);'
			);
			assert_same( 'changed', $r_watch['result']['drift']['state'] );
			assert_same( 'changed', $r_watch['result']['link_st']['state'] );
			assert_array_has_key( 'evil.test', $r_watch['result']['link_st']['new'] );
			assert_true( count( $r_watch['result']['exp_st']['found'] ) >= 1 && '.env' === $r_watch['result']['exp_st']['found'][0]['path'] );
			assert_true( $r_watch['result']['score'] < $clean_report['score'], 'Health score drops after watchdog tampering & exposures' );
			assert_contains( '#ht-jump=', $r_watch['result']['card'] );
			assert_contains( '#ht-jump=', $r_watch['result']['sec'] );

			// 3. Heartbeat: Telegram 200 succeeds; Telegram 500 fails over to admin email.
			$GLOBALS['ht_e2e_state']['http_routes'] = array();
			ht_e2e_mock_http(
				'https://api.telegram.org/botbot-tok-t407/sendMessage',
				array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true}' )
			);
			delete_transient( 'horsetools_hb_lock' );
			delete_option( 'horsetools_heartbeat' );
			$hb1 = horsetools_hb_fire( true );
			assert_true( true === $hb1 );
			assert_same( 'telegram', horsetools_hb_state()['channel'], 'Heartbeat posted to Telegram when HTTP 200' );

			$GLOBALS['ht_e2e_state']['mail']['sent'] = array();
			$GLOBALS['ht_e2e_state']['http_routes']  = array();
			ht_e2e_mock_http(
				'https://api.telegram.org/botbot-tok-t407/sendMessage',
				array( 'response' => array( 'code' => 500 ), 'body' => '{"ok":false,"description":"server error"}' )
			);
			delete_transient( 'horsetools_hb_lock' );
			$hb2 = horsetools_hb_fire( true );
			assert_true( true === $hb2 );
			assert_same( 'email', horsetools_hb_state()['channel'], 'Heartbeat fails over to email when Telegram returns 500' );
			assert_true( count( $GLOBALS['ht_e2e_state']['mail']['sent'] ) >= 1, 'Heartbeat failover recorded in wp_mail log' );
		},
	),

	/* =====================================================================
	 * T4-08: Redirects, 404 Monitoring, Auto-Slug, SEO Permalinks, and 503 Maintenance Bypass (F08, F10, F15)
	 * ===================================================================== */
	array(
		'id'      => 'T4-08',
		'tier'    => 4,
		'feature' => 'F08',
		'name'    => 'SEO permalinks + auto-slug 301 (strict priority over 404 fallback), 404 DB logging, and zero-CDN 503 maintenance bypass',
		'fn'      => function () {
			if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
				$_SERVER['QUERY_STRING'] = '';
			}
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'options' => array(
						'horsetools_extend_settings' => array( 'redirect' => 1 ),
						'horsetools_settings'        => array(
							'post'         => 1,
							'post-html1'   => 1,
							'post-link1'   => 1,
							'custom'       => 1,
							'custom-chan1' => 1,
							'custom-chan11'=> 'my-secret-login',
						),
						'horsetools_redirects_settings' => array(
							'redi-autoslug' => 1,
							'redi-404log'   => 1,
							'redi2'         => 1,
							'redi21'        => '/fallback',
						),
					),
				)
			);
			horsetools_404_install();

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Old Post', 'post_name' => 'old-slug', 'post_content' => 'Body' ) );
			do_action( 'pre_post_update', $pid, array( 'post_name' => 'new-slug' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'new-slug' ) );

			// 1. Visiting old-slug must 301 to new-slug preserving query string (strict pre-M4 bug check vs redi2 prio 10 302).
			$r_slug = ht_e2e_t4_exit_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => true, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/old-slug/?utm_source=t408', 'QUERY_STRING' => 'utm_source=t408' ),
				),
				'do_action("template_redirect");'
			);
			assert_same( 301, $r_slug->status, 'Auto-slug 301 must take priority over 404 fallback redirect' );
			assert_contains( 'new-slug', $r_slug->location );
			assert_contains( 'utm_source=t408', $r_slug->location );

			// 2. Unknown dead URL logs in horsetools_404 table and redirects to /fallback.
			$r_404 = ht_e2e_t4_exit_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => true, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/missing-t408-url', 'QUERY_STRING' => '' ),
				),
				'do_action("template_redirect");'
			);
			assert_same( 302, $r_404->status );
			assert_contains( '/fallback', $r_404->location );
			global $wpdb;
			$rows_404 = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}horsetools_404 WHERE url LIKE '%missing-t408-url%'" );
			assert_true( count( $rows_404 ) >= 1, 'Dead URL recorded in wp_horsetools_404 table' );

			// 3. 503 maintenance mode blocks anonymous / with zero external CDN links, while admin & custom login slug bypass.
			$redi_opts          = get_option( 'horsetools_redirects_settings', array() );
			$redi_opts['redi3'] = 1;
			update_option( 'horsetools_redirects_settings', $redi_opts );

			$r_503 = ht_e2e_t4_exit_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => false, 'current_user_id' => 0 ),
					'server'  => array( 'REQUEST_URI' => '/', 'QUERY_STRING' => '' ),
				),
				'do_action("template_redirect");'
			);
			assert_same( 503, $r_503->status, 'Anonymous homepage returns HTTP 503 during maintenance' );
			assert_not_contains( 'cdn.jsdelivr', $r_503->output );
			assert_not_contains( 'fonts.googleapis', $r_503->output );

			$r_admin_bypass = ht_e2e_t4_exit_subrequest(
				array(
					'context'         => array( 'is_admin' => false, 'current_user_id' => 1 ),
					'current_user_id' => 1,
					'server'          => array( 'REQUEST_URI' => '/', 'QUERY_STRING' => '' ),
				),
				'do_action("template_redirect"); echo "ADMIN_PASS";'
			);
			assert_same( 200, $r_admin_bypass->status );
			assert_contains( 'ADMIN_PASS', $r_admin_bypass->output );

			$r_login_slug = ht_e2e_t4_exit_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'          => array( 'REQUEST_URI' => '/my-secret-login/', 'QUERY_STRING' => '' ),
				),
				'do_action("template_redirect");'
			);
			assert_same( 302, $r_login_slug->status, 'Custom login slug bypasses 503 maintenance and redirects to wp-login.php?my-secret-login' );
			assert_contains( 'wp-login.php?my-secret-login', $r_login_slug->location );

			$r_login_bypass = ht_e2e_t4_exit_subrequest(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'current_user_id' => 0 ),
					'server'          => array( 'REQUEST_URI' => '/wp-login.php?my-secret-login&redirect=false', 'QUERY_STRING' => 'my-secret-login&redirect=false' ),
				),
				'do_action("template_redirect"); echo "LOGIN_PASS";'
			);
			assert_same( 200, $r_login_bypass->status );
			assert_contains( 'LOGIN_PASS', $r_login_bypass->output );
		},
	),

	/* =====================================================================
	 * T4-09: Export -> Tampered Import Rejection -> Valid Import + Undo -> Full Uninstall Cleanup (F17, F01)
	 * ===================================================================== */
	array(
		'id'      => 'T4-09',
		'tier'    => 4,
		'feature' => 'F17',
		'name'    => 'Export payload, reject non-whitelisted import keys, Multisite import + undo, and complete uninstall.php cleanup preserving wp-config.php',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1, 'is_multisite' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'export' => 1, 'redirect' => 1, 'shortcode' => 1, 'search' => 1, 'debug' => 1 ),
						'horsetools_settings'        => array( 'speed' => 1, 'speed-lazy1' => 1, 'chat-nut11' => '0901112222' ),
						'horsetools_toc_settings'    => array( 'toc1' => 1 ),
					),
				)
			);
			horsetools_404_install();
			global $wpdb;
			$wpdb->insert( $wpdb->prefix . 'horsetools_404', array( 'url_hash' => md5( '/dead' ), 'url' => '/dead', 'hits' => 1, 'last_seen' => '2026-06-01 00:00:00', 'status' => 'new' ) );

			$snip_id = wp_insert_post( array( 'post_type' => 'ht_snippet', 'post_status' => 'publish', 'post_title' => 'Uninstall Snip', 'post_name' => 'un-snip', 'post_content' => 'Hi' ) );
			$post_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'With Pic', 'post_content' => 'Body' ) );
			update_post_meta( $post_id, '_ht_faq_ld', '{}' );
			update_user_meta( 1, 'horsetoolspic', 'https://example.test/pic.jpg' );
			update_user_meta( 1, '_horsetools_2fa_enabled', '1' );
			update_user_meta( 1, '_horsetools_2fa_secret', 'TESTSECRET' );

			@mkdir( WP_CONTENT_DIR . '/horsetools-logs', 0777, true );
			@mkdir( WP_CONTENT_DIR . '/horsetools-anchor', 0777, true );
			@mkdir( WP_CONTENT_DIR . '/uploads/horsetools-fonts', 0777, true );
			@mkdir( WP_CONTENT_DIR . '/uploads/json', 0777, true );
			file_put_contents( WP_CONTENT_DIR . '/horsetools-logs/debug-test.log.php', "<?php exit; ?>\nline\n" );
			file_put_contents( WP_CONTENT_DIR . '/horsetools-anchor/anchor.json', '{}' );
			file_put_contents( WP_CONTENT_DIR . '/horsetools-anchor/.htaccess', "Deny from all\n" );
			file_put_contents( WP_CONTENT_DIR . '/uploads/horsetools-fonts/demo.css', 'body{}' );
			file_put_contents( WP_CONTENT_DIR . '/uploads/json/data-search.json', '[]' );
			$wp_cfg = ABSPATH . 'wp-config.php';
			file_put_contents( $wp_cfg, "<?php\n// Sentinel\ndefine('DB_NAME', 'test');\n" );

			// 1. Export & tampered/non-whitelisted import checks.
			$exported = horsetools_export_payload();
			assert_true( isset( $exported['settings']['horsetools_settings'] ) );
			assert_same( null, horsetools_import_parse( '{malformed-json' ), 'Malformed JSON returns null' );

			$evil_payload = json_encode(
				array(
					'settings' => array(
						'siteurl'                  => 'https://evil.test',
						'horsetools_settings'      => array( 'speed' => 1, 'chat-nut11' => '0999000111' ),
						'horsetools_code_settings' => array( 'code2' => '<script>alert(1)</script><p>Safe</p>' ),
					),
				)
			);
			$parsed = horsetools_import_parse( $evil_payload );
			assert_false( isset( $parsed['siteurl'] ), 'Non-whitelisted core option siteurl stripped by parser' );

			// 2. Apply under Multisite unfiltered_html=false -> scripts stripped; Undo restores original hotline.
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'manage_options' => true, 'unfiltered_html' => false );
			horsetools_import_apply( $parsed );
			assert_same( '0999000111', get_option( 'horsetools_settings' )['chat-nut11'] );
			$imported_code = get_option( 'horsetools_code_settings', array() );
			assert_not_contains( '<script', (string) ( $imported_code['code2'] ?? '' ), 'unfiltered_html=false must strip <script> from imported code2' );
			assert_contains( 'Safe', (string) ( $imported_code['code2'] ?? '' ) );
			$GLOBALS['ht_e2e_state']['caps_override'] = null;

			assert_true( horsetools_import_undo(), 'Import undo restores snapshot' );
			assert_same( '0901112222', get_option( 'horsetools_settings' )['chat-nut11'], 'Original hotline restored after undo' );

			// 3. Uninstall removes plugin options, CPT posts, 404 table, user/post meta, site transients, and uploads artifacts while leaving wp-config.php intact.
			set_site_transient( 'horsetools_github_release', array( 'version' => '1.3.51' ), 3600 );
			$r_uninst = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true, 'current_user_id' => 1 ) ),
				'if (!function_exists("delete_site_transient")) { function delete_site_transient($t) { unset($GLOBALS["ht_e2e_state"]["site_transients"][$t]); return delete_transient($t); } }'
				. 'define("WP_UNINSTALL_PLUGIN", HORSETOOLS_FILE);'
				. 'include HORSETOOLS_DIR . "uninstall.php";'
				. 'global $wpdb;'
				. '$rows = $wpdb->get_results("SHOW TABLES LIKE \'" . $wpdb->prefix . "horsetools_404\'");'
				. 'return array('
				. '  "main_opt" => get_option("horsetools_settings", null),'
				. '  "toc_opt"  => get_option("horsetools_toc_settings", null),'
				. '  "gh_rel"   => get_site_transient("horsetools_github_release"),'
				. '  "anch_dir" => is_dir(WP_CONTENT_DIR . "/horsetools-anchor"),'
				. '  "snip"     => get_post(' . (int) $snip_id . '),'
				. '  "faq_meta" => get_post_meta(' . (int) $post_id . ', "_ht_faq_ld", true),'
				. '  "tbl_cnt"  => count($rows),'
				. '  "logs_dir" => is_dir(WP_CONTENT_DIR . "/horsetools-logs"),'
				. '  "cfg_ok"   => file_exists(ABSPATH . "wp-config.php")'
				. ');'
			);
			assert_same( null, $r_uninst['result']['main_opt'], 'horsetools_settings deleted on uninstall' );
			assert_same( null, $r_uninst['result']['toc_opt'], 'horsetools_toc_settings deleted on uninstall' );
			assert_false( $r_uninst['result']['gh_rel'], 'horsetools_github_release site transient deleted on uninstall' );
			assert_false( (bool) $r_uninst['result']['anch_dir'], 'horsetools-anchor directory removed on uninstall' );
			assert_same( null, $r_uninst['result']['snip'], 'ht_snippet CPT deleted on uninstall' );
			assert_same( '', $r_uninst['result']['faq_meta'], '_ht_faq_ld post meta deleted on uninstall' );
			assert_same( 0, (int) $r_uninst['result']['tbl_cnt'], 'wp_horsetools_404 table dropped on uninstall' );
			assert_false( (bool) $r_uninst['result']['logs_dir'], 'horsetools-logs directory removed on uninstall' );
			assert_true( (bool) $r_uninst['result']['cfg_ok'], 'wp-config.php preserved on uninstall' );
		},
	),

	/* =====================================================================
	 * T4-10: Admin Localization, Grouped-UI Hygiene, Mail Proof/Presets, and Debug Log Security (F18, F16, F17)
	 * ===================================================================== */
	array(
		'id'      => 'T4-10',
		'tier'    => 4,
		'feature' => 'F18',
		'name'    => 'i18n locale switching, grouped UI DOM hygiene, Gmail From mismatch warning + mail_test 403 JSON, and WP_DEBUG_LOG .log.php security',
		'fn'      => function () {
			ht_e2e_t4_preload_svg_sanitize();
			ht_e2e_t4_boot_all(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings' => array(
							'clean' => 1, 'redirect' => 1, 'index' => 1, 'toc' => 1,
							'shortcode' => 1, 'search' => 1, 'font' => 1, 'notify' => 1,
							'ads' => 1, 'code' => 1, 'debug' => 1, 'export' => 1,
						),
						'horsetools_settings' => array(
							'lang'          => 'Indonesia',
							'speed'         => 1,
							'scuri'         => 1,
							'post'          => 1,
							'main'          => 1,
							'custom'        => 1,
							'chat'          => 1,
							'woo'           => 1,
							'user'          => 1,
							'mail'          => 1,
							'mail-preset'   => 'gmail',
							'mail-gsmtp1'   => 1,
							'mail-gsmtp11'  => 'Horse Site',
							'mail-gsmtp12'  => 'info@example.test',
							'mail-gsmtp13'  => 'owner@gmail.com',
							'mail-gsmtp14'  => 'app-pass',
							'mail-gsmtp15'  => 'smtp.gmail.com',
							'mail-gsmtp16'  => '587',
							'mail-gsmtp17'  => 'tls',
							'tool'          => 1,
							'track-contact1'=> 1,
						),
					),
				)
			);

			// 1. i18n locale switching using real UI switcher values ('Indonesia' -> 'Việt Nam' -> 'English').
			$id_mo = (string) ( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] ?? '' );
			assert_contains( 'horse-tools-id_ID.mo', $id_mo, 'Indonesia switcher loads horse-tools-id_ID.mo' );
			assert_true( file_exists( $id_mo ), 'Indonesian .mo file exists on disk' );

			$GLOBALS['ht_e2e_state']['loaded_textdomains'] = array();
			update_option( 'horsetools_settings', array_merge( get_option( 'horsetools_settings', array() ), array( 'lang' => 'Việt Nam' ) ) );
			$GLOBALS['horsetools_options'] = get_option( 'horsetools_settings', array() );
			horsetools_load_textdomain();
			$vi_mo = (string) ( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] ?? '' );
			assert_contains( 'horse-tools-vi.mo', $vi_mo, 'Việt Nam switcher loads horse-tools-vi.mo' );
			assert_true( file_exists( $vi_mo ), 'Vietnamese .mo file exists on disk' );

			$GLOBALS['ht_e2e_state']['loaded_textdomains'] = array();
			update_option( 'horsetools_settings', array_merge( get_option( 'horsetools_settings', array() ), array( 'lang' => 'English' ) ) );
			$GLOBALS['horsetools_options'] = get_option( 'horsetools_settings', array() );
			horsetools_load_textdomain();
			assert_false( isset( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] ), 'English switcher leaves horse-tools textdomain unset' );

			// 2. Gmail preset From mismatch warning + capability-before-nonce 403 JSON on mail_test (strict pre-M6 check).
			$warn = horsetools_mail_from_warning();
			assert_true( '' !== trim( (string) $warn ), 'Gmail preset warns when From address domain mismatches SMTP username' );

			wp_set_current_user( 2 );
			$GLOBALS['ht_e2e_state']['caps_override'] = array();
			$mail_forb = ht_e2e_call_ajax( 'horsetools_mail_test', array( 'nonce' => 'bad' ) );
			assert_json_status( $mail_forb, false, 403, 'Non-admin horsetools_mail_test must return 403 JSON before nonce check' );
			wp_set_current_user( 1 );
			$GLOBALS['ht_e2e_state']['caps_override'] = null;

			// 3. WP_DEBUG_LOG atomic rewrite + .log.php guard + get/clear AJAX in isolated child process.
			$dbg_res = ht_e2e_t4_run_php_isolated(
				array(
					'context' => array( 'is_admin' => true, 'current_user_id' => 1 ),
					'options' => array(
						'horsetools_extend_settings' => array( 'debug' => 1 ),
						'horsetools_debug_settings'  => array( 'debug1' => 1, 'debug2' => 1, 'debug3' => 1 ),
					),
				),
				'file_put_contents(ABSPATH . "wp-config.php", "<" . "?php\ndefine(\'WP_DEBUG\', false);\nrequire_once ABSPATH . \'wp-settings.php\';\n");'
				. 'do_action("admin_init");'
				. '$cfg = file_get_contents(ABSPATH . "wp-config.php");'
				. '$lp = horsetools_debug_log_path();'
				. 'if (!defined("WP_DEBUG_LOG")) { define("WP_DEBUG_LOG", $lp); }'
				. 'file_put_contents($lp, "<" . "?php exit; ?" . ">\n[ERR] SafeLine\n");'
				. '$get = ht_e2e_call_ajax("horsetools_get_debug_log", array("security" => wp_create_nonce("horsetools_nonce_getdebug")));'
				. '$clr = ht_e2e_call_ajax("horsetools_clear_debug_log", array("security" => wp_create_nonce("horsetools_nonce_deldebug")));'
				. '$after = file_get_contents($lp);'
				. 'wp_set_current_user(2); $GLOBALS["ht_e2e_state"]["caps_override"] = array();'
				. '$forb = ht_e2e_call_ajax("horsetools_clear_debug_log", array("security" => "bad"));'
				. 'return array("cfg" => $cfg, "lp" => $lp, "get" => $get, "clr" => $clr, "after" => $after, "forb_status" => $forb["status"]);'
			);
			assert_contains( '.log.php', $dbg_res['result']['cfg'] );
			assert_true( 0 === strpos( $dbg_res['result']['after'], '<?php' ), 'Debug log truncate preserves PHP exit guard' );
			assert_same( 403, (int) $dbg_res['result']['forb_status'], 'Non-admin clear_debug_log returns 403 JSON' );

			// 4. All 5 grouped admin screens audited via real DOM checks (strict Contract #4 — expected fail pre-M6/M7).
			$screens = array(
				array( 'horsetools-speed-options', 'horsetools_speed_page' ),
				array( 'horsetools-seo-options', 'horsetools_seo_page' ),
				array( 'horsetools-customers-options', 'horsetools_customers_page' ),
				array( 'horsetools-tools-options', 'horsetools_tools_page' ),
				array( 'horsetools-accounts-options', 'horsetools_accounts_page' ),
			);
			$rendered = array();
			foreach ( $screens as $sc ) {
				$_GET['page'] = $sc[0];
				ob_start();
				call_user_func( $sc[1] );
				$h = ob_get_clean();
				ob_start();
				do_action( 'admin_footer' );
				$f = ob_get_clean();
				$rendered[] = array( 'slug' => $sc[0], 'html' => $h . "\n" . $f );
			}
			$audit = ht_e2e_t4_run_node(
				'const screens = ' . json_encode( $rendered ) . ";\n"
				. "const issues = [];\n"
				. "for (const s of screens) {\n"
				. "  const sb = createSandbox({ url: 'https://example.test/wp-admin/admin.php?page=' + s.slug, html: s.html });\n"
				. "  try {\n"
				. "    const doc = sb.env.document;\n"
				. "    const unclosed = domShim.findUnclosedTabs(doc);\n"
				. "    const dups = domShim.findDuplicateIds(doc);\n"
				. "    const untyped = domShim.findButtonsWithoutType(doc);\n"
				. "    if (unclosed.length) issues.push(s.slug + ':unclosed=' + unclosed.length);\n"
				. "    if (dups.length) issues.push(s.slug + ':dupIds=' + dups.map(d => d.id + '(' + d.count + ')').join(','));\n"
				. "    if (untyped.length) issues.push(s.slug + ':untyped=' + untyped.length);\n"
				. "  } finally { sb.cleanup(); }\n"
				. "}\n"
				. "console.log(JSON.stringify({ issues }));\n"
			);
			assert_same( array(), $audit['issues'], 'Grouped UI screens must have 0 unclosed tabs, 0 duplicate IDs, 0 untyped form buttons: ' . implode( ' | ', $audit['issues'] ) );
		},
	),
);
