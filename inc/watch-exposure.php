<?php
/**
 * Horse Tools — files in the web root that should not be there.
 *
 * Every WordPress site on the internet is probed continuously for the same
 * short list of mistakes: a copy of wp-config left behind, a database dump, a
 * .git directory, a forgotten phpinfo. Nothing about being probed is worth
 * reporting — it happens to everybody, every day, and an alert about it is one
 * the owner learns to ignore within a week.
 *
 * What is worth reporting is when one of those probes would have found
 * something. So this checks the site rather than the traffic: does the file
 * actually exist, here, in the web root, right now.
 *
 * The 404 log the redirects module already keeps then adds the second half of
 * the sentence — not "you are being scanned", which is noise, but "the thing
 * somebody went looking for on this site is here". That is the only reading of
 * a 404 log that earns an alarm.
 *
 * @package Horse Tools
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Paths that should never sit in a web root, and why.
 *
 * Deliberately short. Every entry has to be something that is dangerous when
 * present and that has no legitimate reason to be there — a list padded with
 * maybes is a list nobody reads to the end of.
 *
 * @return array<string,array{why:string,grave:bool}> Path relative to ABSPATH.
 */
function horsetools_exposure_paths() {
	$secret = __( 'Contains database credentials or signing keys.', 'horse-tools' );
	$dump   = __( 'A database dump: everything on the site, downloadable.', 'horse-tools' );

	return array(
		'.env'                          => array( 'why' => $secret, 'grave' => true ),
		'wp-config.php.bak'             => array( 'why' => $secret, 'grave' => true ),
		'wp-config.php~'                => array( 'why' => $secret, 'grave' => true ),
		'wp-config.php.save'            => array( 'why' => $secret, 'grave' => true ),
		'wp-config.php.old'             => array( 'why' => $secret, 'grave' => true ),
		'wp-config.txt'                 => array( 'why' => $secret, 'grave' => true ),
		'wp-config.php.horsetools.bak'  => array( 'why' => $secret, 'grave' => true ),
		'.git/config'                   => array( 'why' => __( 'A .git directory exposes the whole source history, and often credentials with it.', 'horse-tools' ), 'grave' => true ),
		'.svn/entries'                  => array( 'why' => __( 'Version-control metadata exposes the source.', 'horse-tools' ), 'grave' => true ),
		'.ssh/id_rsa'                   => array( 'why' => __( 'A private key.', 'horse-tools' ), 'grave' => true ),
		'backup.sql'                    => array( 'why' => $dump, 'grave' => true ),
		'database.sql'                  => array( 'why' => $dump, 'grave' => true ),
		'dump.sql'                      => array( 'why' => $dump, 'grave' => true ),
		'backup.zip'                    => array( 'why' => __( 'A site archive, downloadable by anyone who guesses the name.', 'horse-tools' ), 'grave' => true ),
		'phpinfo.php'                   => array( 'why' => __( 'Publishes the server configuration, paths and loaded modules.', 'horse-tools' ), 'grave' => false ),
		'info.php'                      => array( 'why' => __( 'Usually a phpinfo page.', 'horse-tools' ), 'grave' => false ),
		'adminer.php'                   => array( 'why' => __( 'A database client. Anyone who finds it is one password from the database.', 'horse-tools' ), 'grave' => true ),
		'wp-content/debug.log'          => array( 'why' => __( 'PHP errors: server paths, fragments of queries, sometimes the contents of a failed request.', 'horse-tools' ), 'grave' => false ),
		'error_log'                     => array( 'why' => __( 'Server errors, including absolute paths.', 'horse-tools' ), 'grave' => false ),
	);
}

/**
 * The directories this plugin keeps its own files in, inside wp-content.
 *
 * @return string[] Absolute paths.
 */
function horsetools_exposure_own_dirs() {
	return array(
		WP_CONTENT_DIR . '/horsetools-logs',
		WP_CONTENT_DIR . '/horsetools-anchor',
	);
}

