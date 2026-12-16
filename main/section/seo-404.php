<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_redirects_options; ?>
<style>
.ht-page-select {
	max-width: 100%;
	width: 100%;
	height: 35px;
}
.ht-page-tags {
	padding: 10px;
	background: #fff6dec2;
	margin-top: 10px;
	border: 1px solid #c9920099;
	border-radius: 7px;
}
</style>
			<div class="ht-howto"><i class="ti ti-info-circle"></i><span><?php esc_html_e( 'Handle dead links: send visitors who hit a “404 – not found” page to a page you choose, and keep a log of the broken URLs so you know what to fix.', 'horse-tools' ); ?></span></div>
			  <h3><i class="ti ti-ban"></i> <?php esc_html_e( '404 redirects', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'redi2', __( 'Enable 404 redirection', 'horse-tools' ), array(
					'module'  => 'redirect',
					'tab'     => '404',
					'section' => '404 redirects',
				) ); ?>
				<select id="ht-404-page-select" class="ht-page-select">
					<option value=""><?php esc_html_e( 'Select redirect page', 'horse-tools' ); ?></option>
					<?php
					$pages = get_pages();
					foreach ( $pages as $page ) {
						echo '<option value="' . esc_attr( $page->post_name ) . '">' . esc_html( $page->post_title ) . '</option>';
					}
					?>
				</select>
				<div id="ht-404-tags" class="ht-page-tags">
					<?php
					if ( ! empty( $horsetools_redirects_options['redi21'] ) && is_scalar( $horsetools_redirects_options['redi21'] ) ) {
						$page_slug = $horsetools_redirects_options['redi21'];
						if ( ! empty( $page_slug ) ) {
							echo '<span class="horsetools-toc-tag">' . esc_html( $page_slug ) . ' <button type="button" class="remove-tag ht-404-remove-tag" data-slug="' . esc_attr( $page_slug ) . '" aria-label="' . esc_attr__( 'Remove', 'horse-tools' ) . '" style="background:none;border:0;color:inherit;padding:0;font:inherit;cursor:pointer;">&times;</button></span>';
						}
					}
					?>
				</div>
				<input id="ht-404-input" class="ht-input-big" type="text" style="display:none;" name="horsetools_redirects_settings[redi21]" value="<?php if ( ! empty( $horsetools_redirects_options['redi21'] ) && is_scalar( $horsetools_redirects_options['redi21'] ) ) { echo esc_attr( $horsetools_redirects_options['redi21'] ); } ?>" />
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Redirect the 404 page to the homepage or a custom page of your choice, leave the field blank if you want to redirect to the homepage', 'horse-tools' ); ?></p>

			  <h3><i class="ti ti-clipboard-list"></i> <?php esc_html_e( '404 log', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'redi-404log', __( 'Record 404 hits', 'horse-tools' ), array(
					'module'      => 'redirect',
					'tab'         => '404',
					'section'     => '404 log',
					'description' => __( 'Log the dead URLs anonymous visitors actually hit, so you can turn the busy ones into redirects. Logged-in users, bots and asset requests are not recorded, and nothing leaves your site.', 'horse-tools' ),
				) ); ?>
				<?php
				$log_rows = function_exists( 'horsetools_404_recent' ) ? horsetools_404_recent( 100 ) : array();
				if ( ! empty( $log_rows ) ) :
				?>
				<table class="ht-404-table" data-nonce="<?php echo esc_attr( wp_create_nonce( 'horsetools_404_action' ) ); ?>">
					<thead><tr>
						<th><?php esc_html_e( 'Requested URL', 'horse-tools' ); ?></th>
						<th><?php esc_html_e( 'Hits', 'horse-tools' ); ?></th>
						<th><?php esc_html_e( 'Last seen', 'horse-tools' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'horse-tools' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $log_rows as $row ) : ?>
						<tr data-id="<?php echo (int) $row->id; ?>" data-url="<?php echo esc_attr( $row->url ); ?>">
							<td class="ht-404-url"><?php echo esc_html( $row->url ); ?></td>
							<td><?php echo (int) $row->hits; ?></td>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i', strtotime( $row->last_seen ) ) ); ?></td>
							<td class="ht-404-actions">
								<a href="javascript:void(0)" class="ht-404-redirect" title="<?php esc_attr_e( 'Create a 301 redirect from this URL', 'horse-tools' ); ?>"><i class="ti ti-compass"></i> <?php esc_html_e( 'Redirect', 'horse-tools' ); ?></a>
								<a href="javascript:void(0)" class="ht-404-ignore" title="<?php esc_attr_e( 'Hide this URL from the log', 'horse-tools' ); ?>"><?php esc_html_e( 'Ignore', 'horse-tools' ); ?></a>
								<a href="javascript:void(0)" class="ht-404-delete" title="<?php esc_attr_e( 'Delete this log entry', 'horse-tools' ); ?>">&times;</a>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><a href="javascript:void(0)" class="ht-404-clear"><?php esc_html_e( 'Clear the whole log', 'horse-tools' ); ?></a></p>
				<?php elseif ( function_exists( 'horsetools_404_logging_on' ) && horsetools_404_logging_on() ) : ?>
					<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'No 404s recorded yet.', 'horse-tools' ); ?></p>
				<?php endif; ?>
