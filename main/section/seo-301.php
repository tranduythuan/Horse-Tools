<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_redirects_options; ?>
<style>
.ht-chatx {
	display: flex;
	align-items: center;
	justify-content: center;
	position: absolute;
	right: -5px;
	top: -5px;
	background: #ff4444;
	width: 20px;
	height: 20px;
	color: #fff;
	border-radius: 100%;
	cursor: pointer;
	border: 0;
	padding: 0;
	line-height: 1;
}
.ht-chatmore {
	display: inline-block;
	margin-top: 20px;
	background: #dfdfdf;
	padding: 5px 10px;
	border-radius: 7px;
	border: 0;
	border-bottom: 3px solid #b7b7b7;
	cursor: pointer;
	font: inherit;
	color: inherit;
}
.ht-chatmore i { margin-right: 10px; }
</style>
			<div class="ht-howto"><i class="ti ti-info-circle"></i><span><?php esc_html_e( 'When a URL changes or an old link should point somewhere new, this sends visitors (and Google) straight to the right page instead of a “not found” error — so you don’t lose traffic.', 'horse-tools' ); ?></span></div>
			  <h3><i class="ti ti-compass"></i> <?php esc_html_e( 'Redirect 301 whole page', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'redi11', __( 'Enable site-wide 301 redirects', 'horse-tools' ), array(
					'module'  => 'redirect',
					'tab'     => '301',
					'section' => 'Redirect 301 whole page',
				) ); ?>
				<input class="ht-input-big" placeholder="<?php esc_attr_e( 'Enter the link', 'horse-tools' ); ?>" type="text" name="horsetools_redirects_settings[redi12]" value="<?php if ( ! empty( $horsetools_redirects_options['redi12'] ) && is_scalar( $horsetools_redirects_options['redi12'] ) ) { echo esc_attr( $horsetools_redirects_options['redi12'] ); } ?>" />
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'This function will redirect all of your website pages to the destination page of your choice', 'horse-tools' ); ?></p>
			  <h3><i class="ti ti-compass"></i> <?php esc_html_e( 'Redirect 301 to a custom page', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'redi1', __( 'Enable 301 redirection', 'horse-tools' ), array(
					'module'      => 'redirect',
					'tab'         => '301',
					'section'     => 'Redirect 301 to a custom page',
					'description' => __( 'This function allows you to redirect 301 links to the target page', 'horse-tools' ),
				) ); ?>

				<div id="ht-301-list">
				<div data-id="1" class="ui-state-default ht-button-grid">
				<input class="ht-input-big" placeholder="<?php esc_attr_e( 'Enter the link', 'horse-tools' ); ?>" type="text" name="horsetools_redirects_settings[rechan11]" value="<?php if ( ! empty( $horsetools_redirects_options['rechan11'] ) && is_scalar( $horsetools_redirects_options['rechan11'] ) ) { echo esc_attr( $horsetools_redirects_options['rechan11'] ); } ?>" />
				<input class="ht-input-big" placeholder="<?php esc_attr_e( 'Enter the link', 'horse-tools' ); ?>" type="text" name="horsetools_redirects_settings[rechan21]" value="<?php if ( ! empty( $horsetools_redirects_options['rechan21'] ) && is_scalar( $horsetools_redirects_options['rechan21'] ) ) { echo esc_attr( $horsetools_redirects_options['rechan21'] ); } ?>" />
				</div>
				<?php
				if ( is_array( $horsetools_redirects_options ) || is_object( $horsetools_redirects_options ) ) {
					foreach ( $horsetools_redirects_options as $key => $value ) {
						if ( preg_match( '/^rechan1(\d+)$/', (string) $key, $matches ) && '1' !== (string) $matches[1] ) {
							$n    = (int) $matches[1];
							$src  = ( isset( $horsetools_redirects_options[ 'rechan1' . $n ] ) && is_scalar( $horsetools_redirects_options[ 'rechan1' . $n ] ) ) ? $horsetools_redirects_options[ 'rechan1' . $n ] : '';
							$dest = ( isset( $horsetools_redirects_options[ 'rechan2' . $n ] ) && is_scalar( $horsetools_redirects_options[ 'rechan2' . $n ] ) ) ? $horsetools_redirects_options[ 'rechan2' . $n ] : '';
							echo '<div data-id="' . $n . '" class="ui-state-default ht-button-grid">';
							echo '<input class="ht-input-big" placeholder="' . esc_attr__( 'Enter the link', 'horse-tools' ) . '" type="text" name="horsetools_redirects_settings[rechan1' . $n . ']" value="' . esc_attr( $src ) . '" />';
							echo '<input class="ht-input-big" placeholder="' . esc_attr__( 'Enter the link', 'horse-tools' ) . '" type="text" name="horsetools_redirects_settings[rechan2' . $n . ']" value="' . esc_attr( $dest ) . '" />';
							echo '<button type="button" class="ht-chatx ht-301-remove" aria-label="' . esc_attr__( 'Remove', 'horse-tools' ) . '">&#x2715;</button>';
							echo '</div>';
						}
					}
				}
				?>
				</div>
				<button type="button" id="ht-301-add" class="ht-chatmore"><i class="ti ti-plus" aria-hidden="true"></i> <?php esc_html_e( 'Add link', 'horse-tools' ); ?></button>

			  <h3><i class="ti ti-wand"></i> <?php esc_html_e( 'Automatic redirects', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'redi-autoslug', __( 'Create a 301 automatically when a post permalink changes', 'horse-tools' ), array(
					'module'      => 'redirect',
					'tab'         => '301',
					'section'     => 'Automatic redirects',
					'description' => __( 'When you change a published post or page URL — its slug, its parent, or the whole path — the old address is redirected to the new one. WordPress already does this for a simple slug change; this also covers moves that core misses, and only ever acts on a URL that would otherwise 404.', 'horse-tools' ),
				) ); ?>
				<?php
				$autoslug = function_exists( 'horsetools_autoslug_list' ) ? horsetools_autoslug_list() : array();
				if ( ! empty( $autoslug ) ) :
				?>
				<table class="ht-404-table" data-autoslug-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_autoslug_action' ) ); ?>">
					<thead><tr>
						<th><?php esc_html_e( 'From', 'horse-tools' ); ?></th>
						<th><?php esc_html_e( 'To', 'horse-tools' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'horse-tools' ); ?></th>
					</tr></thead>
					<tbody>
					<?php
					foreach ( $autoslug as $key => $e ) :
						if ( ! is_array( $e ) ) {
							continue;
						}
						$from = ( isset( $e['from'] ) && is_scalar( $e['from'] ) ) ? (string) $e['from'] : '';
						$to   = ( isset( $e['to'] ) && is_scalar( $e['to'] ) ) ? (string) $e['to'] : '';
						?>
						<tr data-key="<?php echo esc_attr( $key ); ?>">
							<td class="ht-404-url"><?php echo esc_html( $from ); ?></td>
							<td class="ht-404-url"><?php echo esc_html( $to ); ?></td>
							<td class="ht-404-actions"><a href="javascript:void(0)" class="ht-autoslug-delete">&times;</a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><a href="javascript:void(0)" class="ht-autoslug-clear"><?php esc_html_e( 'Clear all automatic redirects', 'horse-tools' ); ?></a></p>
				<?php elseif ( isset( $horsetools_redirects_options['redi-autoslug'] ) ) : ?>
					<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'No automatic redirects yet. Change a published URL and one will appear here.', 'horse-tools' ); ?></p>
				<?php endif; ?>
