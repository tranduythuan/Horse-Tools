<?php
/**
 * Two-factor authentication (TOTP) — opt-in, per user.
 *
 * Loaded from inc/scuri.php only when the feature is switched on. Every piece
 * uses standard WordPress hooks and user-meta, never core files, so WordPress
 * updates never affect it — and disabling the plugin instantly restores the
 * normal login.
 *
 * Flow: username + password are checked by WordPress as usual; if that user has
 * 2FA enrolled we interrupt at `wp_login` (clear the just-set cookie), show an
 * interim screen asking for the 6-digit code, and only set the auth cookie once
 * the code (or a backup / e-mailed / Telegram code) is verified.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_options;

/* ---------------------------------------------------------------------------
 * TOTP core (RFC 6238, 30s step, SHA-1, 6 digits — what every authenticator app
 * uses).
 * ------------------------------------------------------------------------- */
function horsetools_2fa_base32_decode( $b32 ) {
	$map  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$b32  = strtoupper( (string) $b32 );
	$bits = '';
	for ( $i = 0, $n = strlen( $b32 ); $i < $n; $i++ ) {
		$v = strpos( $map, $b32[ $i ] );
		if ( false === $v ) { continue; }
		$bits .= str_pad( decbin( $v ), 5, '0', STR_PAD_LEFT );
	}
	$out = '';
	for ( $i = 0, $n = strlen( $bits ); $i + 8 <= $n; $i += 8 ) {
		$out .= chr( bindec( substr( $bits, $i, 8 ) ) );
	}
	return $out;
}
function horsetools_2fa_base32_encode( $bin ) {
	$map  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	$bits = '';
	for ( $i = 0, $n = strlen( $bin ); $i < $n; $i++ ) {
		$bits .= str_pad( decbin( ord( $bin[ $i ] ) ), 8, '0', STR_PAD_LEFT );
	}
	$out = '';
	for ( $i = 0, $n = strlen( $bits ); $i < $n; $i += 5 ) {
		$out .= $map[ bindec( str_pad( substr( $bits, $i, 5 ), 5, '0' ) ) ];
	}
	return $out;
}
function horsetools_2fa_code( $secret, $slice = null ) {
	$key = horsetools_2fa_base32_decode( $secret );
	if ( null === $slice ) { $slice = (int) floor( time() / 30 ); }
	$bin  = pack( 'N', 0 ) . pack( 'N', (int) $slice );          // 8-byte big-endian counter
	$hash = hash_hmac( 'sha1', $bin, $key, true );
	$off  = ord( $hash[19] ) & 0x0f;
	$num  = ( ( ord( $hash[ $off ] ) & 0x7f ) << 24 )
		| ( ( ord( $hash[ $off + 1 ] ) & 0xff ) << 16 )
		| ( ( ord( $hash[ $off + 2 ] ) & 0xff ) << 8 )
		| ( ord( $hash[ $off + 3 ] ) & 0xff );
	return str_pad( (string) ( $num % 1000000 ), 6, '0', STR_PAD_LEFT );
}
function horsetools_2fa_verify( $secret, $code, $window = 1 ) {
	$code = preg_replace( '/\D/', '', (string) $code );
	if ( 6 !== strlen( $code ) || '' === (string) $secret ) { return false; }
	$slice = (int) floor( time() / 30 );
	for ( $i = -$window; $i <= $window; $i++ ) {
		if ( hash_equals( horsetools_2fa_code( $secret, $slice + $i ), $code ) ) { return true; }
	}
	return false;
}

/* ---------------------------------------------------------------------------
 * Per-user state
 * ------------------------------------------------------------------------- */
function horsetools_2fa_enabled( $user_id ) {
	return (bool) get_user_meta( $user_id, '_horsetools_2fa_enabled', true );
}
function horsetools_2fa_secret( $user_id ) {
	return (string) get_user_meta( $user_id, '_horsetools_2fa_secret', true );
}
function horsetools_2fa_new_secret() {
	return horsetools_2fa_base32_encode( random_bytes( 20 ) );
}
function horsetools_2fa_make_backup() {
	$codes = array();
	for ( $i = 0; $i < 10; $i++ ) { $codes[] = bin2hex( random_bytes( 4 ) ); } // 8 hex chars
	return $codes;
}
function horsetools_2fa_store_backup( $user_id, array $codes ) {
	update_user_meta( $user_id, '_horsetools_2fa_backup', array_map( 'wp_hash_password', $codes ) );
}
function horsetools_2fa_use_backup( $user_id, $code ) {
	$code = strtolower( trim( (string) $code ) );
	if ( '' === $code ) { return false; }
	$hashes = get_user_meta( $user_id, '_horsetools_2fa_backup', true );
	if ( ! is_array( $hashes ) ) { return false; }
	foreach ( $hashes as $i => $hash ) {
		if ( wp_check_password( $code, $hash ) ) {
			unset( $hashes[ $i ] );
			update_user_meta( $user_id, '_horsetools_2fa_backup', array_values( $hashes ) );
			return true;
		}
	}
	return false;
}

/* Signed values (no server-side storage needed) for the pending login and for a
 * trusted device. Keyed on wp_salt() so they can't be forged. */
