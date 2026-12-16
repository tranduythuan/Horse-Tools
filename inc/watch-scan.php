<?php
/**
 * Horse Tools — one walk over the site's content, shared by every watcher.
 *
 * The contact watch reads every published post. So does the outbound-link
 * inventory. So will whatever comes next. Giving each of them its own batch
 * cursor would mean reading eight hundred rows of `post_content` two and three
 * times over, on a shared host, to answer questions that could all be answered
 * from the same row.
 *
 * So the walk lives here and the watchers register as collectors. Each collector
 * is handed a whole batch at a time rather than a row at a time, so it reads and
 * writes its own option once per batch instead of once per post.
 *
 * The cursor carries a signature of the registered collectors. Add one — or
 * change how an existing one reads a post — and the signature no longer matches,
 * the pass starts again from the beginning, and every collector is asked to
 * throw away what it had. That is the alternative to a "remember to bump the
 * version" comment that nobody remembers to act on.
 *
 * @package Horse Tools
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

const HORSETOOLS_SCAN_STATE = 'horsetools_content_scan';

/**
 * Bumped by hand when a collector's *reading* changes without its name changing.
 *
 * Fixing a phone-number rule or teaching the link reader a new tag means the
 * stored results were produced by code that no longer exists. Re-reading is the
 * only way to make what is on screen match what the current code would say.
 *
 * "Reading" includes how much a collector is willing to keep. 1.3.29 raised the
 * link inventory's ceiling from 400 to 2000 and did not bump this, so on the one
 * site that had actually hit the old ceiling nothing re-read: the inventory
 * stayed truncated at 400, and the flag that reports truncation — which is only
 * set while collecting — stayed unset. The site went on reporting that its
 * content was watched. A fix that only applies to installations which have not
 * yet hit the bug is not a fix.
 */
const HORSETOOLS_SCAN_SCHEMA = '4';

/**
 * The registered collectors.
 *
 * A collector is `array( 'batch' => callable(array $rows), 'reset' => callable )`
 * keyed by a short stable name. The name is part of the cursor signature, so
 * renaming one forces a re-read — which is the right thing to do, since a rename
 * generally means the thing it collects has changed too.
 *
 * @return array<string,array>
 */
function horsetools_scan_collectors() {
	$c = (array) apply_filters( 'horsetools_scan_collectors', array() );
	ksort( $c );
	return $c;
}

/**
 * What the stored results were produced by.
 *
 * @return string
 */
function horsetools_scan_signature() {
	return substr( md5( HORSETOOLS_SCAN_SCHEMA . '|' . implode( ',', array_keys( horsetools_scan_collectors() ) ) ), 0, 12 );
}

/**
 * Post types carrying text a visitor can read.
 *
 * @return string[]
 */
function horsetools_scan_post_types() {
	$types = get_post_types( array( 'public' => true ), 'names' );
	unset( $types['attachment'] );
	// Snippets are not public themselves, but their bodies are printed into
	// pages that are.
	if ( post_type_exists( 'ht_snippet' ) ) {
		$types['ht_snippet'] = 'ht_snippet';
	}
	return array_values( $types );
}

/**
 * @return array{sig:string,done:bool,offset:int,since:string,tie_ts:string,tie_id:int,total:int}
 */
function horsetools_scan_state() {
	$s = get_option( HORSETOOLS_SCAN_STATE, array() );
	$s = is_array( $s ) ? $s : array();
	return array(
		'sig'    => isset( $s['sig'] ) ? (string) $s['sig'] : '',
		'done'   => ! empty( $s['done'] ),
		'offset' => isset( $s['offset'] ) ? (int) $s['offset'] : 0,
		'since'  => isset( $s['since'] ) ? (string) $s['since'] : '',
		'tie_ts' => isset( $s['tie_ts'] ) ? (string) $s['tie_ts'] : '',
		'tie_id' => isset( $s['tie_id'] ) ? (int) $s['tie_id'] : 0,
		'total'  => isset( $s['total'] ) ? (int) $s['total'] : 0,
	);
}

/**
 * Throw away every collector's results and put the cursor back to the start.
 *
 * Called when the signature no longer matches. It has to clear the collectors
 * too: their counts accumulate, so replaying the same eight hundred posts over
 * a set that was never emptied would report every number on the site as being
 * used twice as often as it is.
 */
function horsetools_scan_reset() {
	foreach ( horsetools_scan_collectors() as $collector ) {
		if ( isset( $collector['reset'] ) && is_callable( $collector['reset'] ) ) {
			call_user_func( $collector['reset'] );
		}
	}
	update_option(
		HORSETOOLS_SCAN_STATE,
		array(
			'sig'    => horsetools_scan_signature(),
			'done'   => false,
			'offset' => 0,
			'since'  => '',
			'tie_ts' => '',
			'tie_id' => 0,
			'total'  => 0,
		),
		false
	);
	if ( function_exists( 'delete_transient' ) ) {
		delete_transient( 'horsetools_scan_tick' );
		delete_transient( 'horsetools_scan_seen' );
	}
}

