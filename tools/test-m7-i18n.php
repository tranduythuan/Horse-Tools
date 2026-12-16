<?php
/**
 * Milestone 7 Regression & Unit Test Suite:
 * - tools/make-pot.php (domain filtering, multiline, _n/_x/_nx, --check, stale multiline .po check)
 * - tools/po-lib.php (roundtrip, fuzzy skipping, duplicate guard, SORT_STRING MO order, 12 shipped .mo files)
 * - tools/check-translations.php & tools/i18n-status.php (CLI checks + counterfactual missing/placeholder tests)
 * - Language switcher parity (inc/horsetools.php + main/page/ht-setting.php, 14 options, 12 locales, English filters)
 * - Escaping, security, sanitize compat & zero tools/ temp-file pollution
 *
 * Usage: php tools/test-m7-i18n.php
 */

require_once __DIR__ . '/po-lib.php';
require_once __DIR__ . '/e2e/lib/wp-shim.php';

$m7_pass = 0;
$m7_fail = 0;

function m7_eq( $got, $want, $what ) {
	global $m7_pass, $m7_fail;
	if ( $got === $want ) {
		$m7_pass++;
		echo "  ok    $what\n";
	} else {
		$m7_fail++;
		echo '  FAIL  ' . $what . ' — got ' . var_export( $got, true ) . ', expected ' . var_export( $want, true ) . "\n";
	}
}

function m7_ok( $cond, $what ) {
	m7_eq( (bool) $cond, true, $what );
}

function m7_rmdir_recursive( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $it as $item ) {
		$item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
	}
	@rmdir( $dir );
}

$m7_tmp_dirs = array();
register_shutdown_function(
	function () use ( &$m7_tmp_dirs ) {
		foreach ( $m7_tmp_dirs as $d ) {
			m7_rmdir_recursive( $d );
		}
	}
);

function m7_make_tmp_dir( $prefix ) {
	global $m7_tmp_dirs;
	$dir = rtrim( sys_get_temp_dir(), '/\\' ) . DIRECTORY_SEPARATOR . $prefix . '_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) );
	mkdir( $dir, 0777, true );
	$m7_tmp_dirs[] = $dir;
	return $dir;
}