<script>
jQuery(document).ready(function($) {
	var linkPlaceholder = <?php echo wp_json_encode( __( 'Enter the link', 'horse-tools' ) ); ?>;
	var removeLabel = <?php echo wp_json_encode( __( 'Remove', 'horse-tools' ) ); ?>;
	var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	var failMsg = <?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>;

	function nextRuleId() {
		var maxId = 0;
		$('#ht-301-list .ui-state-default').each(function() {
			var id = parseInt($(this).attr('data-id'), 10) || 0;
			if (id > maxId) { maxId = id; }
		});
		return maxId + 1;
	}

	$('#ht-301-add').on('click', function() {
		var count = nextRuleId();
		var $row = $('<div>', { 'data-id': count, 'class': 'ui-state-default ht-button-grid' });
		$row.append($('<input>', { 'class': 'ht-input-big', 'type': 'text', 'placeholder': linkPlaceholder, 'name': 'horsetools_redirects_settings[rechan1' + count + ']' }));
		$row.append($('<input>', { 'class': 'ht-input-big', 'type': 'text', 'placeholder': linkPlaceholder, 'name': 'horsetools_redirects_settings[rechan2' + count + ']' }));
		$row.append($('<button>', { 'type': 'button', 'class': 'ht-chatx ht-301-remove', 'aria-label': removeLabel }).text('\u2715'));
		$('#ht-301-list').append($row);
	});

	$('#ht-301-list').on('click', '.ht-301-remove', function() {
		$(this).closest('.ui-state-default').remove();
	});

	var autoslugNonce = $('[data-autoslug-nonce]').data('autoslug-nonce');
	function autoslugAction(data, done) {
		$.post(ajaxUrl, $.extend({ action: 'horsetools_autoslug_action', security: autoslugNonce }, data))
			.done(function(res) {
				if (res && res.success && done) { done(); }
			})
			.fail(function() {
				if (window.console && console.error) { console.error(failMsg); }
			});
	}
	$(document).on('click', '.ht-autoslug-delete', function() {
		var $row = $(this).closest('tr');
		autoslugAction({ 'do': 'delete', key: $row.data('key') }, function() { $row.remove(); });
	});
	$(document).on('click', '.ht-autoslug-clear', function() {
		autoslugAction({ 'do': 'clear' }, function() { $('[data-autoslug-nonce] tbody').empty(); });
	});
});
</script>
