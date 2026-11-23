// Collecteur d'offres d'emploi — scripts de l'interface.

document.addEventListener('DOMContentLoaded', function () {
    // Confirmation avant les actions destructrices (suppressions).
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });

    // Rafraîchissement automatique de la page des collectes
    // tant qu'une exécution est en cours.
    if (document.body.dataset.autorefresh === 'true') {
        setTimeout(function () { window.location.reload(); }, 5000);
    }
});
