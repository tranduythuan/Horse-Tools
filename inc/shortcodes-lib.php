<?php
/**
 * Horse Tools — shortcode library.
 *
 * A set of ready-made display shortcodes (alerts, accordions/FAQ, tabs,
 * click-to-copy, spoilers, progress bars, countdowns, buttons, obfuscated
 * email, raw output). Loaded with the Shortcode module. Assets (htsc.css/js)
 * are registered up front but only enqueued on pages that actually use one of
 * these shortcodes, so they cost nothing elsewhere.
 *
 * Attributes are escaped; inner content is passed through do_shortcode() so
 * nested shortcodes and author HTML work as they do anywhere in post content.
 *
 * @package Horse Tools
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Register the shared assets (enqueued on demand by the shortcodes). */
function horsetools_sc_register_assets() {
	wp_register_style( 'horsetools-sc', HORSETOOLS_URL . 'link/shortcode/htsc.css', array(), HORSETOOLS_VERSION );
	wp_register_script( 'horsetools-sc', HORSETOOLS_URL . 'link/shortcode/htsc.js', array(), HORSETOOLS_VERSION, true );
	// Vendored QRCode.js (MIT) — only loaded when [ht-qr] is on the page.
	wp_register_script( 'horsetools-qr', HORSETOOLS_URL . 'link/shortcode/qrcode.min.js', array(), '1.0.0', true );
	wp_localize_script(
		'horsetools-sc',
		'horsetoolsCdLabels',
		array(
			'd'    => __( 'days', 'horse-tools' ),
			'h'    => __( 'hrs', 'horse-tools' ),
			'm'    => __( 'min', 'horse-tools' ),
			's'    => __( 'sec', 'horse-tools' ),
			'done' => __( 'Time is up', 'horse-tools' ),
		)
	);
	if ( ! wp_style_is( 'horsetools-tabler', 'registered' ) ) {
		wp_register_style( 'horsetools-tabler', HORSETOOLS_URL . 'link/tabler/tabler-icons.css', array(), HORSETOOLS_VERSION );
	}
}
add_action( 'wp_enqueue_scripts', 'horsetools_sc_register_assets' );

/** Enqueue the library assets (call from a shortcode that needs them). */
function horsetools_sc_assets( $icons = false ) {
	wp_enqueue_style( 'horsetools-sc' );
	wp_enqueue_script( 'horsetools-sc' );
	if ( $icons ) {
		wp_enqueue_style( 'horsetools-tabler' );
	}
}

/** A safe Tabler icon slug, or ''. */
function horsetools_sc_icon_slug( $name ) {
	if ( ! is_scalar( $name ) ) {
		return '';
	}
	$name = preg_replace( '/^ti-/', '', strtolower( trim( (string) $name ) ) );
	return preg_replace( '/[^a-z0-9-]/', '', $name );
}

/* ---- Alert / callout --------------------------------------------------- */
function horsetools_sc_alert( $atts, $content = '' ) {
	$a        = shortcode_atts( array( 'type' => 'info', 'icon' => '' ), $atts, 'ht-alert' );
	$types    = array( 'info' => 'info-circle', 'success' => 'circle-check', 'warning' => 'alert-triangle', 'danger' => 'alert-octagon' );
	$raw_type = is_scalar( $a['type'] ) ? (string) $a['type'] : 'info';
	$type     = isset( $types[ $raw_type ] ) ? $raw_type : 'info';
	$raw_icon = is_scalar( $a['icon'] ) ? (string) $a['icon'] : '';
	$icon     = '' !== $raw_icon ? horsetools_sc_icon_slug( $raw_icon ) : $types[ $type ];
	horsetools_sc_assets( true );
	return '<div class="ht-alert ht-alert-' . esc_attr( $type ) . '">'
		. ( '' !== $icon ? '<i class="ti ti-' . esc_attr( $icon ) . '" aria-hidden="true"></i>' : '' )
		. '<div>' . do_shortcode( is_scalar( $content ) ? (string) $content : '' ) . '</div></div>';
}
add_shortcode( 'ht-alert', 'horsetools_sc_alert' );