/**
 * Read one batch and hand it to every collector.
 *
 * @param int $size Posts per batch.
 * @return array{done:bool,offset:int,total:int,scanned:int}
 */
function horsetools_scan_batch( $size = 25 ) {
	global $wpdb;

	$collectors = horsetools_scan_collectors();
	$types      = horsetools_scan_post_types();
	if ( ! $collectors || ! $types ) {
		return array( 'done' => true, 'offset' => 0, 'total' => 0, 'scanned' => 0 );
	}

	$state = horsetools_scan_state();
	if ( $state['sig'] !== horsetools_scan_signature() ) {
		horsetools_scan_reset();
		$state = horsetools_scan_state();
	}

	$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );

	if ( $state['done'] ) {
		// Steady state: only what changed. On a site where nothing has been
		// edited this reads no post content at all.
		if ( $state['tie_id'] > 0 && '' !== $state['tie_ts'] ) {
			$sql  = "SELECT ID, post_title, post_excerpt, post_content, post_modified FROM {$wpdb->posts}"
				. " WHERE post_status = 'publish' AND post_type IN ($in) AND ((post_modified = %s AND ID > %d) OR post_modified > %s)"
				. ' ORDER BY post_modified ASC, ID ASC LIMIT %d';
			$args = array_merge( $types, array( $state['tie_ts'], (int) $state['tie_id'], $state['tie_ts'], (int) $size ) );
		} else {
			$sql  = "SELECT ID, post_title, post_excerpt, post_content, post_modified FROM {$wpdb->posts}"
				. " WHERE post_status = 'publish' AND post_type IN ($in) AND post_modified > %s"
				. ' ORDER BY post_modified ASC, ID ASC LIMIT %d';
			$args = array_merge( $types, array( '' !== $state['since'] ? $state['since'] : '1970-01-01 00:00:00', (int) $size ) );
		}
	} else {
		if ( ! $state['total'] ) {
			$state['total'] = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)", $types ) // phpcs:ignore WordPress.DB
			);
		}
		$sql  = "SELECT ID, post_title, post_excerpt, post_content FROM {$wpdb->posts}"
			. " WHERE post_status = 'publish' AND post_type IN ($in)"
			. ' ORDER BY ID ASC LIMIT %d OFFSET %d';
		$args = array_merge( $types, array( (int) $size, (int) $state['offset'] ) );
	}

	$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB

	if ( $rows ) {
		foreach ( $collectors as $collector ) {
			if ( isset( $collector['batch'] ) && is_callable( $collector['batch'] ) ) {
				call_user_func( $collector['batch'], $rows );
			}
		}
	}

	$n = count( $rows );

	if ( $state['done'] ) {
		if ( $n ) {
			$last = $rows[ $n - 1 ];
			if ( $n >= $size && isset( $last->post_modified ) && '' !== (string) $last->post_modified && isset( $last->ID ) && (int) $last->ID > 0 ) {
				$state['since']  = (string) $last->post_modified;
				$state['tie_ts'] = (string) $last->post_modified;
				$state['tie_id'] = (int) $last->ID;
			} else {
				$now             = current_time( 'mysql' );
				$last_ts         = isset( $last->post_modified ) ? (string) $last->post_modified : '';
				$floor           = $last_ts >= $state['tie_ts'] ? $last_ts : $state['tie_ts'];
				$state['since']  = ( '' !== $floor && $now < $floor ) ? $floor : $now;
				$state['tie_ts'] = '';
				$state['tie_id'] = 0;
			}
			update_option( HORSETOOLS_SCAN_STATE, $state, false );
		} elseif ( $state['tie_id'] > 0 || '' !== $state['tie_ts'] ) {
			$now             = current_time( 'mysql' );
			$state['since']  = ( '' !== $state['tie_ts'] && $now < $state['tie_ts'] ) ? $state['tie_ts'] : $now;
			$state['tie_ts'] = '';
			$state['tie_id'] = 0;
			update_option( HORSETOOLS_SCAN_STATE, $state, false );
		}
		return array( 'done' => true, 'offset' => $state['total'], 'total' => $state['total'], 'scanned' => $n );
	}

	$state['offset'] += $n;
	if ( $n < $size ) {
		$state['done']   = true;
		$state['since']  = current_time( 'mysql' );
		$state['tie_ts'] = '';
		$state['tie_id'] = 0;
	}
	update_option( HORSETOOLS_SCAN_STATE, $state, false );

	return array(
		'done'    => $state['done'],
		'offset'  => $state['offset'],
		'total'   => $state['total'],
		'scanned' => $n,
	);
}

/**
 * Walk the scan forward while somebody is using the admin.
 *
 * WP-Cron is not reliable enough to be the only driver — this plugin has already
 * shipped a scheduled task that never ran once — and the first pass has to finish
 * before any of the watches mean anything. One small batch per admin page load
 * gets there without a screen to sit and watch. Once it is done the cost is a
 * single indexed query every quarter of an hour that usually returns nothing.
 */
