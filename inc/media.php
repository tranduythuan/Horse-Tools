<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } 
global $horsetools_options;
/**
 * Is the GD extension usable for the operations this file performs?
 *
 * Every image routine here is raw GD. Managed hosts that ship Imagick without
 * GD are common, and on those the first upload used to hit an undefined
 * function and fatal. Guard once, then bail out of the feature rather than
 * taking the site down.
 */
function horsetools_gd_available() {
    static $ok = null;
    if ( null === $ok ) {
        $ok = extension_loaded( 'gd' )
            && function_exists( 'imagecreatetruecolor' )
            && function_exists( 'imagecopyresampled' );
    }
    return $ok;
}

/**
 * Open an image file with GD, whatever its format.
 *
 * The watermark and frame code used to call imagecreatefrompng() on a path the
 * UI explicitly allows to be a JPG ("Watermark (PNG, JPG)"). On a JPG that
 * returns false, and the very next line called imagesx(false) — a TypeError on
 * PHP 8, i.e. a fatal on every single upload until the setting was changed.
 *
 * @param string $path Local file path.
 * @return \GdImage|resource|false
 */
function horsetools_open_image( $path ) {
    if ( ! horsetools_gd_available() || ! $path || ! is_readable( $path ) ) {
        return false;
    }
    $info = @getimagesize( $path );
    if ( ! $info || empty( $info[2] ) ) {
        return false;
    }
    switch ( $info[2] ) {
        case IMAGETYPE_PNG:
            return function_exists( 'imagecreatefrompng' ) ? @imagecreatefrompng( $path ) : false;
        case IMAGETYPE_JPEG:
            return function_exists( 'imagecreatefromjpeg' ) ? @imagecreatefromjpeg( $path ) : false;
        case IMAGETYPE_GIF:
            return function_exists( 'imagecreatefromgif' ) ? @imagecreatefromgif( $path ) : false;
        case IMAGETYPE_WEBP:
            return function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $path ) : false;
    }
    if ( defined( 'IMAGETYPE_AVIF' ) && IMAGETYPE_AVIF === $info[2] ) {
        return function_exists( 'imagecreatefromavif' ) ? @imagecreatefromavif( $path ) : false;
    }
    return false;
}

/**
 * Detect an image file's IMAGETYPE_* constant safely without assuming exif is loaded.
 *
 * @param string $path Local file path.
 * @return int|false
 */
function horsetools_detect_imagetype( $path ) {
    if ( ! $path || ! is_readable( $path ) ) {
        return false;
    }
    if ( function_exists( 'exif_imagetype' ) ) {
        $type = @exif_imagetype( $path );
        if ( false !== $type ) {
            return $type;
        }
    }
    $info = @getimagesize( $path );
    return ( is_array( $info ) && isset( $info[2] ) ) ? (int) $info[2] : false;
}

/**
 * Fetch a remote image to a temp file.
 *
 * Uses horsetools_safe_fetch() (inc/http.php), which checks every address the
 * host resolves to against the blocked ranges — wp_http_validate_url() alone
 * lets through 169.254.169.254 and every IPv6 internal address — and refuses
 * redirects so there is no second, unvetted destination.
 *
 * Returns a local path on success, or '' on failure. Caller must unlink the
 * temp file.
 */
function horsetools_fetch_remote_image( $url ) {
    $response = horsetools_safe_fetch( $url );
    if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
        return '';
    }
    $body = wp_remote_retrieve_body( $response );
    if ( '' === $body ) {
        return '';
    }
    $tmp = wp_tempnam( $url );
    if ( ! $tmp ) {
        return '';
    }
    if ( false === file_put_contents( $tmp, $body ) ) {
        @unlink( $tmp );
        return '';
    }
    $info = @getimagesize( $tmp );
    $allowed = array( IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP );
    if ( ! $info || ! isset($info[2]) || ! in_array( $info[2], $allowed, true ) ) {
        @unlink( $tmp );
        return '';
    }
    return $tmp;
}
# tu dong dat ten tu dong khi tai len
if ( isset( $horsetools_options['media-title1'] ) ) {
function horsetools_custom_upload_filename( $file ) {
    if ( ! is_array( $file ) || empty( $file['name'] ) ) {
        return $file;
    }
    $filename   = (string) $file['name'];
    $info       = pathinfo( $filename );
    $ext        = ! empty( $info['extension'] ) ? '.' . $info['extension'] : '';
    $host       = wp_parse_url( home_url(), PHP_URL_HOST );
    $domain     = $host ? str_replace( '.', '-', (string) $host ) : 'image';
    $base_name  = $domain . $ext;
    $upload_dir = wp_upload_dir();
    if ( ! empty( $upload_dir['path'] ) ) {
        $file['name'] = wp_unique_filename( $upload_dir['path'], $base_name );
    } else {
        $file['name'] = $base_name;
    }
    return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'horsetools_custom_upload_filename' );
}
# bộ lọc ngăn crop hình ảnh tải lên
if(isset($horsetools_options['media-up1'])){
function horsetools_remove_all_image_sizes($sizes) {
    return array();
}
add_filter('intermediate_image_sizes_advanced', 'horsetools_remove_all_image_sizes');
}
// tat cac crop khac nhau
function horsetools_block_specific_image_size($sizes) {
    global $_wp_additional_image_sizes, $horsetools_options;
    if ( isset( $horsetools_options['main-img'] ) && is_array( $horsetools_options['main-img'] ) && ! isset( $horsetools_options['media-up1'] ) ) {
        foreach ( $horsetools_options['main-img'] as $size ) {
            if ( is_scalar( $size ) ) {
                unset( $sizes[ (string) $size ] );
            }
        }
    }
    return $sizes;
}
add_filter('intermediate_image_sizes_advanced', 'horsetools_block_specific_image_size');
// horsetools_delete_thumbnails() / horsetools_delete_all_thumbnails() moved to
// inc/clean.php — the Clean module's "Delete cropped image" tool was their only
// caller, and keeping them here broke that tool whenever the Media module was
// switched off. See inc/clean.php.
# han che tai len file
if (isset($horsetools_options['media-up2']) && !empty($horsetools_options['media-up21'])){ 
function horsetools_change_upload_size(){
    global $horsetools_options;
    $mlimit_mb = ( ! empty( $horsetools_options['media-up21'] ) && is_scalar( $horsetools_options['media-up21'] ) ) ? max( 1, (float) $horsetools_options['media-up21'] ) : 1; // Giới hạn mặc định 1MB
    $mlimit_kb = (int) round( $mlimit_mb * 1024 * 1024 );
    return $mlimit_kb;
}
add_filter('upload_size_limit', 'horsetools_change_upload_size');
}
/**
 * Strip absolute external references from a sanitised SVG.
 *
 * enshrined/svg-sanitize's removeRemoteReferences() only inspects CSS-style
 * `url(...)` values, so `<image xlink:href="https://tracker/x.png">` survives
 * it — which is correct for the library (a remote image is not script) but
 * wrong for us: rendering that SVG would send every viewer's IP and user agent
 * to a third party, and this plugin promises it makes no requests the site
 * owner did not configure.
 *
 * Fragment (`#id`) and site-relative references are left alone.
 *
 * @param string $svg Sanitised SVG markup.
 * @return string
 */
