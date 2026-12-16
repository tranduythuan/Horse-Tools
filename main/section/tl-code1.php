<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_code_options;
// Set in the body of the screen this section came from.
$htnote = '<div class="htnotecode"><span><i class="ti ti-arrow-left"></i> ' . esc_html__('Ctrl-Z, Cmd-Z: Undo', 'horse-tools') . '</span><span><i class="ti ti-arrow-right"></i> ' . esc_html__('Ctrl-Y, Cmd-Y: Redo', 'horse-tools') . '</span> <span><i class="ti ti-search"></i> ' . esc_html__('Ctrl-F, Cmd-F: Find', 'horse-tools') . '</span><span><i class="ti ti-filter"></i> ' . esc_html__('Ctrl-H, Cmd-H: Replace', 'horse-tools') . '</span></div>';
?>
			<div class="ht-card">
			  <h3><i class="ti ti-code"></i> <?php _e('Add CSS to your website', 'horse-tools') ?></h3>
				<?php echo $htnote; ?>
				<p>
				<textarea class="ht-code-textarea ht-dev" name="horsetools_code_settings[code1]" placeholder="<?php esc_attr_e('Enter CSS here', 'horse-tools'); ?>"><?php if(!empty($horsetools_code_options['code1']) && is_scalar($horsetools_code_options['code1'])){echo esc_textarea($horsetools_code_options['code1']);} ?></textarea>
				</p>
			  <h3><i class="ti ti-code"></i> <?php _e('Add CSS for tablet size', 'horse-tools') ?></h3>
				<?php echo $htnote; ?>
				<p>
				<textarea class="ht-code-textarea ht-dev" name="horsetools_code_settings[code11]" placeholder="<?php esc_attr_e('Enter CSS here', 'horse-tools'); ?>"><?php if(!empty($horsetools_code_options['code11']) && is_scalar($horsetools_code_options['code11'])){echo esc_textarea($horsetools_code_options['code11']);} ?></textarea>
				</p>
			  <h3><i class="ti ti-code"></i> <?php _e('Add CSS for mobile size', 'horse-tools') ?></h3>
				<?php echo $htnote; ?>
				<p>
				<textarea class="ht-code-textarea ht-dev" name="horsetools_code_settings[code12]" placeholder="<?php esc_attr_e('Enter CSS here', 'horse-tools'); ?>"><?php if(!empty($horsetools_code_options['code12']) && is_scalar($horsetools_code_options['code12'])){echo esc_textarea($horsetools_code_options['code12']);} ?></textarea>
				</p>
			</div>	
