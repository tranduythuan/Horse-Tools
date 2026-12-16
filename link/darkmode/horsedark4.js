document.addEventListener("DOMContentLoaded", function() {
    function safeSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    const darkReaderConfig = {
        brightness: 90,
        contrast: 105,
        sepia: 15
    };
    const prefersDarkScheme = window.matchMedia("(prefers-color-scheme: dark)");
    if (prefersDarkScheme.matches) {
        DarkReader.enable(darkReaderConfig);
        safeSet('darkmode', 'enabled');
    } else {
        DarkReader.disable();
        safeSet('darkmode', 'disabled');
    }
    prefersDarkScheme.addEventListener('change', function(event) {
        if (event.matches) {  
            DarkReader.enable(darkReaderConfig);
            safeSet('darkmode', 'enabled');
        } else { 
            DarkReader.disable();
            safeSet('darkmode', 'disabled');
        }
    });
});
