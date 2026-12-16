<?php
/**
 * Horse Tools E2E — Feature F01: Core Shell, Registry, Save/Merge, Sanitize,
 * HTTP/SSRF, Salt, Update, Legacy Migration & Uninstall.
 */

if ( ! function_exists( 'delete_site_transient' ) ) {
	function delete_site_transient( $transient ) {
		unset( $GLOBALS['ht_e2e_state']['site_transients'][ $transient ] );
		return true;
	}
}

if ( ! function_exists( 'ht_e2e_preload_svg_sanitize' ) ) {
	/**
	 * On PHP < 8.1.0, preload link/svg-sanitize/vendor/autoload.php inside
	 * try/catch (RuntimeException) so Composer's platform_check.php does not
	 * abort execution, and register Composer's ClassLoader for the real
	 * \enshrined\svgSanitize\Sanitizer classes (all PHP 7.3.4 syntax clean).
	 */
	function ht_e2e_preload_svg_sanitize() {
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
			// Expected on PHP < 8.1.0: platform_check.php throws after autoload.php
			// is marked included in get_included_files().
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

return array(
	/* =====================================================================
	 * Tier 1 — Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F01-T1-01',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'Legacy foxtool_* activation migration sanitizes blobs and preserves existing horsetools_* options',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'foxtool_settings' => array(
							'speed'               => '1',
							'speed-delay-timeout' => '999',
							'custom_note'         => '<script>alert(1)</script>Safe Note',
						),
						'foxtool_code_settings' => array(
							'code1' => 'body { color: #111; }',
						),
						'foxtool_toc_settings' => array(
							'toc1' => 'legacy-should-skip',
						),
						'horsetools_toc_settings' => array(
							'toc1' => 'existing-value',
						),
					),
				)
			);

			horsetools_activation();

			$migrated_main = get_option( 'horsetools_settings' );
			assert_true( is_array( $migrated_main ), 'horsetools_settings created from foxtool_settings' );
			assert_same( '1', $migrated_main['speed'], 'Speed toggle migrated' );
			assert_same( '60', $migrated_main['speed-delay-timeout'], 'Migrated number clamped by sanitizer' );
			assert_same( 'Safe Note', $migrated_main['custom_note'], 'Migrated plain text sanitized' );

			$migrated_code = get_option( 'horsetools_code_settings' );
			assert_same( 'body { color: #111; }', $migrated_code['code1'], 'Raw CSS key preserved for admin' );

			$preserved_toc = get_option( 'horsetools_toc_settings' );
			assert_same( 'existing-value', $preserved_toc['toc1'], 'Existing horsetools_toc_settings must not be overwritten' );
		},
	),
	array(
		'id'      => 'F01-T1-02',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'admin_post horsetools_save merges multi-option scopes, unslashes quotes, and flushes horsetools_opt cache',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					),
					'options' => array(
						'horsetools_settings' => array(
							'speed-off1' => '1',
							'seo-old'    => '1',
						),
						'horsetools_toc_settings' => array(
							'toc1'   => '0',
							'toc-bg' => '#ffffff',
						),
						'horsetools_code_settings' => array(),
					),
				)
			);

			// Prime horsetools_opt() request cache before saving.
			assert_same( '1', horsetools_opt( 'main', 'speed-off1' ) );
			assert_same( '0', horsetools_opt( 'toc', 'toc1' ) );

			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'_wp_http_referer'    => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					'horsetools_settings' => array(
						'__ht_scope' => 'seo-old,seo-new',
						'seo-new'    => '1',
					),
					'horsetools_toc_settings' => array(
						'__ht_scope' => 'toc1',
						'toc1'       => '1',
					),
					'horsetools_code_settings' => array(
						'code1' => wp_slash( 'body { font-family: "Inter", sans-serif; }' ),
					),
				)
			);

			assert_redirected( $resp, 'settings-updated=true', 302 );

			assert_same( '1', horsetools_opt( 'main', 'speed-off1' ), 'Sibling key outside scope must survive' );
			assert_same( '1', horsetools_opt( 'main', 'seo-new' ), 'Submitted scoped key must be saved' );
			assert_same( null, horsetools_opt( 'main', 'seo-old', null ), 'Unchecked key in scope must be removed' );
			assert_same( '1', horsetools_opt( 'toc', 'toc1' ), 'Cache invalidated on updated_option' );
			assert_same( '#ffffff', horsetools_opt( 'toc', 'toc-bg' ), 'Sibling TOC key outside scope preserved' );
			assert_same( 'body { font-family: "Inter", sans-serif; }', horsetools_opt( 'code', 'code1' ), 'Quotes unslashed on admin_post save' );
		},
	),
	array(
		'id'      => 'F01-T1-03',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'Export payload, JSON/base64 import parse, diff, apply, additive presets, and one-click undo roundtrip',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'   => array( 'is_admin' => true ),
					'fire_init' => false,
					'options'   => array(
						'horsetools_extend_settings' => array( 'export' => 1 ),
						'horsetools_settings' => array(
							'custom-keep' => 'yes',
							'speed-off1'  => '0',
						),
						'horsetools_font_settings' => array(
							'font1' => 'uploads/horsetools-fonts/myfont.woff2',
						),
					),
				)
			);
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
			$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
			do_action( 'plugins_loaded' );
			do_action( 'init' );

			$payload = horsetools_export_payload();
			assert_same( 'horse-tools', $payload['_meta']['plugin'] );
			assert_array_has_key( 'horsetools_settings', $payload['settings'] );
			assert_false( array_key_exists( 'horsetools_font_settings', $payload['settings'] ), 'Local font registry excluded from export' );

			$parsed_env = horsetools_import_parse( wp_json_encode( $payload ) );
			assert_true( is_array( $parsed_env ) && isset( $parsed_env['horsetools_settings'] ) );

			// Legacy base64 format support.
			$legacy_raw = base64_encode(
				wp_json_encode(
					array(
						'tool' => array( 'speed' => '1', 'speed-off1' => '1' ),
						'toc'  => array( 'toc1' => '1' ),
					)
				)
			);
			$parsed_legacy = horsetools_import_parse( $legacy_raw );
			assert_same( '1', $parsed_legacy['horsetools_settings']['speed-off1'] );
			assert_same( '1', $parsed_legacy['horsetools_toc_settings']['toc1'] );

			$diff = horsetools_import_diff( $parsed_legacy );
			assert_same( 1, $diff['horsetools_settings']['added'] );
			assert_same( 1, $diff['horsetools_settings']['changed'] );
			assert_same( 1, $diff['horsetools_settings']['removed'] );

			$applied = horsetools_import_apply( $parsed_legacy );
			assert_contains( 'horsetools_settings', $applied );
			assert_true( false !== get_option( 'horsetools_config_backup', false ), 'Backup snapshot created' );
			assert_same( '1', get_option( 'horsetools_settings' )['speed-off1'] );

			// Undo restores exact pre-import state.
			assert_true( horsetools_import_undo() );
			assert_false( get_option( 'horsetools_config_backup', false ), 'Backup removed after undo' );
			$restored = get_option( 'horsetools_settings' );
			assert_same( 'yes', $restored['custom-keep'] );
			assert_same( '0', $restored['speed-off1'] );

			// Additive preset merge preserves custom-keep and enables performance defaults.
			$presets = horsetools_presets();
			$merged  = horsetools_preset_merged( $presets['performance'] );
			assert_same( 'yes', $merged['horsetools_settings']['custom-keep'], 'Preset merge must not drop existing keys' );
			assert_same( '1', $merged['horsetools_settings']['speed-delay1'] );
			horsetools_import_apply( $merged );
			assert_same( 'yes', horsetools_opt( 'main', 'custom-keep' ) );
			assert_same( '1', horsetools_opt( 'main', 'speed-zip1' ) );
			assert_true( horsetools_import_undo() );
			assert_same( '0', horsetools_opt( 'main', 'speed-off1' ) );
		},
	),
	array(
		'id'      => 'F01-T1-04',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'DB Inspector, plugin hiding migration, server htaccess state, and salt location notice',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'server'     => array( 'SERVER_SOFTWARE' => 'Apache/2.4.58 (Unix)' ),
					'get'        => array( 'page' => 'horsetools-options' ),
					'options'    => array(
						'horsetools_settings' => array( 'horsetools-pu1' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			// Server software & htaccess state.
			assert_same( 'honoured', horsetools_htaccess_state() );
			$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';
			assert_same( 'ignored', horsetools_htaccess_state() );
			$_SERVER['SERVER_SOFTWARE'] = 'Caddy/2.7';
			assert_same( 'ignored', horsetools_htaccess_state() );
			$_SERVER['SERVER_SOFTWARE'] = 'CustomEdge/1.0';
			assert_same( 'unknown', horsetools_htaccess_state() );

			// Housekeeping migrated ordinal horsetools-pu1 -> deterministic md5 hash.
			$saved = get_option( 'horsetools_settings' );
			$hash_key = 'horsetools-hp-' . md5( 'horse-tools/horse-tools.php' );
			assert_false( array_key_exists( 'horsetools-pu1', $saved ), 'Legacy ordinal key removed' );
			assert_same( 1, $saved[ $hash_key ], 'Deterministic hash key stored' );
			assert_same( HORSETOOLS_VERSION, get_option( 'horsetools_housekeeping' ) );

			// all_plugins filter hides plugin (reload global $horsetools_options as WP would next request).
			$GLOBALS['horsetools_options'] = $saved;
			$visible = apply_filters( 'all_plugins', get_plugins() );
			assert_false( isset( $visible['horse-tools/horse-tools.php'] ), 'Plugin hidden from all_plugins' );

			// DB Inspector output.
			ob_start();
			horsetools_display_db_info();
			$db_info = ob_get_clean();
			assert_contains( 'MariaDB', $db_info );

			ob_start();
			horsetools_display_wp_tables();
			$tables_html = ob_get_clean();
			assert_contains( 'wp_options', $tables_html );
			assert_contains( 'wp_posts', $tables_html );
			assert_not_same( '', horsetools_get_database_size() );

			// Salt location: default 'file', then 'db' triggers admin notice.
			assert_same( 'file', horsetools_salt_location() );
			update_site_option( 'auth_key', 'db_auth_key_value_123456' );
			update_site_option( 'auth_salt', 'db_auth_salt_value_123456' );
			assert_same( 'db', horsetools_salt_location() );

			ob_start();
			do_action( 'admin_notices' );
			$notice_html = ob_get_clean();
			assert_contains( 'ht-banner-bad', $notice_html );
			assert_contains( 'id="ht-salt-lines"', $notice_html );
			assert_contains( 'define( &#039;AUTH_KEY&#039;', $notice_html );
		},
	),
	array(
		'id'      => 'F01-T1-05',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'Self-updater fetches GitHub release manifest, injects update transient, provides plugins_api info, and validates package URL',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);

			$pkg_url = 'https://github.com/tranduythuan/Horse-Tools/releases/download/v1.4.0/horse-tools-1.4.0.zip';
			ht_e2e_mock_http(
				'https://github.com/tranduythuan/Horse-Tools/releases/latest/download/update.json',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'version' => 'v1.4.0',
							'package' => $pkg_url,
							'url'     => 'https://github.com/tranduythuan/Horse-Tools/releases/tag/v1.4.0',
							'notes'   => "Security fixes\nPerformance improvements",
						)
					),
				)
			);

			$transient = apply_filters( 'site_transient_update_plugins', (object) array() );
			assert_true( isset( $transient->response[ HORSETOOLS_BASE ] ), 'Update transient populated for newer version' );
			assert_same( '1.4.0', $transient->response[ HORSETOOLS_BASE ]->new_version );
			assert_same( $pkg_url, $transient->response[ HORSETOOLS_BASE ]->package );

			$info = apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => 'horse-tools' ) );
			assert_true( is_object( $info ) );
			assert_same( '1.4.0', $info->version );
			assert_contains( 'Security fixes', $info->sections['changelog'] );
			assert_true( horsetools_update_package_ok( $pkg_url ) );
		},
	),
	array(
		'id'      => 'F01-T1-06',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'uninstall.php removes all 14 settings options, internal options, CPTs, tables, metadata, crons, transients, and directories',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings'           => array( 'speed' => 1 ),
						'horsetools_code_settings'      => array( 'code1' => 'a{}' ),
						'horsetools_extend_settings'    => array( 'shortcode' => 1, 'redirect' => 1 ),
						'horsetools_fontset_settings'   => array( 'f' => 1 ),
						'horsetools_redirects_settings' => array( 'redi-404log' => 1 ),
						'horsetools_gindex_settings'    => array( 'g' => 1 ),
						'horsetools_toc_settings'       => array( 'toc1' => 1 ),
						'horsetools_ads_settings'       => array( 'a' => 1 ),
						'horsetools_notify_settings'    => array( 'n' => 1 ),
						'horsetools_shortcode_settings' => array( 's' => 1 ),
						'horsetools_search_settings'    => array( 's' => 1 ),
						'horsetools_debug_settings'     => array( 'd' => 1 ),
						'horsetools_font_settings'      => array( 'f' => 1 ),
						'horsetools_clean_settings'     => array( 'cron-revisions' => 'daily' ),
						'horsetools_config_backup'      => array( 'x' => 1 ),
						'horsetools_housekeeping'       => '1.3.50',
						'horsetools_server_software'    => 'apache',
					),
					'fire_admin' => true,
				)
			);
			update_option( 'horsetools_php_guard', 'test-guard-slug' );

			global $wpdb;
			// Create ht_snippet post + tag term, plus a normal post with plugin meta.
			$snip_id = wp_insert_post(
				array(
					'post_type'   => 'ht_snippet',
					'post_status' => 'publish',
					'post_title'  => 'Snippet to Uninstall',
					'meta_input'  => array( '_ht_on' => '1' ),
				)
			);
			wp_set_object_terms( $snip_id, array( 'uninstall-tag' ), 'ht_snippet_tag' );

			$normal_id = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_title'  => 'Keep Post',
					'meta_input'  => array(
						'_ht_faq_ld'    => '{}',
						'_ht_faq_stamp' => '123',
						'toc_status'    => '1',
					),
				)
			);

			// Usermeta written by avatar and 2FA modules.
			update_user_meta( 1, 'horsetoolspic', 'https://example.test/avatar.png' );
			update_user_meta( 1, '_horsetools_2fa_secret', 'JBSWY3DPEHPK3PXP' );

			// 404 table, transients, crons.
			dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}horsetools_404 (id bigint(20) NOT NULL)" );
			set_site_transient( 'horsetools_github_release', array( 'version' => '1.4.0' ), 3600 );
			set_transient( 'horsetools_temp_state', 'abc', 3600 );
			set_transient( 'ht_dns_abc', array(), 3600 );
			wp_schedule_event( time() + 3600, 'daily', 'horsetools_scheduled_clean' );
			wp_schedule_event( time() + 3600, 'daily', 'horsetools_tables_sync' );
			wp_schedule_event( time() + 3600, 'daily', 'horsetools_heartbeat_cron' );

			// Sandbox directories/files.
			$up = wp_upload_dir();
			foreach ( array(
				WP_CONTENT_DIR . '/horsetools-logs',
				WP_CONTENT_DIR . '/horsetools-anchor',
				$up['basedir'] . '/horsetools-gfonts',
				$up['basedir'] . '/horsetools-fonts',
				$up['basedir'] . '/json',
			) as $dir ) {
				if ( ! is_dir( $dir ) ) {
					mkdir( $dir, 0777, true );
				}
			}
			file_put_contents( WP_CONTENT_DIR . '/horsetools-logs/app.php', '<?php exit; ?>' );
			file_put_contents( WP_CONTENT_DIR . '/horsetools-logs/.htaccess', 'Deny from all' );
			file_put_contents( WP_CONTENT_DIR . '/horsetools-anchor/anchor.php', '<?php exit; ?>' );
			file_put_contents( $up['basedir'] . '/horsetools-gfonts/fonts.css', 'body{}' );
			file_put_contents( $up['basedir'] . '/horsetools-fonts/a.woff2', 'woff' );
			file_put_contents( $up['basedir'] . '/json/data-search.json', '[]' );
			file_put_contents( ABSPATH . 'wp-config.php.horsetools.bak', 'bak' );

			$orig_wpdb = $GLOBALS['wpdb'];
			$wpdb = $GLOBALS['wpdb'] = new class extends Ht_E2E_WPDB {
				public function delete( $table, $where, $where_format = null ) {
					if ( $table === $this->usermeta ) {
						$this->last_error = '';
						$deleted          = 0;
						$state            = &$GLOBALS['ht_e2e_state'];
						foreach ( $state['user_meta'] as $uid => &$metas ) {
							foreach ( $metas as $mk => $mv ) {
								$row   = array(
									'user_id'    => (int) $uid,
									'meta_key'   => $mk,
									'meta_value' => maybe_serialize( $mv ),
								);
								$match = true;
								foreach ( $where as $wk => $wv ) {
									if ( ! isset( $row[ $wk ] ) || $row[ $wk ] != $wv ) {
										$match = false;
										break;
									}
								}
								if ( $match ) {
									unset( $metas[ $mk ] );
									$deleted++;
								}
							}
						}
						unset( $metas );
						$this->rows_affected = $deleted;
						return $deleted;
					}
					return parent::delete( $table, $where, $where_format );
				}

				public function query( $sql ) {
					$trimmed = trim( $sql );
					$pattern = '/^DELETE\s+FROM\s+`?' . preg_quote( $this->usermeta, '/' ) . '`?\s+WHERE\s+meta_key\s+LIKE\s+\'((?:[^\'\\\\]|\\\\.)*)\'$/i';
					if ( preg_match( $pattern, $trimmed, $m ) ) {
						$this->last_query = $sql;
						$this->last_error = '';
						$raw_like         = stripslashes( $m[1] );
						$regex            = '';
						$len              = strlen( $raw_like );
						for ( $i = 0; $i < $len; $i++ ) {
							$ch = $raw_like[ $i ];
							if ( '\\' === $ch && $i + 1 < $len ) {
								$regex .= preg_quote( $raw_like[ $i + 1 ], '/' );
								$i++;
							} elseif ( '%' === $ch ) {
								$regex .= '.*';
							} elseif ( '_' === $ch ) {
								$regex .= '.';
							} else {
								$regex .= preg_quote( $ch, '/' );
							}
						}
						$regex   = '/^' . $regex . '$/is';
						$deleted = 0;
						$state   = &$GLOBALS['ht_e2e_state'];
						foreach ( $state['user_meta'] as $uid => &$metas ) {
							foreach ( array_keys( $metas ) as $mk ) {
								if ( 1 === preg_match( $regex, (string) $mk ) ) {
									unset( $metas[ $mk ] );
									$deleted++;
								}
							}
						}
						unset( $metas );
						$this->rows_affected = $deleted;
						return $deleted;
					}
					return parent::query( $sql );
				}
			};

			define( 'WP_UNINSTALL_PLUGIN', HORSETOOLS_BASE );
			try {
				include HORSETOOLS_REPO_ROOT . '/uninstall.php';
			} finally {
				$wpdb = $GLOBALS['wpdb'] = $orig_wpdb;
			}

			foreach ( horsetools_option_names() as $opt_name ) {
				assert_false( get_option( $opt_name, false ), "Option {$opt_name} must be deleted" );
			}
			assert_false( get_option( 'horsetools_config_backup', false ) );
			assert_false( get_option( 'horsetools_housekeeping', false ) );
			assert_false( get_option( 'horsetools_server_software', false ) );
			assert_false( get_option( 'horsetools_php_guard', false ) );

			assert_same( null, get_post( $snip_id ), 'ht_snippet post deleted' );
			assert_true( null !== get_post( $normal_id ), 'Normal post preserved' );
			assert_same( '', get_post_meta( $normal_id, '_ht_faq_ld', true ), 'FAQ meta removed' );
			assert_same( '', get_post_meta( $normal_id, '_ht_faq_stamp', true ), 'FAQ stamp removed' );
			assert_same( '', get_post_meta( $normal_id, 'toc_status', true ), 'TOC meta removed' );

			assert_same( '', get_user_meta( 1, 'horsetoolspic', true ), 'Usermeta horsetoolspic removed' );
			assert_same( '', get_user_meta( 1, '_horsetools_2fa_secret', true ), 'Usermeta _horsetools_2fa_* removed' );

			assert_same( null, $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}horsetools_404'" ), '404 table dropped' );
			assert_false( get_site_transient( 'horsetools_github_release' ) );
			assert_false( get_transient( 'horsetools_temp_state' ) );
			assert_false( get_transient( 'ht_dns_abc' ) );
			assert_false( wp_next_scheduled( 'horsetools_scheduled_clean' ) );
			assert_false( wp_next_scheduled( 'horsetools_tables_sync' ) );
			assert_false( wp_next_scheduled( 'horsetools_heartbeat_cron' ) );

			assert_false( is_dir( WP_CONTENT_DIR . '/horsetools-logs' ), 'horsetools-logs removed' );
			assert_false( is_dir( WP_CONTENT_DIR . '/horsetools-anchor' ), 'horsetools-anchor removed' );
			assert_false( is_dir( $up['basedir'] . '/horsetools-gfonts' ), 'horsetools-gfonts removed' );
			assert_false( is_dir( $up['basedir'] . '/horsetools-fonts' ), 'horsetools-fonts removed' );
			assert_false( file_exists( $up['basedir'] . '/json/data-search.json' ), 'data-search.json removed' );
			assert_false( file_exists( ABSPATH . 'wp-config.php.horsetools.bak' ), 'stale wp-config backup removed' );
		},
	),
	array(
		'id'      => 'F01-T1-07',
		'tier'    => 1,
		'feature' => 'F01',
		'name'    => 'Grouped screen shell renders scoped forms, raw tabs outside form, defused subtabs, registry JSON, and legacy redirects',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'    => array( 'is_admin' => true ),
					'get'        => array( 'page' => 'horsetools-tools-options' ),
					'options'    => array(
						'horsetools_extend_settings' => array( 'export' => 1 ),
						'horsetools_settings'        => array( 'speed' => 1, 'speed-off1' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			$defused = horsetools_group_defuse_tabs( '<div class="sotab-box htbox" style="display:none">Inner</div>' );
			assert_not_contains( 'sotab-box', $defused );
			assert_not_contains( 'htbox', $defused );
			assert_not_contains( 'display:none', $defused );

			ob_start();
			horsetools_tools_page();
			$tools_html = ob_get_clean();

			assert_contains( 'action="https://example.test/wp-admin/admin-post.php"', $tools_html );
			assert_contains( 'name="horsetools_settings[__ht_scope]"', $tools_html );
			$form_end = strpos( $tools_html, '</form>' );
			$raw_pos  = strpos( $tools_html, 'id="tl-tab9"' );
			assert_true( false !== $form_end && false !== $raw_pos && $raw_pos > $form_end, 'raw => true tab must render outside main <form>' );

			ob_start();
			do_action( 'admin_footer' );
			$footer = ob_get_clean();
			assert_contains( '<script id="horsetools-registry">window.horsetoolsRegistry =', $footer );
			assert_contains( 'speed-off1', $footer );

			// Legacy page slug redirect.
			$_GET['page'] = 'horsetools-clean-options';
			$redirect_caught = null;
			try {
				horsetools_group_legacy_redirect();
			} catch ( HtE2ERedirectException $e ) {
				$redirect_caught = $e;
			}
			assert_true( $redirect_caught instanceof HtE2ERedirectException, 'Legacy slug must redirect' );
			assert_contains( 'page=horsetools-speed-options', $redirect_caught->location );
		},
	),

	/* =====================================================================
	 * Tier 2 — Boundary, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F01-T2-01',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'unfiltered_html capability gates raw script/CSS fields and horsetools_sanitize_clean coerces invalid cron slugs',
		'fn'      => function () {
			// 1. Admin WITHOUT unfiltered_html capability.
			ht_e2e_boot_plugin(
				array(
					'context'       => array( 'is_admin' => true ),
					'caps_override' => array( 'unfiltered_html' => false ),
				)
			);

			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                 => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_code_settings' => array(
						'code2' => wp_slash( '<script>alert(1)</script><p>Allowed</p>' ),
						'code1' => wp_slash( '<style>body{color:red}</style>body{color:blue}' ),
					),
					'horsetools_clean_settings' => array(
						'cron-revisions' => 'every_minute',
						'cron-auto_drafts' => 'weekly',
						'evil_key'       => 'daily',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$code_saved = get_option( 'horsetools_code_settings' );
			assert_not_contains( '<script', $code_saved['code2'], 'Script stripped without unfiltered_html' );
			assert_contains( 'Allowed', $code_saved['code2'] );
			assert_not_contains( '<style', $code_saved['code1'], 'Style tag stripped from CSS without unfiltered_html' );

			$clean_saved = get_option( 'horsetools_clean_settings' );
			assert_same( 'off', $clean_saved['cron-revisions'], 'Invalid cron frequency coerced to off' );
			assert_same( 'weekly', $clean_saved['cron-auto_drafts'] );
			assert_false( array_key_exists( 'evil_key', $clean_saved ), 'Non-cron key dropped by horsetools_sanitize_clean' );

			// 2. Admin WITH unfiltered_html retains script.
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'unfiltered_html' => true );
			ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                 => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_code_settings' => array(
						'code2' => wp_slash( '<script>window.ok=1;</script>' ),
					),
				)
			);
			$code_raw = get_option( 'horsetools_code_settings' );
			assert_contains( '<script>window.ok=1;</script>', $code_raw['code2'] );
		},
	),
	array(
		'id'      => 'F01-T2-02',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'horsetools_safe_fetch and horsetools_url_is_safe_target block SSRF targets and enforce redirection => 0',
		'fn'      => function () {
			ht_e2e_boot_plugin( array( 'context' => array( 'is_admin' => true ) ) );

			$blocked_urls = array(
				'',
				'   ',
				'file:///etc/passwd',
				'ftp://93.184.216.34/pub',
				'http://user:pass@93.184.216.34/secret',
				'http://localhost/admin',
				'http://127.0.0.1/admin',
				'http://10.0.0.1/internal',
				'http://169.254.169.254/latest/meta-data/',
				'http://100.64.0.1/cgnat',
				'http://[::1]/admin',
				'http://[fe80::1]/link-local',
				'http://[::ffff:127.0.0.1]/mapped',
				'http://[::127.0.0.1]/',
				'http://[2002:7f00:0001::]/',
				'http://[64:ff9b::127.0.0.1]/',
				'http://[64:ff9b:1::1]/',
				'http://[100::1]/',
				'http://[fec0::1]/',
				'http://[::ffff:0:127.0.0.1]/',
				'http://[2001:db8::1]/',
				'http://[2001:2::1]/',
				'http://[2001::1]/',
				'http://[3fff::1]/',
			);
			foreach ( $blocked_urls as $bad ) {
				assert_false( horsetools_url_is_safe_target( $bad ), 'Must block SSRF URL: ' . $bad );
				$res = horsetools_safe_fetch( $bad );
				assert_true( is_wp_error( $res ), 'horsetools_safe_fetch must return WP_Error for ' . $bad );
				assert_same( 'horsetools_blocked_url', $res->get_error_code() );
			}
			foreach ( array( '2606:4700:4700::1111', '2001:4860:4860::8888', '2a00:1450:4001:828::200e' ) as $pub_v6 ) {
				assert_false( horsetools_ip_is_blocked( $pub_v6 ), 'Public IPv6 must remain allowed: ' . $pub_v6 );
				assert_true( horsetools_url_is_safe_target( 'http://[' . $pub_v6 . ']/' ), 'Public IPv6 URL must remain allowed: ' . $pub_v6 );
			}

			// Public IPv4 succeeds with mocked HTTP and forces redirection => 0.
			ht_e2e_mock_http(
				'http://93.184.216.34/data',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => 'ok',
				)
			);
			$ok = horsetools_safe_fetch( 'http://93.184.216.34/data', array( 'redirection' => 5 ) );
			assert_false( is_wp_error( $ok ) );
			$override_http = end( $GLOBALS['ht_e2e_state']['http_log'] );
			assert_same( 0, $override_http['args']['redirection'], 'SSRF contract requires redirection => 0 even when caller passes redirection => 5' );
			$ok_default = horsetools_safe_fetch( 'http://93.184.216.34/data' );
			assert_false( is_wp_error( $ok_default ) );
			$last_http = end( $GLOBALS['ht_e2e_state']['http_log'] );
			assert_same( 0, $last_http['args']['redirection'], 'Default redirection => 0 enforced' );
		},
	),
	array(
		'id'      => 'F01-T2-03',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'Capability and CSRF checks block unauthorized or bad-nonce admin_post, export, hidden-admin, and update actions',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'   => array( 'is_admin' => true ),
					'fire_init' => false,
					'options'   => array(
						'horsetools_extend_settings' => array( 'export' => 1 ),
						'horsetools_settings'        => array( 'horsetools2' => 1, 'speed' => 1 ),
					),
				)
			);
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
			$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
			do_action( 'plugins_loaded' );
			do_action( 'init' );

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f01', 'role' => 'subscriber' ) );

			// 1. admin_post horsetools_save: subscriber with valid nonce -> 403 die; admin with bad nonce -> 403 die.
			wp_set_current_user( $sub_id );
			$resp_sub = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_settings' => array( 'speed' => '0' ),
				)
			);
			assert_same( 'die', $resp_sub['exit_type'] );
			assert_same( 403, $resp_sub['status'] );

			wp_set_current_user( 1 );
			$resp_bad_nonce = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => 'bad-nonce',
					'horsetools_settings' => array( 'speed' => '0' ),
				)
			);
			assert_same( 'die', $resp_bad_nonce['exit_type'] );
			assert_same( 403, $resp_bad_nonce['status'] );
			assert_same( 1, get_option( 'horsetools_settings' )['speed'], 'Setting untouched after rejected saves' );

			// 2. horsetools_del_option_admin: subscriber cannot clear horsetools2; admin bad nonce dies 403.
			wp_set_current_user( $sub_id );
			$_GET     = array( 'del' => 'adminhorsetools', '_wpnonce' => wp_create_nonce( 'horsetools_del_hidden_admin' ) );
			$_REQUEST = $_GET;
			horsetools_del_option_admin();
			assert_same( 1, get_option( 'horsetools_settings' )['horsetools2'], 'Subscriber cannot unset hidden admin' );

			wp_set_current_user( 1 );
			$_GET     = array( 'del' => 'adminhorsetools', '_wpnonce' => 'bad' );
			$_REQUEST = $_GET;
			$die_del  = assert_throws( 'HtE2EDieException', function () { horsetools_del_option_admin(); } );
			assert_same( 403, $die_del->status );

			// 3. horsetools_update_manual_check: subscriber returns early without clearing transient; admin bad nonce dies 403.
			set_site_transient( 'horsetools_github_release', array( 'version' => '1.3.50' ), 3600 );
			wp_set_current_user( $sub_id );
			$_GET     = array( 'horsetools-check-update' => '1', '_wpnonce' => wp_create_nonce( 'horsetools-check-update' ) );
			$_REQUEST = $_GET;
			horsetools_update_manual_check();
			assert_true( is_array( get_site_transient( 'horsetools_github_release' ) ), 'Subscriber cannot flush update cache' );

			wp_set_current_user( 1 );
			$_GET     = array( 'horsetools-check-update' => '1', '_wpnonce' => 'bad' );
			$_REQUEST = $_GET;
			$die_upd  = assert_throws( 'HtE2EDieException', function () { horsetools_update_manual_check(); } );
			assert_same( 403, $die_upd->status );

			// 4. export.php POST actions: subscriber -> die; admin bad nonce -> 403 die.
			wp_set_current_user( $sub_id );
			$_POST = array(
				'horsetools_preset_apply' => '1',
				'horsetools_preset'       => 'performance',
				'horsetools_import_nonce' => wp_create_nonce( 'horsetools_import' ),
			);
			$_REQUEST = $_POST;
			assert_throws( 'HtE2EDieException', function () { horsetools_export_options_page( true ); }, 'Subscriber cannot apply preset' );

			wp_set_current_user( 1 );
			$_POST['horsetools_import_nonce']    = 'invalid';
			$_REQUEST['horsetools_import_nonce'] = 'invalid';
			$die = assert_throws( 'HtE2EDieException', function () { horsetools_export_options_page( true ); }, 'Bad nonce rejected on export page' );
			assert_same( 403, $die->status );
		},
	),
	array(
		'id'      => 'F01-T2-04',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'Tampered import payloads drop non-whitelisted WP options and sanitizer clamps/neutralizes malformed values',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'   => array( 'is_admin' => true ),
					'fire_init' => false,
					'options'   => array(
						'horsetools_extend_settings' => array( 'export' => 1 ),
					),
				)
			);
			$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
			$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
			do_action( 'plugins_loaded' );
			do_action( 'init' );

			$tampered = wp_json_encode(
				array(
					'settings' => array(
						'siteurl'                  => array( 'https://evil.test' ),
						'wp_user_roles'            => array( 'subscriber' => array( 'manage_options' => true ) ),
						'horsetools_font_settings' => array( 'font1' => 'injected.woff2' ),
						'horsetools_settings'      => array( 'speed' => '1' ),
					),
				)
			);
			$parsed = horsetools_import_parse( $tampered );
			assert_false( array_key_exists( 'siteurl', $parsed ), 'siteurl stripped from import' );
			assert_false( array_key_exists( 'wp_user_roles', $parsed ), 'wp_user_roles stripped from import' );
			assert_false( array_key_exists( 'horsetools_font_settings', $parsed ), 'font registry stripped from import' );
			assert_array_has_key( 'horsetools_settings', $parsed );

			assert_same( null, horsetools_import_parse( '' ) );
			assert_same( null, horsetools_import_parse( '{not-valid-json' ) );

			// Sanitizer type boundaries.
			assert_same( '', horsetools_sanitize_field( 'some_key', (object) array( 'a' => 1 ) ), 'Objects blanked' );
			assert_same( '0', horsetools_sanitize_field( 'speed-delay-timeout', '-10' ), 'Negative clamped to min 0' );
			assert_same( '60', horsetools_sanitize_field( 'speed-delay-timeout', '999' ), 'Oversized clamped to max 60' );
			assert_same( '', horsetools_sanitize_field( 'custom-logo1', 'javascript:alert(1)' ), 'javascript: URL rejected' );
			assert_same( '', horsetools_css_color( 'red; background:url(javascript:alert(1))' ), 'Malformed CSS color rejected' );
			assert_same( 'rgba(255, 0, 0, 0.5)', horsetools_css_color( 'rgba(255, 0, 0, 0.5)' ), 'Valid rgba preserved' );
		},
	),
	array(
		'id'      => 'F01-T2-05',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'Updater rejects untrusted package URLs, falls back to GitHub API on CDN error, and caches 1h negative result',
		'fn'      => function () {
			ht_e2e_boot_plugin( array( 'context' => array( 'is_admin' => true ) ) );

			assert_false( horsetools_update_package_ok( 'https://evil.com/horse-tools-2.0.zip' ) );
			assert_false( horsetools_update_package_ok( 'https://github.com/other/Horse-Tools/releases/download/v2.0/horse-tools-2.0.zip' ) );
			assert_false( horsetools_update_package_ok( 'http://github.com/tranduythuan/Horse-Tools/releases/download/v2.0/horse-tools-2.0.zip' ) );
			assert_false( horsetools_update_package_ok( 'https://github.com/tranduythuan/Horse-Tools/releases/download/v2.0/other.zip' ) );

			// Case 1: Manifest returns untrusted package URL -> falls back to API returning valid release.
			ht_e2e_mock_http(
				'https://github.com/tranduythuan/Horse-Tools/releases/latest/download/update.json',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'version' => '9.9.9',
							'package' => 'https://evil.com/horse-tools-9.9.9.zip',
						)
					),
				)
			);
			$api_pkg = 'https://github.com/tranduythuan/Horse-Tools/releases/download/v1.3.99/horse-tools-1.3.99.zip';
			ht_e2e_mock_http(
				'https://api.github.com/repos/tranduythuan/Horse-Tools/releases/latest',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'tag_name' => 'v1.3.99',
							'html_url' => 'https://github.com/tranduythuan/Horse-Tools/releases/tag/v1.3.99',
							'assets'   => array(
								array( 'name' => 'horse-tools-1.3.99.zip', 'browser_download_url' => $api_pkg ),
							),
						)
					),
				)
			);
			$rel = horsetools_update_get_release();
			assert_same( '1.3.99', $rel['version'], 'Untrusted manifest rejected, API fallback used' );

			// Case 2: Both manifest and API fail -> empty release cached with 1h TTL.
			delete_site_transient( 'horsetools_github_release' );
			$GLOBALS['ht_e2e_state']['http_routes'] = array();
			ht_e2e_mock_http( 'update.json', array( 'response' => array( 'code' => 502 ), 'body' => '' ) );
			ht_e2e_mock_http( 'api.github.com', array( 'response' => array( 'code' => 403 ), 'body' => '' ) );

			$fail_rel = horsetools_update_get_release();
			assert_same( '', $fail_rel['version'] );
			$entry = $GLOBALS['ht_e2e_state']['site_transients']['horsetools_github_release'];
			$now   = $GLOBALS['ht_e2e_state']['context']['now'];
			assert_same( $now + HOUR_IN_SECONDS, $entry['expires'], 'Failure cached for 1 hour' );
		},
	),
	array(
		'id'      => 'F01-T2-06',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'Scope smuggling drops invalid keys, admin_post ignores non-plugin options, and uninstall.php aborts without WP_UNINSTALL_PLUGIN',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'speed' => '1' ),
					),
				)
			);

			// Scope smuggling check.
			$raw_input = array(
				'__ht_scope' => 'valid-key_1,bad[key],has space,' . str_repeat( 'a', 65 ) . ',valid-key_1',
				'valid-key_1' => '1',
			);
			$scope = horsetools_scope_take( $raw_input );
			assert_same( array( 'valid-key_1' ), $scope, 'Invalid scope key tokens rejected and deduplicated' );
			assert_false( array_key_exists( '__ht_scope', $raw_input ) );

			// Non-plugin option POSTed to horsetools_save must never overwrite siteurl.
			$orig_siteurl = get_option( 'siteurl' );
			ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce' => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'siteurl'  => array( 'https://attacker.test' ),
				)
			);
			assert_same( $orig_siteurl, get_option( 'siteurl' ) );

			// uninstall.php guard when WP_UNINSTALL_PLUGIN is not defined (run in child PHP process since uninstall.php calls raw exit).
			assert_false( defined( 'WP_UNINSTALL_PLUGIN' ) );
			$probe_file     = $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/uninstall-guard-probe.php';
			$uninstall_path = HORSETOOLS_REPO_ROOT . '/uninstall.php';
			file_put_contents(
				$probe_file,
				"<?php\nfunction delete_option(\$k) { echo 'CALLED:' . \$k; }\ninclude " . var_export( $uninstall_path, true ) . ";\necho 'FELL_THROUGH';\n"
			);
			$php_bin   = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
			$cmd       = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin )
				. ' ' . escapeshellarg( $probe_file );
			$proc_opts = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
			$proc      = proc_open(
				$cmd,
				array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
				$pipes,
				HORSETOOLS_REPO_ROOT,
				null,
				$proc_opts
			);
			fclose( $pipes[0] );
			$child_out = stream_get_contents( $pipes[1] );
			$child_err = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$child_rc = proc_close( $proc );
			assert_same( 0, $child_rc, 'uninstall.php without WP_UNINSTALL_PLUGIN exits cleanly: ' . $child_err );
			assert_same( '', $child_out, 'uninstall.php must abort before delete_option or fallthrough' );
			assert_same( array( 'speed' => '1' ), get_option( 'horsetools_settings' ), 'uninstall.php must not delete data without WP_UNINSTALL_PLUGIN' );
		},
	),
	array(
		'id'      => 'F01-T2-07',
		'tier'    => 2,
		'feature' => 'F01',
		'name'    => 'unfiltered_html=false sanitizes chat-nut41 SVG via enshrined/svg-sanitize on save',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context'       => array( 'is_admin' => true ),
					'caps_override' => array( 'unfiltered_html' => false ),
				)
			);
			ht_e2e_preload_svg_sanitize();

			$dirty_svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
				. '<svg:script>alert(1)</svg:script>'
				. '<path d="M0 0 L10 10" onload="alert(2)"/>'
				. '<image xlink:href="https://evil.test/track.png"/>'
				. '</svg>';

			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_settings' => array(
						'chat-nut41' => wp_slash( $dirty_svg ),
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved_svg = get_option( 'horsetools_settings' )['chat-nut41'];
			assert_not_contains( 'script', strtolower( $saved_svg ) );
			assert_not_contains( 'onload', strtolower( $saved_svg ) );
			assert_not_contains( 'https://evil.test', $saved_svg );
			assert_contains( '<path', $saved_svg );

			// Non-SVG XML and rejected Tabler <i> must not throw LogicException when Sanitizer is loaded.
			assert_same( '', horsetools_sanitize_field( 'chat-nut41', '<i class="ti ti-x" onclick="alert(1)"></i>' ) );
			assert_same( '', horsetools_sanitize_svg( '<?xml version="1.0"?><foo><bar/></foo>' ) );

			// CSS url(...) & presentation attr url(...) & CDATA smuggling blocked on Composer path too.
			$css_url = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" style="background:url(https://evil.test/a.png);fill:url(data:image/svg+xml;base64,PHN2Zy8+)"/>' . '<rect style="fill:\75 rl(https://evil.test/x)" fill="url(https://evil.test/x.svg#g)"/></svg>' );
			assert_contains( '<rect', $css_url );
			assert_not_contains( 'evil.test', $css_url );
			assert_not_contains( 'url(', strtolower( $css_url ) );
			$cdata_out = horsetools_sanitize_svg( '<svg xmlns="http://www.w3.org/2000/svg"><title><![CDATA[</title><script>alert(1)</script>]]></title></svg>' );
			assert_not_contains( 'CDATA', $cdata_out );
			assert_not_contains( '<script', strtolower( $cdata_out ) );

			$css_img_out = horsetools_sanitize_svg(
				'<svg xmlns="http://www.w3.org/2000/svg">'
				. '<defs><linearGradient id="okG"/></defs>'
				. '<rect style="background:image-set(\'https://evil.test/a.png\' 1x)"/>'
				. '<rect style="background:-webkit-image-set(\'https://evil.test/b.png\' 1x)"/>'
				. '<rect style="background:image(\'https://evil.test/c.png\')"/>'
				. '<rect style="background:src(\'https://evil.test/d.png\')"/>'
				. '<rect style="background:\69 mage-set(\'https://evil.test/e.png\' 1x)"/>'
				. '<rect style="background:im\61 ge(\'https://evil.test/f.png\')"/>'
				. '<rect fill="https://evil.test/g.png" stroke="//evil.test/h.png"/>'
				. '<path d="M0 0" fill="url(#okG)" style="color:red"/>'
				. '</svg>'
			);
			assert_contains( '<rect', $css_img_out );
			assert_not_contains( 'evil.test', $css_img_out );
			assert_not_contains( 'image-set', strtolower( $css_img_out ) );
			assert_contains( 'url(#okG)', $css_img_out );
			assert_contains( 'color:red', $css_img_out );
		},
	),
);