/* ---- Accordion / FAQ --------------------------------------------------- */
function horsetools_sc_accordion( $atts, $content = '' ) {
	$a         = shortcode_atts( array( 'exclusive' => '1', 'faq' => '' ), $atts, 'ht-accordion' );
	$content   = is_scalar( $content ) ? (string) $content : '';
	static $n  = 0;
	$n++;
	$exclusive = is_scalar( $a['exclusive'] ) && in_array( strtolower( (string) $a['exclusive'] ), array( '1', 'yes', 'true' ), true );
	$prev_acc  = isset( $GLOBALS['horsetools_acc_name'] ) ? $GLOBALS['horsetools_acc_name'] : '';
	$GLOBALS['horsetools_acc_name'] = $exclusive ? 'ht-acc-' . $n : '';
	horsetools_sc_assets();
	$out = '<div class="ht-accordion">' . do_shortcode( $content ) . '</div>';
	$GLOBALS['horsetools_acc_name'] = $prev_acc;

	// Optional FAQ schema built from the raw item list.
	if ( is_scalar( $a['faq'] ) && in_array( strtolower( (string) $a['faq'] ), array( '1', 'yes', 'true' ), true )
		&& preg_match_all( '/\[ht-item\b((?:[^\]"\']++|"[^"]*"|\'[^\']*\')*)\](.*?)\[\/ht-item\]/is', $content, $m, PREG_SET_ORDER ) ) {
		$faqs = array();
		foreach ( $m as $item ) {
			if ( ! preg_match( '/(?:^|\s)title\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/is', $item[1], $tm ) ) {
				continue;
			}
			$raw_q = '' !== $tm[1] ? $tm[1] : ( isset( $tm[2] ) ? $tm[2] : '' );
			$q     = trim( wp_strip_all_tags( html_entity_decode( $raw_q, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			$ans   = isset( $item[2] ) ? trim( wp_strip_all_tags( do_shortcode( $item[2] ) ) ) : '';
			if ( '' === $q || '' === $ans ) {
				continue;
			}
			$faqs[] = array(
				'@type'          => 'Question',
				'name'           => $q,
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $ans ),
			);
		}
		if ( $faqs ) {
			$schema = array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqs );
			$json   = wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
			if ( is_string( $json ) && '' !== $json ) {
				$out .= '<script type="application/ld+json">' . $json . '</script>';
			}
		}
	}
	return $out;
}
add_shortcode( 'ht-accordion', 'horsetools_sc_accordion' );

function horsetools_sc_item( $atts, $content = '' ) {
	$a     = shortcode_atts( array( 'title' => '', 'open' => '' ), $atts, 'ht-item' );
	$name  = isset( $GLOBALS['horsetools_acc_name'] ) ? $GLOBALS['horsetools_acc_name'] : '';
	$open  = ( is_scalar( $a['open'] ) && in_array( strtolower( (string) $a['open'] ), array( '1', 'yes', 'true', 'open' ), true ) ) ? ' open' : '';
	$title = is_scalar( $a['title'] ) ? (string) $a['title'] : '';
	return '<details class="ht-acc-item"' . ( '' !== $name ? ' name="' . esc_attr( $name ) . '"' : '' ) . $open . '>'
		. '<summary>' . esc_html( $title ) . '</summary>'
		. '<div class="ht-acc-body">' . do_shortcode( is_scalar( $content ) ? (string) $content : '' ) . '</div></details>';
}
add_shortcode( 'ht-item', 'horsetools_sc_item' );

/* ---- Single toggle ----------------------------------------------------- */
function horsetools_sc_toggle( $atts, $content = '' ) {
	$a     = shortcode_atts( array( 'title' => '', 'open' => '' ), $atts, 'ht-toggle' );
	$open  = ( is_scalar( $a['open'] ) && in_array( strtolower( (string) $a['open'] ), array( '1', 'yes', 'true', 'open' ), true ) ) ? ' open' : '';
	$title = is_scalar( $a['title'] ) ? (string) $a['title'] : '';
	horsetools_sc_assets();
	return '<details class="ht-toggle"' . $open . '><summary>' . esc_html( $title ) . '</summary>'
		. '<div class="ht-acc-body">' . do_shortcode( is_scalar( $content ) ? (string) $content : '' ) . '</div></details>';
}
add_shortcode( 'ht-toggle', 'horsetools_sc_toggle' );

/* ---- Tabs -------------------------------------------------------------- */
function horsetools_sc_tabs( $atts, $content = '' ) {
	$had_tabs  = array_key_exists( 'horsetools_tabs', $GLOBALS );
	$prev_tabs = $had_tabs ? $GLOBALS['horsetools_tabs'] : null;
	$GLOBALS['horsetools_tabs'] = array();
	do_shortcode( is_scalar( $content ) ? (string) $content : '' ); // [ht-tab] fills the buffer
	$tabs = $GLOBALS['horsetools_tabs'];
	if ( $had_tabs ) {
		$GLOBALS['horsetools_tabs'] = $prev_tabs;
	} else {
		unset( $GLOBALS['horsetools_tabs'] );
	}
	if ( empty( $tabs ) ) {
		return '';
	}
	static $n = 0;
	$n++;
	horsetools_sc_assets();
	$nav = '';
	$panels = '';
	foreach ( $tabs as $i => $t ) {
		$active = 0 === $i ? ' active' : '';
		$nav   .= '<button type="button" class="ht-tab-btn' . $active . '" data-tab="' . $n . '-' . $i . '">' . esc_html( $t['title'] ) . '</button>';
		$panels .= '<div class="ht-tab-panel' . $active . '" id="ht-tab-' . $n . '-' . $i . '">' . $t['content'] . '</div>';
	}
	return '<div class="ht-tabs"><div class="ht-tab-nav">' . $nav . '</div><div class="ht-tab-panels">' . $panels . '</div></div>';
}
add_shortcode( 'ht-tabs', 'horsetools_sc_tabs' );

function horsetools_sc_tab( $atts, $content = '' ) {
	$a = shortcode_atts( array( 'title' => '' ), $atts, 'ht-tab' );
	if ( isset( $GLOBALS['horsetools_tabs'] ) && is_array( $GLOBALS['horsetools_tabs'] ) ) {
		$GLOBALS['horsetools_tabs'][] = array(
			'title'   => is_scalar( $a['title'] ) ? (string) $a['title'] : '',
			'content' => do_shortcode( is_scalar( $content ) ? (string) $content : '' ),
		);
	}
	return '';
}
add_shortcode( 'ht-tab', 'horsetools_sc_tab' );

/* ---- Click-to-copy ----------------------------------------------------- */
function horsetools_sc_copy( $atts, $content = '' ) {
	$text = trim( wp_strip_all_tags( is_scalar( $content ) ? (string) $content : '' ) );
	if ( '' === $text ) {
		return '';
	}
	horsetools_sc_assets( true );
	return '<span class="ht-copy" data-copy="' . esc_attr( $text ) . '"><code>' . esc_html( $text ) . '</code>'
		. '<button type="button" class="ht-copy-btn" aria-label="' . esc_attr__( 'Copy', 'horse-tools' ) . '"><i class="ti ti-copy" aria-hidden="true"></i></button></span>';
}
add_shortcode( 'ht-copy', 'horsetools_sc_copy' );

/* ---- Reveal / spoiler -------------------------------------------------- */
function horsetools_sc_reveal( $atts, $content = '' ) {
	$a     = shortcode_atts( array( 'title' => __( 'Reveal', 'horse-tools' ) ), $atts, 'ht-reveal' );
	$title = is_scalar( $a['title'] ) ? (string) $a['title'] : __( 'Reveal', 'horse-tools' );
	horsetools_sc_assets();
	return '<details class="ht-reveal"><summary>' . esc_html( $title ) . '</summary>'
		. '<div class="ht-reveal-body">' . do_shortcode( is_scalar( $content ) ? (string) $content : '' ) . '</div></details>';
}
add_shortcode( 'ht-reveal', 'horsetools_sc_reveal' );

/* ---- Progress bar ------------------------------------------------------ */
function horsetools_sc_progress( $atts ) {
	$a     = shortcode_atts( array( 'value' => '0', 'label' => '', 'color' => '' ), $atts, 'ht-progress' );
	$value = is_scalar( $a['value'] ) ? max( 0, min( 100, (int) $a['value'] ) ) : 0;
	$color = ( is_scalar( $a['color'] ) && '' !== (string) $a['color'] ) ? horsetools_css_color( $a['color'] ) : '';
	$label = is_scalar( $a['label'] ) ? (string) $a['label'] : '';
	horsetools_sc_assets();
	$style = 'width:' . $value . '%;' . ( '' !== $color ? 'background:' . $color . ';' : '' );
	$head  = '<div class="ht-progress-label"><span>' . esc_html( $label ) . '</span><span>' . $value . '%</span></div>';
	return '<div class="ht-progress">' . $head
		. '<div class="ht-progress-track"><div class="ht-progress-fill" style="' . esc_attr( $style ) . '"></div></div></div>';
}
add_shortcode( 'ht-progress', 'horsetools_sc_progress' );

/* ---- Countdown --------------------------------------------------------- */
function horsetools_sc_countdown( $atts ) {
	$a    = shortcode_atts( array( 'date' => '', 'done' => '' ), $atts, 'ht-countdown' );
	$date = is_scalar( $a['date'] ) ? (string) $a['date'] : '';
	$done = is_scalar( $a['done'] ) ? (string) $a['done'] : '';
	$ts   = 0;
	if ( '' !== $date ) {
		try {
			$dt = new DateTime( $date, wp_timezone() );
			$ts = $dt->getTimestamp() * 1000;
		} catch ( Exception $e ) {
			$ts = 0;
		}
	}
	if ( ! $ts ) {
		return '';
	}
	horsetools_sc_assets();
	return '<span class="ht-countdown" data-ts="' . esc_attr( $ts ) . '"'
		. ( '' !== $done ? ' data-done="' . esc_attr( $done ) . '"' : '' ) . '></span>';
}
add_shortcode( 'ht-countdown', 'horsetools_sc_countdown' );

/* ---- Button ------------------------------------------------------------ */
function horsetools_sc_button( $atts, $content = '' ) {
	$a = shortcode_atts(
		array( 'url' => '#', 'icon' => '', 'color' => '', 'target' => '', 'size' => '', 'style' => '', 'rel' => '' ),
		$atts,
		'ht-button'
	);
	$raw_url    = is_scalar( $a['url'] ) ? (string) $a['url'] : '#';
	$raw_icon   = is_scalar( $a['icon'] ) ? (string) $a['icon'] : '';
	$raw_color  = is_scalar( $a['color'] ) ? (string) $a['color'] : '';
	$raw_target = is_scalar( $a['target'] ) ? (string) $a['target'] : '';
	$raw_size   = is_scalar( $a['size'] ) ? (string) $a['size'] : '';
	$raw_style  = is_scalar( $a['style'] ) ? (string) $a['style'] : '';
	$raw_rel    = is_scalar( $a['rel'] ) ? (string) $a['rel'] : '';
	horsetools_sc_assets( '' !== $raw_icon );
	$class = 'ht-btn';
	if ( 'big' === $raw_size ) {
		$class .= ' big';
	}
	if ( 'ghost' === $raw_style || 'outline' === $raw_style ) {
		$class .= ' ghost';
	}
	$color   = '' !== $raw_color ? horsetools_css_color( $raw_color ) : '';
	$css     = '' !== $color ? ( ( 'ghost' === $raw_style || 'outline' === $raw_style ) ? 'color:' . $color . ';' : 'background:' . $color . ';' ) : '';
	$icon    = '' !== $raw_icon ? '<i class="ti ti-' . esc_attr( horsetools_sc_icon_slug( $raw_icon ) ) . '" aria-hidden="true"></i> ' : '';
	$blank   = '_blank' === $raw_target ? ' target="_blank"' : '';
	$rel     = ( '_blank' === $raw_target ) ? ' rel="' . esc_attr( '' !== $raw_rel ? $raw_rel : 'noopener' ) . '"' : ( '' !== $raw_rel ? ' rel="' . esc_attr( $raw_rel ) . '"' : '' );
	$label   = do_shortcode( is_scalar( $content ) ? (string) $content : '' );
	if ( '' === trim( wp_strip_all_tags( $label ) ) ) {
		$label = esc_html__( 'Click here', 'horse-tools' );
	}
	return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $raw_url ) . '"'
		. ( '' !== $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . $blank . $rel . '>' . $icon . $label . '</a>';
}
add_shortcode( 'ht-button', 'horsetools_sc_button' );

/* ---- Obfuscated email -------------------------------------------------- */
function horsetools_sc_email( $atts, $content = '' ) {
	$a     = shortcode_atts( array( 'text' => '', 'subject' => '' ), $atts, 'ht-email' );
	$email = trim( wp_strip_all_tags( is_scalar( $content ) ? (string) $content : '' ) );
	if ( ! is_email( $email ) ) {
		return '';
	}
	horsetools_sc_assets();
	list( $user, $domain ) = explode( '@', $email );
	$text    = is_scalar( $a['text'] ) ? (string) $a['text'] : '';
	$subject = is_scalar( $a['subject'] ) ? (string) $a['subject'] : '';
	return '<a class="ht-email" href="#" data-u="' . esc_attr( $user ) . '" data-d="' . esc_attr( $domain ) . '"'
		. ( '' !== $subject ? ' data-s="' . esc_attr( $subject ) . '"' : '' ) . '>'
		. ( '' !== $text ? esc_html( $text ) : '' ) . '</a>';
}
add_shortcode( 'ht-email', 'horsetools_sc_email' );

/* ---- Raw (undo wpautop) ------------------------------------------------ */
function horsetools_sc_raw( $atts, $content = '' ) {
	// wpautop runs before shortcodes on the_content, so $content already has
	// <p>/<br> injected. Reverse the common damage.
	$content = is_scalar( $content ) ? (string) $content : '';
	$content = preg_replace( '#^\s*<p>#', '', $content );
	$content = preg_replace( '#</p>\s*$#', '', $content );
	$content = preg_replace( '#</p>\s*<p>#', "\n\n", $content );
	$content = preg_replace( '#<br\s*/?>#', "\n", $content );
	return do_shortcode( $content );
}
add_shortcode( 'ht-raw', 'horsetools_sc_raw' );

/* ---- Data: count ------------------------------------------------------- */
function horsetools_sc_count( $atts ) {
	$a    = shortcode_atts( array( 'type' => 'posts', 'post_type' => 'post' ), $atts, 'ht-count' );
	$type = is_scalar( $a['type'] ) ? (string) $a['type'] : 'posts';
	switch ( $type ) {
		case 'users':
			$c = count_users();
			$n = isset( $c['total_users'] ) ? (int) $c['total_users'] : 0;
			break;
		case 'comments':
			$cc = wp_count_comments();
			$n  = ( is_object( $cc ) && isset( $cc->approved ) ) ? (int) $cc->approved : 0;
			break;
		case 'pages':
			$p = wp_count_posts( 'page' );
			$n = ( is_object( $p ) && isset( $p->publish ) ) ? (int) $p->publish : 0;
			break;
		case 'terms':
			$terms = wp_count_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) );
			$n     = ( ! is_wp_error( $terms ) && is_numeric( $terms ) ) ? (int) $terms : 0;
			break;
		case 'posts':
		default:
			$pt = is_scalar( $a['post_type'] ) ? sanitize_key( (string) $a['post_type'] ) : 'post';
			$p  = wp_count_posts( $pt ? $pt : 'post' );
			$n  = ( is_object( $p ) && isset( $p->publish ) ) ? (int) $p->publish : 0;
			break;
	}
	return esc_html( number_format_i18n( $n ) );
}
add_shortcode( 'ht-count', 'horsetools_sc_count' );

