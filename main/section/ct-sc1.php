<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_shortcode_options; ?>
			<div class="ht-card">
			  <h3><i class="ti ti-lock"></i> <?php esc_html_e( 'Shortcode content visible only to group of users', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'shortcode-s1', __( 'Enable shortcode lock', 'horse-tools' ), array(
					'module'  => 'shortcode',
					'tab'     => 'LOCKVIP',
					'section' => 'Shortcode content visible only to group of users',
				) ); ?>
				<?php
				$roles    = get_editable_roles();
				$cur_role = ( isset( $horsetools_shortcode_options['shortcode-s11'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s11'] ) ) ? (string) $horsetools_shortcode_options['shortcode-s11'] : '';
				echo '<select name="horsetools_shortcode_settings[shortcode-s11]">';
				echo '<option value="">' . esc_html__( 'Default', 'horse-tools' ) . '</option>';
				foreach ( $roles as $role_name => $role_info ) {
					// All roles selectable; horsetools_user_meets_role() ranks them.
					echo '<option value="' . esc_attr( $role_name ) . '" ' . selected( $cur_role, $role_name, false ) . '>' . esc_html( $role_name ) . '</option>';
				}
				echo '</select>';
				?>
				<label class="ht-right-text"><?php esc_html_e( 'Role', 'horse-tools' ); ?></label>
				<p>
				<textarea style="height:100px;" class="ht-code-textarea" name="horsetools_shortcode_settings[shortcode-s12]" placeholder="<?php esc_attr_e( 'Enter note content', 'horse-tools' ); ?>"><?php if ( ! empty( $horsetools_shortcode_options['shortcode-s12'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s12'] ) ) { echo esc_textarea( (string) $horsetools_shortcode_options['shortcode-s12'] ); } ?></textarea>
				</p>
				<input class="ht-input-big ht-view-in" type="text" value="<?php echo esc_attr( '[vip] ' . __( 'Content to be hidden', 'horse-tools' ) . ' [/vip]' ); ?>"/>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'This shortcode allows you to lock any content, and only the selected group of logged-in users can view it', 'horse-tools' ); ?></p>
			</div>
