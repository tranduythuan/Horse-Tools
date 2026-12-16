<?php
/**
 * Horse Tools E2E — Feature F09: Auto FAQPage JSON-LD Schema.
 *
 * Covers inc/faq-schema.php, modal/modal.php orphan-key & AJAX boot,
 * and inc/sanitize.php faq-min/faq-maxlen bounds.
 */

return array(
	array(
		'id'      => 'F09-T1-01',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Extracts Q&A pairs across headings, details, dl, table, bold-p, shortcodes, and dedicated title fallback into valid JSON-LD on wp_head',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'faq-schema1' => '1', // Orphan-key boot without 'post' => 1
						),
					),
				)
			);

			$html = '<h2>Câu hỏi thường gặp</h2>'
				. '<h3>Sản phẩm có bảo hành không?</h3><p>Bảo hành 12 tháng toàn quốc.</p>'
				. '<details><summary>Giao hàng mất bao lâu?</summary><p>Từ 1 đến 3 ngày.</p></details>'
				. '<dl><dt>Có hỗ trợ đổi trả không?</dt><dd>Đổi trả miễn phí trong 7 ngày.</dd></dl>'
				. '<table><tr><th>Hỗ trợ xuất hóa đơn VAT không?</th><td>Có, xuất hóa đơn điện tử.</td></tr></table>'
				. '<p><strong>Thanh toán qua hình thức nào?</strong></p><p>Chuyển khoản hoặc COD.</p>'
				. '[ht-accordion][ht-item title="Có giảm giá cho đơn sỉ không?"]Có chiết khấu theo số lượng.[/ht-item][/ht-accordion]';

			$pid = wp_insert_post(
				array(
					'post_title'   => 'Hướng dẫn mua hàng',
					'post_content' => $html,
					'post_status'  => 'publish',
					'post_type'    => 'post',
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();

			assert_contains( '<script type="application/ld+json">', $head );
			assert_matches( '~<script type="application/ld\+json">(.*?)</script>~s', $head );
			preg_match( '~<script type="application/ld\+json">(.*?)</script>~s', $head, $m );
			$decoded = json_decode( $m[1], true );
			assert_true( is_array( $decoded ), 'JSON-LD must parse as valid JSON' );
			assert_same( 'https://schema.org', $decoded['@context'] );
			assert_same( 'FAQPage', $decoded['@type'] );
			assert_same( get_permalink( $pid ), $decoded['mainEntityOfPage'] );
			assert_true( count( $decoded['mainEntity'] ) >= 6, 'Should extract all 6 Q&A pairs across HTML and shortcode structures' );
			assert_contains( 'Sản phẩm có bảo hành không?', $m[1], 'JSON_UNESCAPED_UNICODE preserves Vietnamese text' );
			assert_contains( 'Có giảm giá cho đơn sỉ không?', $m[1], 'Accordion [ht-item] shortcode question must be extracted into JSON-LD' );

			$found_shortcode_qa = false;
			foreach ( $decoded['mainEntity'] as $entity ) {
				if ( isset( $entity['name'], $entity['acceptedAnswer']['text'] )
					&& 'Có giảm giá cho đơn sỉ không?' === $entity['name']
					&& 'Có chiết khấu theo số lượng.' === $entity['acceptedAnswer']['text'] ) {
					$found_shortcode_qa = true;
					break;
				}
			}
			assert_true( $found_shortcode_qa, 'Accordion [ht-item] shortcode Q&A pair must be extracted cleanly into mainEntity' );

			// Dedicated FAQ page title fallback (no explicit FAQ heading in body).
			$dedicated_pairs = horsetools_faq_extract(
				'<h3>Câu 1: Làm sao đăng ký?</h3><p>Nhấn nút Đăng ký.</p><h3>Câu 2: Phí là bao nhiêu?</h3><p>Miễn phí.</p>',
				horsetools_faq_keys(),
				'Câu hỏi thường gặp về dịch vụ'
			);
			assert_count( 2, $dedicated_pairs );
		},
	),
	array(
		'id'      => 'F09-T1-02',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Post meta cache (_ht_faq_ld / _ht_faq_stamp) hits on repeat read and invalidates on save_post, settings change, or permalink change',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1' ),
					),
				)
			);

			$pid = wp_insert_post(
				array(
					'post_title'        => 'Cached FAQ',
					'post_content'      => '<h2>FAQ</h2><h3>Q1?</h3><p>A1.</p><h3>Q2?</h3><p>A2.</p>',
					'post_status'       => 'publish',
					'post_modified_gmt' => '2026-01-01 00:00:00',
				)
			);

			$json1 = horsetools_faq_json( $pid );
			assert_contains( 'Q1?', $json1 );
			$stamp1 = get_post_meta( $pid, '_ht_faq_stamp', true );
			assert_true( '' !== $stamp1, '_ht_faq_stamp must be populated' );
			assert_contains( 'Q1?', get_post_meta( $pid, '_ht_faq_ld', true ) );

			// Mutate post content directly without changing modified_gmt -> cache hit returns old Q1?.
			$GLOBALS['ht_e2e_state']['posts'][ $pid ]->post_content = '<h2>FAQ</h2><h3>Updated Q1?</h3><p>A1.</p><h3>Q2?</h3><p>A2.</p>';
			assert_not_contains( 'Updated Q1?', horsetools_faq_json( $pid ), 'Warm cache should serve cached JSON' );

			// Trigger save_post -> invalidates _ht_faq_stamp -> recomputes Updated Q1?.
			do_action( 'save_post', $pid, get_post( $pid ), true );
			assert_same( '', get_post_meta( $pid, '_ht_faq_stamp', true ) );
			assert_contains( 'Updated Q1?', horsetools_faq_json( $pid ) );

			// Changing faq-min / faq-maxlen / faq-keys invalidates signature even with same modified_gmt.
			$stamp2 = get_post_meta( $pid, '_ht_faq_stamp', true );
			$opts   = get_option( 'horsetools_settings' );
			$opts['faq-min'] = '3';
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;

			$json_after_min = horsetools_faq_json( $pid );
			assert_same( '', $json_after_min, 'Increasing faq-min to 3 must invalidate cache and return empty schema' );
			assert_not_same( $stamp2, get_post_meta( $pid, '_ht_faq_stamp', true ) );

			// Restoring faq-min=2 & changing permalink also changes stamp signature.
			$opts['faq-min'] = '2';
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;
			$GLOBALS['ht_e2e_state']['posts'][ $pid ]->post_name = 'renamed-faq-slug';
			$json_renamed = horsetools_faq_json( $pid );
			assert_contains( 'renamed-faq-slug', $json_renamed );
		},
	),
	array(
		'id'      => 'F09-T1-03',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Scope filtering (faq-pages, faq-cats) and read-only editor metabox registration and preview',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true, 'is_singular' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'faq-schema1' => '1',
							'faq-pages'   => '',
							'faq-cats'    => '10',
						),
					),
				)
			);

			$faq_body = '<h2>FAQ</h2><h3>Question 1?</h3><p>Answer 1.</p><h3>Question 2?</h3><p>Answer 2.</p>';
			$post_in_cat = wp_insert_post( array( 'post_title' => 'In Cat', 'post_content' => $faq_body, 'post_status' => 'publish', 'post_type' => 'post' ) );
			$post_other  = wp_insert_post( array( 'post_title' => 'Out Cat', 'post_content' => $faq_body, 'post_status' => 'publish', 'post_type' => 'post' ) );
			$page_id     = wp_insert_post( array( 'post_title' => 'FAQ Page', 'post_content' => $faq_body, 'post_status' => 'publish', 'post_type' => 'page' ) );

			// Create category with term_id = 10 or assign term and set faq-cats to that ID.
			$tids = wp_set_object_terms( $post_in_cat, array( 'allowed-cat' ), 'category' );
			$opts = get_option( 'horsetools_settings' );
			$opts['faq-cats'] = (string) $tids[0];
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;

			assert_true( horsetools_faq_in_scope( $post_in_cat ) );
			assert_false( horsetools_faq_in_scope( $post_other ) );
			assert_false( horsetools_faq_in_scope( $page_id ), 'Page excluded when faq-pages is off' );

			// Enable faq-pages -> pages bypass faq-cats restriction.
			$opts['faq-pages'] = '1';
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;
			assert_true( horsetools_faq_in_scope( $page_id ), 'Page included when faq-pages=1 even when faq-cats is set' );

			// Metabox registration and read-only preview rendering.
			do_action( 'add_meta_boxes', 'post', get_post( $post_in_cat ) );
			assert_array_has_key( 'horsetools-faq', $GLOBALS['ht_e2e_state']['menus']['meta_boxes'] );

			ob_start();
			horsetools_faq_meta_render( get_post( $post_in_cat ) );
			$box_html = ob_get_clean();
			assert_contains( '2 questions found', $box_html );
			assert_contains( 'Question 1?', $box_html );
			assert_contains( 'Question 2?', $box_html );
		},
	),
	array(
		'id'      => 'F09-T1-04',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Site scanner AJAX (horsetools_faq_scan) classifies ok, few, none, foreign, and skip posts accurately',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1', 'faq-min' => '2' ),
					),
				)
			);

			// ok (2 pairs)
			wp_insert_post( array(
				'post_title'   => 'OK Post',
				'post_content' => '<h2>FAQ</h2><h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>',
				'post_status'  => 'publish',
			) );
			// few (1 pair)
			wp_insert_post( array(
				'post_title'   => 'Few Post',
				'post_content' => '<h2>FAQ</h2><h3>Only One?</h3><p>A1</p>',
				'post_status'  => 'publish',
			) );
			// none (heading present, 0 pairs)
			wp_insert_post( array(
				'post_title'   => 'None Post',
				'post_content' => '<h2>Frequently Asked Questions</h2><p>Just prose without Q&A.</p>',
				'post_status'  => 'publish',
			) );
			// foreign (Yoast block)
			wp_insert_post( array(
				'post_title'   => 'Foreign Post',
				'post_content' => '<!-- wp:yoast/faq-block --><h2>FAQ</h2><h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>',
				'post_status'  => 'publish',
			) );
			// skip (normal article)
			wp_insert_post( array(
				'post_title'   => 'Regular Post',
				'post_content' => '<p>Normal blog post.</p>',
				'post_status'  => 'publish',
			) );

			$resp = ht_e2e_call_ajax(
				'horsetools_faq_scan',
				array( 'nonce' => wp_create_nonce( 'horsetools_faq' ) )
			);
			assert_json_status( $resp, true, 200 );
			$d = $resp['data'];
			assert_same( 1, $d['ok'] );
			assert_equals( 2, $d['avg'] );
			assert_same( 1, $d['fewN'] );
			assert_same( 1, $d['noneN'] );
			assert_same( 1, $d['foreign'] );
			assert_same( 1, $d['skip'] );
			assert_same( 5, $d['total'] );
			assert_same( 5, $d['scanned'] );
			assert_false( $d['truncated'] );
		},
	),
	array(
		'id'      => 'F09-T1-05',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Cache flush AJAX (horsetools_faq_flush) removes all _ht_faq_ld and _ht_faq_stamp rows and returns deleted count',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1' ),
					),
				)
			);

			$p1 = wp_insert_post( array(
				'post_title'   => 'P1',
				'post_content' => '<h2>FAQ</h2><h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>',
				'post_status'  => 'publish',
			) );
			$p2 = wp_insert_post( array(
				'post_title'   => 'P2',
				'post_content' => '<h2>FAQ</h2><h3>Q3?</h3><p>A3</p><h3>Q4?</h3><p>A4</p>',
				'post_status'  => 'publish',
			) );
			update_post_meta( $p1, 'unrelated_meta', 'keep-me' );

			horsetools_faq_json( $p1 );
			horsetools_faq_json( $p2 );
			assert_not_same( '', get_post_meta( $p1, '_ht_faq_stamp', true ) );
			assert_not_same( '', get_post_meta( $p2, '_ht_faq_ld', true ) );

			$resp = ht_e2e_call_ajax(
				'horsetools_faq_flush',
				array( 'nonce' => wp_create_nonce( 'horsetools_faq' ) )
			);
			assert_json_status( $resp, true, 200 );
			assert_same( 4, $resp['data']['rows'], '4 FAQ meta rows (2 posts x 2 keys) should be deleted' );
			assert_same( '', get_post_meta( $p1, '_ht_faq_stamp', true ) );
			assert_same( '', get_post_meta( $p2, '_ht_faq_ld', true ) );
			assert_same( 'keep-me', get_post_meta( $p1, 'unrelated_meta', true ), 'Unrelated post meta must survive' );
		},
	),
	array(
		'id'      => 'F09-T1-06',
		'tier'    => 1,
		'feature' => 'F09',
		'name'    => 'Scoped horsetools_save roundtrip clamps faq-min (1..20) and faq-maxlen (80..5000) while preserving sibling keys',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					),
					'options' => array(
						'horsetools_settings' => array( 'speed' => '1', 'speed-off1' => '1' ),
					),
				)
			);

			$resp = ht_e2e_call_admin_post(
				HORSETOOLS_SAVE_ACTION,
				array(
					'_wpnonce'            => wp_create_nonce( HORSETOOLS_SAVE_ACTION ),
					'_wp_http_referer'    => 'https://example.test/wp-admin/admin.php?page=horsetools-seo-options',
					'horsetools_settings' => array(
						'__ht_scope'  => 'faq-schema1,faq-pages,faq-keys,faq-cats,faq-min,faq-maxlen',
						'faq-schema1' => '1',
						'faq-pages'   => '1',
						'faq-keys'    => 'FAQ, <b>Q&A</b>',
						'faq-cats'    => '2, 5',
						'faq-min'     => '99',
						'faq-maxlen'  => '12',
					),
				)
			);
			assert_redirected( $resp, 'settings-updated=true', 302 );

			$saved = get_option( 'horsetools_settings' );
			assert_same( '1', $saved['speed-off1'], 'Sibling key outside scope must survive' );
			assert_same( '1', $saved['faq-schema1'] );
			assert_same( 'FAQ, Q&A', $saved['faq-keys'] );
			assert_same( 20, (int) $saved['faq-min'], 'faq-min clamped to max 20' );
			assert_same( 80, (int) $saved['faq-maxlen'], 'faq-maxlen clamped to min 80' );
		},
	),
	array(
		'id'      => 'F09-T2-01',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'AJAX security contract: cap-before-nonce returns 403 JSON for both unauthorized user and invalid nonce',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1' ),
					),
				)
			);

			// 1. Subscriber with invalid nonce -> capability check runs FIRST and returns 403 JSON.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_faq', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			foreach ( array( 'horsetools_faq_scan', 'horsetools_faq_flush' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'bad-nonce' ) );
				assert_json_status( $resp, false, 403, "$act must check capability before nonce and return 403 JSON" );
			}

			// 2. Administrator with invalid nonce -> Contract #2 requires 403 JSON (not raw wp_die).
			wp_set_current_user( 1 );
			foreach ( array( 'horsetools_faq_scan', 'horsetools_faq_flush' ) as $act ) {
				$resp = ht_e2e_call_ajax( $act, array( 'nonce' => 'invalid-admin-nonce' ) );
				assert_json_status( $resp, false, 403, "$act must return 403 JSON on invalid nonce (Contract #2)" );
			}
		},
	),
	array(
		'id'      => 'F09-T2-02',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'Foreign schema detection suppresses output across plugins/blocks/raw JSON-LD/Microdata/filter without false-positiving on escaped HTML',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1' ),
					),
				)
			);

			$faq_body = '<h2>FAQ</h2><h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>';

			$cases = array(
				array( 'title' => 'RankMath Meta', 'content' => $faq_body, 'meta' => array( 'rank_math_schema_FAQPage' => '{"@type":"FAQPage"}' ) ),
				array( 'title' => 'SEOPress', 'content' => $faq_body, 'meta' => array( '_seopress_pro_rich_snippets_type' => 'faq' ) ),
				array( 'title' => 'Yoast Block', 'content' => '<!-- wp:yoast/faq-block -->' . $faq_body, 'meta' => array() ),
				array( 'title' => 'RankMath Block', 'content' => '<!-- wp:rank-math/faq-block -->' . $faq_body, 'meta' => array() ),
				array( 'title' => 'AIOSEO Block', 'content' => '<!-- wp:aioseo/faq -->' . $faq_body, 'meta' => array() ),
				array( 'title' => 'UAGB Block', 'content' => '<!-- wp:uagb/faq -->' . $faq_body, 'meta' => array() ),
				array( 'title' => 'HT Accordion FAQ', 'content' => '[ht-accordion faq="1"]' . $faq_body, 'meta' => array() ),
				array( 'title' => 'Raw JSON-LD', 'content' => '<script type="application/ld+json">{"@type":"FAQPage"}</script>' . $faq_body, 'meta' => array() ),
				array( 'title' => 'Microdata', 'content' => '<div itemscope itemtype="https://schema.org/FAQPage">' . $faq_body . '</div>', 'meta' => array() ),
			);

			foreach ( $cases as $case ) {
				$pid = wp_insert_post(
					array(
						'post_title'   => $case['title'],
						'post_content' => $case['content'],
						'post_status'  => 'publish',
						'meta_input'   => $case['meta'],
					)
				);
				assert_same( '', horsetools_faq_json( $pid ), 'Foreign schema must suppress output for: ' . $case['title'] );
			}

			// Even if _ht_faq_ld was previously cached, adding a foreign conflict suppresses output immediately.
			$cached_pid = wp_insert_post( array( 'post_title' => 'Later Foreign', 'post_content' => $faq_body, 'post_status' => 'publish' ) );
			assert_contains( 'FAQPage', horsetools_faq_json( $cached_pid ) );
			update_post_meta( $cached_pid, 'rank_math_schema_FAQPage', 'FAQPage' );
			assert_same( '', horsetools_faq_json( $cached_pid ), 'Foreign check must run outside stale cache' );

			// horsetools_faq_foreign filter suppresses output.
			$filtered_pid = wp_insert_post( array( 'post_title' => 'Filtered', 'post_content' => $faq_body, 'post_status' => 'publish' ) );
			add_filter(
				'horsetools_faq_foreign',
				function ( $foreign, $id ) use ( $filtered_pid ) {
					return ( (int) $id === (int) $filtered_pid ) ? true : $foreign;
				},
				10,
				2
			);
			assert_same( '', horsetools_faq_json( $filtered_pid ) );

			// Escaped tutorial prose (&lt;script&gt;...FAQPage) must NOT false-positive.
			$tutorial_pid = wp_insert_post(
				array(
					'post_title'   => 'Tutorial Prose',
					'post_content' => '<p>Example: &lt;script type="application/ld+json"&gt;{"@type":"FAQPage"}&lt;/script&gt;</p>' . $faq_body,
					'post_status'  => 'publish',
				)
			);
			assert_contains( 'FAQPage', horsetools_faq_json( $tutorial_pid ), 'Escaped &lt;script&gt; prose must not trigger foreign suppression' );
		},
	),
	array(
		'id'      => 'F09-T2-03',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'wp_head privacy & context guards block output on embeds, non-singular views, password-protected posts, and below faq-min',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true, 'is_embed' => false ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1', 'faq-min' => '2' ),
					),
				)
			);

			$faq_body = '<h2>FAQ</h2><h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>';
			$open_id  = wp_insert_post( array( 'post_title' => 'Open', 'post_content' => $faq_body, 'post_status' => 'publish' ) );
			$pw_id    = wp_insert_post( array( 'post_title' => 'Secret', 'post_content' => $faq_body, 'post_status' => 'publish', 'post_password' => 'secret123' ) );
			$one_id   = wp_insert_post( array( 'post_title' => 'Too Few', 'post_content' => '<h2>FAQ</h2><h3>Only 1?</h3><p>A1</p>', 'post_status' => 'publish' ) );

			$capture_head = function () {
				ob_start();
				do_action( 'wp_head' );
				return ob_get_clean();
			};

			// Embed guard.
			$GLOBALS['post'] = get_post( $open_id );
			$GLOBALS['ht_e2e_state']['context']['is_embed'] = true;
			assert_same( '', $capture_head(), 'Must not emit FAQ JSON-LD on embeds' );
			$GLOBALS['ht_e2e_state']['context']['is_embed'] = false;

			// Non-singular guard.
			$GLOBALS['ht_e2e_state']['context']['is_singular'] = false;
			assert_same( '', $capture_head(), 'Must not emit FAQ JSON-LD on non-singular archive/home' );
			$GLOBALS['ht_e2e_state']['context']['is_singular'] = true;

			// Password-protected guard.
			$GLOBALS['post'] = get_post( $pw_id );
			assert_same( '', $capture_head(), 'Must not leak password-protected FAQ answers in wp_head' );

			// Below faq-min guard.
			$GLOBALS['post'] = get_post( $one_id );
			assert_same( '', $capture_head(), 'Must not emit schema when pairs < faq-min' );
		},
	),
	array(
		'id'      => 'F09-T2-04',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'Script-breakout escaping, UTF-8 word-boundary truncation, malformed HTML, and invalid UTF-8 resilience',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false, 'is_singular' => true ),
					'options' => array(
						'horsetools_settings' => array( 'faq-schema1' => '1', 'faq-maxlen' => '80' ),
					),
				)
			);

			$long_vn = 'Đây là một câu trả lời tiếng Việt rất dài để kiểm tra việc cắt chuỗi theo ranh giới từ ngữ mà không làm hỏng ký tự dấu nào cả.';
			$pid     = wp_insert_post(
				array(
					'post_title'   => 'Escaping & Truncation',
					'post_content' => '<h2>FAQ</h2>'
						. '<h3>Chèn </script><script>alert(1)</script> vào text thì sao?</h3>'
						. '<p>Chuỗi chứa &lt;/script&gt; hoặc </script> phải được escape an toàn.</p>'
						. '<h3>Trả lời dài?</h3><p>' . $long_vn . '</p>',
					'post_status'  => 'publish',
				)
			);

			$json = horsetools_faq_json( $pid );
			assert_not_same( '', $json );
			assert_not_contains( '</script>', $json, 'Raw </script> must be slash-escaped inside JSON-LD' );
			assert_contains( '<\/script>', $json );

			$decoded = json_decode( $json, true );
			assert_true( is_array( $decoded ) );
			$a2 = $decoded['mainEntity'][1]['acceptedAnswer']['text'];
			assert_contains( '…', $a2, 'Over-maxlen answer should end with ellipsis' );
			assert_true( mb_strlen( $a2, 'UTF-8' ) <= 81 );

			// Malformed unclosed HTML and invalid UTF-8 bytes in custom faq-keys must not crash.
			$opts = get_option( 'horsetools_settings' );
			$opts['faq-keys'] = "FAQ,\xFF\xFEbadutf8";
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;

			$pairs = horsetools_faq_extract( "<div><h2>FAQ</h2>\n\n<h3>Unclosed Q?</h3><p>Answer <b>one\n\n<h3>Q2?</h3><p>A2", horsetools_faq_keys() );
			assert_count( 2, $pairs );
		},
	),
	array(
		'id'      => 'F09-T2-05',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'False-positive heading rejection and ReDoS / unbalanced shortcode resilience',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'faq-schema1' => '1',
							'faq-keys'    => 'thường gặp, thắc mắc, frequently asked questions, questions and answers',
						),
					),
				)
			);

			$keys = horsetools_faq_keys();
			assert_false( horsetools_faq_is_section_heading( 'Các lỗi thường gặp khi cài đặt', $keys ) );
			assert_false( horsetools_faq_is_section_heading( 'Bạn có thắc mắc? Hãy liên hệ', $keys ) );
			assert_true( horsetools_faq_is_section_heading( 'Câu hỏi thường gặp', $keys ) );

			// ReDoS stress: long whitespace & 5000 unbalanced '[' brackets must finish well under 0.5s without backtrack failure.
			$t0    = microtime( true );
			$redos = 'questions' . str_repeat( ' ', 3000 ) . 'xyz';
			assert_false( horsetools_faq_matches_keys( $redos, $keys ) );

			$unbalanced = str_repeat( '[', 5000 ) . "\n\n<h2>Frequently Asked Questions</h2>\n\n<h3>Q1?</h3><p>A1</p><h3>Q2?</h3><p>A2</p>";
			$pairs      = horsetools_faq_extract( $unbalanced, $keys );
			$elapsed    = microtime( true ) - $t0;
			assert_count( 2, $pairs );
			assert_true( $elapsed < 0.5, 'ReDoS / unbalanced bracket input took too long: ' . $elapsed . 's' );
		},
	),
	array(
		'id'      => 'F09-T2-06',
		'tier'    => 2,
		'feature' => 'F09',
		'name'    => 'FAQ AJAX loader in modal/modal.php loads inc/faq-schema.php even when faq-schema1 is not saved yet',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true, 'doing_ajax' => true ),
					'get'     => array( 'action' => 'horsetools_faq_scan' ),
					'options' => array(
						'horsetools_settings' => array(), // faq-schema1 not saved yet
					),
				)
			);

			assert_true( function_exists( 'horsetools_faq_scan_ajax' ), 'modal/modal.php must load inc/faq-schema.php on FAQ AJAX action' );

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_early', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$resp = ht_e2e_call_ajax( 'horsetools_faq_scan', array( 'nonce' => 'x' ) );
			assert_json_status( $resp, false, 403 );
		},
	),
);
