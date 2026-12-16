<?php
/**
 * Horse Tools E2E — Assertion helpers (PHP 7.3.4 compatible).
 */

class HtAssertionFailed extends RuntimeException {}

if ( ! function_exists( 'ht_e2e_format_val' ) ) {
	/**
	 * Format a value concisely for assertion diagnostics.
	 *
	 * @param mixed $val
	 * @return string
	 */
	function ht_e2e_format_val( $val ) {
		if ( is_object( $val ) ) {
			$str = 'object(' . get_class( $val ) . ') ' . var_export( $val, true );
		} else {
			$str = var_export( $val, true );
		}
		if ( strlen( $str ) > 300 ) {
			return substr( $str, 0, 297 ) . '...';
		}
		return $str;
	}
}

function fail_test( $msg = 'Assertion failed' ) {
	throw new HtAssertionFailed( (string) $msg );
}

function assert_true( $cond, $msg = '' ) {
	if ( true !== $cond ) {
		$prefix = '' !== $msg ? $msg . ' — ' : '';
		fail_test( $prefix . 'Expected true, got ' . ht_e2e_format_val( $cond ) );
	}
}

function assert_false( $cond, $msg = '' ) {
	if ( false !== $cond ) {
		$prefix = '' !== $msg ? $msg . ' — ' : '';
		fail_test( $prefix . 'Expected false, got ' . ht_e2e_format_val( $cond ) );
	}
}

function assert_same( $expected, $actual, $msg = '' ) {
	if ( $expected !== $actual ) {
		$prefix = '' !== $msg ? $msg . ' — ' : '';
		fail_test(
			$prefix . 'Expected identical ' . ht_e2e_format_val( $expected )
			. ', got ' . ht_e2e_format_val( $actual )
		);
	}
}

function assert_equals( $expected, $actual, $msg = '' ) {
	if ( $expected != $actual ) {
		$prefix = '' !== $msg ? $msg . ' — ' : '';
		fail_test(
			$prefix . 'Expected equal ' . ht_e2e_format_val( $expected )
			. ', got ' . ht_e2e_format_val( $actual )
		);
	}
}

function assert_not_same( $unexpected, $actual, $msg = '' ) {
	if ( $unexpected === $actual ) {
		$prefix = '' !== $msg ? $msg . ' — ' : '';
		fail_test(
			$prefix . 'Expected value not identical to ' . ht_e2e_format_val( $unexpected )
		);
	}
}

function assert_contains( $needle, $haystack, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( is_array( $haystack ) ) {
		if ( ! in_array( $needle, $haystack, true ) ) {
			fail_test(
				$prefix . 'Expected array to contain ' . ht_e2e_format_val( $needle )
				. ', array was ' . ht_e2e_format_val( $haystack )
			);
		}
		return;
	}
	if ( is_string( $haystack ) ) {
		if ( '' === (string) $needle || false === strpos( $haystack, (string) $needle ) ) {
			if ( '' === (string) $needle ) {
				return;
			}
			fail_test(
				$prefix . 'Expected string to contain ' . ht_e2e_format_val( $needle )
				. ', string was ' . ht_e2e_format_val( $haystack )
			);
		}
		return;
	}
	fail_test( $prefix . 'assert_contains requires string or array haystack, got ' . gettype( $haystack ) );
}

function assert_not_contains( $needle, $haystack, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( is_array( $haystack ) ) {
		if ( in_array( $needle, $haystack, true ) ) {
			fail_test(
				$prefix . 'Expected array NOT to contain ' . ht_e2e_format_val( $needle )
			);
		}
		return;
	}
	if ( is_string( $haystack ) ) {
		if ( '' !== (string) $needle && false !== strpos( $haystack, (string) $needle ) ) {
			fail_test(
				$prefix . 'Expected string NOT to contain ' . ht_e2e_format_val( $needle )
				. ', string was ' . ht_e2e_format_val( $haystack )
			);
		}
		return;
	}
	fail_test( $prefix . 'assert_not_contains requires string or array haystack, got ' . gettype( $haystack ) );
}

