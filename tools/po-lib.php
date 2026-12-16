<?php
/**
 * Minimal gettext helpers shared by the tools/ scripts.
 *
 * Enough .po reading/writing, source scanning, and .mo compiling to keep the
 * shipped translations in sync without needing gettext or WP-CLI installed.
 */

/**
 * Read a .po (or .pot) file into msgid => msgstr.
 *
 * Plural entries are keyed by their singular msgid and carry msgstr[0].
 * The header entry (empty msgid) is dropped. Active #, fuzzy entries are skipped.
 *
 * @param string $path
 * @return array<string,string>
 */
function horsetools_read_po( $path ) {
	if ( ! is_file( $path ) || ! is_readable( $path ) ) {
		return array();
	}

	$out    = array();
	$msgid  = '';
	$msgstr = '';
	$target = null;
	$have   = false;
	$fuzzy  = false;

	$flush = function () use ( &$out, &$msgid, &$msgstr, &$have, &$fuzzy ) {
		if ( $have && '' !== $msgid && ! $fuzzy ) {
			$out[ $msgid ] = $msgstr;
		}
		$msgid  = '';
		$msgstr = '';
		$have   = false;
		$fuzzy  = false;
	};

	foreach ( file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
		$line = trim( $line );

		if ( '' === $line ) {
			$flush();
			$target = null;
			continue;
		}
		if ( '#' === $line[0] ) {
			if ( $have || '' !== $msgid ) {
				$flush();
			}
			if ( 0 === strpos( $line, '#,' ) && preg_match( '~(?:^|,|\s)fuzzy(?:\s|,|$)~', substr( $line, 2 ) ) ) {
				$fuzzy = true;
			}
			$target = null;
			continue;
		}
		if ( 0 === strpos( $line, 'msgctxt ' ) ) {
			if ( $have || '' !== $msgid ) {
				$flush();
			}
			$target = null;
			continue;
		}
		if ( 0 === strpos( $line, 'msgid_plural ' ) ) {
			$target = null;
			continue;
		}
		if ( 0 === strpos( $line, 'msgid ' ) ) {
			if ( $have || '' !== $msgid ) {
				$flush();
			}
			$msgid  = stripcslashes( substr( $line, 7, -1 ) );
			$target = 'msgid';
			continue;
		}
		if ( 0 === strpos( $line, 'msgstr[0] ' ) ) {
			$msgstr = stripcslashes( substr( $line, 11, -1 ) );
			$target = 'msgstr';
			$have   = true;
			continue;
		}
		if ( 0 === strpos( $line, 'msgstr[' ) ) {
			$target = null;
			continue;
		}
		if ( 0 === strpos( $line, 'msgstr ' ) ) {
			$msgstr = stripcslashes( substr( $line, 8, -1 ) );
			$target = 'msgstr';
			$have   = true;
			continue;
		}
		if ( '"' === $line[0] && null !== $target ) {
			$chunk = stripcslashes( substr( $line, 1, -1 ) );
			if ( 'msgid' === $target ) {
				$msgid .= $chunk;
			} else {
				$msgstr .= $chunk;
			}
		}
	}
	$flush();

	return $out;
}

/**
 * Escape a string for a .po literal.
 *
 * @param string $s
 * @return string
 */
function horsetools_po_escape( $s ) {
	return str_replace(
		array( "\\", '"', "\n", "\t", "\r" ),
		array( "\\\\", '\\"', '\\n', '\\t', '' ),
		(string) $s
	);
}

/**
 * Append entries to a .po file without creating duplicate msgids.
 *
 * If an entry already exists with a blank msgstr "", updates it in-place when
 * possible instead of appending a duplicate msgid.
 *
 * @param string               $path
 * @param array<string,string> $entries msgid => msgstr
 * @return int Number appended/filled.
 */
function horsetools_append_po( $path, array $entries ) {
	if ( ! $entries || ! is_file( $path ) || ! is_readable( $path ) ) {
		return 0;
	}
	$raw      = file_get_contents( $path );
	$existing = horsetools_read_po( $path );
	$lines    = array( '' );
	$added    = 0;
	$updated  = false;

	foreach ( $entries as $msgid => $msgstr ) {
		$msgid  = (string) $msgid;
		$msgstr = (string) $msgstr;
		if ( array_key_exists( $msgid, $existing ) ) {
			if ( '' === $existing[ $msgid ] && '' !== $msgstr ) {
				$esc_id  = preg_quote( horsetools_po_escape( $msgid ), '~' );
				$esc_str = str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), horsetools_po_escape( $msgstr ) );
				$pattern = '~(^msgid "' . $esc_id . '"\r?\n)msgstr ""(\r?$)~m';
				$new_raw = preg_replace( $pattern, '$1msgstr "' . $esc_str . '"$2', $raw, 1, $count );
				if ( $count > 0 && null !== $new_raw ) {
					$raw     = $new_raw;
					$updated = true;
					$added++;
				}
			}
			continue;
		}
		$lines[] = 'msgid "' . horsetools_po_escape( $msgid ) . '"';
		$lines[] = 'msgstr "' . horsetools_po_escape( $msgstr ) . '"';
		$lines[] = '';
		$added++;
	}

	if ( count( $lines ) > 1 ) {
		file_put_contents( $path, rtrim( $raw, "\r\n" ) . "\n" . implode( "\n", $lines ), LOCK_EX );
	} elseif ( $updated ) {
		file_put_contents( $path, $raw, LOCK_EX );
	}
	return $added;
}

