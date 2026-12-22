(() => {
    'use strict';
    const root = document.querySelector('.wrap.cfc');
    if (!root) return;
    const feedback = root.querySelector('#cfc-feedback');
    for (const button of root.querySelectorAll('[data-cfc-copy]')) {
        const field = document.getElementById(button.dataset.cfcCopy);
        button.addEventListener('click', async () => {
            if (!field.value) return;
            try {
                await navigator.clipboard.writeText(field.value);
                feedback.textContent = 'Copie effectuée.';
            } catch {
                field.focus();
                field.select();
                feedback.textContent = 'Valeur sélectionnée. Utilisez la commande Copier du navigateur.';
            }
        });
    }
    const secret = root.querySelector('#cfc-secret');
    if (secret) {
        window.addEventListener('pagehide', () => {
            secret.value = '';
            secret.removeAttribute('value');
            secret.closest('.cfc-secret').replaceChildren('Secret masqué. Renouvelez-le si nécessaire.');
        }, {once: true});
    }
    const portal = root.querySelector('#cfc-portal');
    const preview = root.querySelector('#cfc-preview');
    if (portal && preview) {
        const showReturn = () => {
            const origin = portal.value.trim().replace(/\/$/, '');
            preview.textContent = /^https:\/\/[a-z0-9.-]+\.[a-z][a-z0-9-]+$/i.test(origin)
                ? 'Adresse de retour autorisée · ' + origin + '/?action=oidcCallback' : '';
        };
        portal.addEventListener('input', showReturn);
        showReturn();
    }
})();