if ( ! function_exists( 'horsetools_svg_strip_remote_refs' ) ) {
function horsetools_svg_strip_remote_refs( $svg ) {
    if ( ! is_string( $svg ) || '' === trim( $svg ) || ! class_exists( 'DOMDocument' ) ) {
        return (string) $svg;
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors( true );
    $loaded = $doc->loadXML( $svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
    libxml_clear_errors();
    libxml_use_internal_errors( $prev );
    if ( ! $loaded ) {
        return $svg;
    }

    $xpath = new DOMXPath( $doc );
    $nodes = $xpath->query( '//*' );
    if ( $nodes ) {
        foreach ( $nodes as $node ) {
            if ( ! $node->hasAttributes() ) {
                continue;
            }
            $remove = array();
            foreach ( $node->attributes as $attr ) {
                $name = strtolower( $attr->nodeName );
                if ( 'href' !== $name && 'xlink:href' !== $name && 'src' !== $name ) {
                    continue;
                }
                if ( preg_match( '~^[\x00-\x20]*(?:[a-z][a-z0-9+.-]*:)?//~i', $attr->nodeValue ) ) {
                    $remove[] = $attr->nodeName;
                }
            }
            foreach ( $remove as $name ) {
                $node->removeAttribute( $name );
            }
        }
    }

    $out = $doc->saveXML();
    return ( false === $out || '' === trim( $out ) ) ? $svg : $out;
}
}
# Cho phép tải lên file SVG
if(isset($horsetools_options['media-up3'])){
function horsetools_allow_svg_upload( $mimes ) {
    $mimes['svg'] = 'image/svg+xml';
    return $mimes;
}
add_filter( 'upload_mimes', 'horsetools_allow_svg_upload' );
/**
 * Sanitise an uploaded SVG, rewriting the file in place.
 *
 * This replaced a hand-rolled blocklist that looked for "<script",
 * "javascript:" and friends. That approach was tested and broken three ways:
 * a namespace-prefixed <svg:script> never contains the bytes "<script"; a
 * UTF-16 file with a BOM contains none of the ASCII needles at all; and
 * "&#106;avascript:" is decoded by the browser but not by the check. Each of
 * those produced a well-formed SVG that executed script in the site's origin
 * when opened directly from the uploads URL.
 *
 * A blocklist is the wrong shape for this problem. enshrined/svg-sanitize
 * parses the document and rebuilds it from an allow-list of elements and
 * attributes, so encoding and namespace tricks have nothing to slip past.
 */
function horsetools_check_svg_upload( $file ) {
    if ( empty($file['name']) || empty($file['tmp_name']) ) {
        return $file;
    }
    $ext = strtolower( pathinfo($file['name'], PATHINFO_EXTENSION) );
    if ( 'svg' !== $ext && ( empty($file['type']) || 'image/svg+xml' !== $file['type'] ) ) {
        return $file;
    }
    if ( ! current_user_can('manage_options') ) {
        $file['error'] = __('You do not have permission to upload SVG files.', 'horse-tools');
        return $file;
    }

    $contents = file_get_contents( $file['tmp_name'] );
    if ( false === $contents || '' === trim( (string) $contents ) ) {
        $file['error'] = __('Unable to read the uploaded SVG file.', 'horse-tools');
        return $file;
    }

    if ( ! function_exists( 'horsetools_sanitize_svg' ) && defined( 'HORSETOOLS_DIR' ) && file_exists( HORSETOOLS_DIR . 'inc/sanitize.php' ) ) {
        require_once HORSETOOLS_DIR . 'inc/sanitize.php';
    }

    if ( function_exists( 'horsetools_sanitize_svg' ) ) {
        $clean = horsetools_sanitize_svg( $contents );
        if ( '' === trim( (string) $clean ) ) {
            $file['error'] = __('This SVG file could not be parsed and was rejected.', 'horse-tools');
            return $file;
        }
    } elseif ( PHP_VERSION_ID >= 80100 || class_exists( '\enshrined\svgSanitize\Sanitizer' ) ) {
        if ( PHP_VERSION_ID >= 80100 && ! class_exists( '\enshrined\svgSanitize\Sanitizer', false ) ) {
            $autoload = HORSETOOLS_DIR . 'link/svg-sanitize/vendor/autoload.php';
            if ( file_exists( $autoload ) ) {
                require_once $autoload;
            }
        }
        if ( ! class_exists( '\enshrined\svgSanitize\Sanitizer' ) ) {
            $file['error'] = __('SVG uploads are unavailable: the sanitiser library is missing.', 'horse-tools');
            return $file;
        }
        if ( false === stripos( (string) $contents, '<svg' ) ) {
            $file['error'] = __('This SVG file could not be parsed and was rejected.', 'horse-tools');
            return $file;
        }
        $sanitizer = new \enshrined\svgSanitize\Sanitizer();
        $sanitizer->removeRemoteReferences( true );
        try {
            $clean = $sanitizer->sanitize( $contents );
        } catch ( \Throwable $e ) {
            $clean = false;
        }

        if ( false === $clean || '' === trim( (string) $clean ) ) {
            $file['error'] = __('This SVG file could not be parsed and was rejected.', 'horse-tools');
            return $file;
        }

        if ( function_exists( 'horsetools_svg_strip_remote_refs' ) ) {
            $clean = horsetools_svg_strip_remote_refs( $clean );
        }
    } else {
        $file['error'] = __('SVG uploads are unavailable: the sanitiser library is missing.', 'horse-tools');
        return $file;
    }

    if ( false === file_put_contents( $file['tmp_name'], $clean ) ) {
        $file['error'] = __('Unable to write the sanitised SVG file.', 'horse-tools');
    }

    return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'horsetools_check_svg_upload' );
// media_handle_sideload() fires a different filter; cover it too, so an SVG
// cannot reach the library through a code path that skips the check above.
add_filter( 'wp_handle_sideload_prefilter', 'horsetools_check_svg_upload' );
function horsetools_fix_svg_thumb_display() {
    echo '
        <style type="text/css">
            td.media-icon img[src$=".svg"], img[src$=".svg"].attachment-post-thumbnail {
                width: 100% !important;
                height: auto !important;
            }
        </style>
    ';
}
add_action( 'admin_head', 'horsetools_fix_svg_thumb_display' );
}
# cho phep tai len anh jfif
if(isset($horsetools_options['media-up4'])){
function horsetools_allow_jfif_upload( $mime_types ) {
    $mime_types['jfif'] = 'image/jpeg';
    $mime_types['jpe'] = 'image/jpeg';
    return $mime_types;
}
add_filter( 'upload_mimes', 'horsetools_allow_jfif_upload' );
}
# chuyen anh 8bit qua 32bit de xu ly
$horsetools_keypng = [
    'media-zip1',
    'media-webp1',
    'media-avif2',
    'media-zip2',
	'media-cutop1',
    'media-logo1',
];
if ( array_filter( $horsetools_keypng, function ( $key ) use ( $horsetools_options ) { return isset( $horsetools_options[ $key ] ); } ) && ! isset( $horsetools_options['media-png-8'] ) ) {
	function horsetools_png_8bit_to_32bit( $file ) {
		if ( ! horsetools_gd_available() || ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagepng' ) ) {
			return $file;
		}
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
			return $file;
		}
		$file_type = isset( $file['type'] ) ? $file['type'] : '';
		if ( 'image/png' === $file_type || IMAGETYPE_PNG === horsetools_detect_imagetype( $file['tmp_name'] ) ) {
			$image = @imagecreatefrompng( $file['tmp_name'] );
			if ( false === $image ) {
				return $file;
			}
			if ( ! imageistruecolor( $image ) ) {
				$width       = imagesx( $image );
				$height      = imagesy( $image );
				$image_32bit = imagecreatetruecolor( $width, $height );
				if ( false !== $image_32bit ) {
					imagealphablending( $image_32bit, false );
					imagesavealpha( $image_32bit, true );
					$transparent_index = imagecolortransparent( $image );
					if ( $transparent_index >= 0 && $transparent_index < imagecolorstotal( $image ) ) {
						$transparent_color = imagecolorsforindex( $image, $transparent_index );
						$alpha_color       = imagecolorallocatealpha(
							$image_32bit,
							$transparent_color['red'],
							$transparent_color['green'],
							$transparent_color['blue'],
							127
						);
						imagefill( $image_32bit, 0, 0, $alpha_color );
					} else {
						$alpha_color = imagecolorallocatealpha( $image_32bit, 0, 0, 0, 127 );
						imagefill( $image_32bit, 0, 0, $alpha_color );
					}
					imagecopy( $image_32bit, $image, 0, 0, 0, 0, $width, $height );
					@imagepng( $image_32bit, $file['tmp_name'] );
					imagedestroy( $image_32bit );
				}
			}
			imagedestroy( $image );
		}
		return $file;
	}
	add_filter( 'wp_handle_upload_prefilter', 'horsetools_png_8bit_to_32bit' );
}
# nén hình anh jpg khi tai len
function horsetools_image_compression( $file ) {
	// Bail rather than fatal on an Imagick-only host (see horsetools_gd_available).
	if ( ! horsetools_gd_available() || ! function_exists( 'imagecreatefromjpeg' ) || ! function_exists( 'imagejpeg' ) ) {
		return $file;
	}
	if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
		return $file;
	}
	global $horsetools_options;
	$image_type = horsetools_detect_imagetype( $file['tmp_name'] );
	if ( IMAGETYPE_JPEG === $image_type ) {
		$compression_quality = ( ! empty( $horsetools_options['media-zip11'] ) && is_scalar( $horsetools_options['media-zip11'] ) ) ? (int) $horsetools_options['media-zip11'] : 60;
		$compression_quality = max( 1, min( 100, $compression_quality ) );
		$image               = @imagecreatefromjpeg( $file['tmp_name'] );
		if ( false !== $image ) {
			@imagejpeg( $image, $file['tmp_name'], $compression_quality );
			imagedestroy( $image );
		}
	}
	return $file;
}
function horsetools_convert_png_to_jpg( $upload ) {
	if ( ! horsetools_gd_available() || ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagejpeg' ) ) {
		return $upload;
	}
	if ( ! is_array( $upload ) || empty( $upload['file'] ) || ! is_readable( $upload['file'] ) ) {
		return $upload;
	}
	global $horsetools_options;
	$image_path = $upload['file'];
	if ( IMAGETYPE_PNG !== horsetools_detect_imagetype( $image_path ) ) {
		return $upload;
	}
	$image = horsetools_open_image( $image_path );
	if ( ! $image ) {
		return $upload;
	}
	if ( ! imageistruecolor( $image ) ) {
		imagedestroy( $image );
		return $upload;
	}
	$w = imagesx( $image );
	$h = imagesy( $image );
	if ( $w <= 0 || $h <= 0 ) {
		imagedestroy( $image );
		return $upload;
	}
	$canvas = imagecreatetruecolor( $w, $h );
	if ( false === $canvas ) {
		imagedestroy( $image );
		return $upload;
	}
	$white = imagecolorallocate( $canvas, 255, 255, 255 );
	imagefilledrectangle( $canvas, 0, 0, $w - 1, $h - 1, $white );
	imagealphablending( $canvas, true );
	imagecopy( $canvas, $image, 0, 0, 0, 0, $w, $h );

	$quality = ( ! empty( $horsetools_options['media-zip11'] ) && is_scalar( $horsetools_options['media-zip11'] ) ) ? (int) $horsetools_options['media-zip11'] : 60;
	$quality = max( 1, min( 100, $quality ) );

	$file_dir  = dirname( $image_path );
	$base_name = basename( $image_path );
	$jpg_name  = preg_replace( '/\.png$/i', '.jpg', $base_name );
	if ( null === $jpg_name || $jpg_name === $base_name ) {
		$jpg_name = $base_name . '.jpg';
	}
	$unique_name = wp_unique_filename( $file_dir, $jpg_name );
	$unique_path = trailingslashit( $file_dir ) . $unique_name;

	$written = @imagejpeg( $canvas, $unique_path, $quality );
	imagedestroy( $canvas );
	imagedestroy( $image );

	if ( ! $written || ! file_exists( $unique_path ) || 0 === (int) @filesize( $unique_path ) ) {
		@unlink( $unique_path );
		return $upload;
	}

	$upload['file'] = $unique_path;
	if ( ! empty( $upload['url'] ) ) {
		$upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . $unique_name;
	}
	$upload['type'] = 'image/jpeg';
	if ( $unique_path !== $image_path ) {
		@unlink( $image_path );
	}
	return $upload;
}
if ( isset( $horsetools_options['media-zip1'] ) && ( ! isset( $horsetools_options['media-webp1'] ) && ! isset( $horsetools_options['media-avif2'] ) ) ) {
	add_filter( 'wp_handle_upload_prefilter', 'horsetools_image_compression' );
	if ( isset( $horsetools_options['media-zip12'] ) ) {
		add_filter( 'wp_handle_upload', 'horsetools_convert_png_to_jpg' );
	}
}
# chuyen anh jpg, png sang webp
function horsetools_convert_to_webp( $upload ) {
	// Bail rather than fatal on an Imagick-only host (see horsetools_gd_available).
	if ( ! horsetools_gd_available() || ! function_exists( 'imagewebp' ) ) {
		return $upload;
	}
	if ( ! is_array( $upload ) || empty( $upload['file'] ) || ! is_readable( $upload['file'] ) ) {
		return $upload;
	}
	$image_path = $upload['file'];
	global $horsetools_options;
	$compression_quality  = ( ! empty( $horsetools_options['media-webp11'] ) && is_scalar( $horsetools_options['media-webp11'] ) ) ? max( 1, min( 100, (int) $horsetools_options['media-webp11'] ) ) : 60;
	$supported_mime_types = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
	);
	$image_info = @getimagesize( $image_path );
	if ( is_array( $image_info ) && isset( $image_info['mime'] ) && array_key_exists( $image_info['mime'], $supported_mime_types ) ) {
		$image = horsetools_open_image( $image_path );
		if ( $image ) {
			if ( imageistruecolor( $image ) ) {
				imagealphablending( $image, false );
				imagesavealpha( $image, true );
				$file_dir  = dirname( $image_path );
				$base_name = basename( $image_path );
				$webp_name = preg_replace( '/\.(jpe?g|jpe|jfif|png)$/i', '.webp', $base_name );
				if ( null === $webp_name || $webp_name === $base_name ) {
					$webp_name = $base_name . '.webp';
				}
				$unique_file_name = wp_unique_filename( $file_dir, $webp_name );
				$unique_webp_path = trailingslashit( $file_dir ) . $unique_file_name;

				$written = @imagewebp( $image, $unique_webp_path, $compression_quality );
				imagedestroy( $image );

				if ( ! $written || ! file_exists( $unique_webp_path ) || 0 === (int) @filesize( $unique_webp_path ) ) {
					@unlink( $unique_webp_path );
					return $upload;
				}
				$upload['file'] = $unique_webp_path;
				if ( ! empty( $upload['url'] ) ) {
					$upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . $unique_file_name;
				}
				$upload['type'] = 'image/webp';
				if ( $unique_webp_path !== $image_path ) {
					@unlink( $image_path );
				}
			} else {
				imagedestroy( $image );
				$upload['file'] = $image_path;
				$upload['type'] = $image_info['mime'];
			}
		}
	}
	return $upload;
}
if(isset($horsetools_options['media-webp1']) && !isset($horsetools_options['media-avif2'])){
function horsetools_convert_to_webp_upload($upload) {
    // Bail rather than fatal on an Imagick-only host (see horsetools_gd_available).
    if ( ! horsetools_gd_available() ) { return $upload; }
    $upload = horsetools_convert_to_webp($upload); 
    return $upload;
}
add_filter('wp_handle_upload', 'horsetools_convert_to_webp_upload');
}
# chuyen anh jpg, png sang avif
// cho phep avif wp
if(isset($horsetools_options['media-avif1'])){
function horsetools_add_avif_support( $mime_types ) {
    $mime_types['avif'] = 'image/avif';
    $mime_types['avifs'] = 'image/avif-sequence';
    return $mime_types;
}
add_filter( 'upload_mimes', 'horsetools_add_avif_support' );
// check GD ho tro avif
function horsetools_check_gd_avif_support() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( function_exists( 'gd_info' ) ) {
		$gd_info = gd_info();
		if ( ! isset( $gd_info['AVIF Support'] ) || ! $gd_info['AVIF Support'] ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'GD Library does not support AVIF images', 'horse-tools' ) . '</p></div>';
		}
	} else {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'GD Library is not installed', 'horse-tools' ) . '</p></div>';
	}
}
if ( ! function_exists( 'check_gd_avif_support' ) ) {
	function check_gd_avif_support() {
		horsetools_check_gd_avif_support();
	}
}
add_action( 'admin_notices', 'horsetools_check_gd_avif_support' );
}
function horsetools_convert_to_avif( $upload ) {
	// Bail rather than fatal on an Imagick-only host (see horsetools_gd_available).
	if ( ! horsetools_gd_available() || ! function_exists( 'imageavif' ) ) {
		return $upload;
	}
	if ( ! is_array( $upload ) || empty( $upload['file'] ) || ! is_readable( $upload['file'] ) ) {
		return $upload;
	}
	$image_path = $upload['file'];
	global $horsetools_options;
	$compression_quality  = ( ! empty( $horsetools_options['media-avif21'] ) && is_scalar( $horsetools_options['media-avif21'] ) ) ? max( 1, min( 100, (int) $horsetools_options['media-avif21'] ) ) : 60;
	$supported_mime_types = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
	);
	$image_info = @getimagesize( $image_path );
	if ( is_array( $image_info ) && isset( $image_info['mime'] ) && array_key_exists( $image_info['mime'], $supported_mime_types ) ) {
		$image = horsetools_open_image( $image_path );
		if ( $image ) {
			if ( imageistruecolor( $image ) ) {
				imagealphablending( $image, false );
				imagesavealpha( $image, true );
				$file_dir  = dirname( $image_path );
				$base_name = basename( $image_path );
				$avif_name = preg_replace( '/\.(jpe?g|jpe|jfif|png)$/i', '.avif', $base_name );
				if ( null === $avif_name || $avif_name === $base_name ) {
					$avif_name = $base_name . '.avif';
				}
				$unique_file_name = wp_unique_filename( $file_dir, $avif_name );
				$unique_avif_path = trailingslashit( $file_dir ) . $unique_file_name;

				$written = @imageavif( $image, $unique_avif_path, $compression_quality );
				imagedestroy( $image );

				if ( ! $written || ! file_exists( $unique_avif_path ) || 0 === (int) @filesize( $unique_avif_path ) ) {
					@unlink( $unique_avif_path );
					return $upload;
				}
				$upload['file'] = $unique_avif_path;
				if ( ! empty( $upload['url'] ) ) {
					$upload['url'] = trailingslashit( dirname( $upload['url'] ) ) . $unique_file_name;
				}
				$upload['type'] = 'image/avif';
				if ( $unique_avif_path !== $image_path ) {
					@unlink( $image_path );
				}
			} else {
				imagedestroy( $image );
				$upload['file'] = $image_path;
				$upload['type'] = $image_info['mime'];
			}
		}
	}
	return $upload;
}
if(isset($horsetools_options['media-avif2'])){
function horsetools_convert_to_avif_upload($upload) {
    $upload = horsetools_convert_to_avif($upload); 
    return $upload;
}
add_filter('wp_handle_upload', 'horsetools_convert_to_avif_upload');
}
# giới hạn kích thước ảnh png khi tải lên
if ( isset( $horsetools_options['media-zip2'] ) ) {
function horsetools_image_resize( $file ) {
	// Bail rather than fatal on an Imagick-only host (see horsetools_gd_available).
	if ( ! horsetools_gd_available() ) {
		return $file;
	}
	if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
		return $file;
	}
	global $horsetools_options;
	$image_type = horsetools_detect_imagetype( $file['tmp_name'] );
	if ( false === $image_type ) {
		return $file;
	}
	$allowed_formats = array();
	if ( function_exists( 'imagecreatefrompng' ) && function_exists( 'imagepng' ) ) {
		$allowed_formats[] = IMAGETYPE_PNG;
	}
	if ( function_exists( 'imagecreatefromjpeg' ) && function_exists( 'imagejpeg' ) ) {
		$allowed_formats[] = IMAGETYPE_JPEG;
	}
	if ( function_exists( 'imagecreatefromwebp' ) && function_exists( 'imagewebp' ) ) {
		$allowed_formats[] = IMAGETYPE_WEBP;
	}
	if ( defined( 'IMAGETYPE_AVIF' ) && function_exists( 'imagecreatefromavif' ) && function_exists( 'imageavif' ) ) {
		$allowed_formats[] = IMAGETYPE_AVIF;
	}

	if ( in_array( $image_type, $allowed_formats, true ) ) {
		$image = horsetools_open_image( $file['tmp_name'] );
		if ( $image ) {
			// bo qua neu anh 8bit
			if ( ! imageistruecolor( $image ) ) {
				imagedestroy( $image );
				return $file;
			}

			$width      = imagesx( $image );
			$height     = imagesy( $image );
			$max_width  = ( ! empty( $horsetools_options['media-zip21'] ) && is_scalar( $horsetools_options['media-zip21'] ) ) ? max( 1, (int) $horsetools_options['media-zip21'] ) : $width;
			$max_height = ( ! empty( $horsetools_options['media-zip22'] ) && is_scalar( $horsetools_options['media-zip22'] ) ) ? max( 1, (int) $horsetools_options['media-zip22'] ) : $height;

			// bo qua neu anh có kich thuoc nho hon
			if ( $width <= $max_width && $height <= $max_height ) {
				imagedestroy( $image );
				return $file;
			}

			$ratio      = min( $max_width / $width, $max_height / $height );
			$new_width  = max( 1, (int) round( $width * $ratio ) );
			$new_height = max( 1, (int) round( $height * $ratio ) );

			$new_image = imagecreatetruecolor( $new_width, $new_height );
			if ( false === $new_image ) {
				imagedestroy( $image );
				return $file;
			}
			if ( IMAGETYPE_PNG === $image_type || IMAGETYPE_WEBP === $image_type || ( defined( 'IMAGETYPE_AVIF' ) && IMAGETYPE_AVIF === $image_type ) ) {
				imagealphablending( $new_image, false );
				imagesavealpha( $new_image, true );
				$transparent = imagecolorallocatealpha( $new_image, 255, 255, 255, 127 );
				imagefilledrectangle( $new_image, 0, 0, $new_width, $new_height, $transparent );
			}
			imagecopyresampled( $new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height );
			if ( IMAGETYPE_PNG === $image_type && function_exists( 'imagepng' ) ) {
				@imagepng( $new_image, $file['tmp_name'] );
			} elseif ( IMAGETYPE_JPEG === $image_type && function_exists( 'imagejpeg' ) ) {
				@imagejpeg( $new_image, $file['tmp_name'] );
			} elseif ( IMAGETYPE_WEBP === $image_type && function_exists( 'imagewebp' ) ) {
				@imagewebp( $new_image, $file['tmp_name'] );
			} elseif ( defined( 'IMAGETYPE_AVIF' ) && IMAGETYPE_AVIF === $image_type && function_exists( 'imageavif' ) ) {
				@imageavif( $new_image, $file['tmp_name'] );
			}
			imagedestroy( $image );
			imagedestroy( $new_image );
		}
	}
	return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'horsetools_image_resize' );
}
# khung thoi ma
function horsetools_toRGBA( $mau ) {
	if ( ! is_string( $mau ) ) {
		return array( 0, 0, 0, 0 );
	}
	$mau   = trim( $mau );
	$clamp = function ( $v, $min, $max ) {
		return max( $min, min( $max, (int) $v ) );
	};
	if ( 0 === stripos( $mau, 'rgba' ) ) {
		$vals = sscanf( $mau, 'rgba(%d, %d, %d, %f)' );
		if ( is_array( $vals ) && count( $vals ) >= 4 && null !== $vals[0] && null !== $vals[1] && null !== $vals[2] && null !== $vals[3] ) {
			$a_float = max( 0.0, min( 1.0, (float) $vals[3] ) );
			$alpha   = $clamp( round( 127 - ( $a_float * 127 ) ), 0, 127 );
			return array( $clamp( $vals[0], 0, 255 ), $clamp( $vals[1], 0, 255 ), $clamp( $vals[2], 0, 255 ), $alpha );
		}
	} elseif ( 0 === stripos( $mau, 'rgb' ) ) {
		$vals = sscanf( $mau, 'rgb(%d, %d, %d)' );
		if ( is_array( $vals ) && count( $vals ) >= 3 && null !== $vals[0] && null !== $vals[1] && null !== $vals[2] ) {
			return array( $clamp( $vals[0], 0, 255 ), $clamp( $vals[1], 0, 255 ), $clamp( $vals[2], 0, 255 ), 0 );
		}
	} elseif ( 0 === strpos( $mau, '#' ) ) {
		$len = strlen( $mau );
		if ( 4 === $len ) {
			$vals = sscanf( $mau, '#%1x%1x%1x' );
			if ( is_array( $vals ) && count( $vals ) >= 3 && null !== $vals[0] && null !== $vals[1] && null !== $vals[2] ) {
				return array( $clamp( $vals[0] * 17, 0, 255 ), $clamp( $vals[1] * 17, 0, 255 ), $clamp( $vals[2] * 17, 0, 255 ), 0 );
			}
		} elseif ( 7 === $len ) {
			$vals = sscanf( $mau, '#%02x%02x%02x' );
			if ( is_array( $vals ) && count( $vals ) >= 3 && null !== $vals[0] && null !== $vals[1] && null !== $vals[2] ) {
				return array( $clamp( $vals[0], 0, 255 ), $clamp( $vals[1], 0, 255 ), $clamp( $vals[2], 0, 255 ), 0 );
			}
		} elseif ( 9 === $len ) {
			$vals = sscanf( $mau, '#%02x%02x%02x%02x' );
			if ( is_array( $vals ) && count( $vals ) >= 4 && null !== $vals[0] && null !== $vals[1] && null !== $vals[2] && null !== $vals[3] ) {
				$a_byte = $clamp( $vals[3], 0, 255 );
				$alpha  = $clamp( round( 127 - ( $a_byte / 255 * 127 ) ), 0, 127 );
				return array( $clamp( $vals[0], 0, 255 ), $clamp( $vals[1], 0, 255 ), $clamp( $vals[2], 0, 255 ), $alpha );
			}
		}
	}
	return array( 0, 0, 0, 0 );
}
if ( isset( $horsetools_options['media-cutop1'] ) ) {
function horsetools_add_borderimg( $param1, $param2 = null ) {
	global $horsetools_options;
	// Kiểm tra và lấy attachment_id và original_file
	if ( is_null( $param2 ) ) {
		$attachment_id = $param1;
		$original_file = get_attached_file( $attachment_id );
		$metadata      = array();
	} else {
		$metadata      = $param1;
		$attachment_id = $param2;
		$original_file = get_attached_file( $attachment_id );
	}
	// Kiểm tra và lấy đường dẫn khung
	$logo        = '';
	$local_frame = '';
	$tmp_frame   = '';
	if ( ! empty( $horsetools_options['media-cutop11'] ) && is_scalar( $horsetools_options['media-cutop11'] ) && empty( $horsetools_options['media-cutop12'] ) ) {
		$frame_key   = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $horsetools_options['media-cutop11'] );
		$frame_key   = '' !== $frame_key ? $frame_key : '1';
		$local_frame = HORSETOOLS_DIR . 'img/khung/' . $frame_key . '.png';
	} elseif ( ! empty( $horsetools_options['media-cutop12'] ) && is_scalar( $horsetools_options['media-cutop12'] ) ) {
		$logo = esc_url_raw( (string) $horsetools_options['media-cutop12'] );
	} else {
		$local_frame = HORSETOOLS_DIR . 'img/khung/1.png';
	}
	if ( $local_frame ) {
		// Khung mac dinh cua plugin: dung thang duong dan local, khong can HTTP.
		if ( ! file_exists( $local_frame ) ) {
			return $metadata;
		}
		$watermark_path = $local_frame;
	} else {
		// Kiểm tra phần mở rộng của file ảnh
		$extension = strtolower( pathinfo( (string) wp_parse_url( $logo, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'png', 'jpg', 'jpeg' ), true ) ) {
			return $metadata;
		}
		// Tai anh khung ve temp file qua HTTP API co chong SSRF cua WordPress.
		$tmp_frame = horsetools_fetch_remote_image( $logo );
		if ( ! $tmp_frame ) {
			return $metadata;
		}
		$watermark_path = $tmp_frame;
	}
	// Thêm khung vào ảnh gốc nếu tệp tồn tại
	if ( $original_file && file_exists( $original_file ) ) {
		horsetools_apply_add_borderimg( $original_file, $watermark_path );
	}
	// Thêm khung vào tất cả các kích thước ảnh khác nếu không phải là add_attachment
	if ( ! is_null( $param2 ) && is_array( $metadata ) && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) && $original_file ) {
		$base_dir = trailingslashit( dirname( $original_file ) );
		foreach ( $metadata['sizes'] as $size => $data ) {
			if ( ! is_array( $data ) || empty( $data['file'] ) ) {
				continue;
			}
			$resized_file = $base_dir . basename( (string) $data['file'] );
			if ( $resized_file && file_exists( $resized_file ) ) {
				horsetools_apply_add_borderimg( $resized_file, $watermark_path );
			}
		}
	}
	if ( $tmp_frame ) {
		@unlink( $tmp_frame );
	}
	return $metadata;
}
// Hàm để áp dụng khung cho ảnh cụ thể
function horsetools_apply_add_borderimg( $file, $watermark_path ) {
	if ( ! horsetools_gd_available() || ! $file || ! is_readable( $file ) ) {
		return;
	}
	global $horsetools_options;
	$image_type = horsetools_detect_imagetype( $file );
	$image      = horsetools_open_image( $file );
	if ( ! $image ) {
		return;
	}
	// Kiểm tra xem ảnh có phải truecolor không
	if ( function_exists( 'imageistruecolor' ) && ! imageistruecolor( $image ) ) {
		imagedestroy( $image );
		return;
	}
	$image_width  = imagesx( $image );
	$image_height = imagesy( $image );
	if ( $image_width <= 0 || $image_height <= 0 ) {
		imagedestroy( $image );
		return;
	}
	if ( isset( $horsetools_options['media-cutop13'] ) ) {
		imageflip( $image, IMG_FLIP_HORIZONTAL );
	}
	// Tải watermark (border image)
	$watermark = horsetools_open_image( $watermark_path );
	if ( ! $watermark ) {
		imagedestroy( $image );
		return;
	}
	$watermark_width  = imagesx( $watermark );
	$watermark_height = imagesy( $watermark );
	if ( $watermark_width <= 0 || $watermark_height <= 0 ) {
		imagedestroy( $watermark );
		imagedestroy( $image );
		return;
	}
	// Tạo watermark mới có kích thước khớp với ảnh upload lên
	$resized_watermark = imagecreatetruecolor( $image_width, $image_height );
	if ( false === $resized_watermark ) {
		imagedestroy( $watermark );
		imagedestroy( $image );
		return;
	}
	imagealphablending( $resized_watermark, false );
	imagesavealpha( $resized_watermark, true );
	$transparent_bg = imagecolorallocatealpha( $resized_watermark, 0, 0, 0, 127 );
	imagefilledrectangle( $resized_watermark, 0, 0, $image_width, $image_height, $transparent_bg );
	// Thay đổi kích thước watermark để khớp với kích thước ảnh
	imagecopyresampled(
		$resized_watermark,
		$watermark,
		0,
		0,
		0,
		0,
		$image_width,
		$image_height,
		$watermark_width,
		$watermark_height
	);
	if ( ! empty( $horsetools_options['media-cutop14'] ) && is_scalar( $horsetools_options['media-cutop14'] ) && 100 !== (int) $horsetools_options['media-cutop14'] && function_exists( 'imagefilter' ) && defined( 'IMG_FILTER_COLORIZE' ) ) {
		$opacity = max( 0, min( 100, (int) $horsetools_options['media-cutop14'] ) );
		$delta   = max( 0, min( 127, intval( 127 * ( 100 - $opacity ) / 100 ) ) );
		if ( $delta > 0 ) {
			imagefilter( $resized_watermark, IMG_FILTER_COLORIZE, 0, 0, 0, $delta );
		}
	}
	// lớp phủ màu
	if ( ! empty( $horsetools_options['media-cutop-c1'] ) ) {
		list( $r, $g, $b, $alpha ) = horsetools_toRGBA( $horsetools_options['media-cutop-c1'] );
		$alpha                     = min( $alpha + 70, 127 );
		imagealphablending( $image, true );
		$tint = imagecolorallocatealpha( $image, $r, $g, $b, $alpha );
		imagefilledrectangle( $image, 0, 0, $image_width - 1, $image_height - 1, $tint );
	}
	imagealphablending( $image, true );
	imagecopy( $image, $resized_watermark, 0, 0, 0, 0, $image_width, $image_height );
	if ( IMAGETYPE_WEBP === $image_type && function_exists( 'imagewebp' ) ) {
		imagesavealpha( $image, true );
		@imagewebp( $image, $file );
	} elseif ( IMAGETYPE_JPEG === $image_type && function_exists( 'imagejpeg' ) ) {
		@imagejpeg( $image, $file );
	} elseif ( IMAGETYPE_PNG === $image_type && function_exists( 'imagepng' ) ) {
		imagesavealpha( $image, true );
		@imagepng( $image, $file );
	} elseif ( defined( 'IMAGETYPE_AVIF' ) && IMAGETYPE_AVIF === $image_type && function_exists( 'imageavif' ) ) {
		imagesavealpha( $image, true );
		@imageavif( $image, $file );
	}
	// Giải phóng bộ nhớ
	imagedestroy( $image );
	imagedestroy( $resized_watermark );
	imagedestroy( $watermark );
}
if (isset($horsetools_options['media-cutop-hook']) && !isset($horsetools_options['media-png-8'])){
	add_filter('wp_generate_attachment_metadata', 'horsetools_add_borderimg', 10, 2);
} else {
	add_action('add_attachment', 'horsetools_add_borderimg');
}
}
# Hàm thêm watermark cho hinh anh tai len
if ( isset( $horsetools_options['media-logo1'] ) ) {
function horsetools_add_watermark( $param1, $param2 = null ) {
	global $horsetools_options;
	// Kiểm tra và lấy attachment_id và original_file
	if ( is_null( $param2 ) ) {
		$attachment_id = $param1;
		$original_file = get_attached_file( $attachment_id );
		$metadata      = array();
	} else {
		$metadata      = $param1;
		$attachment_id = $param2;
		$original_file = get_attached_file( $attachment_id );
	}
	// Kiểm tra tùy chọn watermark
	if ( empty( $horsetools_options['media-logo10'] ) && empty( $horsetools_options['media-logo11'] ) ) {
		return $metadata;
	}
	$logo      = '';
	$logotext  = '';
	$tmp_logo  = '';
	// Kiểm tra logo
	if ( ! empty( $horsetools_options['media-logo11'] ) && is_scalar( $horsetools_options['media-logo11'] ) ) {
		$logo      = (string) $horsetools_options['media-logo11'];
		$url_path  = (string) wp_parse_url( $logo, PHP_URL_PATH );
		$extension = strtolower( pathinfo( '' !== $url_path ? $url_path : (string) $logo, PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'png', 'jpg', 'jpeg' ), true ) ) {
			$logo = '';
		}
		if ( $logo ) {
			if ( file_exists( $logo ) ) {
				// Duong dan local: giu nguyen hanh vi cu.
				$tmp_logo = '';
			} else {
				// Tai logo ve temp file qua HTTP API co chong SSRF cua WordPress.
				$tmp_logo = horsetools_fetch_remote_image( $logo );
				$logo     = $tmp_logo ? $tmp_logo : '';
			}
		}
	}
	// Xử lý text watermark nếu không có logo
	if ( empty( $logo ) && ! empty( $horsetools_options['media-logo10'] ) && is_scalar( $horsetools_options['media-logo10'] ) ) {
		$logotext = (string) $horsetools_options['media-logo10'];
	}
	// Nếu cả logo và text đều rỗng thì return metadata
	if ( empty( $logo ) && empty( $logotext ) ) {
		if ( $tmp_logo ) {
			@unlink( $tmp_logo );
		}
		return $metadata;
	}
	// Gán đường dẫn watermark hoặc xử lý text watermark
	$watermark_path = ! empty( $logo ) ? $logo : '';
	// Thêm watermark vào ảnh gốc nếu tệp tồn tại
	if ( $original_file && file_exists( $original_file ) ) {
		horsetools_apply_watermark( $original_file, $watermark_path, $logotext );
	}
	// Thêm watermark vào tất cả các kích thước ảnh khác nếu không phải là add_attachment
	if ( ! is_null( $param2 ) && is_array( $metadata ) && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) && $original_file ) {
		$base_dir = trailingslashit( dirname( $original_file ) );
		foreach ( $metadata['sizes'] as $size => $data ) {
			if ( ! is_array( $data ) || empty( $data['file'] ) ) {
				continue;
			}
			$resized_file = $base_dir . basename( (string) $data['file'] );
			if ( $resized_file && file_exists( $resized_file ) ) {
				horsetools_apply_watermark( $resized_file, $watermark_path, $logotext );
			}
		}
	}
	if ( $tmp_logo ) {
		@unlink( $tmp_logo );
	}
	return $metadata;
}
function horsetools_apply_watermark( $file, $watermark_path = '', $logotext = '' ) {
	if ( ! horsetools_gd_available() || ! $file || ! is_readable( $file ) ) {
		return;
	}
	global $horsetools_options;
	$image_type = horsetools_detect_imagetype( $file );
	$image      = horsetools_open_image( $file );
	if ( ! $image ) {
		return;
	}
	// Kiểm tra xem ảnh có phải truecolor không
	if ( function_exists( 'imageistruecolor' ) && ! imageistruecolor( $image ) ) {
		imagedestroy( $image );
		return;
	}
	$image_width  = imagesx( $image );
	$image_height = imagesy( $image );
	// neu anh cao nho hon 200 thi khong them logo
	if ( $image_height < 200 || $image_width <= 0 ) {
		imagedestroy( $image );
		return;
	}
	// Xử lý text watermark
	if ( ! empty( $logotext ) ) {
		// Was font/logo.ttf — which was Microsoft/Monotype Times New Roman,
		// a proprietary Windows font that cannot legally be redistributed in
		// a plugin. Replaced with Tinos Bold (Steve Matteson, redistributable,
		// metric-compatible with Times New Roman) so the watermark looks the
		// same. Bail gracefully if the file is somehow missing rather than
		// letting imagettftext() fatal.
		$font_file = HORSETOOLS_DIR . 'font/watermark.ttf';
		if ( ! is_readable( $font_file ) || ! function_exists( 'imagettftext' ) || ! function_exists( 'imagettfbbox' ) ) {
			imagedestroy( $image );
			return;
		}
		$font_size = 50;
		$text      = (string) $logotext;
		$bbox      = @imagettfbbox( $font_size, 0, $font_file, $text );
		if ( ! is_array( $bbox ) ) {
			imagedestroy( $image );
			return;
		}
		$text_width       = max( 1, abs( $bbox[2] - $bbox[0] ) );
		$text_height      = max( 1, abs( $bbox[1] - $bbox[7] ) );
		$watermark_width  = (int) ( $text_width + 30 );
		$watermark_height = (int) ( $text_height + 30 );
		$watermark        = imagecreatetruecolor( $watermark_width, $watermark_height );
		if ( false === $watermark ) {
			imagedestroy( $image );
			return;
		}
		imagealphablending( $watermark, false );
		imagesavealpha( $watermark, true );
		$transparent_color = imagecolorallocatealpha( $watermark, 0, 0, 0, 127 );
		imagefilledrectangle( $watermark, 0, 0, $watermark_width, $watermark_height, $transparent_color );
		$hex_color = ( ! empty( $horsetools_options['media-logo10-c1'] ) && is_scalar( $horsetools_options['media-logo10-c1'] ) ) ? (string) $horsetools_options['media-logo10-c1'] : '#999999';
		list( $r, $g, $b ) = horsetools_toRGBA( $hex_color );
		$text_color        = imagecolorallocate( $watermark, $r, $g, $b );
		$x                 = (int) round( ( $watermark_width - $text_width ) / 2 );
		$y                 = (int) round( ( $watermark_height - $text_height ) / 2 + $text_height );
		imagettftext( $watermark, $font_size, 0, $x, $y, $text_color, $font_file, $text );
	} else {
		// Xử lý logo watermark
		$watermark = horsetools_open_image( $watermark_path );
		if ( ! $watermark ) {
			imagedestroy( $image );
			return;
		}
		$watermark_width  = imagesx( $watermark );
		$watermark_height = imagesy( $watermark );
		if ( $watermark_width <= 0 || $watermark_height <= 0 ) {
			imagedestroy( $watermark );
			imagedestroy( $image );
			return;
		}
	}
	if ( ! empty( $horsetools_options['media-logo13'] ) && is_scalar( $horsetools_options['media-logo13'] ) && $watermark_width > 0 ) {
		$ratio           = max( 1, min( 100, (float) $horsetools_options['media-logo13'] ) );
		$watermark_ratio = $ratio / 100;
		$new_width       = max( 1, (int) round( $image_width * $watermark_ratio ) );
		$new_height      = max( 1, (int) round( ( $watermark_height / $watermark_width ) * $new_width ) );
		$scaled          = imagescale( $watermark, $new_width, $new_height );
		imagedestroy( $watermark );
		if ( false === $scaled ) {
			imagedestroy( $image );
			return;
		}
		$watermark        = $scaled;
		$watermark_width  = imagesx( $watermark );
		$watermark_height = imagesy( $watermark );
	}
	$pos = ( isset( $horsetools_options['media-logo12'] ) && is_scalar( $horsetools_options['media-logo12'] ) ) ? (string) $horsetools_options['media-logo12'] : 'Center';
	if ( 'Center' === $pos ) {
		$watermark_pos_x = intval( ( $image_width - $watermark_width ) / 2 );
		$watermark_pos_y = intval( ( $image_height - $watermark_height ) / 2 );
	} elseif ( 'Top Left' === $pos ) {
		$watermark_pos_x = 10;
		$watermark_pos_y = 10;
	} elseif ( 'Top Right' === $pos ) {
		$watermark_pos_x = $image_width - $watermark_width - 10;
		$watermark_pos_y = 10;
	} elseif ( 'Bottom Left' === $pos ) {
		$watermark_pos_x = 10;
		$watermark_pos_y = $image_height - $watermark_height - 10;
	} elseif ( 'Bottom Right' === $pos ) {
		$watermark_pos_x = $image_width - $watermark_width - 10;
		$watermark_pos_y = $image_height - $watermark_height - 10;
	} elseif ( 'Top Center' === $pos ) {
		$watermark_pos_x = intval( ( $image_width - $watermark_width ) / 2 );
		$watermark_pos_y = 10;
	} elseif ( 'Bottom Center' === $pos ) {
		$watermark_pos_x = intval( ( $image_width - $watermark_width ) / 2 );
		$watermark_pos_y = $image_height - $watermark_height - 10;
	} else {
		$watermark_pos_x = intval( ( $image_width - $watermark_width ) / 2 );
		$watermark_pos_y = intval( ( $image_height - $watermark_height ) / 2 );
	}
	imagealphablending( $image, true );
	if ( ! empty( $horsetools_options['media-logo14'] ) && is_scalar( $horsetools_options['media-logo14'] ) && 100 !== (int) $horsetools_options['media-logo14'] ) {
		$opacity           = max( 0, min( 100, (int) $horsetools_options['media-logo14'] ) );
		$watermark_resized = imagecreatetruecolor( $watermark_width, $watermark_height );
		if ( false !== $watermark_resized ) {
			imagealphablending( $watermark_resized, false );
			imagesavealpha( $watermark_resized, true );
			$transparent = imagecolorallocatealpha( $watermark_resized, 0, 0, 0, 127 );
			imagefilledrectangle( $watermark_resized, 0, 0, $watermark_width, $watermark_height, $transparent );
			imagecopy( $watermark_resized, $watermark, 0, 0, 0, 0, $watermark_width, $watermark_height );
			$delta = max( 0, min( 127, intval( 127 * ( 100 - $opacity ) / 100 ) ) );
			if ( $delta > 0 && function_exists( 'imagefilter' ) && defined( 'IMG_FILTER_COLORIZE' ) ) {
				imagefilter( $watermark_resized, IMG_FILTER_COLORIZE, 0, 0, 0, $delta );
			}
			imagecopy( $image, $watermark_resized, $watermark_pos_x, $watermark_pos_y, 0, 0, $watermark_width, $watermark_height );
			imagedestroy( $watermark_resized );
		}
	} else {
		imagecopy( $image, $watermark, $watermark_pos_x, $watermark_pos_y, 0, 0, $watermark_width, $watermark_height );
	}
	// Lưu hình ảnh mới đã thêm watermark
	if ( IMAGETYPE_WEBP === $image_type && function_exists( 'imagewebp' ) ) {
		imagesavealpha( $image, true );
		@imagewebp( $image, $file );
	} elseif ( IMAGETYPE_JPEG === $image_type && function_exists( 'imagejpeg' ) ) {
		@imagejpeg( $image, $file );
	} elseif ( IMAGETYPE_PNG === $image_type && function_exists( 'imagepng' ) ) {
		imagesavealpha( $image, true );
		@imagepng( $image, $file );
	} elseif ( defined( 'IMAGETYPE_AVIF' ) && IMAGETYPE_AVIF === $image_type && function_exists( 'imageavif' ) ) {
		imagesavealpha( $image, true );
		@imageavif( $image, $file );
	}
	imagedestroy( $watermark );
	imagedestroy( $image );
}
if (isset($horsetools_options['media-logo-hook']) && !isset($horsetools_options['media-png-8'])){
	add_filter('wp_generate_attachment_metadata', 'horsetools_add_watermark', 10, 2);
} else {
	add_action('add_attachment', 'horsetools_add_watermark');
}
}
# add media adminbar
function horsetools_watermark_checkbox_adminbar($wp_admin_bar) {
    if ( !is_admin() || !current_user_can('manage_options') ) {
        return;
    }
    $horsetools_options = get_option('horsetools_settings', array());
    // Lấy trạng thái của các tùy chọn watermark
    $watermark_enabled1 = isset($horsetools_options['media-zip1']) && $horsetools_options['media-zip1'] == 1;
    $watermark_enabled2 = isset($horsetools_options['media-webp1']) && $horsetools_options['media-webp1'] == 1;
	$watermark_enabled3 = isset($horsetools_options['media-avif1']) && $horsetools_options['media-avif1'] == 1;
    $watermark_enabled4 = isset($horsetools_options['media-avif2']) && $horsetools_options['media-avif2'] == 1;
    $watermark_enabled5 = isset($horsetools_options['media-zip2']) && $horsetools_options['media-zip2'] == 1;
    $watermark_enabled6 = isset($horsetools_options['media-logo1']) && $horsetools_options['media-logo1'] == 1;
	$watermark_enabled7 = isset($horsetools_options['media-cutop1']) && $horsetools_options['media-cutop1'] == 1;
    // Tạo node chính
    $args = array(
        'id'    => 'horsetools-adw',
        'title' => '<span class="ab-icon"></span> '. __('Media', 'horse-tools'),
        'href'  => '#',
    );
    $wp_admin_bar->add_node($args);
    // Tạo checkbox 1
    $checkbox_args1 = array(
        'id'    => 'horsetools-awc1',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox1" %s /> '. __('Enable JPG image compression', 'horse-tools') .'</label>',
            $watermark_enabled1 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args1);
    // Tạo checkbox 2
    $checkbox_args2 = array(
        'id'    => 'horsetools-awc2',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox2" %s /> '. __('Enable WEBP image compression', 'horse-tools') .'</label>',
            $watermark_enabled2 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args2);
    // Tạo checkbox 3
    $checkbox_args3 = array(
        'id'    => 'horsetools-awc3',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox3" %s /> '. __('Allows uploading AVIF photos', 'horse-tools') .'</label>',
            $watermark_enabled3 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args3);
	// Tạo checkbox 4
    $checkbox_args4 = array(
        'id'    => 'horsetools-awc4',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox4" %s /> '. __('Enable AVIF image compression', 'horse-tools') .'</label>',
            $watermark_enabled4 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args4);
    // Tạo checkbox 5
    $checkbox_args5 = array(
        'id'    => 'horsetools-awc5',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox5" %s /> '. __('Enable image size limitation', 'horse-tools') .'</label>',
            $watermark_enabled5 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args5);
    // Tạo checkbox 6
    $checkbox_args6 = array(
        'id'    => 'horsetools-awc6',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox6" %s /> '. __('Enable watermarks', 'horse-tools') .'</label>',
            $watermark_enabled6 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args6);
	// Tạo checkbox 7
    $checkbox_args7 = array(
        'id'    => 'horsetools-awc7',
        'title' => sprintf(
            '<label><input type="checkbox" id="ht-watermark-checkbox7" %s /> '. __('Enable picture frame', 'horse-tools') .'</label>',
            $watermark_enabled7 ? 'checked="checked"' : ''
        ),
        'parent' => 'horsetools-adw',
    );
    $wp_admin_bar->add_node($checkbox_args7);
}
add_action('admin_bar_menu', 'horsetools_watermark_checkbox_adminbar', 100);
function horsetools_handletoggle_watermark() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Forbidden', 'horse-tools' ) ), 403 );
    }
    if ( ! check_ajax_referer( 'horsetools_watermark_nonce', 'nonce', false ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'horse-tools' ) ), 403 );
    }
    if ( isset( $_POST['enabled'], $_POST['option_key'] ) && is_string( $_POST['enabled'] ) && is_string( $_POST['option_key'] ) ) {
        // Chi cho phep bat/tat dung cac option ma admin bar checkbox thuc su gui len.
        $allowed_keys = array(
            'media-zip1',
            'media-webp1',
            'media-avif1',
            'media-avif2',
            'media-zip2',
            'media-logo1',
            'media-cutop1',
        );
        $enabled    = sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
        $option_key = sanitize_key( wp_unslash( $_POST['option_key'] ) );
        if ( ! in_array( $option_key, $allowed_keys, true ) ) {
            wp_send_json_error( 'Invalid option key', 400 );
        }
        $horsetools_options = get_option( 'horsetools_settings', array() );
        if ( ! is_array( $horsetools_options ) ) {
            $horsetools_options = array();
        }
        if ( 'true' === $enabled ) {
            $horsetools_options[ $option_key ] = 1;
        } else {
            unset( $horsetools_options[ $option_key ] );
        }
        update_option( 'horsetools_settings', $horsetools_options );
        wp_send_json_success( 'Option updated' );
    }
    wp_send_json_error( 'Missing parameters', 400 );
}
add_action('wp_ajax_horsetools_toggle_watermark', 'horsetools_handletoggle_watermark');
function horsetools_watermark_admin_footer() {
    // Chi in nonce cho admin, tranh lo nonce cho user quyen thap.
    if ( ! current_user_can('manage_options') ) { return; }
    ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
        $('#wp-admin-bar-horsetools-adw input[type="checkbox"]').on('change', function() {
            var isChecked = $(this).is(':checked');
            var checkboxId = $(this).attr('id');
            var optionKey = '';
            switch (checkboxId) {
                case 'ht-watermark-checkbox1':
                    optionKey = 'media-zip1';
                    break;
                case 'ht-watermark-checkbox2':
                    optionKey = 'media-webp1';
                    break;
                case 'ht-watermark-checkbox3':
                    optionKey = 'media-avif1';
                    break;
				case 'ht-watermark-checkbox4':
                    optionKey = 'media-avif2';
                    break;
                case 'ht-watermark-checkbox5':
                    optionKey = 'media-zip2';
                    break;
                case 'ht-watermark-checkbox6':
                    optionKey = 'media-logo1';
                    break;
				case 'ht-watermark-checkbox7':
                    optionKey = 'media-cutop1';
                    break;
                default:
                    return; // Không xác định được checkbox, thoát
            }
            $.ajax({
                url: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>,
                type: 'POST',
                data: {
                    action: 'horsetools_toggle_watermark',
                    nonce: '<?php echo esc_js( wp_create_nonce( 'horsetools_watermark_nonce' ) ); ?>',
                    enabled: isChecked ? 'true' : 'false',
                    option_key: optionKey
                },
                success: function(response) {
                    if (response && response.success) {
                        alert(<?php echo wp_json_encode( __( 'Settings changed', 'horse-tools' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>);
                    } else {
                        var msg = (response && response.data && response.data.message) ? response.data.message : (response && response.data ? response.data : '');
                        alert(<?php echo wp_json_encode( __( 'Failed to update setting:', 'horse-tools' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?> + ' ' + msg);
                    }
                },
                error: function() {
                    alert(<?php echo wp_json_encode( __( 'An error occurred', 'horse-tools' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>);
                }
            });
        });
    });
    </script>
    <?php
}
add_action('admin_footer', 'horsetools_watermark_admin_footer');

