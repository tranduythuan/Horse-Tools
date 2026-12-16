<?php
/**
 * Horse Tools E2E — Canonical Unified Runner (PHP 7.3.4 compatible).
 *
 * Usage:
 *   php tools/e2e/run-e2e.php [--tier=1|2|3|4|all] [--feature=F00..F18] [--id=<id>]
 *                             [--jobs=4] [--json] [--verbose] [--php-only] [--js-only]
 *
 * Internal worker flags:
 *   --list-file=<path>
 *   --worker-file=<path> --worker-id=<id>
 */

define( 'HT_E2E_DIR', str_replace( '\\', '/', __DIR__ ) );
define( 'HT_E2E_REPO_ROOT', str_replace( '\\', '/', realpath( __DIR__ . '/../..' ) ) );

function ht_e2e_parse_cli( array $argv ) {
	$opts = array(
		'tier'        => 'all',
		'feature'     => 'all',
		'id'          => null,
		'jobs'        => 4,
		'json'        => false,
		'verbose'     => false,
		'php_only'    => false,
		'js_only'     => false,
		'list_file'   => null,
		'worker_file' => null,
		'worker_id'   => null,
	);
	foreach ( array_slice( $argv, 1 ) as $arg ) {
		if ( '--json' === $arg ) {
			$opts['json'] = true;
		} elseif ( '--verbose' === $arg ) {
			$opts['verbose'] = true;
		} elseif ( '--php-only' === $arg ) {
			$opts['php_only'] = true;
		} elseif ( '--js-only' === $arg ) {
			$opts['js_only'] = true;
		} elseif ( 0 === strpos( $arg, '--tier=' ) ) {
			$opts['tier'] = substr( $arg, 7 );
		} elseif ( 0 === strpos( $arg, '--feature=' ) ) {
			$opts['feature'] = substr( $arg, 10 );
		} elseif ( 0 === strpos( $arg, '--id=' ) ) {
			$opts['id'] = substr( $arg, 5 );
		} elseif ( 0 === strpos( $arg, '--jobs=' ) ) {
			$opts['jobs'] = max( 1, (int) substr( $arg, 7 ) );
		} elseif ( 0 === strpos( $arg, '--list-file=' ) ) {
			$opts['list_file'] = substr( $arg, 12 );
		} elseif ( 0 === strpos( $arg, '--worker-file=' ) ) {
			$opts['worker_file'] = substr( $arg, 14 );
		} elseif ( 0 === strpos( $arg, '--worker-id=' ) ) {
			$opts['worker_id'] = substr( $arg, 12 );
		}
	}
	return $opts;
}

function ht_e2e_run_list_file( $file ) {
	require_once HT_E2E_DIR . '/lib/wp-shim.php';
	require_once HT_E2E_DIR . '/lib/assertions.php';

	$abs = ht_e2e_resolve_path( $file );
	if ( ! file_exists( $abs ) ) {
		echo '__HT_E2E_LIST__' . json_encode( array( 'error' => 'Test file not found: ' . $file ) );
		exit( 1 );
	}
	$tests = include $abs;
	if ( ! is_array( $tests ) ) {
		echo '__HT_E2E_LIST__' . json_encode( array( 'error' => 'Test file did not return an array: ' . $file ) );
		exit( 1 );
	}
	$meta = array();
	foreach ( $tests as $t ) {
		if ( ! is_array( $t ) || empty( $t['id'] ) ) {
			continue;
		}
		$meta[] = array(
			'id'      => (string) $t['id'],
			'tier'    => isset( $t['tier'] ) ? (int) $t['tier'] : 1,
			'feature' => strtoupper( isset( $t['feature'] ) ? (string) $t['feature'] : 'F00' ),
			'name'    => isset( $t['name'] ) ? (string) $t['name'] : (string) $t['id'],
		);
	}
	echo '__HT_E2E_LIST__' . json_encode( array( 'tests' => $meta ) );
	exit( 0 );
}

