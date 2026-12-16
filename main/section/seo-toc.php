<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_toc_options; ?>
			<!-- SETTING -->
			  <h3><i class="ti ti-list"></i> <?php esc_html_e( 'Table of contents configuration', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'toc1', __( 'Enable table of contents', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<h4><?php esc_html_e( 'Custom posts will be displayed', 'horse-tools' ); ?></h4>
				<?php
				$args = array(
					'public' => true,
				);
				$post_types = get_post_types( $args, 'objects' );
				foreach ( $post_types as $post_type_object ) {
					if ( 'attachment' === $post_type_object->name ) {
						continue;
					}
					$pt_id = 'ht-toc-pt-' . sanitize_key( $post_type_object->name );
					?>
					<p>
					<label class="nut-switch">
						<input id="<?php echo esc_attr( $pt_id ); ?>" type="checkbox" name="horsetools_toc_settings[posttype][]" value="<?php echo esc_attr( $post_type_object->name ); ?>" <?php if ( isset( $horsetools_toc_options['posttype'] ) && is_array( $horsetools_toc_options['posttype'] ) && in_array( $post_type_object->name, $horsetools_toc_options['posttype'], true ) ) echo 'checked="checked"'; ?> />
						<span class="slider"></span>
					</label>
					<label class="ht-label-right" for="<?php echo esc_attr( $pt_id ); ?>"><?php echo esc_html( isset( $post_type_object->labels->name ) ? $post_type_object->labels->name : ( isset( $post_type_object->name ) ? $post_type_object->name : '' ) ); ?></label>
					</p>
					<?php
				}
				?>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Select the custom post for which you want to display TOC content', 'horse-tools' ); ?></p>
				<h4><?php esc_html_e( 'Shortcodes', 'horse-tools' ); ?></h4>
				<?php horsetools_toggle( 'shortcode', __( 'Use shortcodes', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<input class="ht-input-big ht-view-in" type="text" value="[horsetoc]"/>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'You can use the shortcode in the editor and add it to the position you want, note: only use 1 shortcode in the post', 'horse-tools' ); ?></p>
				<h4><?php esc_html_e( 'Advanced configuration', 'horse-tools' ); ?></h4>
				<p>
				<input class="ht-input-big" placeholder="<?php esc_attr_e( 'Enter a title', 'horse-tools' ); ?>" name="horsetools_toc_settings[tit-c1]" type="text" value="<?php if ( ! empty( $horsetools_toc_options['tit-c1'] ) && is_scalar( $horsetools_toc_options['tit-c1'] ) ) { echo esc_attr( $horsetools_toc_options['tit-c1'] ); } ?>"/>
				</p>
				<p style="display:grid;grid-template-columns: 1fr 1fr;max-width: 200px;">
					<?php for ( $i = 1; $i <= 6; $i++ ) { ?>
						<label class="ht-container">h<?php echo (int) $i; ?>
							<input type="checkbox" name="horsetools_toc_settings[tit_h<?php echo (int) $i; ?>]" value="1"
								<?php if ( isset( $horsetools_toc_options[ 'tit_h' . $i ] ) && is_scalar( $horsetools_toc_options[ 'tit_h' . $i ] ) && 1 == $horsetools_toc_options[ 'tit_h' . $i ] ) echo 'checked="checked"'; ?> />
							<span class="ht-checkmark"></span>
						</label>
					<?php } ?>
				</p>
				<select id="horsetools-toc-page-select">
					<option value=""><?php esc_html_e( 'Select the page to hide', 'horse-tools' ); ?></option>
					<?php
					$pages = get_pages();
					foreach ( $pages as $page ) {
						echo '<option value="' . esc_attr( $page->post_name ) . '">' . esc_html( $page->post_title ) . '</option>';
					}
					?>
				</select>
				<div id="horsetools-toc-tags">
					<?php
					if ( ! empty( $horsetools_toc_options['toc-page-hi'] ) && is_scalar( $horsetools_toc_options['toc-page-hi'] ) ) {
						$selected_pages = explode( "\n", str_replace( "\r", '', $horsetools_toc_options['toc-page-hi'] ) );
						foreach ( $selected_pages as $page_slug ) {
							$page_slug = trim( $page_slug );
							if ( '' !== $page_slug ) {
								echo '<span class="horsetools-toc-tag">' . esc_html( $page_slug ) . ' <button type="button" class="remove-tag" data-slug="' . esc_attr( $page_slug ) . '" aria-label="' . esc_attr__( 'Remove', 'horse-tools' ) . '" style="background:none;border:0;color:inherit;padding:0;font:inherit;cursor:pointer;">&times;</button></span>';
							}
						}
					}
					?>
				</div>
				<textarea id="horsetools-hi-textarea" name="horsetools_toc_settings[toc-page-hi]" style="display:none;"><?php if ( ! empty( $horsetools_toc_options['toc-page-hi'] ) && is_scalar( $horsetools_toc_options['toc-page-hi'] ) ) { echo esc_textarea( $horsetools_toc_options['toc-page-hi'] ); } ?></textarea>
				<script>
				jQuery(document).ready(function($) {
					var noPagesText = <?php echo wp_json_encode( __( 'No pages selected', 'horse-tools' ) ); ?>;
					var removeLabel = <?php echo wp_json_encode( __( 'Remove', 'horse-tools' ) ); ?>;
					function updateNoPageMessage() {
						if ($('#horsetools-toc-tags .horsetools-toc-tag').length === 0) {
							if ($('#horsetools-toc-tags .htno-page').length === 0) {
								$('#horsetools-toc-tags').append($('<span>', { 'class': 'htno-page' }).text(noPagesText));
							}
						} else {
							$('#horsetools-toc-tags .htno-page').remove();
						}
					}
					$('#horsetools-toc-page-select').on('change', function() {
						var selectedPage = $(this).val();
						if (selectedPage && !isPageAlreadyAdded(selectedPage)) {
							var $newTag = $('<span>', { 'class': 'horsetools-toc-tag' }).text(selectedPage + ' ');
							var $rmBtn = $('<button>', {
								'type': 'button',
								'class': 'remove-tag',
								'data-slug': selectedPage,
								'aria-label': removeLabel,
								'style': 'background:none;border:0;color:inherit;padding:0;font:inherit;cursor:pointer;'
							}).text('\u00d7');
							$newTag.append($rmBtn);
							$('#horsetools-toc-tags').append($newTag);
							updateTextarea();
							updateNoPageMessage();
						}
						$(this).val('');
					});
					$('#horsetools-toc-tags').on('click', '.remove-tag', function() {
						$(this).closest('.horsetools-toc-tag').remove();
						updateTextarea();
						updateNoPageMessage();
					});
					function isPageAlreadyAdded(pageSlug) {
						var exists = false;
						$('#horsetools-toc-tags .horsetools-toc-tag').each(function() {
							if ($(this).find('.remove-tag').data('slug') === pageSlug) {
								exists = true;
								return false;
							}
						});
						return exists;
					}
					function updateTextarea() {
						var selectedPages = [];
						$('#horsetools-toc-tags .horsetools-toc-tag').each(function() {
							selectedPages.push($(this).find('.remove-tag').data('slug'));
						});
						$('#horsetools-hi-textarea').val(selectedPages.join("\n"));
					}
					updateNoPageMessage();
				});
				</script>
				<?php horsetools_toggle( 'tit-c3', __( 'Automatically open popup when scrolling down', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<?php horsetools_toggle( 'tit-c4', __( 'Disable numbers in front of tags', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<?php horsetools_toggle( 'tit-c5', __( 'List is hidden by default', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<?php horsetools_toggle( 'tit-c6', __( 'Hide minimized list', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<h4><?php esc_html_e( 'Customize TOC display position', 'horse-tools' ); ?></h4>
				<?php horsetools_toggle( 'tag', __( 'Enable customization', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<p>
				<input class="ht-input-small" placeholder="<?php esc_attr_e( 'Tag', 'horse-tools' ); ?>" name="horsetools_toc_settings[tag1]" type="text" value="<?php echo ( ! empty( $horsetools_toc_options['tag1'] ) && is_scalar( $horsetools_toc_options['tag1'] ) ) ? esc_attr( $horsetools_toc_options['tag1'] ) : 'h2'; ?>"/>
				<input class="ht-input-small" placeholder="<?php esc_attr_e( 'Location', 'horse-tools' ); ?>" name="horsetools_toc_settings[tag2]" type="number" value="<?php echo ( ! empty( $horsetools_toc_options['tag2'] ) && is_scalar( $horsetools_toc_options['tag2'] ) ) ? esc_attr( $horsetools_toc_options['tag2'] ) : '1'; ?>"/>
				</p>
				<h4><?php esc_html_e( 'Customize display and colors', 'horse-tools' ); ?></h4>
				<?php horsetools_toggle( 'main-color', __( 'Enable color and display customization', 'horse-tools' ), array(
					'module'  => 'toc',
					'tab'     => 'TOC',
					'section' => 'Table of contents configuration',
				) ); ?>
				<h5><?php esc_html_e( 'List color', 'horse-tools' ); ?></h5>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c1]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c1'] ) && is_scalar( $horsetools_toc_options['main-c1'] ) ) { echo esc_attr( $horsetools_toc_options['main-c1'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Background color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c2]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c2'] ) && is_scalar( $horsetools_toc_options['main-c2'] ) ) { echo esc_attr( $horsetools_toc_options['main-c2'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Border color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c4]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c4'] ) && is_scalar( $horsetools_toc_options['main-c4'] ) ) { echo esc_attr( $horsetools_toc_options['main-c4'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Link color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c5]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c5'] ) && is_scalar( $horsetools_toc_options['main-c5'] ) ) { echo esc_attr( $horsetools_toc_options['main-c5'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Selection color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c6]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c6'] ) && is_scalar( $horsetools_toc_options['main-c6'] ) ) { echo esc_attr( $horsetools_toc_options['main-c6'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Scroll bar color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-c7]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c7'] ) && is_scalar( $horsetools_toc_options['main-c7'] ) ) { echo esc_attr( $horsetools_toc_options['main-c7'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'H tag color when scrolled to', 'horse-tools' ); ?></label>
				</p>

				<h5><?php esc_html_e( 'Title color', 'horse-tools' ); ?></h5>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-t1]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-t1'] ) && is_scalar( $horsetools_toc_options['main-t1'] ) ) { echo esc_attr( $horsetools_toc_options['main-t1'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Background title', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-t2]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-t2'] ) && is_scalar( $horsetools_toc_options['main-t2'] ) ) { echo esc_attr( $horsetools_toc_options['main-t2'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Title text and icon color', 'horse-tools' ); ?></label>
				</p>

				<h5><?php esc_html_e( 'Quick view button color', 'horse-tools' ); ?></h5>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-b1]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-b1'] ) && is_scalar( $horsetools_toc_options['main-b1'] ) ) { echo esc_attr( $horsetools_toc_options['main-b1'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Icon background color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-b2]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-b2'] ) && is_scalar( $horsetools_toc_options['main-b2'] ) ) { echo esc_attr( $horsetools_toc_options['main-b2'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Icon border color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_toc_settings[main-b3]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-b3'] ) && is_scalar( $horsetools_toc_options['main-b3'] ) ) { echo esc_attr( $horsetools_toc_options['main-b3'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Icon color', 'horse-tools' ); ?></label>
				</p>

				<h5><?php esc_html_e( 'Customize', 'horse-tools' ); ?></h5>
				<p class="ht-keo">
				<input type="range" name="horsetools_toc_settings[main-si1]" min="14" max="30" value="<?php echo ( ! empty( $horsetools_toc_options['main-si1'] ) && is_scalar( $horsetools_toc_options['main-si1'] ) ) ? esc_attr( $horsetools_toc_options['main-si1'] ) : '16'; ?>" class="htslide" data-index="5">
				<span><?php esc_html_e( 'Font size', 'horse-tools' ); ?> <span id="demo5"></span> PX</span>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_toc_settings[main-r1]" min="1" max="50" value="<?php echo ( ! empty( $horsetools_toc_options['main-r1'] ) && is_scalar( $horsetools_toc_options['main-r1'] ) ) ? esc_attr( $horsetools_toc_options['main-r1'] ) : '10'; ?>" class="htslide" data-index="2">
				<span><?php esc_html_e( 'Border radius', 'horse-tools' ); ?> <span id="demo2"></span> PX</span>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_toc_settings[main-r2]" min="1" max="50" value="<?php echo ( ! empty( $horsetools_toc_options['main-r2'] ) && is_scalar( $horsetools_toc_options['main-r2'] ) ) ? esc_attr( $horsetools_toc_options['main-r2'] ) : '10'; ?>" class="htslide" data-index="3">
				<span><?php esc_html_e( 'Icon border radius', 'horse-tools' ); ?> <span id="demo3"></span> PX</span>
				</p>
				<h4><?php esc_html_e( 'Customize icons and positions', 'horse-tools' ); ?></h4>
				<p>
				<?php $styles = array( 'Icon1', 'Icon2', 'Icon3', 'Icon4', 'Icon5', 'Icon6' ); ?>
				<select name="horsetools_toc_settings[main-ico]">
				<?php foreach ( $styles as $style ) { ?>
				<?php $selected = ( isset( $horsetools_toc_options['main-ico'] ) && is_scalar( $horsetools_toc_options['main-ico'] ) && $horsetools_toc_options['main-ico'] == $style ) ? 'selected="selected"' : ''; ?>
				<option value="<?php echo esc_attr( $style ); ?>" <?php echo $selected; ?>><?php echo esc_html( $style ); ?></option>
				<?php } ?>
				</select>
				<label class="ht-right-text"><?php esc_html_e( 'Select icon', 'horse-tools' ); ?></label>
				</p>
				<p>
				<label class="ht-field-label" for="ht-toc-icosvg"><?php esc_html_e( 'Your own icon (paste an SVG)', 'horse-tools' ); ?></label>
				<textarea id="ht-toc-icosvg" class="ht-input-big" rows="4" name="horsetools_toc_settings[main-icosvg]" placeholder="&lt;svg viewBox=&quot;0 0 24 24&quot;&gt;…&lt;/svg&gt;"><?php if ( ! empty( $horsetools_toc_options['main-icosvg'] ) && is_scalar( $horsetools_toc_options['main-icosvg'] ) ) { echo esc_textarea( $horsetools_toc_options['main-icosvg'] ); } ?></textarea>
				</p>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Leave empty to use the icon chosen above; anything pasted here replaces it. Its colour comes from the Icon colour setting below, so the fill in your SVG is ignored. Scripts and event handlers are removed.', 'horse-tools' ); ?></p>
				<p>
				<input class="ht-input-color" name="horsetools_toc_settings[main-c8]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_toc_options['main-c8'] ) && is_scalar( $horsetools_toc_options['main-c8'] ) ) { echo esc_attr( $horsetools_toc_options['main-c8'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Icon colour', 'horse-tools' ); ?></label>
				</p>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'Leave empty and the icon follows the list colour.', 'horse-tools' ); ?></p>
				<p>
				<?php $styles = array( 'Right', 'Left' ); ?>
				<select name="horsetools_toc_settings[main-her1]">
				<?php foreach ( $styles as $style ) { ?>
				<?php $selected = ( isset( $horsetools_toc_options['main-her1'] ) && is_scalar( $horsetools_toc_options['main-her1'] ) && $horsetools_toc_options['main-her1'] == $style ) ? 'selected="selected"' : ''; ?>
				<option value="<?php echo esc_attr( $style ); ?>" <?php echo $selected; ?>><?php echo esc_html( $style ); ?></option>
				<?php } ?>
				</select>
				<label class="ht-right-text"><?php esc_html_e( 'Popup location', 'horse-tools' ); ?></label>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_toc_settings[main-her2]" min="10" max="50" value="<?php echo ( ! empty( $horsetools_toc_options['main-her2'] ) && is_scalar( $horsetools_toc_options['main-her2'] ) ) ? esc_attr( $horsetools_toc_options['main-her2'] ) : '30'; ?>" class="htslide" data-index="1">
				<span><?php esc_html_e( 'Distance above', 'horse-tools' ); ?> <span id="demo1"></span> %</span>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_toc_settings[main-her3]" min="55" max="200" value="<?php echo ( ! empty( $horsetools_toc_options['main-her3'] ) && is_scalar( $horsetools_toc_options['main-her3'] ) ) ? esc_attr( $horsetools_toc_options['main-her3'] ) : '55'; ?>" class="htslide" data-index="4">
				<span><?php esc_html_e( 'Border distance', 'horse-tools' ); ?> <span id="demo4"></span> PX</span>
				</p>
