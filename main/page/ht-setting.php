<?php 
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_options; ?>
  <h3><i class="ti ti-bomb" aria-hidden="true"></i> <?php esc_html_e( 'Advanced settings', 'horse-tools' ); ?></h3>
	<!-- horsetools 1 -->
	<?php horsetools_toggle( 'horsetools1', __( 'Hide Admin account from profile page', 'horse-tools' ), array(
		'tab'     => 'SETTING',
		'section' => 'Advanced settings',
	) ); ?>
	<p>
	<?php
	$horseadmins = horsetools_get_admin_users();
	echo '<select id="horsetools11" name="horsetools_settings[horsetools11]">';
	echo '<option value="">' . esc_html__( 'Do not select', 'horse-tools' ) . '</option>';
	$cur_admin11 = ( isset( $horsetools_options['horsetools11'] ) && is_scalar( $horsetools_options['horsetools11'] ) ) ? (string) $horsetools_options['horsetools11'] : '';
	foreach ( $horseadmins as $admin ) {
		$selected = selected( $cur_admin11, (string) $admin->ID, false );
		echo '<option value="' . esc_attr( $admin->ID ) . '" ' . $selected . '>' . esc_html( $admin->display_name ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput -- selected() returns static HTML attribute
	}
	echo '</select>';
	?>
	<label class="ht-right-text" for="horsetools11"><?php esc_html_e( 'Select admin', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'If you want to hide a specific Administrator account, select the user', 'horse-tools' ); ?></p>
	<!-- horsetools 1 -->
	<?php horsetools_toggle( 'horsetools2', __( 'Limit Horse Tools display', 'horse-tools' ), array(
		'tab'     => 'SETTING',
		'section' => 'Advanced settings',
	) ); ?>
	<p>
	<?php
	echo '<select id="horsetools21" name="horsetools_settings[horsetools21]">';
	echo '<option value="">' . esc_html__( 'Do not select', 'horse-tools' ) . '</option>';
	$cur_admin21 = ( isset( $horsetools_options['horsetools21'] ) && is_scalar( $horsetools_options['horsetools21'] ) ) ? (string) $horsetools_options['horsetools21'] : '';
	foreach ( $horseadmins as $admin ) {
		$selected = selected( $cur_admin21, (string) $admin->ID, false );
		echo '<option value="' . esc_attr( $admin->ID ) . '" ' . $selected . '>' . esc_html( $admin->display_name ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput -- selected() returns static HTML attribute
	}
	echo '</select>';
	?>
	<label class="ht-right-text" for="horsetools21"><?php esc_html_e( 'Select admin', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'This feature allows you to only display Horse Tools to a specific Admin account', 'horse-tools' ); ?><br>
	<b><?php esc_html_e( 'Delete settings:', 'horse-tools' ); ?>
	<a href="<?php echo esc_url( wp_nonce_url( admin_url( '?del=adminhorsetools' ), 'horsetools_del_hidden_admin' ) ); ?>"><?php esc_html_e( 'Reset this setting', 'horse-tools' ); ?></a></b>
	</p>
  <h3><i class="ti ti-eye-off" aria-hidden="true"></i> <?php esc_html_e( 'Hide Horse Tools', 'horse-tools' ); ?></h3>
	<!-- tool hiden 1 -->
	<?php horsetools_toggle( 'horsetools3', __( 'Hide Horse Tools', 'horse-tools' ), array(
		'tab'     => 'SETTING',
		'section' => 'Hide Horse Tools',
	) ); ?>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'You can hide Horse Tools from the WP menu, but you can still access it through the link. This will hide Horse Tools for all accounts', 'horse-tools' ); ?><br>
	<b><?php echo esc_url( admin_url( '/admin.php?page=horsetools-options' ) ); ?></b>
	</p>
  <h3><i class="ti ti-eye-off" aria-hidden="true"></i> <?php esc_html_e( 'Hide plugins from the manager', 'horse-tools' ); ?></h3>
	<!-- tool hiden 2 -->
	<?php
	$all_plugins = function_exists( 'get_plugins' ) ? get_plugins() : array();
	foreach ( $all_plugins as $plugin_path => $plugin_info ) {
		$hp_key    = 'horsetools-hp-' . md5( $plugin_path );
		$is_hidden = ! empty( $horsetools_options[ $hp_key ] );
		?>
		<p>
			<label class="nut-switch">
				<input id="<?php echo esc_attr( $hp_key ); ?>" type="checkbox" name="horsetools_settings[<?php echo esc_attr( $hp_key ); ?>]" value="1" <?php checked( $is_hidden ); ?> />
				<span class="slider" aria-hidden="true"></span>
			</label>
			<label class="ht-label-right" for="<?php echo esc_attr( $hp_key ); ?>"><?php echo esc_html( $plugin_info['Name'] ); ?></label>
		</p>
	<?php } ?>
	<p class="ht-note"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'This feature will hide the plugin you want from the plugin management page', 'horse-tools' ); ?>
	</p>
  <h3><i class="ti ti-language" aria-hidden="true"></i> <?php esc_html_e( 'Display language settings', 'horse-tools' ); ?></h3>
	<p>
	<?php
	$lang_options = function_exists( 'horsetools_language_options' )
		? horsetools_language_options()
		: array(
			'Automatic' => array( 'locale' => null, 'label' => __( 'Automatic', 'horse-tools' ) ),
			'English'   => array( 'locale' => 'en_US', 'label' => 'English' ),
			'Việt Nam'  => array( 'locale' => 'vi', 'label' => 'Tiếng Việt (Việt Nam)' ),
			'Indonesia' => array( 'locale' => 'id_ID', 'label' => 'Bahasa Indonesia (Indonesia)' ),
		);
	$current_lang = ( is_array( $horsetools_options ) && ! empty( $horsetools_options['lang'] ) && is_scalar( $horsetools_options['lang'] ) )
		? (string) $horsetools_options['lang'] : 'Automatic';
	$lang_aliases = array( 'vi' => 'Việt Nam', 'id_ID' => 'Indonesia', 'en_US' => 'English' );
	if ( isset( $lang_aliases[ $current_lang ] ) ) {
		$current_lang = $lang_aliases[ $current_lang ];
	}
	?>
	<select id="horsetools-lang" name="horsetools_settings[lang]">
	<?php foreach ( $lang_options as $lang_value => $lang_meta ) { ?>
	<option value="<?php echo esc_attr( $lang_value ); ?>" <?php selected( $current_lang, $lang_value ); ?>><?php echo esc_html( $lang_meta['label'] ); ?></option>
	<?php } ?>
	</select>
	<label class="ht-right-text" for="horsetools-lang"><?php esc_html_e( 'Language', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-note"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'If you dont want to automatically switch the language based on WordPress context, please select the language you prefer', 'horse-tools' ); ?>
	</p>
  <h3><i class="ti ti-palette" aria-hidden="true"></i> <?php esc_html_e( 'Customize display', 'horse-tools' ); ?></h3>
	<?php
	$current_skin = ( ! empty( $horsetools_options['horsetools5'] ) && is_scalar( $horsetools_options['horsetools5'] ) ) ? (string) $horsetools_options['horsetools5'] : 'Default';
	if ( 'Black' === $current_skin ) {
		$current_skin = 'Dark';
	}
	?>
	<div id="ht-imgstyle" class="ht-imgstyle" role="radiogroup" aria-label="<?php esc_attr_e( 'Customize display', 'horse-tools' ); ?>" style="max-width: 520px; grid-template-columns: repeat(3, 1fr); gap: 15px;">
		<div style="text-align: center;">
			<img src="<?php echo esc_url( HORSETOOLS_URL . 'img/style/1.jpg' ); ?>" alt="<?php esc_attr_e( 'Gold & Warm Charcoal', 'horse-tools' ); ?>" data-value="Default" tabindex="0" role="radio" aria-checked="<?php echo 'Default' === $current_skin ? 'true' : 'false'; ?>" class="<?php if ( 'Default' === $current_skin ) echo 'selected'; ?>" style="cursor:pointer;" />
			<p style="margin: 6px 0 0; font-size: 13px; font-weight: 500;"><?php esc_html_e( 'Gold & Warm Charcoal', 'horse-tools' ); ?></p>
		</div>
		<div style="text-align: center;">
			<img src="<?php echo esc_url( HORSETOOLS_URL . 'img/style/2.jpg' ); ?>" alt="<?php esc_attr_e( 'WordPress Native', 'horse-tools' ); ?>" data-value="WordPress" tabindex="0" role="radio" aria-checked="<?php echo 'WordPress' === $current_skin ? 'true' : 'false'; ?>" class="<?php if ( 'WordPress' === $current_skin ) echo 'selected'; ?>" style="cursor:pointer;" />
			<p style="margin: 6px 0 0; font-size: 13px; font-weight: 500;"><?php esc_html_e( 'WordPress Native', 'horse-tools' ); ?></p>
		</div>
		<div style="text-align: center;">
			<img src="<?php echo esc_url( HORSETOOLS_URL . 'img/style/5.jpg' ); ?>" alt="<?php esc_attr_e( 'Dark Mode', 'horse-tools' ); ?>" data-value="Dark" tabindex="0" role="radio" aria-checked="<?php echo 'Dark' === $current_skin ? 'true' : 'false'; ?>" class="<?php if ( 'Dark' === $current_skin ) echo 'selected'; ?>" style="cursor:pointer;" />
			<p style="margin: 6px 0 0; font-size: 13px; font-weight: 500;"><?php esc_html_e( 'Dark Mode', 'horse-tools' ); ?></p>
		</div>
	</div>
	<input type="hidden" name="horsetools_settings[horsetools5]" id="horsetools5" value="<?php echo esc_attr( $current_skin ); ?>" />
	<script>
		// Clicking a thumbnail used to POST the entire form and reload the page
		// immediately, with nothing telling the user anything had been saved.
		// It now only updates the hidden field and fires a change event, so the
		// unsaved-changes bar notices and the user saves when they mean to.
		// Setting .value from script does not fire change on its own, which is
		// why the dispatch is explicit.
		document.addEventListener("DOMContentLoaded", function() {
			var field = document.getElementById('horsetools5');
			var imgStyles = document.querySelectorAll('#ht-imgstyle img');
			function selectSkin(img) {
				var selectedStyle = img.getAttribute('data-value');
				if (field) {
					field.value = selectedStyle;
					field.dispatchEvent(new Event('change', { bubbles: true }));
				}
				imgStyles.forEach(function(other) {
					other.classList.remove('selected');
					other.setAttribute('aria-checked', 'false');
				});
				img.classList.add('selected');
				img.setAttribute('aria-checked', 'true');
			}
			imgStyles.forEach(function(img) {
				img.addEventListener('click', function() { selectSkin(this); });
				img.addEventListener('keydown', function(e) {
					if ('Enter' === e.key || ' ' === e.key) {
						e.preventDefault();
						selectSkin(this);
					}
				});
			});
		});
	</script>
	<p class="ht-note"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'Choose display interface according to your preference', 'horse-tools' ); ?>
	</p>
	<p>
	<input class="ht-input-big" placeholder="<?php esc_attr_e( 'Enter name', 'horse-tools' ); ?>" name="horsetools_settings[horsetools6]" type="text" value="<?php echo ( ! empty( $horsetools_options['horsetools6'] ) && is_scalar( $horsetools_options['horsetools6'] ) ) ? esc_attr( (string) $horsetools_options['horsetools6'] ) : ''; ?>"/>
	</p>
	<p>
	<?php
	$styles = array( 'icon 1', 'icon 2', 'icon 3', 'icon 4', 'icon 5', 'icon 6' );
	$cur_ico61 = ( isset( $horsetools_options['horsetools61'] ) && is_scalar( $horsetools_options['horsetools61'] ) ) ? (string) $horsetools_options['horsetools61'] : '';
	?>
	<select id="horsetools61" name="horsetools_settings[horsetools61]">
	<?php foreach ( $styles as $style ) { ?>
	<option value="<?php echo esc_attr( $style ); ?>" <?php selected( $cur_ico61, $style ); ?>><?php echo esc_html( $style ); ?></option>
	<?php } ?>
	</select>
	<label class="ht-right-text" for="horsetools61"><?php esc_html_e( 'Icon', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-note"><i class="ti ti-bulb" aria-hidden="true"></i> <?php esc_html_e( 'Change display name and icon to your preference', 'horse-tools' ); ?>
	</p>
	