<?php
/**
 * Horse Tools E2E — Feature F16: Accounts, Users, SMTP Mail & Diagnostics.
 *
 * PHP 7.3.4 compatible. Opaque-box, requirement-driven Tier 1 & Tier 2 tests.
 */

if ( ! function_exists( 'ht_e2e_f16_boot' ) ) {
	function ht_e2e_f16_boot( array $config = array() ) {
		ht_e2e_reset_wp( $config );
		$map = array(
			'horsetools_settings'        => 'horsetools_options',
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

if ( ! function_exists( 'ht_e2e_f16_script_enqueued' ) ) {
	function ht_e2e_f16_script_enqueued( $handle ) {
		return isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts'][ $handle ] );
	}
}

if ( ! function_exists( 'ht_e2e_f16_run_isolated' ) ) {
	/**
	 * Run a snippet in an isolated PHP_BINARY child process so raw `exit;` / `die;`
	 * paths (e.g. horsetools_restrict_admin_access) turn into clean assertions instead of worker errors.
	 */
	function ht_e2e_f16_run_isolated( array $boot_config, $php_code ) {
		if ( empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
			ht_e2e_reset_wp();
		}
		$sandbox  = $GLOBALS['ht_e2e_state']['sandbox_dir'];
		$shim     = str_replace( '\\', '/', HORSETOOLS_REPO_ROOT . '/tools/e2e/lib/wp-shim.php' );
		$cfg_file = $sandbox . '/ht-f16-cfg-' . uniqid( '', true ) . '.ser';
		$run_file = $sandbox . '/ht-f16-run-' . uniqid( '', true ) . '.php';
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
			. "  \$__map = array('horsetools_settings'=>'horsetools_options','horsetools_extend_settings'=>'horsetools_extend_options');\n"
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
		'id'      => 'F16-T1-01',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'Author-only post/media restriction scopes non-admins to own ID and User ID column renders user ID',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'server'  => array( 'REQUEST_URI' => '/wp-admin/edit.php' ),
					'options' => array(
						'horsetools_settings' => array(
							'user'       => '1',
							'user-post1' => '1',
							'user-id1'   => '1',
						),
					),
				)
			);

			$author_id = wp_insert_user( array( 'user_login' => 'writer1', 'role' => 'author' ) );

			// 1. Non-admin on /wp-admin/edit.php gets author set on parse_query.
			wp_set_current_user( $author_id );
			$q_author = new WP_Query();
			do_action( 'parse_query', $q_author );
			assert_same( $author_id, $q_author->get( 'author' ), 'Author on edit.php must be scoped to own author ID' );

			// Non-edit.php URI must NOT restrict parse_query.
			$_SERVER['REQUEST_URI'] = '/wp-admin/users.php';
			$q_users                = new WP_Query();
			do_action( 'parse_query', $q_users );
			assert_same( '', $q_users->get( 'author' ), 'Non-edit.php URI must not set author filter' );

			// Media library attachment query restricts non-admin to own ID.
			$att_query = apply_filters( 'ajax_query_attachments_args', array( 'post_type' => 'attachment' ) );
			assert_same( $author_id, $att_query['author'], 'Non-admin media query must filter by author' );

			// 2. Admin (manage_options) sees unfiltered posts & media.
			wp_set_current_user( 1 );
			$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php';
			$q_admin                = new WP_Query();
			do_action( 'parse_query', $q_admin );
			assert_same( '', $q_admin->get( 'author' ), 'Admin must see all authors posts' );

			$admin_att = apply_filters( 'ajax_query_attachments_args', array( 'post_type' => 'attachment' ) );
			assert_false( isset( $admin_att['author'] ), 'Admin media query must remain unfiltered' );

			// 3. User ID column.
			$cols = apply_filters( 'manage_users_columns', array( 'username' => 'Username' ) );
			assert_array_has_key( 'user_id', $cols );
			assert_same( 'User ID', $cols['user_id'] );
			assert_same( $author_id, apply_filters( 'manage_users_custom_column', '', 'user_id', $author_id ) );
			assert_same( 'keep', apply_filters( 'manage_users_custom_column', 'keep', 'email', $author_id ) );
		},
	),
	array(
		'id'      => 'F16-T1-02',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'Block wp-admin redirects non-admins (skips DOING_AJAX) and hide admin bar honors All vs User modes',
		'fn'      => function () {
			$sub_id = 2;
			$users  = array(
				1       => array( 'ID' => 1, 'user_login' => 'admin', 'roles' => array( 'administrator' ), 'allcaps' => ht_e2e_role_caps( 'administrator' ) ),
				$sub_id => array( 'ID' => $sub_id, 'user_login' => 'sub_wp', 'roles' => array( 'subscriber' ), 'allcaps' => ht_e2e_role_caps( 'subscriber' ) ),
			);

			// 1. Non-admin hitting wp-admin without DOING_AJAX redirects to home_url().
			$iso_block = ht_e2e_f16_run_isolated(
				array(
					'context'         => array( 'is_admin' => true ),
					'current_user_id' => $sub_id,
					'users'           => $users,
					'options'         => array(
						'horsetools_settings' => array( 'user' => '1', 'user-wp1' => '1' ),
					),
				),
				'do_action("admin_init"); return "not_redirected";'
			);
			assert_same( 'redirect', $iso_block['last_response']['type'], 'Non-admin on wp-admin must redirect' );
			assert_same( 'https://example.test/', $iso_block['last_response']['url'] );

			// 2. When DOING_AJAX is defined, non-admin is NOT blocked from admin_init.
			$iso_ajax = ht_e2e_f16_run_isolated(
				array(
					'context'         => array( 'is_admin' => true, 'doing_ajax' => true ),
					'current_user_id' => $sub_id,
					'users'           => $users,
					'options'         => array(
						'horsetools_settings' => array( 'user' => '1', 'user-wp1' => '1' ),
					),
				),
				'define("DOING_AJAX", true); do_action("admin_init"); return "allowed";'
			);
			assert_same( 'allowed', $iso_ajax['ret'], 'DOING_AJAX must bypass wp-admin restriction' );

			// 3. Admin is never blocked from wp-admin.
			$iso_admin = ht_e2e_f16_run_isolated(
				array(
					'context'         => array( 'is_admin' => true ),
					'current_user_id' => 1,
					'users'           => $users,
					'options'         => array(
						'horsetools_settings' => array( 'user' => '1', 'user-wp1' => '1' ),
					),
				),
				'do_action("admin_init"); return "admin_ok";'
			);
			assert_same( 'admin_ok', $iso_admin['ret'] );

			// 4. Hide admin bar: 'User' hides for non-admin, preserves for admin; 'All' hides for admin too.
			ht_e2e_f16_boot(
				array(
					'context'         => array( 'is_admin' => false, 'admin_bar_showing' => true ),
					'current_user_id' => 1,
					'users'           => $users,
					'options'         => array(
						'horsetools_settings' => array( 'user' => '1', 'user-bar1' => '1', 'user-bar11' => 'User' ),
					),
				)
			);
			do_action( 'after_setup_theme' );
			assert_true( is_admin_bar_showing(), 'User mode must keep admin bar visible for admin' );

			wp_set_current_user( $sub_id );
			do_action( 'after_setup_theme' );
			assert_false( is_admin_bar_showing(), 'User mode must hide admin bar for subscriber' );

			$GLOBALS['ht_e2e_state']['context']['admin_bar_showing'] = true;
			wp_set_current_user( 1 );
			$GLOBALS['horsetools_options']['user-bar11'] = 'All';
			do_action( 'after_setup_theme' );
			assert_false( is_admin_bar_showing(), 'All mode must hide admin bar even for admin' );
		},
	),
	array(
		'id'      => 'F16-T1-03',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'Custom avatar saves attachment ID, enqueues upload-avatar.js, and filters get_avatar / get_avatar_url',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context'       => array( 'is_admin' => true ),
					'caps_override' => array( 'edit_user' => true ),
					'options'       => array(
						'horsetools_settings' => array(
							'user'      => '1',
							'user-upav1'=> '1',
						),
					),
				)
			);

			do_action( 'admin_enqueue_scripts' );
			assert_true( ht_e2e_f16_script_enqueued( 'horsetools-avatar' ), 'upload-avatar.js should be enqueued' );

			$uid = wp_insert_user(
				array(
					'user_login'   => 'avataruser',
					'user_email'   => 'av@example.test',
					'display_name' => 'Avatar Owner',
					'role'         => 'author',
				)
			);
			$att_id = wp_insert_attachment(
				array( 'post_title' => 'My Avatar', 'post_mime_type' => 'image/png' ),
				wp_upload_dir()['path'] . '/my-avatar.png'
			);

			$_POST['horsetools_image_id'] = (string) $att_id;
			do_action( 'personal_options_update', $uid );
			assert_same( $att_id, (int) get_user_meta( $uid, 'horsetoolspic', true ) );

			// Profile UI renders #horsetools-img and #horsetools_image_id.
			ob_start();
			do_action( 'show_user_profile', get_userdata( $uid ) );
			$profile_html = ob_get_clean();
			assert_contains( 'id="horsetools-img"', $profile_html );
			assert_contains( 'my-avatar.png', $profile_html );
			assert_contains( 'value="' . $att_id . '"', $profile_html );

			// get_avatar works with ID, email, and comment object.
			$img_by_id = apply_filters( 'get_avatar', '<img src="gravatar"/>', $uid, 64, '', '' );
			assert_contains( 'my-avatar.png', $img_by_id );
			assert_contains( 'alt="Avatar Owner"', $img_by_id );
			assert_contains( 'width="64"', $img_by_id );

			$img_by_email = apply_filters( 'get_avatar', '<img src="gravatar"/>', 'av@example.test', 48, '', '' );
			assert_contains( 'my-avatar.png', $img_by_email );

			$comment_obj    = (object) array( 'user_id' => $uid );
			$img_by_comment = apply_filters( 'get_avatar', '<img src="gravatar"/>', $comment_obj, 32, '', '' );
			assert_contains( 'my-avatar.png', $img_by_comment );

			// get_avatar_url returns custom URL.
			$url = apply_filters( 'get_avatar_url', 'https://gravatar.test/a.png', $uid, array() );
			assert_contains( 'my-avatar.png', $url );
		},
	),
	array(
		'id'      => 'F16-T1-04',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'PHPMailer SMTP config migrates starttls->tls and 8 SMTP presets support detection, MX mapping, and From mismatch warning',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'mail'         => '1',
							'mail-preset'  => 'gmail',
							'mail-gsmtp1'  => '1',
							'mail-gsmtp11' => 'Horse Site',
							'mail-gsmtp12' => 'info@example.test',
							'mail-gsmtp13' => 'owner@gmail.com',
							'mail-gsmtp14' => 'app-pass-1234',
							'mail-gsmtp15' => 'smtp.gmail.com',
							'mail-gsmtp16' => '587',
							'mail-gsmtp17' => 'starttls',
							'mail-gsmtp18' => '1',
						),
					),
				)
			);

			$phpmailer = new stdClass();
			do_action( 'phpmailer_init', $phpmailer );
			assert_same( 'smtp', $phpmailer->Mailer );
			assert_true( $phpmailer->SMTPAuth );
			assert_same( 'Horse Site', $phpmailer->FromName );
			assert_same( 'info@example.test', $phpmailer->From );
			assert_same( 'owner@gmail.com', $phpmailer->Username );
			assert_same( 'app-pass-1234', $phpmailer->Password );
			assert_same( 'smtp.gmail.com', $phpmailer->Host );
			assert_same( '587', $phpmailer->Port );
			assert_same( 'tls', $phpmailer->SMTPSecure, 'Legacy starttls must migrate to tls on read' );

			// 8 presets check.
			$presets = horsetools_mail_presets();
			assert_count( 8, $presets );
			foreach ( array( 'gmail', 'brevo', 'resend', 'sendgrid', 'mailgun', 'zoho', 'microsoft', 'yandex' ) as $pk ) {
				assert_array_has_key( $pk, $presets );
			}
			assert_same( 'resend', $presets['resend']['user'] );
			assert_same( 'apikey', $presets['sendgrid']['user'] );
			assert_same( '465', $presets['yandex']['port'] );
			assert_same( 'ssl', $presets['yandex']['enc'] );

			assert_same( 'gmail', horsetools_mail_preset_detect() );
			assert_same( 'gmail', horsetools_mail_preset_for_mx( 'google' ) );
			assert_same( 'zoho', horsetools_mail_preset_for_mx( 'zoho' ) );
			assert_same( 'microsoft', horsetools_mail_preset_for_mx( 'microsoft' ) );
			assert_same( 'yandex', horsetools_mail_preset_for_mx( 'yandex' ) );
			assert_same( '', horsetools_mail_preset_for_mx( 'larksuite' ) );
			assert_same( '', horsetools_mail_preset_for_mx( 'cpanel' ) );

			// Gmail with mismatched From vs Username triggers warning.
			$warn = horsetools_mail_from_warning();
			assert_contains( 'owner@gmail.com', $warn );
			assert_contains( 'info@example.test', $warn );

			// Matching From clears warning.
			$GLOBALS['horsetools_options']['mail-gsmtp12'] = 'OWNER@GMAIL.COM';
			assert_same( '', horsetools_mail_from_warning() );
		},
	),
	array(
		'id'      => 'F16-T1-05',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'DNS diagnostics evaluate multi-chunk SPF, CIDR, include, DMARC, MX, SMTP skip, and delivery proof lifecycle',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'server'  => array( 'SERVER_ADDR' => '198.51.100.42' ),
					'options' => array(
						'home'                => 'https://www.mailtest.example',
						'horsetools_settings' => array(
							'mail'         => '1',
							'mail-gsmtp15' => 'smtp.resend.com',
							'mail-gsmtp16' => '587',
						),
					),
				)
			);

			// Seed port25 & rDNS transients so no live socket/DNS calls occur.
			set_transient( 'horsetools_mail_port25', 'blocked', HOUR_IN_SECONDS );
			set_transient( 'horsetools_mail_rdns_' . md5( '198.51.100.42' ), 'nameless', HOUR_IN_SECONDS );

			// Multi-chunk TXT (>255 chars) with include: + CIDR.
			ht_e2e_mock_dns(
				'mailtest.example',
				array(
					'TXT' => array(
						array( 'entries' => array( 'v=spf1 include:_spf.mailtest.example ', '~all' ) ),
					),
					'MX'  => array(
						array( 'pri' => 20, 'target' => 'alt1.aspmx.l.google.com.' ),
						array( 'pri' => 10, 'target' => 'aspmx.l.google.com.' ),
					),
				)
			);
			ht_e2e_mock_dns(
				'_spf.mailtest.example',
				array(
					'TXT' => array(
						array( 'txt' => 'v=spf1 ip4:198.51.100.0/24 -all' ),
					),
				)
			);
			ht_e2e_mock_dns(
				'_dmarc.mailtest.example',
				array(
					'TXT' => array(
						array( 'txt' => 'v=DMARC1; p=quarantine;' ),
					),
				)
			);

			assert_same( 'mailtest.example', horsetools_mail_domain() );
			assert_same( 'v=spf1 include:_spf.mailtest.example ~all', horsetools_mail_spf( 'mailtest.example' ) );
			assert_same( 'v=DMARC1; p=quarantine;', horsetools_mail_dmarc( 'mailtest.example' ) );
			assert_same( array( 'aspmx.l.google.com', 'alt1.aspmx.l.google.com' ), horsetools_mail_mx( 'mailtest.example' ) );
			assert_same( 'google', horsetools_mail_guess_provider()['key'] );

			$budget = 10;
			assert_same( 'pass', horsetools_mail_spf_eval( '198.51.100.42', 'mailtest.example', $budget ) );
			$budget2 = 10;
			assert_same( 'softfail', horsetools_mail_spf_eval( '203.0.113.99', 'mailtest.example', $budget2 ) );

			// Without SMTP: findings include bad (nameless + blocked) and ok (SPF pass), sorted worst-first.
			$findings_nosmtp = horsetools_mail_findings();
			assert_same( 'bad', $findings_nosmtp[0]['level'] );
			$levels = array_column( $findings_nosmtp, 'level' );
			assert_contains( 'ok', $levels );

			// With SMTP enabled (mail-gsmtp1): rDNS, port25, and server-IP SPF checks are skipped!
			$GLOBALS['horsetools_options']['mail-gsmtp1'] = '1';
			$findings_smtp = horsetools_mail_findings();
			assert_count( 0, $findings_smtp, 'With SMTP + valid SPF/DMARC/MX, findings should be empty' );

			// Delivery proof lifecycle: send -> inbox -> stale on config change.
			$sent = horsetools_mail_proof_send( 'owner@mailtest.example' );
			assert_true( $sent );
			assert_same( 'sent', horsetools_mail_proof()['state'] );
			assert_same( 'warn', horsetools_mail_proof_row()['status'] );

			assert_true( horsetools_mail_proof_answer( 'inbox' ) );
			assert_same( 'inbox', horsetools_mail_proof()['state'] );
			assert_same( 'pass', horsetools_mail_proof_row()['status'] );
			assert_false( horsetools_mail_proof()['stale'] );

			$GLOBALS['horsetools_options']['mail-gsmtp15'] = 'smtp.gmail.com';
			assert_true( horsetools_mail_proof()['stale'] );
			assert_same( 'warn', horsetools_mail_proof_row()['status'] );
		},
	),
	array(
		'id'      => 'F16-T1-06',
		'tier'    => 1,
		'feature' => 'F16',
		'name'    => 'Legacy mail hooks (mail-com1, mail-com2, mail-new1) notify on approved comments/replies and registration while skipping spam/self',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'mail'       => '1',
							'mail-com1'  => '1',
							'mail-com2'  => '1',
							'mail-new1'  => '1',
							'mail-new11' => 'Welcome aboard!',
							'mail-new12' => '<p>Account ready</p>',
						),
					),
				)
			);

			$author_id = wp_insert_user(
				array(
					'user_login'   => 'postwriter',
					'user_email'   => 'postwriter@example.test',
					'display_name' => 'Post Writer',
					'role'         => 'author',
				)
			);
			$pid = wp_insert_post(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
					'post_author' => $author_id,
					'post_title'  => 'Mail Post',
				)
			);

			// Seed parent comment (#10).
			$GLOBALS['ht_e2e_state']['comments'][10] = (object) array(
				'comment_ID'           => 10,
				'comment_post_ID'      => $pid,
				'comment_parent'       => 0,
				'comment_approved'     => '1',
				'comment_author_email' => 'parent@example.test',
			);

			// 1. Approved reply from different user -> notifies parent (mail-com1) AND post author (mail-com2).
			$c_reply = (object) array(
				'comment_ID'           => 11,
				'comment_post_ID'      => $pid,
				'comment_parent'       => 10,
				'comment_approved'     => '1',
				'comment_author_email' => 'replier@example.test',
			);
			$GLOBALS['ht_e2e_state']['comments'][11] = $c_reply;
			do_action( 'wp_insert_comment', 11, $c_reply );
			do_action( 'comment_post', 11, '1' );

			$sent_tos = array_column( $GLOBALS['ht_e2e_state']['mail']['sent'], 'to' );
			assert_contains( 'parent@example.test', $sent_tos );
			assert_contains( 'postwriter@example.test', $sent_tos );

			// 2. Spam/unapproved and self-reply/author-self-comment must NOT send emails.
			$GLOBALS['ht_e2e_state']['mail']['sent'] = array();
			$c_spam = (object) array(
				'comment_ID'           => 12,
				'comment_post_ID'      => $pid,
				'comment_parent'       => 10,
				'comment_approved'     => 'spam',
				'comment_author_email' => 'spammer@example.test',
			);
			$GLOBALS['ht_e2e_state']['comments'][12] = $c_spam;
			do_action( 'wp_insert_comment', 12, $c_spam );
			do_action( 'comment_post', 12, 'spam' );

			$c_self = (object) array(
				'comment_ID'           => 13,
				'comment_post_ID'      => $pid,
				'comment_parent'       => 10,
				'comment_approved'     => '1',
				'comment_author_email' => 'PARENT@example.test',
			);
			$GLOBALS['ht_e2e_state']['comments'][13] = $c_self;
			do_action( 'wp_insert_comment', 13, $c_self );
			assert_count( 0, $GLOBALS['ht_e2e_state']['mail']['sent'], 'Spam and self-reply must not email parent' );

			// 3. New user welcome email (mail-new1).
			$new_uid = wp_insert_user(
				array(
					'user_login' => 'newbie',
					'user_email' => 'newbie@example.test',
					'role'       => 'subscriber',
				)
			);
			do_action( 'user_register', $new_uid );
			assert_count( 1, $GLOBALS['ht_e2e_state']['mail']['sent'] );
			assert_same( 'newbie@example.test', $GLOBALS['ht_e2e_state']['mail']['sent'][0]['to'] );
			assert_same( 'Welcome aboard!', $GLOBALS['ht_e2e_state']['mail']['sent'][0]['subject'] );
			assert_contains( 'Account ready', $GLOBALS['ht_e2e_state']['mail']['sent'][0]['message'] );
		},
	),

	// =========================================================================
	// TIER 2 — BOUNDARY, SECURITY & ERROR HANDLING
	// =========================================================================
	array(
		'id'      => 'F16-T2-01',
		'tier'    => 2,
		'feature' => 'F16',
		'name'    => 'Avatar enforces edit_user IDOR defense, rejects non-attachment IDs/XSS strings, and escapes display_name',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'user' => '1', 'user-upav1' => '1' ),
					),
				)
			);

			$victim_id = wp_insert_user(
				array(
					'user_login'   => 'victim',
					'user_email'   => 'victim@example.test',
					'display_name' => "Bob' onerror='alert(1)\" onmouseover=\"evil()",
					'role'         => 'author',
				)
			);
			$sub_id = wp_insert_user( array( 'user_login' => 'attacker', 'role' => 'subscriber' ) );

			$att_id  = wp_insert_attachment( array( 'post_title' => 'Av' ), wp_upload_dir()['path'] . '/av.png' );
			$post_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Normal Post' ) );
			update_user_meta( $victim_id, 'horsetoolspic', $att_id );

			// 1. Subscriber without edit_user cannot overwrite victim's avatar (IDOR).
			wp_set_current_user( $sub_id );
			$_POST['horsetools_image_id'] = '0';
			do_action( 'edit_user_profile_update', $victim_id );
			assert_same( $att_id, (int) get_user_meta( $victim_id, 'horsetoolspic', true ), 'IDOR update without edit_user must be blocked' );

			// 2. Authorized editor passing a non-attachment post ID or XSS payload stores 0.
			wp_set_current_user( 1 );
			$GLOBALS['ht_e2e_state']['caps_override'] = array( 'edit_user' => true );

			$_POST['horsetools_image_id'] = (string) $post_id;
			do_action( 'edit_user_profile_update', $victim_id );
			assert_same( 0, (int) get_user_meta( $victim_id, 'horsetoolspic', true ), 'Non-attachment post ID must coerce to 0' );

			$_POST['horsetools_image_id'] = '<script>alert(1)</script>';
			do_action( 'edit_user_profile_update', $victim_id );
			assert_same( 0, (int) get_user_meta( $victim_id, 'horsetoolspic', true ), 'XSS payload in avatar ID must coerce to 0' );

			// 3. display_name with quotes must be esc_attr-escaped in get_avatar output.
			update_user_meta( $victim_id, 'horsetoolspic', $att_id );
			$rendered = apply_filters( 'get_avatar', '<img/>', $victim_id, 40, '', '' );
			assert_not_contains( "onerror='alert(1)'", $rendered );
			assert_not_contains( 'onmouseover="evil()', $rendered );
			assert_contains( '&quot;', $rendered );
		},
	),
	array(
		'id'      => 'F16-T2-02',
		'tier'    => 2,
		'feature' => 'F16',
		'name'    => 'SPF evaluator enforces 10-lookup RFC 7208 budget, include-loop depth limit, ptr/exists unknown, and private SERVER_ADDR',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'server'  => array( 'SERVER_ADDR' => '127.0.0.1' ),
				)
			);

			// 1. Private/loopback/reserved SERVER_ADDR returns ''.
			assert_same( '', horsetools_mail_server_ip(), '127.0.0.1 must return empty server IP' );
			$_SERVER['SERVER_ADDR'] = '10.0.0.5';
			assert_same( '', horsetools_mail_server_ip(), '10.0.0.5 must return empty server IP' );
			$_SERVER['SERVER_ADDR'] = '192.168.1.10';
			assert_same( '', horsetools_mail_server_ip(), '192.168.1.10 must return empty server IP' );
			$_SERVER['SERVER_ADDR'] = 'not-an-ip';
			assert_same( '', horsetools_mail_server_ip(), 'Invalid SERVER_ADDR must return empty string' );

			// 2. Self-including SPF loop terminates at depth > 5 with 'unknown'.
			ht_e2e_mock_dns( 'loop.example', array( 'TXT' => array( array( 'txt' => 'v=spf1 include:loop.example -all' ) ) ) );
			$b_loop = 10;
			assert_same( 'unknown', horsetools_mail_spf_eval( '198.51.100.1', 'loop.example', $b_loop ) );

			// 3. >10 DNS lookups budget exhaustion returns 'unknown'.
			$includes = array();
			for ( $i = 1; $i <= 11; $i++ ) {
				$inc        = "inc{$i}.example";
				$includes[] = 'include:' . $inc;
				ht_e2e_mock_dns( $inc, array( 'TXT' => array( array( 'txt' => 'v=spf1 ip4:203.0.113.1 -all' ) ) ) );
			}
			ht_e2e_mock_dns( 'heavy.example', array( 'TXT' => array( array( 'txt' => 'v=spf1 ' . implode( ' ', $includes ) . ' -all' ) ) ) );
			$b_heavy = 10;
			assert_same( 'unknown', horsetools_mail_spf_eval( '198.51.100.1', 'heavy.example', $b_heavy ) );

			// 4. ptr and exists mechanisms return 'unknown' rather than guessing fail.
			ht_e2e_mock_dns( 'ptr.example', array( 'TXT' => array( array( 'txt' => 'v=spf1 ptr -all' ) ) ) );
			$b_ptr = 10;
			assert_same( 'unknown', horsetools_mail_spf_eval( '198.51.100.1', 'ptr.example', $b_ptr ) );

			ht_e2e_mock_dns( 'exists.example', array( 'TXT' => array( array( 'txt' => 'v=spf1 exists:%{i}.spf.example -all' ) ) ) );
			$b_ex = 10;
			assert_same( 'unknown', horsetools_mail_spf_eval( '198.51.100.1', 'exists.example', $b_ex ) );
		},
	),
	array(
		'id'      => 'F16-T2-03',
		'tier'    => 2,
		'feature' => 'F16',
		'name'    => 'SMTP protocol whitelist rejects invalid enc, port clamps 0..65535, and raw password stays unexposed in proof',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context'       => array( 'is_admin' => true ),
					'caps_override' => array( 'unfiltered_html' => false ),
					'options'       => array(
						'horsetools_settings' => array(
							'mail'         => '1',
							'mail-gsmtp1'  => '1',
							'mail-gsmtp14' => '  P@ss <word>!  ',
							'mail-gsmtp16' => '587',
							'mail-gsmtp17' => 'sslv3',
						),
					),
				)
			);

			// 1. Disallowed SMTPSecure coerces to ''.
			$pm = new stdClass();
			do_action( 'phpmailer_init', $pm );
			assert_same( '', $pm->SMTPSecure, 'Disallowed SMTPSecure protocol must coerce to empty string' );

			// 2. Port clamping & raw password preservation via horsetools_sanitize_main().
			$san_low = horsetools_sanitize_main(
				array(
					'mail-gsmtp14' => '  P@ss <word>!  ',
					'mail-gsmtp16' => '-42',
				)
			);
			assert_same( '  P@ss <word>!  ', $san_low['mail-gsmtp14'], 'SMTP password must survive byte-for-byte even without unfiltered_html' );
			assert_same( 0, (int) $san_low['mail-gsmtp16'], 'Negative SMTP port must clamp to 0' );

			$san_high = horsetools_sanitize_main( array( 'mail-gsmtp16' => '99999' ) );
			assert_same( 65535, (int) $san_high['mail-gsmtp16'], 'SMTP port > 65535 must clamp to 65535' );

			// 3. Proof mark changes on password length change and never stores raw password.
			$mark1 = horsetools_mail_config_mark();
			horsetools_mail_proof_send( 'a@example.test' );
			$proof_opt = get_option( HORSETOOLS_MAIL_PROOF );
			assert_not_contains( 'P@ss', serialize( $proof_opt ) );

			$GLOBALS['horsetools_options']['mail-gsmtp14'] = 'longer-password-value';
			$mark2 = horsetools_mail_config_mark();
			assert_not_same( $mark1, $mark2 );
		},
	),
	array(
		'id'      => 'F16-T2-04',
		'tier'    => 2,
		'feature' => 'F16',
		'name'    => 'Delivery proof rejects malformed email/answer state and expires confirmed inbox status after 90 days',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
				)
			);

			// 1. Invalid email returns WP_Error and sends no email.
			$err = horsetools_mail_proof_send( 'not-an-email' );
			assert_true( is_wp_error( $err ) );
			assert_same( 'horsetools_mail_addr', $err->get_error_code() );
			assert_count( 0, $GLOBALS['ht_e2e_state']['mail']['sent'] );

			// 2. Valid send + invalid answer state rejected cleanly.
			assert_true( horsetools_mail_proof_send( 'ok@example.test' ) );
			assert_false( horsetools_mail_proof_answer( 'hacked' ) );
			assert_same( 'sent', horsetools_mail_proof()['state'] );

			// 3. Confirmed inbox older than 90 days degrades to 'warn'.
			assert_true( horsetools_mail_proof_answer( 'inbox' ) );
			$p         = get_option( HORSETOOLS_MAIL_PROOF );
			$p['when'] = time() - ( 91 * DAY_IN_SECONDS );
			update_option( HORSETOOLS_MAIL_PROOF, $p );
			$row = horsetools_mail_proof_row();
			assert_same( 'warn', $row['status'], 'Proof older than 90 days must degrade from pass to warn' );
		},
	),
	array(
		'id'      => 'F16-T2-05',
		'tier'    => 2,
		'feature' => 'F16',
		'name'    => 'Mail AJAX endpoints enforce 403 JSON cap-before-nonce on horsetools_send_email_ajax, mail_test, mail_answer, and mail_recheck',
		'fn'      => function () {
			ht_e2e_f16_boot(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'mail' => '1', 'mail-gsmtp1' => '1' ),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_mail', 'role' => 'subscriber' ) );

			// 1. Subscriber with INVALID nonce must get 403 JSON (capability checked BEFORE nonce).
			wp_set_current_user( $sub_id );
			foreach ( array( 'horsetools_send_email_ajax', 'horsetools_mail_test', 'horsetools_mail_answer', 'horsetools_mail_recheck' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'bad' ) );
				assert_json_status( $resp, false, 403, "Subscriber on {$act} must get 403 JSON before nonce check" );
			}

			// 2. Admin with INVALID nonce must get 403 JSON (never raw wp_die).
			wp_set_current_user( 1 );
			foreach ( array( 'horsetools_send_email_ajax', 'horsetools_mail_test', 'horsetools_mail_answer', 'horsetools_mail_recheck' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'bad' ) );
				assert_json_status( $resp, false, 403, "Invalid nonce on {$act} must return 403 JSON" );
			}
		},
	),
);
