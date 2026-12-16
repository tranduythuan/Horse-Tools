<?php
/**
 * Horse Tools — mobile "Services" slide-up panel.
 *
 * A conversion-focused panel that opens from a bottom-bar item (target
 * #ht-services). One list of service items (icon or image, title, subtitle,
 * link, badge) is rendered through any of several mobile layouts chosen in the
 * admin, in a colour theme the site owner picks. Everything is local — no
 * external requests.
 *
 * Stored in the option horsetools_services:
 *   on, title, layout, color, items[] { icon, img, title, sub, link, badge, badge_color }
 *
 * @package Horse Tools
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Colour themes: name => accent used for header, CTA, tiles, default badge. */
function horsetools_services_themes() {
	return array(
		'gold'    => '#e0a800',
		'blue'    => '#2f6fed',
		'green'   => '#1d9e75',
		'red'     => '#e24b4a',
		'purple'  => '#7f77dd',
		'dark'    => '#2b2b2b',
		'neutral' => '#555555',
	);
}

/** Preset badge colours. */
function horsetools_services_badges() {
	return array(
		'red'   => array( '#fceceb', '#a32d2d' ),
		'amber' => array( '#faeeda', '#854f0b' ),
		'green' => array( '#eaf3de', '#3b6d11' ),
		'blue'  => array( '#e6f1fb', '#185fa5' ),
		'gold'  => array( '#fff3d6', '#8a5a00' ),
		'dark'  => array( '#2b2b2b', '#ffffff' ),
	);
}

/** Layout slugs that have a distinct renderer (more added over time). */
function horsetools_services_layouts() {
	return array( 'bento', 'grid', 'list', 'tiles', 'chips', 'story', 'coupon', 'stacked', 'banner', 'pricecards', 'reviews', 'video', 'masonry' );
}

/** Presentation modes (how the panel appears). auto = sheet on phones, modal on desktop. */
function horsetools_services_modes() {
	return array( 'auto', 'sheet', 'modal', 'drawer-right', 'drawer-left', 'corner', 'fullscreen' );
}

/** The stored config, normalised. */
function horsetools_services_get() {
	$s = get_option( 'horsetools_services', array() );
	$s = is_array( $s ) ? $s : array();
	$themes        = horsetools_services_themes();
	$raw_title     = ( isset( $s['title'] ) && is_scalar( $s['title'] ) ) ? (string) $s['title'] : '';
	$raw_layout    = ( isset( $s['layout'] ) && is_scalar( $s['layout'] ) ) ? (string) $s['layout'] : '';
	$raw_color     = ( isset( $s['color'] ) && is_scalar( $s['color'] ) ) ? (string) $s['color'] : '';
	$raw_display   = ( isset( $s['display'] ) && is_scalar( $s['display'] ) ) ? (string) $s['display'] : '';
	$raw_l_text    = ( isset( $s['launcher_text'] ) && is_scalar( $s['launcher_text'] ) ) ? (string) $s['launcher_text'] : '';
	$raw_l_icon    = ( isset( $s['launcher_icon'] ) && is_scalar( $s['launcher_icon'] ) ) ? (string) $s['launcher_icon'] : '';
	$items         = array();
	if ( isset( $s['items'] ) && is_array( $s['items'] ) ) {
		foreach ( $s['items'] as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$items[] = array(
				'icon'        => ( isset( $it['icon'] ) && is_scalar( $it['icon'] ) ) ? (string) $it['icon'] : '',
				'img'         => ( isset( $it['img'] ) && is_scalar( $it['img'] ) ) ? (string) $it['img'] : '',
				'title'       => ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '',
				'sub'         => ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? (string) $it['sub'] : '',
				'link'        => ( isset( $it['link'] ) && is_scalar( $it['link'] ) ) ? (string) $it['link'] : '',
				'badge'       => ( isset( $it['badge'] ) && is_scalar( $it['badge'] ) ) ? (string) $it['badge'] : '',
				'badge_color' => ( isset( $it['badge_color'] ) && is_scalar( $it['badge_color'] ) ) ? (string) $it['badge_color'] : 'red',
			);
		}
	}
	return array(
		'on'            => ! empty( $s['on'] ),
		'title'         => '' !== $raw_title ? $raw_title : __( 'Services', 'horse-tools' ),
		'layout'        => in_array( $raw_layout, horsetools_services_layouts(), true ) ? $raw_layout : 'bento',
		'color'         => isset( $themes[ $raw_color ] ) ? $raw_color : 'gold',
		'display'       => in_array( $raw_display, horsetools_services_modes(), true ) ? $raw_display : 'auto',
		'launcher'      => ! empty( $s['launcher'] ),
		'launcher_text' => $raw_l_text,
		'launcher_icon' => '' !== $raw_l_icon ? preg_replace( '/[^a-z0-9-]/', '', strtolower( $raw_l_icon ) ) : 'apps',
		'items'         => $items,
	);
}