/**
 * Compile msgid => msgstr into a binary .mo file.
 *
 * Implements the standard little-endian MO layout: magic, revision, count,
 * offsets of the original and translation string tables, then the tables and
 * the string data. Uses strict SORT_STRING ordering so numeric keys such as
 * "301" remain in strcmp() binary-search order.
 *
 * @param string               $path
 * @param array<string,string> $entries
 * @param string               $header msgstr for the empty msgid.
 * @return int Number of entries written.
 */
function horsetools_write_mo( $path, array $entries, $header = '' ) {
	$clean = array();
	foreach ( $entries as $k => $v ) {
		$v = (string) $v;
		if ( '' !== $v ) {
			$clean[ (string) $k ] = $v;
		}
	}
	ksort( $clean, SORT_STRING );

	// The header lives at the empty msgid and must sort first.
	$all = array( '' => (string) $header ) + $clean;
	ksort( $all, SORT_STRING );

	$count        = count( $all );
	$originals    = '';
	$translations = '';
	$origTable    = '';
	$transTable   = '';

	// 7 uint32 header, then two tables of 2 uint32 per entry.
	$headerSize    = 7 * 4;
	$tableSize     = $count * 8;
	$origDataStart = $headerSize + 2 * $tableSize;

	$offset = $origDataStart;
	foreach ( $all as $msgid => $msgstr ) {
		$msgid_str  = (string) $msgid;
		$len        = strlen( $msgid_str );
		$origTable .= pack( 'VV', $len, $offset );
		$originals .= $msgid_str . "\0";
		$offset    += $len + 1;
	}
	foreach ( $all as $msgid => $msgstr ) {
		$msgstr_str    = (string) $msgstr;
		$len           = strlen( $msgstr_str );
		$transTable   .= pack( 'VV', $len, $offset );
		$translations .= $msgstr_str . "\0";
		$offset       += $len + 1;
	}

	$mo  = pack( 'V', 0x950412de );                    // magic, little endian
	$mo .= pack( 'V', 0 );                             // revision
	$mo .= pack( 'V', $count );                        // string count
	$mo .= pack( 'V', $headerSize );                   // offset of original table
	$mo .= pack( 'V', $headerSize + $tableSize );      // offset of translation table
	$mo .= pack( 'V', 0 );                             // hash table size
	$mo .= pack( 'V', $headerSize + 2 * $tableSize );  // hash table offset
	$mo .= $origTable . $transTable . $originals . $translations;

	file_put_contents( $path, $mo, LOCK_EX );

	return $count;
}

/**
 * Verify a compiled .mo file's magic, entry count, and strict strcmp() sort order.
 *
 * @param string   $mo_path
 * @param int|null $expected_count Expected total MO entries (translated + 1 header), or null to skip count check.
 * @return array{ok:bool,error:string,count:int}
 */
