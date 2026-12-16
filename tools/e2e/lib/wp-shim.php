<?php
/**
 * Horse Tools E2E — WordPress Runtime Shim (PHP 7.3.4 compatible).
 *
 * Provides isolated constants, in-memory $wpdb, options/transients, hooks,
 * shortcodes, blocks, users/roles/capabilities, nonces, exception-based exit
 * interception (wp_send_json_*, wp_die, wp_redirect, wp_safe_redirect),
 * HTTP mock router & SSRF test helpers, posts/meta/attachments/terms/comments,
 * WP_Query, cron, mail capture, admin/enqueue/FS/i18n APIs, and lifecycle
 * helpers (ht_e2e_reset_wp, ht_e2e_boot_plugin, ht_e2e_call_ajax,
 * ht_e2e_call_admin_post, ht_e2e_subrequest, ht_e2e_mock_http).
 */

if ( ! defined( 'HORSETOOLS_REPO_ROOT' ) ) {
	define( 'HORSETOOLS_REPO_ROOT', str_replace( '\\', '/', realpath( __DIR__ . '/../../..' ) ) );
}

/* =========================================================================
 * 1. Exception Classes for Request Termination Interception
 * ========================================================================= */

if ( ! class_exists( 'HtE2EExitException' ) ) {
	class HtE2EExitException extends RuntimeException {}
	class HtE2EJsonException extends HtE2EExitException {
		public $success;
		public $data;
		public $status;
		public function __construct( $success, $data = null, $status = 200 ) {
			$this->success = (bool) $success;
			$this->data    = $data;
			$this->status  = (int) $status;
			parent::__construct( 'wp_send_json_' . ( $this->success ? 'success' : 'error' ) . ' (' . $this->status . ')' );
		}
	}
	class HtE2EDieException extends HtE2EExitException {
		public $status;
		public function __construct( $message = '', $status = 500 ) {
			$this->status = (int) $status;
			parent::__construct( is_scalar( $message ) ? (string) $message : 'wp_die', $this->status );
		}
	}
	class HtE2ERedirectException extends HtE2EExitException {
		public $location;
		public $status;
		public function __construct( $location, $status = 302 ) {
			$this->location = (string) $location;
			$this->status   = (int) $status;
			parent::__construct( 'Redirect to ' . $this->location . ' (' . $this->status . ')' );
		}
	}

	class_alias( 'HtE2EExitException', 'HtTestExitException' );
	class_alias( 'HtE2EJsonException', 'HtTestJsonResponseException' );
	class_alias( 'HtE2EJsonException', 'HtTestJsonException' );
	class_alias( 'HtE2EDieException', 'HtTestDieException' );
	class_alias( 'HtE2ERedirectException', 'HtTestRedirectException' );
}

/* =========================================================================
 * 2. WordPress Core Data Classes
 * ========================================================================= */

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors = array();
		public $error_data = array();

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( empty( $code ) ) {
				return;
			}
			$this->add( $code, $message, $data );
		}

		public function add( $code, $message, $data = '' ) {
			$this->errors[ $code ][] = $message;
			if ( '' !== $data ) {
				$this->error_data[ $code ] = $data;
			}
		}

		public function get_error_codes() {
			return array_keys( $this->errors );
		}

		public function get_error_code() {
			$codes = $this->get_error_codes();
			return empty( $codes ) ? '' : $codes[0];
		}

		public function get_error_messages( $code = '' ) {
			if ( empty( $code ) ) {
				$all = array();
				foreach ( $this->errors as $msgs ) {
					$all = array_merge( $all, $msgs );
				}
				return $all;
			}
			return isset( $this->errors[ $code ] ) ? $this->errors[ $code ] : array();
		}

		public function get_error_message( $code = '' ) {
			if ( empty( $code ) ) {
				$code = $this->get_error_code();
			}
			$msgs = $this->get_error_messages( $code );
			return empty( $msgs ) ? '' : $msgs[0];
		}

		public function get_error_data( $code = '' ) {
			if ( empty( $code ) ) {
				$code = $this->get_error_code();
			}
			return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
		}

		public function has_errors() {
			return ! empty( $this->errors );
		}
	}
}

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID = 0;
		public $post_author = 1;
		public $post_date = '2026-01-01 00:00:00';
		public $post_date_gmt = '2026-01-01 00:00:00';
		public $post_content = '';
		public $post_title = '';
		public $post_excerpt = '';
		public $post_status = 'publish';
		public $comment_status = 'open';
		public $ping_status = 'open';
		public $post_password = '';
		public $post_name = '';
		public $to_ping = '';
		public $pinged = '';
		public $post_modified = '2026-01-01 00:00:00';
		public $post_modified_gmt = '2026-01-01 00:00:00';
		public $post_content_filtered = '';
		public $post_parent = 0;
		public $guid = '';
		public $menu_order = 0;
		public $post_type = 'post';
		public $post_mime_type = '';
		public $comment_count = 0;
		public $filter = 'raw';

		public function __construct( $post = null ) {
			if ( is_object( $post ) || is_array( $post ) ) {
				foreach ( (array) $post as $k => $v ) {
					$this->$k = $v;
				}
			}
		}

		public function to_array() {
			return get_object_vars( $this );
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID = 0;
		public $user_login = '';
		public $user_pass = '';
		public $user_nicename = '';
		public $user_email = '';
		public $user_url = '';
		public $user_registered = '2026-01-01 00:00:00';
		public $display_name = '';
		public $first_name = '';
		public $last_name = '';
		public $roles = array();
		public $caps = array();
		public $allcaps = array();
		public $data;

		public function __construct( $id = 0, $name = '', $site_id = '' ) {
			$this->data = new stdClass();
			if ( is_array( $id ) || is_object( $id ) ) {
				foreach ( (array) $id as $k => $v ) {
					$this->$k = $v;
				}
			} elseif ( $id ) {
				$this->ID = (int) $id;
			}
			if ( '' !== $name && '' === $this->user_login ) {
				$this->user_login = (string) $name;
			}
			$this->sync_data();
		}

		public function sync_data() {
			if ( ! is_object( $this->data ) ) {
				$this->data = new stdClass();
			}
			$this->data->ID           = $this->ID;
			$this->data->user_login   = $this->user_login;
			$this->data->user_pass    = $this->user_pass;
			$this->data->user_email   = $this->user_email;
			$this->data->display_name = $this->display_name;
		}

		public function exists() {
			return $this->ID > 0;
		}

		public function has_cap( $cap ) {
			return ! empty( $this->allcaps[ $cap ] );
		}

		public function set_role( $role ) {
			$this->roles   = '' !== $role ? array( $role ) : array();
			$this->allcaps = ht_e2e_role_caps( $role );
		}

		public function add_role( $role ) {
			if ( ! in_array( $role, $this->roles, true ) ) {
				$this->roles[] = $role;
			}
			$this->allcaps = array_merge( $this->allcaps, ht_e2e_role_caps( $role ) );
		}
	}
}

if ( ! class_exists( 'WP_Scripts' ) ) {
	class WP_Scripts {
		public $registered = array();
		public $queue = array();
		public $done = array();
		public $extra = array();

		public function add( $handle, $src, $deps = array(), $ver = false, $args = null ) {
			$obj = new stdClass();
			$obj->handle = $handle;
			$obj->src    = $src;
			$obj->deps   = is_array( $deps ) ? $deps : array();
			$obj->ver    = $ver;
			$obj->args   = $args;
			$obj->extra  = array();
			$this->registered[ $handle ] = $obj;
			return true;
		}

		public function enqueue( $handles ) {
			foreach ( (array) $handles as $h ) {
				if ( ! in_array( $h, $this->queue, true ) ) {
					$this->queue[] = $h;
				}
			}
		}

		public function add_data( $handle, $key, $value ) {
			if ( ! isset( $this->registered[ $handle ] ) ) {
				return false;
			}
			$this->registered[ $handle ]->extra[ $key ] = $value;
			return true;
		}

		public function get_data( $handle, $key ) {
			if ( ! isset( $this->registered[ $handle ] ) ) {
				return false;
			}
			return isset( $this->registered[ $handle ]->extra[ $key ] )
				? $this->registered[ $handle ]->extra[ $key ]
				: false;
		}

		public function add_inline_script( $handle, $data, $position = 'after' ) {
			if ( ! isset( $this->registered[ $handle ] ) ) {
				return false;
			}
			if ( ! isset( $this->registered[ $handle ]->extra[ $position ] ) ) {
				$this->registered[ $handle ]->extra[ $position ] = array();
			}
			$this->registered[ $handle ]->extra[ $position ][] = $data;
			return true;
		}
	}
}

if ( ! class_exists( 'WP_Screen' ) ) {
	class WP_Screen {
		public $id = 'toplevel_page_horsetools-options';
		public $base = 'toplevel_page_horsetools-options';
		public $post_type = '';
		public $taxonomy = '';
		public $is_block_editor = false;

		public function __construct( $id = 'toplevel_page_horsetools-options', $post_type = '', $block_editor = false ) {
			$this->id              = $id;
			$this->base            = $id;
			$this->post_type       = $post_type;
			$this->is_block_editor = (bool) $block_editor;
		}

		public function is_block_editor( $set = null ) {
			if ( null !== $set ) {
				$this->is_block_editor = (bool) $set;
			}
			return (bool) $this->is_block_editor;
		}
	}
}

if ( ! class_exists( 'WP_Admin_Bar' ) ) {
	class WP_Admin_Bar {
		private $nodes = array();

		public function add_node( $args ) {
			$args = (array) $args;
			if ( empty( $args['id'] ) ) {
				return;
			}
			$this->nodes[ $args['id'] ] = (object) $args;
		}

		public function add_menu( $args ) {
			$this->add_node( $args );
		}

		public function remove_node( $id ) {
			unset( $this->nodes[ $id ] );
		}

		public function remove_menu( $id ) {
			$this->remove_node( $id );
		}

		public function get_node( $id ) {
			return isset( $this->nodes[ $id ] ) ? $this->nodes[ $id ] : null;
		}

		public function get_nodes() {
			return $this->nodes;
		}
	}
}

if ( ! class_exists( 'WP_Theme' ) ) {
	class WP_Theme {
		public $Name = 'Horse Tools Test Theme';
		public $Version = '1.0.0';
		public $headers = array(
			'Name'       => 'Horse Tools Test Theme',
			'Version'    => '1.0.0',
			'TextDomain' => 'test-theme',
		);

		public function get( $header ) {
			return isset( $this->headers[ $header ] ) ? $this->headers[ $header ] : '';
		}

		public function get_stylesheet() {
			return 'test-theme';
		}

		public function get_template() {
			return 'test-theme';
		}
	}
}

if ( ! class_exists( 'WP_Rewrite' ) ) {
	class WP_Rewrite {
		public $permalink_structure = '/%postname%/';
		public $use_trailing_slashes = true;
		public $extra_rules_top = array();

		public function using_permalinks() {
			return ! empty( $this->permalink_structure );
		}

		public function set_permalink_structure( $structure ) {
			$this->permalink_structure  = $structure;
			$this->use_trailing_slashes = ( '' !== $structure && '/' === substr( $structure, -1 ) );
		}

		public function add_rule( $regex, $query, $after = 'bottom' ) {
			$this->extra_rules_top[ $regex ] = $query;
		}

		public function flush_rules( $hard = true ) {
			$GLOBALS['ht_e2e_state']['rewrite_flushed']++;
		}
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		public $query = array();
		public $query_vars = array();
		public $posts = array();
		public $post_count = 0;
		public $current_post = -1;
		public $found_posts = 0;
		public $max_num_pages = 0;
		public $post = null;
		public $is_main = false;

		public function __construct( $query = '' ) {
			if ( ! empty( $query ) ) {
				$this->query( $query );
			}
		}

		public function get( $key, $default = '' ) {
			return array_key_exists( $key, $this->query_vars ) ? $this->query_vars[ $key ] : $default;
		}

		public function set( $key, $value ) {
			$this->query_vars[ $key ] = $value;
		}

		public function is_main_query() {
			return (bool) $this->is_main;
		}

		public function query( $query ) {
			$args = wp_parse_args(
				$query,
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 10,
					'paged'          => 1,
					'fields'         => 'all',
					'orderby'        => 'date',
					'order'          => 'DESC',
					's'              => '',
					'author'         => '',
					'post__in'       => array(),
					'post__not_in'   => array(),
					'meta_query'     => array(),
					'tax_query'      => array(),
					'date_query'     => array(),
					'nopaging'       => false,
				)
			);
			$this->query      = $args;
			$this->query_vars = $args;

			$all_posts = isset( $GLOBALS['ht_e2e_state']['posts'] ) ? $GLOBALS['ht_e2e_state']['posts'] : array();
			$matched   = array();

			$types = ( 'any' === $args['post_type'] ) ? null : (array) $args['post_type'];
			$statuses = ( 'any' === $args['post_status'] ) ? null : (array) $args['post_status'];

			foreach ( $all_posts as $p ) {
				if ( null !== $types && ! in_array( $p->post_type, $types, true ) ) {
					continue;
				}
				if ( null !== $statuses && ! in_array( $p->post_status, $statuses, true ) ) {
					continue;
				}
				if ( ! empty( $args['post__in'] ) && ! in_array( (int) $p->ID, array_map( 'intval', (array) $args['post__in'] ), true ) ) {
					continue;
				}
				if ( ! empty( $args['post__not_in'] ) && in_array( (int) $p->ID, array_map( 'intval', (array) $args['post__not_in'] ), true ) ) {
					continue;
				}
				if ( '' !== $args['author'] && (int) $p->post_author !== (int) $args['author'] ) {
					continue;
				}
				if ( '' !== $args['s'] ) {
					$hay = strtolower( $p->post_title . ' ' . $p->post_excerpt . ' ' . $p->post_content );
					if ( false === strpos( $hay, strtolower( (string) $args['s'] ) ) ) {
						continue;
					}
				}
				if ( ! empty( $args['date_query'] ) && is_array( $args['date_query'] ) ) {
					$dq_ok = true;
					foreach ( $args['date_query'] as $dq ) {
						if ( is_array( $dq ) && ! empty( $dq['before'] ) ) {
							$col = ! empty( $dq['column'] ) ? $dq['column'] : 'post_date';
							$val = isset( $p->$col ) ? strtotime( $p->$col ) : 0;
							$cmp = strtotime( $dq['before'] );
							if ( false !== $cmp && $val >= $cmp ) {
								$dq_ok = false;
							}
						}
						if ( is_array( $dq ) && ! empty( $dq['after'] ) ) {
							$col = ! empty( $dq['column'] ) ? $dq['column'] : 'post_date';
							$val = isset( $p->$col ) ? strtotime( $p->$col ) : 0;
							$cmp = strtotime( $dq['after'] );
							if ( false !== $cmp && $val <= $cmp ) {
								$dq_ok = false;
							}
						}
					}
					if ( ! $dq_ok ) {
						continue;
					}
				}
				if ( ! empty( $args['meta_key'] ) ) {
					$top_meta = array(
						array(
							'key'     => $args['meta_key'],
							'value'   => isset( $args['meta_value'] ) ? $args['meta_value'] : '',
							'compare' => isset( $args['meta_compare'] ) ? $args['meta_compare'] : ( isset( $args['meta_value'] ) ? '=' : 'EXISTS' ),
						),
					);
					if ( ! ht_e2e_match_meta_query( $p->ID, $top_meta ) ) {
						continue;
					}
				}
				if ( ! empty( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
					if ( ! ht_e2e_match_meta_query( $p->ID, $args['meta_query'] ) ) {
						continue;
					}
				}
				if ( ! empty( $args['tax_query'] ) && is_array( $args['tax_query'] ) ) {
					if ( ! ht_e2e_match_tax_query( $p->ID, $args['tax_query'] ) ) {
						continue;
					}
				}
				$matched[] = $p;
			}

			$orderby = is_string( $args['orderby'] ) ? $args['orderby'] : 'date';
			$order   = ( 'ASC' === strtoupper( (string) $args['order'] ) ) ? 1 : -1;
			usort(
				$matched,
				function ( $a, $b ) use ( $orderby, $order ) {
					if ( 'modified' === $orderby ) {
						$va = $a->post_modified;
						$vb = $b->post_modified;
					} elseif ( 'title' === $orderby ) {
						$va = $a->post_title;
						$vb = $b->post_title;
					} elseif ( 'ID' === $orderby ) {
						$va = (int) $a->ID;
						$vb = (int) $b->ID;
					} else {
						$va = $a->post_date;
						$vb = $b->post_date;
					}
					if ( $va == $vb ) {
						return ( (int) $a->ID - (int) $b->ID ) * $order;
					}
					return ( $va < $vb ? -1 : 1 ) * $order;
				}
			);

			$this->found_posts = count( $matched );
			$ppp               = (int) $args['posts_per_page'];
			if ( $args['nopaging'] || $ppp <= 0 ) {
				$sliced              = $matched;
				$this->max_num_pages = $this->found_posts > 0 ? 1 : 0;
			} else {
				$paged               = max( 1, (int) $args['paged'] );
				$offset              = ( $paged - 1 ) * $ppp;
				$sliced              = array_slice( $matched, $offset, $ppp );
				$this->max_num_pages = (int) ceil( $this->found_posts / $ppp );
			}

			if ( 'ids' === $args['fields'] ) {
				$ids = array();
				foreach ( $sliced as $sp ) {
					$ids[] = (int) $sp->ID;
				}
				$this->posts = $ids;
			} else {
				$this->posts = $sliced;
			}

			$this->post_count   = count( $this->posts );
			$this->current_post = -1;
			return $this->posts;
		}

		public function have_posts() {
			return ( $this->current_post + 1 ) < $this->post_count;
		}

		public function the_post() {
			$this->current_post++;
			$item       = isset( $this->posts[ $this->current_post ] ) ? $this->posts[ $this->current_post ] : null;
			$this->post = is_object( $item ) ? $item : ( is_numeric( $item ) ? get_post( (int) $item ) : null );
			$GLOBALS['post'] = $this->post;
			if ( $this->post ) {
				$GLOBALS['ht_e2e_state']['context']['current_post_id'] = (int) $this->post->ID;
			}
		}
	}
}

/* =========================================================================
 * 3. In-Memory $wpdb Shim
 * ========================================================================= */