/**
 * Floating desktop launcher button that opens the panel. Hidden on phones by
 * CSS (there the bottom bar is the trigger).
 *
 * @return string
 */
function horsetools_services_launcher() {
	$cfg = horsetools_services_get();
	if ( ! $cfg['on'] || empty( $cfg['items'] ) || ! $cfg['launcher'] ) {
		return '';
	}
	$accent = horsetools_services_themes()[ $cfg['color'] ];
	$text   = trim( (string) $cfg['launcher_text'] );
	return '<button type="button" class="ht-svc-launch" style="background:' . esc_attr( $accent ) . '" aria-label="' . esc_attr( '' !== $text ? $text : $cfg['title'] ) . '">'
		. '<i class="ti ti-' . esc_attr( $cfg['launcher_icon'] ) . '" aria-hidden="true"></i>'
		. ( '' !== $text ? '<span>' . esc_html( $text ) . '</span>' : '' ) . '</button>';
}

/** Output the panel (and launcher) in the footer, once, when enabled. */
function horsetools_services_footer() {
	$cfg = horsetools_services_get();
	if ( ! $cfg['on'] || empty( $cfg['items'] ) ) {
		return;
	}
	echo horsetools_services_render();   // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	echo horsetools_services_launcher(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
}
add_action( 'wp_footer', 'horsetools_services_footer', 60 );

/** Icon markup for one item: an image, or a Tabler glyph on a tinted tile. */
function horsetools_services_icon( $item, $accent ) {
	if ( ! is_array( $item ) ) {
		$item = array();
	}
	$img = ( isset( $item['img'] ) && is_scalar( $item['img'] ) ) ? trim( (string) $item['img'] ) : '';
	if ( '' !== $img ) {
		return '<span class="ht-svc-ic ht-svc-img" style="background-image:url(' . esc_url( $img ) . ')"></span>';
	}
	$icon = ( isset( $item['icon'] ) && is_scalar( $item['icon'] ) ) ? preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $item['icon'] ) ) : '';
	if ( '' === $icon ) {
		$icon = 'point';
	}
	return '<span class="ht-svc-ic" style="background:' . esc_attr( $accent ) . '1f"><i class="ti ti-' . esc_attr( $icon ) . '" style="color:' . esc_attr( $accent ) . '" aria-hidden="true"></i></span>';
}

/** Badge markup, or ''. */
function horsetools_services_badge( $item ) {
	if ( ! is_array( $item ) ) {
		return '';
	}
	$text = ( isset( $item['badge'] ) && is_scalar( $item['badge'] ) ) ? trim( (string) $item['badge'] ) : '';
	if ( '' === $text ) {
		return '';
	}
	$presets = horsetools_services_badges();
	$key     = ( isset( $item['badge_color'] ) && is_scalar( $item['badge_color'] ) ) ? (string) $item['badge_color'] : 'red';
	if ( isset( $presets[ $key ] ) ) {
		$bg = $presets[ $key ][0];
		$fg = $presets[ $key ][1];
	} elseif ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $key ) ) {
		$bg = $key;
		$fg = '#ffffff';
	} else {
		$bg = $presets['red'][0];
		$fg = $presets['red'][1];
	}
	return '<span class="ht-svc-badge" style="background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . '">' . esc_html( $text ) . '</span>';
}

/** Safe href for an item. */
function horsetools_services_href( $item ) {
	if ( ! is_array( $item ) ) {
		return '#';
	}
	$link = ( isset( $item['link'] ) && is_scalar( $item['link'] ) ) ? trim( (string) $item['link'] ) : '';
	return '' !== $link ? esc_url( $link ) : '#';
}

/**
 * Render the whole panel for the front end.
 *
 * @return string Panel HTML, or '' when off / empty.
 */