function horsetools_verify_mo( $mo_path, $expected_count = null ) {
	if ( ! is_file( $mo_path ) || ! is_readable( $mo_path ) ) {
		return array( 'ok' => false, 'error' => 'missing or unreadable', 'count' => 0 );
	}
	$bin = file_get_contents( $mo_path );
	if ( false === $bin || strlen( $bin ) < 28 ) {
		return array( 'ok' => false, 'error' => 'truncated header', 'count' => 0 );
	}
	$head = unpack( 'Vmagic/Vrev/Vcount/VorigOff/VtransOff/VhashSz/VhashOff', substr( $bin, 0, 28 ) );
	if ( (int) $head['magic'] !== 0x950412de ) {
		return array( 'ok' => false, 'error' => 'invalid MO magic', 'count' => 0 );
	}
	if ( (int) $head['rev'] !== 0 ) {
		return array( 'ok' => false, 'error' => 'unsupported MO revision', 'count' => (int) $head['count'] );
	}
	$count   = (int) $head['count'];
	$origOff = (int) $head['origOff'];
	if ( null !== $expected_count && $count !== (int) $expected_count ) {
		return array(
			'ok'    => false,
			'error' => sprintf( 'entry count mismatch (mo=%d, expected=%d)', $count, (int) $expected_count ),
			'count' => $count,
		);
	}
	if ( $origOff + $count * 8 > strlen( $bin ) ) {
		return array( 'ok' => false, 'error' => 'truncated original table', 'count' => $count );
	}
	$prev = null;
	for ( $i = 0; $i < $count; $i++ ) {
		$rec = unpack( 'Vlen/Voff', substr( $bin, $origOff + $i * 8, 8 ) );
		$len = (int) $rec['len'];
		$off = (int) $rec['off'];
		if ( $off + $len > strlen( $bin ) ) {
			return array( 'ok' => false, 'error' => 'string offset out of bounds', 'count' => $count );
		}
		$str = substr( $bin, $off, $len );
		if ( null !== $prev && strcmp( $prev, $str ) >= 0 ) {
			return array(
				'ok'    => false,
				'error' => sprintf( 'unsorted key at index %d ("%s" >= "%s")', $i, $prev, $str ),
				'count' => $count,
			);
		}
		$prev = $str;
	}
	return array( 'ok' => true, 'error' => '', 'count' => $count );
}

/**
 * Scan non-vendor plugin PHP files for translatable strings in the target domain.
 *
 * Uses token_get_all() so brackets, quotes, multiline literals, concatenation,
 * _x/_ex/_n/_nx, and strict domain filtering are handled accurately.
 *
 * @param string $root   Plugin root directory.
 * @param string $domain Text domain to filter by (default 'horse-tools').
 * @return array{files:string[],entries:array<string,array{msgid:string,ctx:string,plural:string,refs:string[]}>,msgids:array<string,string>}
 */
