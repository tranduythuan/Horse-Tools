<?php
if ( ! defined( 'ABSPATH' ) ) { exit; } 
global $horsetools_notify_options;
# phát hiện chặn quảng cáo
if(isset($horsetools_notify_options['notify-block1'])){
function horsetools_blocker_assets(){
	if(!is_user_logged_in()){
	wp_enqueue_style( 'horseblocker', HORSETOOLS_URL . 'link/notify/horseblocker.css', array(), HORSETOOLS_VERSION);
	wp_enqueue_script( 'horseblocker', HORSETOOLS_URL . 'link/notify/horseblocker.js', array('jquery'), HORSETOOLS_VERSION, true);
	}
}
add_action('wp_enqueue_scripts', 'horsetools_blocker_assets');
// ads fake
function horsetools_blocker_adsfake(){
	if(!is_user_logged_in()){
	echo '<div style="display:none" id="googleads"><div class="ads ad adsbox doubleclick ad-placement carbon-ads" style="background-color:red;height:300px;width:100%;"><!-- Quang cao -->Google Ads, Facebook Ads Google Adsense<!-- Ads --></div></div>';
	}
}
// The bait markup is a <div>. Printed on wp_head it lands inside <head>, which
// forces the parser to close </head> and open <body> right there — so every
// Open Graph tag, canonical link and JSON-LD block that any other plugin prints
// at a later wp_head priority ends up in the body, where crawlers that only
// read <head> will not see it. Print it in the body instead.
if ( function_exists( 'wp_body_open' ) ) {
	add_action( 'wp_body_open', 'horsetools_blocker_adsfake' );
} else {
	add_action( 'wp_footer', 'horsetools_blocker_adsfake', 1 );
}
// add footer
function horsetools_blocker_footer(){ 
	global $horsetools_notify_options;
	if(!is_user_logged_in()){
		$o       = is_array( $horsetools_notify_options ) ? $horsetools_notify_options : array();
		$title   = ( ! empty( $o['notify-block12'] ) && is_scalar( $o['notify-block12'] ) ) ? esc_html( (string) $o['notify-block12'] ) : __('Ad-blocker detection', 'horse-tools');
		$content = ( ! empty( $o['notify-block13'] ) && is_scalar( $o['notify-block13'] ) ) ? wp_kses_post( (string) $o['notify-block13'] ) : __('Please disable ad-blocker on your browser to access and view the content', 'horse-tools');
		$c1      = ! empty( $o['notify-block-c1'] ) ? horsetools_css_color( $o['notify-block-c1'] ) : '';
		$c2      = ! empty( $o['notify-block-c2'] ) ? horsetools_css_color( $o['notify-block-c2'] ) : '';
		$botbg   = '' !== $c1 ? 'background:' . $c1 . ';' : NULL;
		$botbor  = '' !== $c2 ? 'border-bottom: 6px solid ' . $c2 . ';' : NULL;
		$setlock = isset( $o['notify-block11'] );
		?>
		<div id="ht-blocker" class="ht-blocker" style="display:none">
			<div class="ht-blocker-box">
				<div class="ht-blocker-card" id="ht-blockid" data-enabled="<?php echo esc_attr( wp_json_encode( $setlock ) ); ?>">
					<p class="ht-blocker-tit"><?php echo $title; ?></p>
					<div class="ht-blocker-cont"><?php echo $content; ?></div>
					<?php if(isset($horsetools_notify_options['notify-block11'])){ ?>
					<div><span style="<?php echo esc_attr($botbg . $botbor); ?>" id="ht-blocker-clo"><?php _e('Agree', 'horse-tools') ?></span></div>
					<?php } ?>
				</div>
			</div>
		</div>
		<?php
	}
}
add_action('wp_footer', 'horsetools_blocker_footer');
}
# thong bao
if(isset($horsetools_notify_options['notify-notis1'])){
function horsetools_notic_footer(){ 
	global $horsetools_notify_options;
	$o       = is_array( $horsetools_notify_options ) ? $horsetools_notify_options : array();
	$content = ( ! empty( $o['notify-notis11'] ) && is_scalar( $o['notify-notis11'] ) ) ? wp_kses_post( (string) $o['notify-notis11'] ) : __('You havent added content yet', 'horse-tools');
	$c1      = ! empty( $o['notify-notis-c1'] ) ? horsetools_css_color( $o['notify-notis-c1'] ) : '';
	$colorbg = '' !== $c1 ? 'style="background-color:' . $c1 . ';"' : NULL;
	?>
	<div class="noti-info noti-message" id="noti-message" <?php echo $colorbg; ?>>
	<div class="fix-message noti-message-box">
		<div class="noti-message-1"><?php echo $content; ?></div>
		<div class="noti-message-2"><button type="button" aria-label="<?php esc_attr_e('Close', 'horse-tools'); ?>" onclick="htnone(event, 'noti-message')">&#215;</button></div>
	</div>
	</div>
	<style> .noti-message {background-size: 40px 40px;background-image: linear-gradient(135deg, rgba(255, 255, 255, .05) 25%, transparent 25%, transparent 50%, rgba(255, 255, 255, .05) 50%, rgba(255, 255, 255, .05) 75%, transparent 75%, transparent);width: 100%;border: none;color: #fff;padding: 20px 0px;position: fixed;top:0;text-shadow: 0 1px 0 rgba(0,0,0,.5);-webkit-animation: animate-ms 2s linear infinite;-moz-animation: animate-ms 2s linear infinite;z-index:9999;box-sizing: border-box;}.fix-message{max-width:1200px;margin:auto;padding: 0px 20px;}.noti-message a{color: #fff444;display: inline-block;}.noti-message-box{display:flex;}.noti-message-1{width:100%;animation: ani 1.5s;font-size: 16px;}@keyframes ani{from{filter: blur(5px);opacity: 0;}to{letter-spacing: 0;filter: blur(0);opacity: 1px;}}@keyframes thongbao-top {0% {transform: translate3d(0, 0, 0) scale(1);}33.3333% {transform: translate3d(0, 0, 0) scale(0.5);}66.6666% {transform: translate3d(0, 0, 0) scale(1);}100% {transform: translate3d(0, 0, 0) scale(1);}0% {box-shadow: 0 0 0 0px #fff,0 0 0 0px #fff;}50% {transform: scale(0.98);}100% {box-shadow: 0 0 0 15px rgba(0,210,255,0),0 0 0 30px rgba(0,210,255,0);}}.noti-message-2{width:30px;margin-left:10px;display: flex;align-items: center;}.noti-message-2 button {min-height:0px;min-width:0px;padding: 0px;width: 30px;height: 30px;display: flex;align-items: center;justify-content: center;font-size: 16px;background: #ffffff29;color: #fff;border-radius: 100%;animation: thongbao-top 1000ms infinite;margin:0px;border:none}.noti-info {background-color: #4ea5cd;}@-webkit-keyframes animate-ms {from {background-position: 0 0;}to {background-position: -80px 0;}}@-moz-keyframes animate-ms {from {background-position: 0 0;}to {background-position: -80px 0;}}</style>
	<?php
}
add_action('wp_footer', 'horsetools_notic_footer');	
}
# cookie
if(isset($horsetools_notify_options['notify-cookie1'])){
function horsetools_cookie_assets(){
	wp_enqueue_style( 'horsecookie', HORSETOOLS_URL . 'link/notify/horsecookie.css', array(), HORSETOOLS_VERSION);
	wp_enqueue_script( 'horsecookie', HORSETOOLS_URL . 'link/notify/horsecookie.js', array(), HORSETOOLS_VERSION, true);
}
add_action('wp_enqueue_scripts', 'horsetools_cookie_assets');
function horsetools_cookie_footer(){
	global $horsetools_notify_options;
	$o        = is_array( $horsetools_notify_options ) ? $horsetools_notify_options : array();
	$title    = ( ! empty( $o['notify-cookie11'] ) && is_scalar( $o['notify-cookie11'] ) ) ? esc_html( (string) $o['notify-cookie11'] ) : __('Cookies', 'horse-tools');
	$content  = ( ! empty( $o['notify-cookie12'] ) && is_scalar( $o['notify-cookie12'] ) ) ? wp_kses_post( (string) $o['notify-cookie12'] ) : __('This website uses cookies to ensure you get the best experience on our site. By continuing to browse, you agree to our use of cookies. For more information, please read our Cookie Policy', 'horse-tools');
	$c1       = ! empty( $o['notify-cookie-c1'] ) ? horsetools_css_color( $o['notify-cookie-c1'] ) : '';
	$colortit = '' !== $c1 ? '--cookiecolor:' . $c1 . ';' : '';
	// Layout: Left corner (default) | Right corner | full-width Bar.
	$pos      = ( ! empty( $o['notify-cookie-c2'] ) && is_scalar( $o['notify-cookie-c2'] ) ) ? (string) $o['notify-cookie-c2'] : 'Left';
	$poscls   = 'Right' === $pos ? ' ht-cookie-right' : ( 'Bar' === $pos ? ' ht-cookie-bar' : '' );
	// Custom button labels (fall back to sensible defaults).
	$oktext   = ( ! empty( $o['notify-cookie13'] ) && is_scalar( $o['notify-cookie13'] ) ) ? esc_html( (string) $o['notify-cookie13'] ) : __('Agree', 'horse-tools');
	$potext   = ( ! empty( $o['notify-cookie14'] ) && is_scalar( $o['notify-cookie14'] ) ) ? esc_html( (string) $o['notify-cookie14'] ) : __('Policy', 'horse-tools');
	$notext   = ( ! empty( $o['notify-cookie15'] ) && is_scalar( $o['notify-cookie15'] ) ) ? esc_html( (string) $o['notify-cookie15'] ) : __('Decline', 'horse-tools');
	$showno   = ! empty( $o['notify-cookie2'] );
	// Policy button only appears when a link is actually set.
	$link     = ( ! empty( $o['notify-cookie-l1'] ) && is_scalar( $o['notify-cookie-l1'] ) ) ? esc_url( (string) $o['notify-cookie-l1'] ) : '';
	?>
	<div id="ht-cookie" class="ht-cookie<?php echo $poscls; ?>">
		<div class="ht-cookie-tit">
			<span class="ht-cookie-text"><svg xmlns="http://www.w3.org/2000/svg" width="30px" height="30px" viewBox="0 0 24 24"><path fill="currentColor" d="M21.598 11.064a1.006 1.006 0 0 0-.854-.172A2.938 2.938 0 0 1 20 11c-1.654 0-3-1.346-3.003-2.937c.005-.034.016-.136.017-.17a.998.998 0 0 0-1.254-1.006A2.963 2.963 0 0 1 15 7c-1.654 0-3-1.346-3-3c0-.217.031-.444.099-.716a1 1 0 0 0-1.067-1.236A9.956 9.956 0 0 0 2 12c0 5.514 4.486 10 10 10s10-4.486 10-10c0-.049-.003-.097-.007-.16a1.004 1.004 0 0 0-.395-.776zM12 20c-4.411 0-8-3.589-8-8a7.962 7.962 0 0 1 6.006-7.75A5.006 5.006 0 0 0 15 9l.101-.001a5.007 5.007 0 0 0 4.837 4C19.444 16.941 16.073 20 12 20z"/><circle cx="12.5" cy="11.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="8.5" r="1.5" fill="currentColor"/><circle cx="7.5" cy="12.5" r="1.5" fill="currentColor"/><circle cx="15.5" cy="15.5" r="1.5" fill="currentColor"/><circle cx="10.5" cy="16.5" r="1.5" fill="currentColor"/></svg> <?php echo $title; ?></span>
			<span class="ht-cookie-close">&#215;</span>
		</div>
		<span class="ht-cookie-content"><?php echo $content; ?></span>
		<div class="ht-cookie-but">
			<?php if ( '' !== $link ) : ?>
			<a class="ht-cookie-policy" title="<?php echo esc_attr( $potext ); ?>" href="<?php echo $link; ?>" target="_blank" rel="noopener"><?php echo $potext; ?></a>
			<?php endif; ?>
			<?php if ( $showno ) : ?>
			<a class="ht-cookie-no" title="<?php echo esc_attr( $notext ); ?>" href="javascript:void(0)"><?php echo $notext; ?></a>
			<?php endif; ?>
			<a class="ht-cookie-oke" title="<?php echo esc_attr( $oktext ); ?>" href="javascript:void(0)"><?php echo $oktext; ?></a>
		</div>
	</div>
	<?php
	if ( '' !== $colortit ) { echo '<style>:root{'. $colortit .'}</style>'; }
}
add_action('wp_footer', 'horsetools_cookie_footer');	
}  
#popup
if(isset($horsetools_notify_options['notify-popup1'])){
function horsetools_popup_assets(){
	wp_enqueue_script( 'horsepopup', HORSETOOLS_URL . 'link/notify/horsepopup.js', array('jquery'), HORSETOOLS_VERSION, true);
	wp_enqueue_style( 'horsepopup', HORSETOOLS_URL . 'link/notify/horsepopup.css', array(), HORSETOOLS_VERSION);
}
add_action('wp_enqueue_scripts', 'horsetools_popup_assets');
function horsetools_popup_footer(){
	global $horsetools_notify_options;
	$o = is_array( $horsetools_notify_options ) ? $horsetools_notify_options : array();
	$time    = !empty($o['notify-popup-c1']) ? (int) horsetools_css_number($o['notify-popup-c1']) : 0;
	$skin    = ( !empty($o['notify-popup-c2']) && is_scalar($o['notify-popup-c2']) ) ? preg_replace('/[^1-4]/', '', (string) $o['notify-popup-c2']) : '1';
	if ('' === $skin) { $skin = '1'; }
	$anim    = ( !empty($o['notify-popup-anim']) && is_scalar($o['notify-popup-anim']) ) ? preg_replace('/[^a-z-]/', '', (string) $o['notify-popup-anim']) : 'fade';
	if ('' === $anim) { $anim = 'fade'; }
	$pos     = ( !empty($o['notify-popup-pos']) && is_scalar($o['notify-popup-pos']) )  ? preg_replace('/[^a-z-]/', '', (string) $o['notify-popup-pos'])  : 'center';
	if ('' === $pos) { $pos = 'center'; }
	$trig    = ( !empty($o['notify-popup-trig']) && is_scalar($o['notify-popup-trig']) ) ? preg_replace('/[^a-z]/', '', (string) $o['notify-popup-trig']) : 'load';
	if ('' === $trig) { $trig = 'load'; }
	$trigval = ( isset($o['notify-popup-trigval']) && is_scalar($o['notify-popup-trigval']) ) ? (int) $o['notify-popup-trigval'] : 0;
	$attn    = !empty($o['notify-popup-attn']) ? '1' : '0';

	$raw_title   = ( !empty($o['notify-popup12']) && is_scalar($o['notify-popup12']) ) ? (string) $o['notify-popup12'] : '';
	$raw_img     = ( !empty($o['notify-popup11']) && is_scalar($o['notify-popup11']) ) ? (string) $o['notify-popup11'] : '';
	$raw_content = ( !empty($o['notify-popup13']) && is_scalar($o['notify-popup13']) ) ? (string) $o['notify-popup13'] : '';
	$raw_link    = ( !empty($o['notify-popup14']) && is_scalar($o['notify-popup14']) ) ? (string) $o['notify-popup14'] : '';

	$title1  = '' !== $raw_title ? '<div class="ht-popupnew-tit">'. esc_html($raw_title) .'</div>' : '';
	$title2  = '' !== $raw_title ? esc_attr($raw_title) : esc_attr__('Hello', 'horse-tools');
	$images  = '' !== $raw_img ? '<img alt="'. $title2 .'" src="'. esc_url($raw_img) .'" />' : '';
	$content = '' !== $raw_content ? do_shortcode(wp_kses_post($raw_content)) : '';
	$link1   = '' !== $raw_link ? '<a title="'. $title2 .'" href="'. esc_url($raw_link) .'">'. $images .'</a>' : $images;

	$borderr  = !empty($o['notify-popup-m1']) ? horsetools_css_number($o['notify-popup-m1']) .'px' : '0px';
	$maxwidth = !empty($o['notify-popup-m2']) ? (int) horsetools_css_number($o['notify-popup-m2']) : 800;

	// Skin-specific inner body (the original 4 layouts).
	if ('2' === $skin) {
		$body = '<div class="ht-popupnew-content">'. $title1 .'<div class="ht-popupnew-img">'. $link1 .'</div><div class="ht-popupnew-tex">'. $content .'</div></div>';
	} elseif ('4' === $skin) {
		$body = '<div class="ht-popupnew-img">'. $link1 .'</div>';
	} else { // skins 1 and 3 share the image+content structure; CSS lays them out differently
		$body = '<div class="ht-popupnew"><div class="ht-popupnew-img">'. $link1 .'</div><div class="ht-popupnew-content">'. $title1 .'<div class="ht-popupnew-tex">'. $content .'</div></div></div>';
	}

	if ('1' === $skin) {
		$img_radius = '.ht-modal-skin1 .ht-popupnew-img img{border-radius:'. $borderr .' 0px 0px '. $borderr .';}@media(max-width:700px){.ht-modal-skin1 .ht-popupnew-img img{border-radius:'. $borderr .' '. $borderr .' 0px 0px;}}';
	} elseif ('2' === $skin) {
		$img_radius = '.ht-modal-skin2 .ht-popupnew-img img{border-radius:calc('. $borderr .' - 2px);}';
	} elseif ('3' === $skin) {
		$img_radius = '.ht-modal-skin3 .ht-popupnew-img img{border-radius:'. $borderr .' '. $borderr .' 0px 0px;}';
	} else {
		$img_radius = '.ht-modal-skin4 .ht-popupnew-img img{border-radius:'. $borderr .';}';
	}
	?>
	<div id="ht-popup-root" class="ht-popup-root ht-pop-<?php echo esc_attr($pos); ?> ht-pop-anim-<?php echo esc_attr($anim); ?>" data-time="<?php echo esc_attr($time); ?>" data-trig="<?php echo esc_attr($trig); ?>" data-trigval="<?php echo esc_attr($trigval); ?>" data-attn="<?php echo esc_attr($attn); ?>" style="display:none">
		<div class="ht-popup-backdrop" data-ht-popup-close></div>
		<div id="htpopupex" class="ht-modal ht-modal-skin<?php echo esc_attr($skin); ?>">
			<button type="button" class="ht-popup-x" data-ht-popup-close aria-label="<?php esc_attr_e('Close', 'horse-tools'); ?>">&times;</button>
			<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- assembled from esc_* helpers + wp_kses_post content above ?>
		</div>
	</div>
	<style>.ht-popup-root .ht-modal{max-width:<?php echo (int) $maxwidth; ?>px;border-radius:<?php echo $borderr; ?>;}<?php echo $img_radius; // phpcs:ignore WordPress.Security.EscapeOutput -- numeric/px CSS built above ?></style>
	<?php
}
add_action('wp_footer', 'horsetools_popup_footer');
}