function horsetools_services_render() {
	$cfg = horsetools_services_get();
	if ( ! $cfg['on'] || empty( $cfg['items'] ) ) {
		return '';
	}
	$accent = horsetools_services_themes()[ $cfg['color'] ];
	$items  = $cfg['items'];

	$body = horsetools_services_layout_body( $cfg['layout'], $items, $accent );

	$out  = '<div class="ht-svc-wrap ht-svc-theme-' . esc_attr( $cfg['color'] ) . '" id="ht-services-panel" style="display:none" data-svc data-mode="' . esc_attr( $cfg['display'] ) . '">';
	$out .= '<div class="ht-svc-backdrop" data-svc-close></div>';
	$out .= '<div class="ht-svc-sheet ht-svc-l-' . esc_attr( $cfg['layout'] ) . '" role="dialog" aria-modal="true" aria-label="' . esc_attr( $cfg['title'] ) . '" style="--svc-accent:' . esc_attr( $accent ) . '">';
	$out .= '<button class="ht-svc-handle" type="button" data-svc-close aria-label="' . esc_attr__( 'Close', 'horse-tools' ) . '"></button>';
	$out .= '<div class="ht-svc-head"><div class="ht-svc-htxt"><span class="ht-svc-title">' . esc_html( $cfg['title'] ) . '</span>';
	// Business-hours status. On phones the floating chat widget is hidden in
	// favour of the bottom bar, so this panel header is where mobile visitors
	// see whether the shop is open. Only shown when a schedule is configured.
	global $horsetools_options;
	if ( isset( $horsetools_options['chat-bh'] ) && function_exists( 'horsetools_chat_is_open' ) ) {
		$svc_open = horsetools_chat_is_open();
		$out .= '<span class="ht-svc-status ' . ( $svc_open ? 'ht-svc-open' : 'ht-svc-closed' ) . '">● '
			. ( $svc_open ? esc_html__( 'Online now', 'horse-tools' ) : esc_html__( 'Away — leave a message', 'horse-tools' ) )
			. '</span>';
	}
	$out .= '</div>';
	$out .= '<button class="ht-svc-x" type="button" data-svc-close aria-label="' . esc_attr__( 'Close', 'horse-tools' ) . '"><i class="ti ti-x" aria-hidden="true"></i></button></div>';
	$out .= '<div class="ht-svc-body">' . $body . '</div>';
	$out .= '</div></div>';
	return $out;
}

/**
 * Build the items markup for one layout.
 *
 * @param string $layout
 * @param array  $items
 * @param string $accent
 * @return string
 */
