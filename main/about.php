<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function horsetools_about_options_page() {
	ob_start(); 
	?>
	<div class="wrap ht-wrap">
	<div class="ht-wrap-top">
	</div>
	<div class="ht-wrap2">
	  <div class="ht-box">
		<div class="ht-menu">
			<div class="ht-logo ht-logoquay">
			<a class="ht-logoquaya" href="https://tranduythuan.com/" target="_blank" rel="noopener noreferrer" aria-label="Horse Tools">
			<span><?php horsetools_logo(); ?></span>
			</a>
			</div>
			<button type="button" class="sotab sotab-select" onclick="httab(event, 'tab1')"><i class="ti ti-bomb" aria-hidden="true"></i> <?php esc_html_e( 'ABOUT', 'horse-tools' ); ?></button>
			<button type="button" class="sotab" onclick="httab(event, 'tab2')"><i class="ti ti-database" aria-hidden="true"></i> <?php esc_html_e( 'DATABASE', 'horse-tools' ); ?></button>
		</div>
		<div class="ht-main ht-main-nosubmit">
			<!-- about web -->
			<div class="sotab-box htbox" id="tab1">
				<?php include( HORSETOOLS_DIR . 'main/page/ht-about1.php' ); ?>
			</div>
			<!-- about database -->
			<div class="sotab-box htbox" id="tab2" style="display:none">
				<?php include( HORSETOOLS_DIR . 'main/page/ht-about2.php' ); ?>
			</div>
		</div>
	  </div>
      <div class="ht-sidebar">
	  </div>
	</div>	
	</div>
	<?php
	// style horsetools
	require_once( HORSETOOLS_DIR . 'main/style.php' );
	echo ob_get_clean();
}
function horsetools_about_options_link() {
	add_submenu_page( 'horsetools-options', __( 'About', 'horse-tools' ), '<i class="ti ti-bomb" style="width:20px;" aria-hidden="true"></i> ' . esc_html__( 'About', 'horse-tools' ), 'manage_options', 'horsetools-about-options', 'horsetools_about_options_page' );
}
add_action('admin_menu', 'horsetools_about_options_link');

