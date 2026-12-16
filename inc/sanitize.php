<?php
/**
 * Horse Tools - shared settings sanitizer.
 *
 * Every register_setting() call in main/*.php stores an associative array that
 * mixes types (colours, numbers, URLs, plain text, and a few fields that hold
 * raw HTML/JS/SVG by design). This file provides one reusable walker plus a
 * thin per-group wrapper for each option, so that nothing is ever written to
 * the database exactly as it was POSTed.
 *
 * Design rules (deliberate):
 *  - Keys are classified by EXPLICIT name, not by loose pattern matching. The
 *    same suffix means different things in different groups (e.g.
 *    'main-c1' is a colour in the TOC group while 'main-search-c1' is a
 *    number), so pattern guessing would silently corrupt settings.
 *  - Unknown keys are NEVER dropped. They fall through to sanitize_text_field()
 *    (or a recursive walk for arrays), which is lossless for plain strings.
 *  - Non-scalar values (checkbox/post-type arrays) are walked recursively.
 *
 * @package Horse Tools
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* -------------------------------------------------------------------------
 * 1. Intentionally raw keys
 * ---------------------------------------------------------------------- */

/**
 * Keys whose value MUST be stored (and echoed) unfiltered.
 *
 * These are the plugin's "custom code" features: the header/footer/login
 * script boxes, the custom CSS boxes, the AdSense / ads.txt payloads, the
 * custom SVG icon fields, the admin-footer HTML, and a couple of stored
 * credentials (an SMTP app password, Google service-account JSON) that must
 * survive byte-for-byte.
 *
 * Filtering any of these breaks the feature outright - a custom <script> or an
 * inline SVG cannot survive sanitize_text_field() or wp_kses_post().
 *
 * SECURITY NOTE: these options are only writable through the plugin's own
 * settings screens, which are gated on the 'manage_options' capability, and
 * WordPress already treats a user who has 'manage_options' (and
 * 'unfiltered_html') as able to inject arbitrary front-end markup. This
 * allow-list is therefore explicit and closed: nothing outside it is exempt.
 *
 * @return string[] Exact key names that are stored raw.
 */
function horsetools_sanitize_raw_keys() {
	return array(
		// main/code.php - custom CSS (code1/11/12) and custom JS/HTML blocks.
		'code1', 'code11', 'code12', 'code2', 'code3', 'code4', 'code5',
		// main/ads.php - AdSense / ad network code and the ads.txt body.
		'ads-sense11', 'ads-sense-p1', 'ads-sense-p2', 'ads-sense-c3', 'ads-adstxt2',
		// main/admin.php - HTML shown in the wp-admin footer.
		'custom-foo11',
		// main/admin.php - SMTP application password (must not be trimmed/altered).
		'mail-gsmtp14',
		// main/gindex.php - Google service-account JSON credentials.
		'json1',
		// main/page/1speed.php - critical CSS inlined for async-CSS (verbatim).
		'speed-acss-critical',
	);
}

/**
 * Dynamic (numbered) raw keys.
 *
 * The chat button / navigation bar repeaters let the admin paste a custom
 * inline <svg> per item, and the Google Index screen stores one JSON
 * credential blob per row. Both are raw by design; see the note above.
 *
 * @return string[] Regular expressions matched against the key name.
 */
function horsetools_sanitize_raw_key_patterns() {
	return array(
		'/^json\d+$/',        // Google service-account JSON credential rows.
	);
}

/**
 * Is this key on the intentionally-raw allow-list?
 *
 * @param string $key Option key.
 * @return bool
 */
function horsetools_sanitize_is_raw( $key ) {
	if ( in_array( $key, horsetools_sanitize_raw_keys(), true ) ) {
		return true;
	}
	foreach ( horsetools_sanitize_raw_key_patterns() as $pattern ) {
		if ( preg_match( $pattern, $key ) ) {
			return true;
		}
	}
	return false;
}

if ( ! function_exists( 'horsetools_svg_strip_remote_refs' ) ) {
	/**
	 * Strip absolute external references from a sanitised SVG.
	 *
	 * Preserves #fragment and /site-relative paths while removing remote
	 * protocol/scheme-relative href, xlink:href, and src attributes.
	 *
	 * @param string $svg Sanitised SVG markup.
	 * @return string
	 */
	function horsetools_svg_strip_remote_refs( $svg ) {
		if ( ! is_string( $svg ) || '' === trim( $svg ) || ! class_exists( 'DOMDocument' ) ) {
			return (string) $svg;
		}
		$doc    = new DOMDocument();
		$prev   = libxml_use_internal_errors( true );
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

/**
 * Convert a numeric Unicode code point to UTF-8 safely.
 *
 * @param int $cp Unicode code point.
 * @return string UTF-8 character or replacement character.
 */
function horsetools_svg_codepoint_to_utf8( $cp ) {
	$cp = (int) $cp;
	if ( $cp <= 0 || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
		return "\xEF\xBF\xBD";
	}
	if ( $cp <= 0x7F ) {
		return chr( $cp );
	}
	if ( $cp <= 0x7FF ) {
		return chr( 0xC0 | ( $cp >> 6 ) )
			. chr( 0x80 | ( $cp & 0x3F ) );
	}
	if ( $cp <= 0xFFFF ) {
		return chr( 0xE0 | ( $cp >> 12 ) )
			. chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) )
			. chr( 0x80 | ( $cp & 0x3F ) );
	}
	return chr( 0xF0 | ( $cp >> 18 ) )
		. chr( 0x80 | ( ( $cp >> 12 ) & 0x3F ) )
		. chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) )
		. chr( 0x80 | ( $cp & 0x3F ) );
}

/**
 * Multi-pass HTML/XML numeric and named entity decoder for SVG attributes.
 *
 * @param string $val Raw attribute value.
 * @return string
 */
function horsetools_svg_decode_html_entities( $val ) {
	$val = (string) $val;
	for ( $pass = 0; $pass < 5; $pass++ ) {
		$prev = $val;
		$val  = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$val  = (string) preg_replace_callback(
			'/&#(?:0*(\d+)|[xX]0*([0-9a-fA-F]+));?/',
			function ( $m ) {
				if ( isset( $m[1] ) && '' !== $m[1] ) {
					$cp = ( strlen( $m[1] ) > 7 ) ? 0 : intval( $m[1], 10 );
				} else {
					$hex = isset( $m[2] ) ? $m[2] : '';
					$cp  = ( '' === $hex || strlen( $hex ) > 6 ) ? 0 : hexdec( $hex );
				}
				return horsetools_svg_codepoint_to_utf8( $cp );
			},
			$val
		);
		if ( $val === $prev ) {
			break;
		}
	}
	return $val;
}