/**
 * Files this plugin left in wp-content that nothing but an `.htaccess` is hiding.
 *
 * Both of those directories are protected twice over: an `.htaccess` saying deny,
 * and — the part that actually holds — a `.php` extension on every file inside,
 * each one starting `<?php exit; ?>`. The second is what works on a server that
 * has never read an `.htaccess` in its life. See inc/server.php.
 *
 * So this fires in exactly one situation: the server is one of the ones we know
 * ignores `.htaccess`, and there is a file in one of those folders whose name
 * does not end in `.php`. That is a file with no protection left. It happens on a
 * site upgrading from a version that named the debug log `.log`, and it happens
 * if somebody drops a copy of something in there.
 *
 * Deliberately not "this server ignores .htaccess", full stop. That would be true
 * of a very large share of WordPress sites, permanently, with nothing the owner
 * could do about it — a warning that is always on is a warning that is never
 * read, and this file's whole argument is that a security notice nobody believes
 * is worse than none. The fact only becomes a finding when it is costing
 * something, and then it names the file that is costing it.
 *
 * `glob()` skips dot-files, so the `.htaccess` and the temporary `.ht-anchor-*`
 * files are not reported as their own problem.
 *
 * @return array<int,array{why:string,grave:bool,path:string,size:int}>
 */
function horsetools_exposure_unguarded() {
	if ( ! horsetools_htaccess_ignored() ) {
		return array();
	}
	$found = array();
	foreach ( horsetools_exposure_own_dirs() as $dir ) {
		if ( ! is_dir( $dir ) ) {
			continue;
		}
		foreach ( (array) glob( $dir . '/*' ) as $full ) {
			if ( ! is_file( $full ) || '.php' === substr( $full, -4 ) ) {
				continue;
			}
			$found[] = array(
				'why'   => __( 'This server does not read .htaccess files, so nothing is hiding this one but its name. Horse Tools now stores these as .php files that stop on their first line, which works on every server.', 'horse-tools' ),
				'grave' => false,
				'path'  => horsetools_exposure_relative( $full ),
				'size'  => (int) @filesize( $full ), // phpcs:ignore
			);
		}
	}
	return $found;
}

/**
 * A path to show a person: relative to the site folder, never the server's own.
 *
 * @param string $full
 * @return string
 */
function horsetools_exposure_relative( $full ) {
	$full = str_replace( '\\', '/', $full );
	$root = str_replace( '\\', '/', ABSPATH );
	if ( 0 === strpos( $full, $root ) ) {
		return substr( $full, strlen( $root ) );
	}
	// wp-content moved outside the web root. Say enough to find it and no more.
	return basename( dirname( $full ) ) . '/' . basename( $full );
}

/**
 * Which of them are actually here.
 *
 * Checked on the filesystem rather than over HTTP. A loopback request is slower,
 * and the hosts where it fails outright are the ones this most needs to work on.
 * Everything in the list is inside the web root by construction, so "it exists"
 * and "it can be fetched" are the same statement on a default server.
 *
 * @return array<string,array> Path => row, worst first.
 */
function horsetools_exposure_scan() {
	$found = array();
	foreach ( horsetools_exposure_paths() as $rel => $row ) {
		$full = ABSPATH . $rel;
		if ( ! file_exists( $full ) ) {
			continue;
		}
		$row['path'] = $rel;
		$row['size'] = (int) @filesize( $full );
		$found[]     = $row;
	}
	// Same list, because they are the same sentence to the owner: here is a file
	// on your site that anyone can download. One number, one banner, one health
	// row — splitting them would mean a site could be clean by one count and not
	// by the other.
	$found = array_merge( $found, horsetools_exposure_unguarded() );
	usort( $found, function ( $a, $b ) {
		return ( $b['grave'] ? 1 : 0 ) <=> ( $a['grave'] ? 1 : 0 );
	} );
	return $found;
}

/**
 * Has anybody gone looking for these on this site?
 *
 * Reads the 404 log the redirects module keeps. On its own this is background
 * noise; alongside a file that exists it is the difference between "you have a
 * stray backup" and "you have a stray backup and somebody has been asking for
 * exactly that".
 *
 * @return array{total:int,last:string,paths:array<string,int>}
 */