if ( ! class_exists( 'Ht_E2E_WPDB' ) ) {
	class Ht_E2E_WPDB {
		public $prefix = 'wp_';
		public $base_prefix = 'wp_';
		public $options = 'wp_options';
		public $posts = 'wp_posts';
		public $postmeta = 'wp_postmeta';
		public $comments = 'wp_comments';
		public $commentmeta = 'wp_commentmeta';
		public $users = 'wp_users';
		public $usermeta = 'wp_usermeta';
		public $terms = 'wp_terms';
		public $term_taxonomy = 'wp_term_taxonomy';
		public $term_relationships = 'wp_term_relationships';
		public $last_error = '';
		public $last_query = '';
		public $insert_id = 0;
		public $num_rows = 0;
		public $rows_affected = 0;

		public function get_charset_collate() {
			return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
		}

		public function esc_like( $text ) {
			return addcslashes( (string) $text, '_%\\' );
		}

		public function prepare( $query, ...$args ) {
			if ( empty( $args ) ) {
				return $query;
			}
			if ( 1 === count( $args ) && is_array( $args[0] ) ) {
				$args = array_values( $args[0] );
			}
			$idx    = 0;
			$result = preg_replace_callback(
				'/(%%|%s|%d|%f)/',
				function ( $m ) use ( &$idx, $args ) {
					if ( '%%' === $m[1] ) {
						return '%';
					}
					$val = isset( $args[ $idx ] ) ? $args[ $idx ] : '';
					$idx++;
					if ( '%d' === $m[1] ) {
						return (string) intval( $val );
					}
					if ( '%f' === $m[1] ) {
						return (string) floatval( $val );
					}
					$escaped = str_replace(
						array( '\\', "\0", "\n", "\r", "'", '"', "\x1a" ),
						array( '\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z' ),
						(string) $val
					);
					return "'" . $escaped . "'";
				},
				$query
			);
			return $result;
		}

		private function unquote( $val ) {
			$val = trim( $val );
			if ( strlen( $val ) >= 2 && "'" === $val[0] && "'" === substr( $val, -1 ) ) {
				$inner = substr( $val, 1, -1 );
				return str_replace(
					array( "\\'", '\\"', '\\n', '\\r', '\\0', '\\\\' ),
					array( "'", '"', "\n", "\r", "\0", '\\' ),
					$inner
				);
			}
			return $val;
		}

		private function like_to_regex( $pattern ) {
			$p   = $this->unquote( $pattern );
			$out = '';
			$len = strlen( $p );
			for ( $i = 0; $i < $len; $i++ ) {
				$ch = $p[ $i ];
				if ( '\\' === $ch && $i + 1 < $len ) {
					$out .= preg_quote( $p[ $i + 1 ], '/' );
					$i++;
				} elseif ( '%' === $ch ) {
					$out .= '.*';
				} elseif ( '_' === $ch ) {
					$out .= '.';
				} else {
					$out .= preg_quote( $ch, '/' );
				}
			}
			return '/^' . $out . '$/is';
		}

		private function parse_in_list( $list_str ) {
			$items = array();
			if ( preg_match_all( "/'([^'\\\\]*(?:\\\\.[^'\\\\]*)*)'|(-?\d+(?:\.\d+)?)/", $list_str, $m ) ) {
				foreach ( $m[0] as $tok ) {
					$items[] = $this->unquote( $tok );
				}
			}
			return $items;
		}

		private function table_key( $table ) {
			$t = trim( $table, "` \t\n\r" );
			if ( 0 === strpos( $t, $this->prefix ) ) {
				return substr( $t, strlen( $this->prefix ) );
			}
			return $t;
		}

		private function get_table_rows( $table_name ) {
			$key   = $this->table_key( $table_name );
			$state = &$GLOBALS['ht_e2e_state'];

			if ( 'posts' === $key ) {
				$rows = array();
				foreach ( $state['posts'] as $p ) {
					$rows[] = $p->to_array();
				}
				return $rows;
			}
			if ( 'postmeta' === $key ) {
				$rows = array();
				$mid  = 1;
				foreach ( $state['post_meta'] as $pid => $metas ) {
					foreach ( $metas as $mk => $mv ) {
						$rows[] = array(
							'meta_id'    => $mid++,
							'post_id'    => (int) $pid,
							'meta_key'   => $mk,
							'meta_value' => maybe_serialize( $mv ),
						);
					}
				}
				return $rows;
			}
			if ( 'options' === $key ) {
				$rows = array();
				$oid  = 1;
				foreach ( $state['options'] as $oname => $oval ) {
					$rows[] = array(
						'option_id'    => $oid++,
						'option_name'  => $oname,
						'option_value' => maybe_serialize( $oval ),
						'autoload'     => 'yes',
					);
				}
				foreach ( $state['transients'] as $tkey => $tdata ) {
					$rows[] = array(
						'option_id'    => $oid++,
						'option_name'  => '_transient_' . $tkey,
						'option_value' => maybe_serialize( $tdata['value'] ),
						'autoload'     => 'no',
					);
				}
				return $rows;
			}
			if ( 'users' === $key ) {
				$rows = array();
				foreach ( $state['users'] as $u ) {
					$rows[] = array(
						'ID'            => (int) $u->ID,
						'user_login'    => $u->user_login,
						'user_nicename' => $u->user_nicename,
						'user_email'    => $u->user_email,
						'display_name'  => $u->display_name,
					);
				}
				return $rows;
			}
			if ( 'usermeta' === $key ) {
				$rows = array();
				$mid  = 1;
				foreach ( $state['user_meta'] as $uid => $metas ) {
					foreach ( $metas as $mk => $mv ) {
						$rows[] = array(
							'umeta_id'   => $mid++,
							'user_id'    => (int) $uid,
							'meta_key'   => $mk,
							'meta_value' => maybe_serialize( $mv ),
						);
					}
				}
				return $rows;
			}
			if ( 'terms' === $key ) {
				$rows = array();
				foreach ( $state['terms'] as $t ) {
					$rows[] = (array) $t;
				}
				return $rows;
			}
			if ( 'term_taxonomy' === $key ) {
				$rows = array();
				foreach ( $state['term_taxonomy'] as $tt ) {
					$rows[] = (array) $tt;
				}
				return $rows;
			}
			if ( 'term_relationships' === $key ) {
				$rows = array();
				foreach ( $state['object_terms'] as $oid => $taxes ) {
					foreach ( $taxes as $tax => $term_ids ) {
						foreach ( (array) $term_ids as $tid ) {
							$rows[] = array(
								'object_id'        => (int) $oid,
								'term_taxonomy_id' => (int) $tid,
							);
						}
					}
				}
				return $rows;
			}
			if ( 'comments' === $key ) {
				$rows = array();
				foreach ( $state['comments'] as $c ) {
					$rows[] = (array) $c;
				}
				return $rows;
			}
			if ( isset( $state['wpdb_tables'][ $key ]['rows'] ) ) {
				return array_values( $state['wpdb_tables'][ $key ]['rows'] );
			}
			return array();
		}

		private function eval_where_clause( $row, $where_sql ) {
			$where_sql = trim( $where_sql );
			if ( '' === $where_sql ) {
				return true;
			}
			// Split top-level AND clauses (not inside parentheses).
			$parts = $this->split_top_level( $where_sql, 'AND' );
			if ( count( $parts ) > 1 ) {
				foreach ( $parts as $p ) {
					if ( ! $this->eval_where_clause( $row, $p ) ) {
						return false;
					}
				}
				return true;
			}
			$or_parts = $this->split_top_level( $where_sql, 'OR' );
			if ( count( $or_parts ) > 1 ) {
				foreach ( $or_parts as $p ) {
					if ( $this->eval_where_clause( $row, $p ) ) {
						return true;
					}
				}
				return false;
			}
			if ( '(' === $where_sql[0] && ')' === substr( $where_sql, -1 ) ) {
				return $this->eval_where_clause( $row, substr( $where_sql, 1, -1 ) );
			}

			// DATE_SUB( NOW(), INTERVAL N DAY ) comparison.
			if ( preg_match( '/^([a-zA-Z0-9_]+)\s*(<|>|<=|>=)\s*DATE_SUB\s*\(\s*NOW\(\)\s*,\s*INTERVAL\s+(\d+)\s+DAY\s*\)$/i', $where_sql, $m ) ) {
				$col = $m[1];
				$op  = $m[2];
				$days = (int) $m[3];
				$now = isset( $GLOBALS['ht_e2e_state']['context']['now'] ) ? (int) $GLOBALS['ht_e2e_state']['context']['now'] : time();
				$cutoff = $now - ( $days * DAY_IN_SECONDS );
				$val_ts = isset( $row[ $col ] ) ? strtotime( (string) $row[ $col ] ) : 0;
				if ( '<' === $op ) { return $val_ts < $cutoff; }
				if ( '<=' === $op ) { return $val_ts <= $cutoff; }
				if ( '>' === $op ) { return $val_ts > $cutoff; }
				if ( '>=' === $op ) { return $val_ts >= $cutoff; }
			}

			if ( preg_match( '/^([a-zA-Z0-9_]+)\s+NOT\s+IN\s*\((.+)\)$/is', $where_sql, $m ) ) {
				$col  = $m[1];
				$list = $this->parse_in_list( $m[2] );
				$val  = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				return ! in_array( $val, $list, true );
			}
			if ( preg_match( '/^([a-zA-Z0-9_]+)\s+IN\s*\((.+)\)$/is', $where_sql, $m ) ) {
				$col  = $m[1];
				$list = $this->parse_in_list( $m[2] );
				$val  = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				return in_array( $val, $list, true );
			}
			if ( preg_match( '/^([a-zA-Z0-9_]+)\s+NOT\s+LIKE\s+(.+)$/is', $where_sql, $m ) ) {
				$col   = $m[1];
				$regex = $this->like_to_regex( $m[2] );
				$val   = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				return 1 !== preg_match( $regex, $val );
			}
			if ( preg_match( '/^([a-zA-Z0-9_]+)\s+LIKE\s+(.+)$/is', $where_sql, $m ) ) {
				$col   = $m[1];
				$regex = $this->like_to_regex( $m[2] );
				$val   = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				return 1 === preg_match( $regex, $val );
			}
			if ( preg_match( '/^([a-zA-Z0-9_]+)\s*(=|!=|<>|<|>|<=|>=)\s*(.+)$/is', $where_sql, $m ) ) {
				$col = $m[1];
				$op  = $m[2];
				$rhs = $this->unquote( $m[3] );
				$lhs = isset( $row[ $col ] ) ? (string) $row[ $col ] : '';
				if ( '=' === $op ) { return $lhs == $rhs; }
				if ( '!=' === $op || '<>' === $op ) { return $lhs != $rhs; }
				if ( '<' === $op ) { return $lhs < $rhs; }
				if ( '<=' === $op ) { return $lhs <= $rhs; }
				if ( '>' === $op ) { return $lhs > $rhs; }
				if ( '>=' === $op ) { return $lhs >= $rhs; }
			}
			return true;
		}

		private function split_top_level( $sql, $keyword ) {
			$len   = strlen( $sql );
			$depth = 0;
			$in_sq = false;
			$in_dq = false;
			$parts = array();
			$last  = 0;
			$kw    = strtoupper( $keyword );
			$klen  = strlen( $kw );

			for ( $i = 0; $i < $len; $i++ ) {
				$ch = $sql[ $i ];
				if ( "'" === $ch && ! $in_dq && ( 0 === $i || '\\' !== $sql[ $i - 1 ] ) ) {
					$in_sq = ! $in_sq;
					continue;
				}
				if ( '"' === $ch && ! $in_sq && ( 0 === $i || '\\' !== $sql[ $i - 1 ] ) ) {
					$in_dq = ! $in_dq;
					continue;
				}
				if ( $in_sq || $in_dq ) {
					continue;
				}
				if ( '(' === $ch ) {
					$depth++;
					continue;
				}
				if ( ')' === $ch ) {
					$depth = max( 0, $depth - 1 );
					continue;
				}
				if ( 0 === $depth ) {
					if ( ',' === $kw && ',' === $ch ) {
						$parts[] = trim( substr( $sql, $last, $i - $last ) );
						$last    = $i + 1;
						continue;
					}
					if ( ',' !== $kw && $i > 0 && $i + $klen < $len ) {
						$prev_ws = ctype_space( $sql[ $i - 1 ] ) || ')' === $sql[ $i - 1 ];
						$next_ws = ctype_space( $sql[ $i + $klen ] ) || '(' === $sql[ $i + $klen ];
						if ( $prev_ws && $next_ws && strtoupper( substr( $sql, $i, $klen ) ) === $kw ) {
							$parts[] = trim( substr( $sql, $last, $i - $last ) );
							$last    = $i + $klen;
							$i      += $klen - 1;
						}
					}
				}
			}
			$parts[] = trim( substr( $sql, $last ) );
			return $parts;
		}

		private function format_row( $row, $output ) {
			if ( ARRAY_A === $output ) {
				return $row;
			}
			if ( ARRAY_N === $output ) {
				return array_values( $row );
			}
			return (object) $row;
		}

		public function insert( $table, $data, $format = null ) {
			$this->last_error = '';
			$key              = $this->table_key( $table );
			$state            = &$GLOBALS['ht_e2e_state'];

			if ( 'posts' === $key ) {
				$id = wp_insert_post( $data );
				$this->insert_id     = $id;
				$this->rows_affected = $id ? 1 : 0;
				return $this->rows_affected;
			}
			if ( 'postmeta' === $key ) {
				$pid = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
				$mk  = isset( $data['meta_key'] ) ? $data['meta_key'] : '';
				$mv  = isset( $data['meta_value'] ) ? maybe_unserialize( $data['meta_value'] ) : '';
				update_post_meta( $pid, $mk, $mv );
				$this->insert_id     = 1;
				$this->rows_affected = 1;
				return 1;
			}
			if ( ! isset( $state['wpdb_tables'][ $key ] ) ) {
				$state['wpdb_tables'][ $key ] = array(
					'created' => true,
					'rows'    => array(),
					'next_id' => 1,
				);
			}
			$tbl = &$state['wpdb_tables'][ $key ];
			if ( ! isset( $data['id'] ) ) {
				$data['id'] = $tbl['next_id']++;
			} else {
				$tbl['next_id'] = max( $tbl['next_id'], (int) $data['id'] + 1 );
			}
			$tbl['rows'][]       = $data;
			$this->insert_id     = (int) $data['id'];
			$this->rows_affected = 1;
			return 1;
		}

		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			$this->last_error = '';
			$key              = $this->table_key( $table );
			$state            = &$GLOBALS['ht_e2e_state'];
			$updated          = 0;

			if ( 'posts' === $key ) {
				foreach ( $state['posts'] as $pid => $p ) {
					$arr   = $p->to_array();
					$match = true;
					foreach ( $where as $wk => $wv ) {
						if ( ! isset( $arr[ $wk ] ) || $arr[ $wk ] != $wv ) {
							$match = false;
							break;
						}
					}
					if ( $match ) {
						foreach ( $data as $dk => $dv ) {
							$p->$dk = $dv;
						}
						$updated++;
					}
				}
				$this->rows_affected = $updated;
				return $updated;
			}

			if ( isset( $state['wpdb_tables'][ $key ]['rows'] ) ) {
				foreach ( $state['wpdb_tables'][ $key ]['rows'] as &$row ) {
					$match = true;
					foreach ( $where as $wk => $wv ) {
						if ( ! isset( $row[ $wk ] ) || $row[ $wk ] != $wv ) {
							$match = false;
							break;
						}
					}
					if ( $match ) {
						foreach ( $data as $dk => $dv ) {
							$row[ $dk ] = $dv;
						}
						$updated++;
					}
				}
				unset( $row );
			}
			$this->rows_affected = $updated;
			return $updated;
		}

		public function delete( $table, $where, $where_format = null ) {
			$this->last_error = '';
			$key              = $this->table_key( $table );
			$state            = &$GLOBALS['ht_e2e_state'];
			$deleted          = 0;

			if ( 'posts' === $key ) {
				foreach ( $state['posts'] as $pid => $p ) {
					$arr   = $p->to_array();
					$match = true;
					foreach ( $where as $wk => $wv ) {
						if ( ! isset( $arr[ $wk ] ) || $arr[ $wk ] != $wv ) {
							$match = false;
							break;
						}
					}
					if ( $match ) {
						unset( $state['posts'][ $pid ], $state['post_meta'][ $pid ] );
						$deleted++;
					}
				}
				$this->rows_affected = $deleted;
				return $deleted;
			}

			if ( isset( $state['wpdb_tables'][ $key ]['rows'] ) ) {
				$kept = array();
				foreach ( $state['wpdb_tables'][ $key ]['rows'] as $row ) {
					$match = true;
					foreach ( $where as $wk => $wv ) {
						if ( ! isset( $row[ $wk ] ) || $row[ $wk ] != $wv ) {
							$match = false;
							break;
						}
					}
					if ( $match ) {
						$deleted++;
					} else {
						$kept[] = $row;
					}
				}
				$state['wpdb_tables'][ $key ]['rows'] = $kept;
			}
			$this->rows_affected = $deleted;
			return $deleted;
		}

		public function query( $sql ) {
			$this->last_query = $sql;
			$this->last_error = '';
			$trimmed          = trim( $sql );
			$state            = &$GLOBALS['ht_e2e_state'];

			// DROP TABLE IF EXISTS ...
			if ( preg_match( '/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $trimmed, $m ) ) {
				$key = $this->table_key( $m[1] );
				unset( $state['wpdb_tables'][ $key ] );
				$this->rows_affected = 0;
				return true;
			}

			// CREATE TABLE ...
			if ( preg_match( '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $trimmed, $m ) ) {
				$key = $this->table_key( $m[1] );
				if ( ! isset( $state['wpdb_tables'][ $key ] ) ) {
					$state['wpdb_tables'][ $key ] = array( 'created' => true, 'rows' => array(), 'next_id' => 1 );
				} else {
					$state['wpdb_tables'][ $key ]['created'] = true;
				}
				return true;
			}

			// UPDATE <table> SET ... WHERE ...
			if ( preg_match( '/^UPDATE\s+`?([a-zA-Z0-9_]+)`?\s+SET\s+(.+?)(?:\s+WHERE\s+(.+))?$/is', $trimmed, $m ) ) {
				$key       = $this->table_key( $m[1] );
				$set_sql   = $m[2];
				$where_sql = isset( $m[3] ) ? $m[3] : '';
				$affected  = 0;

				if ( isset( $state['wpdb_tables'][ $key ]['rows'] ) ) {
					$assigns = $this->split_top_level( $set_sql, ',' );
					foreach ( $state['wpdb_tables'][ $key ]['rows'] as &$row ) {
						if ( '' !== $where_sql && ! $this->eval_where_clause( $row, $where_sql ) ) {
							continue;
						}
						foreach ( $assigns as $assign ) {
							if ( preg_match( '/^([a-zA-Z0-9_]+)\s*=\s*([a-zA-Z0-9_]+)\s*\+\s*(\d+)$/', trim( $assign ), $am ) ) {
								$col        = $am[1];
								$base       = isset( $row[ $am[2] ] ) ? (int) $row[ $am[2] ] : 0;
								$row[ $col ] = $base + (int) $am[3];
							} elseif ( preg_match( '/^([a-zA-Z0-9_]+)\s*=\s*(.+)$/s', trim( $assign ), $am ) ) {
								$row[ $am[1] ] = $this->unquote( $am[2] );
							}
						}
						$affected++;
					}
					unset( $row );
				}
				$this->rows_affected = $affected;
				return $affected;
			}

			// DELETE FROM <table> [WHERE ...]
			if ( preg_match( '/^DELETE\s+FROM\s+`?([a-zA-Z0-9_]+)`?(?:\s+WHERE\s+(.+))?$/is', $trimmed, $m ) ) {
				$key       = $this->table_key( $m[1] );
				$where_sql = isset( $m[2] ) ? $m[2] : '';
				$deleted   = 0;

				if ( 'postmeta' === $key ) {
					foreach ( $state['post_meta'] as $pid => &$metas ) {
						foreach ( $metas as $mk => $mv ) {
							$row = array( 'post_id' => $pid, 'meta_key' => $mk, 'meta_value' => maybe_serialize( $mv ) );
							if ( '' === $where_sql || $this->eval_where_clause( $row, $where_sql ) ) {
								unset( $metas[ $mk ] );
								$deleted++;
							}
						}
					}
					unset( $metas );
				} elseif ( 'posts' === $key ) {
					foreach ( $state['posts'] as $pid => $p ) {
						if ( '' === $where_sql || $this->eval_where_clause( $p->to_array(), $where_sql ) ) {
							unset( $state['posts'][ $pid ], $state['post_meta'][ $pid ] );
							$deleted++;
						}
					}
				} elseif ( 'options' === $key ) {
					foreach ( $state['options'] as $oname => $oval ) {
						$row = array( 'option_name' => $oname, 'option_value' => maybe_serialize( $oval ) );
						if ( '' === $where_sql || $this->eval_where_clause( $row, $where_sql ) ) {
							unset( $state['options'][ $oname ] );
							$deleted++;
						}
					}
					foreach ( $state['transients'] as $tkey => $tdata ) {
						$row = array( 'option_name' => '_transient_' . $tkey, 'option_value' => maybe_serialize( $tdata['value'] ) );
						if ( '' === $where_sql || $this->eval_where_clause( $row, $where_sql ) ) {
							unset( $state['transients'][ $tkey ] );
							$deleted++;
						}
					}
				} elseif ( 'term_relationships' === $key ) {
					foreach ( $state['object_terms'] as $oid => &$taxes ) {
						foreach ( $taxes as $tax => &$tids ) {
							$kept = array();
							foreach ( (array) $tids as $tid ) {
								$row = array( 'object_id' => $oid, 'term_taxonomy_id' => $tid );
								if ( '' === $where_sql || $this->eval_where_clause( $row, $where_sql ) ) {
									$deleted++;
								} else {
									$kept[] = $tid;
								}
							}
							$tids = $kept;
						}
					}
					unset( $taxes, $tids );
				} elseif ( 'term_taxonomy' === $key ) {
					foreach ( $state['term_taxonomy'] as $k => $tt ) {
						if ( '' === $where_sql || $this->eval_where_clause( (array) $tt, $where_sql ) ) {
							unset( $state['term_taxonomy'][ $k ] );
							$deleted++;
						}
					}
				} elseif ( 'terms' === $key ) {
					foreach ( $state['terms'] as $k => $t ) {
						if ( '' === $where_sql || $this->eval_where_clause( (array) $t, $where_sql ) ) {
							unset( $state['terms'][ $k ] );
							$deleted++;
						}
					}
				} elseif ( isset( $state['wpdb_tables'][ $key ]['rows'] ) ) {
					$kept = array();
					foreach ( $state['wpdb_tables'][ $key ]['rows'] as $row ) {
						if ( '' === $where_sql || $this->eval_where_clause( $row, $where_sql ) ) {
							$deleted++;
						} else {
							$kept[] = $row;
						}
					}
					$state['wpdb_tables'][ $key ]['rows'] = $kept;
				}
				$this->rows_affected = $deleted;
				return $deleted;
			}

			return true;
		}

		public function get_results( $sql, $output = OBJECT ) {
			$this->last_query = $sql;
			$this->last_error = '';
			$trimmed          = trim( $sql );
			$state            = &$GLOBALS['ht_e2e_state'];

			// SHOW VARIABLES LIKE 'version'
			if ( preg_match( "/^SHOW\s+VARIABLES\s+LIKE\s+'version'/i", $trimmed ) ) {
				return array( $this->format_row( array( 'Variable_name' => 'version', 'Value' => '8.0.36-MariaDB' ), $output ) );
			}

			// SHOW TABLES [LIKE '...']
			if ( preg_match( '/^SHOW\s+TABLES(?:\s+LIKE\s+(.+))?$/i', $trimmed, $m ) ) {
				$tables = array(
					$this->options,
					$this->posts,
					$this->postmeta,
					$this->users,
					$this->usermeta,
					$this->terms,
					$this->term_taxonomy,
					$this->term_relationships,
					$this->comments,
				);
				foreach ( $state['wpdb_tables'] as $tkey => $tinfo ) {
					if ( ! empty( $tinfo['created'] ) ) {
						$tables[] = $this->prefix . $tkey;
					}
				}
				if ( isset( $m[1] ) ) {
					$regex  = $this->like_to_regex( $m[1] );
					$tables = array_values(
						array_filter(
							$tables,
							function ( $t ) use ( $regex ) {
								return 1 === preg_match( $regex, $t );
							}
						)
					);
				}
				$out = array();
				foreach ( $tables as $t ) {
					$out[] = $this->format_row( array( 'Tables_in_' . DB_NAME => $t ), $output );
				}
				$this->num_rows = count( $out );
				return $out;
			}

			// SHOW TABLE STATUS
			if ( preg_match( '/^SHOW\s+TABLE\s+STATUS/i', $trimmed ) ) {
				$tables = array( $this->options, $this->posts, $this->postmeta );
				foreach ( $state['wpdb_tables'] as $tkey => $tinfo ) {
					if ( ! empty( $tinfo['created'] ) ) {
						$tables[] = $this->prefix . $tkey;
					}
				}
				$out = array();
				foreach ( $tables as $t ) {
					$out[] = $this->format_row(
						array(
							'Name'         => $t,
							'Engine'       => 'InnoDB',
							'Rows'         => count( $this->get_table_rows( $t ) ),
							'Data_length'  => 16384,
							'Index_length' => 16384,
						),
						$output
					);
				}
				return $out;
			}

			// information_schema.tables size query
			if ( false !== stripos( $trimmed, 'information_schema.tables' ) ) {
				return array( $this->format_row( array( 'table_size_mb' => '0.05' ), $output ) );
			}

			// Generic SELECT ... FROM <table> [WHERE ...] [ORDER BY ...] [LIMIT ...] [OFFSET ...]
			if ( preg_match( '/^SELECT\s+(DISTINCT\s+)?(.+?)\s+FROM\s+`?([a-zA-Z0-9_]+)`?(?:\s+WHERE\s+(.+?))?(?:\s+ORDER\s+BY\s+(.+?))?(?:\s+LIMIT\s+(\d+)(?:\s*,\s*(\d+)|\s+OFFSET\s+(\d+))?)?$/is', $trimmed, $m ) ) {
				$distinct  = ! empty( $m[1] );
				$cols_expr = trim( $m[2] );
				$table     = $m[3];
				$where_sql = isset( $m[4] ) ? trim( $m[4] ) : '';
				$order_sql = isset( $m[5] ) ? trim( $m[5] ) : '';
				$limit     = isset( $m[6] ) && '' !== $m[6] ? (int) $m[6] : null;
				$offset    = 0;
				if ( isset( $m[7] ) && '' !== $m[7] ) {
					$offset = $limit;
					$limit  = (int) $m[7];
				} elseif ( isset( $m[8] ) && '' !== $m[8] ) {
					$offset = (int) $m[8];
				}

				$rows = $this->get_table_rows( $table );
				if ( '' !== $where_sql ) {
					$rows = array_values(
						array_filter(
							$rows,
							function ( $r ) use ( $where_sql ) {
								return $this->eval_where_clause( $r, $where_sql );
							}
						)
					);
				}

				// Aggregates: COUNT(*), SUM(LENGTH(col))
				if ( preg_match( '/^COUNT\(\s*\*\s*\)$/i', $cols_expr ) ) {
					return array( $this->format_row( array( 'cnt' => (string) count( $rows ) ), $output ) );
				}
				if ( preg_match( '/^SUM\(\s*LENGTH\(\s*([a-zA-Z0-9_]+)\s*\)\s*\)$/i', $cols_expr, $sm ) ) {
					$sum = 0;
					foreach ( $rows as $r ) {
						$sum += isset( $r[ $sm[1] ] ) ? strlen( (string) $r[ $sm[1] ] ) : 0;
					}
					return array( $this->format_row( array( 'sum' => (string) $sum ), $output ) );
				}

				// ORDER BY
				if ( '' !== $order_sql ) {
					$order_clauses = explode( ',', $order_sql );
					usort(
						$rows,
						function ( $a, $b ) use ( $order_clauses ) {
							foreach ( $order_clauses as $oc ) {
								$parts = preg_split( '/\s+/', trim( $oc ) );
								$col   = $parts[0];
								$dir   = ( isset( $parts[1] ) && 'DESC' === strtoupper( $parts[1] ) ) ? -1 : 1;
								$va    = isset( $a[ $col ] ) ? $a[ $col ] : '';
								$vb    = isset( $b[ $col ] ) ? $b[ $col ] : '';
								if ( $va != $vb ) {
									if ( is_numeric( $va ) && is_numeric( $vb ) ) {
										return ( (float) $va < (float) $vb ? -1 : 1 ) * $dir;
									}
									return strcmp( (string) $va, (string) $vb ) * $dir;
								}
							}
							return 0;
						}
					);
				}

				if ( null !== $limit ) {
					$rows = array_slice( $rows, $offset, $limit );
				}

				$proj = array();
				if ( '*' === $cols_expr ) {
					$proj = $rows;
				} else {
					$cols = array_map( 'trim', explode( ',', $cols_expr ) );
					foreach ( $rows as $r ) {
						$item = array();
						foreach ( $cols as $c ) {
							$alias = $c;
							if ( preg_match( '/^([a-zA-Z0-9_]+)\s+AS\s+([a-zA-Z0-9_]+)$/i', $c, $cm ) ) {
								$c     = $cm[1];
								$alias = $cm[2];
							}
							$item[ $alias ] = isset( $r[ $c ] ) ? $r[ $c ] : null;
						}
						$proj[] = $item;
					}
				}

				if ( $distinct ) {
					$seen   = array();
					$unique = array();
					foreach ( $proj as $pr ) {
						$sig = serialize( $pr );
						if ( ! isset( $seen[ $sig ] ) ) {
							$seen[ $sig ] = true;
							$unique[]     = $pr;
						}
					}
					$proj = $unique;
				}

				$out = array();
				foreach ( $proj as $pr ) {
					$out[] = $this->format_row( $pr, $output );
				}
				$this->num_rows = count( $out );
				return $out;
			}

			$this->num_rows = 0;
			return array();
		}

		public function get_row( $sql, $output = OBJECT, $y = 0 ) {
			$rows = $this->get_results( $sql, $output );
			return isset( $rows[ $y ] ) ? $rows[ $y ] : null;
		}

		public function get_var( $sql, $x = 0, $y = 0 ) {
			$row = $this->get_row( $sql, ARRAY_N, $y );
			if ( ! is_array( $row ) || ! array_key_exists( $x, $row ) ) {
				return null;
			}
			return $row[ $x ];
		}

		public function get_col( $sql, $x = 0 ) {
			$rows = $this->get_results( $sql, ARRAY_N );
			$col  = array();
			foreach ( $rows as $r ) {
				if ( array_key_exists( $x, $r ) ) {
					$col[] = $r[ $x ];
				}
			}
			return $col;
		}
	}
}

/* =========================================================================
 * 4. Lifecycle Helpers & State Management
 * ========================================================================= */

function ht_e2e_role_caps( $role ) {
	$admin_caps = array(
		'manage_options'    => true,
		'edit_posts'        => true,
		'edit_others_posts' => true,
		'publish_posts'     => true,
		'delete_posts'      => true,
		'upload_files'      => true,
		'unfiltered_html'   => true,
		'install_plugins'   => true,
		'update_plugins'    => true,
		'activate_plugins'  => true,
		'edit_users'        => true,
		'list_users'        => true,
		'create_users'      => true,
		'delete_users'      => true,
		'read'              => true,
	);
	$editor_caps = array(
		'edit_posts'        => true,
		'edit_others_posts' => true,
		'publish_posts'     => true,
		'delete_posts'      => true,
		'upload_files'      => true,
		'unfiltered_html'   => true,
		'read'              => true,
	);
	$author_caps = array(
		'edit_posts'    => true,
		'publish_posts' => true,
		'delete_posts'  => true,
		'upload_files'  => true,
		'read'          => true,
	);
	$sub_caps = array(
		'read' => true,
	);

	if ( 'administrator' === $role ) {
		return $admin_caps;
	}
	if ( 'editor' === $role ) {
		return $editor_caps;
	}
	if ( 'author' === $role ) {
		return $author_caps;
	}
	return $sub_caps;
}

function ht_e2e_rmdir_recursive( $dir ) {
	if ( ! is_string( $dir ) || '' === $dir || ! file_exists( $dir ) ) {
		return;
	}
	if ( is_file( $dir ) || is_link( $dir ) ) {
		@unlink( $dir );
		return;
	}
	$items = @scandir( $dir );
	if ( is_array( $items ) ) {
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			ht_e2e_rmdir_recursive( $dir . DIRECTORY_SEPARATOR . $item );
		}
	}
	@rmdir( $dir );
}

