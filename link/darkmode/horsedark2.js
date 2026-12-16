document.addEventListener("DOMContentLoaded", function() {
    function safeGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function safeSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    const darkModeToggles = document.querySelectorAll('#ht-darkmode-toggle');
	if (!darkModeToggles || !darkModeToggles.length) return;
    darkModeToggles.forEach(function(darkModeToggle) {
        const moonIcon = darkModeToggle.querySelector('#ht-icon-moon');
        const sunIcon = darkModeToggle.querySelector('#ht-icon-sun');
        if (safeGet('darkmode') === 'enabled') {
            DarkReader.enable({
                brightness: 90,
                contrast: 105,
                sepia: 15
            });
            if (sunIcon) sunIcon.style.display = 'block';
            if (moonIcon) moonIcon.style.display = 'none';
            darkModeToggle.classList.remove('ht-sunmode');
        } else {
            if (sunIcon) sunIcon.style.display = 'none';
            if (moonIcon) moonIcon.style.display = 'block';
            darkModeToggle.classList.add('ht-sunmode');
        }
        darkModeToggle.addEventListener('click', function() {
            if (DarkReader.isEnabled()) {
                DarkReader.disable();
                if (sunIcon) sunIcon.style.display = 'none';
                if (moonIcon) moonIcon.style.display = 'block';
                darkModeToggle.classList.add('ht-sunmode');
                safeSet('darkmode', 'disabled');
            } else {
                DarkReader.enable({
                    brightness: 90,
                    contrast: 105,
                    sepia: 15
                });
                if (sunIcon) sunIcon.style.display = 'block';
                if (moonIcon) moonIcon.style.display = 'none';
                darkModeToggle.classList.remove('ht-sunmode');
                safeSet('darkmode', 'enabled');
            }
        });
    });
});