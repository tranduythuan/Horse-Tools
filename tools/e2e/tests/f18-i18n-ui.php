<?php
/**
 * Horse Tools E2E — Feature F18: i18n Synchronization, Grouped Admin UI & Tooling Parity.
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven Tier 1 & Tier 2 tests.
 */

if ( ! function_exists( 'ht_e2e_f18_seed_post_type_labels' ) ) {
	/**
	 * Populate ->labels on wp-shim post_types so grouped admin screens using
	 * get_post_types(..., 'objects') render without undefined property notices.
	 */
	function ht_e2e_f18_seed_post_type_labels() {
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

if ( ! function_exists( 'ht_e2e_f18_collect_php_files' ) ) {
	/**
	 * Collect non-vendor PHP files in the plugin repository.
	 *
	 * @param bool $include_tools Whether to include tools/*.php.
	 * @return string[] Absolute normalized file paths sorted ascending.
	 */
	function ht_e2e_f18_collect_php_files( $include_tools = false ) {
		$root  = rtrim( str_replace( '\\', '/', HORSETOOLS_REPO_ROOT ), '/' );
		$skip  = $include_tools
			? '~/(link/(google-api|svg-sanitize)|node_modules)/~'
			: '~/(link/(google-api|svg-sanitize)|node_modules|tools)/~';
		$files = array();
		$it    = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $f ) {
			if ( ! $f->isFile() ) {
				continue;
			}
			$path = str_replace( '\\', '/', $f->getPathname() );
			if ( 'php' !== strtolower( $f->getExtension() ) ) {
				continue;
			}
			if ( preg_match( $skip, $path ) ) {
				continue;
			}
			$files[] = $path;
		}
		sort( $files );
		return $files;
	}
}

if ( ! function_exists( 'ht_e2e_f18_boot_all_modules' ) ) {
	/**
	 * Boot plugin with all 12 optional modules enabled and sync $GLOBALS['horsetools_*_options']
	 * before init/admin_menu so modal/modal.php loads every optional main/*.php partial
	 * just as WordPress does when including horse-tools.php at global scope.
	 */
	function ht_e2e_f18_boot_all_modules() {
		ht_e2e_boot_plugin(
			array(
				'context'     => array( 'is_admin' => true ),
				'woocommerce' => true,
				'fire_init'   => false,
				'fire_admin'  => false,
				'options'     => array(
					'horsetools_extend_settings' => array(
						'clean'     => 1,
						'redirect'  => 1,
						'index'     => 1,
						'toc'       => 1,
						'shortcode' => 1,
						'search'    => 1,
						'font'      => 1,
						'notify'    => 1,
						'ads'       => 1,
						'code'      => 1,
						'debug'     => 1,
						'export'    => 1,
					),
					'horsetools_settings'        => array(
						'speed'          => 1,
						'scuri'          => 1,
						'post'           => 1,
						'main'           => 1,
						'custom'         => 1,
						'chat'           => 1,
						'woo'            => 1,
						'user'           => 1,
						'mail'           => 1,
						'tool'           => 1,
						'track-contact1' => 1,
					),
				),
			)
		);

		$global_map = array(
			'horsetools_options'           => 'horsetools_settings',
			'horsetools_code_options'      => 'horsetools_code_settings',
			'horsetools_extend_options'    => 'horsetools_extend_settings',
			'horsetools_fontset_options'   => 'horsetools_fontset_settings',
			'horsetools_redirects_options' => 'horsetools_redirects_settings',
			'horsetools_gindex_options'    => 'horsetools_gindex_settings',
			'horsetools_toc_options'       => 'horsetools_toc_settings',
			'horsetools_ads_options'       => 'horsetools_ads_settings',
			'horsetools_notify_options'    => 'horsetools_notify_settings',
			'horsetools_shortcode_options' => 'horsetools_shortcode_settings',
			'horsetools_search_options'    => 'horsetools_search_settings',
			'horsetools_debug_options'     => 'horsetools_debug_settings',
			'horsetools_clean_options'     => 'horsetools_clean_settings',
			'horsetools_font_options'      => 'horsetools_font_settings',
		);
		foreach ( $global_map as $gvar => $opt ) {
			$val              = get_option( $opt, array() );
			$GLOBALS[ $gvar ] = is_array( $val ) ? $val : array();
		}

		// Re-run modal.php module includes if any admin-only modules depended on globals,
		// then fire standard lifecycle hooks.
		do_action( 'plugins_loaded' );
		do_action( 'init' );
		do_action( 'admin_menu' );
		do_action( 'admin_init' );
	}
}

if ( ! function_exists( 'ht_e2e_f18_strip_scripts_styles' ) ) {
	function ht_e2e_f18_strip_scripts_styles( $html ) {
		$html = preg_replace( '~<script\b[^>]*>.*?</script>~is', '', (string) $html );
		$html = preg_replace( '~<style\b[^>]*>.*?</style>~is', '', (string) $html );
		return (string) $html;
	}
}

if ( ! function_exists( 'ht_e2e_f18_find_duplicate_ids' ) ) {
	/**
	 * Extract duplicate HTML id="..." attributes from rendered markup,
	 * ignoring data-*-id attributes and script/style blocks.
	 *
	 * @param string $html
	 * @return array<string,int>
	 */
	function ht_e2e_f18_find_duplicate_ids( $html ) {
		$clean = ht_e2e_f18_strip_scripts_styles( $html );
		$ids   = array();
		if ( preg_match_all( '~(?<![a-zA-Z0-9_-])id\s*=\s*(?:"([^"]+)"|\'([^\']+)\')~i', $clean, $m ) ) {
			foreach ( $m[1] as $idx => $val ) {
				$id = '' !== $val ? $val : $m[2][ $idx ];
				if ( '' !== $id ) {
					$ids[] = $id;
				}
			}
		}
		$counts = array_count_values( $ids );
		$dups   = array();
		foreach ( $counts as $id => $cnt ) {
			if ( $cnt > 1 ) {
				$dups[ $id ] = $cnt;
			}
		}
		return $dups;
	}
}

if ( ! function_exists( 'ht_e2e_f18_find_untyped_buttons' ) ) {
	/**
	 * Find <button> elements inside <form> blocks lacking an explicit type attribute.
	 *
	 * @param string $html
	 * @return string[]
	 */
	function ht_e2e_f18_find_untyped_buttons( $html ) {
		$clean   = ht_e2e_f18_strip_scripts_styles( $html );
		$untyped = array();
		if ( preg_match_all( '~<form\b[^>]*>.*?</form>~is', $clean, $forms ) ) {
			foreach ( $forms[0] as $form_html ) {
				if ( preg_match_all( '~<button\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>~is', $form_html, $btns ) ) {
					foreach ( $btns[1] as $idx => $attrs ) {
						if ( ! preg_match( '~(?<![a-zA-Z0-9_-])type\s*=\s*(?:"(?:button|submit|reset)"|\'(?:button|submit|reset)\'|(?:button|submit|reset))~i', $attrs ) ) {
							$untyped[] = trim( $btns[0][ $idx ] );
						}
					}
				}
			}
		}
		return $untyped;
	}
}

if ( ! function_exists( 'ht_e2e_f18_run_cli' ) ) {
	/**
	 * Run a PHP CLI command cleanly on Windows & POSIX.
	 *
	 * @param string[] $args
	 * @return array{exit:int,stdout:string,stderr:string}
	 */
	function ht_e2e_f18_run_cli( array $args ) {
		$php  = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
		$q    = function ( $s ) {
			if ( DIRECTORY_SEPARATOR === '\\' ) {
				$s = (string) $s;
				if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
					return $s;
				}
				return '"' . str_replace( '"', '\"', $s ) . '"';
			}
			return escapeshellarg( (string) $s );
		};
		$parts = array( $q( $php ) );
		foreach ( $args as $a ) {
			$parts[] = $q( $a );
		}
		$cmd  = implode( ' ', $parts );
		$opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
		$proc = proc_open(
			$cmd,
			array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes,
			HORSETOOLS_REPO_ROOT,
			null,
			$opts
		);
		if ( ! is_resource( $proc ) ) {
			return array( 'exit' => 1, 'stdout' => '', 'stderr' => 'proc_open failed' );
		}
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $proc );
		return array( 'exit' => (int) $code, 'stdout' => $stdout, 'stderr' => $stderr );
	}
}

