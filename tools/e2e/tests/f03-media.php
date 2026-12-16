<?php
/**
 * Horse Tools E2E — Feature F03: Media & Image Pipeline.
 */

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
		'id'      => 'F03-T1-01',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'Crop disable (media-up1) clears all sizes and selective exclusion (main-img) removes only chosen sizes',
		'fn'      => function () {
			$all_sizes = array(
				'thumbnail'    => array( 'width' => 150, 'height' => 150, 'crop' => true ),
				'medium'       => array( 'width' => 300, 'height' => 300, 'crop' => false ),
				'medium_large' => array( 'width' => 768, 'height' => 0, 'crop' => false ),
				'large'        => array( 'width' => 1024, 'height' => 1024, 'crop' => false ),
			);

			// 1. Selective exclusion when media-up1 is NOT set.
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'    => 1,
							'main-img' => array( 'medium', 'large' ),
						),
					),
				)
			);

			$filtered = apply_filters( 'intermediate_image_sizes_advanced', $all_sizes );
			assert_array_has_key( 'thumbnail', $filtered );
			assert_array_has_key( 'medium_large', $filtered );
			assert_false( isset( $filtered['medium'] ), 'medium excluded' );
			assert_false( isset( $filtered['large'] ), 'large excluded' );

			// 2. Disable all crops (media-up1) in isolated subrequest.
			$sub = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'     => 1,
							'media-up1' => 1,
							'main-img'  => array( 'medium' ),
						),
					),
				),
				'return apply_filters("intermediate_image_sizes_advanced", array("thumbnail" => array("width" => 150), "medium" => array("width" => 300)));'
			);
			assert_same( array(), $sub['result'], 'media-up1 removes all intermediate sizes' );
		},
	),
	array(
		'id'      => 'F03-T1-02',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'Auto-rename uses unique domain filename, upload_size_limit enforces MB cap, and JFIF/JPE MIME types are allowed',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'        => 1,
							'media-title1' => 1,
							'media-up2'    => 1,
							'media-up21'   => 5,
							'media-up4'    => 1,
						),
					),
				)
			);

			// 1. Max upload size = 5 MB in bytes.
			assert_same( 5 * 1024 * 1024, apply_filters( 'upload_size_limit', 1024 * 1024 ) );

			// 2. JFIF & JPE MIME types added.
			$mimes = apply_filters( 'upload_mimes', array( 'jpg|jpeg' => 'image/jpeg' ) );
			assert_same( 'image/jpeg', $mimes['jfif'] );
			assert_same( 'image/jpeg', $mimes['jpe'] );

			// 3. Auto-rename rewrites filename to domain-based name and deduplicates on collision.
			$up = wp_upload_dir();
			file_put_contents( $up['path'] . '/example-test.png', 'existing' );

			$tmp = wp_tempnam( 'photo.png' );
			file_put_contents( $tmp, 'data' );
			$file = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'IMG_9999.PNG', 'type' => 'image/png', 'tmp_name' => $tmp )
			);
			assert_same( 'example-test-1.PNG', $file['name'] );
		},
	),
	array(
		'id'      => 'F03-T1-03',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'GD pipeline converts 8-bit PNG to 32-bit, resizes oversized images, compresses JPG, and converts PNG to JPG',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-zip2'  => 1,
							'media-zip21' => 400,
							'media-zip22' => 300,
						),
					),
				)
			);

			// 1. 8-bit palette PNG -> converted to 32-bit truecolor.
			$pal_path = wp_tempnam( 'pal8.png' );
			$im8      = imagecreate( 60, 60 );
			$bg       = imagecolorallocate( $im8, 255, 0, 0 );
			imagefilledrectangle( $im8, 0, 0, 59, 59, $bg );
			imagepng( $im8, $pal_path );
			imagedestroy( $im8 );

			$f8 = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'pal8.png', 'type' => 'image/png', 'tmp_name' => $pal_path )
			);
			$chk8 = imagecreatefrompng( $f8['tmp_name'] );
			assert_true( imageistruecolor( $chk8 ), '8-bit palette PNG converted to truecolor' );
			imagedestroy( $chk8 );

			// 2. Oversized 1200x800 truecolor PNG -> resized within 400x300 (400x267).
			$big_path = wp_tempnam( 'big.png' );
			$im_big   = imagecreatetruecolor( 1200, 800 );
			imagepng( $im_big, $big_path );
			imagedestroy( $im_big );

			apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'big.png', 'type' => 'image/png', 'tmp_name' => $big_path )
			);
			$big_info = getimagesize( $big_path );
			assert_same( 400, $big_info[0], 'Width downscaled to 400' );
			assert_same( 267, $big_info[1], 'Height scaled proportionally to 267' );

			// 3. Smaller 150x100 PNG is NOT upscaled.
			$small_path = wp_tempnam( 'small.png' );
			$im_small   = imagecreatetruecolor( 150, 100 );
			imagepng( $im_small, $small_path );
			imagedestroy( $im_small );

			apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'small.png', 'type' => 'image/png', 'tmp_name' => $small_path )
			);
			$small_info = getimagesize( $small_path );
			assert_same( 150, $small_info[0] );
			assert_same( 100, $small_info[1] );

			// 4. JPG compression & PNG->JPG conversion in subrequest (media-zip1 + media-zip12).
			$sub = ht_e2e_subrequest(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-zip1'  => 1,
							'media-zip11' => 50,
							'media-zip12' => 1,
						),
					),
				),
				'
				$png = wp_tempnam("conv.png");
				$im  = imagecreatetruecolor(240, 180);
				imagepng($im, $png);
				imagedestroy($im);
				$file_png = array("name" => "conv.png", "type" => "image/png", "tmp_name" => $png);
				$up_png   = wp_handle_upload($file_png);
				$conv_png = apply_filters("wp_handle_upload", $up_png);
				$t1       = horsetools_detect_imagetype($conv_png["file"]);

				$jpg = wp_tempnam("photo.jpg");
				$im2 = imagecreatetruecolor(240, 180);
				imagejpeg($im2, $jpg, 100);
				imagedestroy($im2);
				apply_filters("wp_handle_upload_prefilter", array("name" => "photo.jpg", "type" => "image/jpeg", "tmp_name" => $jpg));
				$t2 = horsetools_detect_imagetype($jpg);
				return array("png_to_jpg" => $t1, "jpg" => $t2);
				'
			);
			assert_same( IMAGETYPE_JPEG, $sub['result']['png_to_jpg'], 'Truecolor PNG converted to JPEG' );
			assert_same( IMAGETYPE_JPEG, $sub['result']['jpg'], 'JPEG compressed cleanly' );
		},
	),
	array(
		'id'      => 'F03-T1-04',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'WebP conversion converts uploaded JPG/PNG to .webp, removes source file, and media-up3 allows SVG mime',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-webp1' => 1,
							'media-webp11'=> 70,
							'media-up3'   => 1,
						),
					),
				)
			);

			$mimes = apply_filters( 'upload_mimes', array( 'jpg' => 'image/jpeg' ) );
			assert_same( 'image/svg+xml', $mimes['svg'], 'SVG mime registered when media-up3 is on' );

			$tmp_jpg = wp_tempnam( 'src.jpg' );
			$im      = imagecreatetruecolor( 200, 150 );
			imagejpeg( $im, $tmp_jpg, 90 );
			imagedestroy( $im );

			$file_arr = array( 'name' => 'webp-test.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp_jpg );
			$upload   = wp_handle_upload( $file_arr );
			$orig_file = $upload['file'];
			assert_true( file_exists( $orig_file ) );

			$converted = apply_filters( 'wp_handle_upload', $upload );
			assert_same( 'image/webp', $converted['type'] );
			assert_matches( '/\.webp$/', $converted['file'] );
			assert_true( file_exists( $converted['file'] ), 'WebP output exists on disk' );
			assert_false( file_exists( $orig_file ), 'Original JPG removed after WebP conversion' );

			$info = getimagesize( $converted['file'] );
			assert_same( IMAGETYPE_WEBP, $info[2], 'Converted file is genuine WebP' );
		},
	),
	array(
		'id'      => 'F03-T1-05',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'Frame overlay and text/image watermarks apply to main and cropped attachment sizes',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'            => 1,
							'media-cutop1'     => 1,
							'media-cutop-hook' => 1,
							'media-cutop11'    => '1',
							'media-cutop13'    => 1,
							'media-cutop-c1'   => '#ff0000',
							'media-cutop14'    => 80,
							'media-logo1'      => 1,
							'media-logo-hook'  => 1,
							'media-logo10'     => 'HORSE',
							'media-logo10-c1'  => '#ffffff',
							'media-logo12'     => 'Bottom Right',
							'media-logo13'     => 30,
							'media-logo14'     => 80,
						),
					),
				)
			);

			$up   = wp_upload_dir();
			$main = $up['path'] . '/framed-main.png';
			$sub  = $up['path'] . '/framed-main-300x240.png';

			$im = imagecreatetruecolor( 500, 400 );
			$bg = imagecolorallocate( $im, 40, 80, 120 );
			imagefilledrectangle( $im, 0, 0, 499, 399, $bg );
			imagepng( $im, $main );
			imagedestroy( $im );

			$im_sub = imagecreatetruecolor( 300, 240 );
			$bg_sub = imagecolorallocate( $im_sub, 40, 80, 120 );
			imagefilledrectangle( $im_sub, 0, 0, 299, 239, $bg_sub );
			imagepng( $im_sub, $sub );
			imagedestroy( $im_sub );

			$main_before = md5_file( $main );
			$sub_before  = md5_file( $sub );

			$att_id = wp_insert_attachment(
				array( 'post_mime_type' => 'image/png', 'post_title' => 'Framed' ),
				$main
			);
			$meta = array(
				'file'   => _wp_relative_upload_path( $main ),
				'width'  => 500,
				'height' => 400,
				'sizes'  => array(
					'medium' => array( 'file' => 'framed-main-300x240.png', 'width' => 300, 'height' => 240 ),
				),
			);
			wp_update_attachment_metadata( $att_id, $meta );

			$out_meta = apply_filters( 'wp_generate_attachment_metadata', $meta, $att_id );
			assert_true( is_array( $out_meta ) );
			assert_not_same( $main_before, md5_file( $main ), 'Main image pixels modified by frame + text watermark' );
			assert_not_same( $sub_before, md5_file( $sub ), 'Cropped size pixels modified by frame + text watermark hooks' );

			// Also verify image-based watermark using a local PNG file.
			$logo_file = $up['path'] . '/logo-mark.png';
			$im_logo   = imagecreatetruecolor( 60, 60 );
			$gold      = imagecolorallocate( $im_logo, 240, 200, 0 );
			imagefilledrectangle( $im_logo, 0, 0, 59, 59, $gold );
			imagepng( $im_logo, $logo_file );
			imagedestroy( $im_logo );

			$GLOBALS['horsetools_options']['media-logo10'] = '';
			$GLOBALS['horsetools_options']['media-logo11'] = $logo_file;
			$GLOBALS['horsetools_options']['media-logo12'] = 'Top Left';
			$main_before2 = md5_file( $main );
			horsetools_add_watermark( $att_id );
			assert_not_same( $main_before2, md5_file( $main ), 'Local image watermark applied' );
		},
	),
	array(
		'id'      => 'F03-T1-06',
		'tier'    => 1,
		'feature' => 'F03',
		'name'    => 'Admin bar registers 7 media quick-toggles, AJAX toggles option state, and 5media.php renders controls cleanly',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'get'     => array( 'page' => 'horsetools-speed-options' ),
					'options' => array(
						'horsetools_settings' => array(
							'media'      => 1,
							'media-zip1' => 1,
						),
					),
					'fire_admin' => true,
				)
			);

			// 1. Admin bar menu nodes.
			do_action( 'admin_bar_menu', $GLOBALS['wp_admin_bar'] );
			assert_true( null !== $GLOBALS['wp_admin_bar']->get_node( 'horsetools-adw' ) );
			for ( $i = 1; $i <= 7; $i++ ) {
				assert_true( null !== $GLOBALS['wp_admin_bar']->get_node( 'horsetools-awc' . $i ), "Node awc{$i} registered" );
			}
			assert_contains( 'checked="checked"', $GLOBALS['wp_admin_bar']->get_node( 'horsetools-awc1' )->title );

			// 2. Toggle watermark ON and OFF via AJAX.
			$nonce = wp_create_nonce( 'horsetools_watermark_nonce' );
			$on_resp = ht_e2e_call_ajax(
				'horsetools_toggle_watermark',
				array( 'nonce' => $nonce, 'option_key' => 'media-logo1', 'enabled' => 'true' )
			);
			assert_json_status( $on_resp, true, 200 );
			assert_same( '1', get_option( 'horsetools_settings' )['media-logo1'] );

			$off_resp = ht_e2e_call_ajax(
				'horsetools_toggle_watermark',
				array( 'nonce' => $nonce, 'option_key' => 'media-logo1', 'enabled' => 'false' )
			);
			assert_json_status( $off_resp, true, 200 );
			assert_false( isset( get_option( 'horsetools_settings' )['media-logo1'] ) );

			// 3. 5media.php UI partial renders without error.
			ob_start();
			include HORSETOOLS_REPO_ROOT . '/main/page/5media.php';
			$ui = ob_get_clean();
			assert_contains( 'horsetools_settings[media-up3]', $ui );
			assert_contains( 'horsetools_settings[media-logo12]', $ui );
		},
	),

	/* =====================================================================
	 * Tier 2 — Boundary, Security & Error Handling
	 * ===================================================================== */
	array(
		'id'      => 'F03-T2-01',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'Non-admin SVG upload/sideload is rejected and horsetools_svg_strip_remote_refs strips external image/link refs',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'     => 1,
							'media-up3' => 1,
						),
					),
				)
			);

			$author_id = wp_insert_user( array( 'user_login' => 'author_f03', 'role' => 'author' ) );
			wp_set_current_user( $author_id );

			$tmp = wp_tempnam( 'icon.svg' );
			file_put_contents( $tmp, '<svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>' );

			$up_res = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'icon.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp )
			);
			assert_true( ! empty( $up_res['error'] ), 'Author without manage_options blocked from SVG upload' );

			$side_res = apply_filters(
				'wp_handle_sideload_prefilter',
				array( 'name' => 'remote.dat', 'type' => 'image/svg+xml', 'tmp_name' => $tmp )
			);
			assert_true( ! empty( $side_res['error'] ), 'Author without manage_options blocked from SVG sideload' );

			// horsetools_svg_strip_remote_refs strips remote URLs while keeping fragment & local refs.
			$svg_in = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
				. '<use href="#local-shape"/>'
				. '<image xlink:href="/wp-content/uploads/local.png"/>'
				. '<image xlink:href="https://tracker.evil.test/pixel.png"/>'
				. '<a href="//cdn.evil.test/click"><rect width="10" height="10"/></a>'
				. '</svg>';
			$stripped = horsetools_svg_strip_remote_refs( $svg_in );
			assert_contains( 'href="#local-shape"', $stripped );
			assert_contains( '/wp-content/uploads/local.png', $stripped );
			assert_not_contains( 'tracker.evil.test', $stripped );
			assert_not_contains( 'cdn.evil.test', $stripped );
		},
	),
	array(
		'id'      => 'F03-T2-02',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'Remote frame/watermark blocks SSRF targets and non-image bodies while valid mocked PNG succeeds and cleans temp file',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-logo1' => 1,
						),
					),
				)
			);

			assert_same( '', horsetools_fetch_remote_image( 'http://169.254.169.254/latest/frame.png' ) );
			assert_same( '', horsetools_fetch_remote_image( 'http://[::1]/wm.png' ) );

			// Public IP returning HTML disguised as .png must be rejected.
			ht_e2e_mock_http(
				'http://93.184.216.34/fake.png',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><body>Not a PNG</body></html>',
				)
			);
			assert_same( '', horsetools_fetch_remote_image( 'http://93.184.216.34/fake.png' ) );

			// Valid remote PNG works and cleans up temp file when used by horsetools_add_watermark.
			$wm_tmp = wp_tempnam( 'wm-src.png' );
			$im_wm  = imagecreatetruecolor( 40, 40 );
			imagepng( $im_wm, $wm_tmp );
			imagedestroy( $im_wm );
			$png_bytes = file_get_contents( $wm_tmp );
			@unlink( $wm_tmp );

			ht_e2e_mock_http(
				'http://93.184.216.34/valid-wm.png',
				array(
					'response' => array( 'code' => 200 ),
					'body'     => $png_bytes,
				)
			);

			$fetched = horsetools_fetch_remote_image( 'http://93.184.216.34/valid-wm.png' );
			assert_true( '' !== $fetched && file_exists( $fetched ) );
			@unlink( $fetched );

			$up   = wp_upload_dir();
			$main = $up['path'] . '/remote-wm-target.png';
			$im   = imagecreatetruecolor( 300, 260 );
			imagepng( $im, $main );
			imagedestroy( $im );
			$att_id = wp_insert_attachment( array( 'post_mime_type' => 'image/png' ), $main );

			$GLOBALS['horsetools_options']['media-logo11'] = 'http://93.184.216.34/valid-wm.png';
			$before_ht = glob( $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/ht_*' );
			horsetools_add_watermark( $att_id );
			$after_ht  = glob( $GLOBALS['ht_e2e_state']['sandbox_dir'] . '/ht_*' );
			assert_same( count( $before_ht ), count( $after_ht ), 'Temp watermark file cleaned up after apply' );
		},
	),
	array(
		'id'      => 'F03-T2-03',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'AVIF degrades gracefully when unsupported, JPG logo opens safely, <200px image skips watermark, and media-png-8 preserves 8-bit PNG',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'       => 1,
							'media-avif1' => 1,
							'media-avif2' => 1,
							'media-png-8' => 1,
							'media-logo1' => 1,
						),
					),
				)
			);

			$up = wp_upload_dir();

			// 1. AVIF conversion without imageavif() returns $upload unchanged without fataling.
			if ( ! function_exists( 'imageavif' ) ) {
				$jpg = $up['path'] . '/avif-fallback.jpg';
				$im  = imagecreatetruecolor( 100, 100 );
				imagejpeg( $im, $jpg );
				imagedestroy( $im );
				$upload_in = array( 'file' => $jpg, 'type' => 'image/jpeg' );
				assert_same( $upload_in, apply_filters( 'wp_handle_upload', $upload_in ) );

				ob_start();
				do_action( 'admin_notices' );
				$notices = ob_get_clean();
				assert_contains( 'GD Library does not support AVIF images', $notices );
			}

			// 2. horsetools_open_image() handles JPEG path cleanly (no imagecreatefrompng TypeError).
			$logo_jpg = $up['path'] . '/logo.jpg';
			$im_lj    = imagecreatetruecolor( 40, 40 );
			imagejpeg( $im_lj, $logo_jpg );
			imagedestroy( $im_lj );
			$opened = horsetools_open_image( $logo_jpg );
			assert_true( false !== $opened );
			imagedestroy( $opened );

			// 3. Small image (height < 200) skips watermark safely.
			$small = $up['path'] . '/small-skip.png';
			$im_s  = imagecreatetruecolor( 300, 100 );
			imagepng( $im_s, $small );
			imagedestroy( $im_s );
			$hash_small = md5_file( $small );
			horsetools_apply_watermark( $small, $logo_jpg, '' );
			assert_same( $hash_small, md5_file( $small ), 'Height < 200 skips watermark' );

			// 4. media-png-8 keeps 8-bit palette PNG as 8-bit on prefilter.
			$pal8 = wp_tempnam( 'keep8.png' );
			$im8  = imagecreate( 50, 50 );
			imagecolorallocate( $im8, 10, 20, 30 );
			imagepng( $im8, $pal8 );
			imagedestroy( $im8 );
			apply_filters( 'wp_handle_upload_prefilter', array( 'name' => 'keep8.png', 'type' => 'image/png', 'tmp_name' => $pal8 ) );
			$chk = imagecreatefrompng( $pal8 );
			assert_false( imageistruecolor( $chk ), 'media-png-8 preserves 8-bit palette PNG' );
			imagedestroy( $chk );
		},
	),
	array(
		'id'      => 'F03-T2-04',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'wp_ajax_horsetools_toggle_watermark enforces 403 JSON on cap before nonce, bad nonce, and 400 on invalid key/missing params',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array( 'media' => 1 ),
					),
				)
			);

			// 1. Subscriber WITH bad nonce -> capability checked BEFORE nonce -> 403 JSON error.
			$sub_id = wp_insert_user( array( 'user_login' => 'sub_media', 'role' => 'subscriber' ) );
			wp_set_current_user( $sub_id );
			$resp_sub = ht_e2e_call_ajax(
				'horsetools_toggle_watermark',
				array( 'nonce' => 'bad', 'option_key' => 'media-zip1', 'enabled' => 'true' )
			);
			assert_json_status( $resp_sub, false, 403 );
			assert_same( 'Forbidden', $resp_sub['data']['message'] );

			// 2. Admin WITH bad nonce -> 403 JSON error, distinct from cap denial.
			wp_set_current_user( 1 );
			$resp_nonce = ht_e2e_call_ajax(
				'horsetools_toggle_watermark',
				array( 'nonce' => 'wrong', 'option_key' => 'media-zip1', 'enabled' => 'true' )
			);
			assert_json_status( $resp_nonce, false, 403 );
			assert_same( 'Invalid security token.', $resp_nonce['data']['message'] );
			assert_not_same( $resp_nonce['data'], $resp_sub['data'], 'Capability check must precede nonce check' );

			// 3. Admin WITH valid nonce + non-whitelisted option_key -> 400 JSON error, no mutation.
			$nonce = wp_create_nonce( 'horsetools_watermark_nonce' );
			$resp_key = ht_e2e_call_ajax(
				'horsetools_toggle_watermark',
				array( 'nonce' => $nonce, 'option_key' => 'scuri', 'enabled' => 'true' )
			);
			assert_json_status( $resp_key, false, 400 );
			assert_false( isset( get_option( 'horsetools_settings' )['scuri'] ) );

			// 4. Missing params -> 400 JSON error.
			$resp_missing = ht_e2e_call_ajax( 'horsetools_toggle_watermark', array( 'nonce' => $nonce ) );
			assert_json_status( $resp_missing, false, 400 );
		},
	),
	array(
		'id'      => 'F03-T2-05',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'Missing frame file, corrupt 0-byte upload, and non-image watermark target exit gracefully without fatal',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'            => 1,
							'media-cutop1'     => 1,
							'media-cutop-hook' => 1,
							'media-cutop11'    => '999',
							'media-zip2'       => 1,
							'media-zip21'      => 200,
						),
					),
				)
			);

			// 1. Missing frame file returns metadata untouched.
			$meta = array( 'file' => '2026/01/a.png', 'sizes' => array() );
			assert_same( $meta, horsetools_add_borderimg( $meta, 123 ) );

			// 2. Corrupt 0-byte upload file does not crash prefilter.
			$empty_file = wp_tempnam( 'empty.png' );
			file_put_contents( $empty_file, '' );
			$res = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'empty.png', 'type' => 'image/png', 'tmp_name' => $empty_file )
			);
			assert_true( is_array( $res ) && $empty_file === $res['tmp_name'] );

			// 3. Non-image text file passed to apply_watermark/apply_add_borderimg exits cleanly.
			$txt = wp_tempnam( 'not-img.txt' );
			file_put_contents( $txt, 'hello world' );
			horsetools_apply_add_borderimg( $txt, HORSETOOLS_DIR . 'img/khung/1.png' );
			assert_same( 'hello world', file_get_contents( $txt ) );
		},
	),
	array(
		'id'      => 'F03-T2-06',
		'tier'    => 2,
		'feature' => 'F03',
		'name'    => 'Admin SVG upload/sideload invokes enshrined/svg-sanitize to strip XSS/remote refs and reject malformed XML',
		'fn'      => function () {
			ht_e2e_boot_plugin(
				array(
					'context' => array( 'is_admin' => true ),
					'options' => array(
						'horsetools_settings' => array(
							'media'     => 1,
							'media-up3' => 1,
						),
					),
				)
			);
			ht_e2e_preload_svg_sanitize();

			$dirty = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
				. '<svg:script>alert(1)</svg:script>'
				. '<a xlink:href="&#106;avascript:alert(2)"><rect width="10" height="10"/></a>'
				. '<image xlink:href="https://evil.test/t.png"/>'
				. '<path d="M0 0 L10 10"/>'
				. '</svg>';

			$tmp_up = wp_tempnam( 'dirty.svg' );
			file_put_contents( $tmp_up, $dirty );
			$res_up = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'dirty.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_up )
			);
			assert_false( isset( $res_up['error'] ), 'Valid sanitized SVG allowed for admin' );
			$clean_up = file_get_contents( $tmp_up );
			assert_not_contains( 'script', strtolower( $clean_up ) );
			assert_not_contains( 'javascript:', strtolower( $clean_up ) );
			assert_not_contains( 'https://evil.test', $clean_up );
			assert_contains( '<path', $clean_up );

			// Also verify wp_handle_sideload_prefilter sanitizes SVG.
			$tmp_side = wp_tempnam( 'side.svg' );
			file_put_contents( $tmp_side, $dirty );
			$res_side = apply_filters(
				'wp_handle_sideload_prefilter',
				array( 'name' => 'side.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_side )
			);
			assert_false( isset( $res_side['error'] ) );
			assert_not_contains( 'https://evil.test', file_get_contents( $tmp_side ) );

			// Malformed non-XML SVG is rejected with error.
			$tmp_bad = wp_tempnam( 'bad.svg' );
			file_put_contents( $tmp_bad, 'not xml at all <<<' );
			$res_bad = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'bad.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_bad )
			);
			assert_true( ! empty( $res_bad['error'] ), 'Malformed SVG rejected' );

			// Valid non-SVG XML is rejected cleanly without LogicException.
			$tmp_nonsvg = wp_tempnam( 'nonsvg.svg' );
			file_put_contents( $tmp_nonsvg, '<?xml version="1.0"?><foo><bar/></foo>' );
			$res_nonsvg = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'nonsvg.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_nonsvg )
			);
			assert_true( ! empty( $res_nonsvg['error'] ), 'Non-SVG XML rejected without throwing LogicException' );

			// CSS url(...) inside style attribute is stripped on Composer path.
			$tmp_css = wp_tempnam( 'cssurl.svg' );
			file_put_contents( $tmp_css, '<svg xmlns="http://www.w3.org/2000/svg"><rect style="background:url(https://evil.test/a.png)"/></svg>' );
			$res_css = apply_filters(
				'wp_handle_upload_prefilter',
				array( 'name' => 'cssurl.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_css )
			);
			assert_false( isset( $res_css['error'] ) );
			assert_not_contains( 'evil.test', file_get_contents( $tmp_css ) );
			assert_not_contains( 'url(', strtolower( file_get_contents( $tmp_css ) ) );
		},
	),
);