function ht_e2e_run_worker_file( $file, $target_id ) {
	require_once HT_E2E_DIR . '/lib/wp-shim.php';
	require_once HT_E2E_DIR . '/lib/assertions.php';

	$abs = ht_e2e_resolve_path( $file );
	$emitted = false;
	$t0 = microtime( true );

	register_shutdown_function(
		function () use ( &$emitted, $target_id, $t0 ) {
			if ( $emitted ) {
				return;
			}
			$err = error_get_last();
			while ( ob_get_level() > 0 ) {
				@ob_end_clean();
			}
			$msg = $err
				? ( $err['message'] . ' in ' . $err['file'] . ':' . $err['line'] )
				: 'Test terminated unexpectedly (e.g. raw exit/die)';
			$res = array(
				'id'          => $target_id,
				'status'      => 'error',
				'message'     => $msg,
				'duration_ms' => round( ( microtime( true ) - $t0 ) * 1000, 2 ),
			);
			echo '__HT_E2E_RESULT__' . json_encode( $res );
		}
	);

	$tests = include $abs;
	if ( ! is_array( $tests ) ) {
		$emitted = true;
		echo '__HT_E2E_RESULT__' . json_encode(
			array(
				'id'          => $target_id,
				'status'      => 'error',
				'message'     => 'Test file did not return an array',
				'duration_ms' => 0,
			)
		);
		exit( 1 );
	}

	$target = null;
	foreach ( $tests as $t ) {
		if ( is_array( $t ) && isset( $t['id'] ) && (string) $t['id'] === (string) $target_id ) {
			$target = $t;
			break;
		}
	}
	if ( null === $target || ! is_callable( $target['fn'] ) ) {
		$emitted = true;
		echo '__HT_E2E_RESULT__' . json_encode(
			array(
				'id'          => $target_id,
				'status'      => 'error',
				'message'     => 'Test ID not found or non-callable: ' . $target_id,
				'duration_ms' => 0,
			)
		);
		exit( 1 );
	}

	$status  = 'pass';
	$message = '';
	$trace   = '';
	$t0      = microtime( true );

	ob_start();
	try {
		call_user_func( $target['fn'] );
	} catch ( HtAssertionFailed $e ) {
		$status  = 'fail';
		$message = $e->getMessage();
		$trace   = $e->getTraceAsString();
	} catch ( HtE2EExitException $e ) {
		$status  = 'error';
		$message = 'Uncaught ' . get_class( $e ) . ': ' . $e->getMessage();
		$trace   = $e->getTraceAsString();
	} catch ( Throwable $e ) {
		$status  = 'error';
		$message = get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
		$trace   = $e->getTraceAsString();
	}
	$captured_out = '';
	while ( ob_get_level() > 0 ) {
		$captured_out = ob_get_clean() . $captured_out;
	}
	ht_e2e_cleanup_sandbox();

	$duration_ms = round( ( microtime( true ) - $t0 ) * 1000, 2 );
	$emitted     = true;
	$payload     = array(
		'id'          => (string) $target['id'],
		'tier'        => isset( $target['tier'] ) ? (int) $target['tier'] : 1,
		'feature'     => strtoupper( isset( $target['feature'] ) ? (string) $target['feature'] : 'F00' ),
		'name'        => isset( $target['name'] ) ? (string) $target['name'] : (string) $target['id'],
		'status'      => $status,
		'message'     => $message,
		'trace'       => $trace,
		'duration_ms' => $duration_ms,
	);
	echo '__HT_E2E_RESULT__' . json_encode( $payload );
	exit( 'pass' === $status ? 0 : 1 );
}

function ht_e2e_resolve_path( $path ) {
	$norm = str_replace( '\\', '/', $path );
	if ( preg_match( '/^([a-zA-Z]:\/|\/)/', $norm ) ) {
		return $norm;
	}
	return HT_E2E_REPO_ROOT . '/' . ltrim( $norm, '/' );
}

function ht_e2e_discover_files( $dir, $ext ) {
	$found = array();
	if ( ! is_dir( $dir ) ) {
		return $found;
	}
	$items = scandir( $dir );
	if ( ! is_array( $items ) ) {
		return $found;
	}
	sort( $items );
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item || 0 === strpos( $item, '_' ) ) {
			continue;
		}
		$full = $dir . '/' . $item;
		if ( is_dir( $full ) ) {
			$found = array_merge( $found, ht_e2e_discover_files( $full, $ext ) );
		} elseif ( is_file( $full ) && substr( $item, -strlen( '.' . $ext ) ) === '.' . $ext ) {
			$found[] = $full;
		}
	}
	return $found;
}

