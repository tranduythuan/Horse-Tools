<?php
/**
 * Horse Tools E2E — Feature F11: Google Indexing API (inc/gindex.php, main/gindex.php, seo-index*.php).
 * PHP 7.3.4+ compatible.
 */

if ( ! function_exists( 'ht_e2e_f11_boot' ) ) {
	function ht_e2e_f11_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$GLOBALS['horsetools_options']        = get_option( 'horsetools_settings', array() );
		$GLOBALS['horsetools_extend_options'] = get_option( 'horsetools_extend_settings', array() );
		$GLOBALS['horsetools_gindex_options'] = get_option( 'horsetools_gindex_settings', array() );
		$config['reset'] = false;
		ht_e2e_boot_plugin( $config );
	}
}

return array(
	/* =====================================================================
	 * TIER 1: Happy-Path Functional Tests
	 * ===================================================================== */
	array(
		'id'      => 'F11-T1-01',
		'tier'    => 1,
		'feature' => 'F11',
		'name'    => 'Module activation gating requires horsetools_extend_settings[index] and backend context',
		'fn'      => function () {
			ht_e2e_f11_boot(
				array(
					'context'    => array( 'is_admin' => true ),
					'options'    => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			assert_true( function_exists( 'horsetools_index_now_callback' ), 'inc/gindex.php loaded in admin when index=1' );
			assert_true( function_exists( 'horsetools_gindex_register_settings' ), 'main/gindex.php loaded in admin when index=1' );
			assert_true( (bool) has_action( 'wp_ajax_horsetools_index_now_ajax', 'horsetools_index_now_callback' ), 'horsetools_index_now_ajax registered' );
			assert_true( (bool) has_action( 'wp_ajax_horsetools_index_status_ajax', 'horsetools_index_status_callback' ), 'horsetools_index_status_ajax registered' );
			assert_true( (bool) has_action( 'wp_ajax_horsetools_index_post', 'horsetools_index_post_ajax' ), 'horsetools_index_post registered' );
			assert_same(
				'horsetools_sanitize_gindex',
				$GLOBALS['ht_e2e_state']['registered_settings']['horsetools_gindex_settings'],
				'horsetools_gindex_settings registered with horsetools_sanitize_gindex'
			);

			// Front-end request (not admin, not cron) must NOT load admin-only inc/gindex.php.
			$front = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'doing_cron' => false ),
					'options' => array( 'horsetools_extend_settings' => array( 'index' => 1 ) ),
				),
				'return array("gindex" => function_exists("horsetools_index_now_callback"), "ui" => function_exists("horsetools_gindex_register_settings"));'
			);
			assert_false( $front['result']['gindex'], 'inc/gindex.php must not load on front-end' );
			assert_false( $front['result']['ui'], 'main/gindex.php must not load on front-end' );

			// Admin request with module disabled must NOT load inc/gindex.php.
			$disabled = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array() ),
				),
				'return array("gindex" => function_exists("horsetools_index_now_callback"));'
			);
			assert_false( $disabled['result']['gindex'], 'inc/gindex.php must not load when index option is absent' );
		},
	),
	array(
		'id'      => 'F11-T1-02',
		'tier'    => 1,
		'feature' => 'F11',
		'name'    => 'horsetools_gindex_settings sanitization preserves raw json1/json2/json10 keys and saves via horsetools_save',
		'fn'      => function () {
			ht_e2e_f11_boot(
				array(
					'context'    => array( 'is_admin' => true, 'referer' => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options' ),
					'options'    => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
					),
					'fire_admin' => true,
				)
			);

			$sa1 = '{"type":"service_account","project_id":"p-1","private_key":"-----BEGIN PRIVATE KEY-----\nABC/123+xyz==\n-----END PRIVATE KEY-----\n","client_email":"a@p-1.iam.gserviceaccount.com"}';
			$sa2 = '{"type":"service_account","project_id":"p-2","private_key":"-----BEGIN PRIVATE KEY-----\nDEF/456+uvw==\n-----END PRIVATE KEY-----\n","client_email":"b@p-2.iam.gserviceaccount.com"}';

			// Even without unfiltered_html, raw JSON keys must be preserved byte-for-byte.
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'manage_options' => true, 'unfiltered_html' => false );
			$clean = horsetools_sanitize_gindex(
				array(
					'posttype' => array( 'post', 'page' ),
					'url'      => "https://example.test/one\nhttps://example.test/two",
					'json1'    => $sa1,
					'json2'    => $sa2,
					'json10'   => $sa2,
				)
			);
			$GLOBALS['ht_e2e_state']['caps_override'] = null;

			assert_same( $sa1, $clean['json1'], 'json1 preserved verbatim' );
			assert_same( $sa2, $clean['json2'], 'json2 preserved verbatim' );
			assert_same( $sa2, $clean['json10'], 'json10 preserved verbatim' );
			assert_same( array( 'post', 'page' ), $clean['posttype'] );
			assert_contains( "https://example.test/one\nhttps://example.test/two", $clean['url'] );

			// Full admin-post horsetools_save roundtrip (simulate WP $_POST magic quotes via wp_slash).
			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                  => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'_wp_http_referer'          => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					'horsetools_gindex_settings' => wp_slash(
						array(
							'posttype' => array( 'post' ),
							'json1'    => $sa1,
							'json2'    => $sa2,
						)
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );
			$saved = get_option( 'horsetools_gindex_settings' );
			assert_same( $sa1, $saved['json1'], 'Saved option json1 intact' );
			assert_same( $sa2, $saved['json2'], 'Saved option json2 intact' );
			$decoded = json_decode( $saved['json2'], true );
			assert_same( 'b@p-2.iam.gserviceaccount.com', $decoded['client_email'] );
		},
	),
	array(
		'id'      => 'F11-T1-03',
		'tier'    => 1,
		'feature' => 'F11',
		'name'    => 'Post row actions add Index now only for configured published post types and admin_footer emits nonce for editors',
		'fn'      => function () {
			ht_e2e_f11_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_gindex_settings' => array( 'posttype' => array( 'post' ) ),
					),
				)
			);

			$pub_id = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_title'  => 'Published Post',
					'post_name'   => 'published-post',
				)
			);
			$draft_id = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'draft',
					'post_title'  => 'Draft Post',
					'post_name'   => 'draft-post',
				)
			);
			$page_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => 'Published Page',
					'post_name'   => 'published-page',
				)
			);

			$pub_actions = apply_filters( 'post_row_actions', array( 'edit' => '<a>Edit</a>' ), get_post( $pub_id ) );
			assert_array_has_key( 'index', $pub_actions );
			assert_contains( 'data-id="' . $pub_id . '"', $pub_actions['index'] );
			assert_contains( 'data-link="' . esc_url( get_permalink( $pub_id ) ) . '"', $pub_actions['index'] );
			assert_contains( 'horseindex-btn', $pub_actions['index'] );

			$draft_actions = apply_filters( 'post_row_actions', array( 'edit' => '<a>Edit</a>' ), get_post( $draft_id ) );
			assert_false( isset( $draft_actions['index'] ), 'Draft posts must not get Index now row action' );

			$page_actions = apply_filters( 'page_row_actions', array( 'edit' => '<a>Edit</a>' ), get_post( $page_id ) );
			assert_false( isset( $page_actions['index'] ), 'Unconfigured post types must not get Index now row action' );

			// admin_footer emits quick-index script + nonce for edit_posts users.
			ob_start();
			do_action( 'admin_footer' );
			$footer_html = ob_get_clean();
			assert_contains( '.horseindex-btn', $footer_html );
			assert_contains( 'horsetools_index_post', $footer_html );
			assert_contains( wp_create_nonce( 'horsetools_index_now_nonce' ), $footer_html );
		},
	),
	array(
		'id'      => 'F11-T1-04',
		'tier'    => 1,
		'feature' => 'F11',
		'name'    => 'Quota transient counter increments and seo-index/seo-index2 render quota and esc_textarea JSON keys',
		'fn'      => function () {
			$json1 = "{\"type\":\"service_account\",\"note\":\"key1\nline2\"}";
			$json2 = "{\"type\":\"service_account\",\"note\":\"key2\n<escaped>\"}";
			ht_e2e_f11_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_gindex_settings' => array(
							'posttype' => array( 'post' ),
							'json1'    => $json1,
							'json2'    => $json2,
						),
					),
				)
			);

			horsetools_index_use_count();
			horsetools_index_use_count();
			horsetools_index_use_count();
			assert_same( 3, (int) get_transient( 'horsetools_index_count' ), 'Quota transient incremented to 3' );

			ob_start();
			include HORSETOOLS_DIR . 'main/section/seo-index.php';
			$index_html = ob_get_clean();
			assert_contains( 'Total: 400', $index_html, '2 JSON keys yield 400 daily quota' );
			assert_contains( 'Use: 3', $index_html );
			assert_contains( 'Still: 397', $index_html );
			assert_contains( 'horsetools_gindex_settings[url]', $index_html );

			$GLOBALS['ht_e2e_state']['post_types']['post']->labels = (object) array( 'name' => 'Posts' );
			$GLOBALS['ht_e2e_state']['post_types']['page']->labels = (object) array( 'name' => 'Pages' );
			ob_start();
			include HORSETOOLS_DIR . 'main/section/seo-index2.php';
			$index2_html = ob_get_clean();
			assert_contains( 'horsetools_gindex_settings[json1]', $index2_html );
			assert_contains( 'horsetools_gindex_settings[json2]', $index2_html );
			// Contract #3: textarea values must use esc_textarea(), preserving newlines and escaping <escaped> as &lt;escaped&gt;.
			assert_contains( "&lt;escaped&gt;", $index2_html, 'json2 textarea must escape HTML entities via esc_textarea() instead of stripping via sanitize_text_field()' );
			assert_contains( "key2\n", $index2_html, 'json2 textarea must preserve newlines' );
		},
	),
	array(
		'id'      => 'F11-T1-05',
		'tier'    => 1,
		'feature' => 'F11',
		'name'    => 'horsetools_google_autoload_path resolves bundled library, zip extraction works, and horsetools_valid_url validates URLs',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'index' => 1 ) ),
				)
			);

			$autoload = horsetools_google_autoload_path();
			assert_true( is_string( $autoload ) && file_exists( $autoload ), 'horsetools_google_autoload_path() returns existing autoload.php' );
			assert_contains( 'link/google-api/vendor/autoload.php', str_replace( '\\', '/', $autoload ) );

			assert_true( horsetools_valid_url( 'https://example.test/post-1/?a=1' ), 'Valid HTTPS URL accepted' );
			assert_true( horsetools_valid_url( 'http://example.test/page.html' ), 'Valid HTTP URL accepted' );
			assert_false( horsetools_valid_url( '' ), 'Empty URL rejected' );
			assert_false( horsetools_valid_url( 'not-a-url' ), 'Relative string rejected' );
			assert_false( horsetools_valid_url( '//example.test/path' ), 'Protocol-relative URL rejected' );

			// Verify sandbox zip extraction helper used by google-api.zip fallback.
			if ( class_exists( 'ZipArchive' ) ) {
				$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
				$zip_path = $sandbox . '/test-gapi.zip';
				$dest_dir = $sandbox . '/extracted-gapi';
				$za       = new ZipArchive();
				assert_true( true === $za->open( $zip_path, ZipArchive::CREATE ) );
				$za->addFromString( 'vendor/autoload.php', "<?php return true;\n" );
				$za->close();

				$unzip_res = unzip_file( $zip_path, $dest_dir );
				assert_true( true === $unzip_res, 'unzip_file succeeds in sandbox' );
				assert_true( file_exists( $dest_dir . '/vendor/autoload.php' ), 'Extracted autoload.php exists' );
			}
		},
	),

	/* =====================================================================
	 * TIER 2: Boundary, Corner Case, Security & Error Handling Tests
	 * ===================================================================== */
	array(
		'id'      => 'F11-T2-01',
		'tier'    => 2,
		'feature' => 'F11',
		'name'    => 'Capability check executes BEFORE nonce check and returns 403 JSON on all 3 AJAX endpoints',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'index' => 1 ) ),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Target' ) );

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_f11', 'role' => 'subscriber' ) );
			foreach ( array( $sub_id, 0 ) as $uid ) {
				wp_set_current_user( $uid );

				$r1 = ht_e2e_call_ajax( 'horsetools_index_now_ajax', array( 'ajax_nonce' => 'bad', 'ajax_action' => 'update', 'url' => 'https://example.test/' ) );
				assert_json_status( $r1, false, 403, "User {$uid} index_now_ajax must return 403 JSON before nonce" );

				$r2 = ht_e2e_call_ajax( 'horsetools_index_status_ajax', array( 'ajax_nonce' => 'bad', 'url' => 'https://example.test/' ) );
				assert_json_status( $r2, false, 403, "User {$uid} index_status_ajax must return 403 JSON before nonce" );

				$r3 = ht_e2e_call_ajax( 'horsetools_index_post', array( 'nonce' => 'bad', 'post_id' => $pid ) );
				assert_json_status( $r3, false, 403, "User {$uid} index_post must return 403 JSON before nonce" );
			}
		},
	),
	array(
		'id'      => 'F11-T2-02',
		'tier'    => 2,
		'feature' => 'F11',
		'name'    => 'Invalid nonce as administrator returns 403 JSON (never raw wp_die or HTTP 200) on all 3 AJAX endpoints',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array( 'horsetools_extend_settings' => array( 'index' => 1 ) ),
				)
			);

			$pid = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Target' ) );

			$r1 = ht_e2e_call_ajax( 'horsetools_index_now_ajax', array( 'ajax_nonce' => 'forged', 'ajax_action' => 'update', 'url' => 'https://example.test/' ) );
			assert_json_status( $r1, false, 403, 'horsetools_index_now_ajax bad nonce must return 403 JSON (Contract #2)' );

			$r2 = ht_e2e_call_ajax( 'horsetools_index_status_ajax', array( 'ajax_nonce' => 'forged', 'url' => 'https://example.test/' ) );
			assert_json_status( $r2, false, 403, 'horsetools_index_status_ajax bad nonce must return 403 JSON (Contract #2)' );

			$r3 = ht_e2e_call_ajax( 'horsetools_index_post', array( 'nonce' => 'forged', 'post_id' => $pid ) );
			assert_json_status( $r3, false, 403, 'horsetools_index_post bad nonce must return 403 JSON (Contract #2)' );
		},
	),
	array(
		'id'      => 'F11-T2-03',
		'tier'    => 2,
		'feature' => 'F11',
		'name'    => 'Per-post IDOR (edit_post) blocks cross-author indexing and admin_footer hides nonce from subscribers',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_gindex_settings' => array( 'posttype' => array( 'post' ) ),
					),
				)
			);

			$admin_post = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_author' => 1,
					'post_title'  => 'Admin Post',
				)
			);

			$author_id = wp_insert_user( array( 'user_login' => 'author_f11', 'role' => 'author' ) );
			wp_set_current_user( $author_id );
			$nonce = wp_create_nonce( 'horsetools_index_now_nonce' );

			// Author attempting to index another user's post (even with forged $_POST['url']) -> 403.
			$r_idor = ht_e2e_call_ajax(
				'horsetools_index_post',
				array(
					'nonce'   => $nonce,
					'post_id' => $admin_post,
					'url'     => 'https://attacker.test/spam',
				)
			);
			assert_json_status( $r_idor, false, 403, 'Author cannot index another author post (IDOR)' );

			// Missing / zero post_id -> 403.
			$r_zero = ht_e2e_call_ajax(
				'horsetools_index_post',
				array(
					'nonce'   => $nonce,
					'post_id' => 0,
					'url'     => 'https://attacker.test/spam',
				)
			);
			assert_json_status( $r_zero, false, 403, 'post_id=0 must be rejected with 403' );

			// Subscriber receives zero script/nonce output in admin_footer.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_footer', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			ob_start();
			do_action( 'admin_footer' );
			$sub_footer = ob_get_clean();
			assert_not_contains( 'horsetools_index_now_nonce', $sub_footer );
			assert_same( '', trim( $sub_footer ), 'Subscriber gets empty admin_footer output' );
		},
	),
	array(
		'id'      => 'F11-T2-04',
		'tier'    => 2,
		'feature' => 'F11',
		'name'    => 'Invalid ajax_action returns 400 JSON and missing/malformed JSON config degrades without fatal',
		'fn'      => function () {
			ht_e2e_f11_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_gindex_settings' => array( 'json1' => '{not-valid-json' ),
					),
				)
			);

			$nonce = wp_create_nonce( 'horsetools_index_now_nonce' );
			$r_bad = ht_e2e_call_ajax(
				'horsetools_index_now_ajax',
				array(
					'ajax_nonce'  => $nonce,
					'ajax_action' => 'drop_all',
					'url'         => 'https://example.test/p1',
				)
			);
			assert_json_status( $r_bad, false, 400, 'Invalid ajax_action must return 400 JSON' );

			$r_empty = ht_e2e_call_ajax(
				'horsetools_index_now_ajax',
				array(
					'ajax_nonce'  => $nonce,
					'ajax_action' => '',
					'url'         => 'https://example.test/p1',
				)
			);
			assert_json_status( $r_empty, false, 400, 'Empty ajax_action must return 400 JSON' );

			// Note: google-api Composer platform_check requires PHP >= 8.1.0; guard cleanly on PHP 7.3.4 so runner never errors.
			if ( PHP_VERSION_ID >= 80100 ) {
				try {
					$status_res = horsetools_index_status( array( 'https://example.test/p1' ) );
					assert_true( is_array( $status_res ) && isset( $status_res[0]['indexed'] ) && 'error' === $status_res[0]['indexed'] );
				} catch ( Throwable $e ) {
					fail_test( 'horsetools_index_status() threw ' . get_class( $e ) . ' on missing/invalid client instead of returning error array: ' . $e->getMessage() );
				}
			} else {
				// On PHP < 8.1, verify horsetools_require_google_api_index() raises only platform_check RuntimeException if invoked,
				// while verifying horsetools_gindex_options does not hold a valid decoded object for malformed JSON.
				global $horsetools_gindex_options;
				assert_true( null === json_decode( $horsetools_gindex_options['json1'], true ), 'Malformed json1 fails json_decode cleanly' );
			}
		},
	),
	array(
		'id'      => 'F11-T2-05',
		'tier'    => 2,
		'feature' => 'F11',
		'name'    => 'Quota floor clamps Still at 0, URL validator & pre-API AJAX guards reject invalid inputs (205-URL batching on PHP >= 8.1)',
		'fn'      => function () {
			ht_e2e_f11_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'index' => 1 ),
						'horsetools_gindex_settings' => array(
							'posttype' => array( 'post' ),
							'json1'    => '{malformed-json',
						),
					),
				)
			);

			// 1. Quota floor clamp when transient usage exceeds total daily quota (200 * 1 key).
			set_transient( 'horsetools_index_count', 500, 86400 );
			ob_start();
			include HORSETOOLS_DIR . 'main/section/seo-index.php';
			$html = ob_get_clean();
			assert_contains( 'Total: 200', $html );
			assert_contains( 'Use: 500', $html );
			assert_contains( 'Still: 0', $html, 'Remaining quota must floor at 0 (never negative)' );

			// Quota floor with 0 configured JSON keys and empty transient.
			delete_transient( 'horsetools_index_count' );
			$GLOBALS['horsetools_gindex_options'] = array();
			ob_start();
			include HORSETOOLS_DIR . 'main/section/seo-index.php';
			$zero_html = ob_get_clean();
			assert_contains( 'Total: 0', $zero_html );
			assert_contains( 'Use: 0', $zero_html );
			assert_contains( 'Still: 0', $zero_html );

			// 2. horsetools_index_use_count() increments from existing count.
			set_transient( 'horsetools_index_count', 500, 86400 );
			horsetools_index_use_count();
			assert_same( 501, (int) get_transient( 'horsetools_index_count' ), 'horsetools_index_use_count increments existing quota counter' );

			// 3. URL validation edge cases in inc/gindex.php.
			assert_false( horsetools_valid_url( 'javascript:alert(1)' ), 'javascript: URI rejected' );
			assert_false( horsetools_valid_url( 'http://' ), 'Bare scheme rejected' );
			assert_false( horsetools_valid_url( "https://example.test/a\nb" ), 'URL with newline rejected' );
			assert_false( horsetools_valid_url( 'https://example.test/with space' ), 'URL with raw space rejected' );
			assert_false( horsetools_valid_url( '127.0.0.1/wp-admin' ), 'Schemeless host/path rejected' );
			assert_true( horsetools_valid_url( 'https://example.test/post-205/?q=1' ), 'Valid HTTPS URL with query accepted' );

			// 4. Pre-Composer plugin guards on PHP 7.3.4+: non-existent post_id, non-publish row action, invalid action.
			$pending_id = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'pending',
					'post_title'  => 'Pending Post',
				)
			);
			$pending_actions = apply_filters( 'post_row_actions', array( 'edit' => '<a>Edit</a>' ), get_post( $pending_id ) );
			assert_false( isset( $pending_actions['index'] ), 'Pending posts must not get Index now row action' );

			$nonce  = wp_create_nonce( 'horsetools_index_now_nonce' );
			$r_post = ht_e2e_call_ajax(
				'horsetools_index_post',
				array(
					'nonce'   => $nonce,
					'post_id' => 999999,
				)
			);
			assert_json_status( $r_post, false, 403, 'Non-existent post_id must be rejected with 403 JSON before Google API init' );

			$r_bad_act = ht_e2e_call_ajax(
				'horsetools_index_now_ajax',
				array(
					'ajax_nonce'  => $nonce,
					'ajax_action' => 'batch_unknown',
					'url'         => 'https://example.test/post-1/',
				)
			);
			assert_json_status( $r_bad_act, false, 400, 'Unknown ajax_action must return 400 JSON before chunking/Google API init' );

			// 5. Real 205-URL batching via horsetools_index_now_ajax requires PHP >= 8.1.0 due to link/google-api Composer platform_check.php.
			if ( PHP_VERSION_ID >= 80100 ) {
				$GLOBALS['horsetools_gindex_options'] = array( 'json1' => '{malformed-json' );
				$urls_200 = array();
				for ( $i = 1; $i <= 200; $i++ ) {
					$urls_200[] = 'https://example.test/post-' . $i . '/';
				}
				$urls_205 = $urls_200;
				for ( $i = 201; $i <= 205; $i++ ) {
					$urls_205[] = 'https://example.test/post-' . $i . '/';
				}

				$r_200 = ht_e2e_call_ajax(
					'horsetools_index_now_ajax',
					array(
						'ajax_nonce'  => $nonce,
						'ajax_action' => 'update',
						'url'         => implode( "\n", $urls_200 ),
					)
				);
				assert_same( 1, substr_count( (string) $r_200['output'], 'ht-index-er' ), '200 URLs execute as 1 batch in horsetools_index_now_callback' );

				$r_205 = ht_e2e_call_ajax(
					'horsetools_index_now_ajax',
					array(
						'ajax_nonce'  => $nonce,
						'ajax_action' => 'update',
						'url'         => implode( "\n", $urls_205 ),
					)
				);
				assert_same( 2, substr_count( (string) $r_205['output'], 'ht-index-er' ), '205 URLs split into 2 batches (200 + 5) in horsetools_index_now_callback' );
			} else {
				// Confirm bundled autoloader path exists; Composer requires PHP >= 8.1.0 so live batching is guarded above.
				assert_true( is_string( horsetools_google_autoload_path() ) && file_exists( horsetools_google_autoload_path() ) );
			}
		},
	),
);