function horsetools_exposure_probes() {
	global $wpdb;
	$empty = array( 'total' => 0, 'last' => '', 'paths' => array() );

	$table = $wpdb->prefix . 'horsetools_404';
	// The log belongs to the redirects module, which may not be switched on.
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB
	if ( $exists !== $table ) {
		return $empty;
	}

	// Match on the file name, so /.env and /wp/.env and /old/backup.sql all
	// count. Bounded to the list above rather than guessing at what looks
	// suspicious, which is how these turn into noise.
	$likes = array();
	$args  = array();
	foreach ( array_keys( horsetools_exposure_paths() ) as $rel ) {
		$likes[] = 'url LIKE %s';
		$args[]  = '%' . $wpdb->esc_like( basename( $rel ) ) . '%';
	}
	if ( ! $likes ) {
		return $empty;
	}

	$sql  = "SELECT url, hits, last_seen FROM {$table} WHERE " . implode( ' OR ', $likes ) . ' ORDER BY hits DESC LIMIT 40';
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB
	if ( ! $rows ) {
		return $empty;
	}

	$out = array( 'total' => 0, 'last' => '', 'paths' => array() );
	foreach ( $rows as $r ) {
		$url              = (string) $r->url;
		$last_seen        = (string) $r->last_seen;
		$out['total']    += (int) $r->hits;
		$out['paths'][ $url ] = (int) $r->hits;
		if ( $last_seen > $out['last'] ) {
			$out['last'] = $last_seen;
		}
	}
	return $out;
}

/**
 * The whole picture, computed once a day.
 *
 * Nineteen stat() calls and one query is not much, but it is not nothing on
 * every admin page load, and the answer does not change between two of them.
 *
 * @return array{found:array,probes:array,htaccess:string}
 */
function horsetools_exposure_status() {
	static $memo = null;
	if ( null !== $memo ) {
		return $memo;
	}
	$cached = get_transient( 'horsetools_exposure' );
	if ( is_array( $cached ) ) {
		if ( ! empty( $cached['found'] ) && is_array( $cached['found'] ) ) {
			foreach ( $cached['found'] as $row ) {
				$rel  = isset( $row['path'] ) ? (string) $row['path'] : '';
				$full = ( '' !== $rel && 0 === strpos( $rel, 'wp-content/' ) )
					? WP_CONTENT_DIR . '/' . substr( $rel, strlen( 'wp-content/' ) )
					: ABSPATH . $rel;
				if ( '' !== $rel && ! file_exists( $full ) ) {
					$cached['found'] = horsetools_exposure_scan();
					set_transient( 'horsetools_exposure', $cached, DAY_IN_SECONDS );
					break;
				}
			}
		}
		$memo = $cached;
	} else {
		$memo = array(
			'found'  => horsetools_exposure_scan(),
			'probes' => horsetools_exposure_probes(),
		);
		set_transient( 'horsetools_exposure', $memo, DAY_IN_SECONDS );
	}
	// Free to work out, and it must not sit inside a day-long cache: moving host
	// changes this answer and nothing else on the page. Reported as a fact for
	// the screens that want to state it, never on its own as a warning — see
	// horsetools_exposure_unguarded() for why.
	$memo['htaccess'] = horsetools_htaccess_state();
	return $memo;
}

/**
 * Say so, once, at the top of the plugin's own screens.
 */
function horsetools_exposure_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! horsetools_is_plugin_screen() ) {
		return;
	}
	$s = horsetools_exposure_status();
	if ( ! $s['found'] ) {
		return;
	}

	ob_start();
	echo '<p><strong>' . esc_html__( 'There are files in your site’s folder that anyone can download.', 'horse-tools' ) . '</strong></p>';

	foreach ( $s['found'] as $row ) {
		$probed = 0;
		$path   = isset( $row['path'] ) ? (string) $row['path'] : '';
		$needle = ( false !== strpos( $path, '/' ) ) ? $path : basename( $path );
		foreach ( $s['probes']['paths'] as $url => $hits ) {
			if ( '' !== $needle && false !== stripos( (string) $url, $needle ) ) {
				$probed += (int) $hits;
			}
		}
		echo '<p style="margin:2px 0"><code>' . esc_html( $row['path'] ) . '</code> — ' . esc_html( $row['why'] );
		if ( $probed > 0 ) {
			echo ' <strong>'
				. sprintf(
					/* translators: %d: number of requests for this exact path. */
					esc_html__( 'Somebody has asked for this path %d times.', 'horse-tools' ),
					(int) $probed
				)
				. '</strong>';
		}
		echo '</p>';
	}

	echo '<p>' . esc_html__( 'Delete them, or move them somewhere outside the folder your site is served from. If one of them is a copy of wp-config.php, change your database password afterwards — assume it has been read.', 'horse-tools' ) . '</p>';
	horsetools_admin_banner( 'bad', ob_get_clean() );
}
add_action( 'admin_notices', 'horsetools_exposure_notice' );