function ht_e2e_proc_open_opts() {
	return ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
}

function ht_e2e_quote_arg( $arg ) {
	if ( DIRECTORY_SEPARATOR === '\\' ) {
		// Safe quoting for Windows CreateProcess when bypass_shell => true.
		$s = (string) $arg;
		if ( '' !== $s && false === strpbrk( $s, " \t\"\n\r" ) ) {
			return $s;
		}
		return '"' . str_replace( '"', '\"', $s ) . '"';
	}
	return escapeshellarg( (string) $arg );
}

function ht_e2e_run_cmd_sync( $cmd ) {
	$desc = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) );
	$proc = proc_open( $cmd, $desc, $pipes, HT_E2E_REPO_ROOT, null, ht_e2e_proc_open_opts() );
	if ( ! is_resource( $proc ) ) {
		return array( 'exit' => 1, 'stdout' => '', 'stderr' => 'Failed to spawn process: ' . $cmd );
	}
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit = proc_close( $proc );
	return array( 'exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr );
}

function ht_e2e_matches_filters( $tier, $feature, $id, $opts ) {
	if ( 'all' !== strtolower( $opts['tier'] ) ) {
		if ( (int) $tier !== (int) $opts['tier'] ) {
			return false;
		}
	}
	if ( 'all' !== strtolower( $opts['feature'] ) ) {
		$wanted = array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', $opts['feature'] ) ) ) );
		if ( ! in_array( strtoupper( $feature ), $wanted, true ) ) {
			return false;
		}
	}
	if ( null !== $opts['id'] && '' !== $opts['id'] ) {
		if ( (string) $id !== (string) $opts['id'] ) {
			return false;
		}
	}
	return true;
}

function ht_e2e_run_php_pool( array $tasks, $jobs ) {
	$results = array();
	$queue   = array_values( $tasks );
	$active  = array();
	$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
	$runner  = HT_E2E_DIR . '/run-e2e.php';

	while ( ! empty( $queue ) || ! empty( $active ) ) {
		while ( count( $active ) < $jobs && ! empty( $queue ) ) {
			$task = array_shift( $queue );
			$cmd  = ht_e2e_quote_arg( $php_bin )
				. ' ' . ht_e2e_quote_arg( $runner )
				. ' --worker-file=' . ht_e2e_quote_arg( $task['file'] )
				. ' --worker-id=' . ht_e2e_quote_arg( $task['id'] );

			$desc = array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) );
			$proc = proc_open( $cmd, $desc, $pipes, HT_E2E_REPO_ROOT, null, ht_e2e_proc_open_opts() );
			if ( ! is_resource( $proc ) ) {
				$results[] = array(
					'id'          => $task['id'],
					'tier'        => $task['tier'],
					'feature'     => $task['feature'],
					'name'        => $task['name'],
					'file'        => $task['rel_file'],
					'lang'        => 'php',
					'status'      => 'error',
					'message'     => 'Failed to spawn PHP worker process',
					'duration_ms' => 0,
				);
				continue;
			}
			fclose( $pipes[0] );
			stream_set_blocking( $pipes[1], false );
			stream_set_blocking( $pipes[2], false );
			$active[] = array(
				'task'   => $task,
				'proc'   => $proc,
				'stdout' => '',
				'stderr' => '',
				'pipes'  => $pipes,
			);
		}

		$next_active = array();
		foreach ( $active as $item ) {
			$item['stdout'] .= stream_get_contents( $item['pipes'][1] );
			$item['stderr'] .= stream_get_contents( $item['pipes'][2] );
			$st = proc_get_status( $item['proc'] );
			if ( $st['running'] ) {
				$next_active[] = $item;
				continue;
			}

			stream_set_blocking( $item['pipes'][1], true );
			stream_set_blocking( $item['pipes'][2], true );
			$item['stdout'] .= stream_get_contents( $item['pipes'][1] );
			$item['stderr'] .= stream_get_contents( $item['pipes'][2] );
			fclose( $item['pipes'][1] );
			fclose( $item['pipes'][2] );
			$code = proc_close( $item['proc'] );
			if ( isset( $st['exitcode'] ) && -1 !== $st['exitcode'] ) {
				$code = $st['exitcode'];
			}

			$results[] = ht_e2e_parse_worker_result( $item['task'], $item['stdout'], $item['stderr'], $code );
		}
		$active = $next_active;
		if ( ! empty( $active ) ) {
			usleep( 2000 );
		}
	}

	return $results;
}

