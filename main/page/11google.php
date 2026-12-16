<?php 
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_options; ?>
<div class="ht-on">
<label class="nut-hton">
<input class="toggle-checkbox" id="check11" data-target="play11" type="checkbox" name="horsetools_settings[goo]" value="1" <?php checked( true, isset( $horsetools_options['goo'] ) && is_scalar( $horsetools_options['goo'] ) && 1 === (int) $horsetools_options['goo'] ); ?> />
<span class="htder"></span></label>
<label class="ht-on-right" for="check11"><?php esc_html_e( 'ON/OFF', 'horse-tools' ); ?></label>
</div>
<div id="play11" class="ht-card toggle-div">
  <h3><i class="ti ti-login-2"></i> <?php esc_html_e( 'Sign in with Google account', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'goo-log1', __( 'Enable to use', 'horse-tools' ), array(
		'tab'         => 'GOOGLE',
		'section'     => 'Sign in with Google account',
		'description' => __( 'Enable and configure the functions below to enable Google sign-in to work', 'horse-tools' ),
	) ); ?>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-redirect-uri"><?php esc_html_e( 'Authorized redirect URI', 'horse-tools' ); ?></label>
	<input id="ht-main-goo-redirect-uri" class="ht-input-big ht-view-in" type="text" readonly="readonly" value="<?php echo esc_url( admin_url( 'admin-ajax.php?action=horsetools_login_google' ) ); ?>"/>
	</p>
	<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Copy the link below to add it to the Authorized redirect URLs in your Google Developers project', 'horse-tools' ); ?><br>
	<a target="_blank" rel="noopener noreferrer" href="https://console.developers.google.com">Google Developers Console</a>
	</p>
	<h4><?php esc_html_e( 'Registration role options', 'horse-tools' ); ?></h4>
	<p>
	<?php
	$roles        = get_editable_roles();
	$current_role = ( isset( $horsetools_options['goo-role1'] ) && is_scalar( $horsetools_options['goo-role1'] ) ) ? (string) $horsetools_options['goo-role1'] : '';
	echo '<select id="ht-main-goo-role1" name="horsetools_settings[goo-role1]">';
	echo '<option value="">' . esc_html__( 'Default', 'horse-tools' ) . '</option>';
	foreach ( $roles as $role_name => $role_info ) {
		if ( 'administrator' !== $role_name && 'editor' !== $role_name ) {
			$role_label = isset( $role_info['name'] )
				? ( function_exists( 'translate_user_role' ) ? translate_user_role( $role_info['name'] ) : $role_info['name'] )
				: $role_name;
			echo '<option value="' . esc_attr( $role_name ) . '" ' . selected( $current_role, $role_name, false ) . '>' . esc_html( $role_label ) . '</option>';
		}
	}
	echo '</select>';
	?>
	<label class="ht-right-text" for="ht-main-goo-role1"><?php esc_html_e( 'Role', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'You can customize the role of successful registrants, with the default role being "subscriber"', 'horse-tools' ); ?></p>
	<h4><?php esc_html_e( 'Add Google API', 'horse-tools' ); ?></h4>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-log11"><?php esc_html_e( 'Client ID', 'horse-tools' ); ?></label>
	<input id="ht-main-goo-log11" class="ht-input-big" placeholder="<?php esc_attr_e( 'Client ID', 'horse-tools' ); ?>" name="horsetools_settings[goo-log11]" type="text" value="<?php echo ( ! empty( $horsetools_options['goo-log11'] ) && is_scalar( $horsetools_options['goo-log11'] ) ) ? esc_attr( (string) $horsetools_options['goo-log11'] ) : ''; ?>"/>
	</p>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-log12"><?php esc_html_e( 'Client Secret', 'horse-tools' ); ?></label>
	<span style="display:inline-flex;align-items:center;gap:6px;width:100%;max-width:460px;">
		<input id="ht-main-goo-log12" class="ht-input-big" placeholder="<?php esc_attr_e( 'Client Secret', 'horse-tools' ); ?>" name="horsetools_settings[goo-log12]" type="password" autocomplete="new-password" value="<?php echo ( ! empty( $horsetools_options['goo-log12'] ) && is_scalar( $horsetools_options['goo-log12'] ) ) ? esc_attr( (string) $horsetools_options['goo-log12'] ) : ''; ?>"/>
		<button type="button" class="button ht-secret-toggle" style="width:auto;flex-shrink:0;" data-target="ht-main-goo-log12" aria-controls="ht-main-goo-log12" aria-label="<?php esc_attr_e( 'Show or hide secret', 'horse-tools' ); ?>"><i class="ti ti-eye" aria-hidden="true"></i></button>
	</span>
	</p>
	<script>
	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.ht-secret-toggle[data-target="ht-main-goo-log12"]').forEach(function (btn) {
			if (btn.dataset.ready) { return; }
			btn.dataset.ready = '1';
			btn.addEventListener('click', function () {
				var inp = document.getElementById(btn.getAttribute('data-target'));
				if (!inp) { return; }
				var show = (inp.type === 'password');
				inp.type = show ? 'text' : 'password';
				var ic = btn.querySelector('i');
				if (ic) { ic.className = show ? 'ti ti-eye-off' : 'ti ti-eye'; }
			});
		});
	});
	</script>
	<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Retrieve the API Client ID and Client Secret from your Google Developers project and add them to the two fields above', 'horse-tools' ); ?></p>
	
	<h4><?php esc_html_e( 'Display options', 'horse-tools' ); ?></h4>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-shortcode"><?php esc_html_e( 'Shortcode', 'horse-tools' ); ?></label>
	<input id="ht-main-goo-shortcode" class="ht-input-big ht-view-in" type="text" readonly="readonly" value="[google-login]"/>
	</p>
	<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'You can paste the shortcode into the position where you want the login button to appear', 'horse-tools' ); ?></p>
	<?php horsetools_toggle( 'goo-log13', __( 'Display on the default login form', 'horse-tools' ), array(
		'tab'         => 'GOOGLE',
		'section'     => 'Sign in with Google account',
		'description' => __( 'Enable to display the Google login button on the default WordPress login form', 'horse-tools' ),
	) ); ?>

	<?php horsetools_toggle( 'goo-log14', __( 'Display on the WooCommerce login form', 'horse-tools' ), array(
		'tab'         => 'GOOGLE',
		'section'     => 'Sign in with Google account',
		'description' => __( 'Enable to display the Google login button on the WooCommerce login form', 'horse-tools' ),
	) ); ?>
</div>