<script>
jQuery(document).ready(function($) {
	var noPageMsg = <?php echo wp_json_encode( __( 'No pages selected', 'horse-tools' ) ); ?>;
	var removeLabel = <?php echo wp_json_encode( __( 'Remove', 'horse-tools' ) ); ?>;
	var linkPlaceholder = <?php echo wp_json_encode( __( 'Enter the link', 'horse-tools' ) ); ?>;
	var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	var failMsg = <?php echo wp_json_encode( __( 'Something went wrong.', 'horse-tools' ) ); ?>;

	function updateNoPageMessage() {
		if ($('#ht-404-tags .horsetools-toc-tag').length === 0) {
			if ($('#ht-404-tags .htno-page').length === 0) {
				$('#ht-404-tags').append($('<span>', { 'class': 'htno-page' }).text(noPageMsg));
			}
		} else {
			$('#ht-404-tags .htno-page').remove();
		}
	}
	$('#ht-404-page-select').on('change', function() {
		var selectedPage = $(this).val();
		if (selectedPage) {
			var $tag = $('<span>', { 'class': 'horsetools-toc-tag' }).text(selectedPage + ' ');
			var $btn = $('<button>', {
				'type': 'button',
				'class': 'remove-tag ht-404-remove-tag',
				'data-slug': selectedPage,
				'aria-label': removeLabel,
				'style': 'background:none;border:0;color:inherit;padding:0;font:inherit;cursor:pointer;'
			}).text('\u00d7');
			$tag.append($btn);
			$('#ht-404-tags').empty().append($tag);
			$('#ht-404-input').val(selectedPage);
			updateNoPageMessage();
		}
		$(this).val('');
	});
	$('#ht-404-tags').on('click', '.ht-404-remove-tag', function() {
		$(this).closest('.horsetools-toc-tag').remove();
		$('#ht-404-input').val('');
		updateNoPageMessage();
	});
	updateNoPageMessage();

	var log404Nonce = $('.ht-404-table[data-nonce]').data('nonce');
	function log404Action(id, act, done) {
		$.post(ajaxUrl, {
			action: 'horsetools_404_log_action',
			security: log404Nonce,
			id: id,
			'do': act
		}).done(function(res) {
			if (res && res.success && done) { done(); }
		}).fail(function() {
			if (window.console && console.error) { console.error(failMsg); }
		});
	}

	$(document).on('click', '.ht-404-redirect', function() {
		var $row = $(this).closest('tr');
		var url = $row.data('url');
		var $list = $('#ht-301-list');
		if (!$list.length) { $list = $('#sortable-list'); }
		var maxId = 0;
		$list.find('.ui-state-default').each(function() {
			var id = parseInt($(this).attr('data-id'), 10) || 0;
			if (id > maxId) { maxId = id; }
		});
		var n = maxId + 1;
		var $new = $('<div>', { 'data-id': n, 'class': 'ui-state-default ht-button-grid' });
		var $in1 = $('<input>', { 'class': 'ht-input-big', 'type': 'text', 'placeholder': linkPlaceholder, 'name': 'horsetools_redirects_settings[rechan1' + n + ']' }).val(url);
		var $in2 = $('<input>', { 'class': 'ht-input-big', 'type': 'text', 'placeholder': linkPlaceholder, 'name': 'horsetools_redirects_settings[rechan2' + n + ']' });
		var $rm = $('<button>', { 'type': 'button', 'class': 'ht-chatx ht-301-remove', 'aria-label': removeLabel }).text('\u2715');
		$new.append($in1, $in2, $rm);
		$list.append($new);
		$('#ht-redirect-redi1').prop('checked', true).trigger('change');
		var tabBtn = document.querySelector('[onclick*="seo-tab3"]') || document.querySelector('[onclick*="tab1"]');
		if (tabBtn) { tabBtn.click(); }
		$in2.trigger('focus');
		log404Action($row.data('id'), 'redirected', function() { $row.remove(); });
	});
	$(document).on('click', '.ht-404-ignore', function() {
		var $row = $(this).closest('tr');
		log404Action($row.data('id'), 'ignore', function() { $row.remove(); });
	});
	$(document).on('click', '.ht-404-delete', function() {
		var $row = $(this).closest('tr');
		log404Action($row.data('id'), 'delete', function() { $row.remove(); });
	});
	$(document).on('click', '.ht-404-clear', function() {
		log404Action(0, 'clear', function() { $('.ht-404-table[data-nonce] tbody').empty(); });
	});
});
</script>