/**
 * Validate an SVG attribute against XSS, CSS escapes, and unsafe URLs.
 *
 * @param string $name  Lowercase attribute name.
 * @param string $local Lowercase local attribute name.
 * @param string $val   Attribute value.
 * @return bool
 */
function horsetools_svg_is_safe_attr( $name, $local, $val ) {
	$name              = strtolower( (string) $name );
	$local             = strtolower( (string) $local );
	$val               = horsetools_svg_decode_html_entities( (string) $val );
	$paint_attrs       = array( 'style', 'fill', 'stroke', 'clip-path', 'mask', 'filter', 'marker-start', 'marker-mid', 'marker-end', 'stop-color' );
	$is_paint_or_style = in_array( $name, $paint_attrs, true );

	if ( 0 === strpos( $name, 'on' ) ) {
		return false;
	}
	if ( ( $is_paint_or_style || 'href' === $name || 'xlink:href' === $name )
		&& preg_match( '/&#|&[a-z][a-z0-9]*;/i', $val ) ) {
		return false;
	}
	if ( 'href' === $local || 'xlink:href' === $name ) {
		return (bool) preg_match( '/^#[a-zA-Z_][\w:-]*$/', trim( $val ) );
	}
	if ( $is_paint_or_style && false !== strpos( $val, '\\' ) ) {
		return false;
	}

	$stripped = preg_replace( '/\/\*[\s\S]*?\*\//', '', $val );
	$stripped = (string) $stripped;
	if ( $is_paint_or_style && false !== strpos( $stripped, '/*' ) ) {
		return false;
	}

	$decoded = preg_replace_callback(
		'/\\\\([0-9a-fA-F]{1,6})(?:\r\n|[ \t\r\n\f])?/',
		function ( $m ) {
			$cp = hexdec( $m[1] );
			if ( $cp > 0 && $cp <= 0x7F ) {
				return chr( $cp );
			}
			return '';
		},
		$stripped
	);
	$decoded = preg_replace( '/\\\\(.)/s', '$1', (string) $decoded );

	$candidates = ( $decoded === $stripped ) ? array( $stripped ) : array( $stripped, $decoded );
	foreach ( $candidates as $cand ) {
		$noctl = (string) preg_replace( '/[\x00-\x1f\x7f]+/', '', $cand );
		$views = ( $noctl === $cand ) ? array( $cand ) : array( $cand, $noctl );
		foreach ( $views as $view ) {
			if ( preg_match( '/@import|expression\s*\(|-moz-binding|behavior\s*:|progid\s*:|(?:javascript|vbscript|data)\s*:/i', $view ) ) {
				return false;
			}
			if ( $is_paint_or_style ) {
				if ( preg_match( '/(?<![a-z0-9_-])(?:-(?:webkit|moz|ms|o)-)?(?:image-set|image-rect|image|src|cross-fade)\s*\(/i', $view ) ) {
					return false;
				}
				if ( preg_match( '/(?:https?|ftp|file|blob|filesystem|javascript|vbscript|data)\s*:|\/\//i', $view ) ) {
					return false;
				}
			}
			$url_count = preg_match_all( '/url\s*\(/i', $view, $m_all );
			if ( $url_count > 0 ) {
				if ( 'style' === $name ) {
					$ok_count = preg_match_all( '/url\(\s*(["\']?)#[a-zA-Z_][\w:-]*\1\s*\)/i', $view, $m_ok );
					if ( $ok_count !== $url_count ) {
						return false;
					}
				} else {
					if ( ! preg_match( '/^url\(\s*(["\']?)#[a-zA-Z_][\w:-]*\1\s*\)$/i', trim( $view ) ) ) {
						return false;
					}
				}
			}
		}
	}

	return true;
}

/**
 * Strip DOCTYPE / ENTITY / ELEMENT / ATTLIST / NOTATION declarations safely.
 *
 * @param string $svg Raw SVG markup.
 * @return string
 */
function horsetools_svg_strip_doctype_declarations( $svg ) {
	$svg = (string) $svg;
	$len = strlen( $svg );
	$out = '';
	$i   = 0;

	while ( $i < $len ) {
		$pos = strpos( $svg, '<!', $i );
		if ( false === $pos ) {
			$out .= substr( $svg, $i );
			break;
		}
		if ( $pos > $i ) {
			$out .= substr( $svg, $i, $pos - $i );
		}
		$i = $pos;

		if ( '<!--' === substr( $svg, $i, 4 ) ) {
			$end_comment = strpos( $svg, '-->', $i + 4 );
			if ( false === $end_comment ) {
				$out .= substr( $svg, $i );
				break;
			}
			$out .= substr( $svg, $i, $end_comment + 3 - $i );
			$i    = $end_comment + 3;
			continue;
		}

		if ( '<![CDATA[' === strtoupper( substr( $svg, $i, 9 ) ) ) {
			$end_cdata = strpos( $svg, ']]>', $i + 9 );
			if ( false === $end_cdata ) {
				$out .= substr( $svg, $i );
				break;
			}
			$out .= substr( $svg, $i, $end_cdata + 3 - $i );
			$i    = $end_cdata + 3;
			continue;
		}

		if ( preg_match( '/\G<!(?:DOCTYPE|ENTITY|ELEMENT|ATTLIST|NOTATION)(?=[\s\[>])/i', $svg, $m, 0, $i ) ) {
			$j             = $i + strlen( $m[0] );
			$quote         = '';
			$bracket_depth = 0;
			while ( $j < $len ) {
				$ch = $svg[ $j ];
				if ( '' !== $quote ) {
					if ( $ch === $quote ) {
						$quote = '';
					}
					$j++;
					continue;
				}
				if ( $bracket_depth > 0 && '<' === $ch && '!--' === substr( $svg, $j + 1, 3 ) ) {
					$end_comment = strpos( $svg, '-->', $j + 4 );
					if ( false === $end_comment ) {
						$j = $len;
						break;
					}
					$j = $end_comment + 3;
					continue;
				}
				if ( '"' === $ch || "'" === $ch ) {
					$quote = $ch;
				} elseif ( '[' === $ch ) {
					$bracket_depth++;
				} elseif ( ']' === $ch ) {
					if ( $bracket_depth > 0 ) {
						$bracket_depth--;
					}
				} elseif ( '>' === $ch && 0 === $bracket_depth ) {
					$j++;
					break;
				}
				$j++;
			}
			$i = $j;
			continue;
		}

		$out .= '<!';
		$i   += 2;
	}

	return $out;
}