if ( ! function_exists( 'ht_e2e_f18_scan_i18n_calls' ) ) {
	/**
	 * Tokenize all non-vendor plugin PHP files and inspect every WordPress i18n call.
	 *
	 * @return array{total:int,bad_domains:string[],js_concat:string[]}
	 */
	function ht_e2e_f18_scan_i18n_calls() {
		$domain_idx = array(
			'__'         => 1,
			'_e'         => 1,
			'esc_html__' => 1,
			'esc_html_e' => 1,
			'esc_attr__' => 1,
			'esc_attr_e' => 1,
			'_x'         => 2,
			'esc_html_x' => 2,
			'esc_attr_x' => 2,
			'_ex'        => 2,
			'_n'         => 3,
			'_nx'        => 4,
		);
		$plural_fns = array( '_n' => true, '_nx' => true );

		$root        = rtrim( str_replace( '\\', '/', HORSETOOLS_REPO_ROOT ), '/' );
		$files       = ht_e2e_f18_collect_php_files( false );
		$total       = 0;
		$bad_domains = array();
		$js_concat   = array();

		$extract_literal = function ( array $tk_list ) {
			if ( empty( $tk_list ) ) {
				return array( false, '' );
			}
			$val   = '';
			$plain = true;
			$has_s = false;
			foreach ( $tk_list as $tk ) {
				if ( is_array( $tk ) && T_CONSTANT_ENCAPSED_STRING === $tk[0] ) {
					$lit    = $tk[1];
					$quote  = $lit[0];
					$body   = substr( $lit, 1, -1 );
					$body   = ( "'" === $quote )
						? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $body )
						: stripcslashes( $body );
					$val   .= $body;
					$has_s  = true;
				} elseif ( is_array( $tk ) && in_array( $tk[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					continue;
				} elseif ( '.' === $tk ) {
					continue;
				} else {
					$plain = false;
				}
			}
			return array( $plain && $has_s, $val );
		};

		foreach ( $files as $file ) {
			$rel    = ltrim( str_replace( $root, '', $file ), '/' );
			$tokens = token_get_all( file_get_contents( $file ) );
			$cnt    = count( $tokens );

			for ( $i = 0; $i < $cnt; $i++ ) {
				$t = $tokens[ $i ];
				if ( ! is_array( $t ) || T_STRING !== $t[0] ) {
					continue;
				}
				$fn = $t[1];
				if ( ! isset( $domain_idx[ $fn ] ) ) {
					continue;
				}
				// Skip method calls, static calls, or function declarations.
				for ( $b = $i - 1; $b >= 0 && is_array( $tokens[ $b ] ) && T_WHITESPACE === $tokens[ $b ][0]; $b-- ) {
				}
				if ( $b >= 0 && is_array( $tokens[ $b ] ) && in_array( $tokens[ $b ][0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true ) ) {
					continue;
				}
				for ( $j = $i + 1; $j < $cnt && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0]; $j++ ) {
				}
				if ( $j >= $cnt || '(' !== $tokens[ $j ] ) {
					continue;
				}

				$args  = array();
				$depth = 0;
				$cur   = array();
				for ( $k = $j; $k < $cnt; $k++ ) {
					$tk = $tokens[ $k ];
					if ( '(' === $tk ) {
						$depth++;
						if ( 1 === $depth ) {
							continue;
						}
					}
					if ( ')' === $tk ) {
						$depth--;
						if ( 0 === $depth ) {
							$args[] = $cur;
							break;
						}
					}
					if ( 1 === $depth && ',' === $tk ) {
						$args[] = $cur;
						$cur    = array();
						continue;
					}
					if ( $depth >= 1 ) {
						$cur[] = $tk;
					}
				}

				$total++;
				$line = (int) $t[2];
				$d_i  = $domain_idx[ $fn ];

				// 1. Text-domain parity check.
				if ( ! isset( $args[ $d_i ] ) ) {
					$bad_domains[] = "{$rel}:{$line} {$fn}() missing text-domain argument";
				} else {
					list( $is_plain, $dom_val ) = $extract_literal( $args[ $d_i ] );
					if ( ! $is_plain || 'horse-tools' !== $dom_val ) {
						$shown         = $is_plain ? "'{$dom_val}'" : '<non-literal>';
						$bad_domains[] = "{$rel}:{$line} {$fn}() domain={$shown}";
					}
				}

				// 2. Dynamic / JS concatenation inside msgid / msgid_plural check.
				$msg_indices = isset( $plural_fns[ $fn ] ) ? array( 0, 1 ) : array( 0 );
				foreach ( $msg_indices as $m_i ) {
					if ( ! isset( $args[ $m_i ] ) ) {
						$js_concat[] = "{$rel}:{$line} {$fn}() missing string arg #{$m_i}";
						continue;
					}
					list( $m_plain, $m_val ) = $extract_literal( $args[ $m_i ] );
					if ( ! $m_plain ) {
						$js_concat[] = "{$rel}:{$line} {$fn}() non-static PHP expression in translation string";
					} elseif (
						preg_match( "/['\"]\\s*\\+\\s*[A-Za-z_\$]/", $m_val )
						|| preg_match( "/[A-Za-z_\$]\\s*\\+\\s*['\"]/", $m_val )
					) {
						$js_concat[] = "{$rel}:{$line} {$fn}() JS concatenation inside string: {$m_val}";
					}
				}
			}
		}

		return array(
			'total'       => $total,
			'bad_domains' => $bad_domains,
			'js_concat'   => $js_concat,
		);
	}
}

return array(
	// =========================================================================
	// TIER 1 — HAPPY-PATH FUNCTIONAL E2E
	// =========================================================================
	array(
		'id'      => 'F18-T1-01',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'Language switcher UI options align with horsetools_load_textdomain() and shipped .mo files',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'lang' => 'Việt Nam' ),
					),
				)
			);

			ob_start();
			include HORSETOOLS_DIR . 'main/page/ht-setting.php';
			$html = ob_get_clean();

			assert_contains( 'id="horsetools-lang"', $html, 'Language select rendered' );
			assert_contains( 'name="horsetools_settings[lang]"', $html, 'Language option name preserved' );
			foreach ( array( 'Automatic', 'English', 'Việt Nam', 'Indonesia' ) as $opt ) {
				assert_contains( 'value="' . $opt . '"', $html, "Language option '{$opt}' present in ht-setting.php" );
			}
			assert_matches( '~<option value="Việt Nam"[^>]*selected~', $html, 'Selected language is marked selected' );

			// Verify horsetools_load_textdomain() behavior for all 4 switcher choices.
			$r_en = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array( 'lang' => 'English' ) ),
				),
				'return $GLOBALS["ht_e2e_state"]["loaded_textdomains"];'
			);
			assert_false( isset( $r_en['result']['horse-tools'] ), 'English choice must not load external .mo file' );

			$r_vi = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array( 'lang' => 'Việt Nam' ) ),
				),
				'return $GLOBALS["ht_e2e_state"]["loaded_textdomains"];'
			);
			assert_array_has_key( 'horse-tools', $r_vi['result'] );
			assert_contains( 'lang/horse-tools-vi.mo', $r_vi['result']['horse-tools'] );
			assert_true( file_exists( $r_vi['result']['horse-tools'] ), 'horse-tools-vi.mo must exist' );

			$r_id = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array( 'lang' => 'Indonesia' ) ),
				),
				'return $GLOBALS["ht_e2e_state"]["loaded_textdomains"];'
			);
			assert_array_has_key( 'horse-tools', $r_id['result'] );
			assert_contains( 'lang/horse-tools-id_ID.mo', $r_id['result']['horse-tools'] );
			assert_true( file_exists( $r_id['result']['horse-tools'] ), 'horse-tools-id_ID.mo must exist' );

			$r_auto = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_settings' => array( 'lang' => 'Automatic' ) ),
				),
				'return $GLOBALS["ht_e2e_state"]["loaded_textdomains"];'
			);
			assert_array_has_key( 'horse-tools', $r_auto['result'] );
			assert_contains( '/lang/', $r_auto['result']['horse-tools'] );

			// All 12 shipped locale .po and .mo files exist in lang/.
			$locales = array( 'ar', 'de_DE', 'es_ES', 'fr_FR', 'hi_IN', 'id_ID', 'ja', 'pt_BR', 'ru_RU', 'th', 'vi', 'zh_CN' );
			foreach ( $locales as $loc ) {
				assert_true( is_readable( HORSETOOLS_DIR . "lang/horse-tools-{$loc}.po" ), "Missing .po for {$loc}" );
				assert_true( is_readable( HORSETOOLS_DIR . "lang/horse-tools-{$loc}.mo" ), "Missing .mo for {$loc}" );
			}
		},
	),
	array(
		'id'      => 'F18-T1-02',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'tools/po-lib.php handles multiline .po roundtrip and shipped .mo binaries match .po translation counts',
		'fn'      => function () {
			ht_e2e_reset_wp();
			require_once HORSETOOLS_REPO_ROOT . '/tools/po-lib.php';

			$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			$po_path = $sandbox . '/test.po';
			$mo_path = $sandbox . '/test.mo';

			$po_content = implode(
				"\n",
				array(
					'msgid ""',
					'msgstr ""',
					'"Content-Type: text/plain; charset=UTF-8\n"',
					'',
					'msgid "Save"',
					'msgstr "Lưu"',
					'',
					'msgid ""',
					'"First line\n"',
					'"Second \"quoted\" line"',
					'msgstr ""',
					'"Dòng một\n"',
					'"Dòng hai \"trích\""',
					'',
					'msgid "1 item"',
					'msgid_plural "%d items"',
					'msgstr[0] "1 mục"',
					'msgstr[1] "%d mục"',
					'',
					'msgid "Untranslated entry"',
					'msgstr ""',
					'',
				)
			);
			file_put_contents( $po_path, $po_content );

			$parsed = horsetools_read_po( $po_path );
			assert_false( isset( $parsed[''] ), 'Header empty msgid must be dropped' );
			assert_same( 'Lưu', $parsed['Save'] );
			assert_same( "Dòng một\nDòng hai \"trích\"", $parsed["First line\nSecond \"quoted\" line"] );
			assert_same( '1 mục', $parsed['1 item'] );
			assert_same( '', $parsed['Untranslated entry'] );

			// horsetools_append_po skips already-translated entries and adds new ones.
			$added = horsetools_append_po(
				$po_path,
				array(
					'Save'     => 'Should not duplicate',
					'New item' => 'Mục mới',
				)
			);
			assert_same( 1, $added );
			$parsed2 = horsetools_read_po( $po_path );
			assert_same( 'Lưu', $parsed2['Save'] );
			assert_same( 'Mục mới', $parsed2['New item'] );

			$written_count = horsetools_write_mo( $mo_path, $parsed2, 'Content-Type: text/plain; charset=UTF-8\n' );
			assert_same( 5, $written_count, '4 non-empty translations + 1 header = 5 MO entries' );

			$head = unpack( 'Vmagic/Vrev/Vcount/VorigOff/VtransOff/VhashSz/VhashOff', file_get_contents( $mo_path, false, null, 0, 28 ) );
			assert_same( 0x950412de, (int) $head['magic'], 'MO magic must be little-endian 0x950412de' );
			assert_same( 0, (int) $head['rev'] );
			assert_same( 5, (int) $head['count'] );

			// Verify all 12 shipped .mo binaries match their .po non-empty translation count.
			$po_files = glob( HORSETOOLS_REPO_ROOT . '/lang/horse-tools-*.po' );
			assert_count( 12, $po_files, 'Must have 12 locale .po files' );
			foreach ( $po_files as $shipped_po ) {
				$shipped_mo = preg_replace( '~\.po$~', '.mo', $shipped_po );
				assert_true( is_readable( $shipped_mo ), 'Compiled .mo missing for ' . basename( $shipped_po ) );
				$entries    = horsetools_read_po( $shipped_po );
				$translated = 0;
				foreach ( $entries as $msgstr ) {
					if ( '' !== $msgstr ) {
						$translated++;
					}
				}
				$mo_head = unpack( 'Vmagic/Vrev/Vcount', file_get_contents( $shipped_mo, false, null, 0, 12 ) );
				assert_same( 0x950412de, (int) $mo_head['magic'], 'Invalid magic in ' . basename( $shipped_mo ) );
				assert_same( $translated + 1, (int) $mo_head['count'], 'MO entry count stale for ' . basename( $shipped_mo ) );
			}
		},
	),
	array(
		'id'      => 'F18-T1-03',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'main/group.php defuses nested tabs, survives Throwable in section, and separates raw tabs outside form',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'   => array( 'is_admin' => true ),
					'fire_init' => false,
					'options'   => array(
						'horsetools_extend_settings' => array( 'export' => 1, 'shortcode' => 1 ),
					),
				)
			);
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
			do_action( 'plugins_loaded' );
			do_action( 'init' );

			// 1. horsetools_group_defuse_tabs() turns nested .sotab-box.htbox into .ht-subsection and strips display:none.
			$nested = '<div class="sotab-box htbox" id="inner1" style="display:none;color:red">A</div>'
				. '<div id="inner2" class="htbox sotab-box" style="display: none">B</div>'
				. '<div class="keep-me" style="display:none">C</div>';
			$defused = horsetools_group_defuse_tabs( $nested );
			assert_not_contains( 'sotab-box', $defused );
			assert_not_contains( 'htbox', $defused );
			assert_contains( 'class="ht-subsection ht-subsection" id="inner1" style="color:red"', $defused );
			assert_contains( 'id="inner2" class="ht-subsection ht-subsection" style=""', $defused );
			assert_contains( '<div class="keep-me" style="display:none">C</div>', $defused, 'Non-tab divs stay untouched' );

			// 2. Throwable inside one section does not break sibling tabs or the Save button.
			$throw_once = function ( $pre ) {
				static $fired = false;
				if ( ! $fired ) {
					$fired = true;
					throw new RuntimeException( 'E2E simulated section failure' );
				}
				return $pre;
			};
			add_filter( 'pre_option_horsetools_settings', $throw_once );
			ob_start();
			horsetools_group_render(
				array(
					'tl-tab2' => array(
						'label' => 'Plugin settings',
						'icon'  => 'ti-settings',
						'files' => array( 'main/page/ht-setting.php' ),
					),
					'tl-tab1' => array(
						'label' => 'Admin tools',
						'icon'  => 'ti-tools',
						'files' => array( 'main/page/3tool.php' ),
					),
				)
			);
			$resilient_html = ob_get_clean();
			remove_filter( 'pre_option_horsetools_settings', $throw_once );
			assert_contains( 'This section could not be displayed. The rest of the screen still works.', $resilient_html );
			assert_contains( 'E2E simulated section failure', $resilient_html );
			assert_contains( 'id="tl-tab1"', $resilient_html, 'Sibling tab still rendered after earlier section threw' );
			assert_contains( 'SAVE CONTENT', $resilient_html, 'Submit button still rendered' );
			assert_contains( 'id="ht-save-fast"', $resilient_html, 'Floating save button still rendered' );

			// 3. 'raw' => true tabs render outside the main admin-post.php form (no nested <form>).
			ob_start();
			horsetools_tools_page();
			$tools_html = ob_get_clean();
			$form_end   = strpos( $tools_html, 'action="https://example.test/wp-admin/admin-post.php"' );
			assert_true( false !== $form_end, 'Main admin-post form rendered' );
			assert_contains( '<input type="hidden" name="action" value="horsetools_save">', $tools_html, 'Hidden horsetools_save action rendered' );
			$close_form = strpos( $tools_html, '</form>', $form_end );
			assert_true( false !== $close_form );
			$raw_pos = strpos( $tools_html, 'id="tl-tab9"' );
			assert_true( false !== $raw_pos && $raw_pos > $close_form, 'Raw backup tab must render after closing </form>' );
		},
	),
	array(
		'id'      => 'F18-T1-04',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'Overview horsetools_groups() and submenu ordering horsetools_group_sort_menu() work cleanly',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'fire_init'  => true,
					'fire_admin' => false,
				)
			);

			// Add an extra plugin submenu item before admin_menu prio 999 runs to verify unknown items stay at end.
			add_action(
				'admin_menu',
				function () {
					add_submenu_page( 'horsetools-options', 'Extra Page', 'Extra Page', 'manage_options', 'horsetools-extra-z' );
				},
				50
			);
			do_action( 'admin_menu' );
			do_action( 'admin_init' );

			$groups = horsetools_groups();
			assert_count( 8, $groups );
			foreach ( $groups as $slug => $meta ) {
				assert_true( 0 === strpos( $slug, 'horsetools-' ) );
				assert_true( ! empty( $meta['title'] ) && ! empty( $meta['icon'] ) && ! empty( $meta['desc'] ) );
			}

			global $submenu;
			$slugs = array();
			foreach ( $submenu['horsetools-options'] as $item ) {
				$slugs[] = $item[2];
			}
			$expected_prefix = array(
				'horsetools-options',
				'horsetools-speed-options',
				'horsetools-seo-options',
				'horsetools-security-options',
				'horsetools-links',
				'horsetools-content-options',
				'horsetools-display-options',
				'horsetools-customers-options',
				'horsetools-accounts-options',
				'horsetools-tools-options',
			);
			assert_same( $expected_prefix, array_slice( $slugs, 0, count( $expected_prefix ) ), 'Canonical grouped submenu order' );
			assert_contains( 'horsetools-extra-z', $slugs, 'Unknown submenu item preserved at end' );

			ob_start();
			horsetools_options_page();
			$overview = ob_get_clean();
			foreach ( array_keys( $groups ) as $slug ) {
				assert_contains( 'page=' . $slug, $overview, "Overview card links to {$slug}" );
			}
		},
	),
	array(
		'id'      => 'F18-T1-05',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'PHP syntax check (php -l) passes across all non-vendor plugin and tooling PHP files',
		'fn'      => function () {
			$files = ht_e2e_f18_collect_php_files( true );
			assert_true( count( $files ) > 150, 'Expected > 150 PHP files in plugin + tools' );

			$failures = array();
			$php_bin  = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
			$root     = rtrim( str_replace( '\\', '/', HORSETOOLS_REPO_ROOT ), '/' );

			foreach ( $files as $file ) {
				// Per PROJECT.md #5, only skip inc/media.php if running PHP < 7.4 AND it uses 7.4+ syntax.
				$res = ht_e2e_f18_run_cli( array( '-l', $file ) );
				if ( 0 !== $res['exit'] ) {
					$rel        = ltrim( str_replace( $root, '', $file ), '/' );
					$failures[] = $rel . ': ' . trim( $res['stdout'] . ' ' . $res['stderr'] );
				}
			}

			assert_same( array(), $failures, 'PHP -l syntax failures detected (' . count( $failures ) . ')' );
		},
	),
	array(
		'id'      => 'F18-T1-06',
		'tier'    => 1,
		'feature' => 'F18',
		'name'    => 'All 9 admin screens render cleanly with valid httab() targets and zero nested .sotab-box panes',
		'fn'      => function () {
			ht_e2e_f18_boot_all_modules();
			ht_e2e_f18_seed_post_type_labels();

			$screens = array(
				'overview'  => 'horsetools_options_page',
				'speed'     => 'horsetools_speed_page',
				'seo'       => 'horsetools_seo_page',
				'security'  => 'horsetools_security_page',
				'content'   => 'horsetools_content_page',
				'display'   => 'horsetools_display_page',
				'customers' => 'horsetools_customers_page',
				'accounts'  => 'horsetools_accounts_page',
				'tools'     => 'horsetools_tools_page',
			);

			foreach ( $screens as $key => $fn ) {
				ob_start();
				call_user_func( $fn );
				$html = ob_get_clean();

				assert_contains( 'class="wrap ht-wrap"', $html, "{$key} screen missing .ht-wrap" );
				assert_contains( 'class="ht-menu"', $html, "{$key} screen missing .ht-menu" );
				assert_contains( 'class="ht-sidebar"', $html, "{$key} screen missing .ht-sidebar" );

				// Every .sotab button must point to an existing tab pane ID.
				$clean = ht_e2e_f18_strip_scripts_styles( $html );
				$found = preg_match_all( '~httab\s*\(\s*event\s*,\s*(?:\'|&#039;|&apos;)([A-Za-z0-9_-]+)(?:\'|&#039;|&apos;)\s*\)~', $clean, $tm );
				assert_true( $found > 0, "{$key} screen must have at least one .sotab tab button" );
				foreach ( $tm[1] as $target_id ) {
					assert_matches(
						'~(?<![a-zA-Z0-9_-])id\s*=\s*(?:"' . preg_quote( $target_id, '~' ) . '"|\'' . preg_quote( $target_id, '~' ) . '\')~',
						$clean,
						"{$key} screen missing target pane #{$target_id}"
					);
				}

				// Verify zero nested .sotab-box panels remain inside any .sotab-box (via DOMDocument).
				if ( class_exists( 'DOMDocument' ) ) {
					$dom = new DOMDocument();
					$prev = libxml_use_internal_errors( true );
					$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $clean );
					libxml_clear_errors();
					libxml_use_internal_errors( $prev );
					$xp     = new DOMXPath( $dom );
					$nested = $xp->query( '//*[contains(concat(" ", normalize-space(@class), " "), " sotab-box ")]//*[contains(concat(" ", normalize-space(@class), " "), " sotab-box ")]' );
					assert_same( 0, $nested ? $nested->length : 0, "{$key} screen must have zero nested .sotab-box panes" );
				}
			}
		},
	),

	// =========================================================================
	// TIER 2 — BOUNDARY, SECURITY, CONTRACT PARITY & ERROR HANDLING
	// =========================================================================
	array(
		'id'      => 'F18-T2-01',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => 'Text-domain parity: every i18n call in non-vendor plugin PHP uses literal "horse-tools"',
		'fn'      => function () {
			$scan = ht_e2e_f18_scan_i18n_calls();
			assert_true( $scan['total'] > 1000, 'Expected > 1000 i18n calls across plugin' );
			assert_same(
				array(),
				$scan['bad_domains'],
				'Non-"horse-tools" text domains found: ' . implode( '; ', $scan['bad_domains'] )
			);
		},
	),
	array(
		'id'      => 'F18-T2-02',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => 'Zero JS variable concatenation or dynamic PHP expressions inside __()/_e() translation strings',
		'fn'      => function () {
			$scan = ht_e2e_f18_scan_i18n_calls();
			assert_true( $scan['total'] > 1000 );
			assert_same(
				array(),
				$scan['js_concat'],
				'JS concatenation / dynamic expressions inside translation calls: ' . implode( '; ', $scan['js_concat'] )
			);
		},
	),
	array(
		'id'      => 'F18-T2-03',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => '.pot / .po / .mo translation parity: tools/check-translations.php and tools/i18n-status.php report zero missing',
		'fn'      => function () {
			$check = ht_e2e_f18_run_cli( array( HORSETOOLS_REPO_ROOT . '/tools/check-translations.php', '--count' ) );
			$status = ht_e2e_f18_run_cli( array( HORSETOOLS_REPO_ROOT . '/tools/i18n-status.php' ) );

			assert_same(
				0,
				$check['exit'],
				'tools/check-translations.php --count exited ' . $check['exit'] . ' (missing=' . trim( $check['stdout'] ) . ')'
			);
			assert_same( '0', trim( $check['stdout'] ), 'check-translations.php must report 0 missing strings' );

			assert_same( 0, $status['exit'], 'tools/i18n-status.php failed: ' . $status['stderr'] );
			assert_contains( 'Template:', $status['stdout'] );
			$lines = explode( "\n", $status['stdout'] );
			$incomplete = array();
			foreach ( $lines as $line ) {
				if ( preg_match( '~^(horse-tools-[^\s]+\.po)\s+\d+%\s+\(\d+\s+translated,\s+(\d+)\s+missing\)~', trim( $line ), $m ) ) {
					if ( (int) $m[2] > 0 ) {
						$incomplete[] = $m[1] . ' (' . $m[2] . ' missing)';
					}
				}
			}
			assert_same( array(), $incomplete, 'Incomplete .po files against .pot: ' . implode( ', ', $incomplete ) );
		},
	),
	array(
		'id'      => 'F18-T2-04',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => 'All grouped admin screens have zero duplicate DOM IDs',
		'fn'      => function () {
			ht_e2e_f18_boot_all_modules();
			ht_e2e_f18_seed_post_type_labels();

			$screens = array(
				'overview'  => 'horsetools_options_page',
				'speed'     => 'horsetools_speed_page',
				'seo'       => 'horsetools_seo_page',
				'security'  => 'horsetools_security_page',
				'content'   => 'horsetools_content_page',
				'display'   => 'horsetools_display_page',
				'customers' => 'horsetools_customers_page',
				'accounts'  => 'horsetools_accounts_page',
				'tools'     => 'horsetools_tools_page',
			);

			$all_dups = array();
			foreach ( $screens as $name => $fn ) {
				ob_start();
				call_user_func( $fn );
				$html = ob_get_clean();
				$dups = ht_e2e_f18_find_duplicate_ids( $html );
				if ( ! empty( $dups ) ) {
					$parts = array();
					foreach ( $dups as $id => $cnt ) {
						$parts[] = "{$id}({$cnt}x)";
					}
					$all_dups[] = "{$name}: " . implode( ', ', $parts );
				}
			}

			assert_same( array(), $all_dups, 'Duplicate DOM IDs on grouped screens: ' . implode( ' | ', $all_dups ) );
		},
	),
	array(
		'id'      => 'F18-T2-05',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => 'All <button> elements inside admin forms declare explicit type="button|submit|reset"',
		'fn'      => function () {
			ht_e2e_f18_boot_all_modules();
			ht_e2e_f18_seed_post_type_labels();

			$screens = array(
				'speed'     => 'horsetools_speed_page',
				'seo'       => 'horsetools_seo_page',
				'security'  => 'horsetools_security_page',
				'content'   => 'horsetools_content_page',
				'display'   => 'horsetools_display_page',
				'customers' => 'horsetools_customers_page',
				'accounts'  => 'horsetools_accounts_page',
				'tools'     => 'horsetools_tools_page',
			);

			$violations = array();
			foreach ( $screens as $name => $fn ) {
				ob_start();
				call_user_func( $fn );
				$html    = ob_get_clean();
				$untyped = ht_e2e_f18_find_untyped_buttons( $html );
				if ( ! empty( $untyped ) ) {
					$violations[] = "{$name} (" . count( $untyped ) . '): ' . implode( '; ', $untyped );
				}
			}

			assert_same( array(), $violations, 'Untyped <button> elements inside forms: ' . implode( ' | ', $violations ) );
		},
	),
	array(
		'id'      => 'F18-T2-06',
		'tier'    => 2,
		'feature' => 'F18',
		'name'    => 'Legacy screen redirect (admin_page_access_denied) enforces manage_options and ignores unknown slugs',
		'fn'      => function () {
			ht_e2e_boot_plugin( array( 'context' => array( 'is_admin' => true ) ) );

			$moved = array(
				'horsetools-redirects-options' => 'horsetools-seo-options',
				'horsetools-gindex-options'    => 'horsetools-seo-options',
				'horsetools-toc-options'       => 'horsetools-seo-options',
				'horsetools-search-options'    => 'horsetools-display-options',
				'horsetools-notify-options'    => 'horsetools-customers-options',
				'horsetools-ads-options'       => 'horsetools-customers-options',
				'horsetools-code-options'      => 'horsetools-tools-options',
				'horsetools-debug-options'     => 'horsetools-tools-options',
				'horsetools-clean-options'     => 'horsetools-speed-options',
				'horsetools-shortcode-options' => 'horsetools-content-options',
				'horsetools-tables'            => 'horsetools-content-options',
				'horsetools-font-options'      => 'horsetools-display-options',
				'horsetools-export-options'    => 'horsetools-tools-options',
			);

			foreach ( $moved as $old => $new ) {
				$_GET['page'] = $old;
				$caught       = assert_throws(
					'HtE2ERedirectException',
					function () {
						do_action( 'admin_page_access_denied' );
					},
					"Admin legacy slug {$old} must redirect"
				);
				assert_contains( 'admin.php?page=' . $new, $caught->location );
			}

			// Unknown slug must NOT redirect.
			$_GET['page'] = 'horsetools-unknown-slug';
			do_action( 'admin_page_access_denied' );

			// Non-admin subscriber must NOT be redirected.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f18', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$_GET['page'] = 'horsetools-code-options';
			do_action( 'admin_page_access_denied' );
			assert_true( true, 'Subscriber and unknown slug do not trigger legacy redirect' );
		},
	),
);