function ht_e2e_cleanup_sandbox() {
	if ( defined( 'HT_E2E_IN_SUBREQUEST' ) && HT_E2E_IN_SUBREQUEST ) {
		return;
	}
	if ( ! empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ) {
		ht_e2e_rmdir_recursive( $GLOBALS['ht_e2e_state']['sandbox_dir'] );
	}
}

function ht_e2e_ensure_sandbox_dirs( $sandbox ) {
	$dirs = array(
		$sandbox,
		$sandbox . '/wp-admin',
		$sandbox . '/wp-admin/includes',
		$sandbox . '/wp-content',
		$sandbox . '/wp-content/uploads',
		$sandbox . '/wp-content/uploads/2026',
		$sandbox . '/wp-content/uploads/2026/01',
		$sandbox . '/wp-content/plugins',
		$sandbox . '/wp-content/themes',
	);
	foreach ( $dirs as $d ) {
		if ( ! is_dir( $d ) ) {
			@mkdir( $d, 0777, true );
		}
	}
	$stubs = array(
		$sandbox . '/wp-admin/includes/file.php',
		$sandbox . '/wp-admin/includes/user.php',
		$sandbox . '/wp-admin/includes/upgrade.php',
	);
	foreach ( $stubs as $stub ) {
		if ( ! file_exists( $stub ) ) {
			@file_put_contents( $stub, "<?php\n// E2E stub\n" );
		}
	}
}

function ht_e2e_reset_wp( array $overrides = array() ) {
	static $shutdown_registered = false;

	if ( ! empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) && empty( $overrides['sandbox_dir'] ) ) {
		ht_e2e_rmdir_recursive( $GLOBALS['ht_e2e_state']['sandbox_dir'] );
	}

	if ( ! empty( $overrides['sandbox_dir'] ) ) {
		$sandbox = rtrim( str_replace( '\\', '/', $overrides['sandbox_dir'] ), '/' );
	} else {
		$sandbox = str_replace( '\\', '/', sys_get_temp_dir() ) . '/ht-e2e-' . getmypid() . '-' . str_replace( '.', '', uniqid( '', true ) );
	}
	ht_e2e_ensure_sandbox_dirs( $sandbox );

	if ( ! $shutdown_registered ) {
		register_shutdown_function( 'ht_e2e_cleanup_sandbox' );
		$shutdown_registered = true;
	}

	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', $sandbox . '/' );
	}
	if ( ! defined( 'WP_CONTENT_DIR' ) ) {
		define( 'WP_CONTENT_DIR', $sandbox . '/wp-content' );
	}
	if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
		define( 'WP_PLUGIN_DIR', $sandbox . '/wp-content/plugins' );
	}
	if ( ! defined( 'WPINC' ) ) {
		define( 'WPINC', 'wp-includes' );
	}
	if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
	if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
	if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
	if ( ! defined( 'WEEK_IN_SECONDS' ) ) { define( 'WEEK_IN_SECONDS', 604800 ); }
	if ( ! defined( 'MONTH_IN_SECONDS' ) ) { define( 'MONTH_IN_SECONDS', 2592000 ); }
	if ( ! defined( 'YEAR_IN_SECONDS' ) ) { define( 'YEAR_IN_SECONDS', 31536000 ); }
	if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }
	if ( ! defined( 'OBJECT_K' ) ) { define( 'OBJECT_K', 'OBJECT_K' ); }
	if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
	if ( ! defined( 'ARRAY_N' ) ) { define( 'ARRAY_N', 'ARRAY_N' ); }
	if ( ! defined( 'DB_NAME' ) ) { define( 'DB_NAME', 'horsetools_e2e' ); }
	if ( ! defined( 'COOKIEPATH' ) ) { define( 'COOKIEPATH', '/' ); }
	if ( ! defined( 'COOKIE_DOMAIN' ) ) { define( 'COOKIE_DOMAIN', '' ); }
	if ( ! defined( 'IMAGETYPE_AVIF' ) ) { define( 'IMAGETYPE_AVIF', 19 ); }

	$admin = new WP_User(
		array(
			'ID'            => 1,
			'user_login'    => 'admin',
			'user_nicename' => 'admin',
			'user_email'    => 'admin@example.test',
			'user_pass'     => wp_hash_password( 'admin123' ),
			'display_name'  => 'Admin',
			'roles'         => array( 'administrator' ),
			'allcaps'       => ht_e2e_role_caps( 'administrator' ),
		)
	);

	$state = array(
		'sandbox_dir'          => $sandbox,
		'options'              => array(
			'admin_email'         => 'admin@example.test',
			'blogname'            => 'Horse Tools Test',
			'blogdescription'     => 'Just another WordPress site',
			'date_format'         => 'Y-m-d',
			'time_format'         => 'H:i',
			'home'                => 'https://example.test',
			'siteurl'             => 'https://example.test',
			'permalink_structure' => '/%postname%/',
			'users_can_register'  => 0,
			'blog_public'         => 1,
			'active_plugins'      => array( 'horse-tools/horse-tools.php' ),
			'woocommerce_currency'=> 'VND',
			'template'            => 'test-theme',
			'stylesheet'          => 'test-theme',
		),
		'site_options'         => array(),
		'transients'           => array(),
		'site_transients'      => array(),
		'hooks'                => array(
			'actions'        => array(),
			'filters'        => array(),
			'did_action'     => array(),
			'current_filter' => array(),
		),
		'shortcodes'           => array(),
		'blocks'               => array(),
		'posts'                => array(),
		'next_post_id'         => 1,
		'post_meta'            => array(),
		'post_types'           => array(
			'post' => (object) array( 'name' => 'post', 'public' => true, 'label' => 'Posts', 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt' ) ),
			'page' => (object) array( 'name' => 'page', 'public' => true, 'label' => 'Pages', 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt' ) ),
		),
		'taxonomies'           => array(
			'category' => (object) array( 'name' => 'category', 'object_type' => array( 'post' ) ),
			'post_tag' => (object) array( 'name' => 'post_tag', 'object_type' => array( 'post' ) ),
		),
		'terms'                => array(),
		'term_taxonomy'        => array(),
		'object_terms'         => array(),
		'next_term_id'         => 1,
		'comments'             => array(),
		'next_comment_id'      => 1,
		'users'                => array( 1 => $admin ),
		'user_meta'            => array( 1 => array() ),
		'next_user_id'         => 2,
		'current_user_id'      => 1,
		'caps_override'        => null,
		'is_multisite'         => false,
		'is_super_admin'       => false,
		'context'              => array(
			'is_admin'          => false,
			'doing_ajax'        => false,
			'doing_cron'        => false,
			'is_singular'       => false,
			'is_page'           => false,
			'is_front_page'     => false,
			'is_category'       => false,
			'is_tag'            => false,
			'is_404'            => false,
			'is_feed'           => false,
			'is_embed'          => false,
			'is_ssl'            => true,
			'is_mobile'         => false,
			'is_customize_preview' => false,
			'is_amp_endpoint'   => false,
			'in_the_loop'       => false,
			'is_main_query'     => true,
			'admin_bar_showing' => false,
			'current_post_id'   => 0,
			'locale'            => 'en_US',
			'now'               => time(),
			'referer'           => '',
		),
		'registered_settings'  => array(),
		'menus'                => array(
			'menu'                => array(),
			'submenu'             => array(),
			'admin_color_schemes' => array(),
			'dashboard_widgets'   => array(),
			'meta_boxes'          => array(),
			'meta_boxes_removed'  => array(),
			'nav_menus'           => array(),
		),
		'enqueued'             => array(
			'scripts'             => array(),
			'styles'              => array(),
			'registered_scripts'  => array(),
			'registered_styles'   => array(),
			'localized'           => array(),
			'inline_scripts'      => array(),
			'inline_styles'       => array(),
			'deregistered_scripts'=> array(),
			'dequeued_styles'     => array(),
		),
		'cron'                 => array(),
		'mail'                 => array(
			'return' => true,
			'sent'   => array(),
		),
		'http_routes'          => array(),
		'http_log'             => array(),
		'dns_mock'             => array(),
		'wpdb_tables'          => array(
			'horsetools_404' => array(
				'created' => false,
				'rows'    => array(),
				'next_id' => 1,
			),
		),
		'rewrite_rules'        => array(),
		'rewrite_flushed'      => 0,
		'query_vars'           => array(),
		'last_response'        => array(
			'type'    => null,
			'success' => null,
			'data'    => null,
			'status'  => 200,
			'url'     => '',
			'message' => '',
		),
		'cookies_set'          => array(),
		'headers_sent_log'     => array(),
		'status_header'        => 200,
		'activation_hooks'     => array(),
		'deactivation_hooks'   => array(),
		'plugins'              => array(
			'horse-tools/horse-tools.php' => array(
				'Name'    => 'Horse Tools',
				'Version' => '1.3.50',
			),
		),
		'loaded_textdomains'   => array(),
		'wc_orders'            => array(),
		'wc_products'          => array(),
	);

	// Merge overrides.
	if ( ! empty( $overrides['options'] ) && is_array( $overrides['options'] ) ) {
		foreach ( $overrides['options'] as $k => $v ) {
			$state['options'][ $k ] = $v;
		}
	}
	if ( ! empty( $overrides['site_options'] ) && is_array( $overrides['site_options'] ) ) {
		foreach ( $overrides['site_options'] as $k => $v ) {
			$state['site_options'][ $k ] = $v;
		}
	}
	if ( ! empty( $overrides['context'] ) && is_array( $overrides['context'] ) ) {
		foreach ( $overrides['context'] as $k => $v ) {
			$state['context'][ $k ] = $v;
		}
	}
	foreach ( array( 'current_user_id', 'caps_override', 'is_multisite', 'is_super_admin', 'http_routes', 'dns_mock' ) as $k ) {
		if ( array_key_exists( $k, $overrides ) ) {
			$state[ $k ] = $overrides[ $k ];
		} elseif ( 'current_user_id' === $k && ! empty( $overrides['context'] ) && is_array( $overrides['context'] ) && array_key_exists( 'current_user_id', $overrides['context'] ) ) {
			$state['current_user_id'] = (int) $overrides['context']['current_user_id'];
		}
	}

	$GLOBALS['ht_e2e_state']              = $state;
	$GLOBALS['wpdb']                      = new Ht_E2E_WPDB();
	$GLOBALS['pagenow']                   = isset( $overrides['pagenow'] ) ? $overrides['pagenow'] : 'index.php';
	$GLOBALS['menu']                      = array();
	$GLOBALS['submenu']                   = array();
	$GLOBALS['wp_admin_bar']              = new WP_Admin_Bar();
	$GLOBALS['wp_meta_boxes']             = array();
	$GLOBALS['wp_styles']                 = new WP_Scripts();
	$GLOBALS['wp_scripts']                = new WP_Scripts();
	$GLOBALS['wp_rewrite']                = new WP_Rewrite();
	$GLOBALS['current_screen']            = null;
	$GLOBALS['post']                      = null;
	$GLOBALS['wp_filesystem']             = null;
	$GLOBALS['_wp_additional_image_sizes']= array();
	$GLOBALS['wp_filter']                 = array();

	$_GET     = isset( $overrides['get'] ) ? $overrides['get'] : array();
	$_POST    = isset( $overrides['post'] ) ? $overrides['post'] : array();
	$_REQUEST = array_merge( $_GET, $_POST );
	$_COOKIE  = isset( $overrides['cookie'] ) ? $overrides['cookie'] : array();
	$_FILES   = isset( $overrides['files'] ) ? $overrides['files'] : array();
	$_SERVER  = array_merge(
		array(
			'REQUEST_METHOD'  => 'GET',
			'HTTP_HOST'       => 'example.test',
			'REQUEST_URI'     => '/',
			'SERVER_SOFTWARE' => 'Apache/2.4.58 (Unix)',
			'SERVER_ADDR'     => '93.184.216.34',
			'REMOTE_ADDR'     => '203.0.113.10',
			'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
			'HTTPS'           => 'on',
		),
		isset( $overrides['server'] ) && is_array( $overrides['server'] ) ? $overrides['server'] : array()
	);

	foreach ( array(
		'horsetools_options',
		'horsetools_code_options',
		'horsetools_extend_options',
		'horsetools_fontset_options',
		'horsetools_redirects_options',
		'horsetools_gindex_options',
		'horsetools_toc_options',
		'horsetools_ads_options',
		'horsetools_notify_options',
		'horsetools_shortcode_options',
		'horsetools_search_options',
		'horsetools_debug_options',
		'horsetools_clean_options',
		'horsetools_field_registry',
	) as $gvar ) {
		$GLOBALS[ $gvar ] = array();
	}

	if ( ! empty( $overrides['users'] ) && is_array( $overrides['users'] ) ) {
		foreach ( $overrides['users'] as $uid => $u ) {
			$uobj = ( $u instanceof WP_User ) ? $u : new WP_User( $u );
			$GLOBALS['ht_e2e_state']['users'][ (int) $uobj->ID ] = $uobj;
		}
	}
	if ( ! empty( $overrides['posts'] ) && is_array( $overrides['posts'] ) ) {
		foreach ( $overrides['posts'] as $p ) {
			wp_insert_post( (array) $p );
		}
	}

	$GLOBALS['current_user'] = wp_get_current_user();
}

function ht_e2e_boot_plugin( array $config = array() ) {
	if ( ! isset( $config['reset'] ) || false !== $config['reset'] ) {
		ht_e2e_reset_wp( $config );
	}
	if ( ! empty( $config['woocommerce'] ) && ! class_exists( 'WooCommerce' ) ) {
		eval( 'class WooCommerce {}' );
	}
	include HORSETOOLS_REPO_ROOT . '/horse-tools.php';

	if ( ! isset( $config['fire_init'] ) || $config['fire_init'] ) {
		do_action( 'plugins_loaded' );
		do_action( 'init' );
	}
	if ( ! empty( $config['fire_admin'] ) ) {
		do_action( 'admin_menu' );
		do_action( 'admin_init' );
	}
}

function ht_e2e_call_ajax( $action, array $post = array(), array $get = array(), $nopriv = false ) {
	$prev_admin = isset( $GLOBALS['ht_e2e_state']['context']['is_admin'] ) ? (bool) $GLOBALS['ht_e2e_state']['context']['is_admin'] : false;
	$prev_ajax  = isset( $GLOBALS['ht_e2e_state']['context']['doing_ajax'] ) ? (bool) $GLOBALS['ht_e2e_state']['context']['doing_ajax'] : false;
	$GLOBALS['ht_e2e_state']['context']['is_admin']   = true;
	$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = true;
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type' => null, 'success' => null, 'data' => null, 'status' => 200, 'url' => '', 'message' => '',
	);
	$_POST    = $post;
	$_GET     = $get;
	$_REQUEST = array_merge( $get, $post );
	$_SERVER['REQUEST_METHOD'] = empty( $post ) ? 'GET' : 'POST';

	$hook = ( $nopriv ? 'wp_ajax_nopriv_' : 'wp_ajax_' ) . $action;
	ob_start();
	try {
		do_action( $hook );
		$output = ob_get_clean();
		$last   = $GLOBALS['ht_e2e_state']['last_response'];
		return array(
			'exit_type' => $last['type'],
			'success'   => $last['success'],
			'data'      => $last['data'],
			'status'    => $last['status'],
			'location'  => $last['url'],
			'message'   => $last['message'],
			'output'    => $output,
		);
	} catch ( HtE2EExitException $e ) {
		$output = ob_get_clean();
		$last   = $GLOBALS['ht_e2e_state']['last_response'];
		return array(
			'exit_type' => $last['type'],
			'success'   => $last['success'],
			'data'      => $last['data'],
			'status'    => $last['status'],
			'location'  => $last['url'],
			'message'   => $last['message'],
			'output'    => $output,
		);
	} catch ( Throwable $e ) {
		if ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		throw $e;
	} finally {
		$GLOBALS['ht_e2e_state']['context']['is_admin']   = $prev_admin;
		$GLOBALS['ht_e2e_state']['context']['doing_ajax'] = $prev_ajax;
	}
}

function ht_e2e_call_admin_post( $action, array $post = array(), array $get = array() ) {
	$GLOBALS['ht_e2e_state']['context']['is_admin'] = true;
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type' => null, 'success' => null, 'data' => null, 'status' => 200, 'url' => '', 'message' => '',
	);
	$_POST    = $post;
	$_GET     = $get;
	$_REQUEST = array_merge( $get, $post );
	$_SERVER['REQUEST_METHOD'] = 'POST';

	ob_start();
	try {
		do_action( 'admin_post_' . $action );
		$output = ob_get_clean();
		$last   = $GLOBALS['ht_e2e_state']['last_response'];
		return array(
			'exit_type' => $last['type'],
			'success'   => $last['success'],
			'data'      => $last['data'],
			'status'    => $last['status'],
			'location'  => $last['url'],
			'message'   => $last['message'],
			'output'    => $output,
		);
	} catch ( HtE2EExitException $e ) {
		$output = ob_get_clean();
		$last   = $GLOBALS['ht_e2e_state']['last_response'];
		return array(
			'exit_type' => $last['type'],
			'success'   => $last['success'],
			'data'      => $last['data'],
			'status'    => $last['status'],
			'location'  => $last['url'],
			'message'   => $last['message'],
			'output'    => $output,
		);
	} catch ( Throwable $e ) {
		if ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		throw $e;
	}
}

function ht_e2e_mock_http( $matcher, $handler ) {
	$GLOBALS['ht_e2e_state']['http_routes'][] = array( $matcher, $handler );
}

function ht_e2e_mock_dns( $host, array $records ) {
	$raw_host  = (string) $host;
	$norm_host = strtolower( $raw_host );
	$GLOBALS['ht_e2e_state']['dns_mock'][ $norm_host ] = $records;

	$type_map = array(
		'A'     => defined( 'DNS_A' ) ? DNS_A : 1,
		'NS'    => defined( 'DNS_NS' ) ? DNS_NS : 2,
		'CNAME' => defined( 'DNS_CNAME' ) ? DNS_CNAME : 16,
		'PTR'   => defined( 'DNS_PTR' ) ? DNS_PTR : 2048,
		'MX'    => defined( 'DNS_MX' ) ? DNS_MX : 16384,
		'TXT'   => defined( 'DNS_TXT' ) ? DNS_TXT : 32768,
		'AAAA'  => defined( 'DNS_AAAA' ) ? DNS_AAAA : 134217728,
		'ALL'   => defined( 'DNS_ALL' ) ? DNS_ALL : 251713587,
	);
	$ttl = defined( 'HORSETOOLS_MAIL_DNS_TTL' ) ? HORSETOOLS_MAIL_DNS_TTL : 12 * HOUR_IN_SECONDS;

	foreach ( $records as $key => $rows ) {
		if ( ! is_array( $rows ) ) {
			continue;
		}
		if ( is_int( $key ) ) {
			$type_id = $key;
		} else {
			$upper = strtoupper( trim( (string) $key ) );
			if ( 0 === strpos( $upper, 'DNS_' ) ) {
				$upper = substr( $upper, 4 );
			}
			$type_id = isset( $type_map[ $upper ] ) ? $type_map[ $upper ] : null;
		}
		if ( null !== $type_id ) {
			set_transient( 'ht_dns_' . md5( $norm_host . '|' . $type_id ), $rows, $ttl );
			if ( $raw_host !== $norm_host ) {
				set_transient( 'ht_dns_' . md5( $raw_host . '|' . $type_id ), $rows, $ttl );
			}
		}
	}
}