/**
 * Decode UTF-32 / UTF-16 / UTF-8 BOMs to UTF-8 so encoded SVG payloads cannot slip past.
 *
 * @param string $svg Raw SVG markup.
 * @return string UTF-8 SVG markup or '' if unconvertible.
 */
function horsetools_svg_decode_bom( $svg ) {
	$svg  = (string) $svg;
	$bom4 = substr( $svg, 0, 4 );
	if ( "\x00\x00\xFE\xFF" === $bom4 || "\xFF\xFE\x00\x00" === $bom4 ) {
		$enc = ( "\x00\x00\xFE\xFF" === $bom4 ) ? 'UTF-32BE' : 'UTF-32LE';
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$svg = @mb_convert_encoding( substr( $svg, 4 ), 'UTF-8', $enc );
		} elseif ( function_exists( 'iconv' ) ) {
			$svg = @iconv( $enc, 'UTF-8//IGNORE', substr( $svg, 4 ) );
		} else {
			return '';
		}
		return ( is_string( $svg ) && '' !== trim( $svg ) ) ? $svg : '';
	}
	$bom2 = substr( $svg, 0, 2 );
	if ( "\xFE\xFF" === $bom2 || "\xFF\xFE" === $bom2 ) {
		$enc = ( "\xFE\xFF" === $bom2 ) ? 'UTF-16BE' : 'UTF-16LE';
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$svg = @mb_convert_encoding( substr( $svg, 2 ), 'UTF-8', $enc );
		} elseif ( function_exists( 'iconv' ) ) {
			$svg = @iconv( $enc, 'UTF-8//IGNORE', substr( $svg, 2 ) );
		} else {
			return '';
		}
		return ( is_string( $svg ) && '' !== trim( $svg ) ) ? $svg : '';
	}
	if ( "\xEF\xBB\xBF" === substr( $svg, 0, 3 ) ) {
		$svg = substr( $svg, 3 );
	}
	return $svg;
}

/**
 * Strip DOCTYPE/ENTITY declarations and extract from the first active <svg> root tag
 * outside leading XML comments, processing instructions, and CDATA sections.
 * Does NOT run regex comment-stripping across the <svg> body so CDATA boundaries
 * cannot be merged prior to DOMDocument::loadXML().
 *
 * @param string $svg UTF-8 SVG markup.
 * @return string Fragment starting at <svg... or '' when none found.
 */
function horsetools_svg_extract_root_fragment( $svg ) {
	$svg = horsetools_svg_strip_doctype_declarations( (string) $svg );
	$len = strlen( $svg );
	$i   = 0;

	while ( $i < $len ) {
		$lt = strpos( $svg, '<', $i );
		if ( false === $lt ) {
			return '';
		}
		if ( '<!--' === substr( $svg, $lt, 4 ) ) {
			$end = strpos( $svg, '-->', $lt + 4 );
			if ( false === $end ) {
				return '';
			}
			$i = $end + 3;
			continue;
		}
		if ( '<?' === substr( $svg, $lt, 2 ) ) {
			$end = strpos( $svg, '?>', $lt + 2 );
			if ( false === $end ) {
				return '';
			}
			$i = $end + 2;
			continue;
		}
		if ( '<![CDATA[' === strtoupper( substr( $svg, $lt, 9 ) ) ) {
			$end = strpos( $svg, ']]>', $lt + 9 );
			if ( false === $end ) {
				return '';
			}
			$i = $end + 3;
			continue;
		}
		if ( preg_match( '/\G<svg(?=[\s>\/])/i', $svg, $m, 0, $lt ) ) {
			return substr( $svg, $lt );
		}
		$i = $lt + 1;
	}

	return '';
}

/**
 * Sequential comment-stripper and CDATA-to-escaped-text flattener for the
 * non-DOM wp_kses fallback only (never called before DOMDocument::loadXML()).
 *
 * @param string $svg SVG fragment.
 * @return string
 */
function horsetools_svg_strip_comments_and_escape_cdata( $svg ) {
	$svg = (string) $svg;
	$len = strlen( $svg );
	$out = '';
	$i   = 0;

	while ( $i < $len ) {
		$pos = strpos( $svg, '<!', $i );
		if ( false === $pos ) {
			$out .= substr( $svg, $i );
			break;
		}
		if ( $pos > $i ) {
			$out .= substr( $svg, $i, $pos - $i );
		}
		$i = $pos;

		if ( '<!--' === substr( $svg, $i, 4 ) ) {
			$end = strpos( $svg, '-->', $i + 4 );
			if ( false === $end ) {
				break;
			}
			$i = $end + 3;
			continue;
		}
		if ( '<![CDATA[' === strtoupper( substr( $svg, $i, 9 ) ) ) {
			$end = strpos( $svg, ']]>', $i + 9 );
			if ( false === $end ) {
				break;
			}
			$inner = substr( $svg, $i + 9, $end - ( $i + 9 ) );
			$out  .= htmlspecialchars( $inner, ENT_QUOTES, 'UTF-8' );
			$i     = $end + 3;
			continue;
		}
		$out .= '<!';
		$i   += 2;
	}

	return $out;
}

/**
 * Strict DOM/XML SVG sanitizer used directly on PHP < 8.1 and as post-filter
 * after enshrined/svg-sanitize. Fails closed to '' on invalid XML.
 *
 * @param string $svg Raw SVG markup.
 * @return string Sanitized SVG markup or ''.
 */