function horsetools_2fa_sign( $payload ) {
	return hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
}
function horsetools_2fa_pending_token( $user_id ) {
	$exp = time() + 300; // 5 minutes to finish the second step
	return $user_id . '|' . $exp . '|' . horsetools_2fa_sign( '2fa-pending|' . $user_id . '|' . $exp );
}
function horsetools_2fa_read_pending( $token ) {
	$p = explode( '|', (string) $token );
	if ( 3 !== count( $p ) || (int) $p[1] < time() ) { return 0; }
	return hash_equals( horsetools_2fa_sign( '2fa-pending|' . $p[0] . '|' . $p[1] ), $p[2] ) ? (int) $p[0] : 0;
}
// Derived from the account's password hash, so changing the password (or an
// admin resetting it) instantly invalidates every "trusted device" cookie.
function horsetools_2fa_trust_secret( $user_id ) {
	$u = get_userdata( $user_id );
	return $u ? hash_hmac( 'sha256', 'trust|' . $u->user_pass, wp_salt( 'auth' ) ) : '';
}
function horsetools_2fa_trust_device( $user_id ) {
	if ( headers_sent() ) { return; }
	$exp = time() + 30 * DAY_IN_SECONDS;
	$val = $user_id . '|' . $exp . '|' . horsetools_2fa_sign( '2fa-trust|' . $user_id . '|' . $exp . '|' . horsetools_2fa_trust_secret( $user_id ) );
	setcookie(
		'horsetools_2fa_trust',
		$val,
		array(
			'expires'  => $exp,
			'path'     => ( defined( 'COOKIEPATH' ) && COOKIEPATH ) ? COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}
function horsetools_2fa_device_trusted( $user_id ) {
	if ( empty( $_COOKIE['horsetools_2fa_trust'] ) || ! is_string( $_COOKIE['horsetools_2fa_trust'] ) ) { return false; }
	$p = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE['horsetools_2fa_trust'] ) ) );
	if ( 3 !== count( $p ) || (int) $p[0] !== (int) $user_id || (int) $p[1] < time() ) { return false; }
	return hash_equals( horsetools_2fa_sign( '2fa-trust|' . $p[0] . '|' . $p[1] . '|' . horsetools_2fa_trust_secret( $user_id ) ), $p[2] );
}

/* ---------------------------------------------------------------------------
 * Recovery codes by e-mail / Telegram (each toggled in settings)
 * ------------------------------------------------------------------------- */
