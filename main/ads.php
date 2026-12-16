<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function horsetools_ads_options_page() {
	global $horsetools_ads_options;
	ob_start(); 
	?>
	<div class="wrap ht-wrap">
	<div class="ht-wrap-top">
	</div>
	<div class="ht-wrap2">
	  <div class="ht-box">
		<div class="ht-menu">
			<div class="ht-logo ht-logoquay">
			<a class="ht-logoquaya" href="https://tranduythuan.com/" target="_blank">
			<span><?php horsetools_logo(); ?></span>
			</a>
			</div>
			<button type="button" class="sotab sotab-select" onclick="httab(event, 'tab1')"><i class="ti ti-mouse"></i> <?php _e('CLICK', 'horse-tools'); ?></button>
			<button type="button" class="sotab" onclick="httab(event, 'tab2')"><i class="ti ti-ad"></i> <?php _e('ADSENSE', 'horse-tools'); ?></button>
			<button type="button" class="sotab" onclick="httab(event, 'tab3')"><i class="ti ti-file-check"></i> <?php _e('ADS.TXT', 'horse-tools'); ?></button>
		</div>

		<div class="ht-main">
			<?php 
			if( isset($_GET['settings-updated']) ) { 
				require_once( HORSETOOLS_DIR . 'main/completed.php'); 
			}
			?>
			<form method="post" action="options.php">
			<?php settings_fields('horsetools_ads_settings_group'); ?> 
			<!-- CLICK -->
			<div class="sotab-box htbox" id="tab1" >
			<h2><?php _e('CLICK', 'horse-tools'); ?></h2>
			<div class="ht-card">
			   <h3><i class="ti ti-alert-circle"></i> <?php _e('Forced ad clicks — removed', 'horse-tools') ?></h3>
				<p class="ht-note ht-note-red"><i class="ti ti-bulb"></i>
				<?php _e('This feature was removed in Horse Tools 1.0.0. It opened an affiliate URL in a hidden off-screen window every time a visitor clicked anywhere on the page. That is affiliate cookie stuffing: it deceives your visitors, breaks the terms of every major affiliate network and of Google AdSense, and can get your domain and your ad accounts banned.', 'horse-tools'); ?>
				<br><br>
				<?php _e('If you had it enabled it is now inactive. The AdSense and ads.txt tools on the other tabs are unaffected.', 'horse-tools'); ?>
				</p>
			</div>
			</div>
			<!-- ADSENSE -->
			<div class="sotab-box htbox" id="tab2" style="display:none">
			<h2><?php _e('ADSENSE', 'horse-tools'); ?></h2>
			<div class="ht-card">
			   <h3><i class="ti ti-ad"></i> <?php _e('Set up Adsense ads', 'horse-tools') ?></h3>
				<?php horsetools_toggle( 'ads-sense1', __( 'Enable Adsense', 'horse-tools' ), array(
					'module'  => 'ads',
					'tab'     => 'ADSENSE',
					'section' => 'Set up Adsense ads',
				) ); ?>
				<p>
				<textarea style="height:90px;" class="ht-code-textarea" name="horsetools_ads_settings[ads-sense11]" placeholder="<?php esc_attr_e('Enter Adsense code here', 'horse-tools'); ?>"><?php if(!empty($horsetools_ads_options['ads-sense11']) && is_scalar($horsetools_ads_options['ads-sense11'])){echo esc_textarea($horsetools_ads_options['ads-sense11']);} ?></textarea>
				</p>
				<h4><?php _e('Option to display ads in custom posts', 'horse-tools') ?></h4>
				<?php 
				$args = array(
				'public'   => true,
				);
				$post_types = get_post_types($args, 'objects'); 
				foreach ($post_types as $post_type_object) {
					if ($post_type_object->name == 'attachment') {
						continue;
					}
					?>
					<p>
					<label class="nut-switch">
						<input type="checkbox" name="horsetools_ads_settings[posttype][]" value="<?php echo esc_attr($post_type_object->name); ?>" <?php if (isset($horsetools_ads_options['posttype']) && is_array($horsetools_ads_options['posttype']) && in_array($post_type_object->name, $horsetools_ads_options['posttype'], true)) echo 'checked="checked"'; ?> />
						<span class="slider"></span>
					</label>
					<label class="ht-label-right"><?php echo esc_html( isset( $post_type_object->labels->name ) ? $post_type_object->labels->name : ( isset( $post_type_object->name ) ? $post_type_object->name : '' ) ); ?></label>
					</p>
					<?php
				}
				?>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('Select the custom post for which you want to show ads', 'horse-tools'); ?></p>
				<h5><?php _e('Top and bottom positions', 'horse-tools') ?></h5>
				<p>
				<textarea style="height:90px;" class="ht-code-textarea" name="horsetools_ads_settings[ads-sense-p1]" placeholder="<?php esc_attr_e('Add ads to the top of the article', 'horse-tools'); ?>"><?php if(!empty($horsetools_ads_options['ads-sense-p1']) && is_scalar($horsetools_ads_options['ads-sense-p1'])){echo esc_textarea($horsetools_ads_options['ads-sense-p1']);} ?></textarea>
				</p>
				<p>
				<textarea style="height:90px;" class="ht-code-textarea" name="horsetools_ads_settings[ads-sense-p2]" placeholder="<?php esc_attr_e('Add ads at the bottom of the article', 'horse-tools'); ?>"><?php if(!empty($horsetools_ads_options['ads-sense-p2']) && is_scalar($horsetools_ads_options['ads-sense-p2'])){echo esc_textarea($horsetools_ads_options['ads-sense-p2']);} ?></textarea>
				</p>
				<h5><?php _e('Custom position in posts', 'horse-tools') ?></h5>
				<p>
				<input class="ht-input-small" placeholder="<?php esc_attr_e('Tag', 'horse-tools') ?>" name="horsetools_ads_settings[ads-sense-c1]" type="text" value="<?php if(!empty($horsetools_ads_options['ads-sense-c1']) && is_scalar($horsetools_ads_options['ads-sense-c1'])){echo esc_attr( sanitize_text_field($horsetools_ads_options['ads-sense-c1']) );} else {echo esc_attr( sanitize_text_field('p') );} ?>"/>
				<input class="ht-input-small" placeholder="<?php esc_attr_e('Quantity', 'horse-tools') ?>" name="horsetools_ads_settings[ads-sense-c2]" type="number" value="<?php if(!empty($horsetools_ads_options['ads-sense-c2']) && is_scalar($horsetools_ads_options['ads-sense-c2'])){echo esc_attr( sanitize_text_field($horsetools_ads_options['ads-sense-c2']) );} else {echo esc_attr( sanitize_text_field('10') );} ?>"/>
				</p>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('Enter the tag and tag number for the ad to appear', 'horse-tools'); ?></p>
				<p>
				<textarea style="height:90px;" class="ht-code-textarea" name="horsetools_ads_settings[ads-sense-c3]" placeholder="<?php esc_attr_e('Add ads to custom post placement', 'horse-tools'); ?>"><?php if(!empty($horsetools_ads_options['ads-sense-c3']) && is_scalar($horsetools_ads_options['ads-sense-c3'])){echo esc_textarea($horsetools_ads_options['ads-sense-c3']);} ?></textarea>
				</p>
			</div>
			</div>
			<!-- ADSTXT -->
			<div class="sotab-box htbox" id="tab3" style="display:none">
			<h2><?php _e('ADS.TXT', 'horse-tools'); ?></h2>
			<div class="ht-card">
			   <h3><i class="ti ti-file-check"></i> <?php _e('Set up the ads.txt file', 'horse-tools') ?></h3>
				<?php horsetools_toggle( 'ads-adstxt1', __( 'Enable ads.txt', 'horse-tools' ), array(
					'module'  => 'ads',
					'tab'     => 'ADS.TXT',
					'section' => 'Set up the ads.txt file',
				) ); ?>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('You can preview your file here:', 'horse-tools'); echo ' <a target="_blank" href="' . esc_url(home_url( '/ads.txt' )) . '">ads.txt</a>'; ?><br>
				<?php _e('For an Nginx server, if the ads.txt file already exists in the root directory of the website, it will prioritize the static file, so this function will not work. If you want to use it, you can either configure Nginx or delete the static file before proceeding', 'horse-tools'); ?>
				</p>
				<p>
				<textarea class="ht-code-textarea ht-dev" name="horsetools_ads_settings[ads-adstxt2]" placeholder="<?php esc_attr_e('Enter code here', 'horse-tools'); ?>"><?php if(!empty($horsetools_ads_options['ads-adstxt2']) && is_scalar($horsetools_ads_options['ads-adstxt2'])){echo esc_textarea($horsetools_ads_options['ads-adstxt2']);} ?></textarea>
				</p>
			</div>
			</div>
			<div class="ht-submit">
				<button type="submit"><i class="ti ti-device-floppy"></i> <?php _e('SAVE CONTENT', 'horse-tools'); ?></button>
			</div>
				<button id="ht-save-fast" type="submit"><i class="ti ti-device-floppy"></i></button>
			</form>
		</div>
	  </div>
      <div class="ht-sidebar">
	  </div>
	</div>	
	</div>
	<?php
	// style horsetools
	require_once( HORSETOOLS_DIR . 'main/style.php');
	echo ob_get_clean();
}
function horsetools_ads_options_link() {
	add_submenu_page ('horsetools-options', 'Ads', '<i class="ti ti-ad" style="width:20px;"></i> '. __('Ads', 'horse-tools'), 'manage_options', 'horsetools-ads-options', 'horsetools_ads_options_page');
}
// Menu removed in 1.2.76: now tabs on a grouped screen.
// add_action('admin_menu', 'horsetools_ads_options_link');
function horsetools_ads_register_settings() {
	register_setting( 'horsetools_ads_settings_group', 'horsetools_ads_settings', array( 'sanitize_callback' => 'horsetools_sanitize_ads' ) );
}
add_action('admin_init', 'horsetools_ads_register_settings');
// clear cache
function horsetools_ads_settings_cache($old_value, $value) {
    wp_cache_delete('horsetools_ads_settings', 'options');
}
add_action('update_option_horsetools_ads_settings', 'horsetools_ads_settings_cache', 10, 2);

