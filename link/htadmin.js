// add code color editor
if (window.jQuery) {
    jQuery(document).ready(function($) {
        if (typeof CodeMirror === 'undefined') { return; }
        $('.ht-dev').each(function() {
            var editor = CodeMirror.fromTextArea(this, {
                lineNumbers: true,
                lineWrapping: true,
                matchBrackets: true,
                mode: 'text/x-perl',
                theme: 'cobalt',
                extraKeys: {
                    "Ctrl-Z": "undo",   // hỗ trợ Ctrl + Z để quay lại
                    "Ctrl-Y": "redo",   // hỗ trợ Ctrl + Y để làm lại
                    "Cmd-Z": "undo",    // hỗ trợ Command + Z trên macOS
                    "Cmd-Y": "redo",    // hỗ trợ Command + Y trên macOS
                    "Ctrl-F": "find",   // hỗ trợ Ctrl + F để tìm kiếm
                    "Cmd-F": "find",
                    "Ctrl-H": "replace", // hỗ trợ Ctrl + H để thay thế
                    "Cmd-H": "replace",
                }
            });
            $(this).data('CodeMirrorInstance', editor);
            // dong bo voi textarea
            editor.on('change', function() {
                $(editor.getTextArea()).val(editor.getValue());
            });
        });
    });
}
// tab
function httab(evt, tabname) {
  var i, x, sotab;
  x = document.getElementsByClassName("htbox");
  for (i = 0; i < x.length; i++) {
    x[i].style.display = "none";
  }
  sotab = document.getElementsByClassName("sotab");
  for (i = 0; i < sotab.length; i++) {
    sotab[i].className = sotab[i].className.replace(/\bsotab-select\b/g, "").trim();
  }
  var pane = tabname ? document.getElementById(tabname) : null;
  if (pane) { pane.style.display = "block"; }
  if (evt && evt.currentTarget) {
    evt.currentTarget.className = (evt.currentTarget.className.replace(/\bsotab-select\b/g, "").trim() + " sotab-select").trim();
  }
  if (tabname) {
    try {
      localStorage.setItem('htranksel', tabname);
    } catch (e) {}
  }
  // Refresh CodeMirror instances when revealing hidden tabs.
  if (window.jQuery) {
    window.jQuery('.ht-dev').each(function() {
      var editor = window.jQuery(this).data('CodeMirrorInstance');
      if (editor && typeof editor.refresh === 'function') {
        editor.refresh();
      }
    });
  }
}
function findTabButton(tabId) {
  if (!tabId || !/^[A-Za-z0-9_-]+$/.test(tabId)) {
    return null;
  }
  var buttons = document.querySelectorAll('.sotab');
  for (var i = 0; i < buttons.length; i++) {
    var handler = buttons[i].getAttribute('onclick') || '';
    if (handler.indexOf("'" + tabId + "'") !== -1 || handler.indexOf('"' + tabId + '"') !== -1) {
      return buttons[i];
    }
  }
  return null;
}
function htSelectedRank() {
  var hash = window.location ? (window.location.hash || '') : '';
  if (/^#ht-jump=/.test(hash)) {
    return;
  }
  var hashMatch = /^#([A-Za-z0-9_-]+)$/.exec(hash);
  if (hashMatch) {
    var hashTab = hashMatch[1];
    var hashPane = document.getElementById(hashTab);
    if (hashPane && hashPane.classList && hashPane.classList.contains('sotab-box')) {
      var hashBtn = findTabButton(hashTab);
      if (hashBtn) {
        hashBtn.click();
      } else {
        httab(null, hashTab);
      }
      return;
    }
  }
  var htranksel = null;
  try {
    htranksel = localStorage.getItem('htranksel');
  } catch (e) {}
  if (htranksel && /^[A-Za-z0-9_-]+$/.test(htranksel)) {
    var sotab = findTabButton(htranksel);
    if (sotab) {
      sotab.click();
    }
  }
}
window.ftSelectedRank = htSelectedRank;
document.addEventListener("DOMContentLoaded", function() {
  htSelectedRank();
});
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
// lay images tu media
if (window.jQuery) {
    jQuery(document).ready(function($) {
        $('.ht-selec').click(function(e) {
            e.preventDefault();
            var inputId = $(this).data('input-id');
            openMediaUploader(inputId);
        });

        function openMediaUploader(inputId) {
            if (!inputId || typeof wp === 'undefined' || !wp.media) {
                return;
            }
            var l10n = window.horsetoolsL10n || (window.horsetoolsRegistry && window.horsetoolsRegistry.i18n) || {};
            var customUploader = wp.media({
                title: l10n.mediaTitle || 'Media',
                button: {
                    text: l10n.mediaButton || 'OK'
                },
                multiple: false
            });

            customUploader.on('select', function() {
                var selection = customUploader.state().get('selection').first();
                var attachment = selection ? selection.toJSON() : null;
                if (!attachment || !attachment.url) {
                    return;
                }
                var imageUrl = attachment.url;
                var target = document.getElementById(inputId);
                if (target) {
                    $(target).val(imageUrl).trigger('change');
                    if (typeof Event === 'function') {
                        target.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                } else {
                    $('#' + inputId).val(imageUrl).trigger('change');
                }
            });

            customUploader.open();
        }
    });

    // kiem tra trang thai check
    jQuery(document).ready(function($) {
        $('.toggle-checkbox').each(function() {
            var targetDiv = $('#' + $(this).data('target'));
            if ($(this).is(':checked')) {
                targetDiv.removeClass('noon');
            } else {
                targetDiv.addClass('noon');
            }
            $(this).change(function() {
                if ($(this).is(':checked')) {
                    targetDiv.removeClass('noon');
                } else {
                    targetDiv.addClass('noon');
                }
            });
        });
    });
}

/* ---------------------------------------------------------------------------
   Horse Tools admin UI (inc/ui.php + inc/registry.php)
   ------------------------------------------------------------------------ */
(function () {
	'use strict';

	// Assigned for real on DOMContentLoaded: this file is enqueued in the HEAD
	// (some hosts drop plugin footer scripts), while inc/ui.php prints the
	// registry on admin_footer — so at IIFE time it is always undefined, which
	// silently disabled the whole sidebar (search + "currently enabled").
	var reg = window.horsetoolsRegistry;

	/* ---- Dependent fields ------------------------------------------------
	   Set the real `disabled` attribute. The old approach put
	   pointer-events:none on a wrapper, which blocks the mouse but not the
	   keyboard — so tabbing into a greyed-out card and hitting Space still
	   saved the value, and turning the parent back on later brought a pile of
	   settings alive that the user never knowingly enabled. */
	function syncDependents() {
		document.querySelectorAll('[data-ht-parent]').forEach(function (field) {
			var parent = document.getElementById(field.getAttribute('data-ht-parent'));
			if (!parent) { return; }
			var on = parent.checked;
			field.classList.toggle('ht-dep-off', !on);
			field.querySelectorAll('input, select, textarea, button').forEach(function (el) {
				el.disabled = !on;
			});
		});
	}

	document.addEventListener('change', function (e) {
		if (e.target && e.target.type === 'checkbox') { syncDependents(); }
	});

	function resolveSliderOutput(slider) {
		var targetId = slider.getAttribute('data-target');
		if (targetId) {
			return document.getElementById(targetId);
		}
		var wrap = (typeof slider.closest === 'function' ? slider.closest('.ht-keo') : null) || slider.parentElement;
		var idx = slider.getAttribute('data-index');
		if (wrap) {
			var scopedVal = wrap.querySelector('.ht-slide-val');
			if (scopedVal) { return scopedVal; }
			if (idx && /^[A-Za-z0-9_-]+$/.test(idx)) {
				var scopedDemo = wrap.querySelector('[id="demo' + idx + '"]');
				if (scopedDemo) { return scopedDemo; }
			}
		}
		return (idx && /^[A-Za-z0-9_-]+$/.test(idx)) ? document.getElementById('demo' + idx) : null;
	}

	function initSliders() {
		document.querySelectorAll('.htslide').forEach(function (slider) {
			var output = resolveSliderOutput(slider);
			if (!output) { return; }
			output.textContent = slider.value;
			slider.addEventListener('input', function () {
				output.textContent = this.value;
			});
		});
	}

	function findSettingsForm() {
		var f = document.querySelector('.ht-wrap form[action$="options.php"]');
		if (f) { return f; }
		var forms = document.querySelectorAll('.ht-wrap form[action*="admin-post.php"]');
		for (var i = 0; i < forms.length; i++) {
			if (forms[i].querySelector('input[name="action"][value="horsetools_save"]')) {
				return forms[i];
			}
		}
		return null;
	}

	/* ---- Unsaved-changes bar ---------------------------------------------
	   Twelve copies of a silent auto-save used to POST the entire form on every
	   checkbox change, reporting the result only to console.log. Tell the user
	   instead. */
	function initDirtyBar(form) {
		if (!form) { return; }
		var i18n = (reg && reg.i18n) ? reg.i18n : {};
		var textUnsaved = i18n.unsaved || 'You have unsaved changes.';
		var textSave    = i18n.save || 'Save changes';
		var textDiscard = i18n.discard || 'Discard';
		var bar = null;
		var count = 0;
		var changed = Object.create(null);

		function render() {
			document.body.classList.toggle('ht-is-dirty', count > 0);
			if (!count) {
				if (bar) { bar.remove(); bar = null; }
				return;
			}
			if (!bar) {
				bar = document.createElement('div');
				bar.className = 'ht-dirty-bar';
				bar.setAttribute('role', 'status');
				bar.innerHTML =
					'<span class="ht-dirty-text"></span>' +
					'<button type="button" class="ht-dirty-save"></button>' +
					'<button type="button" class="ht-dirty-discard"></button>';
				bar.querySelector('.ht-dirty-save').textContent = textSave;
				bar.querySelector('.ht-dirty-discard').textContent = textDiscard;
				bar.querySelector('.ht-dirty-save').addEventListener('click', function () {
					window.onbeforeunload = null;
					if (typeof form.requestSubmit === 'function') {
						form.requestSubmit();
					} else {
						form.submit();
					}
				});
				bar.querySelector('.ht-dirty-discard').addEventListener('click', function () {
					window.onbeforeunload = null;
					window.location.reload();
				});
				document.body.appendChild(bar);
			}
			bar.querySelector('.ht-dirty-text').textContent =
				textUnsaved + ' (' + count + ')';
		}

		form.addEventListener('change', function (e) {
			var el = e.target;
			if (!el || !el.name) { return; }
			changed[el.name] = true;
			count = Object.keys(changed).length;
			render();
			window.onbeforeunload = function () { return textUnsaved; };
		});
		form.addEventListener('submit', function () { window.onbeforeunload = null; });
		form.addEventListener('reset', function () {
			changed = Object.create(null);
			count = 0;
			window.onbeforeunload = null;
			render();
		});

		// The Add-code screen has a deliberate quick-save button that posts the
		// form over AJAX. It announces success so the bar can clear itself
		// rather than keep warning about changes that are already saved.
		document.addEventListener('horsetools:saved', function () {
			changed = Object.create(null);
			count = 0;
			window.onbeforeunload = null;
			render();
		});
	}

	/* ---- Sidebar: search + what's enabled --------------------------------- */
	// A search hit points either at an element id or, for controls that have no
	// id (the hand-written screens), at "name:<input name>".
	function resolveTarget(token) {
		if (!token) { return null; }
		if (token.indexOf('name:') === 0) {
			try {
				return document.querySelector('[name="' + token.slice(5).replace(/"/g, '\\"') + '"]');
			} catch (e) { return null; }
		}
		return document.getElementById(token);
	}

	function jumpTo(id) {
		var el = resolveTarget(id);
		if (!el) { return; }
		// Reveal the tab that holds it before scrolling.
		var box = el.closest('.sotab-box');
		if (box && box.id) {
			var btn = document.querySelector('[onclick*="' + box.id + '"]');
			if (btn) { btn.click(); }
		}
		var row = el.closest('.ht-field') || el;
		row.scrollIntoView({ block: 'center', behavior: 'smooth' });
		row.classList.remove('ht-flash');
		void row.offsetWidth;
		row.classList.add('ht-flash');
		if (typeof el.focus === 'function') { el.focus({ preventScroll: true }); }
	}

	// Lowercase + strip Vietnamese diacritics so "bao mat" matches "Bảo mật".
	function normText(s) {
		s = String(s == null ? '' : s).toLowerCase();
		try { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (e) {}
		return s.replace(/đ/g, 'd');
	}

	function listItem(field) {
		var li = document.createElement('li');
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.textContent = field.label || field.key;
		var onOtherPage = field.page && reg.current && field.page !== reg.current;
		var pageTitle = (reg.pages && reg.pages[field.page]) || '';
		var name = field.label || field.key;
		// Don't echo the label back in the crumb: an unlabelled control borrows
		// its section name, which would otherwise read "Buttons — CHAT › Buttons".
		var crumbParts = [onOtherPage ? pageTitle : '', field.tab, field.section]
			.filter(Boolean).filter(function (p) { return p !== name && name.indexOf(p) !== 0; });
		if (crumbParts.length) {
			var crumb = document.createElement('span');
			crumb.className = 'ht-side-crumb';
			crumb.textContent = crumbParts.join(' › ');
			btn.appendChild(crumb);
		}
		btn.addEventListener('click', function () {
			// On this page: open the tab and flash the control. On another page:
			// deep-link there — #ht-jump is handled on load at the destination.
			if (resolveTarget(field.id)) {
				jumpTo(field.id);
			} else if (field.page) {
				window.location.href = 'admin.php?page=' + encodeURIComponent(field.page)
					+ (field.id ? '#ht-jump=' + encodeURIComponent(field.id) : '');
			}
		});
		li.appendChild(btn);
		return li;
	}

	function initSidebar() {
		var host = document.querySelector('.ht-sidebar');
		if (!host || !reg || !Array.isArray(reg.fields) || !reg.fields.length) { return; }

		var search = document.createElement('input');
		search.type = 'search';
		search.className = 'ht-side-search';
		search.placeholder = reg.i18n.search;
		search.setAttribute('aria-label', reg.i18n.search);

		var results = document.createElement('ul');
		results.className = 'ht-side-list';

		var activeTitle = document.createElement('p');
		activeTitle.className = 'ht-side-title';

		var activeList = document.createElement('ul');
		activeList.className = 'ht-side-list';

		host.prepend(activeList);
		host.prepend(activeTitle);
		host.prepend(results);
		host.prepend(search);

		var activeSet = {};
		reg.active.forEach(function (id) { activeSet[id] = true; });
		var activeFields = reg.fields.filter(function (f) { return activeSet[f.id]; });

		activeTitle.textContent = reg.i18n.activeTitle;
		if (activeFields.length) {
			activeTitle.textContent += ' (' + activeFields.length + ')';
			activeFields.forEach(function (f) { activeList.appendChild(listItem(f)); });
		} else {
			var none = document.createElement('p');
			none.className = 'ht-side-empty';
			none.textContent = reg.i18n.noneActive;
			activeList.appendChild(none);
		}

		// Screens themselves are searchable too ("Bảng" finds the Tables page).
		var pageEntries = [];
		Object.keys(reg.pages || {}).forEach(function (slug) {
			pageEntries.push({ id: '', label: reg.pages[slug], tab: '', section: '', page: slug, key: '' });
		});

		search.addEventListener('input', function () {
			var q = normText(search.value.trim());
			results.innerHTML = '';
			var showing = q.length > 0;
			activeTitle.hidden = showing;
			activeList.hidden = showing;
			if (!showing) { return; }

			var pool = pageEntries.concat(reg.fields);
			var hits = pool.filter(function (f) {
				var page = (reg.pages && reg.pages[f.page]) || '';
				// f.kw holds words that should match but not show: the choices of
				// a dropdown, the field's help note.
				return normText(f.label + ' ' + f.key + ' ' + f.section + ' ' + f.tab
					+ ' ' + page + ' ' + (f.kw || '')).indexOf(q) !== -1;
			}).slice(0, 25);

			if (!hits.length) {
				var empty = document.createElement('p');
				empty.className = 'ht-side-empty';
				empty.textContent = reg.i18n.noResults;
				results.appendChild(empty);
				return;
			}
			hits.forEach(function (f) { results.appendChild(listItem(f)); });
		});
	}

	function safeDecode(s) {
		try {
			return decodeURIComponent(s);
		} catch (e) {
			return '';
		}
	}

	function jumpFromHash() {
		var m = /#ht-jump=([^&]+)/.exec(location.hash || '');
		if (!m) { return; }
		var id = safeDecode(m[1]);
		if (id) { jumpTo(id); }
	}
	// Health-card "fix" links (and any link carrying #ht-jump=<field-id>) open
	// the right tab and scroll to the exact control, instead of just reloading
	// the page to its default tab.
	document.addEventListener('click', function (e) {
		var a = e.target.closest('a[href*="#ht-jump="]');
		if (!a) { return; }
		var m = /#ht-jump=([^&]+)/.exec(a.getAttribute('href') || '');
		if (!m) { return; }
		var id = safeDecode(m[1]);
		if (id && resolveTarget(id)) { e.preventDefault(); jumpTo(id); }
	});
	window.addEventListener('hashchange', jumpFromHash);

	document.addEventListener('DOMContentLoaded', function () {
		reg = window.horsetoolsRegistry || reg;
		initSliders();
		syncDependents();
		initSidebar();
		initDirtyBar(findSettingsForm());
		jumpFromHash();
	});
})();