function ht_e2e_parse_worker_result( $task, $stdout, $stderr, $exit_code ) {
	$marker = '__HT_E2E_RESULT__';
	$pos    = strrpos( $stdout, $marker );
	if ( false !== $pos ) {
		$json_str = substr( $stdout, $pos + strlen( $marker ) );
		$decoded  = json_decode( $json_str, true );
		if ( is_array( $decoded ) && isset( $decoded['status'] ) ) {
			$decoded['file'] = $task['rel_file'];
			$decoded['lang'] = 'php';
			if ( ! isset( $decoded['tier'] ) ) { $decoded['tier'] = $task['tier']; }
			if ( ! isset( $decoded['feature'] ) ) { $decoded['feature'] = $task['feature']; }
			if ( ! isset( $decoded['name'] ) ) { $decoded['name'] = $task['name']; }
			if ( '' !== trim( $stderr ) && 'pass' !== $decoded['status'] ) {
				$decoded['stderr'] = trim( $stderr );
			}
			return $decoded;
		}
	}
	$diag = trim( $stderr . "\n" . $stdout );
	return array(
		'id'          => $task['id'],
		'tier'        => $task['tier'],
		'feature'     => $task['feature'],
		'name'        => $task['name'],
		'file'        => $task['rel_file'],
		'lang'        => 'php',
		'status'      => 'error',
		'message'     => 'Worker crashed (exit=' . $exit_code . '): ' . ( '' !== $diag ? $diag : 'No output' ),
		'duration_ms' => 0,
	);
}

/* =========================================================================
 * Main Entrypoint
 * ========================================================================= */

$opts = ht_e2e_parse_cli( $argv );

if ( null !== $opts['list_file'] ) {
	ht_e2e_run_list_file( $opts['list_file'] );
}
if ( null !== $opts['worker_file'] && null !== $opts['worker_id'] ) {
	ht_e2e_run_worker_file( $opts['worker_file'], $opts['worker_id'] );
}

$suite_t0   = microtime( true );
$tests_dir  = HT_E2E_DIR . '/tests';
$php_files  = $opts['js_only'] ? array() : ht_e2e_discover_files( $tests_dir, 'php' );
$js_files   = $opts['php_only'] ? array() : ht_e2e_discover_files( $tests_dir, 'mjs' );
$php_bin    = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
$node_bin   = getenv( 'HORSETOOLS_NODE_BIN' ) ? getenv( 'HORSETOOLS_NODE_BIN' ) : 'node';
$runner_php = HT_E2E_DIR . '/run-e2e.php';
$runner_js  = HT_E2E_DIR . '/lib/js-runner.mjs';

$all_results = array();
$php_tasks   = array();

