<?php
/**
 * Plugin Name: Horse Tools
 * Plugin URI: https://github.com/tranduythuan/Horse-Tools
 * Description: All-in-one WordPress toolkit: contact chat button, custom login, media optimisation, SEO index, cleanup and more.
 * Version: 1.3.51
 * Author: Trần Duy Thuận
 * Author URI: https://tranduythuan.com/
 * Text Domain: horse-tools
 * Domain Path: /lang
 * Requires PHP: 8.2
 * Requires at least: 6.0
 * Tested up to: 7.1
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Horse Tools is a fork of Foxtool by Fox Theme (GPLv2), which is no longer
 * maintained by its original author. The original work is gratefully
 * acknowledged; this version has been rebranded, security-hardened and is
 * developed further by Trần Duy Thuận.
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

define( 'HORSETOOLS_VERSION', '1.3.51' );
define( 'HORSETOOLS_URL', plugin_dir_url( __FILE__ ) );
define( 'HORSETOOLS_DIR', plugin_dir_path( __FILE__ ) );
define( 'HORSETOOLS_BASE', plugin_basename( __FILE__ ) );

/**
 * Whether this request can reach the plugin's own machinery.
 *
 * is_admin() alone is the wrong test and has already cost us: WP-Cron runs
 * through wp-cron.php with no admin constant, so a file skipped for "not admin"
 * is also skipped for every scheduled task it registers — the task then fires
 * into nothing and WordPress reschedules it, silently, for ever. WP-CLI is here
 * for the same reason: activation and updates run there with no admin either.
 */
function horsetools_is_backend() {
	return is_admin()
		|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
		|| ( defined( 'DOING_CRON' ) && DOING_CRON )
		|| ( defined( 'WP_CLI' ) && WP_CLI );
}

include( HORSETOOLS_DIR . 'inc/registry.php' );
// Which web server is in front of PHP, and therefore whether an .htaccess this
// plugin writes means anything at all. Always loaded and deliberately tiny: the
// file guards below use it, and so does the cron-side check-in message.
include( HORSETOOLS_DIR . 'inc/server.php' );
include( HORSETOOLS_DIR . 'inc/http.php' );
// Validators for values printed into inline <style> blocks. Front-end code
// uses these, so they must never be behind the backend-only gate below.
include( HORSETOOLS_DIR . 'inc/css.php' );
// Sanitizing is what happens when settings are written, which only the admin
// screens, the activation migration and WP-CLI ever do. A page view never
// needs it.
if ( horsetools_is_backend() ) {
	include( HORSETOOLS_DIR . 'inc/sanitize.php' );
}
// Saving a screen that spans more than one option group. Needs the sanitizer,
// so it is loaded straight after it, and only where settings can be written.
if ( horsetools_is_backend() ) {
	include( HORSETOOLS_DIR . 'inc/save.php' );
}
// Self-update from GitHub Releases. Backend rather than admin-only: the update
// check also runs from WP-Cron, and the injected package URL is what lets the
// SERVER download new versions directly from GitHub instead of the owner
// uploading the ZIP through the browser. A visitor's page view is the one case
// that never needs any of it.
if ( horsetools_is_backend() ) {
	include( HORSETOOLS_DIR . 'inc/update.php' );
}
// Which domains this site links to on purpose, and taking the value out of a
// link to one it does not. Front end as well as admin: this is the only part
// of the watching that acts rather than reports, and it acts while the page is
// being rendered. The inventory and the review screen stay behind is_admin().
include( HORSETOOLS_DIR . 'inc/link-list.php' );
include( HORSETOOLS_DIR . 'inc/link-guard.php' );
if ( is_admin() ) {
	include( HORSETOOLS_DIR . 'inc/ui.php' );
	include( HORSETOOLS_DIR . 'inc/health.php' );
	// Reports whether this site's signing keys live in a file or in the
	// database. Everything the plugin signs — PHP snippets, trusted devices —
	// is only as strong as that answer, and nothing else says it out loud.
	include( HORSETOOLS_DIR . 'inc/salt.php' );
	// One batched walk over published content, shared by the watchers below, so
	// eight hundred post bodies are read once rather than once each.
	// The owner's decisions, fingerprinted into a file as well as the database,
	// so that a hand at the database alone cannot quietly approve itself.
	include( HORSETOOLS_DIR . 'inc/anchor.php' );
	include( HORSETOOLS_DIR . 'inc/watch-scan.php' );
	// Watches the site's own phone numbers, Zalo, Messenger and email for
	// changes. Swapping a hotline is the most direct attack on a shop there is,
	// and the one that leaves nothing behind to search for.
	include( HORSETOOLS_DIR . 'inc/watch-contact.php' );
	// Holds the complete set of domains the content links to, so that "this one
	// was not here yesterday" becomes a question a computer can answer. This is
	// the watcher aimed squarely at links added quietly to old posts.
	include( HORSETOOLS_DIR . 'inc/watch-links.php' );
	// Looks for the handful of files that should never sit in a web root — a
	// stray wp-config copy, a database dump, a .git directory — and says so only
	// when one is actually there.
	include( HORSETOOLS_DIR . 'inc/watch-exposure.php' );
	// Whether this site is allowed to send mail as its own domain, read from
	// DNS, and whether anybody has ever confirmed that a message arrived.
	include( HORSETOOLS_DIR . 'inc/mail-presets.php' );
	include( HORSETOOLS_DIR . 'inc/mail-dns.php' );
	include( HORSETOOLS_DIR . 'inc/mail-proof.php' );
}
// The check-in message and the channel it goes out on. Backend rather than
// admin-only, and deliberately: the beat is driven by WP-Cron as well as by
// admin page loads, and WP-Cron is not is_admin(). Gating these two on is_admin()
// would register the cron hook only in requests where cron never runs — which is
// exactly how this plugin once shipped a scheduled task that never fired once.
if ( horsetools_is_backend() ) {
	include( HORSETOOLS_DIR . 'inc/alert.php' );
	include( HORSETOOLS_DIR . 'inc/watch-heartbeat.php' );
}
include( HORSETOOLS_DIR . 'inc/horsetools.php' );
include( HORSETOOLS_DIR . 'inc/code.php' );
include( HORSETOOLS_DIR . 'modal/modal.php' );

