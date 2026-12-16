<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Delete posts by type or status, properly.
 *
 * These three tools used to run a bare `DELETE FROM wp_posts`, which is wrong
 * twice over. It leaves the postmeta rows, the term relationships and (for
 * attachments) the files on disk behind — so a tool sold as "clean the
 * database" made it dirtier — and it never fires before_delete_post, so other
 * plugins never learn the post is gone.
 *
 * They also ended in `return true` with no wp_send_json_* call, so
 * admin-ajax.php echoed "0" and died. The JavaScript printed "All revisions
 * have been deleted" regardless — whether 4,000 rows went or none did, and
 * even if the query had failed. The try/catch was dead code: wpdb does not
 * throw by default.
 *
 * @param array $query_args Args merged into the WP_Query lookup.
 * @return int Number of posts actually deleted.
 */
/**
 * Shared security guard for all Clean AJAX endpoints.
 *
 * Checks capability FIRST, then validates the nonce without wp_die(), returning
 * HTTP 403 JSON on either failure.
 *
 * @param string $nonce_action Expected nonce action name.
 */
function horsetools_clean_ajax_guard( $nonce_action ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Forbidden', 'horse-tools' ) ), 403 );
    }
    if ( ! check_ajax_referer( $nonce_action, 'security', false ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'horse-tools' ) ), 403 );
    }
}

function horsetools_delete_posts_where( array $query_args ) {
    $deleted  = 0;
    $offset   = 0;
    $defaults = array(
        'posts_per_page'         => 200,
        'fields'                 => 'ids',
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'suppress_filters'       => true,
    );
    do {
        $args           = array_merge( $defaults, $query_args );
        $args['offset'] = $offset;
        $ids            = get_posts( $args );
        if ( empty( $ids ) ) {
            break;
        }
        $batch_deleted = 0;
        foreach ( $ids as $id ) {
            if ( wp_delete_post( (int) $id, true ) ) {
                $deleted++;
                $batch_deleted++;
            }
        }
        $offset += count( $ids ) - $batch_deleted;
    } while ( count( $ids ) === 200 );

    return $deleted;
}

/**
 * How many days of post revisions are never deleted.
 *
 * Revisions are the only way back after somebody edits a published post — the
 * incident flow's "restore the version from before this was injected" has
 * nothing to work with once they are gone, and neither does the diff that shows
 * what was added. Horse Tools deletes them, and can be set to do it on a
 * schedule, so without a floor the plugin quietly removes its own recovery path.
 *
 * The point of the cleaner is reclaiming space from years of accumulation.
 * Nobody frees a meaningful amount by deleting last month's, so keeping a month
 * costs the feature almost nothing and keeps the way back open.
 *
 * @return int Days; 0 disables the floor entirely.
 */
function horsetools_clean_revision_keep_days() {
	return (int) apply_filters( 'horsetools_clean_revision_keep_days', 30 );
}

/** The cut-off as a date_query, or an empty array when the floor is off. */
function horsetools_clean_revision_window() {
	$days = horsetools_clean_revision_keep_days();
	if ( $days < 1 ) {
		return array();
	}
	return array( 'date_query' => array( array( 'column' => 'post_date', 'before' => $days . ' days ago' ) ) );
}
# nhan nut xoa het ban ghi tam trong csdl làm sach csdl
function horsetools_delete_post_revisions() {
    horsetools_clean_ajax_guard( 'horsetools_post_revisions' );
    $deleted = horsetools_delete_posts_where( array_merge( array(
        'post_type'   => 'revision',
        'post_status' => 'any',
    ), horsetools_clean_revision_window() ) );
    wp_send_json_success( array( 'deleted_count' => $deleted ) );
}
add_action('wp_ajax_horsetools_delete_revisions', 'horsetools_delete_post_revisions');
# nhan nut xoa ban luu tu dong trong csdl
function horsetools_delete_auto_drafts() {
    horsetools_clean_ajax_guard( 'horsetools_post_drafts' );
    $deleted = horsetools_delete_posts_where( array(
        'post_type'   => 'any',
        'post_status' => 'auto-draft',
    ) );
    wp_send_json_success( array( 'deleted_count' => $deleted ) );
}
add_action('wp_ajax_horsetools_delete_auto_drafts', 'horsetools_delete_auto_drafts');
# xoa tat ca bai trong thung rac
function horsetools_delete_all_trashed_posts() {
    horsetools_clean_ajax_guard( 'horsetools_post_trashed' );
    $deleted = horsetools_delete_posts_where( array(
        'post_type'   => 'any',
        'post_status' => 'trash',
    ) );
    wp_send_json_success( array( 'deleted_count' => $deleted ) );
}
add_action('wp_ajax_horsetools_delete_all_trashed_posts', 'horsetools_delete_all_trashed_posts');
# xoa binh luan cho
/**
 * Permanently delete every comment with the given status.
 *
 * Notes on what changed here and why:
 *  - `sleep(1)` per batch was pure cost. On a site with 5,000 spam comments it
 *    added 25 seconds of doing nothing and pushed the request into a timeout,
 *    at which point the browser reported failure even though thousands of
 *    comments had already been deleted.
 *  - `wp_trash_comment()` immediately followed by `wp_delete_comment($id, true)`
 *    wrote every row twice. The force delete alone is enough.
 *
 * @param string $status Comment status to clear ('hold', 'spam', 'trash').
 * @return int Number deleted.
 */
