<?php
/**
 * Horse Tools E2E — Milestone E1 PHP Infrastructure Smoke Suite (F00).
 */

return array(
	array(
		'id'      => 'F00-T1-01',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'Sandbox boot isolates ABSPATH/WP_CONTENT_DIR and cleans up previous sandbox',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings'        => array( 'speed' => 1, 'scuri' => 1 ),
						'horsetools_extend_settings' => array( 'redirect' => 1, 'toc' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			assert_true( defined( 'HORSETOOLS_VERSION' ), 'HORSETOOLS_VERSION defined' );
			assert_same( '1.3.50', HORSETOOLS_VERSION );
			assert_same( 'horse-tools/horse-tools.php', HORSETOOLS_BASE );

			$sandbox1 = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			assert_true( is_dir( $sandbox1 ), 'Sandbox dir exists' );
			assert_true( file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ), 'ABSPATH upgrade.php stub exists' );
			assert_not_same(
				rtrim( str_replace( '\\', '/', HORSETOOLS_REPO_ROOT ), '/' ),
				rtrim( $sandbox1, '/' ),
				'Sandbox must not be repo root'
			);
			assert_true( function_exists( 'horsetools_scope_merge' ), 'inc/save.php loaded in backend' );
			assert_true( function_exists( 'horsetools_safe_fetch' ), 'inc/http.php loaded' );
			assert_true( is_dir( WP_CONTENT_DIR . '/uploads' ), 'Uploads dir created in sandbox' );

			// Trigger reset inside same process — old sandbox must be removed, new created.
			ht_e2e_reset_wp();
			$sandbox2 = $GLOBALS['ht_e2e_state']['sandbox_dir'];
			assert_not_same( $sandbox1, $sandbox2 );
			assert_false( is_dir( $sandbox1 ), 'Previous sandbox removed on reset' );
			assert_true( is_dir( $sandbox2 ), 'New sandbox exists after reset' );
		},
	),
	array(
		'id'      => 'F00-T1-02',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'AJAX interception handles wp_send_json_* and check_ajax_referer $stop modes',
		'fn'      => function () {
			ht_e2e_boot_plugin( array( 'context' => array( 'is_admin' => true ) ) );

			add_action(
				'wp_ajax_ht_e2e_smoke_ok',
				function () {
					if ( ! check_ajax_referer( 'ht_smoke_nonce', 'nonce', false ) ) {
						wp_send_json_error( array( 'message' => 'Bad nonce' ), 403 );
					}
					wp_send_json_success( array( 'echo' => sanitize_text_field( wp_unslash( $_POST['msg'] ) ) ) );
				}
			);

			add_action(
				'wp_ajax_ht_e2e_smoke_strict',
				function () {
					check_ajax_referer( 'ht_smoke_nonce', 'nonce', true );
					wp_send_json_success( array( 'ok' => true ) );
				}
			);

			// 1. Valid nonce -> 200 JSON success.
			$valid_nonce = wp_create_nonce( 'ht_smoke_nonce' );
			$resp_ok     = ht_e2e_call_ajax( 'ht_e2e_smoke_ok', array( 'nonce' => $valid_nonce, 'msg' => '<b>Hi</b>' ) );
			assert_json_status( $resp_ok, true, 200 );
			assert_same( 'Hi', $resp_ok['data']['echo'] );

			// 2. Invalid nonce with $stop = false -> returns false -> handler emits 403 JSON error.
			$resp_bad = ht_e2e_call_ajax( 'ht_e2e_smoke_ok', array( 'nonce' => 'wrong', 'msg' => 'x' ) );
			assert_json_status( $resp_bad, false, 403 );
			assert_same( 'Bad nonce', $resp_bad['data']['message'] );

			// 3. Invalid nonce with $stop = true -> check_ajax_referer throws HtE2EDieException (403).
			$resp_die = ht_e2e_call_ajax( 'ht_e2e_smoke_strict', array( 'nonce' => 'wrong' ) );
			assert_same( 'die', $resp_die['exit_type'] );
			assert_same( 403, $resp_die['status'] );
		},
	),
	array(
		'id'      => 'F00-T1-03',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'admin-post horsetools_save runs real horsetools_scope_merge and intercepts wp_safe_redirect',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true, 'referer' => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options' ),
					'options' => array(
						'horsetools_settings' => array(
							'speed-off1' => '1',
							'old-key'    => 'keep-me',
						),
					),
				)
			);

			$nonce = wp_create_nonce( HORSETOOLS_SAVE_ACTION );
			$resp  = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => $nonce,
					'_wp_http_referer'    => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					'horsetools_settings' => array(
						'__ht_scope' => 'old-key,seo-faq',
						'seo-faq'    => '1',
					),
				)
			);

			assert_redirected( $resp, 'settings-updated=true', 302 );
			$saved = get_option( 'horsetools_settings' );
			assert_same( '1', $saved['speed-off1'], 'Sibling key outside scope must survive' );
			assert_same( '1', $saved['seo-faq'], 'Submitted key in scope must be saved' );
			assert_false( array_key_exists( 'old-key', $saved ), 'Unchecked key inside scope must be removed' );

			// Non-admin user must be blocked with 403 die.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub1', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$resp_denied = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_settings' => array( 'seo-faq' => '0' ),
				)
			);
			assert_same( 'die', $resp_denied['exit_type'] );
			assert_same( 403, $resp_denied['status'] );
		},
	),
	array(
		'id'      => 'F00-T1-04',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'In-memory $wpdb 404 table CRUD and HTTP mock router + SSRF blocking work genuinely',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings'    => array( 'redirect' => 1 ),
						'horsetools_redirects_settings' => array( 'redi-404log' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			global $wpdb;
			// horsetools_404_install runs on admin_init!
			assert_same( '1', get_option( 'horsetools_404_db' ) );
			$table = $wpdb->prefix . 'horsetools_404';
			assert_same( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );

			$hash = md5( '/missing-page' );
			$wpdb->insert(
				$table,
				array(
					'url_hash'  => $hash,
					'url'       => '/missing-page',
					'referrer'  => 'https://ref.test/',
					'hits'      => 1,
					'last_seen' => '2026-01-01 00:00:00',
					'status'    => 'new',
				)
			);
			assert_true( $wpdb->insert_id > 0 );

			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s", $hash ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_seen = %s WHERE id = %d", '2026-01-02 00:00:00', $id ) );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
			assert_same( 2, (int) $row->hits );
			assert_same( 'new', $row->status );

			// Unmocked HTTP is blocked with WP_Error.
			$unmocked = wp_remote_get( 'https://unmocked.example.test/ping' );
			assert_true( is_wp_error( $unmocked ) );
			assert_same( 'ht_e2e_unmocked_http', $unmocked->get_error_code() );

			// SSRF bypasses blocked by horsetools_safe_fetch().
			$ssrf_meta = horsetools_safe_fetch( 'http://169.254.169.254/latest/meta-data/' );
			assert_true( is_wp_error( $ssrf_meta ) );
			assert_same( 'horsetools_blocked_url', $ssrf_meta->get_error_code() );

			$ssrf_v6 = horsetools_safe_fetch( 'http://[::1]/admin' );
			assert_true( is_wp_error( $ssrf_v6 ) );
			assert_same( 'horsetools_blocked_url', $ssrf_v6->get_error_code() );

			// Mocked HTTP route returns deterministic payload.
			ht_e2e_mock_http(
				'https://api.example.test/sheet.csv',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => "col1,col2\nA,1\n",
					'headers'  => array( 'content-type' => 'text/csv' ),
				)
			);
			$mocked = wp_safe_remote_get( 'https://api.example.test/sheet.csv' );
			assert_false( is_wp_error( $mocked ) );
			assert_same( 200, wp_remote_retrieve_response_code( $mocked ) );
			assert_contains( 'col1,col2', wp_remote_retrieve_body( $mocked ) );
		},
	),
	array(
		'id'      => 'F00-T1-05',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'ht_e2e_subrequest persists options and posts across isolated PHP processes',
		'fn'      => function () {
			ht_e2e_reset_wp();

			$r1 = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true ) ),
				'
				update_option("ht_smoke_persisted", array("hello" => "world"));
				$pid = wp_insert_post(array("post_title" => "Subreq Post", "post_content" => "Body text", "post_status" => "publish"));
				return array("pid" => $pid, "is_admin" => is_admin());
				'
			);
			assert_true( $r1['result']['is_admin'] );
			$pid = (int) $r1['result']['pid'];
			assert_true( $pid > 0 );

			// Second subrequest boots fresh as visitor (is_admin => false) and sees persisted state.
			$r2 = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => false ), 'current_user_id' => 0 ),
				'
				$opt = get_option("ht_smoke_persisted");
				$p = get_post(' . $pid . ');
				return array("opt" => $opt, "title" => $p ? $p->post_title : null, "is_admin" => is_admin());
				'
			);
			assert_false( $r2['result']['is_admin'] );
			assert_same( 'world', $r2['result']['opt']['hello'] );
			assert_same( 'Subreq Post', $r2['result']['title'] );
		},
	),
	array(
		'id'      => 'F00-T1-06',
		'tier'    => 1,
		'feature' => 'F00',
		'name'    => 'WP_Query tax_query/meta_query, get_users meta, AJAX is_admin parity, WP_Filesystem, and ht_e2e_mock_dns',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_extend_settings' => array( 'shortcode' => 1 ),
					),
					'fire_init' => true,
				)
			);

			// 1. WP_Query tax_query (field => slug, relation => OR, operator => AND/NOT IN/EXISTS/NOT EXISTS)
			//    + real horsetools_snip_list(array('tag' => 'header-tag')).
			$p1 = wp_insert_post(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'post_title'  => 'Snippet Alpha',
					'meta_input'  => array( '_ht_on' => '1', '_ht_php' => '0', 'score' => '25', 'tier' => 'gold' ),
				)
			);
			$p2 = wp_insert_post(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'post_title'  => 'Snippet Beta',
					'meta_input'  => array( '_ht_on' => '0', '_ht_php' => '1', 'score' => '5', 'tier' => 'silver' ),
				)
			);
			$p3 = wp_insert_post(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'post_title'  => 'Snippet Gamma',
					'meta_input'  => array( '_ht_on' => '0', '_ht_php' => '0', 'score' => '15', 'tier' => 'bronze' ),
				)
			);

			wp_set_object_terms( $p1, array( 'header-tag', 'extra-tag' ), HORSETOOLS_SNIP_TAX );
			wp_set_object_terms( $p2, array( 'footer-tag' ), HORSETOOLS_SNIP_TAX );

			$snip_res = horsetools_snip_list( array( 'tag' => 'header-tag' ) );
			assert_same( 1, $snip_res['total'], 'horsetools_snip_list by tag slug must find Snippet Alpha' );
			assert_same( 'Snippet Alpha', $snip_res['items'][0]['title'] );

			$tq_or = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'tax_query'   => array(
						'relation' => 'OR',
						array( 'taxonomy' => HORSETOOLS_SNIP_TAX, 'field' => 'slug', 'terms' => 'header-tag' ),
						array( 'taxonomy' => HORSETOOLS_SNIP_TAX, 'field' => 'name', 'terms' => 'footer-tag' ),
					),
				)
			);
			assert_same( array( $p1, $p2 ), $tq_or->posts, 'tax_query OR across slug and name' );

			$tq_and_op = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'tax_query'   => array(
						array(
							'taxonomy' => HORSETOOLS_SNIP_TAX,
							'field'    => 'slug',
							'terms'    => array( 'header-tag', 'extra-tag' ),
							'operator' => 'AND',
						),
					),
				)
			);
			assert_same( array( $p1 ), $tq_and_op->posts, 'tax_query operator AND requires all terms' );

			$tq_not_exists = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'tax_query'   => array(
						array( 'taxonomy' => HORSETOOLS_SNIP_TAX, 'operator' => 'NOT EXISTS' ),
					),
				)
			);
			assert_same( array( $p3 ), $tq_not_exists->posts, 'tax_query NOT EXISTS matches untagged post' );

			// 2. WP_Query meta_query (relation => OR, IN, >, LIKE, nested sub-array).
			$mq_or = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'meta_query'  => array(
						'relation' => 'OR',
						array( 'key' => 'tier', 'value' => array( 'gold', 'silver' ), 'compare' => 'IN' ),
						array(
							'relation' => 'AND',
							array( 'key' => 'score', 'value' => 10, 'compare' => '>', 'type' => 'NUMERIC' ),
							array( 'key' => 'tier', 'value' => 'ronz', 'compare' => 'LIKE' ),
						),
					),
				)
			);
			assert_same( array( $p1, $p2, $p3 ), $mq_or->posts, 'meta_query OR + IN + nested AND(>, LIKE)' );

			$mq_gt = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'meta_query'  => array(
						array( 'key' => 'score', 'value' => '10', 'compare' => '>' ),
					),
				)
			);
			assert_same( array( $p1, $p3 ), $mq_gt->posts, 'numeric > comparison handles 25 > 10 and 15 > 10 (not 5)' );

			update_post_meta( $p1, 'ht_flag', 'yes' );
			update_post_meta( $p2, 'ht_flag', '' );
			$mq_exists_implicit = new WP_Query(
				array(
					'post_type'   => HORSETOOLS_SNIP_CPT,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'meta_query'  => array(
						array( 'key' => 'ht_flag' ),
					),
				)
			);
			assert_same( array( $p1, $p2 ), $mq_exists_implicit->posts, 'meta_query clause omitting value and compare defaults to EXISTS' );

			// 3. get_users() with meta_query and meta_key-only EXISTS.
			$u1 = wp_insert_user( array( 'user_login' => 'adm_tg', 'role' => 'administrator' ) );
			$u2 = wp_insert_user( array( 'user_login' => 'adm_notg', 'role' => 'administrator' ) );
			update_user_meta( $u1, '_horsetools_2fa_tg_chat', '998877' );
			update_user_meta( $u2, '_horsetools_2fa_tg_chat', '' );
			$tg_admins = get_users(
				array(
					'role'       => 'administrator',
					'fields'     => 'ID',
					'meta_query' => array(
						array( 'key' => '_horsetools_2fa_tg_chat', 'value' => '', 'compare' => '!=' ),
					),
				)
			);
			assert_same( array( $u1 ), $tg_admins, 'get_users filters by meta_query !=' );

			$tg_key_only = get_users(
				array(
					'meta_key' => '_horsetools_2fa_tg_chat',
					'fields'   => 'ID',
					'orderby'  => 'ID',
					'order'    => 'ASC',
				)
			);
			assert_same( array( $u1, $u2 ), $tg_key_only, 'get_users with meta_key only checks EXISTS (matches non-empty and empty values)' );

			// 4. ht_e2e_call_ajax() sets is_admin() = true during nopriv AJAX and restores prior context afterward.
			assert_false( is_admin(), 'Initial context is_admin is false' );
			add_action(
				'wp_ajax_nopriv_ht_e2e_check_admin_parity',
				function () {
					wp_send_json_success(
						array(
							'is_admin'   => is_admin(),
							'doing_ajax' => wp_doing_ajax(),
						)
					);
				}
			);
			$ajax_res = ht_e2e_call_ajax( 'ht_e2e_check_admin_parity', array(), array(), true );
			assert_json_status( $ajax_res, true, 200 );
			assert_true( $ajax_res['data']['is_admin'], 'is_admin() must be true inside nopriv AJAX handler' );
			assert_true( $ajax_res['data']['doing_ajax'], 'wp_doing_ajax() must be true inside AJAX handler' );
			assert_false( is_admin(), 'is_admin() restored to false after AJAX call' );
			assert_false( wp_doing_ajax(), 'wp_doing_ajax() restored to false after AJAX call' );

			// 5. WP_Filesystem() populates $GLOBALS['wp_filesystem'] with real sandbox filesystem ops.
			assert_true( WP_Filesystem() );
			global $wp_filesystem;
			assert_true( is_object( $wp_filesystem ), '$wp_filesystem populated' );
			$fs_dir  = rtrim( $wp_filesystem->wp_content_dir(), '/' ) . '/ht-fs-test';
			$fs_file = $fs_dir . '/hello.txt';
			assert_true( $wp_filesystem->mkdir( $fs_dir ) );
			assert_true( $wp_filesystem->is_dir( $fs_dir ) );
			assert_true( $wp_filesystem->put_contents( $fs_file, 'fs-ok' ) );
			assert_true( $wp_filesystem->exists( $fs_file ) );
			assert_same( 'fs-ok', $wp_filesystem->get_contents( $fs_file ) );
			$listing = $wp_filesystem->dirlist( $fs_dir );
			assert_array_has_key( 'hello.txt', $listing );
			assert_true( $wp_filesystem->delete( $fs_dir, true ) );
			assert_false( $wp_filesystem->exists( $fs_dir ) );

			// 6. ht_e2e_mock_dns() seeds ht_dns_* transients for inc/mail-dns.php.
			ht_e2e_mock_dns(
				'Mail.Example.Test',
				array(
					'TXT' => array( array( 'txt' => 'v=spf1 include:_spf.example.test ~all' ) ),
					'MX'  => array( array( 'pri' => 10, 'target' => 'mx1.example.test' ) ),
				)
			);
			$txt_type = defined( 'DNS_TXT' ) ? DNS_TXT : 32768;
			$mx_type  = defined( 'DNS_MX' ) ? DNS_MX : 16384;
			$txt_hit  = get_transient( 'ht_dns_' . md5( 'mail.example.test|' . $txt_type ) );
			$mx_hit   = get_transient( 'ht_dns_' . md5( 'mail.example.test|' . $mx_type ) );
			assert_same( 'v=spf1 include:_spf.example.test ~all', $txt_hit[0]['txt'] );
			assert_same( 'mx1.example.test', $mx_hit[0]['target'] );

			// 7. WP_Filesystem() after repeat ht_e2e_reset_wp() resolves to the active sandbox_dir.
			ht_e2e_reset_wp();
			$active_sandbox = rtrim( str_replace( '\\', '/', $GLOBALS['ht_e2e_state']['sandbox_dir'] ), '/' );
			assert_true( WP_Filesystem() );
			global $wp_filesystem;
			assert_same( $active_sandbox . '/', $wp_filesystem->abspath(), 'WP_Filesystem abspath tracks active sandbox_dir' );
			assert_same( $active_sandbox . '/wp-content/', $wp_filesystem->wp_content_dir(), 'WP_Filesystem wp_content_dir tracks active sandbox_dir' );
			$reset_dir  = rtrim( $wp_filesystem->wp_content_dir(), '/' ) . '/ht-reset-fs-test';
			$reset_file = $reset_dir . '/ok.txt';
			assert_true( $wp_filesystem->mkdir( $reset_dir ), 'mkdir works after repeat ht_e2e_reset_wp()' );
			assert_true( $wp_filesystem->put_contents( $reset_file, 'reset-ok' ) );
			assert_same( 'reset-ok', $wp_filesystem->get_contents( $reset_file ) );
			assert_true( $wp_filesystem->delete( $reset_dir, true ) );
		},
	),
);