/**
 * Admin pages that belong to this plugin. Used to scope asset loading.
 */
function horsetools_current_admin_page() {
	if ( ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) ) {
		return '';
	}
	return sanitize_key( wp_unslash( $_GET['page'] ) );
}

function horsetools_is_plugin_screen() {
	return strpos( horsetools_current_admin_page(), 'horsetools-' ) === 0;
}

function horsetools_customize_enqueue() {
	// Only on this plugin's own screens. Without the guard every logged-in
	// user — including subscribers on profile.php — downloaded the admin CSS,
	// the icon font and the colour picker, and learned the plugin's exact
	// version from the ?ver= query arg.
	if ( ! horsetools_is_plugin_screen() ) {
		return;
	}
	wp_enqueue_style( 'horsetools-icon', HORSETOOLS_URL . 'link/tabler/tabler-icons.css', array(), HORSETOOLS_VERSION );
	wp_enqueue_style( 'horsetools-css', HORSETOOLS_URL . 'link/htadmin.css', array(), HORSETOOLS_VERSION );
	// Load the admin script and colour picker in the HEAD, not the footer. On
	// some hosts a heavy admin page drops the plugin's footer <script> tags (the
	// tab handler, colour picker, sidebar search and dependent toggles all went
	// missing on one site while the CSS in the head loaded fine). The head is
	// printed reliably there, and htadmin.js only touches the DOM on
	// DOMContentLoaded, so head loading is safe. jQuery is declared as a
	// dependency so it is always present first.
	wp_enqueue_script( 'horsetools-js', HORSETOOLS_URL . 'link/htadmin.js', array( 'jquery' ), HORSETOOLS_VERSION, false );
	wp_localize_script(
		'horsetools-js',
		'horsetoolsL10n',
		array(
			'mediaTitle'  => __( 'Select media', 'horse-tools' ),
			'mediaButton' => __( 'Use this image', 'horse-tools' ),
		)
	);
	wp_enqueue_style( 'coloris-css', HORSETOOLS_URL . 'link/color/coloris.css', array(), HORSETOOLS_VERSION );
	wp_enqueue_script( 'coloris-js', HORSETOOLS_URL . 'link/color/coloris.js', array(), HORSETOOLS_VERSION, false );
}
add_action( 'admin_enqueue_scripts', 'horsetools_customize_enqueue' );

