<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_gindex_options; ?>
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
			<h3><?php esc_html_e( 'Google API settings', 'horse-tools' ); ?></h3>
			  <h3><i class="ti ti-settings"></i> <?php esc_html_e( 'Configure Google index API', 'horse-tools' ); ?></h3>
				<?php
				$args = array(
					'public' => true,
				);
				$post_types = get_post_types( $args, 'objects' );
				foreach ( $post_types as $post_type_object ) {
					if ( 'attachment' === $post_type_object->name ) {
						continue;
					}
					$pt_id = 'ht-gindex-pt-' . sanitize_key( $post_type_object->name );
					?>
					<p>
					<label class="nut-switch">
						<input id="<?php echo esc_attr( $pt_id ); ?>" type="checkbox" name="horsetools_gindex_settings[posttype][]" value="<?php echo esc_attr( $post_type_object->name ); ?>" <?php if ( isset( $horsetools_gindex_options['posttype'] ) && is_array( $horsetools_gindex_options['posttype'] ) && in_array( $post_type_object->name, $horsetools_gindex_options['posttype'], true ) ) echo 'checked="checked"'; ?> />
						<span class="slider"></span>
					</label>
					<label class="ht-label-right" for="<?php echo esc_attr( $pt_id ); ?>"><?php echo esc_html( isset( $post_type_object->labels->name ) ? $post_type_object->labels->name : ( isset( $post_type_object->name ) ? $post_type_object->name : '' ) ); ?></label>
					</p>
					<?php
				}
				?>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'The "Index Now" link will be added in the custom post management section to allow quick index submission', 'horse-tools' ); ?></p>
				<h4><?php esc_html_e( 'Add Google json code', 'horse-tools' ); ?></h4>
				<div id="ht-gindex-list">
				<div data-id="1" class="ui-state-default ht-button-grid">
				<textarea style="height:200px" class="ht-code-textarea" name="horsetools_gindex_settings[json1]" placeholder="<?php esc_attr_e( 'Enter json', 'horse-tools' ); ?>"><?php if ( ! empty( $horsetools_gindex_options['json1'] ) && is_scalar( $horsetools_gindex_options['json1'] ) ) { echo esc_textarea( $horsetools_gindex_options['json1'] ); } ?></textarea>
				</div>
				<?php
				if ( is_array( $horsetools_gindex_options ) || is_object( $horsetools_gindex_options ) ) {
					foreach ( $horsetools_gindex_options as $key => $value ) {
						if ( preg_match( '/^json(\d+)$/', (string) $key, $matches ) && '1' !== (string) $matches[1] ) {
							$n   = (int) $matches[1];
							$val = ( isset( $horsetools_gindex_options[ 'json' . $n ] ) && is_scalar( $horsetools_gindex_options[ 'json' . $n ] ) ) ? (string) $horsetools_gindex_options[ 'json' . $n ] : '';
							echo '<div data-id="' . $n . '" class="ui-state-default ht-button-grid">';
							echo '<textarea style="height:200px" class="ht-code-textarea" placeholder="' . esc_attr__( 'Enter json', 'horse-tools' ) . '" name="horsetools_gindex_settings[json' . $n . ']">' . esc_textarea( $val ) . '</textarea>';
							echo '<button type="button" class="ht-chatx ht-gindex-remove" aria-label="' . esc_attr__( 'Remove', 'horse-tools' ) . '">&#x2715;</button>';
							echo '</div>';
						}
					}
				}
				?>
				</div>
				<button type="button" id="ht-gindex-add" class="ht-chatmore"><i class="ti ti-plus" aria-hidden="true"></i> <?php esc_html_e( 'Add json', 'horse-tools' ); ?></button>
<script>
jQuery(document).ready(function($) {
	var jsonPlaceholder = <?php echo wp_json_encode( __( 'Enter json', 'horse-tools' ) ); ?>;
	var removeLabel = <?php echo wp_json_encode( __( 'Remove', 'horse-tools' ) ); ?>;

	function nextJsonId() {
		var maxId = 0;
		$('#ht-gindex-list .ui-state-default').each(function() {
			var id = parseInt($(this).attr('data-id'), 10) || 0;
			if (id > maxId) { maxId = id; }
		});
		return maxId + 1;
	}

	$('#ht-gindex-add').on('click', function() {
		var count = nextJsonId();
		var $row = $('<div>', { 'data-id': count, 'class': 'ui-state-default ht-button-grid' });
		$row.append($('<textarea>', {
			'style': 'height:200px',
			'class': 'ht-code-textarea',
			'placeholder': jsonPlaceholder,
			'name': 'horsetools_gindex_settings[json' + count + ']'
		}));
		$row.append($('<button>', { 'type': 'button', 'class': 'ht-chatx ht-gindex-remove', 'aria-label': removeLabel }).text('\u2715'));
		$('#ht-gindex-list').append($row);
	});

	$('#ht-gindex-list').on('click', '.ht-gindex-remove', function() {
		$(this).closest('.ui-state-default').remove();
	});
});
</script>
