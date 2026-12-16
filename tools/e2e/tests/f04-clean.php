<?php
/**
 * Horse Tools E2E — Feature F04: Database Cleanup (clean).
 */

return array(
	/* =====================================================================
	 * Tier 1 — Happy-Path Functional E2E
	 * ===================================================================== */
	array(
		'id'      => 'F04-T1-01',
		'tier'    => 1,
		'feature' => 'F04',
		'name'    => 'Live preview returns exact revision (>30d), auto-draft, trash, comment counts and estimated link/media bounds',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$old_date    = gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS );
			$recent_date = gmdate( 'Y-m-d H:i:s', time() - 5 * DAY_IN_SECONDS );

			$pub_id = wp_insert_post( array( 'post_title' => 'Published', 'post_status' => 'publish' ) );
			wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $pub_id, 'post_date' => $old_date, 'post_content' => '1234567890' ) );
			wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $pub_id, 'post_date' => $old_date, 'post_content' => 'abcdefghij' ) );
			wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $pub_id, 'post_date' => $recent_date, 'post_content' => 'recent' ) );
			wp_insert_post( array( 'post_status' => 'auto-draft', 'post_title' => 'AD1' ) );
			wp_insert_post( array( 'post_status' => 'auto-draft', 'post_title' => 'AD2' ) );
			wp_insert_post( array( 'post_status' => 'trash', 'post_title' => 'Trashed1' ) );
			wp_insert_attachment( array( 'post_title' => 'Att1' ) );
			wp_insert_attachment( array( 'post_title' => 'Att2' ) );

			$seed_comment = function ( $approved, $content ) use ( $pub_id ) {
				$cid = $GLOBALS['ht_e2e_state']['next_comment_id']++;
				$GLOBALS['ht_e2e_state']['comments'][ $cid ] = (object) array(
					'comment_ID'         => $cid,
					'comment_post_ID'    => $pub_id,
					'comment_approved'   => (string) $approved,
					'comment_content'    => $content,
					'comment_author_url' => '',
				);
			};
			$seed_comment( '1', 'Approved' );
			$seed_comment( '0', 'Pending 1' );
			$seed_comment( '0', 'Pending 2' );
			$seed_comment( 'spam', 'Spam 1' );
			$seed_comment( 'spam', 'Spam 2' );
			$seed_comment( 'spam', 'Spam 3' );
			$seed_comment( 'trash', 'Trash 1' );

			$resp = ht_e2e_call_ajax(
				'horsetools_clean_preview',
				array( 'security' => wp_create_nonce( 'horsetools_clean_preview' ) )
			);
			assert_json_status( $resp, true, 200 );

			$d = $resp['data'];
			assert_same( 2, $d['revisions']['count'], 'Only revisions >30d counted' );
			assert_false( $d['revisions']['estimated'] );
			assert_same( 20, $d['revisions']['size'] );
			assert_same( 2, $d['auto_drafts']['count'] );
			assert_same( 1, $d['trashed_posts']['count'] );
			assert_same( 2, $d['comments_pending']['count'] );
			assert_same( 3, $d['comments_spam']['count'] );
			assert_same( 1, $d['comments_trash']['count'] );
			assert_same( 7, $d['comments_links']['count'] );
			assert_true( $d['comments_links']['estimated'] );
			assert_same( 2, $d['media_404']['count'] );
			assert_true( $d['media_404']['estimated'] );
			assert_same( 2, $d['media_thumbs_404']['count'] );
			assert_true( $d['media_thumbs_404']['estimated'] );
		},
	),
	array(
		'id'      => 'F04-T1-02',
		'tier'    => 1,
		'feature' => 'F04',
		'name'    => 'Manual post cleanup AJAX deletes revisions >30d (with meta & before_delete_post), auto-drafts, and trashed posts',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$deleted_hooks = array();
			add_action(
				'before_delete_post',
				function ( $pid ) use ( &$deleted_hooks ) {
					$deleted_hooks[] = (int) $pid;
				}
			);

			$pub_id   = wp_insert_post( array( 'post_title' => 'Keep Published', 'post_status' => 'publish' ) );
			$draft_id = wp_insert_post( array( 'post_title' => 'Keep Draft', 'post_status' => 'draft' ) );
			$old_rev  = wp_insert_post(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $pub_id,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 35 * DAY_IN_SECONDS ),
					'meta_input'  => array( 'rev_meta' => 'purge' ),
				)
			);
			$new_rev = wp_insert_post(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $pub_id,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ),
				)
			);
			$ad_id    = wp_insert_post( array( 'post_status' => 'auto-draft', 'post_title' => 'Auto' ) );
			$trash_id = wp_insert_post( array( 'post_status' => 'trash', 'post_title' => 'Trashed' ) );

			$r_rev = ht_e2e_call_ajax( 'horsetools_delete_revisions', array( 'security' => wp_create_nonce( 'horsetools_post_revisions' ) ) );
			assert_json_status( $r_rev, true, 200 );
			assert_same( 1, $r_rev['data']['deleted_count'] );
			assert_same( null, get_post( $old_rev ) );
			assert_same( '', get_post_meta( $old_rev, 'rev_meta', true ), 'Postmeta cleaned on revision delete' );
			assert_contains( $old_rev, $deleted_hooks, 'before_delete_post fired' );
			assert_true( null !== get_post( $new_rev ), 'Recent revision preserved' );

			$r_ad = ht_e2e_call_ajax( 'horsetools_delete_auto_drafts', array( 'security' => wp_create_nonce( 'horsetools_post_drafts' ) ) );
			assert_json_status( $r_ad, true, 200 );
			assert_same( 1, $r_ad['data']['deleted_count'] );
			assert_same( null, get_post( $ad_id ) );
			assert_true( null !== get_post( $draft_id ), 'Regular draft preserved' );

			$r_tr = ht_e2e_call_ajax( 'horsetools_delete_all_trashed_posts', array( 'security' => wp_create_nonce( 'horsetools_post_trashed' ) ) );
			assert_json_status( $r_tr, true, 200 );
			assert_same( 1, $r_tr['data']['deleted_count'] );
			assert_same( null, get_post( $trash_id ) );
			assert_true( null !== get_post( $pub_id ), 'Published post preserved' );

			// Verify horsetools_clean_revision_keep_days filter is honored.
			add_filter(
				'horsetools_clean_revision_keep_days',
				function () {
					return 1;
				}
			);
			$r_rev2 = ht_e2e_call_ajax( 'horsetools_delete_revisions', array( 'security' => wp_create_nonce( 'horsetools_post_revisions' ) ) );
			assert_json_status( $r_rev2, true, 200 );
			assert_same( 1, $r_rev2['data']['deleted_count'], 'Filtered keep_days=1 removes 3-day-old revision' );
		},
	),
	array(
		'id'      => 'F04-T1-03',
		'tier'    => 1,
		'feature' => 'F04',
		'name'    => 'Manual comment cleanup AJAX clears pending, spam, trash, and body-link comments while sparing comment_author_url',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$pub_id = wp_insert_post( array( 'post_title' => 'Post', 'post_status' => 'publish' ) );
			$add_c  = function ( $approved, $content, $author_url = '' ) use ( $pub_id ) {
				$cid = $GLOBALS['ht_e2e_state']['next_comment_id']++;
				$GLOBALS['ht_e2e_state']['comments'][ $cid ] = (object) array(
					'comment_ID'         => $cid,
					'comment_post_ID'    => $pub_id,
					'comment_approved'   => (string) $approved,
					'comment_content'    => $content,
					'comment_author_url' => $author_url,
				);
				return $cid;
			};

			$c_pend  = $add_c( '0', 'Pending comment' );
			$c_spam  = $add_c( 'spam', 'Spammy comment' );
			$c_trash = $add_c( 'trash', 'Trashed comment' );
			$c_http  = $add_c( '1', 'Visit https://spam.test/deal' );
			$c_a     = $add_c( '1', 'Click <a href="https://a.test">here</a>' );
			$c_www   = $add_c( '1', 'See www.example.org today' );
			$c_legit = $add_c( '1', 'Thoughtful feedback with no body link.', 'https://author-website.test' );

			$r_spam = ht_e2e_call_ajax( 'horsetools_del_comenspam', array( 'security' => wp_create_nonce( 'horsetools_del_comenspam_nonce' ) ) );
			assert_json_status( $r_spam, true, 200 );
			assert_same( 1, $r_spam['data']['deleted_count'] );
			assert_same( null, get_comment( $c_spam ) );

			$r_trash = ht_e2e_call_ajax( 'horsetools_del_comentrash', array( 'security' => wp_create_nonce( 'horsetools_del_comentrash_nonce' ) ) );
			assert_json_status( $r_trash, true, 200 );
			assert_same( 1, $r_trash['data']['deleted_count'] );
			assert_same( null, get_comment( $c_trash ) );

			$r_pend = ht_e2e_call_ajax( 'horsetools_del_comenpend', array( 'security' => wp_create_nonce( 'horsetools_del_comenpend_nonce' ) ) );
			assert_json_status( $r_pend, true, 200 );
			assert_same( 1, $r_pend['data']['deleted_count'] );
			assert_same( null, get_comment( $c_pend ) );

			$r_link = ht_e2e_call_ajax( 'horsetools_del_comenlink', array( 'security' => wp_create_nonce( 'horsetools_del_comenlink_nonce' ) ) );
			assert_json_status( $r_link, true, 200 );
			assert_same( 3, $r_link['data']['deleted_count'] );
			assert_same( null, get_comment( $c_http ) );
			assert_same( null, get_comment( $c_a ) );
			assert_same( null, get_comment( $c_www ) );

			assert_true( null !== get_comment( $c_legit ), 'Legitimate comment with comment_author_url only must survive' );
		},
	),
	array(
		'id'      => 'F04-T1-04',
		'tier'    => 1,
		'feature' => 'F04',
		'name'    => 'Media cleanup removes 404 attachments, prunes missing thumbnail metadata, and deletes cropped sizes on disk',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$up         = wp_upload_dir();
			$orig_ok    = $up['path'] . '/photo-ok.jpg';
			$thumb_ok   = $up['path'] . '/photo-ok-150x150.jpg';
			$med_ok     = $up['path'] . '/photo-ok-300x300.jpg';
			$orig_404   = $up['path'] . '/missing-404.jpg';
			$large_404  = $up['path'] . '/photo-ok-1024x1024.jpg';

			file_put_contents( $orig_ok, 'orig' );
			file_put_contents( $thumb_ok, 'thumb' );
			file_put_contents( $med_ok, 'med' );

			$att_ok = wp_insert_attachment( array( 'post_title' => 'OK' ), $orig_ok );
			wp_update_attachment_metadata(
				$att_ok,
				array(
					'file'  => _wp_relative_upload_path( $orig_ok ),
					'sizes' => array(
						'thumbnail' => array( 'file' => 'photo-ok-150x150.jpg', 'width' => 150, 'height' => 150 ),
						'medium'    => array( 'file' => 'photo-ok-300x300.jpg', 'width' => 300, 'height' => 300 ),
						'large'     => array( 'file' => 'photo-ok-1024x1024.jpg', 'width' => 1024, 'height' => 1024 ),
					),
				)
			);
			$att_404 = wp_insert_attachment( array( 'post_title' => 'Missing' ), $orig_404 );

			// 1. Delete 404 attachments.
			$r_404 = ht_e2e_call_ajax( 'horsetools_delete_media', array( 'security' => wp_create_nonce( 'horsetools_media_del' ) ) );
			assert_json_status( $r_404, true, 200 );
			assert_same( 1, $r_404['data']['deleted_count'] );
			assert_same( 2, $r_404['data']['scanned'] );
			assert_same( null, get_post( $att_404 ) );
			assert_true( null !== get_post( $att_ok ) );

			// 2. Clean 404 thumbnail metadata entries (large is missing on disk; thumbnail & medium exist).
			$r_th = ht_e2e_call_ajax( 'horsetools_delete_media_thum', array( 'security' => wp_create_nonce( 'horsetools_media_thum_del' ) ) );
			assert_json_status( $r_th, true, 200 );
			assert_same( 1, $r_th['data']['deleted_count'] );
			assert_same( 1, $r_th['data']['scanned'] );
			$meta_after_th = wp_get_attachment_metadata( $att_ok );
			assert_false( isset( $meta_after_th['sizes']['large'] ), '404 thumbnail metadata removed' );
			assert_array_has_key( 'thumbnail', $meta_after_th['sizes'] );
			assert_array_has_key( 'medium', $meta_after_th['sizes'] );

			// 3. Delete cropped size 'medium' from disk and metadata.
			$r_crop = ht_e2e_call_ajax(
				'horsetools_delete_images_by_size',
				array(
					'security' => wp_create_nonce( 'horsetools_delete_crop_nonce' ),
					'size'     => 'medium',
				)
			);
			assert_json_status( $r_crop, true, 200 );
			assert_contains( 'Deleted medium: 1 images', $r_crop['data'] );
			assert_false( file_exists( $med_ok ), 'medium file unlinked' );
			assert_true( file_exists( $thumb_ok ), 'thumbnail file kept' );
			assert_true( file_exists( $orig_ok ), 'original file kept' );
			$meta_after_crop = wp_get_attachment_metadata( $att_ok );
			assert_false( isset( $meta_after_crop['sizes']['medium'] ) );
			assert_array_has_key( 'thumbnail', $meta_after_crop['sizes'] );
		},
	),
	array(
		'id'      => 'F04-T1-05',
		'tier'    => 1,
		'feature' => 'F04',
		'name'    => 'Scheduled cron syncs event lifecycle, runs due targets, respects weekly interval, and never runs comments_links',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
						'horsetools_clean_settings'  => array(
							'cron-revisions'      => 'daily',
							'cron-comments_spam'  => 'weekly',
							'cron-comments_links' => 'daily',
						),
					),
					'fire_admin' => true,
				)
			);

			assert_true( (bool) wp_next_scheduled( 'horsetools_scheduled_clean' ), 'Daily cron scheduled when target enabled' );

			$pub_id  = wp_insert_post( array( 'post_title' => 'Post', 'post_status' => 'publish' ) );
			$old_rev = wp_insert_post(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $pub_id,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS ),
				)
			);
			$cid_spam = $GLOBALS['ht_e2e_state']['next_comment_id']++;
			$GLOBALS['ht_e2e_state']['comments'][ $cid_spam ] = (object) array(
				'comment_ID' => $cid_spam, 'comment_post_ID' => $pub_id, 'comment_approved' => 'spam', 'comment_content' => 's', 'comment_author_url' => '',
			);
			$cid_link = $GLOBALS['ht_e2e_state']['next_comment_id']++;
			$GLOBALS['ht_e2e_state']['comments'][ $cid_link ] = (object) array(
				'comment_ID' => $cid_link, 'comment_post_ID' => $pub_id, 'comment_approved' => '1', 'comment_content' => 'https://example.org', 'comment_author_url' => '',
			);

			do_action( 'horsetools_scheduled_clean' );

			assert_same( null, get_post( $old_rev ), 'Scheduled daily revision cleanup ran' );
			assert_same( null, get_comment( $cid_spam ), 'Scheduled weekly spam cleanup ran on first tick' );
			assert_true( null !== get_comment( $cid_link ), 'comments_links must never run on cron' );

			$last = get_option( 'horsetools_clean_cron_last' );
			assert_array_has_key( 'revisions', $last );
			assert_array_has_key( 'comments_spam', $last );

			// Second tick right away: weekly spam is NOT due yet.
			$cid_spam2 = $GLOBALS['ht_e2e_state']['next_comment_id']++;
			$GLOBALS['ht_e2e_state']['comments'][ $cid_spam2 ] = (object) array(
				'comment_ID' => $cid_spam2, 'comment_post_ID' => $pub_id, 'comment_approved' => 'spam', 'comment_content' => 's2', 'comment_author_url' => '',
			);
			do_action( 'horsetools_scheduled_clean' );
			assert_true( null !== get_comment( $cid_spam2 ), 'Weekly target skipped until 7 days elapse' );

			// Turning all schedules off clears the scheduled event.
			update_option( 'horsetools_clean_settings', array( 'cron-revisions' => 'off', 'cron-comments_spam' => 'off' ) );
			horsetools_clean_cron_sync();
			assert_false( wp_next_scheduled( 'horsetools_scheduled_clean' ), 'Cron unscheduled when all targets off' );
		},
	),

	/* =====================================================================
	 * Tier 2 — Boundary, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F04-T2-01',
		'tier'    => 2,
		'feature' => 'F04',
		'name'    => 'All 11 Clean AJAX endpoints enforce 403 JSON on cap failure before nonce and on admin bad nonce with zero deletions',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			// Seed records that must remain untouched.
			$pub_id   = wp_insert_post( array( 'post_title' => 'Pub', 'post_status' => 'publish' ) );
			$old_rev  = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $pub_id, 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );
			$ad_id    = wp_insert_post( array( 'post_status' => 'auto-draft', 'post_title' => 'AD' ) );
			$trash_id = wp_insert_post( array( 'post_status' => 'trash', 'post_title' => 'TR' ) );
			$att_404  = wp_insert_attachment( array( 'post_title' => '404' ), WP_CONTENT_DIR . '/uploads/2026/01/missing.jpg' );
			$cid_spam = $GLOBALS['ht_e2e_state']['next_comment_id']++;
			$GLOBALS['ht_e2e_state']['comments'][ $cid_spam ] = (object) array(
				'comment_ID' => $cid_spam, 'comment_post_ID' => $pub_id, 'comment_approved' => 'spam', 'comment_content' => 'https://bad.test', 'comment_author_url' => '',
			);

			$endpoints = array(
				'horsetools_clean_preview',
				'horsetools_delete_revisions',
				'horsetools_delete_auto_drafts',
				'horsetools_delete_all_trashed_posts',
				'horsetools_del_comenpend',
				'horsetools_del_comenspam',
				'horsetools_del_comentrash',
				'horsetools_del_comenlink',
				'horsetools_delete_media',
				'horsetools_delete_media_thum',
				'horsetools_delete_images_by_size',
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_clean', 'role' => 'subscriber' ) );

			foreach ( $endpoints as $action ) {
				// 1. Non-admin WITH bad nonce -> capability checked BEFORE nonce -> 403 JSON.
				wp_set_current_user( $sub_id );
				$resp_sub = ht_e2e_call_ajax( $action, array( 'security' => 'bad-nonce', 'size' => 'thumbnail' ) );
				assert_json_status( $resp_sub, false, 403, "Subscriber rejected with 403 JSON on {$action}" );
				assert_same( 'Forbidden', $resp_sub['data']['message'], "Capability denial message on {$action}" );

				// 2. Admin WITH bad nonce -> 403 JSON (never raw wp_die), distinct from cap denial.
				wp_set_current_user( 1 );
				$resp_bad = ht_e2e_call_ajax( $action, array( 'security' => 'bad-nonce', 'size' => 'thumbnail' ) );
				assert_json_status( $resp_bad, false, 403, "Admin bad nonce rejected with 403 JSON on {$action}" );
				assert_same( 'Invalid security token.', $resp_bad['data']['message'], "Nonce denial message on {$action}" );
				assert_not_same( $resp_bad['data'], $resp_sub['data'], "Capability check must precede nonce check on {$action}" );
			}

			assert_true( null !== get_post( $old_rev ) );
			assert_true( null !== get_post( $ad_id ) );
			assert_true( null !== get_post( $trash_id ) );
			assert_true( null !== get_post( $att_404 ) );
			assert_true( null !== get_comment( $cid_spam ) );
		},
	),
	array(
		'id'      => 'F04-T2-02',
		'tier'    => 2,
		'feature' => 'F04',
		'name'    => 'horsetools_sanitize_clean neutralizes tampered schedule frequencies and non-cron keys on save',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'                  => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'horsetools_clean_settings' => array(
						'cron-revisions'   => 'every_minute',
						'cron-auto_drafts' => 'monthly',
						'evil_option'      => 'daily',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved = get_option( 'horsetools_clean_settings' );
			assert_same( 'off', $saved['cron-revisions'] );
			assert_same( 'monthly', $saved['cron-auto_drafts'] );
			assert_false( array_key_exists( 'evil_option', $saved ) );
		},
	),
	array(
		'id'      => 'F04-T2-03',
		'tier'    => 2,
		'feature' => 'F04',
		'name'    => 'Revision 30-day safety boundary keeps 29d 23h revisions and published posts while purging 31d revisions',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			$pub_id   = wp_insert_post( array( 'post_title' => 'Published', 'post_status' => 'publish', 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
			$keep_rev = wp_insert_post(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $pub_id,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - ( 29 * DAY_IN_SECONDS + 23 * HOUR_IN_SECONDS ) ),
				)
			);
			$drop_rev = wp_insert_post(
				array(
					'post_type'   => 'revision',
					'post_status' => 'inherit',
					'post_parent' => $pub_id,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ),
				)
			);

			$counted = horsetools_clean_count_revisions();
			assert_same( 1, $counted['count'], 'Only 31d revision counted' );

			$resp = ht_e2e_call_ajax( 'horsetools_delete_revisions', array( 'security' => wp_create_nonce( 'horsetools_post_revisions' ) ) );
			assert_json_status( $resp, true, 200 );
			assert_same( 1, $resp['data']['deleted_count'] );
			assert_same( null, get_post( $drop_rev ) );
			assert_true( null !== get_post( $keep_rev ), '29d 23h revision survives' );
			assert_true( null !== get_post( $pub_id ), '90d published post untouched' );
		},
	),
	array(
		'id'      => 'F04-T2-04',
		'tier'    => 2,
		'feature' => 'F04',
		'name'    => 'Empty crop size, nonexistent size, and attachments lacking _wp_attached_file or sizes do not fatal',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);

			// Attachment with no _wp_attached_file and no _wp_attachment_metadata.
			$att_bare = wp_insert_attachment( array( 'post_title' => 'Bare Attachment' ) );

			$r_empty = ht_e2e_call_ajax(
				'horsetools_delete_images_by_size',
				array( 'security' => wp_create_nonce( 'horsetools_delete_crop_nonce' ), 'size' => '' )
			);
			assert_json_status( $r_empty, false, 400 );
			assert_same( 'No size', $r_empty['data']['message'] );

			$r_none = ht_e2e_call_ajax(
				'horsetools_delete_images_by_size',
				array( 'security' => wp_create_nonce( 'horsetools_delete_crop_nonce' ), 'size' => 'nonexistent_size' )
			);
			assert_json_status( $r_none, true, 200 );
			assert_contains( '0 images', $r_none['data'] );

			$r_404 = ht_e2e_call_ajax( 'horsetools_delete_media', array( 'security' => wp_create_nonce( 'horsetools_media_del' ) ) );
			assert_json_status( $r_404, true, 200 );
			assert_same( 0, $r_404['data']['deleted_count'] );
			assert_true( null !== get_post( $att_bare ), 'Attachment with empty file path not deleted blindly' );

			$r_th = ht_e2e_call_ajax( 'horsetools_delete_media_thum', array( 'security' => wp_create_nonce( 'horsetools_media_thum_del' ) ) );
			assert_json_status( $r_th, true, 200 );
			assert_same( 0, $r_th['data']['deleted_count'] );
		},
	),
	array(
		'id'      => 'F04-T2-05',
		'tier'    => 2,
		'feature' => 'F04',
		'name'    => 'inc/clean.php skips frontend requests, loads under WP-Cron, and sp-clean4.php excludes comments_links from schedule UI',
		'fn'      => function () {
			// 1. Frontend request does NOT load inc/clean.php.
			ht_e2e_boot_plugin(
				array(
					'context'         => array( 'is_admin' => false, 'doing_cron' => false ),
					'current_user_id' => 0,
					'options'         => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				)
			);
			assert_false( function_exists( 'horsetools_clean_preview_ajax' ), 'inc/clean.php skipped on frontend' );

			// 2. WP-Cron request DOES load inc/clean.php and registers horsetools_scheduled_clean.
			$cron_sub = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => false, 'doing_cron' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				),
				'return array("fn" => function_exists("horsetools_scheduled_clean_run"), "hook" => (bool) has_action("horsetools_scheduled_clean", "horsetools_scheduled_clean_run"));'
			);
			assert_true( $cron_sub['result']['fn'] );
			assert_true( $cron_sub['result']['hook'] );

			// 3. sp-clean4.php renders schedulable dropdowns without comments_links.
			$ui_sub = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_extend_settings' => array( 'clean' => 1 ),
					),
				),
				'ob_start(); include HORSETOOLS_REPO_ROOT . "/main/section/sp-clean4.php"; return ob_get_clean();'
			);
			$html = $ui_sub['result'];
			assert_contains( 'cron-revisions', $html );
			assert_contains( 'cron-comments_spam', $html );
			assert_not_contains( 'cron-comments_links', $html );
		},
	),
);