/**
 * Tab switching must never depend on the external admin script loading. Some
 * hosts run cache/optimise/security plugins (LiteSpeed, WP Rocket, etc.) that
 * defer, combine or drop plugin footer scripts — when that happens to
 * link/htadmin.js the inline onclick="httab(...)" throws "httab is not defined"
 * and every tab is stuck. Printing a self-contained httab() in the head (not
 * enqueued, so optimisers leave it alone) guarantees the tabs always work; when
 * htadmin.js does load it simply redefines httab with the same behaviour.
 */
function horsetools_inline_tab_fallback() {
	if ( ! horsetools_is_plugin_screen() ) {
		return;
	}
	?>
<script id="horsetools-tab-fallback">
window.httab = window.httab || function (evt, tabname) {
	var x = document.getElementsByClassName('htbox'), i;
	for (i = 0; i < x.length; i++) { x[i].style.display = 'none'; }
	var s = document.getElementsByClassName('sotab');
	for (i = 0; i < s.length; i++) { s[i].className = s[i].className.replace(/\bsotab-select\b/g, '').trim(); }
	var pane = document.getElementById(tabname);
	if (pane) { pane.style.display = 'block'; }
	if (evt && evt.currentTarget) { evt.currentTarget.className = (evt.currentTarget.className.replace(/\bsotab-select\b/g, '').trim() + ' sotab-select').trim(); }
	try { localStorage.setItem('htranksel', tabname); } catch (e) {}
	if (window.jQuery) { jQuery('.ht-dev').each(function () { var ed = jQuery(this).data('CodeMirrorInstance'); if (ed) { ed.refresh(); } }); }
};
</script>
	<?php
}
add_action( 'admin_head', 'horsetools_inline_tab_fallback' );

/**
 * Which admin screens need a given heavy asset.
 *
 * These lists used to name the per-module screens directly. Those screens
 * became tabs during the regrouping, so the names stopped matching anything
 * and the assets silently stopped loading — the code boxes lose their editor
 * and the image pickers their media library, with no error to notice.
 *
 * @param string $asset media | codemirror | select2
 * @return string[]
 */
function horsetools_screens_needing( $asset ) {
	$map = array(
		'media'      => array( 'horsetools-options', 'horsetools-customers-options', 'horsetools-content-options', 'horsetools-display-options', 'horsetools-security-options', 'horsetools-speed-options' ),
		'codemirror' => array( 'horsetools-tools-options', 'horsetools-customers-options' ),
		'select2'    => array( 'horsetools-font-options', 'horsetools-display-options' ),
	);
	return isset( $map[ $asset ] ) ? $map[ $asset ] : array();
}