function horsetools_delete_comments_by_status( $status ) {
    $deleted = 0;
    $offset  = 0;
    do {
        $ids = get_comments( array(
            'status'  => $status,
            'number'  => 200,
            'offset'  => $offset,
            'orderby' => 'comment_ID',
            'order'   => 'ASC',
            'fields'  => 'ids',
        ) );
        if ( empty( $ids ) ) {
            break;
        }
        $batch_deleted = 0;
        foreach ( $ids as $id ) {
            if ( wp_delete_comment( (int) $id, true ) ) {
                $deleted++;
                $batch_deleted++;
            }
        }
        // Advance past rows that were not deleted (e.g. blocked by a filter)
        // so the loop always terminates cleanly.
        $offset += count( $ids ) - $batch_deleted;
    } while ( count( $ids ) === 200 );

    return $deleted;
}

function horsetools_del_comments_pend_ajax() {
    horsetools_clean_ajax_guard( 'horsetools_del_comenpend_nonce' );
    wp_send_json_success(array('deleted_count' => horsetools_delete_comments_by_status('hold')));
}
add_action('wp_ajax_horsetools_del_comenpend', 'horsetools_del_comments_pend_ajax');
# xoa binh luan spam
function horsetools_del_comments_spam_ajax() {
    horsetools_clean_ajax_guard( 'horsetools_del_comenspam_nonce' );
    wp_send_json_success(array('deleted_count' => horsetools_delete_comments_by_status('spam')));
}
add_action('wp_ajax_horsetools_del_comenspam', 'horsetools_del_comments_spam_ajax');
# xoa binh luan thung rac
function horsetools_del_comments_trash_ajax() {
    horsetools_clean_ajax_guard( 'horsetools_del_comentrash_nonce' );
    wp_send_json_success(array('deleted_count' => horsetools_delete_comments_by_status('trash')));
}
add_action('wp_ajax_horsetools_del_comentrash', 'horsetools_del_comments_trash_ajax');
# xoa binh luan chua url
function horsetools_del_comments_link_ajax() {
    horsetools_clean_ajax_guard( 'horsetools_del_comenlink_nonce' );
    // Two defects fixed here.
    //
    // 1. It never terminated. get_comments() was called with no offset, so a
    //    batch containing no links returned the same 200 rows forever; with the
    //    sleep(1) in the loop the request just span until max_execution_time.
    //    Now the scan pages with an explicit offset and collects IDs first.
    //
    // 2. The match was `link in body OR author filled in the Website field`.
    //    The Website field is an ordinary, optional part of the WordPress
    //    comment form, so the second clause deleted most legitimate comments on
    //    most sites — under a button labelled "delete comments containing
    //    links". Only the comment body is matched now, which is what the label
    //    promises.
    $ids    = array();
    $offset = 0;
    do {
        $batch = get_comments( array(
            'status' => 'all',
            'number' => 200,
            'offset' => $offset,
        ) );
        foreach ( $batch as $comment ) {
            if ( preg_match( '/<a\s|https?:\/\/|www\.[^\s]+/i', $comment->comment_content ) ) {
                $ids[] = (int) $comment->comment_ID;
            }
        }
        $offset += 200;
    } while ( count( $batch ) === 200 );

    $deleted = 0;
    foreach ( $ids as $id ) {
        if ( wp_delete_comment( $id, true ) ) {
            $deleted++;
        }
    }
    wp_send_json_success(array('deleted_count' => $deleted));
}
add_action('wp_ajax_horsetools_del_comenlink', 'horsetools_del_comments_link_ajax');
# xóa ảnh 404 trong media
function horsetools_delete_404_attachments() {
    horsetools_clean_ajax_guard( 'horsetools_media_del' );
    // Was: a single get_posts() capped at 200 with no offset and no
    // post_status, so it scanned at most the newest 200 attachments — and
    // get_posts() defaults post_status to 'publish' while attachments are
    // 'inherit', so it may have scanned nothing at all. The partial result was
    // then reported as a total.
    $deletedCount = 0;
    $scanned      = 0;
    $offset       = 0;
    do {
        $attachments = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 200,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );
        foreach ( $attachments as $attachmentID ) {
            $scanned++;
            $file_path = get_attached_file( $attachmentID );
            if ( $file_path && ! file_exists( $file_path ) && wp_delete_attachment( $attachmentID, true ) ) {
                $deletedCount++;
            } else {
                // Only advance the offset past rows we did not remove;
                // deleting shifts everything after it back by one.
                $offset++;
            }
        }
    } while ( count( $attachments ) === 200 );

    wp_send_json_success(array('deleted_count' => $deletedCount, 'scanned' => $scanned));
}
add_action('wp_ajax_horsetools_delete_media', 'horsetools_delete_404_attachments');
# xoa media thum 404
function horsetools_delete_404_thumbnails() {
    horsetools_clean_ajax_guard( 'horsetools_media_thum_del' );
    // This does NOT delete images — it removes entries for thumbnail files that
    // are already missing from disk out of the attachment metadata, so the
    // media library stops referring to files that are not there. The old code
    // reported that count as "images deleted", which was simply untrue. It also
    // scanned only the newest 200 attachments with the wrong post_status.
    $cleanedEntries = 0;
    $scanned        = 0;
    $offset         = 0;
    do {
        $attachments = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 200,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );
        foreach ( $attachments as $attachmentID ) {
            $scanned++;
            $meta = wp_get_attachment_metadata( $attachmentID );
            if ( ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
                continue;
            }
            $base    = get_attached_file( $attachmentID );
            $changed = false;
            foreach ( $meta['sizes'] as $size => $data ) {
                if ( ! is_array( $data ) || empty( $data['file'] ) || ! $base ) {
                    continue;
                }
                $thumbnail_path = trailingslashit( dirname( $base ) ) . basename( (string) $data['file'] );
                if ( ! file_exists( $thumbnail_path ) ) {
                    unset( $meta['sizes'][ $size ] );
                    $cleanedEntries++;
                    $changed = true;
                }
            }
            if ( $changed ) {
                wp_update_attachment_metadata( $attachmentID, $meta );
            }
        }
        $offset += 200;
    } while ( count( $attachments ) === 200 );

    wp_send_json_success(array('deleted_count' => $cleanedEntries, 'scanned' => $scanned));
}
add_action('wp_ajax_horsetools_delete_media_thum', 'horsetools_delete_404_thumbnails');
/**
 * Thumbnail-file deletion by size name — used by the "Delete cropped image"
 * buttons below. These two helpers used to live in inc/media.php, but the Clean
 * module is their only caller, so on a site with the Media module switched OFF
 * this feature fatalled with an "undefined function" error. They live here now
 * so Clean is self-contained. Guarded with function_exists so an older
 * media.php that still declares them cannot trigger a redeclare fatal.
 */