function horsetools_2fa_recovery_allowed( $channel ) {
	global $horsetools_options;
	return 'email' === $channel ? ! empty( $horsetools_options['scuri-2fa-email'] ) : ! empty( $horsetools_options['scuri-2fa-tg'] );
}
// Telegram recovery is only offered to a user who has set their OWN chat ID
// (and the site has a bot token + the toggle on).
function horsetools_2fa_tg_available( $user_id ) {
	global $horsetools_options;
	return ! empty( $horsetools_options['scuri-2fa-tg'] )
		&& ! empty( $horsetools_options['woo-tele11'] )
		&& is_scalar( $horsetools_options['woo-tele11'] )
		&& '' !== (string) get_user_meta( $user_id, '_horsetools_2fa_tg_chat', true );
}
function horsetools_2fa_send_recovery( $user, $channel ) {
	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	set_transient( 'horsetools_2fa_rec_' . $user->ID, wp_hash_password( $code ), 600 ); // 10 min
	$msg = sprintf( __( 'Your one-time login code for %1$s is: %2$s (valid 10 minutes).', 'horse-tools' ), home_url( '/' ), $code );
	if ( 'email' === $channel ) {
		return wp_mail( $user->user_email, __( 'Your login recovery code', 'horse-tools' ), $msg );
	}
	global $horsetools_options;
	// One shared bot for the whole site, but each user's OWN chat ID — so a
	// recovery code always goes to that user's Telegram, never pooled to the admin.
	$token  = ( ! empty( $horsetools_options['woo-tele11'] ) && is_scalar( $horsetools_options['woo-tele11'] ) ) ? (string) $horsetools_options['woo-tele11'] : '';
	$chatid = (string) get_user_meta( $user->ID, '_horsetools_2fa_tg_chat', true );
	if ( '' === $token || '' === $chatid ) { return false; }
	$r = wp_remote_post( 'https://api.telegram.org/bot' . rawurlencode( $token ) . '/sendMessage', array(
		'timeout' => 8,
		'body'    => array( 'chat_id' => $chatid, 'text' => $msg ),
	) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return false;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	return is_array( $body ) && ! empty( $body['ok'] );
}
function horsetools_2fa_use_recovery( $user_id, $code ) {
	$hash = get_transient( 'horsetools_2fa_rec_' . $user_id );
	if ( ! $hash ) { return false; }
	if ( wp_check_password( trim( (string) $code ), $hash ) ) {
		delete_transient( 'horsetools_2fa_rec_' . $user_id );
		return true;
	}
	return false;
}

/* ---------------------------------------------------------------------------
 * "Detect my chat ID" — self-contained, uses the site's OWN bot (no dependency
 * on any third-party @userinfobot that could disappear).
 *
 * It used to read the bot's getUpdates and hand back every recent chat for the
 * user to pick theirs out of. That works, but the bot is the site's, not the
 * user's: on a shop where customers have accounts, any logged-in subscriber
 * could press the button and read the names, @usernames and chat IDs of
 * everyone else who had ever messaged it. A list of other people is not what
 * anyone asked for; they asked which chat is *mine*.
 *
 * So each user is given a short pairing code, sends that to the bot, and the
 * server hands back only the chat that sent it. Nobody learns anybody else's
 * chat, and it is more reliable too — nothing to pick out of a list of people
 * who may all be called the same thing.
 * ------------------------------------------------------------------------- */

/**
 * The pairing code this user must send to the bot.
 *
 * Random, per user, and short-lived. Random rather than derived, so nobody can
 * work out somebody else's code and pair their own chat to that account.
 *
 * @param int  $user_id
 * @param bool $fresh Mint a new one instead of reusing the pending code.
 * @return string
 */
function horsetools_2fa_tg_pair_code( $user_id, $fresh = false ) {
	$key  = 'horsetools_2fa_pair_' . (int) $user_id;
	$code = $fresh ? '' : (string) get_transient( $key );
	if ( '' === $code ) {
		$code = 'HT-' . strtoupper( wp_generate_password( 6, false, false ) );
		set_transient( $key, $code, 30 * MINUTE_IN_SECONDS );
	}
	return $code;
}

/**
 * The chat that sent this pairing code, and nothing else.
 *
 * Separate from the request handling so the matching itself can be tested
 * against real getUpdates shapes: it is the part that decides whose chat gets
 * handed over, and it must never answer with somebody else's.
 *
 * @param array  $updates The `result` array from Telegram's getUpdates.
 * @param string $code    The pairing code to look for.
 * @return string Chat id, or '' when no message carried the code.
 */
function horsetools_2fa_tg_match_chat( array $updates, $code ) {
	$code = trim( (string) $code );
	if ( '' === $code ) {
		return ''; // never match "everything" on an empty code.
	}
	foreach ( $updates as $u ) {
		if ( ! is_array( $u ) ) {
			continue;
		}
		$m = isset( $u['message'] ) ? $u['message'] : ( isset( $u['channel_post'] ) ? $u['channel_post'] : null );
		if ( ! is_array( $m ) || empty( $m['chat']['id'] ) || ! is_scalar( $m['chat']['id'] ) || ! isset( $m['text'] ) || ! is_scalar( $m['text'] ) ) {
			continue;
		}
		if ( false !== stripos( (string) $m['text'], $code ) ) {
			return (string) $m['chat']['id'];
		}
	}
	return '';
}

add_action( 'wp_ajax_horsetools_2fa_getchat', 'horsetools_2fa_getchat_ajax' );
function horsetools_2fa_getchat_ajax() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'msg' => esc_html__( 'Not allowed.', 'horse-tools' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'horsetools_2fa_getchat', 'nonce', false ) ) {
		wp_send_json_error( array( 'msg' => esc_html__( 'Security check failed. Reload the page and try again.', 'horse-tools' ) ), 403 );
	}
	global $horsetools_options;

	$user_id = get_current_user_id();
	$code    = (string) get_transient( 'horsetools_2fa_pair_' . $user_id );
	if ( '' === $code ) {
		wp_send_json_error( array( 'msg' => esc_html__( 'Your pairing code has expired. Reload this page to get a new one.', 'horse-tools' ) ) );
	}

	$token = ( ! empty( $horsetools_options['woo-tele11'] ) && is_scalar( $horsetools_options['woo-tele11'] ) ) ? (string) $horsetools_options['woo-tele11'] : '';
	if ( '' === $token ) { wp_send_json_error( array( 'msg' => esc_html__( 'No Telegram bot token is set yet (WooCommerce module).', 'horse-tools' ) ) ); }
	$r = wp_remote_get( 'https://api.telegram.org/bot' . rawurlencode( $token ) . '/getUpdates', array( 'timeout' => 8 ) );
	if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'msg' => $r->get_error_message() ) ); }
	$body = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $body['ok'] ) ) { wp_send_json_error( array( 'msg' => esc_html__( 'Telegram returned no updates (the bot may use a webhook, or the token is wrong).', 'horse-tools' ) ) ); }

	$updates = ( isset( $body['result'] ) && is_array( $body['result'] ) ) ? $body['result'] : array();
	$chat_id = horsetools_2fa_tg_match_chat( $updates, $code );
	if ( '' !== $chat_id ) {
		// Spend it: a code that has done its job should not still work.
		delete_transient( 'horsetools_2fa_pair_' . $user_id );
		wp_send_json_success( array( 'id' => $chat_id ) );
	}

	wp_send_json_error( array(
		/* translators: %s: the pairing code, e.g. HT-A1B2C3 */
		'msg' => sprintf( esc_html__( 'No message containing %s yet. Send that exact code to the bot, then press this again.', 'horse-tools' ), $code ),
	) );
}

// The bot's @username (via getMe) so the profile can show a "message this bot"
// link — a user should never have to ask the admin which bot the site uses.
// Cached per token so we don't hit Telegram on every profile load.
function horsetools_2fa_bot_username() {
	global $horsetools_options;
	$token = ( ! empty( $horsetools_options['woo-tele11'] ) && is_scalar( $horsetools_options['woo-tele11'] ) ) ? (string) $horsetools_options['woo-tele11'] : '';
	if ( '' === $token ) { return ''; }
	$key = 'horsetools_2fa_botuser_' . md5( $token );
	$u   = get_transient( $key );
	if ( false !== $u ) { return (string) $u; }
	$r = wp_remote_get( 'https://api.telegram.org/bot' . rawurlencode( $token ) . '/getMe', array( 'timeout' => 8 ) );
	$username = '';
	if ( ! is_wp_error( $r ) ) {
		$body = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! empty( $body['result']['username'] ) ) { $username = (string) $body['result']['username']; }
	}
	set_transient( $key, $username, $username ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $username;
}

