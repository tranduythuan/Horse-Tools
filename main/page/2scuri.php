<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_options; ?>
<div class="ht-on">
<label class="nut-hton">
<input class="toggle-checkbox" id="check2" data-target="play2" type="checkbox" name="horsetools_settings[scuri]" value="1" <?php checked( true, isset( $horsetools_options['scuri'] ) && is_scalar( $horsetools_options['scuri'] ) && 1 === (int) $horsetools_options['scuri'] ); ?> />
<span class="htder"></span></label>
<label class="ht-on-right" for="check2"><?php esc_html_e( 'ON/OFF', 'horse-tools' ); ?></label>
</div>
<div id="play2" class="ht-card toggle-div">

  <h3><i class="ti ti-user-shield"></i> <?php esc_html_e( 'Limit login attempts', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-login1', __( 'Lock out repeated failed logins', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Limit login attempts',
		'description' => __( 'After too many failed logins from the same address, block further attempts for a while. This is the real defence against password guessing.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_input( 'scuri-login-max', __( 'Attempts before lockout', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Limit login attempts',
		'type'        => 'number',
		'class'       => 'ht-input-small',
		'placeholder' => '5',
		'min'         => '1',
		'max'         => '50',
		'parent'      => 'scuri-login1',
	) ); ?>
	<?php horsetools_input( 'scuri-login-mins', __( 'Lockout length', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Limit login attempts',
		'type'        => 'number',
		'class'       => 'ht-input-small',
		'placeholder' => '15',
		'min'         => '1',
		'max'         => '999',
		'parent'      => 'scuri-login1',
	) ); ?>
	<?php
	global $horsetools_options;
	$ht_lock_unit  = ( isset( $horsetools_options['scuri-login-unit'] ) && is_scalar( $horsetools_options['scuri-login-unit'] ) ) ? (string) $horsetools_options['scuri-login-unit'] : 'minutes';
	$ht_lock_units = array( 'minutes' => __( 'Minute(s)', 'horse-tools' ), 'hours' => __( 'Hour(s)', 'horse-tools' ), 'days' => __( 'Day(s)', 'horse-tools' ) );
	?>
	<p class="ht-field" data-ht-parent="ht-main-scuri-login1">
		<select id="ht-main-scuri-login-unit" name="horsetools_settings[scuri-login-unit]">
			<?php foreach ( $ht_lock_units as $k => $v ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $ht_lock_unit, $k, false ) . '>' . esc_html( $v ) . '</option>'; } ?>
		</select>
		<label class="ht-right-text" for="ht-main-scuri-login-unit"><?php esc_html_e( 'Lockout time unit', 'horse-tools' ); ?></label>
	</p>
	<?php horsetools_toggle( 'scuri-login-mail', __( 'Email me when an address is locked out', 'horse-tools' ), array(
		'tab'     => 'SECURITY',
		'section' => 'Limit login attempts',
		'parent'  => 'scuri-login1',
	) ); ?>
	<?php horsetools_toggle( 'scuri-login-proxy', __( 'Site is behind Cloudflare or a proxy (use the real visitor IP)', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Limit login attempts',
		'parent'      => 'scuri-login1',
		'description' => __( 'By default the lockout counts the direct connection IP, which cannot be faked. Only turn this on if your site is reachable ONLY through Cloudflare or a proxy — it then reads the real visitor IP from the proxy header (CF-Connecting-IP / X-Forwarded-For). Do NOT enable it on a normally-hosted site: those headers can be forged, letting an attacker dodge the lockout or get an innocent visitor locked out.', 'horse-tools' ),
	) ); ?>

	<p class="ht-field" data-ht-parent="ht-main-scuri-login1">
		<button type="button" id="ht-lla-reset" class="ht-priv-btn" style="width:auto;display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid #e0a800;color:#8a5a00;padding:8px 14px;border-radius:8px;cursor:pointer;font-size:13px" data-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_lla' ) ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"><i class="ti ti-lock-open"></i> <?php esc_html_e( 'Reset all login lockouts now', 'horse-tools' ); ?></button>
		<span id="ht-lla-reset-msg" style="margin-left:8px;font-size:13px"></span>
	</p>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Locked yourself out? Log in from a different network (e.g. your phone on mobile data = a different IP), then click the button above to clear all lockouts — or just wait for the lockout time to pass. As a last resort, disable the plugin by renaming its folder via FTP.', 'horse-tools' ); ?></p>
	<script>
	(function(){
		var b=document.getElementById('ht-lla-reset'); if(!b||b.dataset.ready){return;} b.dataset.ready='1';
		var msg=document.getElementById('ht-lla-reset-msg');
		var okMsg=<?php echo wp_json_encode( __( 'Cleared all lockouts.', 'horse-tools' ) ); ?>;
		var errMsg=<?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>;
		b.addEventListener('click', function(){
			b.disabled=true;
			var body='action=horsetools_lla_reset&nonce='+encodeURIComponent(b.dataset.nonce);
			fetch(b.dataset.ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body})
				.then(function(r){ return r.text().then(function(t){ try { return {ok:r.ok, json:JSON.parse(t)}; } catch(e) { return {ok:false, json:null}; } }); })
				.then(function(p){
					b.disabled=false;
					var res=p.json;
					if(msg){
						if(p.ok && res && res.success){
							msg.textContent=okMsg;
							msg.style.color='#2e9e5b';
						}else{
							msg.textContent=(res&&res.data&&res.data.message)?res.data.message:errMsg;
							msg.style.color='#c0392b';
						}
					}
				})
				.catch(function(){ b.disabled=false; if(msg){ msg.textContent=errMsg; msg.style.color='#c0392b'; } });
		});
	})();
	</script>

  <h3><i class="ti ti-help-circle"></i> <?php esc_html_e( 'Security question on the login form', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-lq1', __( 'Ask a custom question on the login form', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Security question on the login form',
		'description' => __( 'A no-Google, no-badge challenge that loads only on the wp-login.php page — zero effect on your front-end or its speed. Bots that hammer the login page cannot answer a site-specific question. It does not stop a person who reads the question, so pair it with the attempt limiter above.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_input( 'scuri-lq-q', __( 'Question', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Security question on the login form',
		'placeholder' => __( 'e.g. What is the shop mascot?', 'horse-tools' ),
		'parent'      => 'scuri-lq1',
	) ); ?>
	<?php horsetools_input( 'scuri-lq-a', __( 'Answer', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Security question on the login form',
		'placeholder' => __( 'e.g. fox', 'horse-tools' ),
		'parent'      => 'scuri-lq1',
	) ); ?>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb"></i> <?php esc_html_e( 'The answer is matched ignoring case and surrounding spaces. Remember it — if you ever forget it you can still get back in by renaming the plugin folder over FTP to switch the plugin off.', 'horse-tools' ); ?></p>

  <h3><i class="ti ti-shield-lock"></i> <?php esc_html_e( 'Two-factor authentication (2FA)', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-2fa1', __( 'Enable two-factor authentication', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Two-factor authentication (2FA)',
		'description' => __( 'Each user turns it on for their own account under Users → Profile (scan a QR with Google Authenticator / Authy). After the password they enter a 6-digit code, so a stolen password alone is not enough. Uses standard WordPress hooks — safe across WordPress updates, and disabling the plugin instantly restores the normal login.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-2fa-email', __( 'Allow a recovery code by email', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Two-factor authentication (2FA)',
		'parent'      => 'scuri-2fa1',
		'description' => __( 'On the code screen the user can have a one-time code emailed to their account address if they lose their phone.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-2fa-tg', __( 'Allow a recovery code by Telegram', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Two-factor authentication (2FA)',
		'parent'      => 'scuri-2fa1',
		'description' => __( 'Uses the site’s Telegram bot (configured in the WooCommerce module), but each user pastes their OWN chat ID on their profile — so a recovery code always reaches that user’s Telegram, never pooled to the admin. Users without a chat ID simply don’t see the Telegram option.', 'horse-tools' ),
	) ); ?>
	<?php if ( ! empty( $horsetools_options['scuri-2fa-tg'] ) && empty( $horsetools_options['woo-tele11'] ) ) : ?>
	<p class="ht-note ht-note-red"><i class="ti ti-alert-triangle"></i> <?php printf( esc_html__( 'Telegram recovery is ON but this site has no bot token yet, so no recovery code can be sent. Add a bot token in the %1$s module (the “Configure order notifications to be sent to Telegram” section) — it is easy to miss because it lives there, not here — then each user pastes their own chat ID on their profile.', 'horse-tools' ), '<strong>' . esc_html__( 'WooCommerce', 'horse-tools' ) . '</strong>' ); ?></p>
	<?php endif; ?>
	<p class="ht-note ht-note-red"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Everyone also gets one-time backup codes when they enrol — save them. If you are ever locked out with no phone, backup code or recovery channel, rename the plugin folder over FTP to switch 2FA off.', 'horse-tools' ); ?></p>

  <h3><i class="ti ti-user-question"></i> <?php esc_html_e( 'Block user enumeration', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-enum1', __( 'Hide usernames from scanners', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Block user enumeration',
		'description' => __( 'Blocks ?author=N scans, removes the users REST endpoint for anonymous requests, strips the author from oEmbed, and makes login errors generic so they do not reveal whether the username or the password was wrong.', 'horse-tools' ),
	) ); ?>

  <h3><i class="ti ti-shield-half"></i> <?php esc_html_e( 'Security response headers', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-head1', __( 'Send security headers', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Security response headers',
		'description' => __( 'Add hardening headers to front-end responses. Each one below is optional.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-head-xfo', __( 'X-Frame-Options: SAMEORIGIN (block clickjacking)', 'horse-tools' ), array(
		'tab' => 'SECURITY', 'section' => 'Security response headers', 'parent' => 'scuri-head1',
	) ); ?>
	<?php horsetools_toggle( 'scuri-head-nosniff', __( 'X-Content-Type-Options: nosniff', 'horse-tools' ), array(
		'tab' => 'SECURITY', 'section' => 'Security response headers', 'parent' => 'scuri-head1',
	) ); ?>
	<?php horsetools_toggle( 'scuri-head-ref', __( 'Referrer-Policy: strict-origin-when-cross-origin', 'horse-tools' ), array(
		'tab' => 'SECURITY', 'section' => 'Security response headers', 'parent' => 'scuri-head1',
	) ); ?>
	<?php horsetools_toggle( 'scuri-head-perm', __( 'Permissions-Policy: block geolocation, mic and camera', 'horse-tools' ), array(
		'tab' => 'SECURITY', 'section' => 'Security response headers', 'parent' => 'scuri-head1',
	) ); ?>
	<?php horsetools_toggle( 'scuri-head-hsts', __( 'HSTS (force HTTPS for 180 days)', 'horse-tools' ), array(
		'tab'     => 'SECURITY',
		'section' => 'Security response headers',
		'parent'  => 'scuri-head1',
		'warning' => __( 'Only enable once HTTPS works everywhere. Browsers will refuse plain HTTP to your site for six months, and it cannot be undone quickly.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_input( 'scuri-head-csp', __( 'Content-Security-Policy (advanced, leave blank if unsure)', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Security response headers',
		'parent'      => 'scuri-head1',
		'placeholder' => "default-src 'self'",
		'description' => __( 'A wrong CSP silently breaks scripts, styles and images. Test with browser dev tools before relying on it.', 'horse-tools' ),
	) ); ?>

  <h3><i class="ti ti-shield-lock"></i> <?php esc_html_e( 'Lock down the admin', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-fileedit1', __( 'Disable the theme & plugin file editor', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Lock down the admin',
		'description' => __( 'Removes the built-in code editor under Appearance and Plugins. If an attacker gets into wp-admin, they cannot use it to edit PHP files. You edit files over SFTP instead.', 'horse-tools' ),
	) ); ?>

  <h3><i class="ti ti-rosette-discount-check"></i> <?php esc_html_e( 'Disable unused endpoints', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-off1', __( 'Disable REST API for anonymous visitors', 'horse-tools' ), array(
		'tab'     => 'SECURITY',
		'section' => 'Disable unused endpoints',
		'warning' => __( 'This blocks the REST API for logged-out visitors. It WILL break: WooCommerce cart and checkout for guests, Contact Form 7 and other REST-based forms, comment submission on block themes, and oEmbed. Only enable it if your site uses none of these.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-off2', __( 'Disable XML RPC', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Disable unused endpoints',
		'description' => __( 'Recommended. xmlrpc.php is a common brute-force and pingback-amplification target and almost nothing uses it now (except Jetpack).', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-off3', __( 'Disable Wp-Embed', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Disable unused endpoints',
		'description' => __( 'Removes wp-embed.js if you do not embed other WordPress posts.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-off4', __( 'Disable X-Pingback', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Disable unused endpoints',
		'description' => __( 'Removes the X-Pingback header. Pairs with disabling XML-RPC.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-off6', __( 'Disable feeds (RSS/Atom)', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Disable unused endpoints',
		'description' => __( 'Turns off the RSS and Atom feeds if your site does not publish one.', 'horse-tools' ),
	) ); ?>

  <h3><i class="ti ti-wash"></i> <?php esc_html_e( 'Tidy up', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-off5', __( 'Remove unnecessary header tags', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Tidy up',
		'description' => __( 'Removes the RSD, WLW manifest and adjacent-post link tags from the page head.', 'horse-tools' ),
	) ); ?>
	<?php horsetools_toggle( 'scuri-verof2', __( 'Remove the WordPress version tag', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Tidy up',
		'description' => __( 'Removes the generator meta tag. A small tidy-up — not a security measure on its own, since asset fingerprints reveal the version anyway.', 'horse-tools' ),
	) ); ?>

  <h3><i class="ti ti-shield-lock"></i> <?php esc_html_e( 'Privacy — Google Fonts & external requests', 'horse-tools' ); ?></h3>
	<?php horsetools_toggle( 'scuri-gfont1', __( 'Self-host Google Fonts', 'horse-tools' ), array(
		'tab'         => 'SECURITY',
		'section'     => 'Privacy',
		'description' => __( 'When your theme or a plugin loads fonts from Google, every visitor\'s IP is sent to Google — which GDPR treats as a data transfer. This serves downloaded copies from your own domain instead. Scan first, then click self-host; this works for fonts loaded the standard way (if a font still loads from Google afterwards, your theme hard-codes it — the scan will show you).', 'horse-tools' ),
	) ); ?>
	<div class="ht-privacy" data-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_privacy' ) ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
		<p class="ht-priv-actions">
			<button type="button" class="ht-priv-btn" id="ht-priv-scan"><i class="ti ti-radar-2"></i> <?php esc_html_e( 'Scan external requests', 'horse-tools' ); ?></button>
			<button type="button" class="ht-priv-btn" id="ht-priv-host"><i class="ti ti-download"></i> <?php esc_html_e( 'Download & self-host Google Fonts', 'horse-tools' ); ?></button>
		</p>
		<div id="ht-priv-out" aria-live="polite"></div>
	</div>
	<style>
	.ht-priv-actions{display:flex;flex-wrap:wrap;gap:10px;margin:6px 0 4px}
	.ht-priv-btn{width:auto;display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid #e0a800;color:#8a5a00;padding:8px 14px;border-radius:8px;cursor:pointer;font-size:13px;transition:background .12s}
	.ht-priv-btn:hover{background:#fff9e6}
	.ht-priv-btn[disabled]{opacity:.5;cursor:default}
	#ht-priv-out{margin-top:8px}
	.ht-priv-table{border-collapse:collapse;width:100%;max-width:640px;font-size:13px;margin-top:6px}
	.ht-priv-table th,.ht-priv-table td{border:1px solid #ececec;padding:6px 9px;text-align:left}
	.ht-priv-table th{background:#fafafa;font-weight:600}
	.ht-priv-flag{color:#c0392b;font-weight:600}
	.ht-priv-flag i{color:#c0392b}
	.ht-priv-ok{color:#2e9e5b;font-weight:600}
	.ht-priv-msg{padding:8px 12px;border-radius:8px;background:#f4f6f8;margin-top:6px;font-size:13px}
	.ht-priv-msg.err{background:#fdecea;color:#8a1c12}
	.ht-priv-msg.good{background:#eafaf0;color:#1e6b3f}
	</style>
	<script>
	(function(){
		var wrap = document.querySelector('.ht-privacy');
		if (!wrap || wrap.dataset.ready) { return; }
		wrap.dataset.ready = '1';
		var out   = document.getElementById('ht-priv-out');
		var bScan = document.getElementById('ht-priv-scan');
		var bHost = document.getElementById('ht-priv-host');
		var AJAX  = wrap.dataset.ajax, NONCE = wrap.dataset.nonce;
		var I18N = {
			scanning: <?php echo wp_json_encode( __( 'Scanning your home page…', 'horse-tools' ) ); ?>,
			hosting:  <?php echo wp_json_encode( __( 'Downloading fonts…', 'horse-tools' ) ); ?>,
			none:     <?php echo wp_json_encode( __( 'No third-party requests found. Nothing leaks to other servers.', 'horse-tools' ) ); ?>,
			found:    <?php echo wp_json_encode( __( 'third-party host(s) found', 'horse-tools' ) ); ?>,
			gfound:   <?php echo wp_json_encode( __( 'Google Fonts detected — click “Download & self-host” to serve them locally.', 'horse-tools' ) ); ?>,
			host:     <?php echo wp_json_encode( __( 'Host', 'horse-tools' ) ); ?>,
			type:     <?php echo wp_json_encode( __( 'Type', 'horse-tools' ) ); ?>,
			hits:     <?php echo wp_json_encode( __( 'Requests', 'horse-tools' ) ); ?>,
			hosted:   <?php echo wp_json_encode( __( 'Self-hosted %1$d font file(s) across %2$d stylesheet(s). Turn on “Self-host Google Fonts” above and save.', 'horse-tools' ) ); ?>,
			fail:     <?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>
		};

		function clearOut(){ while (out.firstChild) { out.removeChild(out.firstChild); } }
		function addMsg(text, cls){
			var d = document.createElement('div');
			d.className = 'ht-priv-msg' + (cls ? ' ' + cls : '');
			d.textContent = text;
			out.appendChild(d);
		}
		function msg(text, cls){ clearOut(); addMsg(text, cls); }

		function post(action, done){
			var body = 'action='+encodeURIComponent(action)+'&nonce='+encodeURIComponent(NONCE);
			fetch(AJAX, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:body})
				.then(function(r){ return r.text().then(function(t){ try { return {ok:r.ok, json:JSON.parse(t)}; } catch(e) { return {ok:false, json:null}; } }); })
				.then(function(p){
					if (!p.ok && (!p.json || !p.json.data)) { done({success:false}); return; }
					done(p.json);
				})
				.catch(function(){ msg(I18N.fail,'err'); bScan.disabled=false; bHost.disabled=false; });
		}

		bScan.addEventListener('click', function(){
			bScan.disabled = true; msg(I18N.scanning);
			post('horsetools_privacy_scan', function(res){
				bScan.disabled = false;
				if (!res || !res.success) { msg((res&&res.data&&res.data.msg)||I18N.fail,'err'); return; }
				var d = res.data, rows = d.rows||[];
				if (!rows.length) { msg(I18N.none,'good'); return; }
				clearOut();
				addMsg(d.total + ' ' + I18N.found + '.');
				if (d.gfonts > 0) { addMsg(I18N.gfound, 'err'); }
				var tbl = document.createElement('table'); tbl.className = 'ht-priv-table';
				var thead = document.createElement('thead'), htr = document.createElement('tr');
				[I18N.host, I18N.type, I18N.hits].forEach(function(lbl){
					var th = document.createElement('th'); th.textContent = lbl; htr.appendChild(th);
				});
				thead.appendChild(htr); tbl.appendChild(thead);
				var tbody = document.createElement('tbody');
				rows.forEach(function(r){
					var tr = document.createElement('tr');
					var tdHost = document.createElement('td'); tdHost.textContent = String(r.host || '');
					var tdType = document.createElement('td');
					if (r.flag) {
						var sp = document.createElement('span'); sp.className = 'ht-priv-flag';
						var ic = document.createElement('i'); ic.className = 'ti ti-alert-triangle'; ic.setAttribute('aria-hidden','true');
						sp.appendChild(ic); sp.appendChild(document.createTextNode(' ' + String(r.type || '')));
						tdType.appendChild(sp);
					} else {
						tdType.textContent = String(r.type || '');
					}
					var tdCount = document.createElement('td'); tdCount.textContent = String(r.count || 0);
					tr.appendChild(tdHost); tr.appendChild(tdType); tr.appendChild(tdCount);
					tbody.appendChild(tr);
				});
				tbl.appendChild(tbody);
				out.appendChild(tbl);
			});
		});

		bHost.addEventListener('click', function(){
			bHost.disabled = true; msg(I18N.hosting);
			post('horsetools_gfonts_localise', function(res){
				bHost.disabled = false;
				if (!res || !res.success) { msg((res&&res.data&&res.data.msg)||I18N.fail,'err'); return; }
				var d = res.data;
				var t = I18N.hosted.replace('%1$d', d.fonts).replace('%2$d', d.families);
				clearOut();
				addMsg(t, 'good');
				if (d.errors && d.errors.length) { addMsg(d.errors.join(' | '), 'err'); }
			});
		});
	})();
	</script>
</div>
