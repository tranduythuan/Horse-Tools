<?php
/**
 * Horse Tools E2E — Feature F10: Redirects, Auto-Slug 301, 404 Logger & 503 Maintenance.
 *
 * Covers inc/redirects.php, page/503.php, main/redirects.php sanitize registration,
 * and inc/save.php scoped save compatibility.
 */

/**
 * Boot Horse Tools with $horsetools_redirects_options pre-bound in $GLOBALS.
 *
 * modal/modal.php populates $horsetools_redirects_options in include scope
 * without a `global` declaration; when ht_e2e_boot_plugin() includes
 * horse-tools.php inside a function, inc/redirects.php's `global` rebinds to
 * $GLOBALS['horsetools_redirects_options']. Pre-syncing before boot ensures
 * top-level `if ( isset( $horsetools_redirects_options[...] ) )` guards fire.
 *
 * @param array $config Boot configuration passed to ht_e2e_reset_wp/boot.
 */
function ht_e2e_f10_boot( array $config ) {
	ht_e2e_reset_wp( $config );
	if ( ! empty( $config['options']['horsetools_redirects_settings'] ) && is_array( $config['options']['horsetools_redirects_settings'] ) ) {
		$GLOBALS['horsetools_redirects_options'] = $config['options']['horsetools_redirects_settings'];
	}
	if ( ! empty( $config['options']['horsetools_extend_settings'] ) && is_array( $config['options']['horsetools_extend_settings'] ) ) {
		$GLOBALS['horsetools_extend_options'] = $config['options']['horsetools_extend_settings'];
	}
	if ( ! empty( $config['options']['horsetools_settings'] ) && is_array( $config['options']['horsetools_settings'] ) ) {
		$GLOBALS['horsetools_options'] = $config['options']['horsetools_settings'];
	}
	$config['reset'] = false;
	ht_e2e_boot_plugin( $config );
}

