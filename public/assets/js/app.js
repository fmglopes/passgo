// PASS GO: tiny progressive enhancement. The app works without this file.
(function () {
    'use strict';

    document.documentElement.classList.add('js');

    // Document checklist: save automatically when a box is ticked.
    document.querySelectorAll('form[data-autosubmit]').forEach(function (form) {
        form.addEventListener('change', function (event) {
            if (event.target && event.target.type === 'checkbox') {
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });
    });

    // Staffed points: "Sort by distance from me". Without JavaScript or without permission the list stays A to Z.
    var geoButton = document.getElementById('use-location');
    var geoForm = document.getElementById('point-search');
    if (geoButton && geoForm && navigator.geolocation) {
        geoButton.hidden = false;
        geoButton.addEventListener('click', function () {
            geoButton.disabled = true;
            navigator.geolocation.getCurrentPosition(function (pos) {
                document.getElementById('geo-lat').value = pos.coords.latitude.toFixed(4);
                document.getElementById('geo-lng').value = pos.coords.longitude.toFixed(4);
                geoForm.submit();
            }, function () {
                geoButton.disabled = false;
                geoButton.textContent = 'Location is off: showing A to Z';
            }, { timeout: 8000 });
        });
    }
})();