function ht_e2e_subrequest( array $boot_config, $php_code ) {
	$state      = $GLOBALS['ht_e2e_state'];
	$sandbox    = $state['sandbox_dir'];
	$state_file = $sandbox . '/ht-subreq-state-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
	$boot_file  = $sandbox . '/ht-subreq-boot-' . str_replace( '.', '', uniqid( '', true ) ) . '.ser';
	$exec_file  = $sandbox . '/ht-subreq-run-' . str_replace( '.', '', uniqid( '', true ) ) . '.php';

	$persist_keys = array(
		'sandbox_dir', 'options', 'site_options', 'transients', 'site_transients',
		'posts', 'next_post_id', 'post_meta', 'terms', 'term_taxonomy', 'object_terms',
		'next_term_id', 'comments', 'next_comment_id', 'users', 'user_meta', 'next_user_id',
		'wpdb_tables', 'cron', 'mail', 'http_log', 'cookies_set', 'rewrite_rules',
		'rewrite_flushed', 'query_vars', 'current_user_id', 'is_multisite', 'is_super_admin',
		'caps_override', 'dns_mock',
	);
	$snapshot = array();
	foreach ( $persist_keys as $k ) {
		$snapshot[ $k ] = $state[ $k ];
	}
	file_put_contents( $state_file, serialize( $snapshot ) );
	file_put_contents( $boot_file, serialize( $boot_config ) );

	$shim_path = str_replace( '\\', '/', __FILE__ );
	$runner_php = "<?php\n"
		. "define('HT_E2E_IN_SUBREQUEST', true);\n"
		. "require_once " . var_export( $shim_path, true ) . ";\n"
		. "\$snap = unserialize(file_get_contents(" . var_export( $state_file, true ) . "));\n"
		. "\$boot = unserialize(file_get_contents(" . var_export( $boot_file, true ) . "));\n"
		. "\$boot['sandbox_dir'] = \$snap['sandbox_dir'];\n"
		. "ht_e2e_reset_wp(\$boot);\n"
		. "foreach (\$snap as \$k => \$v) { \$GLOBALS['ht_e2e_state'][\$k] = \$v; }\n"
		. "if (!empty(\$boot['options']) && is_array(\$boot['options'])) {\n"
		. "  foreach (\$boot['options'] as \$ok => \$ov) { \$GLOBALS['ht_e2e_state']['options'][\$ok] = \$ov; }\n"
		. "}\n"
		. "if (!empty(\$boot['context']) && is_array(\$boot['context'])) {\n"
		. "  foreach (\$boot['context'] as \$ck => \$cv) { \$GLOBALS['ht_e2e_state']['context'][\$ck] = \$cv; }\n"
		. "}\n"
		. "if (array_key_exists('current_user_id', \$boot)) { \$GLOBALS['ht_e2e_state']['current_user_id'] = (int)\$boot['current_user_id']; }\n"
		. "elseif (!empty(\$boot['context']) && is_array(\$boot['context']) && array_key_exists('current_user_id', \$boot['context'])) { \$GLOBALS['ht_e2e_state']['current_user_id'] = (int)\$boot['context']['current_user_id']; }\n"
		. "\$GLOBALS['current_user'] = wp_get_current_user();\n"
		. "\$boot['reset'] = false;\n"
		. "ht_e2e_boot_plugin(\$boot);\n"
		. "\$__res = null;\n"
		. "\$__err = null;\n"
		. "ob_start();\n"
		. "try {\n"
		. "  \$__res = (function() {\n" . $php_code . "\n  })();\n"
		. "} catch (HtE2EExitException \$e) {\n"
		. "  \$__res = array('exit_exception' => get_class(\$e), 'last_response' => \$GLOBALS['ht_e2e_state']['last_response']);\n"
		. "} catch (Throwable \$e) {\n"
		. "  \$__err = get_class(\$e) . ': ' . \$e->getMessage();\n"
		. "}\n"
		. "\$__out = ob_get_clean();\n"
		. "\$out_snap = array();\n"
		. "foreach (" . var_export( $persist_keys, true ) . " as \$pk) { \$out_snap[\$pk] = \$GLOBALS['ht_e2e_state'][\$pk]; }\n"
		. "file_put_contents(" . var_export( $state_file, true ) . ", serialize(\$out_snap));\n"
		. "echo '__HT_SUBREQ__' . json_encode(array('result' => \$__res, 'output' => \$__out, 'error' => \$__err, 'last_response' => \$GLOBALS['ht_e2e_state']['last_response']));\n";

	file_put_contents( $exec_file, $runner_php );

	$php_bin = defined( 'PHP_BINARY' ) ? PHP_BINARY : 'php';
	$cmd     = ( false !== strpos( $php_bin, ' ' ) ? escapeshellarg( $php_bin ) : $php_bin )
		. ' ' . escapeshellarg( $exec_file );
	$opts    = ( DIRECTORY_SEPARATOR === '\\' ) ? array( 'bypass_shell' => true ) : array();
	$proc    = proc_open(
		$cmd,
		array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
		$pipes,
		HORSETOOLS_REPO_ROOT,
		null,
		$opts
	);
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $proc );

	$updated = @unserialize( (string) @file_get_contents( $state_file ) );
	if ( is_array( $updated ) ) {
		foreach ( $updated as $k => $v ) {
			$GLOBALS['ht_e2e_state'][ $k ] = $v;
		}
		$GLOBALS['current_user'] = wp_get_current_user();
	}

	@unlink( $state_file );
	@unlink( $boot_file );
	@unlink( $exec_file );

	$pos = strpos( $stdout, '__HT_SUBREQ__' );
	if ( false === $pos ) {
		throw new RuntimeException( "Subrequest failed (exit={$exit_code}): stdout={$stdout} stderr={$stderr}" );
	}
	$payload = json_decode( substr( $stdout, $pos + 13 ), true );
	if ( ! is_array( $payload ) ) {
		throw new RuntimeException( "Subrequest invalid JSON: {$stdout}" );
	}
	if ( ! empty( $payload['error'] ) ) {
		throw new RuntimeException( 'Subrequest error: ' . $payload['error'] );
	}
	return $payload;
}

/* =========================================================================
 * 5. Hooks & Lifecycle API
 * ========================================================================= */

function ht_e2e_add_hook( $kind, $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$p = (int) $priority;
	$GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ][ $p ][] = array(
		'function'      => $callback,
		'accepted_args' => (int) $accepted_args,
	);
	return true;
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return ht_e2e_add_hook( 'filters', $tag, $callback, $priority, $accepted_args );
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	return ht_e2e_add_hook( 'actions', $tag, $callback, $priority, $accepted_args );
}

function ht_e2e_remove_hook( $kind, $tag, $callback, $priority = 10 ) {
	$p = (int) $priority;
	if ( empty( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ][ $p ] ) ) {
		return false;
	}
	$removed = false;
	$kept    = array();
	foreach ( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ][ $p ] as $entry ) {
		if ( $entry['function'] === $callback ) {
			$removed = true;
			continue;
		}
		$kept[] = $entry;
	}
	$GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ][ $p ] = $kept;
	return $removed;
}

function remove_filter( $tag, $callback, $priority = 10 ) {
	return ht_e2e_remove_hook( 'filters', $tag, $callback, $priority );
}

function remove_action( $tag, $callback, $priority = 10 ) {
	return ht_e2e_remove_hook( 'actions', $tag, $callback, $priority );
}

function has_filter( $tag, $callback = false ) {
	$groups = array( 'filters', 'actions' );
	foreach ( $groups as $g ) {
		if ( empty( $GLOBALS['ht_e2e_state']['hooks'][ $g ][ $tag ] ) ) {
			continue;
		}
		foreach ( $GLOBALS['ht_e2e_state']['hooks'][ $g ][ $tag ] as $pri => $list ) {
			if ( false === $callback && ! empty( $list ) ) {
				return true;
			}
			foreach ( $list as $entry ) {
				if ( $entry['function'] === $callback ) {
					return $pri;
				}
			}
		}
	}
	return false;
}

function has_action( $tag, $callback = false ) {
	return has_filter( $tag, $callback );
}

function do_action( $tag, ...$args ) {
	if ( ! isset( $GLOBALS['ht_e2e_state']['hooks']['did_action'][ $tag ] ) ) {
		$GLOBALS['ht_e2e_state']['hooks']['did_action'][ $tag ] = 0;
	}
	$GLOBALS['ht_e2e_state']['hooks']['did_action'][ $tag ]++;

	$buckets = array();
	foreach ( array( 'actions', 'filters' ) as $kind ) {
		if ( ! empty( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ] ) ) {
			foreach ( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ] as $pri => $entries ) {
				foreach ( $entries as $e ) {
					$buckets[ $pri ][] = $e;
				}
			}
		}
	}
	if ( empty( $buckets ) ) {
		return;
	}
	ksort( $buckets );
	$GLOBALS['ht_e2e_state']['hooks']['current_filter'][] = $tag;
	try {
		foreach ( $buckets as $entries ) {
			foreach ( $entries as $entry ) {
				$slice = array_slice( $args, 0, max( 0, $entry['accepted_args'] ) );
				call_user_func_array( $entry['function'], $slice );
			}
		}
	} finally {
		array_pop( $GLOBALS['ht_e2e_state']['hooks']['current_filter'] );
	}
}

function did_action( $tag ) {
	return isset( $GLOBALS['ht_e2e_state']['hooks']['did_action'][ $tag ] )
		? (int) $GLOBALS['ht_e2e_state']['hooks']['did_action'][ $tag ]
		: 0;
}

function current_filter() {
	$stack = $GLOBALS['ht_e2e_state']['hooks']['current_filter'];
	return empty( $stack ) ? false : end( $stack );
}

function apply_filters( $tag, $value, ...$args ) {
	$buckets = array();
	foreach ( array( 'filters', 'actions' ) as $kind ) {
		if ( ! empty( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ] ) ) {
			foreach ( $GLOBALS['ht_e2e_state']['hooks'][ $kind ][ $tag ] as $pri => $entries ) {
				foreach ( $entries as $e ) {
					$buckets[ $pri ][] = $e;
				}
			}
		}
	}
	if ( empty( $buckets ) ) {
		return $value;
	}
	ksort( $buckets );
	$GLOBALS['ht_e2e_state']['hooks']['current_filter'][] = $tag;
	try {
		foreach ( $buckets as $entries ) {
			foreach ( $entries as $entry ) {
				$call_args = array_merge( array( $value ), $args );
				$call_args = array_slice( $call_args, 0, max( 1, $entry['accepted_args'] ) );
				$value     = call_user_func_array( $entry['function'], $call_args );
			}
		}
	} finally {
		array_pop( $GLOBALS['ht_e2e_state']['hooks']['current_filter'] );
	}
	return $value;
}

function register_activation_hook( $file, $callback ) {
	$GLOBALS['ht_e2e_state']['activation_hooks'][ $file ] = $callback;
}

function register_deactivation_hook( $file, $callback ) {
	$GLOBALS['ht_e2e_state']['deactivation_hooks'][ $file ] = $callback;
}

/* =========================================================================
 * 6. Options, Site Options & Transients
 * ========================================================================= */

function get_option( $option, $default = false ) {
	$pre = apply_filters( "pre_option_{$option}", false, $option, $default );
	if ( false !== $pre ) {
		return $pre;
	}
	if ( array_key_exists( $option, $GLOBALS['ht_e2e_state']['options'] ) ) {
		return $GLOBALS['ht_e2e_state']['options'][ $option ];
	}
	return $default;
}

function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $option, $GLOBALS['ht_e2e_state']['options'] ) ) {
		return false;
	}
	return update_option( $option, $value, $autoload );
}

function update_option( $option, $value, $autoload = null ) {
	$old_value = get_option( $option, false );
	if ( isset( $GLOBALS['ht_e2e_state']['registered_settings'][ $option ] ) ) {
		$cb = $GLOBALS['ht_e2e_state']['registered_settings'][ $option ];
		if ( is_callable( $cb ) ) {
			$value = call_user_func( $cb, $value );
		}
	}
	$value = apply_filters( "pre_update_option_{$option}", $value, $old_value, $option );
	$GLOBALS['ht_e2e_state']['options'][ $option ] = $value;
	do_action( "update_option_{$option}", $old_value, $value, $option );
	do_action( 'updated_option', $option, $old_value, $value );
	return true;
}

function delete_option( $option ) {
	$existed = array_key_exists( $option, $GLOBALS['ht_e2e_state']['options'] );
	unset( $GLOBALS['ht_e2e_state']['options'][ $option ] );
	if ( $existed ) {
		do_action( "delete_option_{$option}", $option );
	}
	return $existed;
}

function get_site_option( $option, $default = false, $deprecated = true ) {
	if ( array_key_exists( $option, $GLOBALS['ht_e2e_state']['site_options'] ) ) {
		return $GLOBALS['ht_e2e_state']['site_options'][ $option ];
	}
	return get_option( $option, $default );
}

function update_site_option( $option, $value ) {
	$GLOBALS['ht_e2e_state']['site_options'][ $option ] = $value;
	return true;
}

function delete_site_option( $option ) {
	unset( $GLOBALS['ht_e2e_state']['site_options'][ $option ] );
	return true;
}

function get_transient( $transient ) {
	if ( ! isset( $GLOBALS['ht_e2e_state']['transients'][ $transient ] ) ) {
		return false;
	}
	$entry = $GLOBALS['ht_e2e_state']['transients'][ $transient ];
	$now   = $GLOBALS['ht_e2e_state']['context']['now'];
	if ( $entry['expires'] > 0 && $entry['expires'] < $now ) {
		unset( $GLOBALS['ht_e2e_state']['transients'][ $transient ] );
		return false;
	}
	return $entry['value'];
}

function set_transient( $transient, $value, $expiration = 0 ) {
	$now = $GLOBALS['ht_e2e_state']['context']['now'];
	$exp = ( (int) $expiration > 0 ) ? $now + (int) $expiration : 0;
	$GLOBALS['ht_e2e_state']['transients'][ $transient ] = array(
		'value'   => $value,
		'expires' => $exp,
	);
	return true;
}

function delete_transient( $transient ) {
	unset( $GLOBALS['ht_e2e_state']['transients'][ $transient ] );
	return true;
}

function get_site_transient( $transient ) {
	if ( ! isset( $GLOBALS['ht_e2e_state']['site_transients'][ $transient ] ) ) {
		return false;
	}
	$entry = $GLOBALS['ht_e2e_state']['site_transients'][ $transient ];
	$now   = $GLOBALS['ht_e2e_state']['context']['now'];
	if ( $entry['expires'] > 0 && $entry['expires'] < $now ) {
		unset( $GLOBALS['ht_e2e_state']['site_transients'][ $transient ] );
		return false;
	}
	return $entry['value'];
}

function set_site_transient( $transient, $value, $expiration = 0 ) {
	$now = $GLOBALS['ht_e2e_state']['context']['now'];
	$exp = ( (int) $expiration > 0 ) ? $now + (int) $expiration : 0;
	$GLOBALS['ht_e2e_state']['site_transients'][ $transient ] = array(
		'value'   => $value,
		'expires' => $exp,
	);
	return true;
}

function wp_load_alloptions() {
	return $GLOBALS['ht_e2e_state']['options'];
}

function wp_cache_delete( $key, $group = '' ) {
	return true;
}

function wp_cache_flush() {
	return true;
}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	return;
}

/* =========================================================================
 * 7. Escaping, Sanitization & Formatting
 * ========================================================================= */

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_js( $text ) {
	$safe = (string) $text;
	$safe = str_replace( array( '\\', "'", '"', "\n", "\r", '<', '>', '&' ), array( '\\\\', "\\'", '\\"', '\\n', '\\r', '\x3c', '\x3e', '\x26' ), $safe );
	return $safe;
}

function esc_url_raw( $url, $protocols = null ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( preg_match( '/^\s*(javascript|data|vbscript):/i', $url ) ) {
		return '';
	}
	$allowed = is_array( $protocols ) ? $protocols : array( 'http', 'https', 'mailto', 'tel', 'ftp', 'ftps' );
	if ( preg_match( '/^([a-zA-Z0-9+.-]+):/', $url, $m ) ) {
		if ( ! in_array( strtolower( $m[1] ), $allowed, true ) ) {
			return '';
		}
	}
	return str_replace( ' ', '%20', $url );
}

function esc_url( $url, $protocols = null, $_context = 'display' ) {
	$raw = esc_url_raw( $url, $protocols );
	return htmlspecialchars( $raw, ENT_QUOTES, 'UTF-8' );
}

function wp_strip_all_tags( $string, $remove_breaks = false ) {
	$string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $string );
	$string = strip_tags( $string );
	if ( $remove_breaks ) {
		$string = preg_replace( '/[\r\n\t ]+/', ' ', $string );
	}
	return trim( $string );
}

function sanitize_text_field( $str ) {
	if ( is_object( $str ) || is_array( $str ) ) {
		return '';
	}
	$filtered = wp_strip_all_tags( (string) $str, true );
	return trim( $filtered );
}

function sanitize_textarea_field( $str ) {
	if ( is_object( $str ) || is_array( $str ) ) {
		return '';
	}
	$filtered = wp_strip_all_tags( (string) $str, false );
	return trim( $filtered );
}

function sanitize_email( $email ) {
	$email = trim( (string) $email );
	if ( strlen( $email ) < 6 || false === strpos( $email, '@', 1 ) ) {
		return '';
	}
	$sanitized = filter_var( $email, FILTER_SANITIZE_EMAIL );
	return is_string( $sanitized ) ? $sanitized : '';
}

function is_email( $email ) {
	return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? (string) $email : false;
}

function sanitize_key( $key ) {
	$key = strtolower( (string) $key );
	return preg_replace( '/[^a-z0-9_\-]/', '', $key );
}

function sanitize_title( $title, $fallback_title = '', $context = 'save' ) {
	$s = strtolower( wp_strip_all_tags( (string) $title, true ) );
	$s = preg_replace( '/[^a-z0-9\-_]+/', '-', $s );
	$s = trim( $s, '-' );
	return '' !== $s ? $s : (string) $fallback_title;
}

function sanitize_user( $username, $strict = false ) {
	$username = wp_strip_all_tags( (string) $username );
	if ( $strict ) {
		$username = preg_replace( '|[^a-z0-9 _.\-@]|i', '', $username );
	}
	return trim( preg_replace( '|\s+|', ' ', $username ) );
}

function sanitize_file_name( $filename ) {
	$filename = wp_strip_all_tags( (string) $filename );
	$filename = preg_replace( '/[^a-zA-Z0-9._\-]/', '-', $filename );
	return trim( $filename, '.-' );
}

function sanitize_hex_color( $color ) {
	if ( '' === $color ) {
		return '';
	}
	if ( preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', (string) $color ) ) {
		return $color;
	}
	return '';
}

function sanitize_html_class( $class, $fallback = '' ) {
	$sanitized = preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', (string) $class );
	$sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', $sanitized );
	return '' !== $sanitized ? $sanitized : $fallback;
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function wp_slash( $value ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $k => $v ) {
			$out[ $k ] = wp_slash( $v );
		}
		return $out;
	}
	return is_string( $value ) ? addslashes( $value ) : $value;
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function maybe_serialize( $data ) {
	if ( is_array( $data ) || is_object( $data ) ) {
		return serialize( $data );
	}
	return $data;
}

function maybe_unserialize( $data ) {
	if ( is_string( $data ) ) {
		$trimmed = trim( $data );
		if ( preg_match( '/^(a|O|s|i|d|b|N):/', $trimmed ) || 'N;' === $trimmed ) {
			$res = @unserialize( $trimmed );
			if ( false !== $res || 'b:0;' === $trimmed ) {
				return $res;
			}
		}
	}
	return $data;
}

function wp_specialchars_decode( $string, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $string, $quote_style );
}

function wp_kses_allowed_html( $context = '' ) {
	return array(
		'a'      => array( 'href' => true, 'title' => true, 'target' => true, 'rel' => true, 'class' => true ),
		'b'      => array(),
		'strong' => array( 'class' => true ),
		'em'     => array( 'class' => true ),
		'i'      => array( 'class' => true ),
		'p'      => array( 'class' => true ),
		'br'     => array(),
		'span'   => array( 'class' => true, 'style' => true ),
		'div'    => array( 'class' => true, 'id' => true ),
		'ul'     => array( 'class' => true ),
		'ol'     => array( 'class' => true ),
		'li'     => array( 'class' => true ),
		'code'   => array( 'class' => true ),
		'pre'    => array( 'class' => true ),
		'img'    => array( 'src' => true, 'alt' => true, 'class' => true, 'width' => true, 'height' => true ),
		'h1'     => array( 'id' => true, 'class' => true ),
		'h2'     => array( 'id' => true, 'class' => true ),
		'h3'     => array( 'id' => true, 'class' => true ),
		'h4'     => array( 'id' => true, 'class' => true ),
	);
}

function wp_kses( $string, $allowed_html, $allowed_protocols = array() ) {
	$string = (string) $string;
	// Strip dangerous tags and inline event handlers / javascript: URLs.
	$string = preg_replace( '@<(script|style|iframe|object|embed|form)[^>]*?>.*?</\\1>@si', '', $string );
	$string = preg_replace( '@<(script|style|iframe|object|embed|form)[^>]*?/?>@si', '', $string );
	$string = preg_replace( '/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $string );
	$string = preg_replace( '/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data):.*?\2/i', '$1=$2#$2', $string );
	if ( is_array( $allowed_html ) ) {
		if ( empty( $allowed_html ) ) {
			return strip_tags( $string );
		}
		$tags = '<' . implode( '><', array_keys( $allowed_html ) ) . '>';
		$string = strip_tags( $string, $tags );
	}
	return $string;
}

function wp_kses_post( $data ) {
	return wp_kses( $data, wp_kses_allowed_html( 'post' ) );
}

function wpautop( $pee, $br = true ) {
	$pee = trim( (string) $pee );
	if ( '' === $pee ) {
		return '';
	}
	$pee = str_replace( array( "\r\n", "\r" ), "\n", $pee );
	$pees = preg_split( '/\n\s*\n/', $pee );
	$out  = '';
	foreach ( $pees as $tinkle ) {
		$tinkle = trim( $tinkle, "\n" );
		if ( $br ) {
			$tinkle = nl2br( $tinkle );
		}
		$out .= '<p>' . $tinkle . "</p>\n";
	}
	return $out;
}

function trailingslashit( $string ) {
	return rtrim( (string) $string, '/\\' ) . '/';
}

function untrailingslashit( $string ) {
	return rtrim( (string) $string, '/\\' );
}

function user_trailingslashit( $string, $type_of_url = '' ) {
	global $wp_rewrite;
	if ( isset( $wp_rewrite ) && $wp_rewrite->use_trailing_slashes ) {
		return trailingslashit( $string );
	}
	return untrailingslashit( $string );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}

function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$parsed_args = get_object_vars( $args );
	} elseif ( is_array( $args ) ) {
		$parsed_args = $args;
	} else {
		parse_str( (string) $args, $parsed_args );
	}
	return is_array( $defaults ) && $defaults ? array_merge( $defaults, $parsed_args ) : $parsed_args;
}