if ( ! function_exists( 'horsetools_delete_thumbnails' ) ) {
	function horsetools_delete_thumbnails( $thumbnail_name, $limit = 500 ) {
		$deleted_count = 0;
		$offset        = 0;
		do {
			$attachments = get_posts( array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			) );
			if ( empty( $attachments ) ) {
				break;
			}
			foreach ( $attachments as $attachment_id ) {
				if ( $deleted_count >= $limit ) {
					break 2;
				}
				$deleted_count += horsetools_delete_all_thumbnails( (int) $attachment_id, $thumbnail_name );
			}
			$offset += 200;
		} while ( count( $attachments ) === 200 );
		return $deleted_count;
	}
}
if ( ! function_exists( 'horsetools_delete_all_thumbnails' ) ) {
	function horsetools_delete_all_thumbnails( $attachment_id, $thumbnail_name ) {
		$deleted_count = 0;
		$metadata      = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $metadata ) || empty( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) ) {
			return 0;
		}
		$upload_dir = wp_get_upload_dir();
		$basedir    = ! empty( $upload_dir['basedir'] ) ? $upload_dir['basedir'] : '';
		$base_real  = $basedir ? realpath( $basedir ) : false;
		$norm       = function ( $p ) {
			return function_exists( 'wp_normalize_path' ) ? wp_normalize_path( $p ) : str_replace( '\\', '/', $p );
		};
		$base_prefix = $base_real ? trailingslashit( $norm( $base_real ) ) : '';
		$rel_dir     = ! empty( $metadata['file'] ) ? dirname( (string) $metadata['file'] ) : '';
		if ( '.' === $rel_dir || '/' === $rel_dir || '\\' === $rel_dir ) {
			$rel_dir = '';
		}
		$target_dir = $basedir ? trailingslashit( $basedir ) . ( '' !== $rel_dir ? trailingslashit( ltrim( $rel_dir, '/\\' ) ) : '' ) : '';

		$changed = false;
		foreach ( $metadata['sizes'] as $size => $data ) {
			if ( $size !== $thumbnail_name ) {
				continue;
			}
			if ( is_array( $data ) && ! empty( $data['file'] ) && is_string( $data['file'] ) && '' !== $target_dir && '' !== $base_prefix ) {
				$thumb_file = $data['file'];
				// Reject path separators or traversal segments in thumbnail filename.
				if ( false === strpos( $thumb_file, '..' ) && false === strpos( $thumb_file, '/' ) && false === strpos( $thumb_file, '\\' ) ) {
					$candidate = $target_dir . $thumb_file;
					$real_file = realpath( $candidate );
					if ( $real_file && 0 === strpos( $norm( $real_file ), $base_prefix ) && is_file( $real_file ) ) {
						if ( @unlink( $real_file ) ) {
							$deleted_count++;
						}
					}
				}
			}
			unset( $metadata['sizes'][ $size ] );
			$changed = true;
		}
		if ( $changed ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
		return $deleted_count;
	}
}
# ajax xoa file crop
function horsetools_delete_images_by_size_callback() {
    horsetools_clean_ajax_guard( 'horsetools_delete_crop_nonce' );
    $size_name = ( isset( $_POST['size'] ) && is_string( $_POST['size'] ) ) ? sanitize_text_field( wp_unslash( $_POST['size'] ) ) : '';
    if ( '' !== $size_name ) {
        $limit         = 500; // Giới hạn số lượng hình muốn xóa
        $deleted_count = horsetools_delete_thumbnails( $size_name, $limit );
        wp_send_json_success( __( 'Deleted', 'horse-tools' ) . ' ' . $size_name . ': ' . $deleted_count . ' ' . __( 'images', 'horse-tools' ) );
    } else {
        wp_send_json_error( array( 'message' => __( 'No size', 'horse-tools' ) ), 400 );
    }
}
add_action('wp_ajax_horsetools_delete_images_by_size', 'horsetools_delete_images_by_size_callback');