/* ---- Data: reading time ------------------------------------------------ */
function horsetools_sc_readingtime( $atts ) {
	$a       = shortcode_atts( array( 'id' => '', 'wpm' => '200' ), $atts, 'ht-readingtime' );
	$id      = ( is_scalar( $a['id'] ) && '' !== (string) $a['id'] ) ? (int) $a['id'] : (int) get_the_ID();
	$content = $id ? (string) get_post_field( 'post_content', $id ) : '';
	$text    = trim( wp_strip_all_tags( strip_shortcodes( $content ) ) );
	$parts   = '' === $text ? array() : preg_split( '/\s+/u', $text );
	$words   = is_array( $parts ) ? count( $parts ) : 0;
	$wpm     = is_scalar( $a['wpm'] ) ? max( 50, (int) $a['wpm'] ) : 200;
	return (string) max( 1, (int) ceil( $words / $wpm ) );
}
add_shortcode( 'ht-readingtime', 'horsetools_sc_readingtime' );

/* ---- Data: a post field or meta ---------------------------------------- */
function horsetools_sc_field( $atts ) {
	$a       = shortcode_atts( array( 'key' => '', 'id' => '', 'default' => '' ), $atts, 'ht-field' );
	$default = is_scalar( $a['default'] ) ? (string) $a['default'] : '';
	$raw_id  = is_scalar( $a['id'] ) ? (string) $a['id'] : '';
	$id      = '' !== $raw_id ? (int) $raw_id : (int) get_the_ID();
	$key     = is_scalar( $a['key'] ) ? trim( (string) $a['key'] ) : '';
	if ( ! $id || '' === $key ) {
		return esc_html( $default );
	}
	// Never expose private (underscore-prefixed) meta.
	if ( '_' === $key[0] ) {
		return esc_html( $default );
	}
	$post = get_post( $id );
	if ( ! $post ) {
		return esc_html( $default );
	}
	if ( '' !== $raw_id ) {
		$can_read = ( 'publish' === $post->post_status || current_user_can( 'read_post', $id ) )
			&& ( ! post_password_required( $post ) || current_user_can( 'edit_post', $id ) );
		if ( ! $can_read ) {
			return esc_html( $default );
		}
	} elseif ( post_password_required( $post ) && ! current_user_can( 'edit_post', $id ) ) {
		return esc_html( $default );
	}
	$builtin = array(
		'title'   => get_the_title( $id ),
		'date'    => get_the_date( '', $id ),
		'author'  => get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', $id ) ),
		'excerpt' => get_the_excerpt( $id ),
		'url'     => get_permalink( $id ),
	);
	if ( isset( $builtin[ $key ] ) ) {
		$val = $builtin[ $key ];
	} else {
		$val = get_post_meta( $id, $key, true );
	}
	if ( is_array( $val ) ) {
		$flat = array();
		array_walk_recursive(
			$val,
			function ( $item ) use ( &$flat ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$flat[] = (string) $item;
				}
			}
		);
		$val = implode( ', ', $flat );
	} elseif ( ! is_scalar( $val ) ) {
		$val = '';
	} else {
		$val = (string) $val;
	}
	return '' !== $val ? esc_html( $val ) : esc_html( $default );
}
add_shortcode( 'ht-field', 'horsetools_sc_field' );