function horsetools_sanitize_svg_dom( $svg ) {
	$svg = (string) $svg;
	if ( '' === trim( $svg ) ) {
		return '';
	}

	$svg = horsetools_svg_decode_bom( $svg );
	if ( '' === trim( $svg ) ) {
		return '';
	}

	$svg = horsetools_svg_extract_root_fragment( trim( $svg ) );
	if ( '' === trim( $svg ) ) {
		return '';
	}

	$allowed_tags = array(
		'svg'            => true,
		'g'              => true,
		'path'           => true,
		'circle'         => true,
		'rect'           => true,
		'line'           => true,
		'polyline'       => true,
		'polygon'        => true,
		'ellipse'        => true,
		'defs'           => true,
		'lineargradient' => true,
		'radialgradient' => true,
		'stop'           => true,
		'title'          => true,
		'desc'           => true,
		'symbol'         => true,
		'use'            => true,
		'clippath'       => true,
		'mask'           => true,
		'pattern'        => true,
		'text'           => true,
		'tspan'          => true,
	);
	$allowed_attrs = array(
		'xmlns'               => true,
		'xmlns:xlink'         => true,
		'xml:space'           => true,
		'viewbox'             => true,
		'width'               => true,
		'height'              => true,
		'fill'                => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'stroke-miterlimit'   => true,
		'stroke-dasharray'    => true,
		'stroke-dashoffset'   => true,
		'd'                   => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
		'rx'                  => true,
		'ry'                  => true,
		'x'                   => true,
		'y'                   => true,
		'x1'                  => true,
		'y1'                  => true,
		'x2'                  => true,
		'y2'                  => true,
		'dx'                  => true,
		'dy'                  => true,
		'points'              => true,
		'transform'           => true,
		'class'               => true,
		'id'                  => true,
		'style'               => true,
		'opacity'             => true,
		'fill-opacity'        => true,
		'stroke-opacity'      => true,
		'fill-rule'           => true,
		'clip-rule'           => true,
		'offset'              => true,
		'stop-color'          => true,
		'stop-opacity'        => true,
		'gradientunits'       => true,
		'gradienttransform'   => true,
		'spreadmethod'        => true,
		'patternunits'        => true,
		'patterntransform'    => true,
		'clippathunits'       => true,
		'maskunits'           => true,
		'preserveaspectratio' => true,
		'version'             => true,
		'aria-hidden'         => true,
		'aria-label'          => true,
		'role'                => true,
		'focusable'           => true,
		'href'                => true,
		'xlink:href'          => true,
	);

	if ( class_exists( 'DOMDocument' ) ) {
		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$ok   = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( (string) $dom->documentElement->localName ) ) {
			return '';
		}
		$walk = function ( $node ) use ( &$walk, $dom, $allowed_tags, $allowed_attrs ) {
			$children = array();
			foreach ( $node->childNodes as $child ) {
				$children[] = $child;
			}
			foreach ( $children as $child ) {
				if ( XML_ELEMENT_NODE === $child->nodeType ) {
					$tag = strtolower( (string) $child->localName );
					if ( ! isset( $allowed_tags[ $tag ] ) ) {
						$node->removeChild( $child );
						continue;
					}
					if ( $child->hasAttributes() ) {
						$remove_attrs = array();
						foreach ( $child->attributes as $attr ) {
							$name  = strtolower( (string) $attr->nodeName );
							$local = strtolower( (string) $attr->localName );
							$val   = (string) $attr->nodeValue;
							if ( ! isset( $allowed_attrs[ $name ] ) || ! horsetools_svg_is_safe_attr( $name, $local, $val ) ) {
								$remove_attrs[] = $attr->nodeName;
							}
						}
						foreach ( $remove_attrs as $rm ) {
							$child->removeAttribute( $rm );
						}
					}
					$walk( $child );
				} elseif ( XML_CDATA_SECTION_NODE === $child->nodeType ) {
					$node->replaceChild( $dom->createTextNode( (string) $child->data ), $child );
				} elseif ( XML_COMMENT_NODE === $child->nodeType || XML_PI_NODE === $child->nodeType ) {
					$node->removeChild( $child );
				}
			}
		};
		if ( $dom->documentElement->hasAttributes() ) {
			$root_rm = array();
			foreach ( $dom->documentElement->attributes as $attr ) {
				$name  = strtolower( (string) $attr->nodeName );
				$local = strtolower( (string) $attr->localName );
				$val   = (string) $attr->nodeValue;
				if ( ! isset( $allowed_attrs[ $name ] ) || ! horsetools_svg_is_safe_attr( $name, $local, $val ) ) {
					$root_rm[] = $attr->nodeName;
				}
			}
			foreach ( $root_rm as $rm ) {
				$dom->documentElement->removeAttribute( $rm );
			}
		}
		$walk( $dom->documentElement );
		$clean_xml = $dom->saveXML( $dom->documentElement );
		if ( ! is_string( $clean_xml ) || '' === trim( $clean_xml ) ) {
			return '';
		}
		return $clean_xml;
	}

	if ( ! function_exists( 'wp_kses' ) ) {
		return '';
	}
	$svg        = horsetools_svg_strip_comments_and_escape_cdata( $svg );
	$kses_tags  = array();
	foreach ( $allowed_tags as $tag => $on ) {
		$kses_tags[ $tag ] = $allowed_attrs;
	}
	$clean_kses = wp_kses( $svg, $kses_tags );
	$clean_kses = preg_replace_callback(
		'/<([a-z][a-z0-9:-]*)\b([^>]*)>/i',
		function ( $tag_m ) use ( $allowed_attrs ) {
			$tag        = $tag_m[1];
			$attrs      = $tag_m[2];
			$self_close = '';
			if ( preg_match( '/\/\s*$/', $attrs ) ) {
				$self_close = '/';
				$attrs      = substr( $attrs, 0, strrpos( $attrs, '/' ) );
			}
			$kept_attrs = array();
			$seen_attrs = array();
			if ( preg_match_all(
				'/(?:^|[\s\/]+|(?<=["\']))([a-z][a-z0-9:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i',
				(string) $attrs,
				$attr_matches,
				PREG_SET_ORDER
			) ) {
				foreach ( $attr_matches as $m ) {
					$attr_name = strtolower( $m[1] );
					if ( isset( $seen_attrs[ $attr_name ] ) ) {
						continue;
					}
					$colon = strpos( $attr_name, ':' );
					$local = ( false !== $colon ) ? substr( $attr_name, $colon + 1 ) : $attr_name;
					if ( isset( $m[4] ) ) {
						$raw_val = $m[4];
					} elseif ( isset( $m[3] ) ) {
						$raw_val = $m[3];
					} elseif ( isset( $m[2] ) ) {
						$raw_val = $m[2];
					} else {
						$raw_val = '';
					}
					$decoded = horsetools_svg_decode_html_entities( $raw_val );
					if ( ! isset( $allowed_attrs[ $attr_name ] ) || ! horsetools_svg_is_safe_attr( $attr_name, $local, $decoded ) ) {
						continue;
					}
					$seen_attrs[ $attr_name ] = true;
					$kept_attrs[]             = $m[1] . '="' . esc_attr( $decoded ) . '"';
				}
			}
			$attr_str = ! empty( $kept_attrs ) ? ' ' . implode( ' ', $kept_attrs ) : '';
			return '<' . $tag . $attr_str . $self_close . '>';
		},
		(string) $clean_kses
	);
	$clean_kses = trim( (string) $clean_kses );
	return ( false !== stripos( $clean_kses, '<svg' ) ) ? $clean_kses : '';
}

