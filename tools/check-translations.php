<?php
/**
 * Verify translation coverage, placeholder parity, and compiled .mo integrity.
 *
 * Usage:
 *   php tools/check-translations.php [plugin-root]           # check Vietnamese (.po + .mo)
 *   php tools/check-translations.php --count [plugin-root]   # print missing count (0 if clean)
 *   php tools/check-translations.php --full [plugin-root]    # list full missing strings
 *   php tools/check-translations.php --all [plugin-root]     # verify all 12 shipped locales
 *
 * @package Horse Tools
 */

require_once __DIR__ . '/po-lib.php';

$flagCount = in_array( '--count', $argv, true );
$flagFull  = in_array( '--full', $argv, true );
$flagAll   = in_array( '--all', $argv, true );

$posArgs = array_values(
	array_filter(
		array_slice( $argv, 1 ),
		function ( $a ) {
			return '-' !== substr( $a, 0, 1 );
		}
	)
);
$root = rtrim( isset( $posArgs[0] ) ? $posArgs[0] : dirname( __DIR__ ), '/\\' );

$scan    = horsetools_scan_source_strings( $root, 'horse-tools' );
$strings = $scan['msgids'];

/**
 * Extract normalized printf format specifiers from a string (excluding literal %%).
 *
 * @param string $str
 * @return string[]
 */
function horsetools_extract_placeholders( $str ) {
	$clean = str_replace( '%%', '', (string) $str );
	if ( ! preg_match_all( '~%(?:(\d+)\$)?([-+\x200\'#]*\d*(?:\.\d+)?[bcdeEfFgGosuxX])~', $clean, $m, PREG_SET_ORDER ) ) {
		return array();
	}
	$list = array();
	foreach ( $m as $match ) {
		$list[] = ( '' !== $match[1] ? $match[1] . '$' : '' ) . $match[2];
	}
	sort( $list, SORT_STRING );
	return $list;
}

/**
 * Check a single locale's .po and .mo against extracted source strings.
 *
 * @param string               $root
 * @param string               $locale
 * @param array<string,string> $strings msgid => file:line
 * @return array{locale:string,po_exists:bool,missing:array<string,string>,stale:string[],ph_mismatch:array<string,string>,mo_ok:bool,mo_error:string,translated:int}
 */
function horsetools_check_locale( $root, $locale, array $strings ) {
	$po_path = $root . '/lang/horse-tools-' . $locale . '.po';
	$mo_path = $root . '/lang/horse-tools-' . $locale . '.mo';

	if ( ! is_file( $po_path ) || ! is_readable( $po_path ) ) {
		return array(
			'locale'      => $locale,
			'po_exists'   => false,
			'missing'     => $strings,
			'stale'       => array(),
			'ph_mismatch' => array(),
			'mo_ok'       => false,
			'mo_error'    => 'missing .po file',
			'translated'  => 0,
		);
	}

	$po_entries = horsetools_read_po( $po_path );
	$have       = array();
	foreach ( $po_entries as $msgid => $msgstr ) {
		if ( '' !== $msgstr ) {
			$have[ $msgid ] = $msgstr;
		}
	}

	$missing     = array();
	$ph_mismatch = array();
	foreach ( $strings as $text => $where ) {
		if ( ! isset( $have[ $text ] ) ) {
			$missing[ $text ] = $where;
			continue;
		}
		$src_ph = horsetools_extract_placeholders( $text );
		$tr_ph  = horsetools_extract_placeholders( $have[ $text ] );
		if ( $src_ph !== $tr_ph ) {
			$ph_mismatch[ $text ] = sprintf(
				'expected [%s], got [%s]',
				implode( ', ', $src_ph ),
				implode( ', ', $tr_ph )
			);
		}
	}

	$stale = array();
	foreach ( $po_entries as $msgid => $_ ) {
		if ( ! isset( $strings[ $msgid ] ) ) {
			$stale[] = $msgid;
		}
	}

	$mo_check = horsetools_verify_mo( $mo_path, count( $have ) + 1 );

	return array(
		'locale'      => $locale,
		'po_exists'   => true,
		'missing'     => $missing,
		'stale'       => $stale,
		'ph_mismatch' => $ph_mismatch,
		'mo_ok'       => $mo_check['ok'],
		'mo_error'    => $mo_check['error'],
		'translated'  => count( $have ),
	);
}

