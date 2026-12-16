<?php
/**
 * Report translation coverage against lang/horse-tools.pot, verify POT freshness
 * against source PHP files, and verify compiled .mo binaries.
 *
 * Usage:  php tools/i18n-status.php [--all] [plugin-root]
 */

require_once __DIR__ . '/po-lib.php';

$listAll = in_array( '--all', $argv, true );
$args    = array_values(
	array_filter(
		array_slice( $argv, 1 ),
		function ( $a ) {
			return '-' !== substr( $a, 0, 1 );
		}
	)
);
$root = rtrim( isset( $args[0] ) ? $args[0] : dirname( __DIR__ ), '/\\' );

$pot = $root . '/lang/horse-tools.pot';
if ( ! file_exists( $pot ) ) {
	fwrite( STDERR, "No .pot yet — run tools/make-pot.php first.\n" );
	exit( 1 );
}

$template = array_keys( horsetools_read_po( $pot ) );
printf( "Template: %d strings\n\n", count( $template ) );

$hasError = false;

// Check .pot freshness against source PHP files.
$scan        = horsetools_scan_source_strings( $root, 'horse-tools' );
$sourceIds   = array_keys( $scan['msgids'] );
$potLookup   = array_flip( $template );
$srcLookup   = array_flip( $sourceIds );
$potMissing  = array();
$potObsolete = array();
foreach ( $sourceIds as $id ) {
	if ( ! isset( $potLookup[ $id ] ) ) {
		$potMissing[] = $id;
	}
}
foreach ( $template as $id ) {
	if ( ! isset( $srcLookup[ $id ] ) ) {
		$potObsolete[] = $id;
	}
}
if ( $potMissing || $potObsolete ) {
	$hasError = true;
	printf(
		"WARNING: .pot out of sync with source (%d missing from .pot, %d obsolete in .pot)\n\n",
		count( $potMissing ),
		count( $potObsolete )
	);
}

$poFiles = glob( $root . '/lang/*.po' );
if ( ! is_array( $poFiles ) || ! $poFiles ) {
	fwrite( STDERR, "No .po files found under {$root}/lang/\n" );
	exit( 1 );
}
sort( $poFiles );

foreach ( $poFiles as $po ) {
	$translated = horsetools_read_po( $po );
	$have       = 0;
	$missing    = array();
	foreach ( $template as $id ) {
		if ( ! empty( $translated[ $id ] ) ) {
			$have++;
		} else {
			$missing[] = $id;
		}
	}
	if ( $missing ) {
		$hasError = true;
	}

	$nonEmptyCount = 0;
	foreach ( $translated as $msgstr ) {
		if ( '' !== $msgstr ) {
			$nonEmptyCount++;
		}
	}
	$moPath  = preg_replace( '~\.po$~', '.mo', $po );
	$moCheck = horsetools_verify_mo( $moPath, $nonEmptyCount + 1 );
	if ( ! $moCheck['ok'] ) {
		$hasError = true;
	}

	$pct = count( $template ) ? round( $have / count( $template ) * 100 ) : 0;
	printf( "%-28s %3d%%  (%d translated, %d missing)\n", basename( $po ), $pct, $have, count( $missing ) );
	if ( ! $moCheck['ok'] ) {
		printf( "      mo error: %s\n", $moCheck['error'] );
	}
	$show = $listAll ? $missing : array_slice( $missing, 0, 12 );
	foreach ( $show as $m ) {
		printf( "      missing: %s\n", $listAll ? $m : mb_strimwidth( $m, 0, 72, '…' ) );
	}
	if ( ! $listAll && count( $missing ) > 12 ) {
		printf( "      … and %d more (pass --all to list them)\n", count( $missing ) - 12 );
	}
	echo "\n";
}

exit( $hasError ? 1 : 0 );