/**
 * Sanitize an SVG string using enshrined/svg-sanitize on PHP >= 8.1 (or when
 * preloaded) and strict DOM/XML sanitization on PHP < 8.1, stripping remote refs.
 *
 * @param string $svg Raw SVG markup.
 * @return string Sanitized SVG markup.
 */
function horsetools_sanitize_svg( $svg ) {
	$svg = (string) $svg;
	if ( '' === trim( $svg ) ) {
		return '';
	}
	if ( PHP_VERSION_ID >= 80100 && ! class_exists( '\enshrined\svgSanitize\Sanitizer', false ) ) {
		$autoload = defined( 'HORSETOOLS_DIR' ) ? HORSETOOLS_DIR . 'link/svg-sanitize/vendor/autoload.php' : '';
		if ( $autoload && file_exists( $autoload ) ) {
			require_once $autoload;
		}
	}
	if ( class_exists( '\enshrined\svgSanitize\Sanitizer' ) ) {
		$decoded_svg = horsetools_svg_decode_bom( $svg );
		if ( '' === trim( $decoded_svg ) || false === stripos( $decoded_svg, '<svg' ) ) {
			return '';
		}
		$sanitizer = new \enshrined\svgSanitize\Sanitizer();
		$sanitizer->removeRemoteReferences( true );
		try {
			$clean = $sanitizer->sanitize( $decoded_svg );
		} catch ( \Throwable $e ) {
			$clean = false;
		}
		if ( false === $clean || '' === trim( (string) $clean ) ) {
			return '';
		}
		$svg = (string) $clean;
	}
	$clean = horsetools_sanitize_svg_dom( $svg );
	if ( '' === $clean ) {
		return '';
	}
	return horsetools_svg_strip_remote_refs( $clean );
}

/* -------------------------------------------------------------------------
 * 2. Type helpers
 * ---------------------------------------------------------------------- */



/**
 * Numeric keys and their clamp ranges.
 *
 * @return array<string,array{0:int,1:int}>
 */
function horsetools_sanitize_number_keys() {
	return array(
		// main/admin.php - dark mode / scrollbar / chat button geometry.
		'main-mode12'      => array( 0, 5000 ),   // offset from bottom, px
		'main-mode13'      => array( 0, 5000 ),   // offset from side, px
		'main-scroll13'    => array( 0, 200 ),    // scrollbar radius, px
		'main-scroll14'    => array( 0, 200 ),    // scrollbar width, px
		'custom-main18'    => array( 0, 200 ),    // login form border radius, px
		'chat-nut-bot'     => array( 0, 5000 ),   // chat button offset, px
		'chat-nut-lr'      => array( 0, 5000 ),   // chat button offset, px
		'chat-nut-rus'     => array( 0, 200 ),    // chat icon radius, px
		'chat-nut-op'      => array( 0, 1 ),      // chat icon opacity, 0-1
		// main/admin.php - media / uploads.
		'media-up21'       => array( 0, 100000 ), // max upload size, MB
		'media-zip11'      => array( 0, 100 ),    // JPEG/PNG quality
		'media-zip21'      => array( 0, 20000 ),  // max width, px
		'media-zip22'      => array( 0, 20000 ),  // max height, px
		'media-webp11'     => array( 0, 100 ),    // WebP quality
		'media-avif21'     => array( 0, 100 ),    // AVIF quality
		'media-cutop14'    => array( 0, 100 ),    // frame opacity, %
		'media-logo13'     => array( 0, 100 ),    // watermark scale, %
		'media-logo14'     => array( 0, 100 ),    // watermark opacity, %
		// main/admin.php - SMTP port.
		'mail-gsmtp16'     => array( 0, 65535 ),
		// main/ads.php
		'ads-click-c2'     => array( 0, 8760 ),   // cooldown, hours
		'ads-sense-c2'     => array( 1, 1000 ),   // insert every N tags
		// main/notify.php
		'notify-popup-c1'  => array( 0, 86400 ),  // popup delay, seconds
		'notify-popup-m1'  => array( 0, 200 ),    // popup radius, px
		'notify-popup-m2'  => array( 0, 5000 ),   // popup max width, px
		// main/page/2scuri.php — login-attempt limiter
		'scuri-login-max'  => array( 1, 50 ),     // failed attempts before lockout
		'scuri-login-mins' => array( 1, 1440 ),   // lockout length, minutes
		// main/page/11google.php
		'goo-cap13'        => array( 0, 1 ),      // reCAPTCHA v3 score threshold
		// main/search.php
		'main-search-c1'   => array( 1, 500 ),    // result limit
		// main/shortcode.php
		'shortcode-s41'    => array( 0, 86400 ),  // countdown, seconds
		'shortcode-s44'    => array( 0, 100 ),    // underline thickness, px
		'shortcode-s45'    => array( 0, 200 ),    // border radius, px
		// main/toc.php
		'main-si1'         => array( 1, 100 ),    // font size, px
		'main-r1'          => array( 0, 200 ),    // radius, px
		'main-r2'          => array( 0, 200 ),    // radius, px
		'main-her2'        => array( 0, 100 ),    // vertical position, %
		'main-her3'        => array( 0, 500 ),    // horizontal offset, px
		'tag2'             => array( 1, 1000 ),   // insert before Nth heading
		// main/page/1speed.php — Delay JavaScript
		'speed-delay-timeout' => array( 0, 60 ), // fall-back timer, seconds (0 = interaction only)
		// main/section/seo-faq.php — FAQ schema
		'faq-min'          => array( 1, 20 ),     // minimum questions
		'faq-maxlen'       => array( 80, 5000 ),  // maximum answer length, chars
	);
}

/**
 * Keys holding a CSS colour.
 *
 * @return string[]
 */