$all_locales = array( 'ar', 'de_DE', 'es_ES', 'fr_FR', 'hi_IN', 'id_ID', 'ja', 'pt_BR', 'ru_RU', 'th', 'vi', 'zh_CN' );
$targets     = $flagAll ? $all_locales : array( 'vi' );

$reports    = array();
$totalMiss  = 0;
$hasFailure = false;

foreach ( $targets as $loc ) {
	$rep         = horsetools_check_locale( $root, $loc, $strings );
	$reports[]   = $rep;
	$totalMiss  += count( $rep['missing'] );
	if ( ! $rep['po_exists'] || $rep['missing'] || $rep['ph_mismatch'] || ! $rep['mo_ok'] || ( $flagAll && $rep['stale'] ) ) {
		$hasFailure = true;
	}
}

if ( $flagCount ) {
	echo $totalMiss, "\n";
	exit( $hasFailure ? 1 : 0 );
}

if ( $flagFull ) {
	$n = 0;
	foreach ( $reports as $rep ) {
		foreach ( array_keys( $rep['missing'] ) as $text ) {
			if ( $flagAll ) {
				printf( "%d\t[%s]\t%s\n", ++$n, $rep['locale'], $text );
			} else {
				printf( "%d\t%s\n", ++$n, $text );
			}
		}
	}
	exit( $hasFailure ? 1 : 0 );
}

if ( $flagAll ) {
	printf( "Source strings: %d (%d files)\n\n", count( $strings ), count( $scan['files'] ) );
	foreach ( $reports as $rep ) {
		$status = ( ! $rep['missing'] && ! $rep['stale'] && ! $rep['ph_mismatch'] && $rep['mo_ok'] ) ? 'OK' : 'FAIL';
		printf(
			"%-6s %-4s translated=%d missing=%d stale=%d ph_err=%d mo=%s\n",
			$rep['locale'],
			$status,
			$rep['translated'],
			count( $rep['missing'] ),
			count( $rep['stale'] ),
			count( $rep['ph_mismatch'] ),
			$rep['mo_ok'] ? 'ok' : $rep['mo_error']
		);
		foreach ( array_slice( $rep['missing'], 0, 10, true ) as $text => $where ) {
			printf( "  missing [%s]: %s\n", $where, mb_substr( $text, 0, 80 ) );
		}
		foreach ( array_slice( $rep['ph_mismatch'], 0, 10, true ) as $text => $err ) {
			printf( "  placeholder [%s]: %s\n", $err, mb_substr( $text, 0, 80 ) );
		}
		foreach ( array_slice( $rep['stale'], 0, 10 ) as $text ) {
			printf( "  stale: %s\n", mb_substr( $text, 0, 80 ) );
		}
	}
	exit( $hasFailure ? 1 : 0 );
}

$vi = $reports[0];
printf(
	"%d translatable strings, %d translated, %d missing.\n\n",
	count( $strings ),
	count( $strings ) - count( $vi['missing'] ),
	count( $vi['missing'] )
);

foreach ( $vi['missing'] as $text => $where ) {
	printf( "  [%s] %s\n", $where, mb_substr( $text, 0, 90 ) );
}
foreach ( $vi['ph_mismatch'] as $text => $err ) {
	printf( "  [placeholder %s] %s\n", $err, mb_substr( $text, 0, 80 ) );
}
if ( ! $vi['mo_ok'] ) {
	echo "\n  horse-tools-vi.mo issue (" . $vi['mo_error'] . ") — run: php tools/sync-translations.php\n";
}

exit( $hasFailure ? 1 : 0 );