function add_query_arg( ...$args ) {
	if ( is_array( $args[0] ) ) {
		$params = $args[0];
		$url    = isset( $args[1] ) ? (string) $args[1] : 'https://example.test/';
	} else {
		$params = array( (string) $args[0] => $args[1] );
		$url    = isset( $args[2] ) ? (string) $args[2] : 'https://example.test/';
	}
	$parts = parse_url( $url );
	$query = array();
	if ( ! empty( $parts['query'] ) ) {
		parse_str( $parts['query'], $query );
	}
	foreach ( $params as $k => $v ) {
		if ( false === $v ) {
			unset( $query[ $k ] );
		} else {
			$query[ $k ] = $v;
		}
	}
	$base = '';
	if ( ! empty( $parts['scheme'] ) ) {
		$base .= $parts['scheme'] . '://';
	}
	if ( ! empty( $parts['host'] ) ) {
		$base .= $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$base .= ':' . $parts['port'];
		}
	}
	$base .= isset( $parts['path'] ) ? $parts['path'] : '';
	if ( ! empty( $query ) ) {
		$base .= '?' . http_build_query( $query );
	}
	if ( ! empty( $parts['fragment'] ) ) {
		$base .= '#' . $parts['fragment'];
	}
	return $base;
}

function remove_query_arg( $key, $query = false ) {
	$url = ( false === $query ) ? 'https://example.test/' : (string) $query;
	$params = array();
	foreach ( (array) $key as $k ) {
		$params[ $k ] = false;
	}
	return add_query_arg( $params, $url );
}

function wp_rand( $min = 0, $max = 0 ) {
	if ( 0 === $max && 0 === $min ) {
		return random_int( 0, 2147483647 );
	}
	return random_int( (int) $min, (int) $max );
}

function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, (int) $decimals );
}

function size_format( $bytes, $decimals = 0 ) {
	$bytes = (float) $bytes;
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
	$pow   = $bytes > 0 ? floor( log( $bytes, 1024 ) ) : 0;
	$pow   = min( $pow, count( $units ) - 1 );
	$val   = $bytes / pow( 1024, $pow );
	return round( $val, (int) $decimals ) . ' ' . $units[ $pow ];
}

/* =========================================================================
 * 8. Shortcodes & Blocks
 * ========================================================================= */

function add_shortcode( $tag, $callback ) {
	$GLOBALS['ht_e2e_state']['shortcodes'][ $tag ] = $callback;
}

function remove_shortcode( $tag ) {
	unset( $GLOBALS['ht_e2e_state']['shortcodes'][ $tag ] );
}

function shortcode_exists( $tag ) {
	return isset( $GLOBALS['ht_e2e_state']['shortcodes'][ $tag ] );
}

function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}

function ht_e2e_parse_shortcode_atts( $text ) {
	$atts = array();
	$text = preg_replace( "/[\x{00a0}\x{200b}]+/u", ' ', (string) $text );
	$pattern = '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"([^"]*)"(?:\s|$)|\'([^\']*)\'(?:\s|$)|(\S+)(?:\s|$)/';
	if ( preg_match_all( $pattern, $text, $match, PREG_SET_ORDER ) ) {
		foreach ( $match as $m ) {
			if ( ! empty( $m[1] ) ) {
				$atts[ strtolower( $m[1] ) ] = stripcslashes( $m[2] );
			} elseif ( ! empty( $m[3] ) ) {
				$atts[ strtolower( $m[3] ) ] = stripcslashes( $m[4] );
			} elseif ( ! empty( $m[5] ) ) {
				$atts[ strtolower( $m[5] ) ] = stripcslashes( $m[6] );
			} elseif ( isset( $m[7] ) && '' !== $m[7] ) {
				$atts[] = stripcslashes( $m[7] );
			} elseif ( isset( $m[8] ) && '' !== $m[8] ) {
				$atts[] = stripcslashes( $m[8] );
			} elseif ( isset( $m[9] ) ) {
				$atts[] = stripcslashes( $m[9] );
			}
		}
	}
	return $atts;
}

function do_shortcode( $content, $ignore_html = false ) {
	$content    = (string) $content;
	$shortcodes = $GLOBALS['ht_e2e_state']['shortcodes'];
	if ( empty( $shortcodes ) || false === strpos( $content, '[' ) ) {
		return $content;
	}
	$tagnames = array_map( 'preg_quote', array_keys( $shortcodes ) );
	$tagregexp = implode( '|', $tagnames );
	$pattern = '/\[(\[?)(' . $tagregexp . ')(?![\w-])([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)(?:(\/)\]|\](?:([^\[]*(?:\[(?!\/\2\])[^\[]*)*)\[\/\2\])?)(\]?)/s';
	return preg_replace_callback(
		$pattern,
		function ( $m ) use ( $shortcodes ) {
			if ( '[' === $m[1] && ']' === $m[6] ) {
				return substr( $m[0], 1, -1 );
			}
			$tag     = $m[2];
			$attr    = ht_e2e_parse_shortcode_atts( $m[3] );
			$content = isset( $m[5] ) ? $m[5] : null;
			return $m[1] . call_user_func( $shortcodes[ $tag ], $attr, $content, $tag ) . $m[6];
		},
		$content
	);
}

function strip_shortcodes( $content ) {
	$content    = (string) $content;
	$shortcodes = $GLOBALS['ht_e2e_state']['shortcodes'];
	if ( empty( $shortcodes ) || false === strpos( $content, '[' ) ) {
		return $content;
	}
	$tagnames = array_map( 'preg_quote', array_keys( $shortcodes ) );
	$pattern  = '/\[(\[?)(' . implode( '|', $tagnames ) . ')(?![\w-])[^\]]*(?:\](?:.*?\[\/\2\])?)(\]?)/s';
	return preg_replace( $pattern, '', $content );
}

function has_shortcode( $content, $tag ) {
	if ( false === strpos( (string) $content, '[' ) ) {
		return false;
	}
	return 1 === preg_match( '/\[' . preg_quote( $tag, '/' ) . '(?![\w-])/', (string) $content );
}

function register_block_type( $block_type, $args = array() ) {
	$name = is_string( $block_type ) ? $block_type : 'block';
	$GLOBALS['ht_e2e_state']['blocks'][ $name ] = $args;
	return true;
}

/* =========================================================================
 * 9. Auth, Capabilities, Nonces & Request Termination
 * ========================================================================= */

function wp_salt( $scheme = 'auth' ) {
	if ( 'auth' === $scheme && defined( 'AUTH_KEY' ) && defined( 'AUTH_SALT' ) && '' !== AUTH_KEY && '' !== AUTH_SALT ) {
		return AUTH_KEY . AUTH_SALT;
	}
	$db_key  = isset( $GLOBALS['ht_e2e_state']['site_options']['auth_key'] ) ? (string) $GLOBALS['ht_e2e_state']['site_options']['auth_key'] : '';
	$db_salt = isset( $GLOBALS['ht_e2e_state']['site_options']['auth_salt'] ) ? (string) $GLOBALS['ht_e2e_state']['site_options']['auth_salt'] : '';
	if ( 'auth' === $scheme && '' !== $db_key && '' !== $db_salt ) {
		return $db_key . $db_salt;
	}
	return 'ht-e2e-file-salt-' . $scheme . '-0123456789abcdef0123456789abcdef';
}

function wp_hash_password( $password ) {
	return password_hash( (string) $password, PASSWORD_DEFAULT );
}

function wp_check_password( $password, $hash, $user_id = '' ) {
	if ( 0 === strpos( (string) $hash, '$2y$' ) || 0 === strpos( (string) $hash, '$argon' ) ) {
		return password_verify( (string) $password, (string) $hash );
	}
	return hash_equals( (string) $hash, (string) $password );
}

function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
	$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
	if ( $special_chars ) {
		$chars .= '!@#$%^&*()';
	}
	if ( $extra_special_chars ) {
		$chars .= '-_ []{}<>~`+=,.;:/?|';
	}
	$pw = '';
	for ( $i = 0; $i < (int) $length; $i++ ) {
		$pw .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
	}
	return $pw;
}

function get_current_user_id() {
	return (int) $GLOBALS['ht_e2e_state']['current_user_id'];
}

function is_user_logged_in() {
	return get_current_user_id() > 0;
}

function wp_get_current_user() {
	$uid = get_current_user_id();
	if ( $uid > 0 && isset( $GLOBALS['ht_e2e_state']['users'][ $uid ] ) ) {
		return $GLOBALS['ht_e2e_state']['users'][ $uid ];
	}
	return new WP_User( 0 );
}

function wp_set_current_user( $id, $name = '' ) {
	if ( $id instanceof WP_User ) {
		$uid = (int) $id->ID;
	} else {
		$uid = (int) $id;
	}
	if ( 0 === $uid && '' !== $name ) {
		$u = get_user_by( 'login', $name );
		if ( $u ) {
			$uid = (int) $u->ID;
		}
	}
	$GLOBALS['ht_e2e_state']['current_user_id'] = $uid;
	$user = wp_get_current_user();
	$GLOBALS['current_user'] = $user;
	do_action( 'set_current_user' );
	return $user;
}

function user_can( $user, $capability, ...$args ) {
	$u = is_object( $user ) ? $user : get_userdata( (int) $user );
	if ( ! $u || ! $u->exists() ) {
		return false;
	}
	if ( 'edit_post' === $capability && isset( $args[0] ) ) {
		$p = get_post( (int) $args[0] );
		if ( ! $p ) {
			return false;
		}
		if ( ! empty( $u->allcaps['edit_others_posts'] ) ) {
			return true;
		}
		return ! empty( $u->allcaps['edit_posts'] ) && (int) $p->post_author === (int) $u->ID;
	}
	return $u->has_cap( $capability );
}

function current_user_can( $capability, ...$args ) {
	$overrides = $GLOBALS['ht_e2e_state']['caps_override'];
	if ( is_array( $overrides ) && array_key_exists( $capability, $overrides ) ) {
		return (bool) $overrides[ $capability ];
	}
	if ( ! empty( $GLOBALS['ht_e2e_state']['is_super_admin'] ) ) {
		return true;
	}
	$user = wp_get_current_user();
	return user_can( $user, $capability, ...$args );
}

function is_multisite() {
	return (bool) $GLOBALS['ht_e2e_state']['is_multisite'];
}

function is_super_admin( $user_id = false ) {
	if ( ! empty( $GLOBALS['ht_e2e_state']['is_super_admin'] ) ) {
		return true;
	}
	$uid = false === $user_id ? get_current_user_id() : (int) $user_id;
	return ! is_multisite() && user_can( $uid, 'manage_options' );
}

function get_userdata( $user_id ) {
	$uid = (int) $user_id;
	return isset( $GLOBALS['ht_e2e_state']['users'][ $uid ] ) ? $GLOBALS['ht_e2e_state']['users'][ $uid ] : false;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['ht_e2e_state']['users'] as $u ) {
		if ( 'id' === $field || 'ID' === $field ) {
			if ( (int) $u->ID === (int) $value ) { return $u; }
		} elseif ( 'email' === $field ) {
			if ( strtolower( $u->user_email ) === strtolower( (string) $value ) ) { return $u; }
		} elseif ( 'login' === $field ) {
			if ( $u->user_login === (string) $value ) { return $u; }
		} elseif ( 'slug' === $field ) {
			if ( $u->user_nicename === (string) $value ) { return $u; }
		}
	}
	return false;
}

function get_users( $args = array() ) {
	$raw_args = is_array( $args ) ? $args : wp_parse_args( $args );
	$args     = wp_parse_args(
		$raw_args,
		array(
			'role'         => '',
			'role__in'     => array(),
			'role__not_in' => array(),
			'include'      => array(),
			'exclude'      => array(),
			'meta_key'     => '',
			'meta_value'   => '',
			'meta_compare' => '=',
			'meta_query'   => array(),
			'orderby'      => 'ID',
			'order'        => 'ASC',
			'number'       => -1,
			'offset'       => 0,
			'fields'       => 'all',
		)
	);
	$include = ! empty( $args['include'] ) ? array_map( 'intval', (array) $args['include'] ) : array();
	$exclude = ! empty( $args['exclude'] ) ? array_map( 'intval', (array) $args['exclude'] ) : array();
	$matched = array();

	foreach ( $GLOBALS['ht_e2e_state']['users'] as $u ) {
		$uid = (int) $u->ID;
		if ( ! empty( $include ) && ! in_array( $uid, $include, true ) ) {
			continue;
		}
		if ( ! empty( $exclude ) && in_array( $uid, $exclude, true ) ) {
			continue;
		}
		if ( '' !== $args['role'] && ! in_array( $args['role'], $u->roles, true ) ) {
			continue;
		}
		if ( ! empty( $args['role__in'] ) && ! array_intersect( (array) $args['role__in'], $u->roles ) ) {
			continue;
		}
		if ( ! empty( $args['role__not_in'] ) && array_intersect( (array) $args['role__not_in'], $u->roles ) ) {
			continue;
		}
		$user_meta = isset( $GLOBALS['ht_e2e_state']['user_meta'][ $uid ] ) ? $GLOBALS['ht_e2e_state']['user_meta'][ $uid ] : array();
		if ( '' !== (string) $args['meta_key'] ) {
			$has_mv = isset( $raw_args['meta_value'] );
			$has_mc = isset( $raw_args['meta_compare'] ) && '' !== trim( (string) $raw_args['meta_compare'] );
			if ( $has_mc ) {
				$compare = $raw_args['meta_compare'];
			} elseif ( $has_mv ) {
				$compare = '=';
			} else {
				$compare = 'EXISTS';
			}
			$top_clause = array(
				array(
					'key'     => $args['meta_key'],
					'value'   => $args['meta_value'],
					'compare' => $compare,
				),
			);
			if ( ! ht_e2e_match_meta_map( $user_meta, $top_clause ) ) {
				continue;
			}
		}
		if ( ! empty( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
			if ( ! ht_e2e_match_meta_map( $user_meta, $args['meta_query'] ) ) {
				continue;
			}
		}
		$matched[] = $u;
	}

	$orderby = is_string( $args['orderby'] ) ? $args['orderby'] : 'ID';
	$order   = ( 'DESC' === strtoupper( (string) $args['order'] ) ) ? -1 : 1;
	usort(
		$matched,
		function ( $a, $b ) use ( $orderby, $order ) {
			if ( 'login' === $orderby || 'user_login' === $orderby ) {
				$va = (string) $a->user_login;
				$vb = (string) $b->user_login;
			} elseif ( 'display_name' === $orderby ) {
				$va = (string) $a->display_name;
				$vb = (string) $b->display_name;
			} elseif ( 'email' === $orderby || 'user_email' === $orderby ) {
				$va = (string) $a->user_email;
				$vb = (string) $b->user_email;
			} else {
				$va = (int) $a->ID;
				$vb = (int) $b->ID;
			}
			if ( $va === $vb ) {
				return ( (int) $a->ID - (int) $b->ID ) * $order;
			}
			return ( $va < $vb ? -1 : 1 ) * $order;
		}
	);

	$offset = max( 0, (int) $args['offset'] );
	$number = (int) $args['number'];
	if ( $number > 0 ) {
		$matched = array_slice( $matched, $offset, $number );
	} elseif ( $offset > 0 ) {
		$matched = array_slice( $matched, $offset );
	}

	$out = array();
	foreach ( $matched as $u ) {
		if ( 'ID' === $args['fields'] || 'ids' === $args['fields'] ) {
			$out[] = (int) $u->ID;
		} else {
			$out[] = $u;
		}
	}
	return $out;
}

function email_exists( $email ) {
	$u = get_user_by( 'email', $email );
	return $u ? (int) $u->ID : false;
}

function wp_insert_user( $userdata ) {
	$data = (array) $userdata;
	$id   = isset( $data['ID'] ) ? (int) $data['ID'] : 0;
	if ( $id <= 0 ) {
		$id = $GLOBALS['ht_e2e_state']['next_user_id']++;
	}
	$role = isset( $data['role'] ) ? (string) $data['role'] : 'subscriber';
	$u    = new WP_User(
		array(
			'ID'            => $id,
			'user_login'    => isset( $data['user_login'] ) ? $data['user_login'] : 'user' . $id,
			'user_nicename' => isset( $data['user_nicename'] ) ? $data['user_nicename'] : sanitize_title( isset( $data['user_login'] ) ? $data['user_login'] : 'user' . $id ),
			'user_email'    => isset( $data['user_email'] ) ? $data['user_email'] : 'user' . $id . '@example.test',
			'user_pass'     => isset( $data['user_pass'] ) ? wp_hash_password( $data['user_pass'] ) : wp_hash_password( 'pass' ),
			'display_name'  => isset( $data['display_name'] ) ? $data['display_name'] : ( isset( $data['user_login'] ) ? $data['user_login'] : 'User ' . $id ),
			'first_name'    => isset( $data['first_name'] ) ? $data['first_name'] : '',
			'last_name'     => isset( $data['last_name'] ) ? $data['last_name'] : '',
			'roles'         => array( $role ),
			'allcaps'       => ht_e2e_role_caps( $role ),
		)
	);
	$GLOBALS['ht_e2e_state']['users'][ $id ] = $u;
	if ( ! isset( $GLOBALS['ht_e2e_state']['user_meta'][ $id ] ) ) {
		$GLOBALS['ht_e2e_state']['user_meta'][ $id ] = array();
	}
	return $id;
}

function get_user_meta( $user_id, $key = '', $single = false ) {
	$uid  = (int) $user_id;
	$meta = isset( $GLOBALS['ht_e2e_state']['user_meta'][ $uid ] ) ? $GLOBALS['ht_e2e_state']['user_meta'][ $uid ] : array();
	if ( '' === $key ) {
		$wrapped = array();
		foreach ( $meta as $k => $v ) {
			$wrapped[ $k ] = array( $v );
		}
		return $wrapped;
	}
	if ( ! array_key_exists( $key, $meta ) ) {
		return $single ? '' : array();
	}
	return $single ? $meta[ $key ] : array( $meta[ $key ] );
}

function update_user_meta( $user_id, $meta_key, $meta_value, $prev_value = '' ) {
	$uid = (int) $user_id;
	$GLOBALS['ht_e2e_state']['user_meta'][ $uid ][ $meta_key ] = $meta_value;
	return true;
}

function delete_user_meta( $user_id, $meta_key, $meta_value = '' ) {
	$uid = (int) $user_id;
	unset( $GLOBALS['ht_e2e_state']['user_meta'][ $uid ][ $meta_key ] );
	return true;
}

function get_user_option( $option, $user = 0 ) {
	$uid = $user ? (int) $user : get_current_user_id();
	return get_user_meta( $uid, $option, true );
}

function get_editable_roles() {
	return array(
		'administrator' => array( 'name' => 'Administrator' ),
		'editor'        => array( 'name' => 'Editor' ),
		'author'        => array( 'name' => 'Author' ),
		'contributor'   => array( 'name' => 'Contributor' ),
		'subscriber'    => array( 'name' => 'Subscriber' ),
	);
}

function count_users() {
	$avail = array();
	foreach ( $GLOBALS['ht_e2e_state']['users'] as $u ) {
		foreach ( $u->roles as $r ) {
			$avail[ $r ] = isset( $avail[ $r ] ) ? $avail[ $r ] + 1 : 1;
		}
	}
	return array(
		'total_users' => count( $GLOBALS['ht_e2e_state']['users'] ),
		'avail_roles' => $avail,
	);
}

function wp_create_nonce( $action = -1 ) {
	$uid = get_current_user_id();
	return substr( hash_hmac( 'sha256', $uid . '|' . (string) $action, wp_salt( 'nonce' ) ), 0, 10 );
}

function wp_verify_nonce( $nonce, $action = -1 ) {
	if ( empty( $nonce ) || ! is_string( $nonce ) ) {
		return false;
	}
	$expected = wp_create_nonce( $action );
	return hash_equals( $expected, $nonce ) ? 1 : false;
}

function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$name  = esc_attr( $name );
	$nonce = wp_create_nonce( $action );
	$html  = '<input type="hidden" id="' . $name . '" name="' . $name . '" value="' . esc_attr( $nonce ) . '" />';
	if ( $referer ) {
		$html .= '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( wp_get_referer() ) . '" />';
	}
	if ( $display ) {
		echo $html;
	}
	return $html;
}

function wp_nonce_url( $actionurl, $action = -1, $name = '_wpnonce' ) {
	return add_query_arg( $name, wp_create_nonce( $action ), $actionurl );
}

function check_ajax_referer( $action = -1, $query_arg = false, $stop = true ) {
	$nonce = '';
	if ( $query_arg && isset( $_REQUEST[ $query_arg ] ) ) {
		$nonce = wp_unslash( $_REQUEST[ $query_arg ] );
	} elseif ( isset( $_REQUEST['_ajax_nonce'] ) ) {
		$nonce = wp_unslash( $_REQUEST['_ajax_nonce'] );
	} elseif ( isset( $_REQUEST['_wpnonce'] ) ) {
		$nonce = wp_unslash( $_REQUEST['_wpnonce'] );
	}
	$result = wp_verify_nonce( $nonce, $action );
	if ( false === $result ) {
		if ( $stop ) {
			wp_die( -1, '', array( 'response' => 403 ) );
		}
		return false;
	}
	return $result;
}

function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$nonce  = isset( $_REQUEST[ $query_arg ] ) ? wp_unslash( $_REQUEST[ $query_arg ] ) : '';
	$result = wp_verify_nonce( $nonce, $action );
	if ( false === $result ) {
		wp_die( 'The link you followed has expired.', '', array( 'response' => 403 ) );
	}
	return $result;
}

function wp_set_auth_cookie( $user_id, $remember = false, $secure = '', $token = '' ) {
	$GLOBALS['ht_e2e_state']['cookies_set'][] = array(
		'name'     => 'wordpress_logged_in',
		'user_id'  => (int) $user_id,
		'remember' => (bool) $remember,
	);
}

function wp_clear_auth_cookie() {
	$GLOBALS['ht_e2e_state']['cookies_set'][] = array( 'name' => 'wordpress_logged_in', 'cleared' => true );
}

function wp_logout() {
	wp_clear_auth_cookie();
	wp_set_current_user( 0 );
	do_action( 'wp_logout', 0 );
}

function wp_send_json( $response, $status_code = null ) {
	$status = null === $status_code ? 200 : (int) $status_code;
	$success = is_array( $response ) && array_key_exists( 'success', $response ) ? (bool) $response['success'] : true;
	$data    = is_array( $response ) && array_key_exists( 'data', $response ) ? $response['data'] : $response;
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type'    => 'json',
		'success' => $success,
		'data'    => $data,
		'status'  => $status,
		'url'     => '',
		'message' => '',
	);
	throw new HtE2EJsonException( $success, $data, $status );
}

function wp_send_json_success( $data = null, $status_code = null ) {
	$response = array( 'success' => true );
	if ( isset( $data ) ) {
		$response['data'] = $data;
	}
	wp_send_json( $response, null === $status_code ? 200 : $status_code );
}

function wp_send_json_error( $data = null, $status_code = null ) {
	$response = array( 'success' => false );
	if ( isset( $data ) ) {
		$response['data'] = $data;
	}
	wp_send_json( $response, null === $status_code ? 200 : $status_code );
}

function wp_die( $message = '', $title = '', $args = array() ) {
	$status = 500;
	if ( is_int( $title ) ) {
		$status = $title;
	} elseif ( is_array( $title ) && isset( $title['response'] ) ) {
		$status = (int) $title['response'];
	} elseif ( is_array( $args ) && isset( $args['response'] ) ) {
		$status = (int) $args['response'];
	}
	$msg = ( $message instanceof WP_Error ) ? $message->get_error_message() : (string) $message;
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type'    => 'die',
		'success' => false,
		'data'    => null,
		'status'  => $status,
		'url'     => '',
		'message' => $msg,
	);
	throw new HtE2EDieException( $msg, $status );
}