function horsetools_sanitize_color_keys() {
	return array(
		// main/admin.php
		'chat-ico-color', 'chat-nut-color',
		'chat-nav-c1', 'chat-nav-c3', 'chat-nav-c31', 'chat-nav-c4', 'chat-nav-c5', 'chat-nav-c6',
		'custom-bg11',
		'custom-main11', 'custom-main12', 'custom-main13', 'custom-main14',
		'custom-main15', 'custom-main16', 'custom-main17',
		'main-mode-c1', 'main-scroll11', 'main-scroll12',
		'media-cutop-c1', 'media-logo10-c1',
			'post-fancy-accent', // main/page/6post.php — lightbox accent colour
		// main/notify.php
		'notify-block-c1', 'notify-block-c2', 'notify-cookie-c1', 'notify-notis-c1',
		// main/search.php
		'main-search-c2', 'main-search-code2',
		// main/shortcode.php
		'shortcode-s42', 'shortcode-s43',
		// main/toc.php
		'main-b1', 'main-b2', 'main-b3',
		'main-c1', 'main-c2', 'main-c4', 'main-c5', 'main-c6', 'main-c7',
		'main-t1', 'main-t2',
	);
}

/**
 * Keys holding a single URL.
 *
 * @return string[]
 */
function horsetools_sanitize_url_keys() {
	return array(
		// main/admin.php
		'custom-logo1',      // login screen logo
		'custom-bg12',       // login screen background image
		'custom-logbar21',   // admin bar logo
		'media-cutop12',     // custom frame image
		'media-logo11',      // watermark image
		'chat-nav03',        // navigation bar centre button link
		// main/notify.php
		'notify-popup11',    // popup image
		'notify-popup14',    // popup link
		'notify-cookie-l1',  // cookie policy link
		// main/redirects.php
		'redi12',            // "site closed" redirect target
	);
}

/**
 * Dynamic URL keys (repeater rows).
 *
 * @return string[] Regular expressions.
 */
function horsetools_sanitize_url_key_patterns() {
	return array(
		'/^chat-nav3\d+$/',   // navigation bar item link
		'/^rechan2\d+$/',     // redirect destination
	);
}

/**
 * Keys holding a single e-mail address.
 *
 * @return string[]
 */
function horsetools_sanitize_email_keys() {
	return array(
		'mail-gsmtp12', // SMTP "from" address
	);
}

/**
 * Rich-text keys: HTML is expected but must be limited to post-safe markup.
 *
 * @return string[]
 */
function horsetools_sanitize_kses_keys() {
	return array(
		// main/admin.php
		'custom-wid12',      // dashboard welcome widget body
		'mail-new12',        // new-user e-mail body
		// main/notify.php
		'notify-block13',    // ad-blocker notice body
		'notify-cookie12',   // cookie notice body
		'notify-notis11',    // site notice body
		'notify-popup13',    // popup body
		// main/shortcode.php
		'shortcode-s12',     // "content locked" message
		'shortcode-s21',     // post signature body
	);
}

/**
 * Multiline plain-text keys: one entry per line (URL lists, slug lists).
 *
 * @return string[]
 */
function horsetools_sanitize_textarea_keys() {
	return array(
		'chat-nav-hi',    // page slugs where the nav bar is hidden
		'toc-page-hi',    // page slugs where the TOC is hidden
		'ads-click11',    // list of ad click destinations
		'url',            // main/gindex.php - list of URLs to submit
		'chat-quick',     // chat live-chat quick-reply lines (label|url)
		'chat-hours',     // chat opening-hours lines
		'speed-defer-exclude', // OPTIMIZE - script handles/URLs never deferred
		'speed-pre-hosts',     // OPTIMIZE - hosts to preconnect / dns-prefetch
		'speed-preload-urls',  // OPTIMIZE - asset URLs to <link rel=preload>
		'speed-delay-list',    // OPTIMIZE - Delay JS: scripts to delay (listed mode)
		'speed-delay-exclude', // OPTIMIZE - Delay JS: scripts never delayed (all mode)
		'speed-acss-exclude',  // OPTIMIZE - Async CSS: stylesheets kept render-blocking
	);
}

/* -------------------------------------------------------------------------
 * 3. The walker
 * ---------------------------------------------------------------------- */

/**
 * Sanitize a single value according to its key.
 *
 * @param string $key   Option key.
 * @param mixed  $value Raw value.
 * @return mixed Sanitized value.
 */
function horsetools_sanitize_field( $key, $value ) {
	if ( ! is_scalar( $value ) && null !== $value ) {
		// Non-scalar values (arrays/objects) should never reach scalar sanitization.
		return '';
	}

	// Chat & mobile nav icons accept either a Tabler icon <i> or sanitized SVG,
	// regardless of unfiltered_html capability.
	if ( preg_match( '/^chat-nut4\d+$/', $key ) || preg_match( '/^chat-nav1\d+$/', $key ) || 'chat-nav01' === $key ) {
		$trimmed = trim( (string) $value );
		if ( preg_match( '/^<i\s+class=["\'](ti\s+ti-[a-z0-9-]+)["\'](?:\s+aria-hidden=["\']true["\'])?\s*><\/i>$/i', $trimmed, $m ) ) {
			return '<i class="' . esc_attr( strtolower( $m[1] ) ) . '" aria-hidden="true"></i>';
		}
		return horsetools_sanitize_svg( $value );
	}

	// Intentionally raw - see horsetools_sanitize_raw_keys().
	if ( horsetools_sanitize_is_raw( $key ) ) {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			// In Multisite (or when DISALLOW_UNFILTERED_HTML is set), users without
			// unfiltered_html capability (e.g. Subsite Administrators) cannot store
			// executable JavaScript or unescaped HTML tags.
			$script_keys = array(
				'code2', 'code3', 'code4', 'code5',
				'custom-foo11',
				'ads-sense11', 'ads-sense-p1', 'ads-sense-p2', 'ads-sense-c3',
			);
			if ( in_array( $key, $script_keys, true ) ) {
				return wp_kses_post( (string) $value );
			}
			$css_keys = array( 'code1', 'code11', 'code12', 'speed-acss-critical' );
			if ( in_array( $key, $css_keys, true ) ) {
				return wp_strip_all_tags( (string) $value );
			}
		}
		return $value;
	}

	$numbers = horsetools_sanitize_number_keys();
	if ( isset( $numbers[ $key ] ) ) {
		return horsetools_sanitize_number( $value, $numbers[ $key ][0], $numbers[ $key ][1] );
	}

	if ( in_array( $key, horsetools_sanitize_color_keys(), true ) ) {
		return horsetools_sanitize_color( $value );
	}

	if ( in_array( $key, horsetools_sanitize_email_keys(), true ) ) {
		return sanitize_email( (string) $value );
	}

	if ( in_array( $key, horsetools_sanitize_url_keys(), true ) ) {
		return esc_url_raw( (string) $value );
	}
	foreach ( horsetools_sanitize_url_key_patterns() as $pattern ) {
		if ( preg_match( $pattern, $key ) ) {
			return esc_url_raw( (string) $value );
		}
	}

	if ( in_array( $key, horsetools_sanitize_kses_keys(), true ) ) {
		return wp_kses_post( (string) $value );
	}

	if ( in_array( $key, horsetools_sanitize_textarea_keys(), true ) ) {
		return sanitize_textarea_field( (string) $value );
	}

	// Default: lossless for plain strings, and safe for everything else.
	return sanitize_text_field( (string) $value );
}