// 1. Discover PHP test descriptors in isolated subprocesses.
foreach ( $php_files as $file ) {
	$rel = ltrim( str_replace( HT_E2E_REPO_ROOT, '', $file ), '/' );
	$cmd = ht_e2e_quote_arg( $php_bin )
		. ' ' . ht_e2e_quote_arg( $runner_php )
		. ' --list-file=' . ht_e2e_quote_arg( $file );
	$res = ht_e2e_run_cmd_sync( $cmd );

	$marker = '__HT_E2E_LIST__';
	$pos    = strpos( $res['stdout'], $marker );
	if ( false === $pos ) {
		$all_results[] = array(
			'id'          => $rel . ':DISCOVER',
			'tier'        => 1,
			'feature'     => 'F00',
			'name'        => 'Discover ' . $rel,
			'file'        => $rel,
			'lang'        => 'php',
			'status'      => 'error',
			'message'     => 'Failed to parse/load test file (exit=' . $res['exit'] . '): ' . trim( $res['stderr'] . "\n" . $res['stdout'] ),
			'duration_ms' => 0,
		);
		continue;
	}
	$list_data = json_decode( substr( $res['stdout'], $pos + strlen( $marker ) ), true );
	if ( ! is_array( $list_data ) || ! empty( $list_data['error'] ) || ! isset( $list_data['tests'] ) ) {
		$all_results[] = array(
			'id'          => $rel . ':DISCOVER',
			'tier'        => 1,
			'feature'     => 'F00',
			'name'        => 'Discover ' . $rel,
			'file'        => $rel,
			'lang'        => 'php',
			'status'      => 'error',
			'message'     => isset( $list_data['error'] ) ? $list_data['error'] : 'Invalid discovery JSON',
			'duration_ms' => 0,
		);
		continue;
	}
	foreach ( $list_data['tests'] as $t ) {
		if ( ! ht_e2e_matches_filters( $t['tier'], $t['feature'], $t['id'], $opts ) ) {
			continue;
		}
		$php_tasks[] = array(
			'id'       => $t['id'],
			'tier'     => $t['tier'],
			'feature'  => $t['feature'],
			'name'     => $t['name'],
			'file'     => $file,
			'rel_file' => $rel,
		);
	}
}

// 2. Run PHP tasks via parallel/sequential worker pool.
if ( ! empty( $php_tasks ) ) {
	$php_results = ht_e2e_run_php_pool( $php_tasks, $opts['jobs'] );
	$all_results = array_merge( $all_results, $php_results );
}

// 3. Run Node/JS test files via js-runner.mjs.
foreach ( $js_files as $mjs_file ) {
	$rel = ltrim( str_replace( HT_E2E_REPO_ROOT, '', $mjs_file ), '/' );
	$cmd = ht_e2e_quote_arg( $node_bin )
		. ' ' . ht_e2e_quote_arg( $runner_js )
		. ' --file=' . ht_e2e_quote_arg( $mjs_file )
		. ' --tier=' . ht_e2e_quote_arg( $opts['tier'] )
		. ' --feature=' . ht_e2e_quote_arg( $opts['feature'] )
		. ' --json --sentinel';
	if ( null !== $opts['id'] && '' !== $opts['id'] ) {
		$cmd .= ' --id=' . ht_e2e_quote_arg( $opts['id'] );
	}
	$res    = ht_e2e_run_cmd_sync( $cmd );
	$stdout = $res['stdout'];
	$marker = '__HT_E2E_JS_RESULT__';
	$pos    = strrpos( $stdout, $marker );
	if ( false !== $pos ) {
		$tail     = substr( $stdout, $pos + strlen( $marker ) );
		$nl       = strpos( $tail, "\n" );
		$json_str = false !== $nl ? substr( $tail, 0, $nl ) : $tail;
	} else {
		$json_str = $stdout;
	}
	$data = json_decode( trim( $json_str ), true );
	if ( ! is_array( $data ) || ! isset( $data['results'] ) ) {
		$all_results[] = array(
			'id'          => $rel . ':NODE',
			'tier'        => 1,
			'feature'     => 'F00',
			'name'        => 'Execute ' . $rel,
			'file'        => $rel,
			'lang'        => 'js',
			'status'      => 'error',
			'message'     => 'Node runner failed (exit=' . $res['exit'] . '): ' . trim( $res['stderr'] . "\n" . $res['stdout'] ),
			'duration_ms' => 0,
		);
		continue;
	}
	foreach ( $data['results'] as $jr ) {
		$all_results[] = array(
			'id'          => $jr['id'],
			'tier'        => (int) $jr['tier'],
			'feature'     => strtoupper( $jr['feature'] ),
			'name'        => $jr['name'],
			'file'        => $rel,
			'lang'        => 'js',
			'status'      => $jr['status'],
			'message'     => isset( $jr['error'] ) ? $jr['error'] : '',
			'trace'       => isset( $jr['stack'] ) ? $jr['stack'] : '',
			'duration_ms' => isset( $jr['duration_ms'] ) ? $jr['duration_ms'] : 0,
		);
	}
}

// 4. Aggregate counters by total, tier, and feature.
$total   = count( $all_results );
$passed  = 0;
$failed  = 0;
$errors  = 0;
$by_tier = array(
	1 => array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 ),
	2 => array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 ),
	3 => array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 ),
	4 => array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 ),
);
$by_feature = array();
$failures   = array();