function m7_run_php( array $args ) {
	$php = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
	$q   = function ( $s ) {
		if ( DIRECTORY_SEPARATOR === '\\' ) {
			$s = (string) $s;
			if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
				return $s;
			}
			return '"' . str_replace( '"', '\"', $s ) . '"';
		}
		return escapeshellarg( (string) $s );
	};
	$parts = array( $q( $php ) );
	foreach ( $args as $a ) {
		$parts[] = $q( $a );
	}
	$cmd   = implode( ' ', $parts );
	$opts  = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
	$desc  = array(
		0 => array( 'pipe', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$proc  = proc_open( $cmd, $desc, $pipes, HORSETOOLS_REPO_ROOT, null, $opts );
	if ( ! is_resource( $proc ) ) {
		return array( 'exit' => -1, 'stdout' => '', 'stderr' => 'proc_open failed' );
	}
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$code = proc_close( $proc );
	return array(
		'exit'   => (int) $code,
		'stdout' => str_replace( "\r\n", "\n", (string) $stdout ),
		'stderr' => str_replace( "\r\n", "\n", (string) $stderr ),
	);
}

/* =========================================================================
 * 1. tools/make-pot.php: Domain filtering, multiline, _n/_x/_nx & --check
 * ========================================================================= */
echo "\n1. tools/make-pot.php extraction, domain filtering & --check\n";

$pot_sandbox = m7_make_tmp_dir( 'ht_m7_pot' );
mkdir( $pot_sandbox . '/inc', 0777, true );
mkdir( $pot_sandbox . '/page', 0777, true );
mkdir( $pot_sandbox . '/lang', 0777, true );

file_put_contents(
	$pot_sandbox . '/inc/sample.php',
	"<?php\n"
	. "\$a = __( 'Single literal', 'horse-tools' );\n"
	. "\$b = esc_html__( \"Double literal\", 'horse-tools' );\n"
	. "\$c = __( 'First ' . 'Second', 'horse-tools' );\n"
	. "\$d = __( \"Line one\\nLine two\", 'horse-tools' );\n"
	. "\$e = _n( '%d item', '%d items', \$n, 'horse-tools' );\n"
	. "\$f = _x( 'Open', 'button', 'horse-tools' );\n"
	. "\$g = _nx( '%d post', '%d posts', \$n, 'table', 'horse-tools' );\n"
	. "\$h = __( \$arr[0], 'horse-tools' );\n"
	. "\$i = __( 'Wrong domain string', 'woocommerce' );\n"
	. "\$j = __( 'Missing domain string' );\n"
	. "\$obj->__( 'Method call ignored', 'horse-tools' );\n"
);
file_put_contents(
	$pot_sandbox . '/page/503.php',
	"<?php\n_e( 'Maintenance active', 'horse-tools' );\n"
);
file_put_contents(
	$pot_sandbox . '/lang/horse-tools-vi.po',
	implode(
		"\n",
		array(
			'msgid ""',
			'msgstr ""',
			'"Content-Type: text/plain; charset=UTF-8\n"',
			'',
			'msgid "Single literal"',
			'msgstr "Chuỗi đơn"',
			'',
			'msgid ""',
			'"Stale wrapped\n"',
			'"multiline entry"',
			'msgstr "Bản dịch cũ"',
			'',
		)
	)
);

$pot_res = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', $pot_sandbox ) );
m7_eq( $pot_res['exit'], 0, 'make-pot.php exits 0 on temp plugin' );
m7_ok( false !== strpos( $pot_res['stdout'], '1 of 2 msgids no longer in source' ), 'make-pot.php stale check parses multiline .po msgid accurately' );

$gen_pot_raw = file_get_contents( $pot_sandbox . '/lang/horse-tools.pot' );
$gen_pot     = horsetools_read_po( $pot_sandbox . '/lang/horse-tools.pot' );
m7_ok( array_key_exists( 'Single literal', $gen_pot ), 'POT includes single-quoted horse-tools string' );
m7_ok( array_key_exists( 'Double literal', $gen_pot ), 'POT includes double-quoted horse-tools string' );
m7_ok( array_key_exists( 'First Second', $gen_pot ), 'POT includes concatenated literal' );
m7_ok( array_key_exists( "Line one\nLine two", $gen_pot ), 'POT includes multiline literal' );
m7_ok( array_key_exists( '%d item', $gen_pot ), 'POT includes _n() singular' );
m7_ok( array_key_exists( 'Open', $gen_pot ), 'POT includes _x() string' );
m7_ok( array_key_exists( '%d post', $gen_pot ), 'POT includes _nx() singular' );
m7_ok( array_key_exists( 'Maintenance active', $gen_pot ), 'POT includes page/503.php string' );
m7_ok( ! array_key_exists( 'Wrong domain string', $gen_pot ), 'POT excludes non-horse-tools domain' );
m7_ok( ! array_key_exists( 'Missing domain string', $gen_pot ), 'POT excludes call without domain' );
m7_ok( ! array_key_exists( 'Method call ignored', $gen_pot ), 'POT excludes $obj->__() method call' );
m7_ok( false !== strpos( $gen_pot_raw, 'msgctxt "button"' ), 'POT emits msgctxt for _x()' );
m7_ok( false !== strpos( $gen_pot_raw, 'msgctxt "table"' ), 'POT emits msgctxt for _nx()' );
m7_ok( false !== strpos( $gen_pot_raw, 'msgid_plural "%d posts"' ), 'POT emits msgid_plural for _nx()' );

$chk_ok = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', '--check', $pot_sandbox ) );
m7_eq( $chk_ok['exit'], 0, 'make-pot.php --check exits 0 when POT is fresh' );

file_put_contents( $pot_sandbox . '/inc/sample.php', "\n__( 'Added later', 'horse-tools' );\n", FILE_APPEND );
$chk_stale = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', '--check', $pot_sandbox ) );
m7_eq( $chk_stale['exit'], 1, 'make-pot.php --check exits 1 when source diverges from POT' );

/* =========================================================================
 * 2. tools/po-lib.php: Roundtrip, fuzzy skip, duplicate guard & SORT_STRING
 * ========================================================================= */
echo "\n2. tools/po-lib.php roundtrip, fuzzy handling & MO sort order\n";

$po_sandbox = m7_make_tmp_dir( 'ht_m7_polib' );
$test_po    = $po_sandbox . '/sample.po';
$test_mo    = $po_sandbox . '/sample.mo';

file_put_contents(
	$test_po,
	implode(
		"\n",
		array(
			'msgid ""',
			'msgstr ""',
			'"Content-Type: text/plain; charset=UTF-8\n"',
			'',
			'msgid "301"',
			'msgstr "301"',
			'',
			'msgid "Blank entry"',
			'msgstr ""',
			'',
			'#, fuzzy',
			'msgid "Fuzzy entry"',
			'msgstr "Old fuzzy guess"',
			'',
			'msgid "✓ Checkmark"',
			'msgstr "✓ Đã bật"',
			'',
		)
	)
);

$parsed = horsetools_read_po( $test_po );
m7_eq( isset( $parsed[''] ), false, 'horsetools_read_po drops header' );
m7_eq( $parsed['301'], '301', 'horsetools_read_po reads numeric key "301"' );
m7_eq( $parsed['Blank entry'], '', 'horsetools_read_po reads blank msgstr' );
m7_eq( isset( $parsed['Fuzzy entry'] ), false, 'horsetools_read_po skips #, fuzzy entry' );
m7_eq( $parsed['✓ Checkmark'], '✓ Đã bật', 'horsetools_read_po reads UTF-8 entry' );

$appended = horsetools_append_po(
	$test_po,
	array(
		'Blank entry' => 'Đã điền',
		'New key'     => 'Khóa mới',
		'301'         => 'Should not overwrite',
	)
);
m7_eq( $appended, 2, 'horsetools_append_po updates blank msgstr and appends new entry without duplicating' );
$parsed_after = horsetools_read_po( $test_po );
m7_eq( $parsed_after['Blank entry'], 'Đã điền', 'blank msgstr updated in place' );
m7_eq( $parsed_after['New key'], 'Khóa mới', 'new key appended' );
m7_eq( $parsed_after['301'], '301', 'existing translated entry preserved' );
m7_eq( substr_count( file_get_contents( $test_po ), 'msgid "Blank entry"' ), 1, 'no duplicate msgid "Blank entry" created' );

$mo_count = horsetools_write_mo(
	$test_mo,
	array(
		'✓ Checkmark' => '✓ Đã bật',
		'404'         => '404',
		'301'         => '301',
		'Alpha'       => 'Alpha',
	),
	"Content-Type: text/plain; charset=UTF-8\n"
);
m7_eq( $mo_count, 5, 'horsetools_write_mo returns 5 (4 entries + 1 header)' );
$mo_verify = horsetools_verify_mo( $test_mo, 5 );
m7_eq( $mo_verify['ok'], true, 'horsetools_write_mo produces strict strcmp()-ordered MO even with numeric keys "301", "404"' );

$shipped_locales = array( 'ar', 'de_DE', 'es_ES', 'fr_FR', 'hi_IN', 'id_ID', 'ja', 'pt_BR', 'ru_RU', 'th', 'vi', 'zh_CN' );
foreach ( $shipped_locales as $loc ) {
	$po_f = HORSETOOLS_REPO_ROOT . "/lang/horse-tools-{$loc}.po";
	$mo_f = HORSETOOLS_REPO_ROOT . "/lang/horse-tools-{$loc}.mo";
	$e    = horsetools_read_po( $po_f );
	$non_empty = 0;
	foreach ( $e as $v ) {
		if ( '' !== $v ) {
			$non_empty++;
		}
	}
	$vr = horsetools_verify_mo( $mo_f, $non_empty + 1 );
	m7_eq( $vr['ok'], true, "Shipped .mo verified for {$loc} ({$vr['count']} entries, sorted): " . $vr['error'] );
}

/* =========================================================================
 * 3. tools/check-translations.php & tools/i18n-status.php
 * ========================================================================= */
echo "\n3. tools/check-translations.php & tools/i18n-status.php\n";

$repo_pot_chk = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', '--check' ) );
m7_eq( $repo_pot_chk['exit'], 0, 'Repo make-pot.php --check exits 0' );

$repo_cnt = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/check-translations.php', '--count' ) );
m7_eq( $repo_cnt['exit'], 0, 'Repo check-translations.php --count exits 0' );
m7_eq( trim( $repo_cnt['stdout'] ), '0', 'Repo check-translations.php --count outputs 0' );

$repo_all = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/check-translations.php', '--all' ) );
m7_eq( $repo_all['exit'], 0, 'Repo check-translations.php --all exits 0 across all 12 locales' );

$repo_stat = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/i18n-status.php', '--all' ) );
m7_eq( $repo_stat['exit'], 0, 'Repo i18n-status.php --all exits 0' );
m7_ok( false !== strpos( $repo_stat['stdout'], 'Template:' ), 'i18n-status.php outputs Template: summary' );

// Counterfactual placeholder mismatch test on isolated sandbox.
$chk_sandbox = m7_make_tmp_dir( 'ht_m7_chk' );
mkdir( $chk_sandbox . '/lang', 0777, true );
file_put_contents( $chk_sandbox . '/horse-tools.php', "<?php\n__( 'Hello %s', 'horse-tools' );\n" );
foreach ( $shipped_locales as $loc ) {
	$po_p = $chk_sandbox . "/lang/horse-tools-{$loc}.po";
	$mo_p = $chk_sandbox . "/lang/horse-tools-{$loc}.mo";
	$tr   = ( 'de_DE' === $loc ) ? 'Hallo %d' : 'Translated %s';
	file_put_contents( $po_p, "msgid \"\"\nmsgstr \"\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\nmsgid \"Hello %s\"\nmsgstr \"{$tr}\"\n" );
	horsetools_write_mo( $mo_p, array( 'Hello %s' => $tr ), "Content-Type: text/plain; charset=UTF-8\n" );
}
$cf_bad = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/check-translations.php', '--all', $chk_sandbox ) );
m7_eq( $cf_bad['exit'], 1, 'check-translations.php --all catches placeholder mismatch (%s vs %d)' );
m7_ok( false !== strpos( $cf_bad['stdout'], 'ph_err=1' ), 'check-translations.php --all reports ph_err=1' );

/* =========================================================================
 * 4. Language Switcher UI & Loader Parity (inc/horsetools.php + ht-setting.php)
 * ========================================================================= */
echo "\n4. Language switcher parity (14 options, 12 locales, English filters)\n";

ht_e2e_boot_plugin(
	array(
		'context' => array( 'is_admin' => true ),
		'options' => array(
			'horsetools_settings' => array(),
		),
	)
);

$lang_opts = horsetools_language_options();
m7_eq( count( $lang_opts ), 14, 'horsetools_language_options() returns all 14 choices' );
foreach ( array( 'Automatic', 'English', 'Việt Nam', 'Indonesia', 'ar', 'de_DE', 'es_ES', 'fr_FR', 'hi_IN', 'ja', 'pt_BR', 'ru_RU', 'th', 'zh_CN' ) as $k ) {
	m7_ok( isset( $lang_opts[ $k ] ), "Language option key '{$k}' present" );
}

m7_eq( horsetools_resolve_locale( '' ), '', 'Empty language resolves to Automatic' );
m7_eq( horsetools_resolve_locale( 'Automatic' ), '', 'Automatic resolves to empty' );
m7_eq( horsetools_resolve_locale( 'English' ), 'en_US', 'English resolves to en_US' );
m7_eq( horsetools_resolve_locale( 'Việt Nam' ), 'vi', 'Việt Nam resolves to vi' );
m7_eq( horsetools_resolve_locale( 'vi' ), 'vi', 'Alias vi resolves to vi' );
m7_eq( horsetools_resolve_locale( 'Indonesia' ), 'id_ID', 'Indonesia resolves to id_ID' );
m7_eq( horsetools_resolve_locale( 'id_ID' ), 'id_ID', 'Alias id_ID resolves to id_ID' );
m7_eq( horsetools_resolve_locale( 'ja' ), 'ja', 'ja resolves to ja' );
m7_eq( horsetools_resolve_locale( 'unknown_ZZ' ), '', 'Unknown locale falls back to Automatic' );

// Default unset -> Automatic selected.
$GLOBALS['horsetools_options'] = array();
ob_start();
include HORSETOOLS_DIR . 'main/page/ht-setting.php';
$html_default = ob_get_clean();
m7_ok( (bool) preg_match( '~<option value="Automatic"[^>]*selected~', $html_default ), 'Unset lang selects Automatic by default' );
foreach ( array_keys( $lang_opts ) as $k ) {
	m7_ok( false !== strpos( $html_default, 'value="' . htmlspecialchars( $k, ENT_QUOTES, 'UTF-8' ) . '"' ), "ht-setting.php renders option value='{$k}'" );
}

// Alias 'vi' normalizes to 'Việt Nam' selected; 'id_ID' normalizes to 'Indonesia' selected.
$GLOBALS['horsetools_options'] = array( 'lang' => 'vi' );
ob_start();
include HORSETOOLS_DIR . 'main/page/ht-setting.php';
$html_vi_alias = ob_get_clean();
m7_ok( (bool) preg_match( '~<option value="Việt Nam"[^>]*selected~', $html_vi_alias ), "Alias 'vi' marks 'Việt Nam' selected" );

$GLOBALS['horsetools_options'] = array( 'lang' => 'id_ID' );
ob_start();
include HORSETOOLS_DIR . 'main/page/ht-setting.php';
$html_id_alias = ob_get_clean();
m7_ok( (bool) preg_match( '~<option value="Indonesia"[^>]*selected~', $html_id_alias ), "Alias 'id_ID' marks 'Indonesia' selected" );

// Loader test across Automatic, English, and all 12 locales (+ aliases).
$GLOBALS['ht_e2e_state']['loaded_textdomains'] = array();
$GLOBALS['horsetools_options'] = array( 'lang' => 'Automatic' );
horsetools_load_textdomain();
m7_ok( isset( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] ), 'Automatic calls load_plugin_textdomain' );
m7_ok( false !== strpos( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'], '/lang/' ), 'Automatic loads /lang/ path' );

$GLOBALS['ht_e2e_state']['loaded_textdomains'] = array();
$GLOBALS['horsetools_options'] = array( 'lang' => 'English' );
horsetools_load_textdomain();
m7_eq( isset( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] ), false, 'English does not load any .mo file' );
m7_eq( apply_filters( 'plugin_locale', 'vi', 'horse-tools' ), 'en_US', 'English forces plugin_locale=en_US for horse-tools' );
m7_eq( apply_filters( 'plugin_locale', 'vi', 'other-plugin' ), 'vi', 'plugin_locale leaves other domains untouched' );
m7_eq( apply_filters( 'override_load_textdomain', false, 'horse-tools', 'x.mo' ), true, 'English blocks JIT loading via override_load_textdomain for horse-tools' );
m7_eq( apply_filters( 'override_load_textdomain', false, 'other-plugin', 'x.mo' ), false, 'override_load_textdomain leaves other domains untouched' );

$loader_cases = array(
	'Việt Nam'  => 'vi',
	'vi'        => 'vi',
	'Indonesia' => 'id_ID',
	'id_ID'     => 'id_ID',
	'ar'        => 'ar',
	'de_DE'     => 'de_DE',
	'es_ES'     => 'es_ES',
	'fr_FR'     => 'fr_FR',
	'hi_IN'     => 'hi_IN',
	'ja'        => 'ja',
	'pt_BR'     => 'pt_BR',
	'ru_RU'     => 'ru_RU',
	'th'        => 'th',
	'zh_CN'     => 'zh_CN',
);
foreach ( $loader_cases as $opt_val => $expected_loc ) {
	$GLOBALS['ht_e2e_state']['loaded_textdomains'] = array();
	$GLOBALS['horsetools_options'] = array( 'lang' => $opt_val );
	horsetools_load_textdomain();
	$loaded = isset( $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools'] )
		? $GLOBALS['ht_e2e_state']['loaded_textdomains']['horse-tools']
		: '';
	m7_ok( false !== strpos( $loaded, 'lang/horse-tools-' . $expected_loc . '.mo' ) && file_exists( $loaded ), "Loader '{$opt_val}' loads existing horse-tools-{$expected_loc}.mo" );
	m7_eq( apply_filters( 'plugin_locale', 'en_US', 'horse-tools' ), $expected_loc, "plugin_locale returns '{$expected_loc}' for '{$opt_val}'" );
}

/* =========================================================================
 * 5. Escaping, Sanitize Compat, Security & Zero tools/ Temp Pollution
 * ========================================================================= */
echo "\n5. Escaping, security & tools/ temp-dir hygiene\n";

$GLOBALS['horsetools_options'] = array(
	'horsetools6' => '"><script>alert(1)</script>',
	'lang'        => 'ja',
);
ob_start();
include HORSETOOLS_DIR . 'main/page/ht-setting.php';
$html_xss = ob_get_clean();
m7_eq( false === strpos( $html_xss, '<script>alert(1)</script>' ), true, 'ht-setting.php escapes horsetools6 XSS' );

// Sanitize roundtrip preserves all language values.
foreach ( array( 'Automatic', 'English', 'Việt Nam', 'Indonesia', 'ja', 'zh_CN' ) as $sv ) {
	$san = horsetools_sanitize_main( array( 'lang' => $sv ) );
	m7_eq( $san['lang'], $sv, "horsetools_sanitize_main preserves lang='{$sv}'" );
}

// MD5 plugin hiding works deterministically.
$GLOBALS['horsetools_options'] = array( 'horsetools-hp-' . md5( 'akismet/akismet.php' ) => 1 );
$filtered_plugins = horsetools_hide_plugins(
	array(
		'akismet/akismet.php'      => array( 'Name' => 'Akismet' ),
		'hello-dolly/hello.php'    => array( 'Name' => 'Hello' ),
	)
);
m7_eq( isset( $filtered_plugins['akismet/akismet.php'] ), false, 'horsetools_hide_plugins hides matched MD5 plugin' );
m7_eq( isset( $filtered_plugins['hello-dolly/hello.php'] ), true, 'horsetools_hide_plugins keeps unhidden plugin' );

// ht-setting.php must not use sanitize_text_field as output escaper.
$ht_setting_src = file_get_contents( HORSETOOLS_REPO_ROOT . '/main/page/ht-setting.php' );
m7_eq( false === strpos( $ht_setting_src, 'sanitize_text_field' ), true, 'ht-setting.php does not misuse sanitize_text_field for output escaping' );

// Zero leftover _extracted-*.php or .git/ inside tools/.
$stray = glob( HORSETOOLS_REPO_ROOT . '/tools/_extracted-*.php' );
m7_eq( empty( $stray ), true, 'Zero _extracted-*.php files inside tools/' );
m7_eq( is_dir( HORSETOOLS_REPO_ROOT . '/tools/.git' ), false, 'No tools/.git directory exists' );

/* =========================================================================
 * 6. M7 Iteration 2 Regressions (Early __(), E_ALL non-scalar, skip paths, POT year, Thai/plural)
 * ========================================================================= */
echo "\n6. M7 Iteration 2 regressions (early __(), non-scalar lang, parent skip paths, POT year)\n";

// 6a. Zero early __( ..., 'horse-tools' ) calls before load_textdomain() across all 14 options + aliases.
$early_sandbox = m7_make_tmp_dir( 'ht_m7_early' );
$early_probe   = $early_sandbox . '/probe.php';
$probe_code    = <<<'PHP'
<?php
$repo = isset( $argv[1] ) ? $argv[1] : '';
define( 'ABSPATH', $repo . '/' );
define( 'HORSETOOLS_DIR', $repo . '/' );
define( 'HORSETOOLS_BASE', 'horse-tools/horse-tools.php' );

$early_calls   = array();
$domain_loaded = false;

function __( $text, $domain = 'default' ) {
	global $early_calls, $domain_loaded;
	if ( 'horse-tools' === $domain && ! $domain_loaded ) {
		$early_calls[] = (string) $text;
	}
	return (string) $text;
}
function _e( $text, $domain = 'default' ) { echo __( $text, $domain ); }
function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( __( $text, $domain ), ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function add_action( $tag, $cb, $prio = 10, $args = 1 ) {}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {}
function get_option( $name, $default = false ) { return isset( $GLOBALS['horsetools_options'] ) ? $GLOBALS['horsetools_options'] : $default; }
function unload_textdomain( $domain ) {
	global $domain_loaded;
	if ( 'horse-tools' === $domain ) {
		$domain_loaded = false;
	}
	return true;
}
function load_textdomain( $domain, $mofile ) {
	global $domain_loaded;
	if ( 'horse-tools' === $domain ) {
		$domain_loaded = true;
	}
	return file_exists( $mofile );
}
function load_plugin_textdomain( $domain, $deprecated = false, $rel = false ) {
	global $domain_loaded;
	if ( 'horse-tools' === $domain ) {
		$domain_loaded = true;
	}
	return true;
}

require_once HORSETOOLS_DIR . 'inc/horsetools.php';

$all_choices = array(
	'Automatic', 'English', 'en_US', 'Việt Nam', 'vi', 'Indonesia', 'id_ID',
	'ar', 'de_DE', 'es_ES', 'fr_FR', 'hi_IN', 'ja', 'pt_BR', 'ru_RU', 'th', 'zh_CN',
	'unknown_ZZ',
);
foreach ( $all_choices as $choice ) {
	$domain_loaded = false;
	$early_calls   = array();
	$GLOBALS['horsetools_options'] = array( 'lang' => $choice );
	horsetools_load_textdomain();
	$domain_loaded = false;
	horsetools_filter_plugin_locale( 'en_US', 'horse-tools' );
	horsetools_filter_override_load_textdomain( false, 'horse-tools', 'x.mo' );
	if ( ! empty( $early_calls ) ) {
		fwrite( STDERR, 'Early __() for choice=' . $choice . ': ' . implode( ',', $early_calls ) . "\n" );
		exit( 1 );
	}
}
echo "OK\n";
exit( 0 );
PHP;
file_put_contents( $early_probe, $probe_code );
$early_res = m7_run_php( array( $early_probe, HORSETOOLS_REPO_ROOT ) );
m7_eq( $early_res['exit'], 0, 'Zero early __(..., "horse-tools") calls before load_textdomain() across all 14 options + aliases' );
m7_eq( trim( $early_res['stdout'] ), 'OK', 'Early translation probe returned OK: ' . $early_res['stderr'] );

// 6b. Non-scalar lang inputs emit 0 PHP notices/warnings under E_ALL.
$captured_errors = array();
$prev_err_level  = error_reporting( E_ALL );
set_error_handler(
	function ( $errno, $errstr, $errfile, $errline ) use ( &$captured_errors ) {
		$captured_errors[] = "[{$errno}] {$errstr} ({$errfile}:{$errline})";
		return true;
	}
);

m7_eq( horsetools_resolve_locale( array() ), '', 'horsetools_resolve_locale(array()) returns empty string' );
m7_eq( horsetools_resolve_locale( array( 'ja' ) ), '', 'horsetools_resolve_locale(array("ja")) returns empty string' );
m7_eq( horsetools_resolve_locale( null ), '', 'horsetools_resolve_locale(null) returns empty string' );

$GLOBALS['horsetools_options'] = array( 'lang' => array( 'ja' ) );
m7_eq( horsetools_get_selected_language(), '', 'horsetools_get_selected_language() returns empty string on array global' );
horsetools_load_textdomain();
m7_eq( apply_filters( 'plugin_locale', 'en_US', 'horse-tools' ), 'en_US', 'plugin_locale safe on array lang' );
m7_eq( apply_filters( 'override_load_textdomain', false, 'horse-tools', 'x.mo' ), false, 'override_load_textdomain safe on array lang' );

unset( $GLOBALS['horsetools_options'] );
update_option( 'horsetools_settings', array( 'lang' => array() ) );
m7_eq( horsetools_get_selected_language(), '', 'horsetools_get_selected_language() returns empty string on array option' );

$GLOBALS['horsetools_options'] = array( 'lang' => array() );
ob_start();
include HORSETOOLS_DIR . 'main/page/ht-setting.php';
$html_arr_lang = ob_get_clean();
m7_ok( (bool) preg_match( '~<option value="Automatic"[^>]*selected~', $html_arr_lang ), 'ht-setting.php defaults to Automatic when lang is array()' );

restore_error_handler();
error_reporting( $prev_err_level );
$GLOBALS['horsetools_options'] = array();
update_option( 'horsetools_settings', array() );
m7_eq( $captured_errors, array(), 'Zero PHP notices/warnings under E_ALL for non-scalar lang inputs' );

// 6c. horsetools_scan_source_strings() works when $root sits inside parent dirs named tools/ or vendor/.
$parent_scan_sandbox = m7_make_tmp_dir( 'ht_m7_parent_skip' );
foreach ( array( 'tools', 'vendor' ) as $parent_seg ) {
	$plugin_root = $parent_scan_sandbox . '/' . $parent_seg . '/horse-tools';
	mkdir( $plugin_root . '/inc', 0777, true );
	mkdir( $plugin_root . '/tools', 0777, true );
	mkdir( $plugin_root . '/vendor', 0777, true );
	file_put_contents( $plugin_root . '/inc/feat.php', "<?php\n__( 'Found under {$parent_seg} parent', 'horse-tools' );\n" );
	file_put_contents( $plugin_root . '/tools/dev.php', "<?php\n__( 'Ignored internal tools', 'horse-tools' );\n" );
	file_put_contents( $plugin_root . '/vendor/lib.php', "<?php\n__( 'Ignored internal vendor', 'horse-tools' );\n" );

	$scan_res = horsetools_scan_source_strings( $plugin_root, 'horse-tools' );
	m7_eq( count( $scan_res['files'] ), 1, "horsetools_scan_source_strings finds plugin file under parent '{$parent_seg}/'" );
	m7_ok( isset( $scan_res['msgids'][ "Found under {$parent_seg} parent" ] ), "Scan extracts string under parent '{$parent_seg}/'" );
	m7_eq( isset( $scan_res['msgids']['Ignored internal tools'] ), false, "Scan still skips internal tools/ under parent '{$parent_seg}/'" );
	m7_eq( isset( $scan_res['msgids']['Ignored internal vendor'] ), false, "Scan still skips internal vendor/ under parent '{$parent_seg}/'" );
}

// 6d. make-pot.php --check ignores Copyright calendar year rollover; Thai placeholder order fixed.
$yr_sandbox = m7_make_tmp_dir( 'ht_m7_pot_yr' );
mkdir( $yr_sandbox . '/inc', 0777, true );
mkdir( $yr_sandbox . '/lang', 0777, true );
file_put_contents( $yr_sandbox . '/inc/a.php', "<?php\n__( 'Year check', 'horse-tools' );\n" );
m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', $yr_sandbox ) );
$yr_pot_path = $yr_sandbox . '/lang/horse-tools.pot';
$yr_pot_old  = preg_replace( '/^# Copyright \(C\) \d{4} /m', '# Copyright (C) 2020 ', file_get_contents( $yr_pot_path ), 1 );
file_put_contents( $yr_pot_path, $yr_pot_old );
$yr_chk = m7_run_php( array( HORSETOOLS_REPO_ROOT . '/tools/make-pot.php', '--check', $yr_sandbox ) );
m7_eq( $yr_chk['exit'], 0, 'make-pot.php --check passes despite different Copyright year' );

$th_entries = horsetools_read_po( HORSETOOLS_REPO_ROOT . '/lang/horse-tools-th.po' );
m7_eq( isset( $th_entries['%1$d of %2$d'] ) ? $th_entries['%1$d of %2$d'] : '', '%1$d จาก %2$d', 'Thai translation of "%1$d of %2$d" preserves argument order' );

$sync_src = file_get_contents( HORSETOOLS_REPO_ROOT . '/tools/sync-translations.php' );
m7_ok( false !== strpos( $sync_src, "'horse-tools-fr_FR' => 'nplurals=2; plural=(n > 1);'" ), 'sync-translations.php defines fr_FR plural forms' );
m7_ok( false !== strpos( $sync_src, "'horse-tools-pt_BR' => 'nplurals=2; plural=(n > 1);'" ), 'sync-translations.php defines pt_BR plural forms' );

echo "\n" . str_repeat( '-', 56 ) . "\n";
echo "  $m7_pass passed, $m7_fail failed\n\n";
exit( $m7_fail ? 1 : 0 );