/* =========================================================================
 * Count-before-you-delete
 *
 * Every button on the Clean screen used to fire blind: no number beforehand,
 * a hardcoded "done" message afterwards, and — for three of them — a success
 * report even when nothing was deleted. This adds a preview so the button can
 * read "Delete 4,182 revisions (~31 MB)" before it is pressed and report the
 * real figure after.
 * ====================================================================== */

/**
 * The cleanup targets, each with a human label, a count callback and the work
 * to perform. `schedulable` marks the ones safe to run unattended on cron;
 * `comments_links` is deliberately not schedulable because it deletes by a
 * content pattern and must stay a conscious, one-off action.
 *
 * @return array<string,array>
 */
function horsetools_clean_targets() {
	return array(
		'revisions' => array(
			'label'       => __( 'Delete revisions', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_revisions',
			'run'         => 'horsetools_clean_run_revisions',
			'schedulable' => true,
			'group'       => 'content',
		),
		'auto_drafts' => array(
			'label'       => __( 'Delete autosaves', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_auto_drafts',
			'run'         => 'horsetools_clean_run_auto_drafts',
			'schedulable' => true,
			'group'       => 'content',
		),
		'trashed_posts' => array(
			'label'       => __( 'Empty trash', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_trashed_posts',
			'run'         => 'horsetools_clean_run_trashed_posts',
			'schedulable' => true,
			'group'       => 'content',
		),
		'comments_pending' => array(
			'label'       => __( 'Pending comments', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_comments_pending',
			'run'         => 'horsetools_clean_run_comments_pending',
			'schedulable' => false,
			'group'       => 'comment',
		),
		'comments_spam' => array(
			'label'       => __( 'Spam comments', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_comments_spam',
			'run'         => 'horsetools_clean_run_comments_spam',
			'schedulable' => true,
			'group'       => 'comment',
		),
		'comments_trash' => array(
			'label'       => __( 'Trashed comments', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_comments_trash',
			'run'         => 'horsetools_clean_run_comments_trash',
			'schedulable' => true,
			'group'       => 'comment',
		),
		'comments_links' => array(
			'label'       => __( 'Comments containing links', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_comments_links',
			'run'         => null, // manual only; keeps its own AJAX handler
			'schedulable' => false,
			'group'       => 'comment',
		),
		// The two media targets need a per-file disk check, so a precise count
		// is impossible up front. They report the total attachment count as an
		// upper bound (estimated) and are not schedulable.
		'media_404' => array(
			'label'       => __( 'Delete all 404 images', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_media',
			'run'         => null,
			'schedulable' => false,
			'group'       => 'media',
		),
		'media_thumbs_404' => array(
			'label'       => __( 'Delete all 404 thumbnail images', 'horse-tools' ),
			'count'       => 'horsetools_clean_count_media',
			'run'         => null,
			'schedulable' => false,
			'group'       => 'media',
		),
	);
}

/** Count callbacks. Each returns array( count, estimated, size ). */

function horsetools_clean_count_revisions() {
	global $wpdb;
	// Count only what would actually be deleted. A preview that promises 4,182
	// and then removes 900 is worse than no preview at all.
	$days = horsetools_clean_revision_keep_days();
	if ( $days > 0 ) {
		$cutoff_ts = time() - ( $days * DAY_IN_SECONDS );
		if ( function_exists( 'wp_date' ) ) {
			$cutoff = wp_date( 'Y-m-d H:i:s', $cutoff_ts );
		} elseif ( function_exists( 'current_time' ) ) {
			$cutoff = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
		} else {
			$cutoff = gmdate( 'Y-m-d H:i:s', $cutoff_ts );
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_date < %s", 'revision', $cutoff ) );
		$size  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(post_content)) FROM {$wpdb->posts} WHERE post_type = %s AND post_date < %s", 'revision', $cutoff ) );
	} else {
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'revision' ) );
		$size  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(post_content)) FROM {$wpdb->posts} WHERE post_type = %s", 'revision' ) );
	}
	return array( 'count' => $count, 'estimated' => false, 'size' => $size );
}

function horsetools_clean_count_auto_drafts() {
	global $wpdb;
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s", 'auto-draft' ) );
	return array( 'count' => $count, 'estimated' => false, 'size' => 0 );
}

function horsetools_clean_count_trashed_posts() {
	global $wpdb;
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s", 'trash' ) );
	return array( 'count' => $count, 'estimated' => false, 'size' => 0 );
}

function horsetools_clean_count_comments_pending() {
	$c = wp_count_comments();
	return array( 'count' => (int) $c->moderated, 'estimated' => false, 'size' => 0 );
}

function horsetools_clean_count_comments_spam() {
	$c = wp_count_comments();
	return array( 'count' => (int) $c->spam, 'estimated' => false, 'size' => 0 );
}

function horsetools_clean_count_comments_trash() {
	$c = wp_count_comments();
	return array( 'count' => (int) $c->trash, 'estimated' => false, 'size' => 0 );
}

function horsetools_clean_count_comments_links() {
	// A real count would scan every comment body. Report the total as an upper
	// bound and mark it estimated so the UI does not present it as exact.
	$c = wp_count_comments();
	return array( 'count' => (int) $c->total_comments, 'estimated' => true, 'size' => 0 );
}

function horsetools_clean_count_media() {
	global $wpdb;
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", 'attachment' ) );
	return array( 'count' => $count, 'estimated' => true, 'size' => 0 );
}

/** Run callbacks, shared by the AJAX handlers and the cron driver. */

function horsetools_clean_run_revisions() {
	return horsetools_delete_posts_where( array_merge(
		array( 'post_type' => 'revision', 'post_status' => 'any' ),
		horsetools_clean_revision_window()
	) );
}
function horsetools_clean_run_auto_drafts() {
	return horsetools_delete_posts_where( array( 'post_type' => 'any', 'post_status' => 'auto-draft' ) );
}
function horsetools_clean_run_trashed_posts() {
	return horsetools_delete_posts_where( array( 'post_type' => 'any', 'post_status' => 'trash' ) );
}
function horsetools_clean_run_comments_pending() {
	return horsetools_delete_comments_by_status( 'hold' );
}
function horsetools_clean_run_comments_spam() {
	return horsetools_delete_comments_by_status( 'spam' );
}
function horsetools_clean_run_comments_trash() {
	return horsetools_delete_comments_by_status( 'trash' );
}

/**
 * Preview endpoint: every target's current count in one response.
 */
function horsetools_clean_preview_ajax() {
	horsetools_clean_ajax_guard( 'horsetools_clean_preview' );
	$out = array();
	foreach ( horsetools_clean_targets() as $id => $target ) {
		$out[ $id ] = call_user_func( $target['count'] );
	}
	wp_send_json_success( $out );
}
add_action( 'wp_ajax_horsetools_clean_preview', 'horsetools_clean_preview_ajax' );

/* =========================================================================
 * Scheduled cleanup
 *
 * One daily cron tick. Each schedulable target carries a frequency
 * (off/daily/weekly/monthly) in horsetools_settings under a clean-cron-<id>
 * key, plus a last-run timestamp in a separate option. On each tick a target
 * runs only if its interval has elapsed, so weekly and monthly work off a
 * daily wake without needing several scheduled events.
 * ====================================================================== */

/**
 * @return array<string,int> frequency slug => interval in seconds (0 = off).
 */
function horsetools_clean_cron_intervals() {
	return array(
		'off'     => 0,
		'daily'   => DAY_IN_SECONDS,
		'weekly'  => WEEK_IN_SECONDS,
		'monthly' => MONTH_IN_SECONDS,
	);
}

/**
 * Keep the daily event scheduled while any target is set to auto-run, and
 * cleared when none is. Called on admin_init, cheap and idempotent.
 */
function horsetools_clean_cron_sync() {
	if ( function_exists( 'horsetools_opt_flush' ) ) {
		horsetools_opt_flush( 'clean' );
	}
	$intervals = horsetools_clean_cron_intervals();
	$wanted    = false;
	foreach ( horsetools_clean_targets() as $id => $target ) {
		if ( empty( $target['schedulable'] ) ) {
			continue;
		}
		$freq = horsetools_opt( 'clean', 'cron-' . $id, 'off' );
		if ( is_string( $freq ) && isset( $intervals[ $freq ] ) && $intervals[ $freq ] > 0 ) {
			$wanted = true;
			break;
		}
	}
	$scheduled = (bool) wp_next_scheduled( 'horsetools_scheduled_clean' );
	if ( $wanted && ! $scheduled ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'horsetools_scheduled_clean' );
	} elseif ( ! $wanted && $scheduled ) {
		wp_clear_scheduled_hook( 'horsetools_scheduled_clean' );
	}
}
add_action( 'admin_init', 'horsetools_clean_cron_sync' );
add_action( 'update_option_horsetools_clean_settings', 'horsetools_clean_cron_sync' );
add_action( 'add_option_horsetools_clean_settings', 'horsetools_clean_cron_sync' );

/**
 * The cron driver. Runs each due target and records when it ran.
 */
function horsetools_scheduled_clean_run() {
	$intervals = horsetools_clean_cron_intervals();
	$last      = get_option( 'horsetools_clean_cron_last', array() );
	if ( ! is_array( $last ) ) {
		$last = array();
	}
	$now = time();

	foreach ( horsetools_clean_targets() as $id => $target ) {
		if ( empty( $target['schedulable'] ) || empty( $target['run'] ) ) {
			continue;
		}
		$freq = horsetools_opt( 'clean', 'cron-' . $id, 'off' );
		if ( ! is_string( $freq ) || empty( $intervals[ $freq ] ) ) {
			continue;
		}
		$due = ! isset( $last[ $id ] ) || ( $now - (int) $last[ $id ] ) >= $intervals[ $freq ];
		if ( ! $due ) {
			continue;
		}
		call_user_func( $target['run'] );
		$last[ $id ] = $now;
	}
	update_option( 'horsetools_clean_cron_last', $last, false );
}
add_action( 'horsetools_scheduled_clean', 'horsetools_scheduled_clean_run' );



