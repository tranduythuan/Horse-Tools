<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_options; ?>
<h3><i class="ti ti-login-2"></i> <?php esc_html_e( 'Block login spam with Google reCAPTCHA', 'horse-tools' ); ?></h3>
	<p>
	<?php
	$styles  = array( 'None', 'V2', 'V3' );
	$current = ( isset( $horsetools_options['goo-cap1'] ) && is_scalar( $horsetools_options['goo-cap1'] ) ) ? (string) $horsetools_options['goo-cap1'] : 'None';
	?>
	<select id="ht-main-goo-cap1" name="horsetools_settings[goo-cap1]">
	<?php foreach ( $styles as $style ) : ?>
		<option value="<?php echo esc_attr( $style ); ?>" <?php selected( $current, $style ); ?>><?php echo esc_html( $style ); ?></option>
	<?php endforeach; ?>
	</select>
	<label class="ht-right-text" for="ht-main-goo-cap1"><?php esc_html_e( 'Off / select', 'horse-tools' ); ?></label>
	</p>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-cap11"><?php esc_html_e( 'Site key', 'horse-tools' ); ?></label>
	<input id="ht-main-goo-cap11" class="ht-input-big" placeholder="<?php esc_attr_e( 'Site key', 'horse-tools' ); ?>" name="horsetools_settings[goo-cap11]" type="text" value="<?php echo ( ! empty( $horsetools_options['goo-cap11'] ) && is_scalar( $horsetools_options['goo-cap11'] ) ) ? esc_attr( (string) $horsetools_options['goo-cap11'] ) : ''; ?>"/>
	</p>
	<p class="ht-field">
	<label class="ht-field-label" for="ht-main-goo-cap12"><?php esc_html_e( 'Secret key', 'horse-tools' ); ?></label>
	<span style="display:inline-flex;align-items:center;gap:6px;width:100%;max-width:460px;">
		<input id="ht-main-goo-cap12" class="ht-input-big" placeholder="<?php esc_attr_e( 'Secret key', 'horse-tools' ); ?>" name="horsetools_settings[goo-cap12]" type="password" autocomplete="new-password" value="<?php echo ( ! empty( $horsetools_options['goo-cap12'] ) && is_scalar( $horsetools_options['goo-cap12'] ) ) ? esc_attr( (string) $horsetools_options['goo-cap12'] ) : ''; ?>"/>
		<button type="button" class="button ht-secret-toggle" style="width:auto;flex-shrink:0;" data-target="ht-main-goo-cap12" aria-controls="ht-main-goo-cap12" aria-label="<?php esc_attr_e( 'Show or hide secret', 'horse-tools' ); ?>"><i class="ti ti-eye" aria-hidden="true"></i></button>
	</span>
	</p>
	<?php horsetools_input( 'goo-cap13', __( 'v3 score threshold (0 – 1)', 'horse-tools' ), array(
		'tab'         => 'GOOGLE',
		'section'     => 'Block login spam with Google reCAPTCHA',
		'type'        => 'number',
		'class'       => 'ht-input-small',
		'placeholder' => '0.5',
		'min'         => '0',
		'max'         => '1',
		'step'        => '0.05',
	) ); ?>
	<p>
	<button type="button" class="button" id="ht-cap-check" style="width:auto;" data-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_cap_check' ) ); ?>">
		<?php esc_html_e( 'Test these keys against Google', 'horse-tools' ); ?>
	</button>
	<span id="ht-cap-out" style="margin-left:10px"></span>
	</p>
	<p class="ht-note"><i class="ti ti-alert-triangle"></i>
	<?php esc_html_e( 'A v2 key and a v3 key look identical and are not interchangeable. Put a v2 key in the box while the dropdown says V3 and Google refuses to load the widget, so the token is never produced and every login is rejected — which reaches whoever is trying to sign in as “wrong password”. Press the button above after changing a key; it asks Google directly.', 'horse-tools' ); ?>
	</p>

	<script>
	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.ht-secret-toggle[data-target="ht-main-goo-cap12"]').forEach(function (btn) {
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
		var b = document.getElementById('ht-cap-check');
		var o = document.getElementById('ht-cap-out');
		if (!b || !o) { return; }
		var errFallback = <?php echo wp_json_encode( __( 'The request itself failed.', 'horse-tools' ) ); ?>;
		b.addEventListener('click', function () {
			var f = function (n) { var e = document.querySelector('[name="horsetools_settings[' + n + ']"]'); return e ? e.value : ''; };
			b.disabled = true;
			o.textContent = <?php echo wp_json_encode( __( 'Asking Google…', 'horse-tools' ) ); ?>;
			o.style.color = '';
			// The values in the boxes, not the saved ones — so a key can be checked
			// before it is committed to a live login screen.
			fetch(ajaxurl, {
				method: 'POST', credentials: 'same-origin',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: 'action=horsetools_cap_check&nonce=' + encodeURIComponent(b.dataset.nonce)
					+ '&mode=' + encodeURIComponent(f('goo-cap1'))
					+ '&site=' + encodeURIComponent(f('goo-cap11'))
					+ '&secret=' + encodeURIComponent(f('goo-cap12'))
			})
			.then(function (r) { return r.text().then(function (t) { try { return {ok: r.ok, json: JSON.parse(t)}; } catch (e) { return {ok: false, json: null}; } }); })
			.then(function (p) {
				var j = p.json;
				o.textContent = (j && j.data && j.data.message) ? j.data.message : errFallback;
				o.style.color = (p.ok && j && j.success) ? '#2e9e5b' : '#c0392b';
				b.disabled = false;
			})
			.catch(function () {
				o.textContent = errFallback;
				o.style.color = '#c0392b';
				b.disabled = false;
			});
		});
	});
	</script>

	<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Retrieve the Site Key and Secret Key from your Google reCAPTCHA project and add them to the two fields above', 'horse-tools' ); ?><br>
	<?php esc_html_e( 'The score threshold applies to reCAPTCHA v3 only. Google returns 1.0 for traffic it is confident is human and 0.0 for traffic it is confident is a bot; 0.5 is the recommended starting point. Raise it to block more aggressively, lower it if real visitors are being turned away.', 'horse-tools' ); ?><br>
	<?php esc_html_e( 'If the Secret key is empty the check is skipped entirely rather than rejecting every login.', 'horse-tools' ); ?><br>
	<a target="_blank" rel="noopener noreferrer" href="https://www.google.com/recaptcha">Google reCAPTCHA</a>
	</p>