/* ---- Data: embed another post/page ------------------------------------- */
function horsetools_sc_post( $atts ) {
	$a  = shortcode_atts( array( 'id' => '', 'slug' => '', 'field' => 'content' ), $atts, 'ht-post' );
	$id = 0;
	if ( is_scalar( $a['id'] ) && '' !== (string) $a['id'] ) {
		$id = (int) $a['id'];
	} elseif ( is_scalar( $a['slug'] ) && '' !== (string) $a['slug'] ) {
		$p = get_page_by_path( sanitize_title( (string) $a['slug'] ), OBJECT, array( 'post', 'page' ) );
		if ( $p ) {
			$id = (int) $p->ID;
		}
	}
	if ( ! $id ) {
		return '';
	}
	static $stack = array();
	if ( in_array( $id, $stack, true ) ) {
		return ''; // a post embedding itself — stop the loop
	}
	$post = get_post( $id );
	if ( ! $post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
		return '';
	}
	$field = is_scalar( $a['field'] ) ? (string) $a['field'] : 'content';
	switch ( $field ) {
		case 'title':
			return esc_html( get_the_title( $id ) );
		case 'excerpt':
			return esc_html( get_the_excerpt( $id ) );
		case 'link':
			return esc_url( get_permalink( $id ) );
		case 'content':
		default:
			$stack[] = $id;
			$out     = apply_filters( 'the_content', $post->post_content );
			array_pop( $stack );
			return $out;
	}
}
add_shortcode( 'ht-post', 'horsetools_sc_post' );