function wp_validate_redirect( $location, $fallback_url = '' ) {
	$location = trim( (string) $location );
	if ( '' === $location ) {
		return $fallback_url;
	}
	if ( 0 === strpos( $location, '/' ) && 0 !== strpos( $location, '//' ) ) {
		return $location;
	}
	$lp   = parse_url( $location );
	$hp   = parse_url( home_url() );
	if ( empty( $lp['host'] ) ) {
		return $fallback_url;
	}
	if ( strtolower( $lp['host'] ) === strtolower( isset( $hp['host'] ) ? $hp['host'] : 'example.test' ) ) {
		return $location;
	}
	$allowed_hosts = apply_filters( 'allowed_redirect_hosts', array(), $lp['host'] );
	if ( in_array( strtolower( $lp['host'] ), array_map( 'strtolower', (array) $allowed_hosts ), true ) ) {
		return $location;
	}
	return $fallback_url;
}

function wp_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
	$location = (string) apply_filters( 'wp_redirect', $location, $status );
	$status   = (int) apply_filters( 'wp_redirect_status', $status, $location );
	$GLOBALS['ht_e2e_state']['last_response'] = array(
		'type'    => 'redirect',
		'success' => null,
		'data'    => null,
		'status'  => $status,
		'url'     => $location,
		'message' => '',
	);
	throw new HtE2ERedirectException( $location, $status );
}

function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
	$safe = wp_validate_redirect( $location, admin_url() );
	return wp_redirect( $safe, $status, $x_redirect_by );
}

function status_header( $code, $description = '' ) {
	$GLOBALS['ht_e2e_state']['status_header'] = (int) $code;
}

function nocache_headers() {
	$GLOBALS['ht_e2e_state']['headers_sent_log'][] = 'Cache-Control: no-cache, must-revalidate, max-age=0';
}

function login_header( $title = 'Log In', $message = '', $wp_error = null ) {}
function login_footer( $input_id = '' ) {}
function show_admin_bar( $show ) { $GLOBALS['ht_e2e_state']['context']['admin_bar_showing'] = (bool) $show; }

/* =========================================================================
 * 10. HTTP Mock Router & SSRF Validation
 * ========================================================================= */

function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

function wp_http_validate_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url || false !== strpos( $url, "\n" ) || false !== strpos( $url, "\r" ) ) {
		return false;
	}
	$parsed = parse_url( $url );
	if ( ! $parsed || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
		return false;
	}
	if ( ! in_array( strtolower( $parsed['scheme'] ), array( 'http', 'https' ), true ) ) {
		return false;
	}
	if ( ! empty( $parsed['user'] ) || ! empty( $parsed['pass'] ) ) {
		return false;
	}
	$host = trim( $parsed['host'], '[]' );
	if ( 'localhost' === strtolower( $host ) ) {
		return false;
	}
	// WordPress wp_http_validate_url blocks IPv4 loopback & RFC1918, but intentionally
	// does NOT block 169.254.0.0/16 or IPv6 ::1 — matching real WP core so
	// horsetools_url_is_safe_target() is genuinely exercised on those bypasses!
	if ( filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		$parts = array_map( 'intval', explode( '.', $host ) );
		if ( 127 === $parts[0] || 10 === $parts[0] || 0 === $parts[0] ) {
			return false;
		}
		if ( 172 === $parts[0] && $parts[1] >= 16 && $parts[1] <= 31 ) {
			return false;
		}
		if ( 192 === $parts[0] && 168 === $parts[1] ) {
			return false;
		}
	}
	return $url;
}

function ht_e2e_dispatch_http( $method, $url, $args, $safe ) {
	$GLOBALS['ht_e2e_state']['http_log'][] = array(
		'method' => $method,
		'url'    => (string) $url,
		'args'   => $args,
		'safe'   => (bool) $safe,
	);
	if ( $safe && ! wp_http_validate_url( $url ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' );
	}
	$routes = $GLOBALS['ht_e2e_state']['http_routes'];
	foreach ( $routes as $route ) {
		list( $matcher, $handler ) = $route;
		$matched = false;
		if ( is_callable( $matcher ) ) {
			$matched = (bool) call_user_func( $matcher, $url, $args, $method );
		} elseif ( is_string( $matcher ) ) {
			if ( strlen( $matcher ) >= 2 && '/' === $matcher[0] ) {
				$matched = ( 1 === @preg_match( $matcher, $url ) );
			} else {
				$matched = ( false !== strpos( $url, $matcher ) );
			}
		}
		if ( $matched ) {
			if ( is_callable( $handler ) ) {
				return call_user_func( $handler, $url, $args, $method );
			}
			return $handler;
		}
	}
	return new WP_Error( 'ht_e2e_unmocked_http', 'Unmocked HTTP request blocked in E2E: ' . $url );
}

function wp_remote_request( $url, $args = array() ) {
	$method = isset( $args['method'] ) ? strtoupper( $args['method'] ) : 'GET';
	return ht_e2e_dispatch_http( $method, $url, $args, false );
}

function wp_remote_get( $url, $args = array() ) {
	return ht_e2e_dispatch_http( 'GET', $url, $args, false );
}

function wp_remote_post( $url, $args = array() ) {
	return ht_e2e_dispatch_http( 'POST', $url, $args, false );
}

function wp_remote_head( $url, $args = array() ) {
	return ht_e2e_dispatch_http( 'HEAD', $url, $args, false );
}

function wp_safe_remote_get( $url, $args = array() ) {
	return ht_e2e_dispatch_http( 'GET', $url, $args, true );
}

function wp_safe_remote_post( $url, $args = array() ) {
	return ht_e2e_dispatch_http( 'POST', $url, $args, true );
}

function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) || ! is_array( $response ) ) {
		return '';
	}
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : '';
}

function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) || ! is_array( $response ) ) {
		return '';
	}
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function wp_remote_retrieve_headers( $response ) {
	if ( is_wp_error( $response ) || ! is_array( $response ) ) {
		return array();
	}
	return isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array();
}

function wp_remote_retrieve_header( $response, $header ) {
	$headers = wp_remote_retrieve_headers( $response );
	$target  = strtolower( (string) $header );
	foreach ( $headers as $k => $v ) {
		if ( strtolower( (string) $k ) === $target ) {
			return $v;
		}
	}
	return '';
}

function download_url( $url, $timeout = 300, $signature_verification = false ) {
	$resp = wp_safe_remote_get( $url, array( 'timeout' => $timeout ) );
	if ( is_wp_error( $resp ) ) {
		return $resp;
	}
	if ( 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
		return new WP_Error( 'http_404', 'Failed to download URL' );
	}
	$tmp = wp_tempnam( basename( (string) $url ) );
	file_put_contents( $tmp, wp_remote_retrieve_body( $resp ) );
	return $tmp;
}

/* =========================================================================
 * 11. Request Context & Conditionals
 * ========================================================================= */

function is_admin() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_admin']; }
function wp_doing_ajax() { return (bool) $GLOBALS['ht_e2e_state']['context']['doing_ajax']; }
function wp_doing_cron() { return (bool) $GLOBALS['ht_e2e_state']['context']['doing_cron']; }
function is_admin_bar_showing() { return (bool) $GLOBALS['ht_e2e_state']['context']['admin_bar_showing']; }
function is_ssl() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_ssl']; }
function is_singular( $post_types = '' ) { return (bool) $GLOBALS['ht_e2e_state']['context']['is_singular']; }
function is_page( $page = '' ) { return (bool) $GLOBALS['ht_e2e_state']['context']['is_page']; }
function is_front_page() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_front_page']; }
function is_category( $category = '' ) { return (bool) $GLOBALS['ht_e2e_state']['context']['is_category']; }
function is_tag( $tag = '' ) { return (bool) $GLOBALS['ht_e2e_state']['context']['is_tag']; }
function is_404() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_404']; }
function is_feed( $feeds = '' ) { return (bool) $GLOBALS['ht_e2e_state']['context']['is_feed']; }
function is_embed() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_embed']; }
function is_customize_preview() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_customize_preview']; }
function is_amp_endpoint() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_amp_endpoint']; }
function in_the_loop() { return (bool) $GLOBALS['ht_e2e_state']['context']['in_the_loop']; }
function is_main_query() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_main_query']; }
function post_password_required( $post = null ) {
	$p = get_post( $post );
	return $p ? '' !== $p->post_password : false;
}
function wp_is_mobile() { return (bool) $GLOBALS['ht_e2e_state']['context']['is_mobile']; }

/* =========================================================================
 * 12. Posts, Meta, Attachments, Terms, Comments
 * ========================================================================= */

function ht_e2e_match_meta_clause_on_map( array $meta_map, array $clause ) {
	if ( empty( $clause['key'] ) ) {
		return true;
	}
	$key     = (string) $clause['key'];
	$exists  = array_key_exists( $key, $meta_map );
	$val     = $exists ? $meta_map[ $key ] : '';
	$compare = isset( $clause['compare'] ) && '' !== trim( (string) $clause['compare'] )
		? strtoupper( trim( (string) $clause['compare'] ) )
		: ( array_key_exists( 'value', $clause ) ? '=' : 'EXISTS' );
	$target  = isset( $clause['value'] ) ? $clause['value'] : '';
	$type    = isset( $clause['type'] ) ? strtoupper( trim( (string) $clause['type'] ) ) : '';
	$is_num  = in_array( $type, array( 'NUMERIC', 'DECIMAL', 'SIGNED', 'UNSIGNED' ), true );

	if ( 'NOT EXISTS' === $compare ) {
		return ! $exists;
	}
	if ( 'EXISTS' === $compare ) {
		return $exists;
	}
	if ( ! $exists ) {
		return false;
	}

	if ( '=' === $compare || '!=' === $compare ) {
		if ( $is_num ) {
			$eq = ( (float) $val == (float) $target );
		} elseif ( is_scalar( $val ) && is_scalar( $target ) ) {
			$eq = ( (string) $val === (string) $target );
		} else {
			$eq = ( $val == $target );
		}
		return '=' === $compare ? $eq : ! $eq;
	}

	if ( in_array( $compare, array( '>', '>=', '<', '<=' ), true ) ) {
		if ( $is_num || ( is_numeric( $val ) && is_numeric( $target ) ) ) {
			$a = (float) $val;
			$b = (float) $target;
			if ( '>' === $compare ) { return $a > $b; }
			if ( '>=' === $compare ) { return $a >= $b; }
			if ( '<' === $compare ) { return $a < $b; }
			return $a <= $b;
		}
		$cmp = strcmp( (string) $val, (string) $target );
		if ( '>' === $compare ) { return $cmp > 0; }
		if ( '>=' === $compare ) { return $cmp >= 0; }
		if ( '<' === $compare ) { return $cmp < 0; }
		return $cmp <= 0;
	}

	if ( 'LIKE' === $compare || 'NOT LIKE' === $compare ) {
		$needle = (string) $target;
		if ( '' === $needle ) {
			return 'LIKE' === $compare;
		}
		$hit = ( false !== stripos( (string) $val, $needle ) );
		return 'LIKE' === $compare ? $hit : ! $hit;
	}

	if ( 'IN' === $compare || 'NOT IN' === $compare ) {
		$targets = is_array( $target ) ? $target : array_map( 'trim', explode( ',', (string) $target ) );
		if ( empty( $targets ) ) {
			return 'NOT IN' === $compare;
		}
		if ( $is_num ) {
			$in = in_array( (float) $val, array_map( 'floatval', $targets ), true );
		} else {
			$in = in_array( (string) $val, array_map( 'strval', $targets ), true );
		}
		return 'IN' === $compare ? $in : ! $in;
	}

	return true;
}

function ht_e2e_match_meta_map( array $meta_map, array $meta_query ) {
	$relation  = isset( $meta_query['relation'] ) ? strtoupper( trim( (string) $meta_query['relation'] ) ) : 'AND';
	$relation  = ( 'OR' === $relation ) ? 'OR' : 'AND';
	$evaluated = 0;

	foreach ( $meta_query as $key => $clause ) {
		if ( 'relation' === $key || ! is_array( $clause ) ) {
			continue;
		}
		if ( ! empty( $clause['key'] ) ) {
			$matched = ht_e2e_match_meta_clause_on_map( $meta_map, $clause );
		} else {
			$has_sub = false;
			foreach ( $clause as $sk => $sv ) {
				if ( 'relation' !== $sk && is_array( $sv ) ) {
					$has_sub = true;
					break;
				}
			}
			if ( ! $has_sub ) {
				continue;
			}
			$matched = ht_e2e_match_meta_map( $meta_map, $clause );
		}
		$evaluated++;
		if ( 'OR' === $relation && $matched ) {
			return true;
		}
		if ( 'AND' === $relation && ! $matched ) {
			return false;
		}
	}

	if ( 0 === $evaluated ) {
		return true;
	}
	return ( 'OR' === $relation ) ? false : true;
}

function ht_e2e_match_meta_query( $post_id, $meta_query ) {
	if ( ! is_array( $meta_query ) || empty( $meta_query ) ) {
		return true;
	}
	$pid      = (int) $post_id;
	$meta_map = isset( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] ) ? $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] : array();
	return ht_e2e_match_meta_map( $meta_map, $meta_query );
}

function ht_e2e_match_tax_clause( $post_id, array $clause ) {
	$taxonomy = (string) $clause['taxonomy'];
	$op       = isset( $clause['operator'] ) ? strtoupper( trim( (string) $clause['operator'] ) ) : 'IN';

	if ( 'EXISTS' === $op || 'NOT EXISTS' === $op ) {
		$any_terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		return 'EXISTS' === $op ? ! empty( $any_terms ) : empty( $any_terms );
	}

	$field     = isset( $clause['field'] ) ? strtolower( trim( (string) $clause['field'] ) ) : 'term_id';
	$raw_terms = isset( $clause['terms'] ) ? (array) $clause['terms'] : array();

	if ( 'slug' === $field ) {
		$have = array_map( 'strval', wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'slugs' ) ) );
		$want = array_map( 'strval', $raw_terms );
	} elseif ( 'name' === $field ) {
		$have = array_map( 'strval', wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) ) );
		$want = array_map( 'strval', $raw_terms );
	} elseif ( 'term_taxonomy_id' === $field ) {
		$objs = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'all' ) );
		if ( ! empty( $objs ) ) {
			$have = array();
			foreach ( $objs as $tobj ) {
				$have[] = isset( $tobj->term_taxonomy_id ) ? (int) $tobj->term_taxonomy_id : (int) $tobj->term_id;
			}
		} else {
			$have = array_map( 'intval', wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) ) );
		}
		$want = array_map( 'intval', $raw_terms );
	} else {
		$have = array_map( 'intval', wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) ) );
		$want = array_map( 'intval', $raw_terms );
	}

	if ( 'NOT IN' === $op ) {
		return empty( array_intersect( $have, $want ) );
	}
	if ( 'AND' === $op ) {
		return ! empty( $want ) && 0 === count( array_diff( $want, $have ) );
	}
	// Default: 'IN'
	return ! empty( array_intersect( $have, $want ) );
}

function ht_e2e_match_tax_query( $post_id, $tax_query ) {
	if ( ! is_array( $tax_query ) || empty( $tax_query ) ) {
		return true;
	}
	$relation  = isset( $tax_query['relation'] ) ? strtoupper( trim( (string) $tax_query['relation'] ) ) : 'AND';
	$relation  = ( 'OR' === $relation ) ? 'OR' : 'AND';
	$evaluated = 0;

	foreach ( $tax_query as $key => $clause ) {
		if ( 'relation' === $key || ! is_array( $clause ) ) {
			continue;
		}
		if ( ! empty( $clause['taxonomy'] ) ) {
			$matched = ht_e2e_match_tax_clause( $post_id, $clause );
		} else {
			$has_sub = false;
			foreach ( $clause as $sk => $sv ) {
				if ( 'relation' !== $sk && is_array( $sv ) ) {
					$has_sub = true;
					break;
				}
			}
			if ( ! $has_sub ) {
				continue;
			}
			$matched = ht_e2e_match_tax_query( $post_id, $clause );
		}
		$evaluated++;
		if ( 'OR' === $relation && $matched ) {
			return true;
		}
		if ( 'AND' === $relation && ! $matched ) {
			return false;
		}
	}

	if ( 0 === $evaluated ) {
		return true;
	}
	return ( 'OR' === $relation ) ? false : true;
}

function get_post( $post = null, $output = OBJECT, $filter = 'raw' ) {
	if ( $post instanceof WP_Post ) {
		$p = $post;
	} elseif ( null === $post ) {
		$p = isset( $GLOBALS['post'] ) && ( $GLOBALS['post'] instanceof WP_Post ) ? $GLOBALS['post'] : null;
	} else {
		$id = (int) $post;
		$p  = isset( $GLOBALS['ht_e2e_state']['posts'][ $id ] ) ? $GLOBALS['ht_e2e_state']['posts'][ $id ] : null;
	}
	if ( ! $p ) {
		return null;
	}
	if ( ARRAY_A === $output ) {
		return $p->to_array();
	}
	if ( ARRAY_N === $output ) {
		return array_values( $p->to_array() );
	}
	return $p;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$data = (array) $postarr;
	$id   = ! empty( $data['ID'] ) ? (int) $data['ID'] : 0;
	$is_update = ( $id > 0 && isset( $GLOBALS['ht_e2e_state']['posts'][ $id ] ) );
	$before    = $is_update ? clone $GLOBALS['ht_e2e_state']['posts'][ $id ] : null;

	if ( ! $is_update ) {
		if ( $id <= 0 ) {
			$id = $GLOBALS['ht_e2e_state']['next_post_id']++;
		} else {
			$GLOBALS['ht_e2e_state']['next_post_id'] = max( $GLOBALS['ht_e2e_state']['next_post_id'], $id + 1 );
		}
		$p = new WP_Post( array( 'ID' => $id ) );
	} else {
		$p = $GLOBALS['ht_e2e_state']['posts'][ $id ];
	}

	foreach ( $data as $k => $v ) {
		if ( 'meta_input' !== $k && 'tax_input' !== $k ) {
			$p->$k = $v;
		}
	}
	$p->ID = $id;
	if ( '' === $p->post_name && '' !== $p->post_title ) {
		$p->post_name = sanitize_title( $p->post_title );
	}
	if ( '' === $p->guid ) {
		$p->guid = home_url( '/?p=' . $id );
	}
	$GLOBALS['ht_e2e_state']['posts'][ $id ] = $p;
	if ( ! empty( $data['meta_input'] ) && is_array( $data['meta_input'] ) ) {
		foreach ( $data['meta_input'] as $mk => $mv ) {
			update_post_meta( $id, $mk, $mv );
		}
	}
	if ( $is_update && $before ) {
		do_action( 'post_updated', $id, $p, $before );
	}
	do_action( 'save_post', $id, $p, $is_update );
	do_action( 'save_post_' . $p->post_type, $id, $p, $is_update );
	return $id;
}

function wp_update_post( $postarr = array(), $wp_error = false ) {
	return wp_insert_post( $postarr, $wp_error );
}

function wp_delete_post( $postid = 0, $force_delete = false ) {
	$id = (int) $postid;
	if ( ! isset( $GLOBALS['ht_e2e_state']['posts'][ $id ] ) ) {
		return false;
	}
	$post = $GLOBALS['ht_e2e_state']['posts'][ $id ];
	if ( ! $force_delete && 'trash' !== $post->post_status && in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		$post->post_status = 'trash';
		return $post;
	}
	do_action( 'before_delete_post', $id, $post );
	unset( $GLOBALS['ht_e2e_state']['posts'][ $id ], $GLOBALS['ht_e2e_state']['post_meta'][ $id ] );
	do_action( 'deleted_post', $id, $post );
	return $post;
}

function get_posts( $args = null ) {
	$defaults = array(
		'numberposts'      => 5,
		'post_type'        => 'post',
		'post_status'      => 'publish',
		'suppress_filters' => true,
	);
	$parsed = wp_parse_args( $args, $defaults );
	if ( isset( $parsed['numberposts'] ) && ! isset( $parsed['posts_per_page'] ) ) {
		$parsed['posts_per_page'] = $parsed['numberposts'];
	}
	$q = new WP_Query( $parsed );
	return $q->posts;
}

function get_pages( $args = array() ) {
	$args = wp_parse_args( $args, array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1 ) );
	return get_posts( $args );
}

function get_page_by_path( $page_path, $output = OBJECT, $post_type = 'page' ) {
	$slug  = trim( (string) $page_path, '/' );
	$types = (array) $post_type;
	foreach ( $GLOBALS['ht_e2e_state']['posts'] as $p ) {
		if ( in_array( $p->post_type, $types, true ) && $p->post_name === $slug ) {
			return get_post( $p, $output );
		}
	}
	return null;
}

function get_post_field( $field, $post = null, $context = 'display' ) {
	$p = get_post( $post );
	return ( $p && isset( $p->$field ) ) ? $p->$field : '';
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	$pid  = (int) $post_id;
	$meta = isset( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] ) ? $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] : array();
	if ( '' === $key ) {
		$wrapped = array();
		foreach ( $meta as $k => $v ) {
			$wrapped[ $k ] = array( $v );
		}
		return $wrapped;
	}
	if ( ! array_key_exists( $key, $meta ) ) {
		return $single ? '' : array();
	}
	return $single ? $meta[ $key ] : array( $meta[ $key ] );
}

function update_post_meta( $post_id, $meta_key, $meta_value, $prev_value = '' ) {
	$pid = (int) $post_id;
	$GLOBALS['ht_e2e_state']['post_meta'][ $pid ][ $meta_key ] = $meta_value;
	return true;
}

function delete_post_meta( $post_id, $meta_key, $meta_value = '' ) {
	$pid = (int) $post_id;
	unset( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ][ $meta_key ] );
	return true;
}

function get_post_custom_keys( $post_id = 0 ) {
	$pid = $post_id ? (int) $post_id : get_the_ID();
	return isset( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] )
		? array_keys( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ] )
		: null;
}

function get_post_custom_values( $key = '', $post_id = 0 ) {
	$pid = $post_id ? (int) $post_id : get_the_ID();
	if ( isset( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ][ $key ] ) ) {
		return array( $GLOBALS['ht_e2e_state']['post_meta'][ $pid ][ $key ] );
	}
	return null;
}

function get_post_modified_time( $format = 'U', $gmt = false, $post = null, $translate = false ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return false;
	}
	$ts = strtotime( $gmt ? $p->post_modified_gmt : $p->post_modified );
	return 'U' === $format ? $ts : date( $format, $ts );
}

function get_post_status( $post = null ) {
	$p = get_post( $post );
	return $p ? $p->post_status : false;
}

function get_post_type( $post = null ) {
	$p = get_post( $post );
	return $p ? $p->post_type : false;
}

function get_post_type_object( $post_type ) {
	return isset( $GLOBALS['ht_e2e_state']['post_types'][ $post_type ] ) ? $GLOBALS['ht_e2e_state']['post_types'][ $post_type ] : null;
}

function get_post_types( $args = array(), $output = 'names', $operator = 'and' ) {
	$all = $GLOBALS['ht_e2e_state']['post_types'];
	$res = array();
	foreach ( $all as $name => $obj ) {
		if ( isset( $args['public'] ) && (bool) $obj->public !== (bool) $args['public'] ) {
			continue;
		}
		$res[ $name ] = ( 'objects' === $output ) ? $obj : $name;
	}
	return $res;
}

function post_type_exists( $post_type ) {
	return isset( $GLOBALS['ht_e2e_state']['post_types'][ $post_type ] );
}

function post_type_supports( $post_type, $feature ) {
	$obj = get_post_type_object( $post_type );
	return $obj && ! empty( $obj->supports ) && in_array( $feature, (array) $obj->supports, true );
}

