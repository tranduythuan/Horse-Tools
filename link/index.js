// display none
function getStyle(x, styleProp) {
    if (!x) {
        return '';
    }
    var y = '';
    if (x.currentStyle) {
        y = x.currentStyle[styleProp];
    }
    else if (window.getComputedStyle && document.defaultView) {
        y = document.defaultView.getComputedStyle(x, null).getPropertyValue(styleProp);
    }
    return y;
}
function htnone(e, div_name) {
    var el = div_name ? document.getElementById(div_name) : null;
    if (el) {
        var display = el.style.display || getStyle(el, 'display');
        el.style.display = (display == 'none') ? 'block' : 'none';
        htnone.el = el;
    }
    if (e) {
        if (e.stopPropagation) e.stopPropagation();
        e.cancelBubble = true;
    }
    return false;
}
// link ngoai
document.addEventListener("DOMContentLoaded", function() {
    if (document.getElementById("horseglobal")) {
        const allLinks = document.querySelectorAll("a");
        allLinks.forEach(link => {
            if (link.hostname && link.hostname !== location.hostname) {
                if (!link.hasAttribute("target")) {
                    link.setAttribute("target", "_blank");
                }
                if (!link.getAttribute("rel") || !link.getAttribute("rel").includes("nofollow")) {
                    link.setAttribute("rel", (link.getAttribute("rel") || "") + " nofollow");
                }
            }
        });
    }
});