/* ---- Data: query loop -------------------------------------------------- */
function horsetools_sc_loop( $atts ) {
	$a = shortcode_atts(
		array( 'type' => 'post', 'count' => '5', 'cat' => '', 'tag' => '', 'orderby' => 'date', 'order' => 'DESC', 'template' => 'list', 'thumb' => '' ),
		$atts,
		'ht-loop'
	);
	$raw_type     = is_scalar( $a['type'] ) ? sanitize_key( (string) $a['type'] ) : 'post';
	$raw_count    = is_scalar( $a['count'] ) ? (int) $a['count'] : 5;
	$raw_orderby  = is_scalar( $a['orderby'] ) ? (string) $a['orderby'] : 'date';
	$raw_order    = is_scalar( $a['order'] ) ? (string) $a['order'] : 'DESC';
	$raw_cat      = is_scalar( $a['cat'] ) ? (string) $a['cat'] : '';
	$raw_tag      = is_scalar( $a['tag'] ) ? (string) $a['tag'] : '';
	$raw_template = is_scalar( $a['template'] ) ? (string) $a['template'] : 'list';
	$raw_thumb    = is_scalar( $a['thumb'] ) ? (string) $a['thumb'] : '';
	$args = array(
		'post_type'           => $raw_type ? $raw_type : 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => max( 1, min( 50, $raw_count ) ),
		'orderby'             => in_array( $raw_orderby, array( 'date', 'title', 'rand', 'comment_count', 'modified', 'menu_order' ), true ) ? $raw_orderby : 'date',
		'order'               => 'ASC' === strtoupper( $raw_order ) ? 'ASC' : 'DESC',
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);
	if ( '' !== $raw_cat ) {
		$args['category_name'] = sanitize_text_field( $raw_cat );
	}
	if ( '' !== $raw_tag ) {
		$args['tag'] = sanitize_text_field( $raw_tag );
	}
	$q = new WP_Query( $args );
	if ( ! $q->have_posts() ) {
		wp_reset_postdata();
		return '';
	}
	horsetools_sc_assets();
	$cards = ( 'cards' === $raw_template );
	$thumb = $cards || in_array( strtolower( $raw_thumb ), array( '1', 'yes', 'true' ), true );
	$out   = '<' . ( $cards ? 'div' : 'ul' ) . ' class="ht-loop ' . ( $cards ? 'ht-loop-cards' : 'ht-loop-list' ) . '">';
	while ( $q->have_posts() ) {
		$q->the_post();
		$link = esc_url( get_permalink() );
		$out .= $cards ? '<div class="ht-loop-item">' : '<li class="ht-loop-item">';
		if ( $thumb && has_post_thumbnail() ) {
			$out .= '<a href="' . $link . '" class="ht-loop-thumb">' . get_the_post_thumbnail( get_the_ID(), 'medium' ) . '</a>';
		}
		$out .= '<a href="' . $link . '" class="ht-loop-title">' . esc_html( get_the_title() ) . '</a>';
		if ( $cards ) {
			$out .= '<div class="ht-loop-ex">' . esc_html( wp_trim_words( get_the_excerpt(), 20 ) ) . '</div>';
		}
		$out .= $cards ? '</div>' : '</li>';
	}
	$out .= $cards ? '</div>' : '</ul>';
	wp_reset_postdata();
	return $out;
}
add_shortcode( 'ht-loop', 'horsetools_sc_loop' );

