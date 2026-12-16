<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_gindex_options; ?>
<style>
.ht-index-nut button {
	display: inline-block;
	border: 0;
	border-bottom: var(--nutbor);
	background: var(--gradient);
	border-radius: 7px;
	padding: 7px 10px;
	color: #fff;
	font-size: 11px;
	cursor: pointer;
}
.ht-index-nut button i { margin-right: 7px; }
.ht-index-nut button:hover { opacity: 0.8; }
</style>
			<h3><?php esc_html_e( 'Submit URLs', 'horse-tools' ); ?></h3>
			  <h3><i class="ti ti-hand-finger"></i> <?php esc_html_e( 'Enter manually', 'horse-tools' ); ?></h3>
				<?php
				// bo dem requet tông
				if ( is_array( $horsetools_gindex_options ) || is_object( $horsetools_gindex_options ) ) {
					$count = 0;
					foreach ( $horsetools_gindex_options as $key => $value ) {
						if ( preg_match( '/^json(\d+)$/', (string) $key ) ) {
							$count++;
						}
					}
					$data_t    = $count * 200;
					$raw_used  = get_transient( 'horsetools_index_count' );
					$data_i    = ! empty( $raw_used ) ? (int) $raw_used : 0;
					$data_full = ( $data_i >= $data_t ) ? 0 : ( $data_t - $data_i );

					echo '<div class="ht-index-count">';
					echo '<span>' . esc_html__( 'Total:', 'horse-tools' ) . ' ' . (int) $data_t . '</span>';
					echo '<span>' . esc_html__( 'Use:', 'horse-tools' ) . ' ' . (int) $data_i . '</span>';
					echo '<span>' . esc_html__( 'Still:', 'horse-tools' ) . ' ' . (int) $data_full . '</span>';
					echo '</div>';
				}
				?>
				<textarea style="height:500px" class="ht-code-textarea" name="horsetools_gindex_settings[url]" placeholder="<?php esc_attr_e( 'Enter the url', 'horse-tools' ); ?>"></textarea>
				<div class="ht-index-nut">
					<button type="button" class="index-action" data-action="update"><i class="ti ti-player-play" aria-hidden="true"></i> <?php esc_html_e( 'INDEX', 'horse-tools' ); ?></button>
					<button type="button" class="index-action" data-action="delete"><i class="ti ti-trash" aria-hidden="true"></i> <?php esc_html_e( 'DEL', 'horse-tools' ); ?></button>
					<button type="button" class="index-action-check"><i class="ti ti-circle-check" aria-hidden="true"></i> <?php esc_html_e( 'CHECK', 'horse-tools' ); ?></button>
				</div>
				<div class="emed" style="display:none"><div class="ht-sload"></div> <?php esc_html_e( 'Please wait', 'horse-tools' ); ?></div>
				<div id="index-bao"></div>
<script>
jQuery(document).ready(function($) {
	var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	var nowNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_index_now_nonce' ) ); ?>;
	var statusNonce = <?php echo wp_json_encode( wp_create_nonce( 'horsetools_index_status_nonce' ) ); ?>;
	var failMsg = <?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>;

	function getCleanUrls() {
		var raw = $('textarea[name="horsetools_gindex_settings[url]"]').val() || '';
		return raw.split('\n').map(function(u) { return u.trim(); }).filter(function(u) { return u.length > 0; });
	}

	$('.index-action').on('click', function() {
		var links = getCleanUrls();
		if (!links.length) {
			$('.emed').hide();
			return;
		}
		$('.emed').show();
		var ajaxAction = $(this).data('action');
		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: {
				action: 'horsetools_index_now_ajax',
				url: links.join('\n'),
				ajax_action: ajaxAction,
				ajax_nonce: nowNonce
			}
		}).done(function(response) {
			if (response && typeof response === 'object' && response.success === false) {
				var msg = (response.data && response.data.message) ? response.data.message : (response.data || failMsg);
				$('#index-bao').prepend($('<div class="ht-index ht-index-er">').text(msg));
			} else {
				$('#index-bao').prepend(response);
			}
			$('#index-bao').addClass('index-bao1');
		}).fail(function(xhr) {
			$('#index-bao').prepend($('<div class="ht-index ht-index-er">').text(failMsg + (xhr && xhr.status ? ' (' + xhr.status + ')' : '')));
		}).always(function() {
			$('.emed').hide();
		});
	});

	$('.index-action-check').on('click', function() {
		var links = getCleanUrls();
		if (!links.length) {
			$('.emed').hide();
			return;
		}
		$('.emed').show();
		$.ajax({
			url: ajaxUrl,
			type: 'POST',
			data: {
				action: 'horsetools_index_status_ajax',
				url: links.join('\n'),
				ajax_nonce: statusNonce
			}
		}).done(function(response) {
			if (response && typeof response === 'object' && response.success === false) {
				var msg = (response.data && response.data.message) ? response.data.message : (response.data || failMsg);
				$('#index-bao').prepend($('<div class="ht-index ht-index-er">').text(msg));
			} else {
				$('#index-bao').prepend(response);
			}
			$('#index-bao').addClass('index-bao2');
		}).fail(function(xhr) {
			$('#index-bao').prepend($('<div class="ht-index ht-index-er">').text(failMsg + (xhr && xhr.status ? ' (' + xhr.status + ')' : '')));
		}).always(function() {
			$('.emed').hide();
		});
	});
});
</script>