function register_post_type( $post_type, $args = array() ) {
	$args = wp_parse_args( $args, array( 'public' => false, 'label' => $post_type, 'supports' => array( 'title', 'editor' ) ) );
	$args['name'] = $post_type;
	$GLOBALS['ht_e2e_state']['post_types'][ $post_type ] = (object) $args;
	return $GLOBALS['ht_e2e_state']['post_types'][ $post_type ];
}

function get_the_ID() {
	if ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
		return (int) $GLOBALS['post']->ID;
	}
	return (int) $GLOBALS['ht_e2e_state']['context']['current_post_id'];
}

function get_the_title( $post = 0 ) {
	$p = get_post( $post ? $post : null );
	return $p ? apply_filters( 'the_title', $p->post_title, $p->ID ) : '';
}

function get_the_date( $format = '', $post = null ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return '';
	}
	$fmt = '' !== $format ? $format : get_option( 'date_format', 'Y-m-d' );
	return date( $fmt, strtotime( $p->post_date ) );
}

function get_the_excerpt( $post = null ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return '';
	}
	$ex = '' !== $p->post_excerpt ? $p->post_excerpt : wp_trim_words( $p->post_content, 55 );
	return apply_filters( 'get_the_excerpt', $ex, $p );
}

function get_the_author_meta( $field = '', $user_id = false ) {
	$uid = $user_id ? (int) $user_id : ( $GLOBALS['post'] ? (int) $GLOBALS['post']->post_author : get_current_user_id() );
	$u   = get_userdata( $uid );
	if ( ! $u ) {
		return '';
	}
	return isset( $u->$field ) ? (string) $u->$field : (string) get_user_meta( $uid, $field, true );
}

function get_permalink( $post = 0, $leavename = false ) {
	$p = get_post( $post ? $post : null );
	if ( ! $p ) {
		return false;
	}
	$slug = '' !== $p->post_name ? $p->post_name : 'post-' . $p->ID;
	$url  = home_url( '/' . $slug . '/' );
	return apply_filters( 'post_link', $url, $p, $leavename );
}

function get_edit_post_link( $id = 0, $context = 'display' ) {
	$p = get_post( $id ? $id : null );
	return $p ? admin_url( 'post.php?post=' . $p->ID . '&action=edit' ) : null;
}

function get_queried_object_id() {
	return get_the_ID();
}

function _draft_or_post_title( $post = 0 ) {
	$title = get_the_title( $post );
	return '' !== $title ? $title : __( '(no title)' );
}

function clean_post_cache( $post ) {}

function wp_is_post_autosave( $post ) {
	$p = get_post( $post );
	return ( $p && 'revision' === $p->post_type && false !== strpos( $p->post_name, 'autosave' ) ) ? (int) $p->ID : false;
}

function wp_is_post_revision( $post ) {
	$p = get_post( $post );
	return ( $p && 'revision' === $p->post_type ) ? (int) $p->ID : false;
}

function wp_count_posts( $type = 'post', $perm = '' ) {
	$counts = array( 'publish' => 0, 'draft' => 0, 'trash' => 0, 'auto-draft' => 0, 'private' => 0, 'pending' => 0 );
	foreach ( $GLOBALS['ht_e2e_state']['posts'] as $p ) {
		if ( $p->post_type === $type ) {
			$st = $p->post_status;
			$counts[ $st ] = isset( $counts[ $st ] ) ? $counts[ $st ] + 1 : 1;
		}
	}
	return (object) $counts;
}

function wp_reset_postdata() {
	$GLOBALS['post'] = null;
}

function wp_trim_words( $text, $num_words = 55, $more = null ) {
	if ( null === $more ) {
		$more = '&hellip;';
	}
	$text  = wp_strip_all_tags( $text );
	$words = preg_split( "/[\n\r\t ]+/", $text, $num_words + 1, PREG_SPLIT_NO_EMPTY );
	if ( count( $words ) > $num_words ) {
		array_pop( $words );
		return implode( ' ', $words ) . $more;
	}
	return implode( ' ', $words );
}

function register_taxonomy( $taxonomy, $object_type, $args = array() ) {
	$GLOBALS['ht_e2e_state']['taxonomies'][ $taxonomy ] = (object) array(
		'name'        => $taxonomy,
		'object_type' => (array) $object_type,
		'args'        => $args,
	);
}

function get_terms( $args = array(), $deprecated = '' ) {
	$args = wp_parse_args( $args, array( 'taxonomy' => '', 'fields' => 'all' ) );
	$taxs = (array) $args['taxonomy'];
	$out  = array();
	foreach ( $GLOBALS['ht_e2e_state']['terms'] as $tid => $term ) {
		if ( ! empty( $taxs[0] ) && isset( $term->taxonomy ) && ! in_array( $term->taxonomy, $taxs, true ) ) {
			continue;
		}
		if ( 'ids' === $args['fields'] ) {
			$out[] = (int) $term->term_id;
		} elseif ( 'names' === $args['fields'] ) {
			$out[] = $term->name;
		} else {
			$out[] = $term;
		}
	}
	return $out;
}

function get_term_link( $term, $taxonomy = '' ) {
	if ( is_object( $term ) ) {
		$slug = $term->slug;
		$tax  = isset( $term->taxonomy ) ? $term->taxonomy : $taxonomy;
	} else {
		$slug = sanitize_title( (string) $term );
		$tax  = $taxonomy ? $taxonomy : 'category';
	}
	return home_url( '/' . $tax . '/' . $slug . '/' );
}

function get_the_terms( $post, $taxonomy ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return false;
	}
	$tids = isset( $GLOBALS['ht_e2e_state']['object_terms'][ $p->ID ][ $taxonomy ] )
		? $GLOBALS['ht_e2e_state']['object_terms'][ $p->ID ][ $taxonomy ]
		: array();
	if ( empty( $tids ) ) {
		return false;
	}
	$out = array();
	foreach ( $tids as $tid ) {
		if ( isset( $GLOBALS['ht_e2e_state']['terms'][ $tid ] ) ) {
			$out[] = $GLOBALS['ht_e2e_state']['terms'][ $tid ];
		}
	}
	return empty( $out ) ? false : $out;
}

function get_object_taxonomies( $object, $output = 'names' ) {
	$type = is_object( $object ) ? $object->post_type : (string) $object;
	$out  = array();
	foreach ( $GLOBALS['ht_e2e_state']['taxonomies'] as $tax => $obj ) {
		if ( in_array( $type, (array) $obj->object_type, true ) ) {
			$out[] = ( 'objects' === $output ) ? $obj : $tax;
		}
	}
	return $out;
}

function is_object_in_taxonomy( $object_type, $taxonomy ) {
	return in_array( $taxonomy, get_object_taxonomies( $object_type ), true );
}

function wp_get_post_categories( $post_id = 0, $args = array() ) {
	return wp_get_object_terms( $post_id, 'category', wp_parse_args( $args, array( 'fields' => 'ids' ) ) );
}

function wp_get_post_terms( $post_id = 0, $taxonomy = 'post_tag', $args = array() ) {
	return wp_get_object_terms( $post_id, $taxonomy, $args );
}

function wp_get_object_terms( $object_ids, $taxonomies, $args = array() ) {
	$args = wp_parse_args( $args, array( 'fields' => 'all' ) );
	$out  = array();
	foreach ( (array) $object_ids as $oid ) {
		foreach ( (array) $taxonomies as $tax ) {
			$tids = isset( $GLOBALS['ht_e2e_state']['object_terms'][ (int) $oid ][ $tax ] )
				? $GLOBALS['ht_e2e_state']['object_terms'][ (int) $oid ][ $tax ]
				: array();
			foreach ( $tids as $tid ) {
				if ( 'ids' === $args['fields'] ) {
					$out[] = (int) $tid;
				} elseif ( isset( $GLOBALS['ht_e2e_state']['terms'][ $tid ] ) ) {
					$term  = $GLOBALS['ht_e2e_state']['terms'][ $tid ];
					$out[] = ( 'names' === $args['fields'] ) ? $term->name : ( ( 'slugs' === $args['fields'] ) ? $term->slug : $term );
				}
			}
		}
	}
	return $out;
}

function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) {
	$oid  = (int) $object_id;
	$tids = array();
	foreach ( (array) $terms as $t ) {
		if ( is_int( $t ) ) {
			$tids[] = $t;
		} else {
			$name  = (string) $t;
			$found = null;
			foreach ( $GLOBALS['ht_e2e_state']['terms'] as $tid => $tobj ) {
				if ( $tobj->taxonomy === $taxonomy && ( $tobj->name === $name || $tobj->slug === $name ) ) {
					$found = (int) $tid;
					break;
				}
			}
			if ( null === $found ) {
				$found = $GLOBALS['ht_e2e_state']['next_term_id']++;
				$GLOBALS['ht_e2e_state']['terms'][ $found ] = (object) array(
					'term_id'          => $found,
					'term_taxonomy_id' => $found,
					'name'             => $name,
					'slug'             => sanitize_title( $name ),
					'taxonomy'         => $taxonomy,
				);
				$GLOBALS['ht_e2e_state']['term_taxonomy'][ $found ] = (object) array(
					'term_taxonomy_id' => $found,
					'term_id'          => $found,
					'taxonomy'         => $taxonomy,
				);
			}
			$tids[] = $found;
		}
	}
	if ( $append && ! empty( $GLOBALS['ht_e2e_state']['object_terms'][ $oid ][ $taxonomy ] ) ) {
		$tids = array_values( array_unique( array_merge( $GLOBALS['ht_e2e_state']['object_terms'][ $oid ][ $taxonomy ], $tids ) ) );
	}
	$GLOBALS['ht_e2e_state']['object_terms'][ $oid ][ $taxonomy ] = $tids;
	return $tids;
}

function wp_count_terms( $args = array(), $deprecated = '' ) {
	if ( is_string( $args ) ) {
		$args = array( 'taxonomy' => $args );
	}
	return count( get_terms( $args ) );
}

function wp_list_pluck( $input_list, $field, $index_key = null ) {
	$out = array();
	foreach ( (array) $input_list as $key => $value ) {
		$val = is_object( $value ) ? $value->$field : $value[ $field ];
		if ( null === $index_key ) {
			$out[] = $val;
		} else {
			$idx = is_object( $value ) ? $value->$index_key : $value[ $index_key ];
			$out[ $idx ] = $val;
		}
	}
	return $out;
}

function get_attached_file( $attachment_id, $unfiltered = false ) {
	$rel = get_post_meta( (int) $attachment_id, '_wp_attached_file', true );
	if ( '' === $rel ) {
		return false;
	}
	if ( 0 === strpos( $rel, '/' ) || preg_match( '/^[a-zA-Z]:[\/\\\\]/', $rel ) ) {
		return $rel;
	}
	$up = wp_upload_dir();
	return trailingslashit( $up['basedir'] ) . ltrim( $rel, '/' );
}

function get_attached_media( $type, $post = 0 ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return array();
	}
	$out = array();
	foreach ( $GLOBALS['ht_e2e_state']['posts'] as $child ) {
		if ( 'attachment' === $child->post_type && (int) $child->post_parent === (int) $p->ID ) {
			if ( '' === $type || 0 === strpos( $child->post_mime_type, $type ) ) {
				$out[ $child->ID ] = $child;
			}
		}
	}
	return $out;
}

function get_post_thumbnail_id( $post = null ) {
	$p = get_post( $post );
	return $p ? (int) get_post_meta( $p->ID, '_thumbnail_id', true ) : 0;
}

function has_post_thumbnail( $post = null ) {
	return get_post_thumbnail_id( $post ) > 0;
}

function set_post_thumbnail( $post, $thumbnail_id ) {
	$p = get_post( $post );
	return $p ? update_post_meta( $p->ID, '_thumbnail_id', (int) $thumbnail_id ) : false;
}

function get_the_post_thumbnail_url( $post = null, $size = 'post-thumbnail' ) {
	$tid = get_post_thumbnail_id( $post );
	return $tid ? wp_get_attachment_url( $tid ) : false;
}

function get_the_post_thumbnail( $post = null, $size = 'post-thumbnail', $attr = '' ) {
	$url = get_the_post_thumbnail_url( $post, $size );
	return $url ? '<img src="' . esc_url( $url ) . '" alt="" />' : '';
}

function wp_get_attachment_url( $attachment_id = 0 ) {
	$rel = get_post_meta( (int) $attachment_id, '_wp_attached_file', true );
	if ( '' !== $rel ) {
		$up = wp_upload_dir();
		return trailingslashit( $up['baseurl'] ) . ltrim( $rel, '/' );
	}
	$p = get_post( (int) $attachment_id );
	return $p ? $p->guid : false;
}

function wp_get_attachment_metadata( $attachment_id = 0, $unfiltered = false ) {
	return get_post_meta( (int) $attachment_id, '_wp_attachment_metadata', true );
}

function wp_update_attachment_metadata( $attachment_id, $data ) {
	return update_post_meta( (int) $attachment_id, '_wp_attachment_metadata', $data );
}

function wp_get_attachment_image_src( $attachment_id, $size = 'thumbnail', $icon = false ) {
	$url = wp_get_attachment_url( $attachment_id );
	if ( ! $url ) {
		return false;
	}
	$meta = wp_get_attachment_metadata( $attachment_id );
	$w    = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 800;
	$h    = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 600;
	return array( $url, $w, $h, false );
}

function wp_insert_attachment( $args, $file = false, $parent = 0, $wp_error = false ) {
	$data = wp_parse_args(
		$args,
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_parent'    => (int) $parent,
			'post_mime_type' => 'image/png',
		)
	);
	$id = wp_insert_post( $data, $wp_error );
	if ( $file ) {
		update_post_meta( $id, '_wp_attached_file', _wp_relative_upload_path( (string) $file ) );
	}
	return $id;
}

function wp_generate_attachment_metadata( $attachment_id, $file ) {
	$w    = 0;
	$h    = 0;
	$info = @getimagesize( $file );
	if ( is_array( $info ) ) {
		$w = (int) $info[0];
		$h = (int) $info[1];
	}
	return array(
		'width'  => $w,
		'height' => $h,
		'file'   => _wp_relative_upload_path( $file ),
		'sizes'  => array(),
	);
}

function wp_delete_attachment( $post_id, $force_delete = false ) {
	$file = get_attached_file( $post_id );
	if ( $file && file_exists( $file ) ) {
		@unlink( $file );
	}
	return wp_delete_post( $post_id, true );
}

function attachment_url_to_postid( $url ) {
	$up   = wp_upload_dir();
	$base = trailingslashit( $up['baseurl'] );
	$rel  = ( 0 === strpos( $url, $base ) ) ? substr( $url, strlen( $base ) ) : '';
	foreach ( $GLOBALS['ht_e2e_state']['posts'] as $p ) {
		if ( 'attachment' === $p->post_type ) {
			if ( $p->guid === $url || ( '' !== $rel && get_post_meta( $p->ID, '_wp_attached_file', true ) === $rel ) ) {
				return (int) $p->ID;
			}
		}
	}
	return 0;
}

function _wp_relative_upload_path( $path ) {
	$up   = wp_upload_dir();
	$base = trailingslashit( str_replace( '\\', '/', $up['basedir'] ) );
	$norm = str_replace( '\\', '/', (string) $path );
	if ( 0 === strpos( $norm, $base ) ) {
		return substr( $norm, strlen( $base ) );
	}
	return ltrim( $norm, '/' );
}

function get_intermediate_image_sizes() {
	global $_wp_additional_image_sizes;
	$defaults = array( 'thumbnail', 'medium', 'medium_large', 'large' );
	if ( is_array( $_wp_additional_image_sizes ) && ! empty( $_wp_additional_image_sizes ) ) {
		return array_merge( $defaults, array_keys( $_wp_additional_image_sizes ) );
	}
	return $defaults;
}

function get_comment( $comment = null, $output = OBJECT ) {
	$id = is_object( $comment ) ? (int) $comment->comment_ID : (int) $comment;
	return isset( $GLOBALS['ht_e2e_state']['comments'][ $id ] ) ? $GLOBALS['ht_e2e_state']['comments'][ $id ] : null;
}

function get_comments( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'status'  => 'all',
			'post_id' => 0,
			'fields'  => '',
			'number'  => 0,
			'offset'  => 0,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'count'   => false,
		)
	);

	$map_status = function ( $s ) {
		$s = strtolower( trim( (string) $s ) );
		if ( 'hold' === $s ) {
			return '0';
		}
		if ( 'approve' === $s ) {
			return '1';
		}
		return $s;
	};

	$raw_status = $args['status'];
	$statuses   = array();
	$match_all  = false;
	if ( is_array( $raw_status ) ) {
		foreach ( $raw_status as $st ) {
			$norm = $map_status( $st );
			if ( 'all' === $norm || 'any' === $norm || '' === $norm ) {
				$match_all = true;
				break;
			}
			$statuses[] = $norm;
		}
	} else {
		$str_status = trim( (string) $raw_status );
		if ( '' === $str_status || 'all' === strtolower( $str_status ) || 'any' === strtolower( $str_status ) ) {
			$match_all = true;
		} else {
			foreach ( explode( ',', $str_status ) as $st ) {
				$norm = $map_status( $st );
				if ( 'all' === $norm || 'any' === $norm ) {
					$match_all = true;
					break;
				}
				if ( '' !== $norm ) {
					$statuses[] = $norm;
				}
			}
		}
	}

	$out = array();
	foreach ( $GLOBALS['ht_e2e_state']['comments'] as $c ) {
		if ( ! empty( $args['post_id'] ) && (int) $c->comment_post_ID !== (int) $args['post_id'] ) {
			continue;
		}
		if ( ! $match_all && ! in_array( strtolower( (string) $c->comment_approved ), $statuses, true ) ) {
			continue;
		}
		$out[] = $c;
	}

	$orderby = strtolower( (string) $args['orderby'] );
	$order   = ( 'ASC' === strtoupper( (string) $args['order'] ) ) ? 1 : -1;
	if ( in_array( $orderby, array( 'comment_id', 'id', 'comment_post_id' ), true ) ) {
		$prop = ( 'comment_post_id' === $orderby ) ? 'comment_post_ID' : 'comment_ID';
		usort(
			$out,
			function ( $a, $b ) use ( $prop, $order ) {
				$va = isset( $a->$prop ) ? (int) $a->$prop : 0;
				$vb = isset( $b->$prop ) ? (int) $b->$prop : 0;
				return ( $va <=> $vb ) * $order;
			}
		);
	} elseif ( 'comment_date' === $orderby || 'comment_date_gmt' === $orderby ) {
		usort(
			$out,
			function ( $a, $b ) use ( $orderby, $order ) {
				$da = isset( $a->$orderby ) ? (string) $a->$orderby : ( isset( $a->comment_date ) ? (string) $a->comment_date : '' );
				$db = isset( $b->$orderby ) ? (string) $b->$orderby : ( isset( $b->comment_date ) ? (string) $b->comment_date : '' );
				if ( $da === $db ) {
					return ( (int) $a->comment_ID <=> (int) $b->comment_ID ) * $order;
				}
				return strcmp( $da, $db ) * $order;
			}
		);
	}

	if ( ! empty( $args['count'] ) ) {
		return count( $out );
	}

	$offset = max( 0, (int) $args['offset'] );
	$number = (int) $args['number'];
	if ( $offset > 0 || $number > 0 ) {
		$out = array_slice( $out, $offset, $number > 0 ? $number : null );
	}

	if ( 'ids' === strtolower( (string) $args['fields'] ) ) {
		return array_map(
			function ( $c ) {
				return (int) $c->comment_ID;
			},
			$out
		);
	}

	return array_values( $out );
}

function get_comment_link( $comment = null, $args = array() ) {
	$c = get_comment( $comment );
	return $c ? home_url( '/?p=' . $c->comment_post_ID . '#comment-' . $c->comment_ID ) : home_url( '/' );
}

function wp_count_comments( $post_id = 0 ) {
	$c = array( 'approved' => 0, 'moderated' => 0, 'spam' => 0, 'trash' => 0, 'total_comments' => 0 );
	foreach ( $GLOBALS['ht_e2e_state']['comments'] as $cm ) {
		if ( $post_id && (int) $cm->comment_post_ID !== (int) $post_id ) {
			continue;
		}
		$c['total_comments']++;
		if ( '1' === (string) $cm->comment_approved ) { $c['approved']++; }
		elseif ( 'spam' === $cm->comment_approved ) { $c['spam']++; }
		elseif ( 'trash' === $cm->comment_approved ) { $c['trash']++; }
		else { $c['moderated']++; }
	}
	return (object) $c;
}

function wp_delete_comment( $comment_id, $force_delete = false ) {
	$id = (int) $comment_id;
	if ( ! isset( $GLOBALS['ht_e2e_state']['comments'][ $id ] ) ) {
		return false;
	}
	unset( $GLOBALS['ht_e2e_state']['comments'][ $id ] );
	return true;
}

/* =========================================================================
 * 13. Admin UI, Menus, Enqueue, URLs, Filesystem, Plugins, Themes, i18n
 * ========================================================================= */

function register_setting( $option_group, $option_name, $args = array() ) {
	$cb = null;
	if ( is_callable( $args ) ) {
		$cb = $args;
	} elseif ( is_array( $args ) && isset( $args['sanitize_callback'] ) ) {
		$cb = $args['sanitize_callback'];
	}
	$GLOBALS['ht_e2e_state']['registered_settings'][ $option_name ] = $cb;
}

function settings_fields( $option_group ) {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( $option_group ) . '" />';
	echo '<input type="hidden" name="action" value="update" />';
	wp_nonce_field( $option_group . '-options' );
}

function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon_url = '', $position = null ) {
	$GLOBALS['menu'][] = array( $menu_title, $capability, $menu_slug, $page_title, 'menu-top', $menu_slug, $icon_url );
	$GLOBALS['ht_e2e_state']['menus']['menu'][ $menu_slug ] = array(
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'menu_slug'  => $menu_slug,
		'callback'   => $callback,
	);
	return 'toplevel_page_' . $menu_slug;
}

function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '', $position = null ) {
	$GLOBALS['submenu'][ $parent_slug ][] = array( $menu_title, $capability, $menu_slug, $page_title );
	$GLOBALS['ht_e2e_state']['menus']['submenu'][ $parent_slug ][ $menu_slug ] = array(
		'page_title' => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'menu_slug'  => $menu_slug,
		'callback'   => $callback,
	);
	return $parent_slug . '_page_' . $menu_slug;
}

function remove_menu_page( $menu_slug ) {
	foreach ( $GLOBALS['menu'] as $idx => $item ) {
		if ( isset( $item[2] ) && $item[2] === $menu_slug ) {
			unset( $GLOBALS['menu'][ $idx ] );
			return $item;
		}
	}
	return false;
}

function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null ) {
	$GLOBALS['ht_e2e_state']['menus']['meta_boxes'][ $id ] = compact( 'id', 'title', 'callback', 'screen', 'context', 'priority' );
}

function remove_meta_box( $id, $screen, $context ) {
	$GLOBALS['ht_e2e_state']['menus']['meta_boxes_removed'][] = compact( 'id', 'screen', 'context' );
}

function wp_add_dashboard_widget( $widget_id, $widget_name, $callback, $control_callback = null, $callback_args = null, $context = 'normal', $priority = 'core' ) {
	$GLOBALS['ht_e2e_state']['menus']['dashboard_widgets'][ $widget_id ] = compact( 'widget_id', 'widget_name', 'callback' );
}

function get_current_screen() {
	return $GLOBALS['current_screen'];
}

