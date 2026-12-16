<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $horsetools_shortcode_options; ?>
			<div class="ht-card">
			  <h3><i class="ti ti-download"></i> <?php esc_html_e( 'Download button GGET shortcode', 'horse-tools' ); ?></h3>
				<?php horsetools_toggle( 'shortcode-s4', __( 'Enable GGET shortcode', 'horse-tools' ), array(
					'module'  => 'shortcode',
					'tab'     => 'GGET',
					'section' => 'Download button GGET shortcode',
				) ); ?>
				<?php horsetools_toggle( 'shortcode-s4a', __( 'Display link when seconds expire', 'horse-tools' ), array(
					'module'  => 'shortcode',
					'tab'     => 'GGET',
					'section' => 'Download button GGET shortcode',
				) ); ?>
				<?php horsetools_toggle( 'shortcode-s4b', __( 'Center-align button on page', 'horse-tools' ), array(
					'module'  => 'shortcode',
					'tab'     => 'GGET',
					'section' => 'Download button GGET shortcode',
				) ); ?>
				<p>
				<input class="ht-input-small" placeholder="10" name="horsetools_shortcode_settings[shortcode-s41]" type="number" value="<?php if ( ! empty( $horsetools_shortcode_options['shortcode-s41'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s41'] ) ) { echo esc_attr( (string) $horsetools_shortcode_options['shortcode-s41'] ); } ?>"/>
				<label class="ht-label-right"><?php esc_html_e( 'Enter waiting time', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_shortcode_settings[shortcode-s42]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_shortcode_options['shortcode-s42'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s42'] ) ) { echo esc_attr( (string) $horsetools_shortcode_options['shortcode-s42'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Select button color', 'horse-tools' ); ?></label>
				</p>
				<p style="display:flex;align-items:center;">
				<input class="ht-input-color" name="horsetools_shortcode_settings[shortcode-s43]" type="text" data-coloris value="<?php if ( ! empty( $horsetools_shortcode_options['shortcode-s43'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s43'] ) ) { echo esc_attr( (string) $horsetools_shortcode_options['shortcode-s43'] ); } ?>"/>
				<label class="ht-right-text"><?php esc_html_e( 'Select button border color', 'horse-tools' ); ?></label>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_shortcode_settings[shortcode-s44]" min="1" max="7" value="<?php echo ( ! empty( $horsetools_shortcode_options['shortcode-s44'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s44'] ) ) ? esc_attr( (string) $horsetools_shortcode_options['shortcode-s44'] ) : '2'; ?>" class="htslide" data-index="7">
				<span><?php esc_html_e( 'Border size', 'horse-tools' ); ?> <span id="demo7"></span> PX</span>
				</p>
				<p class="ht-keo">
				<input type="range" name="horsetools_shortcode_settings[shortcode-s45]" min="1" max="50" value="<?php echo ( ! empty( $horsetools_shortcode_options['shortcode-s45'] ) && is_scalar( $horsetools_shortcode_options['shortcode-s45'] ) ) ? esc_attr( (string) $horsetools_shortcode_options['shortcode-s45'] ) : '10'; ?>" class="htslide" data-index="8">
				<span><?php esc_html_e( 'Border radius', 'horse-tools' ); ?> <span id="demo8"></span> PX</span>
				</p>

				<p><input class="ht-input-big ht-view-in" type="text" value="<?php echo esc_attr( sprintf( '[gget url="%s"/]', __( 'Download link', 'horse-tools' ) ) ); ?>"/></p>
				<p><input class="ht-input-big ht-view-in" type="text" value="<?php echo esc_attr( sprintf( '[gget url="%s"] %s [/gget]', __( 'Download link', 'horse-tools' ), __( 'Button name', 'horse-tools' ) ) ); ?>"/></p>
				<p><input class="ht-input-big ht-view-in" type="text" value="<?php echo esc_attr( sprintf( '[gget aff="%s" url="%s"] %s [/gget]', __( 'Other links', 'horse-tools' ), __( 'Download link', 'horse-tools' ), __( 'Button name', 'horse-tools' ) ) ); ?>"/></p>
				<p class="ht-note"><i class="ti ti-bulb"></i> <?php esc_html_e( 'This shortcode is used to create a download button with a timeout', 'horse-tools' ); ?></p>
			</div>