function assert_matches( $pattern, $subject, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( ! is_string( $subject ) || 1 !== @preg_match( $pattern, $subject ) ) {
		fail_test(
			$prefix . 'Expected ' . ht_e2e_format_val( $subject ) . ' to match ' . $pattern
		);
	}
}

function assert_count( $expected_count, $countable, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( ! is_array( $countable ) && ! ( $countable instanceof Countable ) ) {
		fail_test( $prefix . 'Expected countable value, got ' . gettype( $countable ) );
	}
	$actual = count( $countable );
	if ( (int) $expected_count !== $actual ) {
		fail_test( $prefix . 'Expected count ' . (int) $expected_count . ', got ' . $actual );
	}
}

function assert_array_has_key( $key, $array, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( ! is_array( $array ) || ! array_key_exists( $key, $array ) ) {
		fail_test( $prefix . 'Expected array to have key ' . ht_e2e_format_val( $key ) );
	}
}

function assert_json_status( $resp, $expected_success, $expected_status = null, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( ! is_array( $resp ) ) {
		fail_test( $prefix . 'Expected response array, got ' . ht_e2e_format_val( $resp ) );
	}
	$exit_type = isset( $resp['exit_type'] ) ? $resp['exit_type'] : ( isset( $resp['type'] ) ? $resp['type'] : null );
	if ( 'json' !== $exit_type ) {
		fail_test( $prefix . 'Expected JSON response, got ' . ht_e2e_format_val( $resp ) );
	}
	$actual_success = isset( $resp['success'] ) ? $resp['success'] : null;
	if ( (bool) $expected_success !== $actual_success ) {
		fail_test(
			$prefix . 'Expected JSON success=' . ht_e2e_format_val( (bool) $expected_success )
			. ', got ' . ht_e2e_format_val( $resp )
		);
	}
	if ( null !== $expected_status ) {
		$actual_status = isset( $resp['status'] ) ? $resp['status'] : null;
		if ( (int) $expected_status !== (int) $actual_status ) {
			fail_test(
				$prefix . 'Expected HTTP status ' . (int) $expected_status
				. ', got ' . ht_e2e_format_val( $actual_status )
			);
		}
	}
}

function assert_redirected( $resp, $expected_substring = '', $expected_status = 302, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	if ( ! is_array( $resp ) ) {
		fail_test( $prefix . 'Expected response array, got ' . ht_e2e_format_val( $resp ) );
	}
	$exit_type = isset( $resp['exit_type'] ) ? $resp['exit_type'] : ( isset( $resp['type'] ) ? $resp['type'] : null );
	if ( 'redirect' !== $exit_type ) {
		fail_test( $prefix . 'Expected redirect response, got ' . ht_e2e_format_val( $resp ) );
	}
	$loc = isset( $resp['location'] ) ? $resp['location'] : ( isset( $resp['url'] ) ? $resp['url'] : '' );
	if ( '' !== $expected_substring && false === strpos( (string) $loc, $expected_substring ) ) {
		fail_test(
			$prefix . 'Expected redirect URL containing ' . ht_e2e_format_val( $expected_substring )
			. ', got ' . ht_e2e_format_val( $loc )
		);
	}
	if ( null !== $expected_status ) {
		$actual_status = isset( $resp['status'] ) ? (int) $resp['status'] : 0;
		if ( (int) $expected_status !== $actual_status ) {
			fail_test(
				$prefix . 'Expected redirect status ' . (int) $expected_status
				. ', got ' . $actual_status
			);
		}
	}
}

function assert_throws( $exception_class, callable $fn, $msg = '' ) {
	$prefix = '' !== $msg ? $msg . ' — ' : '';
	try {
		$fn();
	} catch ( Throwable $e ) {
		if ( $e instanceof $exception_class ) {
			return $e;
		}
		fail_test(
			$prefix . 'Expected exception ' . $exception_class
			. ', got ' . get_class( $e ) . ': ' . $e->getMessage()
		);
	}
	fail_test( $prefix . 'Expected exception ' . $exception_class . ', but nothing was thrown' );
}