function horsetools_services_layout_body( $layout, $items, $accent ) {
	$card = function ( $item, $extra_class = '' ) use ( $accent ) {
		if ( ! is_array( $item ) ) {
			$item = array();
		}
		$raw_sub   = ( isset( $item['sub'] ) && is_scalar( $item['sub'] ) ) ? (string) $item['sub'] : '';
		$raw_title = ( isset( $item['title'] ) && is_scalar( $item['title'] ) ) ? (string) $item['title'] : '';
		$sub       = '' !== trim( $raw_sub ) ? '<span class="ht-svc-sub">' . esc_html( $raw_sub ) . '</span>' : '';
		return '<a class="ht-svc-item ' . esc_attr( $extra_class ) . '" href="' . horsetools_services_href( $item ) . '" rel="nofollow">'
			. horsetools_services_badge( $item )
			. horsetools_services_icon( $item, $accent )
			. '<span class="ht-svc-txt"><span class="ht-svc-tt">' . esc_html( $raw_title ) . '</span>'
			. $sub . '</span></a>';
	};

	switch ( $layout ) {
		case 'coupon':
			$out = '';
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$code  = ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? trim( (string) $it['sub'] ) : '';
				$title = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '';
				$out  .= '<div class="ht-svc-coupon">' . horsetools_services_icon( $it, $accent )
					. '<div class="ht-svc-cp-mid"><span class="ht-svc-tt">' . esc_html( $title ) . '</span>'
					. ( '' !== $code ? '<span class="ht-svc-code">' . esc_html( $code ) . '</span>' : '' ) . '</div>'
					. ( '' !== $code ? '<button type="button" class="ht-svc-copy" data-code="' . esc_attr( $code ) . '"><i class="ti ti-copy" aria-hidden="true"></i></button>' : '' )
					. '</div>';
			}
			return $out;

		case 'chips':
			$out = '<div class="ht-svc-chips">';
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$icon  = ( isset( $it['icon'] ) && is_scalar( $it['icon'] ) ) ? preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $it['icon'] ) ) : '';
				$title = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '';
				$out  .= '<a class="ht-svc-chip" href="' . horsetools_services_href( $it ) . '" rel="nofollow">'
					. ( '' !== $icon ? '<i class="ti ti-' . esc_attr( $icon ) . '" aria-hidden="true"></i> ' : '' )
					. esc_html( $title ) . '</a>';
			}
			return $out . '</div>';

		case 'story':
			$out = '<div class="ht-svc-story">';
			foreach ( $items as $it ) {
				$out .= $card( $it, 'ht-svc-story-i' );
			}
			return $out . '</div>';

		case 'list':
		case 'price':
			$out = '';
			foreach ( $items as $it ) {
				$out .= $card( $it, 'ht-svc-row' );
			}
			return $out;

		case 'tiles':
			$out = '<div class="ht-svc-tiles">';
			foreach ( $items as $it ) {
				$out .= $card( $it, 'ht-svc-tile' );
			}
			return $out . '</div>';

		case 'bento':
			$out   = '<div class="ht-svc-bento">';
			$first = true;
			foreach ( $items as $it ) {
				$out  .= $card( $it, $first ? 'ht-svc-big' : 'ht-svc-cell' );
				$first = false;
			}
			return $out . '</div>';

		case 'stacked':
			$out = '<div class="ht-svc-stacked">';
			foreach ( $items as $it ) {
				$out .= $card( $it, 'ht-svc-stk' );
			}
			return $out . '</div>';

		case 'banner':
			$out   = '<div class="ht-svc-grid">';
			$first = true;
			foreach ( $items as $it ) {
				$out  .= $card( $it, $first ? 'ht-svc-bnr' : 'ht-svc-cell' );
				$first = false;
			}
			return $out . '</div>';

		case 'pricecards':
			$out = '';
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$raw_sub = ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? (string) $it['sub'] : '';
				$title   = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '';
				$sub     = '' !== trim( $raw_sub ) ? '<span class="ht-svc-sub">' . esc_html( $raw_sub ) . '</span>' : '';
				$out    .= '<a class="ht-svc-item ht-svc-priced" href="' . horsetools_services_href( $it ) . '" rel="nofollow">'
					. horsetools_services_icon( $it, $accent )
					. '<span class="ht-svc-txt"><span class="ht-svc-tt">' . esc_html( $title ) . '</span>' . $sub . '</span>'
					. '<span class="ht-svc-go">' . esc_html__( 'Order', 'horse-tools' ) . '</span></a>';
			}
			return $out;

		case 'reviews':
			$out = '';
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$name  = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? trim( (string) $it['title'] ) : '';
				$quote = ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? trim( (string) $it['sub'] ) : '';
				$init  = '' !== $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : '★';
				$out  .= '<div class="ht-svc-review"><div class="ht-svc-rv-top">'
					. '<span class="ht-svc-avatar" style="background:' . esc_attr( $accent ) . '22;color:' . esc_attr( $accent ) . '">' . esc_html( $init ) . '</span>'
					. '<div><span class="ht-svc-tt">' . esc_html( $name ) . '</span><span class="ht-svc-stars">★★★★★</span></div></div>'
					. ( '' !== $quote ? '<p class="ht-svc-quote">' . esc_html( $quote ) . '</p>' : '' ) . '</div>';
			}
			return $out;

		case 'video':
			$out = '<div class="ht-svc-videos">';
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$img     = ( isset( $it['img'] ) && is_scalar( $it['img'] ) ) ? trim( (string) $it['img'] ) : '';
				$bg      = '' !== $img ? ' style="background-image:url(' . esc_url( $img ) . ')"' : ' style="background:' . esc_attr( $accent ) . '"';
				$raw_sub = ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? (string) $it['sub'] : '';
				$dur     = '' !== trim( $raw_sub ) ? '<span class="ht-svc-dur">' . esc_html( $raw_sub ) . '</span>' : '';
				$title   = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '';
				$out    .= '<a class="ht-svc-video" href="' . horsetools_services_href( $it ) . '" rel="nofollow">'
					. '<span class="ht-svc-thumb"' . $bg . '><span class="ht-svc-play"><i class="ti ti-player-play" aria-hidden="true"></i></span>' . $dur . '</span>'
					. '<span class="ht-svc-tt">' . esc_html( $title ) . '</span></a>';
			}
			return $out . '</div>';

		case 'masonry':
			$out = '<div class="ht-svc-masonry">';
			$i   = 0;
			foreach ( $items as $it ) {
				if ( ! is_array( $it ) ) { continue; }
				$img   = ( isset( $it['img'] ) && is_scalar( $it['img'] ) ) ? trim( (string) $it['img'] ) : '';
				$bg    = '' !== $img ? 'background-image:url(' . esc_url( $img ) . ')' : 'background:' . esc_attr( $accent );
				$tall  = ( 0 === $i % 3 ) ? ' ht-svc-tall' : '';
				$title = ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '';
				$out  .= '<a class="ht-svc-mas' . $tall . '" href="' . horsetools_services_href( $it ) . '" rel="nofollow" style="' . esc_attr( $bg ) . '"><span class="ht-svc-mas-tt">' . esc_html( $title ) . '</span></a>';
				$i++;
			}
			return $out . '</div>';

		case 'grid':
		default:
			$out = '<div class="ht-svc-grid">';
			foreach ( $items as $it ) {
				$out .= $card( $it, 'ht-svc-cell' );
			}
			return $out . '</div>';
	}
}