return array(
	array(
		'id'      => 'F10-T1-01',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => 'Custom 301 rules (redi1) and site-wide 301 (redi11) redirect visitors while honoring exemptions',
		'fn'      => function () {
			// 1. Custom 301 rule match.
			ht_e2e_f10_boot(
				array(
					'fire_init'       => false,
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'server'          => array( 'REQUEST_URI' => '/old-landing/' ),
					'options'         => array(
						'horsetools_settings'           => array( 'custom-chan11' => 'secret-portal' ),
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array(
							'redi1'    => '1',
							'rechan11' => '/old-landing',
							'rechan21' => '/new-landing',
						),
					),
				)
			);

			$lvl   = ob_get_level();
			$redir = assert_throws(
				'HtE2ERedirectException',
				function () use ( $lvl ) {
					ob_start();
					try {
						do_action( 'plugins_loaded' );
						do_action( 'init' );
					} finally {
						if ( ob_get_level() > $lvl ) {
							ob_end_clean();
						}
					}
				}
			);
			assert_same( 301, $redir->status );
			assert_same( '/new-landing', $redir->location );

			// 2. Site-wide 301 redirects visitor, exempts admin / wp-login / custom login slug.
			$GLOBALS['horsetools_redirects_options'] = array(
				'redi11' => '1',
				'redi12' => 'https://newsite.test/moved',
			);

			// Admin exempt.
			wp_set_current_user( 1 );
			assert_true( horsetools_redirect_is_exempt() );

			// Custom login slug exempt even for visitor.
			wp_set_current_user( 0 );
			$_SERVER['REQUEST_URI'] = '/secret-portal';
			assert_true( horsetools_redirect_is_exempt() );

			// Visitor on normal path gets 301 to redi12.
			$_SERVER['REQUEST_URI'] = '/anything';
			assert_false( horsetools_redirect_is_exempt() );
			$lvl2       = ob_get_level();
			$site_redir = assert_throws(
				'HtE2ERedirectException',
				function () use ( $lvl2 ) {
					ob_start();
					try {
						horsetools_redirect_to_301();
					} finally {
						if ( ob_get_level() > $lvl2 ) {
							ob_end_clean();
						}
					}
				}
			);
			assert_same( 301, $site_redir->status );
			assert_same( 'https://newsite.test/moved', $site_redir->location );
		},
	),
	array(
		'id'      => 'F10-T1-02',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => '404 redirect (redi2) preserves incoming query args without overwriting target params and falls back to home_url',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => true ),
					'server'          => array(
						'REQUEST_URI'  => '/missing-page?gclid=ads123&utm=old',
						'QUERY_STRING' => 'gclid=ads123&utm=old',
					),
					'options'         => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array(
							'redi2'  => '1',
							'redi21' => 'custom-404?utm=keep',
						),
					),
				)
			);

			$r1 = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 302, $r1->status );
			assert_contains( '/custom-404?', $r1->location );
			assert_contains( 'utm=keep', $r1->location, 'Target query param must win over incoming param' );
			assert_contains( 'gclid=ads123', $r1->location, 'Incoming tracking param must be preserved' );

			// Empty redi21 defaults to home_url().
			$GLOBALS['horsetools_redirects_options']['redi21'] = '';
			$r2 = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_contains( 'https://example.test/', $r2->location );
			assert_contains( 'gclid=ads123', $r2->location );

			// Non-404 request does not redirect.
			$GLOBALS['ht_e2e_state']['context']['is_404'] = false;
			do_action( 'template_redirect' );
			assert_true( true );
		},
	),
	array(
		'id'      => 'F10-T1-03',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => 'Auto-slug 301 (redi-autoslug) records permalink change, repoints chains, and redirects 404 preserving query string',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context' => array( 'is_admin' => true, 'is_404' => false ),
					'options' => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array( 'redi-autoslug' => '1' ),
					),
				)
			);

			$pid = wp_insert_post(
				array(
					'post_title'  => 'Slug Move Post',
					'post_name'   => 'alpha-slug',
					'post_status' => 'publish',
				)
			);

			// Rename alpha-slug -> beta-slug.
			do_action( 'pre_post_update', $pid, array( 'ID' => $pid, 'post_name' => 'beta-slug' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'beta-slug' ) );

			$map = get_option( 'horsetools_slug_redirects', array() );
			assert_array_has_key( md5( '/alpha-slug' ), $map );
			assert_same( '/beta-slug', $map[ md5( '/alpha-slug' ) ]['to'] );

			// Rename beta-slug -> gamma-slug -> chain alpha-slug must repoint to /gamma-slug.
			do_action( 'pre_post_update', $pid, array( 'ID' => $pid, 'post_name' => 'gamma-slug' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'gamma-slug' ) );

			$map = get_option( 'horsetools_slug_redirects', array() );
			assert_same( '/gamma-slug', $map[ md5( '/alpha-slug' ) ]['to'], 'Chain A->B->C must repoint to A->C' );
			assert_same( '/gamma-slug', $map[ md5( '/beta-slug' ) ]['to'] );

			// 404 visitor hitting /alpha-slug?gclid=1 gets 301 to /gamma-slug?gclid=1.
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$GLOBALS['ht_e2e_state']['context']['is_404']   = true;
			$_SERVER['REQUEST_URI']                         = '/alpha-slug?gclid=1';
			$_SERVER['QUERY_STRING']                        = 'gclid=1';

			$redir = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $redir->status );
			assert_same( '/gamma-slug?gclid=1', $redir->location );
		},
	),
	array(
		'id'      => 'F10-T1-04',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => '404 DB logger (redi-404log) installs wp_horsetools_404, records/increments hits, and handles AJAX ignore/redirected/delete/clear',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context'    => array( 'is_admin' => true ),
					'fire_admin' => true,
					'options'    => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array( 'redi-404log' => '1' ),
					),
				)
			);

			global $wpdb;
			$table = horsetools_404_table();
			assert_same( '1', get_option( 'horsetools_404_db' ) );
			assert_same( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );

			// Anonymous visitor hits 404 twice on /dead-one and once on /dead-two.
			wp_set_current_user( 0 );
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$GLOBALS['ht_e2e_state']['context']['is_404']   = true;
			$_SERVER['REQUEST_METHOD']                      = 'GET';
			$_SERVER['HTTP_USER_AGENT']                     = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
			$_SERVER['HTTP_REFERER']                        = 'https://ref.test/article';

			$_SERVER['REQUEST_URI'] = '/dead-one?utm=1';
			do_action( 'template_redirect' );
			$_SERVER['REQUEST_URI'] = '/dead-one?utm=2';
			do_action( 'template_redirect' );
			$_SERVER['REQUEST_URI'] = '/dead-two';
			do_action( 'template_redirect' );

			$recent = horsetools_404_recent();
			assert_count( 2, $recent );
			assert_same( '/dead-one', $recent[0]->url, 'Most-hit 404 should sort first' );
			assert_same( 2, (int) $recent[0]->hits );
			assert_same( '/dead-two', $recent[1]->url );
			assert_same( 1, (int) $recent[1]->hits );

			// Admin AJAX actions: ignore, redirected, delete, clear.
			wp_set_current_user( 1 );
			$nonce = wp_create_nonce( 'horsetools_404_action' );

			$r_ign = ht_e2e_call_ajax( 'horsetools_404_log_action', array( 'security' => $nonce, 'do' => 'ignore', 'id' => (int) $recent[0]->id ) );
			assert_json_status( $r_ign, true, 200 );
			assert_count( 1, horsetools_404_recent(), 'Ignored row excluded from recent() list' );

			$r_red = ht_e2e_call_ajax( 'horsetools_404_log_action', array( 'security' => $nonce, 'do' => 'redirected', 'id' => (int) $recent[1]->id ) );
			assert_json_status( $r_red, true, 200 );
			assert_count( 0, horsetools_404_recent() );

			$r_del = ht_e2e_call_ajax( 'horsetools_404_log_action', array( 'security' => $nonce, 'do' => 'delete', 'id' => (int) $recent[0]->id ) );
			assert_json_status( $r_del, true, 200 );
			assert_same( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );

			$r_clr = ht_e2e_call_ajax( 'horsetools_404_log_action', array( 'security' => $nonce, 'do' => 'clear', 'id' => 0 ) );
			assert_json_status( $r_clr, true, 200 );
			assert_same( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
		},
	),
	array(
		'id'      => 'F10-T1-05',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => '503 Maintenance mode exemptions and page/503.php renders cleanly with zero external CDN or font requests',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'fire_init'       => false,
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'server'          => array( 'REQUEST_URI' => '/shop/' ),
					'options'         => array(
						'horsetools_settings'           => array( 'custom-chan11' => 'team-door' ),
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array(
							'redi3'  => '1',
							'redi31' => 'Scheduled Upgrade',
							'redi32' => 'Back online in 15 minutes.',
						),
					),
				)
			);

			// Visitor on normal path is NOT exempt.
			assert_false( horsetools_redirect_is_exempt() );

			// Exemptions: admin user, is_admin(), wp-login.php, AJAX, cron, custom login slug.
			wp_set_current_user( 1 );
			assert_true( horsetools_redirect_is_exempt(), 'manage_options admin is exempt' );
			wp_set_current_user( 0 );

			$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
			assert_true( horsetools_redirect_is_exempt(), 'is_admin() is exempt' );
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;

			$GLOBALS['pagenow'] = 'wp-login.php';
			assert_true( horsetools_redirect_is_exempt(), 'pagenow wp-login.php is exempt' );
			$GLOBALS['pagenow'] = 'index.php';

			$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = true;
			assert_true( horsetools_redirect_is_exempt(), 'AJAX is exempt' );
			$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = false;

			$GLOBALS['ht_e2e_state']['context']['doing_cron'] = true;
			assert_true( horsetools_redirect_is_exempt(), 'Cron is exempt' );
			$GLOBALS['ht_e2e_state']['context']['doing_cron'] = false;

			$_SERVER['REQUEST_URI'] = '/team-door';
			assert_true( horsetools_redirect_is_exempt(), 'Custom login slug is exempt' );

			// Render page/503.php directly and verify zero external CDN/font requests.
			ob_start();
			include HORSETOOLS_DIR . 'page/503.php';
			$html = ob_get_clean();

			assert_contains( '503', $html );
			assert_contains( 'Scheduled Upgrade', $html );
			assert_contains( 'Back online in 15 minutes.', $html );
			assert_not_contains( 'fonts.googleapis.com', $html );
			assert_not_contains( 'fonts.gstatic.com', $html );
			assert_not_contains( 'http://', $html, '503 page must not pull external HTTP resources' );
			assert_not_contains( 'https://', $html, '503 page must not pull external HTTPS resources' );
			assert_not_contains( '<link', $html );
		},
	),
	array(
		'id'      => 'F10-T1-06',
		'tier'    => 1,
		'feature' => 'F10',
		'name'    => 'Scoped horsetools_save roundtrip for horsetools_redirects_settings and autoslug AJAX delete/clear',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					),
					'options' => array(
						'horsetools_extend_settings' => array( 'redirect' => '1' ),
						'horsetools_slug_redirects'  => array(
							md5( '/a' ) => array( 'from' => '/a', 'to' => '/b', 't' => 100 ),
							md5( '/c' ) => array( 'from' => '/c', 'to' => '/d', 't' => 200 ),
						),
					),
				)
			);

			$save_resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                      => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'_wp_http_referer'              => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					'horsetools_redirects_settings' => array(
						'redi1'    => '1',
						'rechan11' => '/promo-old',
						'rechan21' => 'https://example.test/promo-new',
						'redi31'   => 'Maintenance',
						'redi32'   => 'Back soon',
					),
				)
			);
			assert_redirected( $save_resp, 'settings-updated=true', 302 );
			$saved = get_option( 'horsetools_redirects_settings' );
			assert_same( '/promo-old', $saved['rechan11'] );
			assert_same( 'https://example.test/promo-new', $saved['rechan21'] );
			assert_same( 'Maintenance', $saved['redi31'] );

			// horsetools_autoslug_list() orders newest first.
			$list = horsetools_autoslug_list();
			$keys = array_keys( $list );
			assert_same( md5( '/c' ), $keys[0] );

			$nonce = wp_create_nonce( 'horsetools_autoslug_action' );
			$r_del = ht_e2e_call_ajax( 'horsetools_autoslug_action', array( 'security' => $nonce, 'do' => 'delete', 'key' => md5( '/a' ) ) );
			assert_json_status( $r_del, true, 200 );
			assert_count( 1, get_option( 'horsetools_slug_redirects' ) );

			$r_clr = ht_e2e_call_ajax( 'horsetools_autoslug_action', array( 'security' => $nonce, 'do' => 'clear' ) );
			assert_json_status( $r_clr, true, 200 );
			assert_same( false, get_option( 'horsetools_slug_redirects' ) );
		},
	),
	array(
		'id'      => 'F10-T2-01',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => 'AJAX security contract: cap-before-nonce returns 403 JSON on autoslug & 404 actions for both unauthorized user and invalid nonce',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'redirect' => '1' ),
					),
				)
			);

			// 1. Subscriber with invalid nonce -> Contract #2 requires cap check BEFORE nonce and 403 JSON.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_redir', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			foreach ( array( 'horsetools_autoslug_action', 'horsetools_404_log_action' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'security' => 'bad-nonce', 'do' => 'clear' ) );
				assert_json_status( $resp, false, 403, "$act must check manage_options before nonce and return 403 JSON" );
			}

			// 2. Administrator with invalid nonce -> Contract #2 requires 403 JSON (not raw wp_die).
			wp_set_current_user( 1 );
			foreach ( array( 'horsetools_autoslug_action', 'horsetools_404_log_action' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'security' => 'bad-nonce', 'do' => 'clear' ) );
				assert_json_status( $resp, false, 403, "$act must return 403 JSON on invalid nonce (Contract #2)" );
			}

			// 3. Unknown action with valid nonce -> 400 JSON error.
			$resp_bad_act = ht_e2e_call_ajax(
				'horsetools_404_log_action',
				array( 'security' => wp_create_nonce( 'horsetools_404_action' ), 'do' => 'unknown_op' )
			);
			assert_json_status( $resp_bad_act, false, 400 );
		},
	),
	array(
		'id'      => 'F10-T2-02',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => 'Open-redirect defense (redi21 //evil.com), javascript: URL sanitization, and 503 XSS escaping',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false, 'is_404' => true ),
					'options'         => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array(
							'redi2'  => '1',
							'redi21' => '//evil.com/phish',
							'redi31' => '<script>alert(1)</script>Down',
							'redi32' => 'Notice <script>alert(2)</script><b>maintenance</b>',
						),
					),
				)
			);

			// 1. //evil.com in redi21 must not redirect off-host.
			$r = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_not_contains( '//evil.com', $r->location );
			$host = parse_url( $r->location, PHP_URL_HOST );
			assert_true( null === $host || 'example.test' === $host, '404 redirect must remain on local host' );

			// 2. javascript: URIs stripped by horsetools_sanitize_redirects (run in admin subrequest).
			$san_sub = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true ) ),
				'return horsetools_sanitize_redirects( array( "redi12" => "javascript:alert(1)", "rechan21" => "vbscript:msgbox(1)" ) );'
			);
			assert_same( '', $san_sub['result']['redi12'] );
			assert_same( '', $san_sub['result']['rechan21'] );

			// 3. page/503.php escapes title & strips script from content.
			ob_start();
			include HORSETOOLS_DIR . 'page/503.php';
			$html = ob_get_clean();
			assert_not_contains( '<script>alert(1)</script>', $html );
			assert_not_contains( '<script>alert(2)</script>', $html );
			assert_contains( '&lt;script&gt;alert(1)&lt;/script&gt;Down', $html );
			assert_contains( '<b>maintenance</b>', $html );
		},
	),
	array(
		'id'      => 'F10-T2-03',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => 'Auto-slug loop guard (A->B->A), draft/unchanged slug skip, and 500-entry FIFO cap',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array( 'redi-autoslug' => '1' ),
					),
				)
			);

			// 1. Draft post slug change must NOT create redirect.
			$draft_id = wp_insert_post( array( 'post_title' => 'Draft', 'post_name' => 'draft-1', 'post_status' => 'draft' ) );
			do_action( 'pre_post_update', $draft_id, array( 'ID' => $draft_id, 'post_name' => 'draft-2' ) );
			wp_update_post( array( 'ID' => $draft_id, 'post_name' => 'draft-2' ) );
			assert_same( array(), get_option( 'horsetools_slug_redirects', array() ) );

			// 2. A -> B then B -> A drops /a rule so no loop exists.
			$pid = wp_insert_post( array( 'post_title' => 'Live', 'post_name' => 'slug-a', 'post_status' => 'publish' ) );
			do_action( 'pre_post_update', $pid, array( 'ID' => $pid, 'post_name' => 'slug-b' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'slug-b' ) );
			do_action( 'pre_post_update', $pid, array( 'ID' => $pid, 'post_name' => 'slug-a' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'slug-a' ) );

			$map = get_option( 'horsetools_slug_redirects', array() );
			assert_false( isset( $map[ md5( '/slug-a' ) ] ), 'Restoring slug-a must remove /slug-a redirect to prevent loop' );
			assert_array_has_key( md5( '/slug-b' ), $map );
			assert_same( '/slug-a', $map[ md5( '/slug-b' ) ]['to'] );

			// 3. 500-entry cap trims oldest entries.
			$seed = array();
			for ( $i = 1; $i <= 500; $i++ ) {
				$from = '/old-' . $i;
				$seed[ md5( $from ) ] = array( 'from' => $from, 'to' => '/target-' . $i, 't' => $i );
			}
			update_option( 'horsetools_slug_redirects', $seed, false );

			do_action( 'pre_post_update', $pid, array( 'ID' => $pid, 'post_name' => 'slug-c' ) );
			wp_update_post( array( 'ID' => $pid, 'post_name' => 'slug-c' ) );

			$capped = get_option( 'horsetools_slug_redirects', array() );
			assert_count( 500, $capped, 'Auto-slug map must be capped at 500 entries' );
			assert_false( isset( $capped[ md5( '/old-1' ) ] ), 'Oldest entry (t=1) should be evicted' );
			assert_array_has_key( md5( '/slug-a' ), $capped );
		},
	),
	array(
		'id'      => 'F10-T2-04',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => '404 logger filters out logged-in users, POSTs, bots/empty UAs, static assets, and enforces 2000-row cap',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'context'    => array( 'is_admin' => true ),
					'fire_admin' => true,
					'options'    => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array( 'redi-404log' => '1' ),
					),
				)
			);

			global $wpdb;
			$table = horsetools_404_table();
			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$GLOBALS['ht_e2e_state']['context']['is_404']   = true;

			// 1. Logged-in user skipped.
			wp_set_current_user( 1 );
			$_SERVER['REQUEST_URI'] = '/logged-in-404';
			do_action( 'template_redirect' );

			// Switch to visitor for remaining exclusion checks.
			wp_set_current_user( 0 );

			// 2. POST skipped.
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_SERVER['REQUEST_URI']    = '/post-404';
			do_action( 'template_redirect' );
			$_SERVER['REQUEST_METHOD'] = 'GET';

			// 3. Empty & bot UAs skipped.
			foreach ( array( '', 'Googlebot/2.1 (+http://www.google.com/bot.html)', 'curl/8.0.1' ) as $ua ) {
				$_SERVER['HTTP_USER_AGENT'] = $ua;
				$_SERVER['REQUEST_URI']     = '/bot-404';
				do_action( 'template_redirect' );
			}

			// 4. Static asset extensions skipped.
			$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
			foreach ( array( '/a.css', '/b.js', '/c.png', '/d.woff2', '/e.svg' ) as $asset ) {
				$_SERVER['REQUEST_URI'] = $asset;
				do_action( 'template_redirect' );
			}

			assert_same( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'None of the excluded 404 requests may be logged' );

			// 5. 2000-row cap: seed 2000 rows directly, verify new row rejected while existing row hits increment.
			$rows = array();
			for ( $i = 1; $i <= 2000; $i++ ) {
				$url    = '/seed-' . $i;
				$rows[] = array(
					'id'        => $i,
					'url_hash'  => md5( $url ),
					'url'       => $url,
					'referrer'  => '',
					'hits'      => 1,
					'last_seen' => '2026-01-01 00:00:00',
					'status'    => 'new',
				);
			}
			$GLOBALS['ht_e2e_state']['wpdb_tables']['horsetools_404']['rows']    = $rows;
			$GLOBALS['ht_e2e_state']['wpdb_tables']['horsetools_404']['next_id'] = 2001;

			$_SERVER['REQUEST_URI'] = '/seed-2001';
			do_action( 'template_redirect' );
			assert_same( '2000', $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'Table must cap distinct URLs at 2000' );

			$_SERVER['REQUEST_URI'] = '/seed-1';
			do_action( 'template_redirect' );
			$seed1_hits = $wpdb->get_var( $wpdb->prepare( "SELECT hits FROM {$table} WHERE url_hash = %s", md5( '/seed-1' ) ) );
			assert_same( 2, (int) $seed1_hits, 'Existing row must still increment hits when table is at 2000 cap' );
		},
	),
	array(
		'id'      => 'F10-T2-05',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => 'Custom 301 ignores empty rule keys without looping homepage and matches rules despite query string',
		'fn'      => function () {
			// 1. Empty rechan11 must NOT match '/' and loop.
			ht_e2e_f10_boot(
				array(
					'fire_init'       => false,
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'server'          => array( 'REQUEST_URI' => '/' ),
					'options'         => array(
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array(
							'redi1'    => '1',
							'rechan11' => '',
							'rechan21' => '/should-not-redirect-home',
						),
					),
				)
			);

			$lvl             = ob_get_level();
			$redirected_home = false;
			ob_start();
			try {
				do_action( 'plugins_loaded' );
				do_action( 'init' );
			} catch ( HtE2ERedirectException $e ) {
				$redirected_home = true;
			} finally {
				if ( ob_get_level() > $lvl ) {
					ob_end_clean();
				}
			}
			assert_false( $redirected_home, 'Empty rechan11 rule must NOT match homepage "/" and cause a redirect loop' );

			// 2. Rule '/old-page' -> '/new-page' must still match incoming '/old-page?utm=1'.
			$GLOBALS['horsetools_redirects_options'] = array(
				'redi1'    => '1',
				'rechan11' => '/old-page',
				'rechan21' => '/new-page',
			);
			$_SERVER['REQUEST_URI']  = '/old-page?utm=1';
			$_SERVER['QUERY_STRING'] = 'utm=1';

			$lvl2  = ob_get_level();
			$redir = assert_throws(
				'HtE2ERedirectException',
				function () use ( $lvl2 ) {
					ob_start();
					try {
						horsetools_redirect_to_301();
					} finally {
						if ( ob_get_level() > $lvl2 ) {
							ob_end_clean();
						}
					}
				},
				'Custom 301 rule /old-page must match request /old-page?utm=1'
			);
			assert_same( 301, $redir->status );
			assert_contains( '/new-page', $redir->location );
		},
	),
	array(
		'id'      => 'F10-T2-06',
		'tier'    => 2,
		'feature' => 'F10',
		'name'    => 'Maintenance exemption handles query strings and encoded login paths, and page/503.php blocks direct access without ABSPATH',
		'fn'      => function () {
			ht_e2e_f10_boot(
				array(
					'fire_init'       => false,
					'current_user_id' => 0,
					'context'         => array( 'is_admin' => false ),
					'server'          => array( 'REQUEST_URI' => '/wp-admin/?page=test&foo=1' ),
					'options'         => array(
						'horsetools_settings'           => array( 'custom-chan11' => 'custom-gate' ),
						'horsetools_extend_settings'    => array( 'redirect' => '1' ),
						'horsetools_redirects_settings' => array( 'redi3' => '1' ),
					),
				)
			);

			do_action( 'plugins_loaded' );
			do_action( 'init' );

			assert_true( horsetools_redirect_is_exempt(), '/wp-admin/?query must stay exempt' );

			$_SERVER['REQUEST_URI'] = '/wp-login%2Ephp?action=lostpassword';
			assert_true( horsetools_redirect_is_exempt(), 'URL-encoded /wp-login%2Ephp must stay exempt' );
			horsetools_redirect_to_301();

			$_SERVER['REQUEST_URI'] = '/custom-gate/?redirect_to=/wp-admin/';
			assert_true( horsetools_redirect_is_exempt(), 'Custom login slug with query string must stay exempt' );
			horsetools_redirect_to_301();

			// Direct execution of page/503.php without ABSPATH must exit immediately with empty output.
			$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
			$target  = HORSETOOLS_DIR . 'page/503.php';
			$cmd     = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin )
				. ' -r ' . escapeshellarg( 'include ' . var_export( $target, true ) . ';' );
			$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
			$proc    = proc_open(
				$cmd,
				array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
				$pipes,
				HORSETOOLS_REPO_ROOT,
				null,
				$opts
			);
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$code = proc_close( $proc );
			assert_same( 0, $code );
			assert_same( '', $stdout, 'Direct access to page/503.php without ABSPATH must output nothing' );
		},
	),
);
