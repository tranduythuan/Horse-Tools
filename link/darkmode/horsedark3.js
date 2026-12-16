document.addEventListener("DOMContentLoaded", function() {
    function safeGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function safeSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    const darkModeToggles = document.querySelectorAll('[id^="ht-darkmode-switch-"]');
	if (!darkModeToggles || !darkModeToggles.length) return;
    darkModeToggles.forEach(function(darkModeToggle) {
        const uniqueId = darkModeToggle.id;
        const checkbox = document.getElementById(uniqueId);
        if (!checkbox) return;
        if (safeGet('darkmode') === 'enabled') {
            DarkReader.enable({
                brightness: 90,
                contrast: 105,
                sepia: 15
            });
            checkbox.checked = true;
        } else {
            checkbox.checked = false;
        }
        checkbox.addEventListener('change', function() {
            if (checkbox.checked) {
                DarkReader.enable({
                    brightness: 90,
                    contrast: 105,
                    sepia: 15
                });
                safeSet('darkmode', 'enabled');
            } else {
                DarkReader.disable();
                safeSet('darkmode', 'disabled');
            }
        });
    });
});