/* ---- Admin: save the Services config ----------------------------------- */
add_action( 'wp_ajax_horsetools_services_save', 'horsetools_services_save_ajax' );
function horsetools_services_save_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'msg' => __( 'Permission denied.', 'horse-tools' ) ), 403 );
	}
	if ( false === check_ajax_referer( 'horsetools_services', 'nonce', false ) ) {
		wp_send_json_error( array( 'msg' => __( 'Security check failed.', 'horse-tools' ) ), 403 );
	}
	$raw  = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '';
	$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
	if ( ! is_array( $data ) ) {
		wp_send_json_error( array( 'msg' => __( 'Could not read the data.', 'horse-tools' ) ) );
	}
	$raw_layout        = ( isset( $data['layout'] ) && is_string( $data['layout'] ) ) ? $data['layout'] : '';
	$raw_color         = ( isset( $data['color'] ) && is_string( $data['color'] ) ) ? $data['color'] : '';
	$raw_display       = ( isset( $data['display'] ) && is_string( $data['display'] ) ) ? $data['display'] : '';
	$raw_launcher_icon = ( isset( $data['launcher_icon'] ) && is_string( $data['launcher_icon'] ) ) ? $data['launcher_icon'] : '';
	$clean = array(
		'on'            => ! empty( $data['on'] ) ? 1 : 0,
		'title'         => sanitize_text_field( ( isset( $data['title'] ) && is_scalar( $data['title'] ) ) ? (string) $data['title'] : '' ),
		'layout'        => in_array( $raw_layout, horsetools_services_layouts(), true ) ? $raw_layout : 'bento',
		'color'         => isset( horsetools_services_themes()[ $raw_color ] ) ? $raw_color : 'gold',
		'display'       => in_array( $raw_display, horsetools_services_modes(), true ) ? $raw_display : 'auto',
		'launcher'      => ! empty( $data['launcher'] ) ? 1 : 0,
		'launcher_text' => sanitize_text_field( ( isset( $data['launcher_text'] ) && is_scalar( $data['launcher_text'] ) ) ? (string) $data['launcher_text'] : '' ),
		'launcher_icon' => preg_replace( '/[^a-z0-9-]/', '', strtolower( $raw_launcher_icon ) ),
		'items'         => array(),
	);
	foreach ( (array) ( isset( $data['items'] ) ? $data['items'] : array() ) as $it ) {
		if ( ! is_array( $it ) ) {
			continue;
		}
		$title = sanitize_text_field( ( isset( $it['title'] ) && is_scalar( $it['title'] ) ) ? (string) $it['title'] : '' );
		$link  = esc_url_raw( ( isset( $it['link'] ) && is_scalar( $it['link'] ) ) ? (string) $it['link'] : '' );
		$img   = esc_url_raw( ( isset( $it['img'] ) && is_scalar( $it['img'] ) ) ? (string) $it['img'] : '' );
		if ( '' === $title && '' === $link && '' === $img ) {
			continue; // skip blank rows
		}
		$raw_icon = ( isset( $it['icon'] ) && is_string( $it['icon'] ) ) ? $it['icon'] : '';
		$clean['items'][] = array(
			'icon'        => preg_replace( '/[^a-z0-9-]/', '', strtolower( $raw_icon ) ),
			'img'         => $img,
			'title'       => $title,
			'sub'         => sanitize_text_field( ( isset( $it['sub'] ) && is_scalar( $it['sub'] ) ) ? (string) $it['sub'] : '' ),
			'link'        => $link,
			'badge'       => sanitize_text_field( ( isset( $it['badge'] ) && is_scalar( $it['badge'] ) ) ? (string) $it['badge'] : '' ),
			'badge_color' => sanitize_text_field( ( isset( $it['badge_color'] ) && is_scalar( $it['badge_color'] ) ) ? (string) $it['badge_color'] : 'red' ),
		);
	}
	update_option( 'horsetools_services', $clean, false );
	wp_send_json_success( array( 'items' => count( $clean['items'] ) ) );
}