foreach ( $all_results as $r ) {
	$tier = isset( $r['tier'] ) ? (int) $r['tier'] : 1;
	$feat = isset( $r['feature'] ) ? strtoupper( $r['feature'] ) : 'F00';
	if ( ! isset( $by_tier[ $tier ] ) ) {
		$by_tier[ $tier ] = array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 );
	}
	if ( ! isset( $by_feature[ $feat ] ) ) {
		$by_feature[ $feat ] = array( 'total' => 0, 'passed' => 0, 'failed' => 0, 'errors' => 0 );
	}
	$by_tier[ $tier ]['total']++;
	$by_feature[ $feat ]['total']++;

	if ( 'pass' === $r['status'] ) {
		$passed++;
		$by_tier[ $tier ]['passed']++;
		$by_feature[ $feat ]['passed']++;
	} elseif ( 'fail' === $r['status'] ) {
		$failed++;
		$by_tier[ $tier ]['failed']++;
		$by_feature[ $feat ]['failed']++;
		$failures[] = $r;
	} else {
		$errors++;
		$by_tier[ $tier ]['errors']++;
		$by_feature[ $feat ]['errors']++;
		$failures[] = $r;
	}
}

ksort( $by_tier );
ksort( $by_feature );

$duration_ms = round( ( microtime( true ) - $suite_t0 ) * 1000, 2 );
$ok          = ( $total > 0 && 0 === $failed && 0 === $errors );

$summary = array(
	'ok'          => $ok,
	'total'       => $total,
	'passed'      => $passed,
	'failed'      => $failed,
	'errors'      => $errors,
	'duration_ms' => $duration_ms,
	'by_tier'     => $by_tier,
	'by_feature'  => $by_feature,
	'results'     => $all_results,
);

if ( $opts['json'] ) {
	echo json_encode( $summary, JSON_PRETTY_PRINT ) . "\n";
	exit( $ok ? 0 : 1 );
}

if ( $opts['verbose'] ) {
	foreach ( $all_results as $r ) {
		$tag = strtoupper( $r['status'] );
		printf(
			"[%s] %-14s (%s/T%d/%s) %s (%.1f ms)\n",
			$tag,
			$r['id'],
			$r['feature'],
			$r['tier'],
			$r['lang'],
			$r['name'],
			$r['duration_ms']
		);
		if ( 'pass' !== $r['status'] ) {
			echo "  -> " . $r['message'] . "\n";
			if ( ! empty( $r['trace'] ) ) {
				foreach ( explode( "\n", trim( $r['trace'] ) ) as $line ) {
					echo "     " . $line . "\n";
				}
			}
		}
	}
	echo "\n";
}

echo "=== Horse Tools E2E Summary ===\n";
echo "By Tier:\n";
foreach ( $by_tier as $tier => $st ) {
	printf( "  Tier %d: %d/%d passed (failed=%d, errors=%d)\n", $tier, $st['passed'], $st['total'], $st['failed'], $st['errors'] );
}
echo "By Feature:\n";
if ( empty( $by_feature ) ) {
	echo "  (none)\n";
} else {
	foreach ( $by_feature as $feat => $st ) {
		printf( "  %-4s: %d/%d passed (failed=%d, errors=%d)\n", $feat, $st['passed'], $st['total'], $st['failed'], $st['errors'] );
	}
}

if ( ! empty( $failures ) ) {
	echo "\nFailures / Errors:\n";
	foreach ( $failures as $f ) {
		printf( "  [%s] %s (%s): %s\n", strtoupper( $f['status'] ), $f['id'], $f['file'], $f['message'] );
		if ( ! empty( $f['stderr'] ) ) {
			echo "    stderr: " . $f['stderr'] . "\n";
		}
	}
}

printf(
	"\nTOTAL: %d/%d passed, %d failed, %d errors (%.1f ms)\n",
	$passed,
	$total,
	$failed,
	$errors,
	$duration_ms
);
if ( 0 === $total ) {
	echo "ERROR: No tests matched the selected filters.\n";
}

exit( $ok ? 0 : 1 );