/**
 * Multi-value array keys allowed per option group.
 *
 * Every other key across the option groups (except font-entry records in
 * horsetools_font_settings) is strictly scalar.
 *
 * @return array<string,string[]> Option name => allowed array key names.
 */
function horsetools_sanitize_array_keys_map() {
	return array(
		'horsetools_settings'        => array( 'chat-bh-days', 'main-img', 'post-dup-posttype' ),
		'horsetools_ads_settings'    => array( 'posttype' ),
		'horsetools_gindex_settings' => array( 'posttype' ),
		'horsetools_toc_settings'    => array( 'posttype' ),
		'horsetools_search_settings' => array( 'main-search-posttype' ),
	);
}

/**
 * Sanitize a whole settings array according to an explicit schema of allowed
 * multi-value array keys.
 *
 * Every valid key is preserved; non-scalar values on scalar keys and
 * non-array/nested-array values on multi-value array keys are dropped.
 *
 * @param mixed    $input              Value posted for the option.
 * @param string[] $allowed_array_keys Keys permitted to hold flat scalar lists.
 * @return array Sanitized settings array.
 */
function horsetools_sanitize_settings_array( $input, $allowed_array_keys = array() ) {
	if ( ! is_array( $input ) ) {
		return array();
	}
	$allowed_array_keys = is_array( $allowed_array_keys ) ? $allowed_array_keys : array();
	$clean              = array();
	foreach ( $input as $key => $value ) {
		if ( ! is_scalar( $key ) ) {
			continue;
		}
		$safe_key = sanitize_text_field( (string) $key );
		if ( in_array( $safe_key, $allowed_array_keys, true ) ) {
			if ( ! is_array( $value ) ) {
				continue;
			}
			$items = array();
			foreach ( $value as $sub_value ) {
				if ( ! is_scalar( $sub_value ) ) {
					continue;
				}
				$san_sub = (string) horsetools_sanitize_field( $safe_key, (string) $sub_value );
				if ( '' !== $san_sub ) {
					$items[] = $san_sub;
				}
			}
			$clean[ $safe_key ] = $items;
			continue;
		}
		if ( ! is_scalar( $value ) && null !== $value ) {
			continue;
		}
		$clean[ $safe_key ] = horsetools_sanitize_field( $safe_key, $value );
	}
	return $clean;
}

/* -------------------------------------------------------------------------
 * 3b. Partial saves
 *
 * All thirteen tabs of the main screen share one option, and a settings form
 * replaces that option wholesale. That is correct only while a single form
 * renders every field: the moment the settings are split across several
 * screens, saving one screen would erase the others.
 *
 * The fix is for a form to declare which keys it is responsible for. Saving
 * then means: take what is stored, drop the declared keys, apply what was
 * submitted. The declaration cannot be inferred at save time from what arrived
 * — an unticked checkbox sends nothing at all, and is indistinguishable from a
 * field the form never had — which is why the form states its scope up front,
 * built from the fields it actually rendered.
 * ---------------------------------------------------------------------- */

/** The hidden field a scoped form posts its key list in. */
if ( ! defined( 'HORSETOOLS_SCOPE_FIELD' ) ) {
	define( 'HORSETOOLS_SCOPE_FIELD', '__ht_scope' );
}

/**
 * Pull the declared scope out of submitted input, removing it from the input.
 *
 * @param array $input Submitted option array, modified in place.
 * @return string[] Declared keys, or array() when the form declared none.
 */
function horsetools_scope_take( &$input ) {
	if ( ! is_array( $input ) || ! array_key_exists( HORSETOOLS_SCOPE_FIELD, $input ) ) {
		return array();
	}
	$raw = $input[ HORSETOOLS_SCOPE_FIELD ];
	unset( $input[ HORSETOOLS_SCOPE_FIELD ] );
	if ( ! is_string( $raw ) ) {
		return array();
	}

	$keys = array();
	foreach ( explode( ',', $raw ) as $key ) {
		$key = trim( $key );
		// Same character set the scope builder accepts. A key that could not
		// have been produced by a real field is dropped rather than trusted.
		if ( '' !== $key && preg_match( '~^[A-Za-z0-9_\-]{1,64}$~', $key ) ) {
			$keys[] = $key;
		}
	}
	return array_values( array_unique( $keys ) );
}

/**
 * Merge a partial save into what is already stored.
 *
 * With no declared scope this returns the submitted array untouched, which is
 * the whole-option replace WordPress does by default — so a form that has not
 * been converted behaves exactly as before.
 *
 * @param array    $clean  Sanitised submitted values.
 * @param string   $option Option name being written.
 * @param string[] $scope  Keys this form is responsible for.
 * @return array
 */
function horsetools_scope_merge( $clean, $option, $scope ) {
	if ( ! $scope || ! is_array( $clean ) ) {
		return $clean;
	}
	$stored = get_option( $option );
	if ( ! is_array( $stored ) || ! $stored ) {
		return $clean;
	}
	foreach ( $scope as $key ) {
		if ( is_string( $key ) || is_int( $key ) ) {
			unset( $stored[ $key ] );
		}
	}
	// Submitted values win; everything outside this form's scope survives.
	return array_merge( $stored, $clean );
}

/**
 * Sanitize callback body for an option that supports partial saves.
 *
 * @param array  $input
 * @param string $option
 * @return array
 */
function horsetools_sanitize_scoped( $input, $option ) {
	$scope      = horsetools_scope_take( $input );
	$array_map  = horsetools_sanitize_array_keys_map();
	$array_keys = isset( $array_map[ $option ] ) ? $array_map[ $option ] : array();
	return horsetools_scope_merge( horsetools_sanitize_settings_array( $input, $array_keys ), $option, $scope );
}

/* -------------------------------------------------------------------------
 * 4. Per-group wrappers used as sanitize_callback
 * ---------------------------------------------------------------------- */

