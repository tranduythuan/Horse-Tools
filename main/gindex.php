<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function horsetools_gindex_options_page() {
	global $horsetools_gindex_options;
	ob_start(); 
	?>
	<div class="wrap ht-wrap">
	<div class="ht-wrap-top">
	</div>
	<div class="ht-wrap2">
	  <div class="ht-box">
		<div class="ht-menu">
			<div class="ht-logo ht-logoquay">
			<a class="ht-logoquaya" href="https://tranduythuan.com/" target="_blank" rel="noopener noreferrer">
			<span><?php horsetools_logo(); ?></span>
			</a>
			</div>
			<button type="button" class="sotab sotab-select" onclick="httab(event, 'tab1')"><i class="ti ti-hand-finger"></i> <?php esc_html_e('INDEX', 'horse-tools'); ?></button>
			<button type="button" class="sotab" onclick="httab(event, 'tab2')"><i class="ti ti-settings"></i> <?php esc_html_e('SETTING', 'horse-tools'); ?></button>
		</div>

		<div class="ht-main">
			<?php 
			if( isset($_GET['settings-updated']) ) { 
				require_once( HORSETOOLS_DIR . 'main/completed.php'); 
			}
			?>
			<form method="post" action="options.php">
			<?php settings_fields('horsetools_gindex_settings_group'); ?> 
			<!-- INDEX -->
			<div class="sotab-box htbox" id="tab1" style="margin-bottom:-60px;">
			<h2><?php _e('INDEX', 'horse-tools'); ?></h2>
			<div class="ht-card">
			  <h3><i class="ti ti-hand-finger"></i> <?php _e('Enter manually', 'horse-tools') ?></h3>
			    
				<?php 
				// bo dem requet tông
				if (is_array($horsetools_gindex_options) || is_object($horsetools_gindex_options)) {
					$count = 0; 
					foreach ($horsetools_gindex_options as $key => $value) {
						if (preg_match('/^json(\d+)$/', $key, $matches)) {
							$count++;
						}
					}
					$data_t = $count * 200;
					$data_i = !empty(get_transient('horsetools_index_count')) ? get_transient('horsetools_index_count') : 0;
					if ($data_i >= $data_t) {
						$data_full = 0;
					} else {
						$data_full = $data_t - $data_i;
					}

					echo '<div class="ht-index-count">';
					echo '<span>'. __('Total:', 'horse-tools') .' '. $data_t .'</span>';
					echo '<span>'. __('Use:', 'horse-tools') .' '. $data_i .'</span>';
					echo '<span>'. __('Still:', 'horse-tools') .' '. $data_full .'</span>';
					echo '</div>';
				}
				?>
				<textarea style="height:500px" class="ht-code-textarea" name="horsetools_gindex_settings[url]" placeholder="<?php esc_attr_e('Enter the url', 'horse-tools'); ?>"></textarea>
				<div class="ht-index-nut">
					<span class="index-action" data-action="update"><i class="ti ti-player-play"></i> <?php _e('INDEX', 'horse-tools'); ?></span>
					<span class="index-action" data-action="delete"><i class="ti ti-trash"></i> <?php _e('DEL', 'horse-tools'); ?></span>
					<span class="index-action-check" ><i class="ti ti-circle-check"></i> <?php _e('CHECK', 'horse-tools'); ?></span>
				</div>
				<div class="emed" style="display:none"><div class="ht-sload"></div> <?php _e('Please wait', 'horse-tools'); ?></div>
				<div id="index-bao"></div>
			</div>	
			</div>
			<!-- SETTING -->
			<div class="sotab-box htbox" id="tab2" style="display:none">
			<h2><?php _e('SETTING', 'horse-tools'); ?></h2>
			<div class="ht-card">
			  <h3><i class="ti ti-settings"></i> <?php _e('Configure Google index API', 'horse-tools') ?></h3>
				<?php 
				$args = array(
				'public'   => true,
				);
				$post_types = get_post_types($args, 'objects'); 
				foreach ($post_types as $post_type_object) {
					if ($post_type_object->name == 'attachment') {
						continue;
					}
					$pt_id = 'ht-legacy-gindex-pt-' . sanitize_key($post_type_object->name);
					?>
					<p>
					<label class="nut-switch">
						<input id="<?php echo esc_attr($pt_id); ?>" type="checkbox" name="horsetools_gindex_settings[posttype][]" value="<?php echo esc_attr($post_type_object->name); ?>" <?php if (isset($horsetools_gindex_options['posttype']) && is_array($horsetools_gindex_options['posttype']) && in_array($post_type_object->name, $horsetools_gindex_options['posttype'], true)) echo 'checked="checked"'; ?> />
						<span class="slider"></span>
					</label>
					<label class="ht-label-right" for="<?php echo esc_attr($pt_id); ?>"><?php echo esc_html( isset( $post_type_object->labels->name ) ? $post_type_object->labels->name : ( isset( $post_type_object->name ) ? $post_type_object->name : '' ) ); ?></label>
					</p>
					<?php
				}
				?>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e('The "Index Now" link will be added in the custom post management section to allow quick index submission', 'horse-tools'); ?></p>
				<h4><?php esc_html_e('Add Google json code', 'horse-tools'); ?></h4>
				<div id="sortable-list">
				<div data-id="1" class="ui-state-default ht-button-grid">
				<textarea style="height:200px" class="ht-code-textarea" name="horsetools_gindex_settings[json1]" placeholder="<?php esc_attr_e('Enter json', 'horse-tools'); ?>"><?php if(!empty($horsetools_gindex_options['json1']) && is_scalar($horsetools_gindex_options['json1'])){echo esc_textarea($horsetools_gindex_options['json1']);} ?></textarea>
				</div>
				<?php
				if (is_array($horsetools_gindex_options) || is_object($horsetools_gindex_options)) {
					foreach ($horsetools_gindex_options as $key => $value) {
						if (preg_match('/^json(\d+)$/', (string) $key, $matches) && $matches[1] != 1) {
							$n = (int) $matches[1];
							$val = (isset($horsetools_gindex_options['json' . $n]) && is_scalar($horsetools_gindex_options['json' . $n])) ? (string) $horsetools_gindex_options['json' . $n] : '';
							echo '<div data-id="' . $n . '" class="ui-state-default ht-button-grid">';
							echo '<textarea style="height:200px" class="ht-code-textarea" placeholder="'. esc_attr__('Enter json', 'horse-tools') .'" name="horsetools_gindex_settings[json' . $n . ']">' . esc_textarea($val) . '</textarea>';
							echo '<button type="button" class="ht-chatx" aria-label="' . esc_attr__('Remove', 'horse-tools') . '" style="display:flex;align-items:center;justify-content:center;position:absolute;right:-5px;top:-5px;background:#ff4444;width:20px;height:20px;color:#fff;border-radius:100%;cursor:pointer;border:0;padding:0;line-height:1;">&#x2715;</button>';
							echo '</div>';
						}
					}
				}
				?>
				</div>
				<button type="button" id="ht-chatmore" style="border:0;font:inherit;color:inherit;"><i class="ti ti-plus" aria-hidden="true"></i> <?php esc_html_e('Add json', 'horse-tools'); ?></button>
			</div>
			<div class="ht-submit">
				<button type="submit"><i class="ti ti-device-floppy"></i> <?php _e('SAVE CONTENT', 'horse-tools'); ?></button>
			</div>
			</div>
			</form>
		</div>
	  </div>
      <div class="ht-sidebar">
	  </div>
	</div>	
	</div>
	<script>
        jQuery(document).ready(function($) {
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nowNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_index_now_nonce' ) ); ?>;
			var statusNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_index_status_nonce' ) ); ?>;
			var jsonPlaceholder = <?php echo wp_json_encode( __( 'Enter json', 'horse-tools' ) ); ?>;
			var removeLabel = <?php echo wp_json_encode( __( 'Remove', 'horse-tools' ) ); ?>;
			// index now and del index
			$('.index-action').click(function() {
				var raw = $('textarea[name="horsetools_gindex_settings[url]"]').val() || '';
				var links = raw.split('\n').map(function(l) { return l.trim(); }).filter(function(l) { return l.length > 0; });
				if (!links.length) { $('.emed').hide(); return; }
				$('.emed').show();
				var ajax_action = $(this).data('action');
				idexnowRequest(ajax_action, links.join('\n'));
			});
			function idexnowRequest(action, url) {
				var data = {
					action: 'horsetools_index_now_ajax',
					url: url,
					ajax_action: action,
					ajax_nonce: nowNonce
				};
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: data,
					success: function(response) {
						$('#index-bao').prepend(response);
						$('#index-bao').addClass('index-bao1');
					},
					error: function(xhr) {
						console.error(xhr.responseText);
					},
					complete: function() {
						$('.emed').hide();
					}
				});
			}
			// index status
			$('.index-action-check').click(function() {
				var raw = $('textarea[name="horsetools_gindex_settings[url]"]').val() || '';
				var links = raw.split('\n').map(function(l) { return l.trim(); }).filter(function(l) { return l.length > 0; });
				if (!links.length) { $('.emed').hide(); return; }
				$('.emed').show();
				indexstatusRequest(links.join('\n'));
			});
			function indexstatusRequest(url) {
				var data = {
					action: 'horsetools_index_status_ajax',
					url: url,
					ajax_nonce: statusNonce
				};
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: data,
					success: function(response) {
						$('#index-bao').prepend(response);
						$('#index-bao').addClass('index-bao2');
					},
					error: function(xhr) {
						console.error(xhr.responseText);
					},
					complete: function() {
						$('.emed').hide();
					}
				});
			}
			// them json
			$('#ht-chatmore').click(function() {
				var maxId = 0;
				$('#sortable-list .ui-state-default').each(function() {
					var id = parseInt($(this).attr('data-id'), 10) || 0;
					if (id > maxId) { maxId = id; }
				});
				var count = maxId + 1;
				var $newDiv = $('<div>', { 'data-id': count, 'class': 'ui-state-default ht-button-grid' });
				$newDiv.append($('<textarea>', { 'style': 'height:200px', 'class': 'ht-code-textarea', 'placeholder': jsonPlaceholder, 'name': 'horsetools_gindex_settings[json' + count + ']' }));
				$newDiv.append($('<button>', { 'type': 'button', 'class': 'ht-chatx', 'aria-label': removeLabel, 'style': 'display:flex;align-items:center;justify-content:center;position:absolute;right:-5px;top:-5px;background:#ff4444;width:20px;height:20px;color:#fff;border-radius:100%;cursor:pointer;border:0;padding:0;line-height:1;' }).text('\u2715'));
				$('#sortable-list').append($newDiv);
			});
			$('#sortable-list').on('click', '.ht-chatx', function() {
				$(this).parent('.ui-state-default').remove();
			});
		});
	</script>
	<?php
	// style horsetools
	require_once( HORSETOOLS_DIR . 'main/style.php');
	echo ob_get_clean();
}
function horsetools_gindex_options_link() {
	add_submenu_page ('horsetools-options', 'Index', '<i class="ti ti-hand-finger" style="width:20px;"></i> '. __('Index now', 'horse-tools'), 'manage_options', 'horsetools-gindex-options', 'horsetools_gindex_options_page');
}
// Menu removed in 1.2.73: now the "Index now" tab on the SEO screen.
// add_action('admin_menu', 'horsetools_gindex_options_link');
function horsetools_gindex_register_settings() {
	register_setting( 'horsetools_gindex_settings_group', 'horsetools_gindex_settings', array( 'sanitize_callback' => 'horsetools_sanitize_gindex' ) );
}
add_action('admin_init', 'horsetools_gindex_register_settings');
// clear cache
function horsetools_gindex_settings_cache($old_value, $value) {
    wp_cache_delete('horsetools_gindex_settings', 'options');
}
add_action('update_option_horsetools_gindex_settings', 'horsetools_gindex_settings_cache', 10, 2);