function horsetools_enqueue_media_uploader() {
	$page = horsetools_current_admin_page();

	if ( function_exists( 'wp_enqueue_media' ) && in_array( $page, horsetools_screens_needing( 'media' ), true ) ) {
		wp_enqueue_media();
		wp_enqueue_editor();
	}

	if ( in_array( $page, horsetools_screens_needing( 'codemirror' ), true ) ) {
		wp_enqueue_style( 'codemirror-horsetools', HORSETOOLS_URL . 'link/codeline/codemirror.css', array(), '6.65.7' );
		wp_enqueue_script( 'codemirror-horsetools', HORSETOOLS_URL . 'link/codeline/codemirror.js', array(), '6.65.7', true );
		wp_enqueue_script( 'perl-horsetools', HORSETOOLS_URL . 'link/codeline/perl.js', array( 'codemirror-horsetools' ), '6.65.7', true );
		wp_enqueue_style( 'abbott-horsetools', HORSETOOLS_URL . 'link/codeline/cobalt.css', array(), '6.65.7' );
		wp_enqueue_script( 'search-horsetools', HORSETOOLS_URL . 'link/codeline/search.js', array( 'codemirror-horsetools' ), '6.65.7', true );
		wp_enqueue_script( 'searchcursor-horsetools', HORSETOOLS_URL . 'link/codeline/searchcursor.js', array( 'codemirror-horsetools' ), '6.65.7', true );
		wp_enqueue_script( 'dialog-horsetools', HORSETOOLS_URL . 'link/codeline/dialog.js', array( 'codemirror-horsetools' ), '6.65.7', true );
		wp_enqueue_style( 'dialog-horsetools', HORSETOOLS_URL . 'link/codeline/dialog.css', array(), '6.65.7' );
	}

	if ( in_array( $page, horsetools_screens_needing( 'select2' ), true ) ) {
		wp_enqueue_script( 'select2-horsetools', HORSETOOLS_URL . 'link/select2.js', array( 'jquery' ), '4.1.0', true );
		wp_enqueue_style( 'select2-horsetools', HORSETOOLS_URL . 'link/select2.css', array(), '4.1.0' );
	}
}
add_action( 'admin_enqueue_scripts', 'horsetools_enqueue_media_uploader' );

function horsetools_enqueue_home() {
	global $horsetools_options, $horsetools_extend_options, $horsetools_notify_options, $horsetools_search_options;

	// jQuery used to be enqueued here unconditionally on every front-end page.
	// link/index.js contains no jQuery at all, and on a block theme that has no
	// jQuery dependency of its own this plugin was single-handedly adding ~30 KB
	// to every page — from the plugin whose first tab is "Optimize". Only load
	// link/index.js when a front-end consumer (chat, notify bar, or external
	// link marker) is active; search modal declares jQuery as its own dependency.
	// (Lazy-load is now native and the lightbox engines are vanilla JS.)
	$need_index = ! empty( $horsetools_options['chat'] )
		|| ! empty( $horsetools_options['post-out1'] )
		|| ( ! empty( $horsetools_extend_options['notify'] ) && ! empty( $horsetools_notify_options['notify-notis1'] ) );

	if ( $need_index ) {
		wp_enqueue_script( 'horsetools-index', HORSETOOLS_URL . 'link/index.js', array(), HORSETOOLS_VERSION, true );
	}

	if ( ! empty( $horsetools_extend_options['search'] ) && ! empty( $horsetools_search_options['main-search1'] ) ) {
		wp_enqueue_script( 'jquery-modal', HORSETOOLS_URL . 'link/jquery-modal.js', array( 'jquery' ), HORSETOOLS_VERSION, true );
	}
}
add_action( 'wp_enqueue_scripts', 'horsetools_enqueue_home' );

function horsetools_settings_about( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( admin_url( 'admin.php?page=horsetools-options' ) ) . '">' . esc_html__( 'Settings', 'horse-tools' ) . '</a>'
	);
	return $links;
}
add_filter( 'plugin_action_links_' . HORSETOOLS_BASE, 'horsetools_settings_about' );

/**
 * One-time import of settings from a previously installed Foxtool instance.
 * Only runs when the Horse Tools option does not exist yet, so it never
 * overwrites anything the site owner has already configured here.
 */