function checked( $checked, $current = true, $echo = true ) {
	$result = ( (string) $checked === (string) $current ) ? " checked='checked'" : '';
	if ( $echo ) { echo $result; }
	return $result;
}

function selected( $selected, $current = true, $echo = true ) {
	$result = ( (string) $selected === (string) $current ) ? " selected='selected'" : '';
	if ( $echo ) { echo $result; }
	return $result;
}

function wp_editor( $content, $editor_id, $settings = array() ) {
	echo '<textarea id="' . esc_attr( $editor_id ) . '" name="' . esc_attr( isset( $settings['textarea_name'] ) ? $settings['textarea_name'] : $editor_id ) . '">' . esc_textarea( $content ) . '</textarea>';
}

function wp_admin_css_color( $key, $name, $url, $colors = array(), $icons = array() ) {
	$GLOBALS['ht_e2e_state']['menus']['admin_color_schemes'][ $key ] = compact( 'key', 'name', 'url', 'colors', 'icons' );
}

function wp_register_script( $handle, $src, $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['ht_e2e_state']['enqueued']['registered_scripts'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
	wp_scripts()->add( $handle, $src, $deps, $ver, $in_footer );
	return true;
}

function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	if ( '' !== $src ) {
		wp_register_script( $handle, $src, $deps, $ver, $in_footer );
	}
	$GLOBALS['ht_e2e_state']['enqueued']['scripts'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
	wp_scripts()->enqueue( $handle );
}

function wp_register_style( $handle, $src, $deps = array(), $ver = false, $media = 'all' ) {
	$GLOBALS['ht_e2e_state']['enqueued']['registered_styles'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'media' );
	$GLOBALS['wp_styles']->add( $handle, $src, $deps, $ver, $media );
	return true;
}

function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {
	if ( '' !== $src ) {
		wp_register_style( $handle, $src, $deps, $ver, $media );
	}
	$GLOBALS['ht_e2e_state']['enqueued']['styles'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'media' );
	$GLOBALS['wp_styles']->enqueue( $handle );
}

function wp_localize_script( $handle, $object_name, $l10n ) {
	$GLOBALS['ht_e2e_state']['enqueued']['localized'][ $handle ][ $object_name ] = $l10n;
	return true;
}

function wp_add_inline_script( $handle, $data, $position = 'after' ) {
	$GLOBALS['ht_e2e_state']['enqueued']['inline_scripts'][ $handle ][ $position ][] = $data;
	return wp_scripts()->add_inline_script( $handle, $data, $position );
}

function wp_add_inline_style( $handle, $data ) {
	$GLOBALS['ht_e2e_state']['enqueued']['inline_styles'][ $handle ][] = $data;
	return true;
}

function wp_deregister_script( $handle ) {
	unset( $GLOBALS['ht_e2e_state']['enqueued']['registered_scripts'][ $handle ] );
	$GLOBALS['ht_e2e_state']['enqueued']['deregistered_scripts'][] = $handle;
}

function wp_dequeue_style( $handle ) {
	unset( $GLOBALS['ht_e2e_state']['enqueued']['styles'][ $handle ] );
	$GLOBALS['ht_e2e_state']['enqueued']['dequeued_styles'][] = $handle;
}

function wp_style_is( $handle, $list = 'enqueued' ) {
	if ( 'enqueued' === $list ) {
		return isset( $GLOBALS['ht_e2e_state']['enqueued']['styles'][ $handle ] );
	}
	return isset( $GLOBALS['ht_e2e_state']['enqueued']['registered_styles'][ $handle ] );
}

function wp_scripts() {
	if ( ! isset( $GLOBALS['wp_scripts'] ) || ! ( $GLOBALS['wp_scripts'] instanceof WP_Scripts ) ) {
		$GLOBALS['wp_scripts'] = new WP_Scripts();
	}
	return $GLOBALS['wp_scripts'];
}

function wp_enqueue_media( $args = array() ) {}
function wp_enqueue_editor() {}
function wp_nav_menu( $args = array() ) { return ''; }
function register_nav_menus( $locations = array() ) {
	foreach ( (array) $locations as $k => $v ) {
		$GLOBALS['ht_e2e_state']['menus']['nav_menus'][ $k ] = $v;
	}
}

function home_url( $path = '', $scheme = null ) {
	$base = untrailingslashit( (string) get_option( 'home', 'https://example.test' ) );
	if ( '' === $path ) {
		return $base . '/';
	}
	return $base . '/' . ltrim( (string) $path, '/' );
}

function site_url( $path = '', $scheme = null ) {
	$base = untrailingslashit( (string) get_option( 'siteurl', 'https://example.test' ) );
	if ( '' === $path ) {
		return $base;
	}
	return $base . '/' . ltrim( (string) $path, '/' );
}

function get_site_url( $blog_id = null, $path = '', $scheme = null ) {
	return site_url( $path, $scheme );
}

function admin_url( $path = '', $scheme = 'admin' ) {
	$base = site_url( 'wp-admin/' );
	return '' === $path ? $base : $base . ltrim( (string) $path, '/' );
}

function wp_login_url( $redirect = '', $force_reauth = false ) {
	$url = site_url( 'wp-login.php' );
	if ( '' !== $redirect ) {
		$url = add_query_arg( 'redirect_to', urlencode( $redirect ), $url );
	}
	return apply_filters( 'login_url', $url, $redirect, $force_reauth );
}

function wp_logout_url( $redirect = '' ) {
	return wp_nonce_url( add_query_arg( 'action', 'logout', site_url( 'wp-login.php' ) ), 'log-out' );
}

function wp_get_referer() {
	if ( ! empty( $_REQUEST['_wp_http_referer'] ) ) {
		return wp_unslash( $_REQUEST['_wp_http_referer'] );
	}
	if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
		return $_SERVER['HTTP_REFERER'];
	}
	return $GLOBALS['ht_e2e_state']['context']['referer'];
}

function wp_make_link_relative( $link ) {
	return preg_replace( '|^(https?:)?//[^/]+(/.*)|i', '$2', (string) $link );
}

function plugin_dir_path( $file ) {
	return rtrim( str_replace( '\\', '/', dirname( (string) $file ) ), '/' ) . '/';
}

function plugin_dir_url( $file ) {
	$norm = str_replace( '\\', '/', (string) $file );
	$root = rtrim( HORSETOOLS_REPO_ROOT, '/' );
	if ( 0 === strpos( $norm, $root ) ) {
		$rel = ltrim( substr( dirname( $norm ), strlen( $root ) ), '/' );
		return 'https://example.test/wp-content/plugins/horse-tools/' . ( '' !== $rel ? $rel . '/' : '' );
	}
	return 'https://example.test/wp-content/plugins/' . basename( dirname( $norm ) ) . '/';
}

function plugin_basename( $file ) {
	$norm = str_replace( '\\', '/', (string) $file );
	$root = rtrim( HORSETOOLS_REPO_ROOT, '/' );
	if ( 0 === strpos( $norm, $root ) ) {
		$rel = ltrim( substr( $norm, strlen( $root ) ), '/' );
		return 'horse-tools/' . $rel;
	}
	return basename( dirname( $norm ) ) . '/' . basename( $norm );
}

function plugins_url( $path = '', $plugin = '' ) {
	$base = '' !== $plugin ? plugin_dir_url( $plugin ) : 'https://example.test/wp-content/plugins/';
	return rtrim( $base, '/' ) . '/' . ltrim( (string) $path, '/' );
}

function get_plugins( $plugin_folder = '' ) {
	return $GLOBALS['ht_e2e_state']['plugins'];
}

function get_plugin_data( $plugin_file, $markup = true, $translate = true ) {
	return array(
		'Name'       => 'Horse Tools',
		'Version'    => '1.3.50',
		'TextDomain' => 'horse-tools',
	);
}

function wp_get_theme( $stylesheet = '', $theme_root = '' ) {
	return new WP_Theme();
}

function wp_get_update_data() {
	return array( 'counts' => array( 'plugins' => 0, 'themes' => 0, 'wordpress' => 0, 'translations' => 0, 'total' => 0 ), 'title' => '' );
}

function wp_update_plugins() {}
function wp_clean_plugins_cache( $clear_update_cache = true ) {}

function get_bloginfo( $show = '', $filter = 'raw' ) {
	if ( 'name' === $show || '' === $show ) { return get_option( 'blogname', 'Horse Tools Test' ); }
	if ( 'description' === $show ) { return get_option( 'blogdescription', '' ); }
	if ( 'url' === $show || 'home' === $show ) { return home_url(); }
	if ( 'wpurl' === $show ) { return site_url(); }
	if ( 'admin_email' === $show ) { return get_option( 'admin_email', 'admin@example.test' ); }
	if ( 'version' === $show ) { return '6.7.1'; }
	if ( 'language' === $show ) { return str_replace( '_', '-', get_locale() ); }
	if ( 'charset' === $show ) { return 'UTF-8'; }
	return '';
}

function bloginfo( $show = '' ) {
	echo esc_html( get_bloginfo( $show ) );
}

function wp_upload_dir( $time = null, $create_dir = true, $refresh_cache = false ) {
	$sandbox = $GLOBALS['ht_e2e_state']['sandbox_dir'];
	$basedir = $sandbox . '/wp-content/uploads';
	$baseurl = 'https://example.test/wp-content/uploads';
	$subdir  = '/2026/01';
	if ( $create_dir && ! is_dir( $basedir . $subdir ) ) {
		@mkdir( $basedir . $subdir, 0777, true );
	}
	return array(
		'path'    => $basedir . $subdir,
		'url'     => $baseurl . $subdir,
		'subdir'  => $subdir,
		'basedir' => $basedir,
		'baseurl' => $baseurl,
		'error'   => false,
	);
}

function wp_get_upload_dir() {
	return wp_upload_dir();
}

function wp_upload_bits( $name, $deprecated, $bits, $time = null ) {
	$up   = wp_upload_dir( $time );
	$fn   = wp_unique_filename( $up['path'], sanitize_file_name( $name ) );
	$dest = $up['path'] . '/' . $fn;
	if ( false === @file_put_contents( $dest, $bits ) ) {
		return array( 'error' => 'Could not write file.' );
	}
	$ft = wp_check_filetype( $fn );
	return array( 'file' => $dest, 'url' => $up['url'] . '/' . $fn, 'type' => $ft['type'], 'error' => false );
}

function wp_handle_upload( &$file, $overrides = false, $time = null ) {
	if ( empty( $file['tmp_name'] ) || ! file_exists( $file['tmp_name'] ) ) {
		return array( 'error' => 'Missing uploaded file.' );
	}
	$up   = wp_upload_dir( $time );
	$fn   = wp_unique_filename( $up['path'], sanitize_file_name( $file['name'] ) );
	$dest = $up['path'] . '/' . $fn;
	if ( ! @copy( $file['tmp_name'], $dest ) ) {
		return array( 'error' => 'Upload copy failed.' );
	}
	$ft = wp_check_filetype( $fn );
	return array( 'file' => $dest, 'url' => $up['url'] . '/' . $fn, 'type' => $ft['type'] );
}

function wp_check_filetype( $filename, $mimes = null ) {
	$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
	$map = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'jpe'  => 'image/jpeg',
		'jfif' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
		'svg'  => 'image/svg+xml',
		'woff2'=> 'font/woff2',
		'woff' => 'font/woff',
		'ttf'  => 'font/ttf',
		'otf'  => 'font/otf',
		'json' => 'application/json',
		'csv'  => 'text/csv',
		'txt'  => 'text/plain',
	);
	return isset( $map[ $ext ] ) ? array( 'ext' => $ext, 'type' => $map[ $ext ] ) : array( 'ext' => false, 'type' => false );
}

function wp_unique_filename( $dir, $filename, $unique_filename_callback = null ) {
	$info = pathinfo( $filename );
	$ext  = isset( $info['extension'] ) && '' !== $info['extension'] ? '.' . $info['extension'] : '';
	$base = isset( $info['filename'] ) ? $info['filename'] : 'file';
	$cand = $base . $ext;
	$num  = 1;
	while ( file_exists( rtrim( $dir, '/\\' ) . '/' . $cand ) ) {
		$cand = $base . '-' . $num . $ext;
		$num++;
	}
	return $cand;
}

function wp_basename( $path, $suffix = '' ) {
	return basename( str_replace( '\\', '/', (string) $path ), $suffix );
}

function wp_tempnam( $filename = '', $dir = '' ) {
	$base_dir = '' !== $dir ? $dir : $GLOBALS['ht_e2e_state']['sandbox_dir'];
	if ( ! is_dir( $base_dir ) ) {
		@mkdir( $base_dir, 0777, true );
	}
	$tmp = tempnam( $base_dir, 'ht_' );
	return str_replace( '\\', '/', $tmp );
}

function wp_mkdir_p( $target ) {
	$target = rtrim( str_replace( '\\', '/', (string) $target ), '/' );
	if ( is_dir( $target ) ) {
		return true;
	}
	if ( file_exists( $target ) ) {
		return false;
	}
	return @mkdir( $target, 0777, true );
}

function wp_is_writable( $path ) {
	return is_writable( $path );
}

if ( ! class_exists( 'Ht_E2E_WP_Filesystem' ) ) {
	class Ht_E2E_WP_Filesystem {
		public $method = 'direct';
		public $errors = null;

		public function abspath() {
			$sandbox = ! empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] ) ? $GLOBALS['ht_e2e_state']['sandbox_dir'] : ABSPATH;
			return trailingslashit( str_replace( '\\', '/', $sandbox ) );
		}

		public function wp_content_dir() {
			$dir = ! empty( $GLOBALS['ht_e2e_state']['sandbox_dir'] )
				? rtrim( str_replace( '\\', '/', $GLOBALS['ht_e2e_state']['sandbox_dir'] ), '/' ) . '/wp-content'
				: str_replace( '\\', '/', WP_CONTENT_DIR );
			return trailingslashit( $dir );
		}

		public function get_contents( $file ) {
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				return false;
			}
			return @file_get_contents( $file );
		}

		public function put_contents( $file, $contents, $mode = false ) {
			$ok = ( false !== @file_put_contents( $file, $contents ) );
			if ( $ok && false !== $mode ) {
				@chmod( $file, (int) $mode );
			}
			return $ok;
		}

		public function exists( $path ) {
			return @file_exists( $path );
		}

		public function is_file( $file ) {
			return @is_file( $file );
		}

		public function is_dir( $path ) {
			return @is_dir( $path );
		}

		public function is_readable( $file ) {
			return @is_readable( $file );
		}

		public function is_writable( $path ) {
			return @is_writable( $path );
		}

		public function mkdir( $path, $chmod = false, $chown = false, $chgrp = false ) {
			$path = rtrim( str_replace( '\\', '/', (string) $path ), '/' );
			if ( '' === $path || is_dir( $path ) ) {
				return false;
			}
			return @mkdir( $path, false !== $chmod ? (int) $chmod : 0755 );
		}

		public function rmdir( $path, $recursive = false ) {
			return $this->delete( $path, $recursive, 'd' );
		}

		public function delete( $file, $recursive = false, $type = false ) {
			$file = str_replace( '\\', '/', (string) $file );
			if ( '' === $file ) {
				return false;
			}
			if ( is_file( $file ) || is_link( $file ) ) {
				return @unlink( $file );
			}
			if ( ! is_dir( $file ) ) {
				return false;
			}
			if ( ! $recursive ) {
				return @rmdir( $file );
			}
			$items = @scandir( $file );
			if ( is_array( $items ) ) {
				foreach ( $items as $item ) {
					if ( '.' === $item || '..' === $item ) {
						continue;
					}
					$this->delete( rtrim( $file, '/' ) . '/' . $item, true );
				}
			}
			return @rmdir( $file );
		}

		public function chmod( $file, $mode = false, $recursive = false ) {
			$m = false !== $mode ? (int) $mode : ( is_dir( $file ) ? 0755 : 0644 );
			return @chmod( $file, $m );
		}

		public function dirlist( $path, $include_hidden = true, $recursive = false ) {
			$path = rtrim( str_replace( '\\', '/', (string) $path ), '/' );
			if ( ! is_dir( $path ) ) {
				return false;
			}
			$entries = @scandir( $path );
			if ( false === $entries ) {
				return false;
			}
			$ret = array();
			foreach ( $entries as $entry ) {
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}
				if ( ! $include_hidden && 0 === strpos( $entry, '.' ) ) {
					continue;
				}
				$full = $path . '/' . $entry;
				$is_d = is_dir( $full );
				$ret[ $entry ] = array(
					'name'        => $entry,
					'type'        => $is_d ? 'd' : 'f',
					'size'        => $is_d ? 0 : (int) @filesize( $full ),
					'lastmodunix' => (int) @filemtime( $full ),
					'files'       => ( $recursive && $is_d ) ? $this->dirlist( $full, $include_hidden, true ) : false,
				);
			}
			return $ret;
		}
	}
}

function WP_Filesystem( $args = false, $context = false, $allow_relaxed_file_ownership = false ) {
	if ( ! isset( $GLOBALS['wp_filesystem'] ) || ! ( $GLOBALS['wp_filesystem'] instanceof Ht_E2E_WP_Filesystem ) ) {
		$GLOBALS['wp_filesystem'] = new Ht_E2E_WP_Filesystem();
	}
	return true;
}

function unzip_file( $file, $to ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'no_zip', 'ZipArchive unavailable' );
	}
	$za = new ZipArchive();
	if ( true !== $za->open( $file ) ) {
		return new WP_Error( 'zip_open_failed', 'Failed to open zip' );
	}
	$za->extractTo( $to );
	$za->close();
	return true;
}

function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
	$GLOBALS['ht_e2e_state']['rewrite_rules'][ $regex ] = $query;
}

function flush_rewrite_rules( $hard = true ) {
	$GLOBALS['ht_e2e_state']['rewrite_flushed']++;
}

function get_query_var( $var, $default = '' ) {
	return isset( $GLOBALS['ht_e2e_state']['query_vars'][ $var ] ) ? $GLOBALS['ht_e2e_state']['query_vars'][ $var ] : $default;
}

function dbDelta( $queries = '', $execute = true ) {
	global $wpdb;
	foreach ( (array) $queries as $sql ) {
		if ( preg_match( '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?/i', $sql, $m ) ) {
			$wpdb->query( $sql );
		}
	}
	return array();
}

function __( $text, $domain = 'default' ) { return (string) $text; }
function _e( $text, $domain = 'default' ) { echo (string) $text; }
function esc_html__( $text, $domain = 'default' ) { return esc_html( $text ); }
function esc_html_e( $text, $domain = 'default' ) { echo esc_html( $text ); }
function esc_attr__( $text, $domain = 'default' ) { return esc_attr( $text ); }
function esc_attr_e( $text, $domain = 'default' ) { echo esc_attr( $text ); }
function _n( $single, $plural, $number, $domain = 'default' ) { return 1 === (int) $number ? (string) $single : (string) $plural; }
function _x( $text, $context, $domain = 'default' ) { return (string) $text; }
function load_textdomain( $domain, $mofile ) {
	$GLOBALS['ht_e2e_state']['loaded_textdomains'][ $domain ] = $mofile;
	return file_exists( $mofile );
}
function load_plugin_textdomain( $domain, $deprecated = false, $plugin_rel_path = false ) {
	$GLOBALS['ht_e2e_state']['loaded_textdomains'][ $domain ] = $plugin_rel_path;
	return true;
}
function get_locale() {
	return (string) apply_filters( 'locale', $GLOBALS['ht_e2e_state']['context']['locale'] );
}

/* =========================================================================
 * 14. Time, Cron, Mail & Optional WooCommerce Stubs
 * ========================================================================= */

function current_time( $type, $gmt = 0 ) {
	$now = $GLOBALS['ht_e2e_state']['context']['now'];
	if ( 'timestamp' === $type || 'U' === $type ) {
		return (int) $now;
	}
	if ( 'mysql' === $type ) {
		return gmdate( 'Y-m-d H:i:s', $now );
	}
	return gmdate( $type, $now );
}

function date_i18n( $format, $timestamp_with_offset = false, $gmt = false ) {
	$ts = false === $timestamp_with_offset ? $GLOBALS['ht_e2e_state']['context']['now'] : (int) $timestamp_with_offset;
	return gmdate( $format, $ts );
}

function wp_date( $format, $timestamp = null, $timezone = null ) {
	$ts = null === $timestamp ? $GLOBALS['ht_e2e_state']['context']['now'] : (int) $timestamp;
	return gmdate( $format, $ts );
}

function wp_timezone() {
	return new DateTimeZone( 'UTC' );
}

function human_time_diff( $from, $to = 0 ) {
	$to   = $to ? (int) $to : $GLOBALS['ht_e2e_state']['context']['now'];
	$diff = abs( $to - (int) $from );
	if ( $diff < MINUTE_IN_SECONDS ) {
		return max( 1, $diff ) . ' secs';
	}
	if ( $diff < HOUR_IN_SECONDS ) {
		return max( 1, (int) round( $diff / MINUTE_IN_SECONDS ) ) . ' mins';
	}
	if ( $diff < DAY_IN_SECONDS ) {
		return max( 1, (int) round( $diff / HOUR_IN_SECONDS ) ) . ' hours';
	}
	return max( 1, (int) round( $diff / DAY_IN_SECONDS ) ) . ' days';
}

function wp_next_scheduled( $hook, $args = array() ) {
	if ( isset( $GLOBALS['ht_e2e_state']['cron'][ $hook ] ) ) {
		return (int) $GLOBALS['ht_e2e_state']['cron'][ $hook ]['timestamp'];
	}
	return false;
}

function wp_schedule_event( $timestamp, $recurrence, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['ht_e2e_state']['cron'][ $hook ] = array(
		'timestamp'  => (int) $timestamp,
		'recurrence' => (string) $recurrence,
		'args'       => (array) $args,
	);
	return true;
}

function wp_unschedule_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	unset( $GLOBALS['ht_e2e_state']['cron'][ $hook ] );
	return true;
}

function wp_clear_scheduled_hook( $hook, $args = array(), $wp_error = false ) {
	$existed = isset( $GLOBALS['ht_e2e_state']['cron'][ $hook ] ) ? 1 : 0;
	unset( $GLOBALS['ht_e2e_state']['cron'][ $hook ] );
	return $existed;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['ht_e2e_state']['mail']['sent'][] = array(
		'to'          => $to,
		'subject'     => $subject,
		'message'     => $message,
		'headers'     => $headers,
		'attachments' => $attachments,
	);
	return (bool) $GLOBALS['ht_e2e_state']['mail']['return'];
}

function wc_get_order( $order_id ) {
	return isset( $GLOBALS['ht_e2e_state']['wc_orders'][ $order_id ] ) ? $GLOBALS['ht_e2e_state']['wc_orders'][ $order_id ] : false;
}

function wc_get_product( $product_id ) {
	return isset( $GLOBALS['ht_e2e_state']['wc_products'][ $product_id ] ) ? $GLOBALS['ht_e2e_state']['wc_products'][ $product_id ] : false;
}

function wc_price( $price, $args = array() ) {
	return number_format( (float) $price, 0 ) . ' ₫';
}

function wc_get_price_to_display( $product, $args = array() ) {
	return is_object( $product ) && method_exists( $product, 'get_price' ) ? (float) $product->get_price() : 0.0;
}

function wc_format_price_range( $from, $to ) {
	return wc_price( $from ) . ' &ndash; ' . wc_price( $to );
}

function wc_get_page_permalink( $page ) {
	return home_url( '/' . sanitize_key( $page ) . '/' );
}