/* ---------------------------------------------------------------------------
 * Enrolment on the user's own profile screen
 * ------------------------------------------------------------------------- */
add_action( 'show_user_profile', 'horsetools_2fa_profile' );
add_action( 'edit_user_profile', 'horsetools_2fa_profile' );
function horsetools_2fa_profile( $user ) {
	global $horsetools_options;
	if ( get_current_user_id() !== (int) $user->ID ) {
		// Not your own account: an admin may only RESET this user's 2FA (never see
		// the secret or enrol on their behalf) — the escape hatch for a user who
		// lost their device.
		if ( current_user_can( 'edit_users' ) && horsetools_2fa_enabled( $user->ID ) ) {
			echo '<h2>' . esc_html__( 'Two-factor authentication', 'horse-tools' ) . '</h2>';
			echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'horse-tools' ) . '</th><td>';
			wp_nonce_field( 'horsetools_2fa_admin_' . $user->ID, 'horsetools_2fa_admin_nonce' );
			echo '<p>' . esc_html__( 'This user has two-factor authentication ON.', 'horse-tools' ) . '</p>';
			echo '<label><input type="checkbox" name="horsetools_2fa_admin_reset" value="1" /> ' . esc_html__( 'Turn it off for this user (e.g. they lost their device)', 'horse-tools' ) . '</label>';
			echo '</td></tr></table>';
		}
		return;
	}
	wp_enqueue_script( 'horsetools-qr', HORSETOOLS_URL . 'link/shortcode/qrcode.min.js', array(), '1.0.0', true );
	$enabled = horsetools_2fa_enabled( $user->ID );
	echo '<h2>' . esc_html__( 'Two-factor authentication', 'horse-tools' ) . '</h2>';
	echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Status', 'horse-tools' ) . '</th><td>';
	wp_nonce_field( 'horsetools_2fa_' . $user->ID, 'horsetools_2fa_nonce' );

	if ( $enabled ) {
		echo '<p style="color:#1d9e75;font-weight:600">' . esc_html__( 'Two-factor authentication is ON for your account.', 'horse-tools' ) . '</p>';
		echo '<label><input type="checkbox" name="horsetools_2fa_disable" value="1" /> ' . esc_html__( 'Turn it off (uncheck stays on)', 'horse-tools' ) . '</label>';
		// Show freshly generated backup codes once, if any are pending display.
		$fresh = get_transient( 'horsetools_2fa_show_' . $user->ID );
		if ( is_array( $fresh ) ) {
			delete_transient( 'horsetools_2fa_show_' . $user->ID );
			echo '<p class="description" style="margin-top:10px">' . esc_html__( 'Save these one-time backup codes somewhere safe — each works once if you lose your phone:', 'horse-tools' ) . '</p>';
			echo '<pre style="background:#f6f7f7;padding:10px;border:1px solid #dcdcde;display:inline-block">' . esc_html( implode( "\n", $fresh ) ) . '</pre>';
		}
	} else {
		// Create (or reuse) a pending secret for this enrolment attempt.
		$secret = (string) get_user_meta( $user->ID, '_horsetools_2fa_pending', true );
		if ( '' === $secret ) {
			$secret = horsetools_2fa_new_secret();
			update_user_meta( $user->ID, '_horsetools_2fa_pending', $secret );
		}
		$issuer = rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$label  = rawurlencode( $user->user_login . '@' . wp_parse_url( home_url(), PHP_URL_HOST ) );
		$otpauth = 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . $issuer;
		echo '<p>' . esc_html__( 'Scan this with Google Authenticator, Authy or a similar app, then enter the 6-digit code it shows to turn 2FA on.', 'horse-tools' ) . '</p>';
		echo '<div id="ht-2fa-qr" data-otp="' . esc_attr( $otpauth ) . '" style="margin:10px 0"></div>';
		echo '<p class="description">' . esc_html__( 'Or enter this key manually:', 'horse-tools' ) . ' <code>' . esc_html( $secret ) . '</code></p>';
		echo '<p><input type="text" name="horsetools_2fa_confirm" inputmode="numeric" autocomplete="off" placeholder="' . esc_attr__( '6-digit code', 'horse-tools' ) . '" class="regular-text" style="max-width:160px" /> ' . esc_html__( '← enter code and press "Update profile" to enable', 'horse-tools' ) . '</p>';
		?>
		<script>document.addEventListener('DOMContentLoaded',function(){var el=document.getElementById('ht-2fa-qr');if(el&&window.QRCode){new QRCode(el,{text:el.getAttribute('data-otp'),width:180,height:180,correctLevel:QRCode.CorrectLevel.M});}});</script>
		<?php
	}
	// If the user ever loses their phone, these recovery channels take over.
	// List every channel the admin switched on — and flag any that isn't
	// actually usable yet — so nobody discovers a dead channel only once
	// they're already locked out.
	$email_on = ! empty( $horsetools_options['scuri-2fa-email'] );
	$tg_on    = ! empty( $horsetools_options['scuri-2fa-tg'] );
	if ( $email_on || $tg_on ) {
		echo '<hr style="margin:16px 0;border:none;border-top:1px solid #dcdcde"/>';
		echo '<p style="font-weight:600;margin-bottom:2px">' . esc_html__( 'If you lose your phone', 'horse-tools' ) . '</p>';
		echo '<p class="description" style="margin-top:0">' . esc_html__( 'Besides your one-time backup codes, a fresh code can also be sent to you here:', 'horse-tools' ) . '</p>';
	}

	// Email recovery needs no setup — it always goes to this account's address.
	if ( $email_on ) {
		echo '<p style="margin:6px 0">' . esc_html__( 'By email — a one-time code is sent to your account address:', 'horse-tools' ) . ' <code>' . esc_html( $user->user_email ) . '</code></p>';
	}

	// Telegram recovery needs BOTH the site bot token AND this user's chat ID.
	if ( $tg_on ) {
		echo '<p style="margin:10px 0 2px"><strong>' . esc_html__( 'By Telegram', 'horse-tools' ) . '</strong></p>';
		if ( empty( $horsetools_options['woo-tele11'] ) || ! is_scalar( $horsetools_options['woo-tele11'] ) ) {
			// The admin switched Telegram recovery ON but never set a bot token,
			// so no code can be sent. Warn — and point admins to the out-of-the-
			// way place the token lives (the WooCommerce module), which a user
			// setting up 2FA would never think to open.
			if ( current_user_can( 'manage_options' ) ) {
				echo '<p style="border-left:4px solid #dba617;background:#fcf9e8;padding:8px 12px;margin:4px 0">'
					. sprintf(
						/* translators: %s: link to the settings location */
						esc_html__( 'Telegram recovery is turned on but this site has no bot token yet, so no code can be sent. Add a bot token under %s, then reload this page.', 'horse-tools' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=horsetools-customers-options#cu-tab2' ) ) . '"><strong>' . esc_html__( 'Settings → WooCommerce → “Configure order notifications to be sent to Telegram”', 'horse-tools' ) . '</strong></a>'
					) . '</p>';
			} else {
				echo '<p class="description" style="margin-top:0">' . esc_html__( 'Telegram recovery isn’t fully set up on this site yet — ask the site admin, or just use email or a backup code instead.', 'horse-tools' ) . '</p>';
			}
		} else {
			$tg  = (string) get_user_meta( $user->ID, '_horsetools_2fa_tg_chat', true );
			$bot = horsetools_2fa_bot_username();
			echo '<p style="margin-top:4px"><label>' . esc_html__( 'Your Telegram chat ID (for recovery codes)', 'horse-tools' ) . '<br/>';
			echo '<input type="text" name="horsetools_2fa_tg_chat" id="ht-2fa-tgchat" value="' . esc_attr( $tg ) . '" class="regular-text" placeholder="123456789" /></label></p>';
			$pair = horsetools_2fa_tg_pair_code( $user->ID );
			if ( '' !== $bot ) {
				echo '<p><strong>' . esc_html__( 'Step 1 —', 'horse-tools' ) . '</strong> ' . esc_html__( 'open this site’s Telegram bot:', 'horse-tools' )
					. ' <a href="' . esc_url( 'https://t.me/' . $bot ) . '" target="_blank" rel="noopener"><strong>@' . esc_html( $bot ) . '</strong></a></p>';
			} else {
				echo '<p><strong>' . esc_html__( 'Step 1 —', 'horse-tools' ) . '</strong> ' . esc_html__( 'open the site’s Telegram bot (ask the site admin which bot if you’re not sure).', 'horse-tools' ) . '</p>';
			}
			echo '<p><strong>' . esc_html__( 'Step 2 —', 'horse-tools' ) . '</strong> ' . esc_html__( 'send it this code:', 'horse-tools' )
				. ' <code style="font-size:15px;padding:3px 10px;background:#fff8e1;border:1px solid #f0d98a;border-radius:5px">' . esc_html( $pair ) . '</code></p>';
			echo '<p><strong>' . esc_html__( 'Step 3 —', 'horse-tools' ) . '</strong> <button type="button" class="button" id="ht-2fa-getchat" data-nonce="' . esc_attr( wp_create_nonce( 'horsetools_2fa_getchat' ) ) . '">' . esc_html__( 'Detect my chat ID', 'horse-tools' ) . '</button> <span id="ht-2fa-getchat-msg" class="description" style="margin-left:6px"></span></p>';
			echo '<p class="description">' . esc_html__( 'The code is how the site tells your chat apart from everyone else’s — it finds only the chat that sent it. Recovery codes then reach your own Telegram, not the admin. (You can also type the chat ID number in manually.)', 'horse-tools' ) . '</p>';
			?>
			<script>
			document.addEventListener('DOMContentLoaded',function(){
				var b=document.getElementById('ht-2fa-getchat'); if(!b){return;}
				var errText=<?php echo wp_json_encode( __( 'Error', 'horse-tools' ) ); ?>;
				b.addEventListener('click',function(){
					var msg=document.getElementById('ht-2fa-getchat-msg'), inp=document.getElementById('ht-2fa-tgchat');
					msg.textContent=<?php echo wp_json_encode( __( 'Checking…', 'horse-tools' ) ); ?>; b.disabled=true;
					fetch(ajaxurl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'horsetools_2fa_getchat',nonce:b.dataset.nonce})})
					.then(function(r){return r.json();}).then(function(res){
						b.disabled=false;
						if(!res||!res.success){ msg.textContent=(res&&res.data&&res.data.msg)||errText; return; }
						// One chat, the user's own — fill it in and say so.
						inp.value=res.data.id;
						msg.textContent='✓ '+res.data.id+' — '+<?php echo wp_json_encode( __( 'remember to press “Update profile”.', 'horse-tools' ) ); ?>;
					}).catch(function(){ b.disabled=false; msg.textContent=errText; });
				});
			});
			</script>
			<?php
		}
	}
	echo '</td></tr></table>';
}
add_action( 'personal_options_update', 'horsetools_2fa_profile_save' );
add_action( 'edit_user_profile_update', 'horsetools_2fa_profile_save' );
function horsetools_2fa_profile_save( $user_id ) {
	// An admin turning OFF another user's 2FA (the only cross-account action).
	if ( get_current_user_id() !== (int) $user_id ) {
		if ( current_user_can( 'edit_users' ) && ! empty( $_POST['horsetools_2fa_admin_reset'] )
			&& isset( $_POST['horsetools_2fa_admin_nonce'] ) && is_string( $_POST['horsetools_2fa_admin_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['horsetools_2fa_admin_nonce'] ) ), 'horsetools_2fa_admin_' . $user_id ) ) {
			delete_user_meta( $user_id, '_horsetools_2fa_enabled' );
			delete_user_meta( $user_id, '_horsetools_2fa_secret' );
			delete_user_meta( $user_id, '_horsetools_2fa_backup' );
			delete_user_meta( $user_id, '_horsetools_2fa_pending' );
			delete_transient( 'horsetools_2fa_fail_' . (int) $user_id );
		}
		return;
	}
	if ( ! isset( $_POST['horsetools_2fa_nonce'] ) || ! is_string( $_POST['horsetools_2fa_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['horsetools_2fa_nonce'] ) ), 'horsetools_2fa_' . $user_id ) ) {
		return;
	}
	// Save the user's own Telegram chat ID (numeric, may be negative for groups).
	if ( isset( $_POST['horsetools_2fa_tg_chat'] ) && is_string( $_POST['horsetools_2fa_tg_chat'] ) ) {
		$tg = trim( sanitize_text_field( wp_unslash( $_POST['horsetools_2fa_tg_chat'] ) ) );
		if ( '' === $tg || ! preg_match( '/^-?\d+$/', $tg ) ) { delete_user_meta( $user_id, '_horsetools_2fa_tg_chat' ); }
		else { update_user_meta( $user_id, '_horsetools_2fa_tg_chat', $tg ); }
	}
	if ( horsetools_2fa_enabled( $user_id ) ) {
		if ( ! empty( $_POST['horsetools_2fa_disable'] ) ) {
			delete_user_meta( $user_id, '_horsetools_2fa_enabled' );
			delete_user_meta( $user_id, '_horsetools_2fa_secret' );
			delete_user_meta( $user_id, '_horsetools_2fa_backup' );
			delete_user_meta( $user_id, '_horsetools_2fa_pending' );
			delete_transient( 'horsetools_2fa_fail_' . (int) $user_id );
		}
		return;
	}
	// Enrolment: the confirmation code must match the pending secret.
	$confirm = ( isset( $_POST['horsetools_2fa_confirm'] ) && is_string( $_POST['horsetools_2fa_confirm'] ) ) ? sanitize_text_field( wp_unslash( $_POST['horsetools_2fa_confirm'] ) ) : '';
	if ( '' === $confirm ) { return; }
	$pending = (string) get_user_meta( $user_id, '_horsetools_2fa_pending', true );
	if ( '' !== $pending && horsetools_2fa_verify( $pending, $confirm ) ) {
		update_user_meta( $user_id, '_horsetools_2fa_secret', $pending );
		update_user_meta( $user_id, '_horsetools_2fa_enabled', 1 );
		delete_user_meta( $user_id, '_horsetools_2fa_pending' );
		$codes = horsetools_2fa_make_backup();
		horsetools_2fa_store_backup( $user_id, $codes );
		set_transient( 'horsetools_2fa_show_' . $user_id, $codes, 120 ); // shown once on next load
	}
}

/* ---------------------------------------------------------------------------
 * The second login step
 * ------------------------------------------------------------------------- */
// Password-based XML-RPC authenticates through wp_authenticate() and never fires
// wp_login, so it would slip past the second factor entirely. Refuse it for any
// account that has 2FA on (use an application password for automation instead).
add_filter( 'authenticate', 'horsetools_2fa_block_xmlrpc', 99, 1 );
function horsetools_2fa_block_xmlrpc( $user ) {
	if ( ! ( $user instanceof WP_User ) ) { return $user; }
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && horsetools_2fa_enabled( $user->ID ) ) {
		return new WP_Error( 'horsetools_2fa_xmlrpc', esc_html__( 'This account uses two-factor authentication; XML-RPC password login is disabled.', 'horse-tools' ) );
	}
	return $user;
}
/* ---------------------------------------------------------------------------
 * Second factor for a first factor that did not happen on wp-login.php.
 *
 * Signing in with Google proves who you are to Google. It says nothing about
 * this site's second factor, so that flow has to come through here too — and it
 * cannot draw the code screen itself, because it runs inside admin-ajax.php
 * where login_header() does not exist. It hands over instead: it sends the
 * browser to wp-login.php carrying a pending token, this renders the same
 * prompt a password login gets, and the same handler verifies the code.
 *
 * The token identifies an account and expires in five minutes. It is not a
 * login and cannot be traded for one: the code is still required, and the auth
 * cookie is set only by horsetools_2fa_do_verify() once that code checks out.
 * ------------------------------------------------------------------------- */

/** Does this account still owe a second factor, whatever proved the first? */
function horsetools_2fa_second_factor_due( $user_id ) {
	return horsetools_2fa_enabled( $user_id ) && ! horsetools_2fa_device_trusted( $user_id );
}

/** Build a wp-login.php URL preserving the custom login slug when enabled. */
function horsetools_2fa_login_url( $args = array(), $scheme = 'login' ) {
	$opts = get_option( 'horsetools_settings', array() );
	if ( is_array( $opts ) && ! empty( $opts['custom-chan1'] ) && ! empty( $opts['custom-chan11'] ) && is_scalar( $opts['custom-chan11'] ) ) {
		$slug = trim( (string) $opts['custom-chan11'] );
		if ( '' !== $slug ) {
			$args['redirect_login'] = $slug;
		}
	}
	$base = site_url( 'wp-login.php', $scheme );
	return ! empty( $args ) ? add_query_arg( $args, $base ) : $base;
}

/** Where to send a browser that has cleared a first factor somewhere else. */
function horsetools_2fa_handoff_url( $user_id, $redirect_to = '' ) {
	$args = array(
		'action' => 'horsetools_2fa_start',
		'ht2fa'  => horsetools_2fa_pending_token( $user_id ),
	);
	if ( '' !== $redirect_to ) {
		$args['redirect_to'] = $redirect_to;
	}
	return horsetools_2fa_login_url( $args );
}

function horsetools_2fa_start_handoff() {
	$raw_token = ( isset( $_GET['ht2fa'] ) && is_string( $_GET['ht2fa'] ) ) ? wp_unslash( $_GET['ht2fa'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- the token is signed and expiring; it is the credential.
	$uid       = horsetools_2fa_read_pending( $raw_token );
	$user      = $uid ? get_user_by( 'id', $uid ) : false;
	if ( ! $user ) {
		wp_safe_redirect( horsetools_2fa_login_url() );
		exit;
	}
	// Nothing is trusted from this request but the signed token. In particular
	// the cookie is NOT set here; horsetools_2fa_do_verify() does that, after
	// the code. redirect_to is confined by wp_safe_redirect() there.
	$redirect = ( isset( $_GET['redirect_to'] ) && is_string( $_GET['redirect_to'] ) ) ? wp_unslash( $_GET['redirect_to'] ) : admin_url(); // phpcs:ignore WordPress.Security.NonceVerification
	horsetools_2fa_prompt( $user, $redirect, false );
	exit;
}
add_action( 'login_form_horsetools_2fa_start', 'horsetools_2fa_start_handoff' );

add_action( 'wp_login', 'horsetools_2fa_after_login', 10, 2 );
function horsetools_2fa_after_login( $user_login, $user ) {
	if ( ! ( $user instanceof WP_User ) || ! horsetools_2fa_enabled( $user->ID ) ) { return; }
	if ( horsetools_2fa_device_trusted( $user->ID ) ) { return; }
	// First factor is done and the cookie is set — undo it and demand the code.
	wp_clear_auth_cookie();
	$redirect = ( isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) ? wp_unslash( $_REQUEST['redirect_to'] ) : admin_url();
	$remember = ! empty( $_POST['rememberme'] );
	horsetools_2fa_prompt( $user, $redirect, $remember );
	exit;
}
function horsetools_2fa_prompt( $user, $redirect, $remember, $error = '', $type = 'error' ) {
	$token = horsetools_2fa_pending_token( $user->ID );
	// Print our own notice instead of passing a WP_Error to login_header: the
	// "hide login errors" enumeration option filters login_errors down to one
	// generic string, which would otherwise mask "code sent" / "invalid code".
	login_header( __( 'Two-factor authentication', 'horse-tools' ), '', null );
	if ( '' !== $error ) {
		if ( 'success' === $type ) {
			echo '<p class="message">' . esc_html( $error ) . '</p>';
		} else {
			echo '<div id="login_error" class="notice notice-error">' . esc_html( $error ) . '</div>';
		}
	}
	$opts        = get_option( 'horsetools_settings', array() );
	$custom_slug = ( is_array( $opts ) && ! empty( $opts['custom-chan1'] ) && ! empty( $opts['custom-chan11'] ) && is_scalar( $opts['custom-chan11'] ) )
		? trim( (string) $opts['custom-chan11'] )
		: '';
	?>
	<form name="ht2fa" method="post" action="<?php echo esc_url( horsetools_2fa_login_url( array( 'action' => 'horsetools_2fa' ), 'login_post' ) ); ?>">
		<p>
			<label for="ht2fa_code"><?php esc_html_e( 'Authentication code', 'horse-tools' ); ?></label>
			<input type="text" name="horsetools_2fa_code" id="ht2fa_code" class="input" inputmode="numeric" autocomplete="one-time-code" value="" size="20" autofocus />
		</p>
		<p class="description"><?php esc_html_e( 'Enter the 6-digit code from your app, or a backup code.', 'horse-tools' ); ?></p>
		<?php if ( horsetools_2fa_recovery_allowed( 'email' ) || horsetools_2fa_tg_available( $user->ID ) ) : ?>
		<p style="font-size:13px">
			<?php esc_html_e( 'Lost your device?', 'horse-tools' ); ?>
			<?php if ( horsetools_2fa_recovery_allowed( 'email' ) ) : ?>
				<button type="submit" formaction="<?php echo esc_url( horsetools_2fa_login_url( array( 'action' => 'horsetools_2fa_email' ), 'login_post' ) ); ?>" class="button-link"><?php esc_html_e( 'Email me a code', 'horse-tools' ); ?></button>
			<?php endif; ?>
			<?php if ( horsetools_2fa_tg_available( $user->ID ) ) : ?>
				&middot; <button type="submit" formaction="<?php echo esc_url( horsetools_2fa_login_url( array( 'action' => 'horsetools_2fa_tg' ), 'login_post' ) ); ?>" class="button-link"><?php esc_html_e( 'Send a Telegram code', 'horse-tools' ); ?></button>
			<?php endif; ?>
		</p>
		<?php endif; ?>
		<p><label><input type="checkbox" name="horsetools_2fa_trust" value="1" /> <?php esc_html_e( 'Trust this device for 30 days', 'horse-tools' ); ?></label></p>
		<input type="hidden" name="horsetools_2fa_pending" value="<?php echo esc_attr( $token ); ?>" />
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect ); ?>" />
		<input type="hidden" name="rememberme" value="<?php echo $remember ? '1' : ''; ?>" />
		<?php if ( '' !== $custom_slug ) : ?>
			<input type="hidden" name="redirect_login" value="<?php echo esc_attr( $custom_slug ); ?>" />
		<?php endif; ?>
		<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Verify', 'horse-tools' ); ?>" /></p>
	</form>
	<?php
	login_footer();
}
// Verify step.
add_action( 'login_form_horsetools_2fa', 'horsetools_2fa_do_verify' );
function horsetools_2fa_do_verify() {
	$raw_pending = ( isset( $_POST['horsetools_2fa_pending'] ) && is_string( $_POST['horsetools_2fa_pending'] ) ) ? wp_unslash( $_POST['horsetools_2fa_pending'] ) : '';
	$uid  = horsetools_2fa_read_pending( $raw_pending );
	$user = $uid ? get_user_by( 'id', $uid ) : false;
	if ( ! $user ) { wp_safe_redirect( horsetools_2fa_login_url() ); exit; }

	$redirect = ( isset( $_POST['redirect_to'] ) && is_string( $_POST['redirect_to'] ) ) ? wp_unslash( $_POST['redirect_to'] ) : admin_url();
	$remember = ! empty( $_POST['rememberme'] );
	$code     = ( isset( $_POST['horsetools_2fa_code'] ) && is_string( $_POST['horsetools_2fa_code'] ) ) ? trim( (string) wp_unslash( $_POST['horsetools_2fa_code'] ) ) : '';

	// Cap wrong codes per user so the second factor can't be brute-forced by
	// someone who already has the password. After 10 tries, force a fresh login.
	$fkey = 'horsetools_2fa_fail_' . $uid;
	if ( (int) get_transient( $fkey ) >= 10 ) {
		wp_safe_redirect( horsetools_2fa_login_url() );
		exit;
	}

	$ok = horsetools_2fa_verify( horsetools_2fa_secret( $uid ), $code )
		|| horsetools_2fa_use_backup( $uid, $code )
		|| horsetools_2fa_use_recovery( $uid, $code );

	if ( ! $ok ) {
		// Feed the IP attempt-limiter too, so repeated 2FA failures also lock the IP.
		do_action( 'wp_login_failed', $user->user_login );
		set_transient( $fkey, (int) get_transient( $fkey ) + 1, 15 * MINUTE_IN_SECONDS );
		horsetools_2fa_prompt( $user, $redirect, $remember, __( 'Invalid code. Please try again.', 'horse-tools' ) );
		exit;
	}
	delete_transient( $fkey );
	if ( ! empty( $_POST['horsetools_2fa_trust'] ) ) { horsetools_2fa_trust_device( $uid ); }
	wp_set_auth_cookie( $uid, $remember );
	wp_safe_redirect( $redirect ? $redirect : admin_url() );
	exit;
}
// Recovery-send steps (re-show the prompt after sending).
function horsetools_2fa_send_step( $channel ) {
	$raw_pending = ( isset( $_POST['horsetools_2fa_pending'] ) && is_string( $_POST['horsetools_2fa_pending'] ) ) ? wp_unslash( $_POST['horsetools_2fa_pending'] ) : '';
	$uid  = horsetools_2fa_read_pending( $raw_pending );
	$user = $uid ? get_user_by( 'id', $uid ) : false;
	$allowed = ( 'tg' === $channel ) ? horsetools_2fa_tg_available( $uid ) : horsetools_2fa_recovery_allowed( $channel );
	if ( ! $user || ! $allowed ) { wp_safe_redirect( horsetools_2fa_login_url() ); exit; }
	$sent = horsetools_2fa_send_recovery( $user, $channel );
	$redirect = ( isset( $_POST['redirect_to'] ) && is_string( $_POST['redirect_to'] ) ) ? wp_unslash( $_POST['redirect_to'] ) : admin_url();
	$err_msg  = ( 'email' === $channel )
		? __( 'Could not send the recovery email. Check your site mail configuration.', 'horse-tools' )
		: __( 'Could not send the recovery code — message the bot first, then check your chat ID.', 'horse-tools' );
	horsetools_2fa_prompt( $user, $redirect, ! empty( $_POST['rememberme'] ),
		$sent ? __( 'A one-time code has been sent. Enter it above.', 'horse-tools' )
		      : $err_msg,
		$sent ? 'success' : 'error' );
	exit;
}
add_action( 'login_form_horsetools_2fa_email', function () { horsetools_2fa_send_step( 'email' ); } );
add_action( 'login_form_horsetools_2fa_tg', function () { horsetools_2fa_send_step( 'tg' ); } );