function horsetools_scan_source_strings( $root, $domain = 'horse-tools' ) {
	$root      = rtrim( $root, '/\\' );
	$root_norm = str_replace( '\\', '/', $root );
	$skip      = '~[\\\\/](link[\\\\/](google-api|svg-sanitize)|node_modules|tools|vendor|\.git)[\\\\/]~';

	$files = array();
	$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		if ( ! $f->isFile() || 'php' !== strtolower( $f->getExtension() ) ) {
			continue;
		}
		$path_norm = str_replace( '\\', '/', $f->getPathname() );
		$rel       = ( 0 === strpos( $path_norm, $root_norm . '/' ) )
			? substr( $path_norm, strlen( $root_norm ) + 1 )
			: ltrim( str_replace( $root_norm, '', $path_norm ), '/' );
		if ( ! preg_match( $skip, '/' . $rel ) ) {
			$files[] = $f->getPathname();
		}
	}
	sort( $files );

	$specs = array(
		'__'         => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'_e'         => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'esc_html__' => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'esc_html_e' => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'esc_attr__' => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'esc_attr_e' => array( 'msg' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
		'_x'         => array( 'msg' => 0, 'plural' => null, 'ctx' => 1, 'domain' => 2 ),
		'_ex'        => array( 'msg' => 0, 'plural' => null, 'ctx' => 1, 'domain' => 2 ),
		'esc_html_x' => array( 'msg' => 0, 'plural' => null, 'ctx' => 1, 'domain' => 2 ),
		'esc_attr_x' => array( 'msg' => 0, 'plural' => null, 'ctx' => 1, 'domain' => 2 ),
		'_n'         => array( 'msg' => 0, 'plural' => 1, 'ctx' => null, 'domain' => 3 ),
		'_nx'        => array( 'msg' => 0, 'plural' => 1, 'ctx' => 3, 'domain' => 4 ),
	);

	$skip_prev_tokens = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NS_SEPARATOR );
	if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
		$skip_prev_tokens[] = T_NULLSAFE_OBJECT_OPERATOR;
	}

	$entries = array();
	$msgids  = array();

	foreach ( $files as $file ) {
		$file_norm = str_replace( '\\', '/', $file );
		$rel       = ( 0 === strpos( $file_norm, $root_norm . '/' ) )
			? substr( $file_norm, strlen( $root_norm ) + 1 )
			: ltrim( str_replace( $root_norm, '', $file_norm ), '/' );
		$tokens = token_get_all( file_get_contents( $file ) );
		$count  = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			if ( ! is_array( $t ) || T_STRING !== $t[0] ) {
				continue;
			}
			$fn = $t[1];
			if ( ! isset( $specs[ $fn ] ) ) {
				continue;
			}

			// Skip method calls, static calls, function declarations, and namespaced functions.
			for ( $b = $i - 1; $b >= 0 && is_array( $tokens[ $b ] ) && T_WHITESPACE === $tokens[ $b ][0]; $b-- ) {
			}
			if ( $b >= 0 && is_array( $tokens[ $b ] ) && in_array( $tokens[ $b ][0], $skip_prev_tokens, true ) ) {
				continue;
			}

			// Next non-whitespace token must be "(".
			for ( $j = $i + 1; $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0]; $j++ ) {
			}
			if ( $j >= $count || '(' !== $tokens[ $j ] ) {
				continue;
			}

			$args           = array();
			$paren          = 0;
			$bracket        = 0;
			$brace          = 0;
			$current        = null;
			$currentIsPlain = true;

			for ( $k = $j; $k < $count; $k++ ) {
				$tk = $tokens[ $k ];
				if ( '(' === $tk ) {
					$paren++;
					if ( 1 === $paren && 0 === $bracket && 0 === $brace ) {
						continue;
					}
					$currentIsPlain = false;
					continue;
				}
				if ( ')' === $tk ) {
					$paren--;
					if ( 0 === $paren ) {
						$args[] = $currentIsPlain ? $current : null;
						break;
					}
					$currentIsPlain = false;
					continue;
				}
				if ( '[' === $tk ) {
					$bracket++;
					$currentIsPlain = false;
					continue;
				}
				if ( ']' === $tk ) {
					$bracket--;
					$currentIsPlain = false;
					continue;
				}
				if ( '{' === $tk || ( is_array( $tk ) && ( T_CURLY_OPEN === $tk[0] || T_DOLLAR_OPEN_CURLY_BRACES === $tk[0] ) ) ) {
					$brace++;
					$currentIsPlain = false;
					continue;
				}
				if ( '}' === $tk ) {
					$brace--;
					$currentIsPlain = false;
					continue;
				}
				if ( 1 === $paren && 0 === $bracket && 0 === $brace && ',' === $tk ) {
					$args[]         = $currentIsPlain ? $current : null;
					$current        = null;
					$currentIsPlain = true;
					continue;
				}
				if ( 1 === $paren && 0 === $bracket && 0 === $brace ) {
					if ( is_array( $tk ) && T_CONSTANT_ENCAPSED_STRING === $tk[0] ) {
						$lit  = $tk[1];
						$q    = $lit[0];
						$body = substr( $lit, 1, -1 );
						$body = ( "'" === $q )
							? strtr( $body, array( "\\'" => "'", '\\\\' => '\\' ) )
							: stripcslashes( $body );
						$current = ( null === $current ) ? $body : ( $current . $body );
					} elseif ( is_array( $tk ) && in_array( $tk[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
						// ignore whitespace and comments inside literal expressions
					} elseif ( '.' === $tk ) {
						// string concatenation of literals is fine
					} else {
						$currentIsPlain = false;
					}
				} else {
					$currentIsPlain = false;
				}
			}

			$spec   = $specs[ $fn ];
			$domIdx = $spec['domain'];
			if ( ! isset( $args[ $domIdx ] ) || $domain !== $args[ $domIdx ] ) {
				continue;
			}

			$msgIdx = $spec['msg'];
			if ( ! isset( $args[ $msgIdx ] ) || null === $args[ $msgIdx ] ) {
				continue;
			}
			$msgid = $args[ $msgIdx ];

			$plural_str = '';
			if ( null !== $spec['plural'] ) {
				$pIdx = $spec['plural'];
				if ( ! isset( $args[ $pIdx ] ) || null === $args[ $pIdx ] ) {
					continue;
				}
				$plural_str = $args[ $pIdx ];
			}

			$ctx = '';
			if ( null !== $spec['ctx'] ) {
				$cIdx = $spec['ctx'];
				if ( ! isset( $args[ $cIdx ] ) || null === $args[ $cIdx ] ) {
					continue;
				}
				$ctx = $args[ $cIdx ];
			}

			$key = ( '' !== $ctx ? $ctx . "\x04" : '' ) . $msgid;
			if ( ! isset( $entries[ $key ] ) ) {
				$entries[ $key ] = array(
					'msgid'  => $msgid,
					'ctx'    => $ctx,
					'plural' => $plural_str,
					'refs'   => array(),
				);
			} elseif ( '' !== $plural_str && '' === $entries[ $key ]['plural'] ) {
				$entries[ $key ]['plural'] = $plural_str;
			}
			$entries[ $key ]['refs'][] = $rel . ':' . $t[2];

			if ( ! isset( $msgids[ $msgid ] ) ) {
				$msgids[ $msgid ] = $rel . ':' . $t[2];
			}
		}
	}

	ksort( $entries, SORT_STRING );

	return array(
		'files'   => $files,
		'entries' => $entries,
		'msgids'  => $msgids,
	);
}