function horsetools_sanitize_main( $input )      { return horsetools_sanitize_scoped( $input, 'horsetools_settings' ); }
function horsetools_sanitize_ads( $input )       { return horsetools_sanitize_settings_array( $input, array( 'posttype' ) ); }

/**
 * The Clean scheduling option holds only cron-<target> => frequency slug. Each
 * value must be one of the known frequencies; anything else becomes 'off' so a
 * tampered form can never make a target run on an unexpected schedule.
 */
function horsetools_sanitize_clean( $input ) {
	if ( ! is_array( $input ) ) {
		return array();
	}
	$allowed = array( 'off', 'daily', 'weekly', 'monthly' );
	$clean   = array();
	foreach ( $input as $key => $value ) {
		if ( ! is_scalar( $key ) ) {
			continue;
		}
		$key = sanitize_key( (string) $key );
		if ( 0 !== strpos( $key, 'cron-' ) ) {
			continue;
		}
		$clean[ $key ] = in_array( $value, $allowed, true ) ? $value : 'off';
	}
	return $clean;
}
function horsetools_sanitize_code( $input )      { return horsetools_sanitize_settings_array( $input ); }
function horsetools_sanitize_debug( $input )     { return horsetools_sanitize_settings_array( $input ); }
function horsetools_sanitize_extend( $input )    { return horsetools_sanitize_settings_array( $input ); }
function horsetools_sanitize_font( $input ) {
	if ( ! is_array( $input ) ) {
		return array();
	}
	$clean = array();
	foreach ( $input as $key => $value ) {
		if ( ! is_scalar( $key ) ) {
			continue;
		}
		$safe_key = sanitize_text_field( (string) $key );
		if ( is_array( $value ) ) {
			if ( ! isset( $value['font_name'] ) || ! is_scalar( $value['font_name'] ) ) {
				continue;
			}
			$record = array();
			foreach ( $value as $sub_key => $sub_value ) {
				if ( ! is_scalar( $sub_key ) || ( ! is_scalar( $sub_value ) && null !== $sub_value ) ) {
					continue;
				}
				$safe_sub_key            = sanitize_text_field( (string) $sub_key );
				$record[ $safe_sub_key ] = horsetools_sanitize_field( $safe_sub_key, $sub_value );
			}
			$clean[ $safe_key ] = $record;
			continue;
		}
		if ( ! is_scalar( $value ) && null !== $value ) {
			continue;
		}
		$clean[ $safe_key ] = horsetools_sanitize_field( $safe_key, $value );
	}
	return $clean;
}
function horsetools_sanitize_fontset( $input ) {
	return horsetools_sanitize_settings_array( $input );
}
function horsetools_sanitize_gindex( $input )    { return horsetools_sanitize_settings_array( $input, array( 'posttype' ) ); }
function horsetools_sanitize_notify( $input ) {
	return horsetools_sanitize_settings_array( $input );
}
function horsetools_sanitize_redirects( $input ) { return horsetools_sanitize_settings_array( $input ); }
function horsetools_sanitize_search( $input )    { return horsetools_sanitize_settings_array( $input, array( 'main-search-posttype' ) ); }
function horsetools_sanitize_shortcode( $input ) { return horsetools_sanitize_settings_array( $input ); }
function horsetools_sanitize_toc( $input ) {
	$has_svg = ( is_array( $input ) && isset( $input['main-icosvg'] ) );
	$raw_svg = ( $has_svg && is_scalar( $input['main-icosvg'] ) ) ? (string) $input['main-icosvg'] : null;
	$clean   = horsetools_sanitize_settings_array( $input, array( 'posttype' ) );
	if ( $has_svg && is_array( $clean ) ) {
		if ( null === $raw_svg ) {
			$clean['main-icosvg'] = '';
		} else {
			$svg = trim( horsetools_svg_decode_bom( $raw_svg ) );
			if ( '' === $svg || false === stripos( $svg, '<svg' ) ) {
				$clean['main-icosvg'] = '';
			} else {
				$svg = horsetools_sanitize_svg( $svg );
				if ( function_exists( 'horsetools_toc_clean_svg' ) ) {
					$clean['main-icosvg'] = horsetools_toc_clean_svg( $svg );
				} else {
					$common  = array( 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'opacity' => true, 'transform' => true, 'class' => true, 'style' => true, 'fill-rule' => true, 'clip-rule' => true );
					$allowed = array(
						'svg'      => array_merge( $common, array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'focusable' => true ) ),
						'path'     => array_merge( $common, array( 'd' => true ) ),
						'g'        => $common,
						'circle'   => array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
						'ellipse'  => array_merge( $common, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) ),
						'rect'     => array_merge( $common, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
						'line'     => array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) ),
						'polyline' => array_merge( $common, array( 'points' => true ) ),
						'polygon'  => array_merge( $common, array( 'points' => true ) ),
						'title'    => array(),
					);
					$kses_svg             = wp_kses( $svg, $allowed );
					$clean['main-icosvg'] = ( false !== stripos( $kses_svg, '<svg' ) ) ? $kses_svg : '';
				}
			}
		}
	}
	return $clean;
}

/**
 * Map every plugin option group in horsetools_module_map() to its sanitize callback.
 *
 * @return array<string,string> Option name => callback function name.
 */
function horsetools_sanitize_callbacks() {
	return array(
		'horsetools_settings'           => 'horsetools_sanitize_main',
		'horsetools_clean_settings'     => 'horsetools_sanitize_clean',
		'horsetools_code_settings'      => 'horsetools_sanitize_code',
		'horsetools_extend_settings'    => 'horsetools_sanitize_extend',
		'horsetools_font_settings'      => 'horsetools_sanitize_font',
		'horsetools_fontset_settings'   => 'horsetools_sanitize_fontset',
		'horsetools_redirects_settings' => 'horsetools_sanitize_redirects',
		'horsetools_gindex_settings'    => 'horsetools_sanitize_gindex',
		'horsetools_toc_settings'       => 'horsetools_sanitize_toc',
		'horsetools_ads_settings'       => 'horsetools_sanitize_ads',
		'horsetools_notify_settings'    => 'horsetools_sanitize_notify',
		'horsetools_shortcode_settings' => 'horsetools_sanitize_shortcode',
		'horsetools_search_settings'    => 'horsetools_sanitize_search',
		'horsetools_debug_settings'     => 'horsetools_sanitize_debug',
	);
}


