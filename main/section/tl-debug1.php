<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_debug_options; ?>
			<div class="ht-card">
			  <h3><i class="ti ti-bug-off"></i> <?php _e('Debug settings', 'horse-tools') ?></h3>
				<?php horsetools_toggle( 'debug1', __( 'Enable WP_DEBUG', 'horse-tools' ), array(
					'module'  => 'debug',
					'tab'     => 'DEBUG',
					'section' => 'Debug settings',
				) ); ?>
				<?php horsetools_toggle( 'debug2', __( 'Enable WP_DEBUG_LOG', 'horse-tools' ), array(
					'module'  => 'debug',
					'tab'     => 'DEBUG',
					'section' => 'Debug settings',
				) ); ?>
				<?php horsetools_toggle( 'debug3', __( 'Enable WP_DEBUG_DISPLAY', 'horse-tools' ), array(
					'module'  => 'debug',
					'tab'     => 'DEBUG',
					'section' => 'Debug settings',
				) ); ?>
				<?php
				if (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
				$debug_log_path = function_exists( 'horsetools_debug_log_current' ) ? horsetools_debug_log_current() : WP_CONTENT_DIR . '/debug.log';
				if (file_exists($debug_log_path)) { ?>
						<div>
						<div class="ht-pre-tit"><span></span><span></span><span></span></div>
						<div class="ht-pre-me">
							<a class="delete-debug" href="javascript:void(0)" id="delete-debug"><i class="ti ti-trash"></i> <?php _e('Clear all', 'horse-tools'); ?></a>
							<a class="delete-debug" href="javascript:void(0)" id="load-debug"><i class="ti ti-refresh"></i> <?php _e('Refresh', 'horse-tools'); ?></a>
						</div>
						<div id="delete-debug-not"></div>
						<textarea id="debug-log-content" class="ht-pre"></textarea>
						<script>
						jQuery(document).ready(function($) {
							var htDbgUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
							var htDelNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_nonce_deldebug' ) ); ?>;
							var htGetNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_nonce_getdebug' ) ); ?>;
							var htDbgTxt = {
								cleaned: <?php echo wp_json_encode( __( 'Cleaned the screen', 'horse-tools' ) ); ?>,
								cleanErr: <?php echo wp_json_encode( __( 'Error cannot be cleaned', 'horse-tools' ) ); ?>,
								refreshed: <?php echo wp_json_encode( __( 'Screen refreshed', 'horse-tools' ) ); ?>,
								loadErr: <?php echo wp_json_encode( __( 'Failed to load debug log', 'horse-tools' ) ); ?>
							};
							function setDbgNotice(msg) {
								$('#delete-debug-not').empty().append($('<span></span>').text(msg));
							}
							function loadDebugLog() {
								$.post(htDbgUrl, {
									action: 'horsetools_get_debug_log',
									security: htGetNonce
								}).done(function(response) {
									if (response && response.success) {
										$('#debug-log-content').val($('<textarea></textarea>').html(response.data).text());
									} else if (response && response.data) {
										setDbgNotice(String(response.data));
									}
								}).fail(function() {
									setDbgNotice(htDbgTxt.loadErr);
								});
							}
							$('#delete-debug').on('click', function(e) {
								e.preventDefault();
								$.post(htDbgUrl, {
									action: 'horsetools_clear_debug_log',
									security: htDelNonce
								}).done(function(response) {
									if (response && response.success) {
										setDbgNotice(htDbgTxt.cleaned);
										loadDebugLog();
									} else {
										setDbgNotice(htDbgTxt.cleanErr);
									}
								}).fail(function() {
									setDbgNotice(htDbgTxt.cleanErr);
								});
							});
							$('#load-debug').on('click', function(e) {
								e.preventDefault();
								setDbgNotice(htDbgTxt.refreshed);
								loadDebugLog();
							});
							loadDebugLog();
						});
						</script>
						</div>
						<?php
					} else {
						echo '<div class="ebug">'. __('The debug file does not exist', 'horse-tools') .'</div>';
					}
				} else {
					echo '<div class="ebug">'. __('Debug is not enabled', 'horse-tools') .'</div>';
				}
				?>  
			</div>	