/* ---- Media: QR code (rendered locally, no external service) ------------ */
function horsetools_sc_qr( $atts ) {
	$a    = shortcode_atts( array( 'data' => '', 'size' => '160' ), $atts, 'ht-qr' );
	$data = ( is_scalar( $a['data'] ) && '' !== (string) $a['data'] ) ? (string) $a['data'] : ( is_singular() ? get_permalink() : home_url( '/' ) );
	$size = is_scalar( $a['size'] ) ? max( 80, min( 400, (int) $a['size'] ) ) : 160;
	wp_enqueue_style( 'horsetools-sc' );
	wp_enqueue_script( 'horsetools-qr' );
	wp_enqueue_script( 'horsetools-sc' );
	return '<div class="ht-qr" data-text="' . esc_attr( $data ) . '" data-size="' . esc_attr( $size ) . '" style="width:' . $size . 'px;height:' . $size . 'px"></div>';
}
add_shortcode( 'ht-qr', 'horsetools_sc_qr' );

/* ---- Media: privacy-friendly video facade ------------------------------ */
function horsetools_sc_video( $atts ) {
	$a   = shortcode_atts( array( 'id' => '', 'type' => 'youtube', 'title' => '', 'poster' => '' ), $atts, 'ht-video' );
	$vid = is_scalar( $a['id'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $a['id'] ) : '';
	if ( '' === $vid ) {
		return '';
	}
	$raw_type   = is_scalar( $a['type'] ) ? (string) $a['type'] : 'youtube';
	$type       = in_array( $raw_type, array( 'youtube', 'vimeo' ), true ) ? $raw_type : 'youtube';
	$raw_poster = is_scalar( $a['poster'] ) ? (string) $a['poster'] : '';
	$raw_title  = is_scalar( $a['title'] ) ? (string) $a['title'] : '';
	horsetools_sc_assets( true );
	$style = '' !== $raw_poster ? ' style="background-image:url(' . esc_url( $raw_poster ) . ')"' : '';
	$label = '' !== $raw_title ? $raw_title : __( 'Play video', 'horse-tools' );
	return '<div class="ht-video" data-type="' . esc_attr( $type ) . '" data-id="' . esc_attr( $vid ) . '"' . $style . '>'
		. '<button type="button" class="ht-video-play" aria-label="' . esc_attr( $label ) . '"><i class="ti ti-player-play-filled" aria-hidden="true"></i></button>'
		. ( '' !== $raw_title ? '<span class="ht-video-title">' . esc_html( $raw_title ) . '</span>' : '' )
		. '</div>';
}
add_shortcode( 'ht-video', 'horsetools_sc_video' );
