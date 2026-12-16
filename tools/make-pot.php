<?php
/**
 * Generate lang/horse-tools.pot from the plugin source.
 *
 * Usage:
 *   php tools/make-pot.php [plugin-root]          # write lang/horse-tools.pot
 *   php tools/make-pot.php --check [plugin-root]  # verify POT matches source without writing
 */

require_once __DIR__ . '/po-lib.php';

$checkOnly = in_array( '--check', $argv, true );
$posArgs   = array_values(
	array_filter(
		array_slice( $argv, 1 ),
		function ( $a ) {
			return '-' !== substr( $a, 0, 1 );
		}
	)
);
$root      = rtrim( isset( $posArgs[0] ) ? $posArgs[0] : dirname( __DIR__ ), '/\\' );
$domain    = 'horse-tools';

$scan    = horsetools_scan_source_strings( $root, $domain );
$files   = $scan['files'];
$entries = $scan['entries'];
$msgids  = $scan['msgids'];

$out   = array();
$out[] = '# Copyright (C) ' . date( 'Y' ) . ' Trần Duy Thuận';
$out[] = '# This file is distributed under the GPLv2 or later.';
$out[] = 'msgid ""';
$out[] = 'msgstr ""';
$out[] = '"Project-Id-Version: Horse Tools\\n"';
$out[] = '"Report-Msgid-Bugs-To: https://github.com/tranduythuan/Horse-Tools/issues\\n"';
$out[] = '"MIME-Version: 1.0\\n"';
$out[] = '"Content-Type: text/plain; charset=UTF-8\\n"';
$out[] = '"Content-Transfer-Encoding: 8bit\\n"';
$out[] = '"Plural-Forms: nplurals=2; plural=(n != 1);\\n"';
$out[] = '"X-Domain: ' . $domain . '\\n"';
$out[] = '';

foreach ( $entries as $e ) {
	foreach ( array_chunk( array_unique( $e['refs'] ), 4 ) as $chunk ) {
		$out[] = '#: ' . implode( ' ', $chunk );
	}
	if ( '' !== $e['ctx'] ) {
		$out[] = 'msgctxt "' . horsetools_po_escape( $e['ctx'] ) . '"';
	}
	$out[] = 'msgid "' . horsetools_po_escape( $e['msgid'] ) . '"';
	if ( '' !== $e['plural'] ) {
		$out[] = 'msgid_plural "' . horsetools_po_escape( $e['plural'] ) . '"';
		$out[] = 'msgstr[0] ""';
		$out[] = 'msgstr[1] ""';
	} else {
		$out[] = 'msgstr ""';
	}
	$out[] = '';
}

$potContent = implode( "\n", $out );
$potPath    = $root . '/lang/' . $domain . '.pot';

if ( $checkOnly ) {
	if ( ! is_file( $potPath ) ) {
		fwrite( STDERR, "POT missing: $potPath\n" );
		exit( 1 );
	}
	$existingPot = str_replace( "\r\n", "\n", file_get_contents( $potPath ) );
	$normYear    = function ( $s ) {
		return preg_replace( '/^# Copyright \(C\) \d{4} /m', '# Copyright (C) YEAR ', $s, 1 );
	};
	if ( $normYear( $existingPot ) !== $normYear( $potContent ) ) {
		fwrite( STDERR, "POT is out of date: $potPath (run php tools/make-pot.php)\n" );
		exit( 1 );
	}
	printf( "POT is up to date (%s, %d entries from %d files)\n", $potPath, count( $entries ), count( $files ) );
	exit( 0 );
}

if ( ! is_dir( dirname( $potPath ) ) ) {
	mkdir( dirname( $potPath ), 0777, true );
}
file_put_contents( $potPath, $potContent );

printf( "Wrote %s\n  %d unique strings from %d files\n", $potPath, count( $entries ), count( $files ) );

// Report msgids in the shipped translations that no longer exist in source.
$poFiles = glob( $root . '/lang/*.po' );
if ( is_array( $poFiles ) ) {
	foreach ( $poFiles as $po ) {
		$poEntries = horsetools_read_po( $po );
		$stale     = 0;
		foreach ( $poEntries as $id => $_ ) {
			if ( ! isset( $msgids[ $id ] ) ) {
				$stale++;
			}
		}
		printf( "  %-28s %d of %d msgids no longer in source\n", basename( $po ), $stale, count( $poEntries ) );
	}
}
