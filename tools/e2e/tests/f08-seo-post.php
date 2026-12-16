<?php
/**
 * Horse Tools E2E — Feature F08: SEO URLs, Content & Post Tools.
 *
 * Covers inc/post.php, modal/modal.php orphan-key boot, horse-tools.php
 * index.js enqueue, and link/index.js external link handling.
 */

/**
 * Valid 1x1 transparent PNG binary for mocked remote sideload tests.
 *
 * @return string
 */
function ht_e2e_f08_sample_png() {
	return base64_decode(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
	);
}

return array(
	array(
		'id'      => 'F08-T1-01',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Orphan-key boot loads inc/post.php, sets full image size, auto-alts attached images, and enables external link marker',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							// Deliberately omit 'post' => 1 to exercise $horsetools_orphan_keys['post'].
							'post-alt1'     => '1',
							'post-out1'     => '1',
							'post-link1'    => '1',
							'post-link2'    => '1',
							'post-imgsize1' => '1',
						),
					),
				)
			);

			assert_true( function_exists( 'horsetools_add_description_to_media' ), 'inc/post.php loaded via orphan keys' );
			assert_same( 'full', get_option( 'image_default_size' ), 'post-imgsize1 filters image_default_size to full' );

			// Auto alt on attachment with valid parent post.
			$parent_id = wp_insert_post(
				array(
					'post_title'  => 'SEO Parent Article',
					'post_status' => 'publish',
					'post_type'   => 'post',
				)
			);
			$attach_id = wp_insert_attachment(
				array(
					'post_title'     => 'hero-shot',
					'post_mime_type' => 'image/png',
				),
				wp_upload_dir()['path'] . '/hero-shot.png',
				$parent_id
			);
			do_action( 'add_attachment', $attach_id );
			assert_same( 'SEO Parent Article', get_post_meta( $attach_id, '_wp_attachment_image_alt', true ) );

			// Existing non-empty alt must not be overwritten.
			update_post_meta( $attach_id, '_wp_attachment_image_alt', 'Custom Existing Alt' );
			do_action( 'add_attachment', $attach_id );
			assert_same( 'Custom Existing Alt', get_post_meta( $attach_id, '_wp_attachment_image_alt', true ) );

			// post-out1 outputs #horseglobal marker in wp_footer and enqueues link/index.js.
			do_action( 'wp_enqueue_scripts' );
			assert_array_has_key( 'horsetools-index', $GLOBALS['ht_e2e_state']['enqueued']['scripts'] );

			ob_start();
			do_action( 'wp_footer' );
			$footer_html = ob_get_clean();
			assert_contains( '<span id="horseglobal"></span>', $footer_html );

			$index_js = file_get_contents( HORSETOOLS_REPO_ROOT . '/link/index.js' );
			assert_contains( 'horseglobal', $index_js );
			assert_contains( 'nofollow', $index_js );
			assert_contains( '_blank', $index_js );
		},
	),
	array(
		'id'      => 'F08-T1-02',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Remote image sideload (post-up1 + post-up11) fetches valid image, creates attachment, strips stray attrs, and emits no body tag',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'      => '1',
							'post-up1'  => '1',
							'post-up11' => '1',
						),
					),
				)
			);

			$png_bytes = ht_e2e_f08_sample_png();
			ht_e2e_mock_http(
				'https://93.184.216.34/pic.png',
				array(
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'image/png' ),
					'body'     => $png_bytes,
				)
			);

			$pid = wp_insert_post(
				array(
					'post_title'   => 'Remote Image Post',
					'post_content' => 'Initial',
					'post_status'  => 'publish',
					'post_type'    => 'post',
				)
			);
			$GLOBALS['post'] = get_post( $pid );

			$raw = '<p>Hello <img src="https://93.184.216.34/pic.png" data-foo="bar" class="lazy" data-src="https://93.184.216.34/pic.png"></p>';
			$out = apply_filters( 'content_save_pre', $raw );

			assert_not_contains( '93.184.216.34', $out, 'Remote image URL should be replaced by local upload URL' );
			assert_contains( 'https://example.test/wp-content/uploads/', $out );
			assert_contains( 'alt="Remote Image Post"', $out );
			assert_not_contains( 'data-foo', $out, 'post-up11 should strip non-standard img attributes' );
			assert_not_contains( '<body', $out, 'Must not wrap saved post content in <body>' );
			assert_not_contains( '</body>', $out, 'Must not wrap saved post content in </body>' );

			$attachments = get_attached_media( 'image', $pid );
			assert_count( 1, $attachments, 'Exactly one attachment should be created for sideloaded image' );
			$att = reset( $attachments );
			$file = get_attached_file( $att->ID );
			assert_true( is_string( $file ) && file_exists( $file ), 'Sideloaded file must exist in sandbox uploads' );
		},
	),
	array(
		'id'      => 'F08-T1-03',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Auto featured image (post-thum1 + post-thum11) and attachment purge on post delete (post-del1)',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'       => '1',
							'post-thum1' => '1',
							'post-del1'  => '1',
						),
					),
				)
			);

			$up      = wp_upload_dir();
			$img1    = $up['path'] . '/first-inline.png';
			$img2    = $up['path'] . '/fallback-hero.png';
			file_put_contents( $img1, ht_e2e_f08_sample_png() );
			file_put_contents( $img2, ht_e2e_f08_sample_png() );

			$att1 = wp_insert_attachment(
				array( 'post_title' => 'first-inline', 'post_mime_type' => 'image/png' ),
				$img1,
				0
			);
			$att2 = wp_insert_attachment(
				array( 'post_title' => 'fallback-hero', 'post_mime_type' => 'image/png' ),
				$img2,
				0
			);

			// Update fallback option directly in global + option store.
			$opts                = get_option( 'horsetools_settings' );
			$opts['post-thum11'] = wp_get_attachment_url( $att2 );
			update_option( 'horsetools_settings', $opts );
			$GLOBALS['horsetools_options'] = $opts;

			// Post A: has inline local image matching att1.
			$att1_url = wp_get_attachment_url( $att1 );
			$post_a   = wp_insert_post(
				array(
					'post_title'   => 'Post With Inline Image',
					'post_content' => '<p><img src="' . $att1_url . '" alt="inline"></p>',
					'post_status'  => 'publish',
				)
			);
			$GLOBALS['ht_e2e_state']['posts'][ $att1 ]->post_parent = $post_a;
			do_action( 'publish_post', $post_a, get_post( $post_a ) );
			assert_same( $att1, get_post_thumbnail_id( $post_a ), 'First inline image becomes featured image' );

			// Post B: no inline image -> uses fallback post-thum11.
			$post_b = wp_insert_post(
				array(
					'post_title'   => 'Post Without Inline Image',
					'post_content' => '<p>Text only post.</p>',
					'post_status'  => 'publish',
				)
			);
			do_action( 'publish_post', $post_b, get_post( $post_b ) );
			assert_same( $att2, get_post_thumbnail_id( $post_b ), 'Fallback post-thum11 used when post has no image' );

			// Delete Post A permanently -> attached media + thumbnail purged from DB and disk.
			wp_delete_post( $post_a, true );
			assert_same( null, get_post( $att1 ), 'Attached thumbnail must be deleted with post' );
			assert_false( file_exists( $img1 ), 'Attached file on disk must be unlinked' );
		},
	),
	array(
		'id'      => 'F08-T1-04',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Post duplicator (post-dup1) adds row action link and clones post content, meta, and terms as draft',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin' => true,
						'referer'  => 'https://example.test/wp-admin/edit.php?post_type=post',
					),
					'options' => array(
						'horsetools_settings' => array(
							'post'              => '1',
							'post-dup1'         => '1',
							'post-dup-posttype' => array( 'post' ),
						),
					),
				)
			);
			$GLOBALS['ht_e2e_state']['post_types']['post']->cap = (object) array( 'create_posts' => 'edit_posts' );

			$orig_id = wp_insert_post(
				array(
					'post_title'   => 'Original Guide',
					'post_content' => '<p>Guide body</p>',
					'post_excerpt' => 'Short summary',
					'post_status'  => 'publish',
					'post_type'    => 'post',
					'meta_input'   => array( '_custom_seo_flag' => 'yes' ),
				)
			);
			wp_set_object_terms( $orig_id, array( 'tutorials' ), 'category' );

			$orig_post = get_post( $orig_id );
			$actions   = apply_filters( 'post_row_actions', array(), $orig_post );
			assert_array_has_key( 'duplicate', $actions );
			assert_contains( 'action=duplicate_post', $actions['duplicate'] );
			assert_contains( '_wpnonce=', $actions['duplicate'] );

			$_GET     = array( 'action' => 'duplicate_post', 'post' => (string) $orig_id );
			$_REQUEST = array(
				'action'   => 'duplicate_post',
				'post'     => (string) $orig_id,
				'_wpnonce' => wp_create_nonce( 'duplicate-post_' . $orig_id ),
			);

			$redir = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'admin_action_duplicate_post' );
				}
			);
			assert_contains( 'edit.php?post_type=post', $redir->location );

			$drafts = get_posts( array( 'post_status' => 'draft', 'post_type' => 'post' ) );
			assert_count( 1, $drafts, 'Duplicated post should be created as draft' );
			$copy = $drafts[0];
			assert_contains( 'Original Guide', $copy->post_title );
			assert_contains( '(duplicate)', $copy->post_title );
			assert_same( 'Short summary', $copy->post_excerpt );
			assert_same( 'yes', get_post_meta( $copy->ID, '_custom_seo_flag', true ) );
			$copy_terms = wp_get_object_terms( $copy->ID, 'category', array( 'fields' => 'slugs' ) );
			assert_contains( 'tutorials', $copy_terms );
		},
	),
	array(
		'id'      => 'F08-T1-05',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Category/tag slug stripping (post-link1/2) and .html page permalinks (post-html1)',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'fire_init' => false,
					'context'   => array( 'is_admin' => false ),
					'options'   => array(
						'horsetools_settings' => array(
							'post'       => '1',
							'post-link1' => '1',
							'post-link2' => '1',
							'post-html1' => '1',
						),
					),
				)
			);

			// Provide WP_Rewrite::get_page_permastruct() expected by post-html1.
			$GLOBALS['wp_rewrite'] = new class extends WP_Rewrite {
				public $page_structure = '/%pagename%/';
				public function get_page_permastruct() {
					return $this->page_structure;
				}
			};

			$pid = wp_insert_post( array( 'post_title' => 'Seed', 'post_status' => 'publish' ) );
			wp_set_object_terms( $pid, array( 'news' ), 'category' );
			wp_set_object_terms( $pid, array( 'hot' ), 'post_tag' );

			do_action( 'plugins_loaded' );
			do_action( 'init' );

			// 1. .html appended once to page_structure.
			assert_same( '/%pagename%/.html', $GLOBALS['wp_rewrite']->page_structure );
			horsetools_change_page_permalink();
			assert_same( '/%pagename%/.html', $GLOBALS['wp_rewrite']->page_structure, 'Must not double-append .html' );

			// 2. term_link filter strips /category/ and /tag/.
			$cats = get_terms( array( 'taxonomy' => 'category' ) );
			$tags = get_terms( array( 'taxonomy' => 'post_tag' ) );
			$cat_url = apply_filters( 'term_link', get_term_link( $cats[0], 'category' ), $cats[0], 'category' );
			$tag_url = apply_filters( 'term_link', get_term_link( $tags[0], 'post_tag' ), $tags[0], 'post_tag' );
			assert_not_contains( '/category/', $cat_url );
			assert_contains( '/news', $cat_url );
			assert_not_contains( '/tag/', $tag_url );
			assert_contains( '/hot', $tag_url );

			// 3. Rewrite rules registered & flushed on term creation.
			assert_true( ! empty( $GLOBALS['ht_e2e_state']['rewrite_rules'] ), 'Rewrite rules registered for category/tag' );
			$before_flush = $GLOBALS['ht_e2e_state']['rewrite_flushed'];
			do_action( 'created_category', $cats[0]->term_id );
			assert_true( $GLOBALS['ht_e2e_state']['rewrite_flushed'] > $before_flush );

			// 4. template_redirect 301s old /category/ and /tag/ URLs.
			$GLOBALS['ht_e2e_state']['context']['is_category'] = true;
			$_SERVER['REQUEST_URI']                            = '/category/news/';
			$cat_redir = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $cat_redir->status );
			assert_same( 'https://example.test/news/', $cat_redir->location );

			$GLOBALS['ht_e2e_state']['context']['is_category'] = false;
			$GLOBALS['ht_e2e_state']['context']['is_tag']      = true;
			$_SERVER['REQUEST_URI']                            = '/tag/hot/';
			$tag_redir = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'template_redirect' );
				}
			);
			assert_same( 301, $tag_redir->status );
			assert_same( 'https://example.test/hot/', $tag_redir->location );
		},
	),
	array(
		'id'      => 'F08-T1-06',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Shortcodes in titles/Yoast/excerpts (post-other1), orderby modified (post-other2), and hide home categories (post-hiden1)',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => false ),
					'options' => array(
						'horsetools_settings' => array(
							'post'        => '1',
							'post-other1' => '1',
							'post-other2' => '1',
							'post-hiden1' => '1',
							'post-hiden11'=> '3,7',
						),
					),
				)
			);

			add_shortcode(
				'ht_year',
				function () {
					return '2026';
				}
			);

			$pid = wp_insert_post(
				array(
					'post_title'   => 'Best Tools [ht_year]',
					'post_excerpt' => 'Updated for [ht_year]',
					'post_status'  => 'publish',
				)
			);

			assert_same( 'Best Tools 2026', get_the_title( $pid ) );
			assert_same( 'Best Tools 2026', apply_filters( 'single_post_title', 'Best Tools [ht_year]' ) );
			assert_same( 'Best Tools 2026', apply_filters( 'wpseo_title', 'Best Tools [ht_year]' ) );
			assert_same( 'Updated for 2026', apply_filters( 'wpseo_metadesc', 'Updated for [ht_year]' ) );
			assert_same( 'Updated for 2026', apply_filters( 'the_excerpt', 'Updated for [ht_year]' ) );

			$q = new class extends WP_Query {
				public $main = true;
				public $home = true;
				public $cat  = false;
				public $tag  = false;
				public function is_main_query() { return $this->main; }
				public function is_home() { return $this->home; }
				public function is_category() { return $this->cat; }
				public function is_tag() { return $this->tag; }
			};

			do_action( 'pre_get_posts', $q );
			assert_same( 'modified', $q->get( 'orderby' ) );
			assert_same( 'desc', $q->get( 'order' ) );
			assert_same( array( '3', '7' ), $q->get( 'category__not_in' ) );
		},
	),
	array(
		'id'      => 'F08-T1-07',
		'tier'    => 1,
		'feature' => 'F08',
		'name'    => 'Lightbox (post-fancy1) supports GLightbox and PhotoSwipe engines and wraps singular main-query content',
		'fn'      => function () {
			// 1. GLightbox engine with blur theme + valid hex accent.
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
						'is_feed'       => false,
					),
					'options' => array(
						'horsetools_settings' => array(
							'post'              => '1',
							'post-fancy1'       => '1',
							'post-fancy-engine' => 'glightbox',
							'post-fancy-scope'  => 'all',
							'post-fancy-theme'  => 'blur',
							'post-fancy-accent' => '#ff6600',
							'post-fancy-loop'   => '1',
							'post-fancy11'      => '1',
						),
					),
				)
			);

			do_action( 'wp_enqueue_scripts' );
			assert_array_has_key( 'ht-glightbox', $GLOBALS['ht_e2e_state']['enqueued']['scripts'] );
			assert_array_has_key( 'ht-glightbox', $GLOBALS['ht_e2e_state']['enqueued']['styles'] );

			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_contains( 'id="ht-lb-theme"', $head );
			assert_contains( '.goverlay{background:rgba(20,20,22,.55)', $head );
			assert_contains( '#ff6600', $head );

			ob_start();
			do_action( 'wp_footer' );
			$foot = ob_get_clean();
			assert_contains( 'GLightbox(', $foot );
			assert_contains( 'var grouped = true', $foot );

			$wrapped = apply_filters( 'the_content', '<p><img src="a.jpg" alt="Pic"></p>' );
			assert_contains( '<div class="ht-lightbox">', $wrapped );

			// 2. PhotoSwipe engine with cinema theme (isolated subrequest so horse-tools.php boots cleanly).
			$ps_sub = ht_e2e_subrequest(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => true,
						'in_the_loop'   => true,
						'is_main_query' => true,
						'is_feed'       => false,
					),
					'options' => array(
						'horsetools_settings' => array(
							'post'              => '1',
							'post-fancy1'       => '1',
							'post-fancy-engine' => 'photoswipe',
							'post-fancy-scope'  => 'all',
							'post-fancy-theme'  => 'cinema',
							'post-fancy-accent' => 'rgb(10, 20, 30)',
						),
					),
				),
				'
				do_action("wp_enqueue_scripts");
				$has_ps = isset($GLOBALS["ht_e2e_state"]["enqueued"]["styles"]["ht-photoswipe"]);
				$has_gl = isset($GLOBALS["ht_e2e_state"]["enqueued"]["scripts"]["ht-glightbox"]);
				ob_start();
				do_action("wp_head");
				$ps_head = ob_get_clean();
				ob_start();
				do_action("wp_footer");
				$ps_foot = ob_get_clean();
				return array("has_ps" => $has_ps, "has_gl" => $has_gl, "head" => $ps_head, "foot" => $ps_foot);
				'
			);

			assert_true( $ps_sub['result']['has_ps'], 'PhotoSwipe CSS should be enqueued' );
			assert_false( $ps_sub['result']['has_gl'], 'GLightbox JS must not be enqueued when PhotoSwipe is selected' );
			assert_contains( '.pswp{--pswp-bg:#000000', $ps_sub['result']['head'] );
			assert_contains( 'rgb(10, 20, 30)', $ps_sub['result']['head'] );
			assert_contains( '<script type="module">', $ps_sub['result']['foot'] );
			assert_contains( 'PhotoSwipeLightbox', $ps_sub['result']['foot'] );
		},
	),
	array(
		'id'      => 'F08-T2-01',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'Remote sideload (post-up1) blocks SSRF targets and rejects non-image payloads / spoofed MIME types',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'     => '1',
							'post-up1' => '1',
						),
					),
				)
			);

			ht_e2e_mock_http(
				'https://93.184.216.34/fake.png',
				array(
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'image/png' ),
					'body'     => '<?php echo "not an image";',
				)
			);
			ht_e2e_mock_http(
				'https://93.184.216.34/wrong-mime.png',
				array(
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'text/html' ),
					'body'     => ht_e2e_f08_sample_png(),
				)
			);

			$pid = wp_insert_post( array( 'post_title' => 'SSRF Test', 'post_status' => 'publish' ) );
			$GLOBALS['post'] = get_post( $pid );

			$raw = '<p>'
				. '<img src="http://169.254.169.254/latest/meta-data/">'
				. '<img src="http://127.0.0.1/secret.png">'
				. '<img src="http://[::1]/loopback.png">'
				. '<img src="http://100.64.0.1/cgnat.png">'
				. '<img src="https://93.184.216.34/fake.png">'
				. '<img src="https://93.184.216.34/wrong-mime.png">'
				. '</p>';

			$out = apply_filters( 'content_save_pre', $raw );

			// SSRF targets must NEVER reach the HTTP router.
			foreach ( $GLOBALS['ht_e2e_state']['http_log'] as $entry ) {
				assert_not_contains( '169.254.169.254', $entry['url'] );
				assert_not_contains( '127.0.0.1', $entry['url'] );
				assert_not_contains( '[::1]', $entry['url'] );
				assert_not_contains( '100.64.0.1', $entry['url'] );
			}

			assert_count( 0, get_attached_media( '', $pid ), 'No attachment may be created for SSRF or invalid MIME/image body' );
			assert_contains( 'https://93.184.216.34/fake.png', $out );
			assert_contains( 'https://93.184.216.34/wrong-mime.png', $out );
		},
	),
	array(
		'id'      => 'F08-T2-02',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'Remote sideload (post-up1) enforces upload_files capability gate',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'     => '1',
							'post-up1' => '1',
						),
					),
				)
			);

			$sub_id = wp_insert_user( array( 'user_login' => 'sub_no_upload', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );

			ht_e2e_mock_http(
				'https://93.184.216.34/pic.png',
				array(
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'image/png' ),
					'body'     => ht_e2e_f08_sample_png(),
				)
			);

			$pid = wp_insert_post( array( 'post_title' => 'Sub Post', 'post_status' => 'draft' ) );
			$GLOBALS['post'] = get_post( $pid );

			$raw = '<p><img src="https://93.184.216.34/pic.png"></p>';
			$out = apply_filters( 'content_save_pre', $raw );

			assert_same( $raw, $out );
			assert_count( 0, $GLOBALS['ht_e2e_state']['http_log'], 'User without upload_files must not trigger outbound fetch' );
		},
	),
	array(
		'id'      => 'F08-T2-03',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'Post duplicator (post-dup1) enforces nonce, IDOR edit_post check, and safe redirect on _wp_http_referer',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'              => '1',
							'post-dup1'         => '1',
							'post-dup-posttype' => array( 'post' ),
						),
					),
				)
			);
			$GLOBALS['ht_e2e_state']['post_types']['post']->cap = (object) array( 'create_posts' => 'edit_posts' );

			$admin_post = wp_insert_post(
				array(
					'post_title'  => 'Admin Private Post',
					'post_author' => 1,
					'post_status' => 'publish',
				)
			);

			// 1. Invalid nonce rejected with 403 die.
			$_GET     = array( 'action' => 'duplicate_post', 'post' => (string) $admin_post );
			$_REQUEST = array( 'action' => 'duplicate_post', 'post' => (string) $admin_post, '_wpnonce' => 'badnonce' );
			$bad_nonce = assert_throws(
				'HtE2EDieException',
				function () {
					do_action( 'admin_action_duplicate_post' );
				}
			);
			assert_same( 403, $bad_nonce->status );

			// 2. IDOR: Author cannot duplicate another user's post even with valid nonce.
			$author_id = wp_insert_user( array( 'user_login' => 'author2', 'role' => 'author' ) );
			wp_set_current_user( $author_id );
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'duplicate-post_' . $admin_post );
			assert_throws(
				'HtE2EDieException',
				function () {
					do_action( 'admin_action_duplicate_post' );
				}
			);

			// 3. External _wp_http_referer must NOT cause open redirect (must use wp_safe_redirect).
			wp_set_current_user( 1 );
			$_REQUEST['_wpnonce']         = wp_create_nonce( 'duplicate-post_' . $admin_post );
			$_REQUEST['_wp_http_referer'] = 'https://evil.example/phish';
			$redir = assert_throws(
				'HtE2ERedirectException',
				function () {
					do_action( 'admin_action_duplicate_post' );
				}
			);
			$host = parse_url( $redir->location, PHP_URL_HOST );
			assert_true(
				null === $host || 'example.test' === $host,
				'Duplicator redirect must stay on local host (wp_safe_redirect), got: ' . $redir->location
			);
		},
	),
	array(
		'id'      => 'F08-T2-04',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'Lightbox guards non-singular, non-loop, non-main-query, feed contexts and blocks CSS accent injection',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array(
						'is_admin'      => false,
						'is_singular'   => false,
						'in_the_loop'   => true,
						'is_main_query' => true,
						'is_feed'       => false,
					),
					'options' => array(
						'horsetools_settings' => array(
							'post'              => '1',
							'post-fancy1'       => '1',
							'post-fancy-scope'  => 'all',
							'post-fancy-accent' => 'red;}</style><script>alert(1)</script>',
						),
					),
				)
			);

			// 1. Non-singular emits nothing and does not wrap content.
			do_action( 'wp_enqueue_scripts' );
			assert_false( isset( $GLOBALS['ht_e2e_state']['enqueued']['scripts']['ht-glightbox'] ) );
			assert_same( '<p>Plain</p>', apply_filters( 'the_content', '<p>Plain</p>' ) );

			// 2. Singular but outside loop / non-main query / feed does not wrap content.
			$GLOBALS['ht_e2e_state']['context']['is_singular'] = true;

			$GLOBALS['ht_e2e_state']['context']['in_the_loop'] = false;
			assert_same( '<p>NoLoop</p>', apply_filters( 'the_content', '<p>NoLoop</p>' ) );

			$GLOBALS['ht_e2e_state']['context']['in_the_loop']   = true;
			$GLOBALS['ht_e2e_state']['context']['is_main_query'] = false;
			assert_same( '<p>SubQuery</p>', apply_filters( 'the_content', '<p>SubQuery</p>' ) );

			$GLOBALS['ht_e2e_state']['context']['is_main_query'] = true;
			$GLOBALS['ht_e2e_state']['context']['is_feed']       = true;
			assert_same( '<p>Feed</p>', apply_filters( 'the_content', '<p>Feed</p>' ) );

			// 3. CSS accent injection rejected both on save sanitizer and runtime output.
			$GLOBALS['ht_e2e_state']['context']['is_feed'] = false;
			ob_start();
			do_action( 'wp_head' );
			$head = ob_get_clean();
			assert_not_contains( '<script>', $head );
			assert_not_contains( 'alert(1)', $head );

			$san_sub = ht_e2e_subrequest(
				array( 'context' => array( 'is_admin' => true ) ),
				'return horsetools_sanitize_main( array( "post-fancy-accent" => "red;}</style><script>alert(1)</script>" ) );'
			);
			assert_same( '', $san_sub['result']['post-fancy-accent'], 'Invalid CSS color must sanitize to empty string' );
		},
	),
	array(
		'id'      => 'F08-T2-05',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'pre_get_posts (post-other2, post-hiden1) ignores admin queries and non-main queries',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'         => '1',
							'post-other2'  => '1',
							'post-hiden1'  => '1',
							'post-hiden11' => '5,9',
						),
					),
				)
			);

			$q_admin = new class extends WP_Query {
				public function is_main_query() { return true; }
				public function is_home() { return true; }
				public function is_category() { return false; }
				public function is_tag() { return false; }
			};
			do_action( 'pre_get_posts', $q_admin );
			assert_same( '', $q_admin->get( 'orderby' ), 'Admin query must not be forced to orderby modified' );

			$GLOBALS['ht_e2e_state']['context']['is_admin'] = false;
			$q_secondary = new class extends WP_Query {
				public function is_main_query() { return false; }
				public function is_home() { return true; }
				public function is_category() { return false; }
				public function is_tag() { return false; }
			};
			do_action( 'pre_get_posts', $q_secondary );
			assert_same( '', $q_secondary->get( 'orderby' ), 'Secondary query must not be mutated' );
			assert_same( '', $q_secondary->get( 'category__not_in' ), 'Secondary query must not hide home categories' );
		},
	),
	array(
		'id'      => 'F08-T2-06',
		'tier'    => 2,
		'feature' => 'F08',
		'name'    => 'Auto featured image ignores unmatched external URLs and auto alt ignores unattached media (post_parent=0)',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'post'       => '1',
							'post-thum1' => '1',
							'post-alt1'  => '1',
						),
					),
				)
			);

			// 1. Unmatched external <img> must NOT write _thumbnail_id = 0.
			$pid = wp_insert_post(
				array(
					'post_title'   => 'External Img Only',
					'post_content' => '<p><img src="https://cdn.external.test/nonexistent.jpg" alt="ext"></p>',
					'post_status'  => 'publish',
				)
			);
			do_action( 'publish_post', $pid, get_post( $pid ) );
			assert_same(
				'',
				get_post_meta( $pid, '_thumbnail_id', true ),
				'Unmatched external image URL must not write _thumbnail_id = 0'
			);

			// 2. Unattached media (post_parent === 0) must NOT leak $GLOBALS["post"] title into alt text.
			$secret_post = wp_insert_post(
				array(
					'post_title'  => 'Secret Global Post Title',
					'post_status' => 'draft',
				)
			);
			$GLOBALS['post'] = get_post( $secret_post );

			$orphan_att = wp_insert_attachment(
				array( 'post_title' => 'orphan-upload', 'post_mime_type' => 'image/png' ),
				wp_upload_dir()['path'] . '/orphan-upload.png',
				0
			);
			do_action( 'add_attachment', $orphan_att );
			assert_same(
				'',
				get_post_meta( $orphan_att, '_wp_attachment_image_alt', true ),
				'Unattached attachment (post_parent === 0) must not inherit global $post title'
			);
		},
	),
);