function horsetools_migrate_legacy_options() {
	$groups = array(
		'settings',
		'clean_settings',
		'code_settings',
		'extend_settings',
		'fontset_settings',
		'font_settings',
		'redirects_settings',
		'gindex_settings',
		'toc_settings',
		'ads_settings',
		'notify_settings',
		'shortcode_settings',
		'search_settings',
		'debug_settings',
	);

	if ( ! function_exists( 'horsetools_sanitize_callbacks' ) && file_exists( HORSETOOLS_DIR . 'inc/sanitize.php' ) ) {
		include_once HORSETOOLS_DIR . 'inc/sanitize.php';
	}
	$callbacks = function_exists( 'horsetools_sanitize_callbacks' ) ? horsetools_sanitize_callbacks() : array();

	foreach ( $groups as $group ) {
		$legacy = get_option( 'foxtool_' . $group, null );
		if ( null === $legacy ) {
			continue;
		}
		$new_key = 'horsetools_' . $group;
		if ( false !== get_option( $new_key, false ) ) {
			continue;
		}
		if ( is_string( $legacy ) ) {
			$decoded = json_decode( $legacy, true );
			if ( is_array( $decoded ) ) {
				$legacy = $decoded;
			}
		}
		if ( ! is_array( $legacy ) ) {
			continue;
		}
		// Run the imported blob through the sanitizer explicitly. add_option()
		// fires sanitize_option_{$option}, but that filter is installed by
		// register_setting() on admin_init — which has already run by the time
		// the activation hook fires — so an unsanitized Foxtool blob would
		// otherwise land in the database verbatim.
		if ( isset( $callbacks[ $new_key ] ) && function_exists( $callbacks[ $new_key ] ) ) {
			$legacy = call_user_func( $callbacks[ $new_key ], $legacy );
		} elseif ( function_exists( 'horsetools_sanitize_settings_array' ) ) {
			$legacy = horsetools_sanitize_settings_array( $legacy );
		}
		add_option( $new_key, $legacy );
	}
}

function horsetools_activation() {
	horsetools_migrate_legacy_options();
}
register_activation_hook( __FILE__, 'horsetools_activation' );

/**
 * Jobs that have to run once after an update.
 *
 * Not the activation hook: WordPress does not fire that when a plugin is
 * updated in place, which is how every update reaches a site. Keyed on the
 * version so it costs one option read per admin request and nothing else.
 */
function horsetools_housekeeping() {
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( HORSETOOLS_VERSION === get_option( 'horsetools_housekeeping' ) ) {
		return;
	}

	// Up to 1.3.12 the Debug module kept a copy of wp-config.php beside itself,
	// named wp-config.php.horsetools.bak. The intent was a way back after a bad
	// write; the effect was that .bak is not a PHP extension, so a web server
	// hands the file over as plain text — database password, every salt, the
	// table prefix — to anyone who guesses the name. An .htaccess would not have
	// helped on nginx. The backup is gone (wp-config.php is written atomically
	// now); this removes any copy already sitting on a site.
	foreach ( array( ABSPATH, trailingslashit( dirname( ABSPATH ) ) ) as $horsetools_dir ) {
		$horsetools_stale = $horsetools_dir . 'wp-config.php.horsetools.bak';
		if ( file_exists( $horsetools_stale ) ) {
			@unlink( $horsetools_stale ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}

	// 1.3.48: Migrate legacy ordinal plugin hiding (horsetools-pu<N>) to
	// deterministic basename hash (horsetools-hp-<md5>).
	$settings = get_option( 'horsetools_settings' );
	if ( is_array( $settings ) && function_exists( 'get_plugins' ) ) {
		$migrated = false;
		$all_plugins = get_plugins();
		$plugin_keys = array_keys( $all_plugins );
		foreach ( $settings as $k => $val ) {
			if ( 1 === (int) $val && preg_match( '/^horsetools-pu(\d+)$/', $k, $m ) ) {
				$idx = (int) $m[1] - 1;
				if ( isset( $plugin_keys[ $idx ] ) ) {
					$settings[ 'horsetools-hp-' . md5( $plugin_keys[ $idx ] ) ] = 1;
				}
				unset( $settings[ $k ] );
				$migrated = true;
			}
		}
		if ( $migrated ) {
			update_option( 'horsetools_settings', $settings );
		}
	}

	update_option( 'horsetools_housekeeping', HORSETOOLS_VERSION, true );
}
add_action( 'admin_init', 'horsetools_housekeeping', 5 );

/**
 * On deactivation, drop the scheduled cleanup event. wp_clear_scheduled_hook()
 * is always available, so this works whether or not the Clean module was
 * loaded this request.
 */
function horsetools_deactivation() {
	wp_clear_scheduled_hook( 'horsetools_scheduled_clean' );
	wp_clear_scheduled_hook( 'horsetools_tables_sync' );
	wp_clear_scheduled_hook( 'horsetools_heartbeat_cron' );
}
register_deactivation_hook( __FILE__, 'horsetools_deactivation' );
