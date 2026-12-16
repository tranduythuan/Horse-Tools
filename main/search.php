<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function horsetools_search_options_page() {
	global $horsetools_search_options;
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
			<button type="button" class="sotab sotab-select" onclick="httab(event, 'tab1')"><i class="ti ti-search"></i> <?php _e('HORSE SEARCH', 'horse-tools'); ?></button>
		</div>

		<div class="ht-main">
			<?php 
			if( isset($_GET['settings-updated']) ) { 
				require_once( HORSETOOLS_DIR . 'main/completed.php'); 
			}
			?>
			<form method="post" action="options.php">
			<?php settings_fields('horsetools_search_settings_group'); ?> 
			<!-- SEARCH -->
			<div class="sotab-box htbox" id="tab1" >
			<h2><?php _e('HORSE SEARCH', 'horse-tools'); ?></h2>
			<div class="ht-card">
			  <h3><i class="ti ti-search"></i> <?php _e('Quick search', 'horse-tools') ?></h3>
				<?php horsetools_toggle( 'main-search1', __( 'Enable quick search', 'horse-tools' ), array(
					'module'  => 'search',
					'tab'     => 'HORSE SEARCH',
					'section' => 'Quick search',
				) ); ?>
				<div class="tb-doi" id="tb-doi-sogiay" style="display:none"><div class="ht-sload"></div> <?php _e('Automatic initialization after <span id="sogiay" style="padding: 5px;">3</span>s', 'horse-tools'); ?></div>
				<p>
				<input class="ht-input-small" name="horsetools_search_settings[main-search-c1]" type="number" placeholder="10" value="<?php if(!empty($horsetools_search_options['main-search-c1']) && is_scalar($horsetools_search_options['main-search-c1'])){echo esc_attr( sanitize_text_field((string) $horsetools_search_options['main-search-c1']) );} ?>"/>
				<label class="ht-label-right"><?php _e('Number of items displayed', 'horse-tools'); ?></label>
				</p>
				
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('Enter the number of posts or products to be displayed when searching', 'horse-tools'); ?></p>
				
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_search_settings[main-search-c2]" type="text" data-coloris value="<?php if(!empty($horsetools_search_options['main-search-c2']) && is_scalar($horsetools_search_options['main-search-c2'])){echo esc_attr( sanitize_text_field((string) $horsetools_search_options['main-search-c2']) );} ?>"/>
				<label class="ht-right-text"><?php _e('Main color', 'horse-tools'); ?></label>
				</p>
				
				<p>
				<?php $styles = array('Light', 'Dark'); ?>
				<select name="horsetools_search_settings[main-search-s1]"> 
				<?php foreach($styles as $style) { ?> 
				<?php if(isset($horsetools_search_options['main-search-s1']) && is_scalar($horsetools_search_options['main-search-s1']) && (string) $horsetools_search_options['main-search-s1'] === $style) { $selected = 'selected="selected"'; } else { $selected = ''; } ?>
				<option value="<?php echo esc_attr($style); ?>" <?php echo $selected; ?>><?php echo esc_html($style); ?></option> 
				<?php } ?> 
				</select>
				<label class="ht-right-text"><?php _e('Light / Dark', 'horse-tools'); ?></label>
				</p>
				
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('Change the color of the search box to your preferences', 'horse-tools'); ?></p>
				
				<h4><?php _e('Use shortcodes', 'horse-tools'); ?></h4>
				<?php horsetools_toggle( 'main-search-code1', __( 'Enable shortcodes', 'horse-tools' ), array(
					'module'  => 'search',
					'tab'     => 'HORSE SEARCH',
					'section' => 'Quick search',
				) ); ?>

				<p><input class='ht-input-big ht-view-in' type='text' value='[horsesearch]'/></p>

				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_search_settings[main-search-code2]" type="text" data-coloris value="<?php if(!empty($horsetools_search_options['main-search-code2']) && is_scalar($horsetools_search_options['main-search-code2'])){echo esc_attr( sanitize_text_field((string) $horsetools_search_options['main-search-code2']) );} ?>"/>
				<label class="ht-right-text"><?php _e('Icon color', 'horse-tools'); ?></label>
				</p>
				
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('You can use the shortcode to add the search icon to the location you want', 'horse-tools'); ?></p>
				
				<h4><?php _e('Create custom post type data', 'horse-tools'); ?></h4>
				<?php 
				$args = array(
				'public'   => true,
				);
				$post_types = get_post_types($args, 'objects'); 
				$selected_search_posttypes = ( isset( $horsetools_search_options['main-search-posttype'] ) && is_array( $horsetools_search_options['main-search-posttype'] ) ) ? $horsetools_search_options['main-search-posttype'] : array();
				foreach ($post_types as $post_type_object) {
					if ($post_type_object->name == 'attachment') {
						continue;
					}
					?>
					<p>
					<label class="nut-switch">
						<input type="checkbox" name="horsetools_search_settings[main-search-posttype][]" value="<?php echo esc_attr($post_type_object->name); ?>" <?php if (in_array($post_type_object->name, $selected_search_posttypes, true)) echo 'checked="checked"'; ?> />
						<span class="slider"></span>
					</label>
					<label class="ht-label-right"><?php echo esc_html( isset( $post_type_object->labels->name ) ? $post_type_object->labels->name : ( isset( $post_type_object->name ) ? $post_type_object->name : '' ) ); ?></label>
					</p>
					<?php
				}
				?>
				<div class="save-json">
				<a href="javascript:void(0)" id="save-json"><i class="ti ti-database"></i> <?php _e('Generate data', 'horse-tools'); ?></a>
				<a href="javascript:void(0)" id="delete-json-folder"><i class="ti ti-trash"></i> <?php _e('Delete data', 'horse-tools'); ?></a>
				</div> 
				<div id="tb-json"></div>
				<div class="tb-doi" id="tb-doi" style="display:none"><div class="ht-sload"></div> <span id="starprocess"></span></div>
				<script>
				jQuery(document).ready(function($) {
					function searchToggle() {
						if ($('input[name="horsetools_search_settings[main-search1]"]').is(':checked')) {
							$('.save-json').css('opacity', '1'); 
							$('.save-json').css('pointer-events', 'auto'); 
						} else {
							$('.save-json').css('opacity', '0.3'); 
							$('.save-json').css('pointer-events', 'none');
						}
					}
					searchToggle();
					$('input[name="horsetools_search_settings[main-search1]"]').change(function() {
						searchToggle();
					});
				});
				jQuery(document).ready(function($) {
						$('input[name="horsetools_search_settings[main-search1]"]').change(function() {
							if ($(this).is(':checked')) {
								$('#tb-doi-sogiay').show();
								var $targetCheckbox = $('input[name="horsetools_search_settings[main-search-posttype][]"]').prop('checked', false);
								if ($targetCheckbox.length > 0) {
									$targetCheckbox.prop('checked', true);
									var countdown = 3;
										var countdownInterval = setInterval(function() {
											$('#sogiay').text(countdown);
											countdown--;
											if (countdown < 0) {
												clearInterval(countdownInterval);
												// $('#save-json').trigger('click');
												$('#tb-doi-sogiay').hide();
												// $('html, body').animate({
												//    scrollTop: $('#save-json').offset().top
												// }, 1000);
											}
										}, 1000);
								}
							}else{
								$('input[name="horsetools_search_settings[main-search-posttype][]"]').prop('checked', false);
							}
						});
				});
				jQuery(document).ready(function($){
					var htDoneTpl = <?php echo wp_json_encode( __( 'Number of data completed: %s', 'horse-tools' ) ); ?>;
					var htWaitTpl = <?php echo wp_json_encode( __( 'Please wait: %s', 'horse-tools' ) ); ?>;
					var htErrMsg  = <?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>;
					var htDelMsg  = <?php echo wp_json_encode( __( 'Deletion successful', 'horse-tools' ) ); ?>;
					$('#save-json').on('click', function() {
						$('#tb-doi').show();
						var ajax_nonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_search_get' ) ); ?>;
						var ajax_url   = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
						var page = 1;
						var sopost = 0;
						function callAjax() {
							$.ajax({
								type: 'POST',
								url: ajax_url,
								data: {
									action: 'horsetools_json_get',
									security: ajax_nonce,
									page: page
								},
								success: function(response) {
									var jsonResponse = null;
									try {
										jsonResponse = (typeof response === 'string') ? JSON.parse(response) : response;
									} catch (e) {
										jsonResponse = null;
									}
									if (!jsonResponse || typeof jsonResponse.page === 'undefined') {
										$('#loadbarprocess').empty().append($('<span></span>').text(htErrMsg));
										$('#tb-doi').hide();
										return;
									}
									if (jsonResponse.page === -1) {
										$('#loadbarprocess').empty().append($('<span></span>').text(htDoneTpl.replace('%s', String(sopost))));
										$('#tb-doi').hide();
									} else {
										sopost = jsonResponse.count;
										$('#starprocess').empty().append($('<span></span>').text(htWaitTpl.replace('%s', String(sopost))));
										page = jsonResponse.page;
										callAjax();
									}
								},
								error: function() {
									$('#loadbarprocess').empty().append($('<span></span>').text(htErrMsg));
									$('#tb-doi').hide();
								}
							});
						}
						callAjax();
					});
					$('#delete-json-folder').on('click', function() {
						var ajax_nonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_search_del' ) ); ?>;
						var ajax_url   = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
						function callAjax() {
							$.ajax({
								type: 'POST',
								url: ajax_url,
								data: {
									action: 'horsetools_json_del', 
									security: ajax_nonce
								},
								success: function() {
									$('#loadbarprocess').empty().append($('<span></span>').text(htDelMsg));
								},
								error: function() {
									$('#loadbarprocess').empty().append($('<span></span>').text(htErrMsg));
								}
							});
						}
						callAjax();
					});	
				});
				</script>
				<div id="loadbarprocess"></div>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php _e('Configure the options and create search data. If you want to refresh, you can delete the search data and recreate it. After enabling quick search and completing data creation, a quick search popup will appear when you enter the search box on the website', 'horse-tools'); ?></p>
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
function horsetools_search_options_link() {
	add_submenu_page ('horsetools-options', 'Horse Search', '<i class="ti ti-search" style="width:20px;"></i> '. __('Horse Search', 'horse-tools'), 'manage_options', 'horsetools-search-options', 'horsetools_search_options_page');
}
// Menu removed in 1.2.76: now tabs on a grouped screen.
// add_action('admin_menu', 'horsetools_search_options_link');
function horsetools_search_register_settings() {
	register_setting( 'horsetools_search_settings_group', 'horsetools_search_settings', array( 'sanitize_callback' => 'horsetools_sanitize_search' ) );
}
add_action('admin_init', 'horsetools_search_register_settings');
// clear cache
function horsetools_search_settings_cache($old_value, $value) {
    wp_cache_delete('horsetools_search_settings', 'options');
}
add_action('update_option_horsetools_search_settings', 'horsetools_search_settings_cache', 10, 2);