function horsetools_scan_tick() {
	if ( wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_transient( 'horsetools_scan_tick' ) ) {
		return;
	}
	set_transient( 'horsetools_scan_tick', 1, 5 );

	$state = horsetools_scan_state();
	if ( $state['done'] && $state['sig'] === horsetools_scan_signature() ) {
		if ( get_transient( 'horsetools_scan_seen' ) ) {
			return;
		}
		set_transient( 'horsetools_scan_seen', 1, 15 * MINUTE_IN_SECONDS );
	}
	horsetools_scan_batch( 25 );
}
add_action( 'admin_init', 'horsetools_scan_tick', 20 );

/**
 * Read everything again from the beginning, at the owner's request.
 *
 * Without this the watchers had no way back. Both inventories only ever add: a
 * domain or a phone number found once stays on the list for good, because the
 * steady-state pass only reads posts that changed and a post that no longer
 * contains something cannot report its absence.
 *
 * Which broke the response to an incident at the exact moment it mattered.
 * Somebody injects a link, the plugin says so, the owner cleans the post — and
 * the domain is still on the unapproved list, the health row is still red, and
 * the only button that makes it stop is the one that approves the attacker's
 * domain. Doing the right thing left the alarm on; doing the wrong thing turned
 * it off. That is the worst incentive a security feature can have.
 */
add_action( 'wp_ajax_horsetools_scan_rescan', 'horsetools_scan_rescan_ajax' );
function horsetools_scan_rescan_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Forbidden', 'horse-tools' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'horsetools_scan', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'horse-tools' ) ), 403 );
	}
	horsetools_scan_reset();
	wp_send_json_success();
}

/**
 * The button for it, with the sentence that explains when to press it.
 *
 * @param string $why Extra line of context for where it is being shown.
 */
function horsetools_scan_rescan_button( $why = '' ) {
	?>
	<p class="ht-note" style="max-width:48em">
		<i class="ti ti-bulb"></i>
		<?php esc_html_e( 'Removed something from a post and it is still listed here? The lists only grow as your content is read, and a post that no longer contains something cannot say so. Read everything again and the lists will match what is actually there now.', 'horse-tools' ); ?>
		<?php if ( '' !== $why ) : ?>
			<br><?php echo esc_html( $why ); ?>
		<?php endif; ?>
	</p>
	<p>
		<button type="button" class="button" id="ht-rescan" data-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_scan' ) ); ?>">
			<?php esc_html_e( 'Read all my content again', 'horse-tools' ); ?>
		</button>
		<span id="ht-rescan-out" style="margin-left:10px"></span>
	</p>
	<script>
	(function(){
		if (window.htRescanBound) { return; }
		window.htRescanBound = true;
		var errFallback = <?php echo wp_json_encode( __( 'Could not start the rescan.', 'horse-tools' ) ); ?>;
		document.addEventListener('click', function (e) {
			var b = e.target && e.target.closest ? e.target.closest('#ht-rescan') : null;
			if (!b || b.disabled) { return; }
			b.disabled = true;
			var out = document.getElementById('ht-rescan-out');
			if (out) { out.style.color = ''; out.textContent = <?php echo wp_json_encode( __( 'Starting…', 'horse-tools' ) ); ?>; }
			fetch(ajaxurl, {method:'POST', credentials:'same-origin',
				headers:{'Content-Type':'application/x-www-form-urlencoded'},
				body:'action=horsetools_scan_rescan&nonce=' + encodeURIComponent(b.dataset.nonce)})
			.then(function (r) { return r.text().then(function (t) { try { return {ok: r.ok, json: JSON.parse(t)}; } catch (err) { return {ok: false, json: null}; } }); })
			.then(function (p) {
				if (p.ok && p.json && p.json.success) { location.reload(); return; }
				b.disabled = false;
				if (out) {
					out.style.color = '#c0392b';
					out.textContent = (p.json && p.json.data && p.json.data.message) ? p.json.data.message : errFallback;
				}
			})
			.catch(function () {
				b.disabled = false;
				if (out) { out.style.color = '#c0392b'; out.textContent = errFallback; }
			});
		});
	})();
	</script>
	<?php
}

/**
 * Has the first full pass finished under the current signature?
 *
 * Every watcher has to ask this before it says anything: a set assembled from
 * the first forty of eight hundred posts is not an answer, and reporting it as
 * one would mean announcing a "new" contact detail on every admin load until the
 * pass caught up.
 *
 * @return bool
 */
function horsetools_scan_finished() {
	$state = horsetools_scan_state();
	return $state['done'] && $state['sig'] === horsetools_scan_signature();
}

/**
 * @return array{read:int,total:int}
 */
function horsetools_scan_progress() {
	$state = horsetools_scan_state();
	return array( 'read' => $state['offset'], 'total' => $state['total'] );
}
