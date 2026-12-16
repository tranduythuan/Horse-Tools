jQuery(document).ready(function($){
    if ($("#googleads").height() > 1) {
        $("#ht-blocker").html("");
    } else {
		$("#ht-blocker").css("display", "block");
		var blockEl = document.getElementById('ht-blockid');
		var htblockid = blockEl && blockEl.dataset && blockEl.dataset.enabled === 'true';
		if (!htblockid) {
			function blockScrollEvent(event) {
			$(window).scrollTop(0);
			}
			$(document).on('scroll', blockScrollEvent);
			$('html, body').css('overflow', 'hidden');
		}
    }
	$( "#ht-blocker-clo" ).click(function() {
		$("#ht-blocker").css("display", "none");
	});
});