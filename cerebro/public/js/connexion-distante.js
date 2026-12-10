function t(texte, valeur) {
    // Traduction par le dictionnaire de cerebro.js (langue de l'utilisateur)
    if (window.Cerebro && Cerebro.t) return Cerebro.t(texte, valeur);
    return valeur === undefined ? texte : texte.replace('%s', valeur);
}

document.addEventListener('click', function (e) {
    var link = e.target.closest('a[data-maj-connexion]');
    if (!link) return;

    e.preventDefault();
    lancerMajConnexion({
        url: link.dataset.majUrl,
        urlIp: link.dataset.majUrlIp,
        confirmMessage: link.dataset.confirmMessage,
    });
});

function lancerMajConnexion(config) {
    if (config.confirmMessage && !confirm(config.confirmMessage)) {
        return;
    }

    fetch(config.url, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
        .then(function (res) { return res.json(); })
        .then(function (data) { traiterReponseConnexion(data, config); })
        .catch(function () { alert(t('Erreur lors de la mise à jour.')); });
}

function traiterReponseConnexion(data, config) {
    if (data.status === 'ok') {
        window.location.reload();
    } else if (data.status === 'ip_manquante') {
        // OS demandé seulement pour OpenVPN / OS asked for OpenVPN only
        config.osRequis = data.osRequis !== false;
        ouvrirModaleIp(config, data.message, false, data.ipExistante || '');
    } else if (data.status === 'ip_deja_utilisee' || data.status === 'os_invalide') {
        ouvrirModaleIp(config, data.message, true);
    } else if (data.status === 'erreur') {
        // Refusé par le serveur VPN : réponse du serveur / Refused by the VPN server: server answer
        alert(data.message);
        window.location.reload();
    }
}

// Texte affiché tel quel (raison venant de la base externe : login, plage IP) / Text shown as is (reason from the external database)
function echapperHtml(texte) {
    var d = document.createElement('div');
    d.textContent = texte == null ? '' : String(texte);
    return d.innerHTML;
}

function ouvrirModaleIp(config, message, isErreur, ipPrecedente, osPrecedent) {
    isErreur = isErreur || false;
    ipPrecedente = ipPrecedente || '';
    osPrecedent = osPrecedent || '';

    var modaleExistante = document.getElementById('modalIpManuelle');
    if (modaleExistante) modaleExistante.remove();

    var alerteClass = isErreur ? 'alert-danger' : 'alert-warning';

    var modaleHtml =
        '<div class="modal fade" id="modalIpManuelle" tabindex="-1">' +
        '  <div class="modal-dialog">' +
        '    <div class="modal-content">' +
        '      <div class="modal-header">' +
        '        <h5 class="modal-title">' + t('Adresse IP manquante') + '</h5>' +
        '        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' + t('Fermer') + '"></button>' +
        '      </div>' +
        '      <div class="modal-body">' +
        '        <div class="alert ' + alerteClass + '">' + echapperHtml(message) + '</div>' +
        '        <label for="ip_manuelle_input">' + t('Saisir une adresse IP :') + '</label>' +
        '        <input type="text" class="form-control" id="ip_manuelle_input" value="' + ipPrecedente + '" placeholder="' + t('ex: 10.0.0.5') + '">' +
        (config.osRequis !== false ?
        '        <label for="os_manuel_select" class="mt-3">' + t('Système d\'exploitation :') + '</label>' +
        '        <select class="form-select" id="os_manuel_select">' +
        '          <option value="" ' + (osPrecedent === '' ? 'selected' : '') + ' disabled>' + t('-- Choisir --') + '</option>' +
        '          <option value="WINDOWS" ' + (osPrecedent === 'WINDOWS' ? 'selected' : '') + '>Windows</option>' +
        '          <option value="UBUNTU" ' + (osPrecedent === 'UBUNTU' ? 'selected' : '') + '>Linux (Ubuntu)</option>' +
        '        </select>' : '') +
        '      </div>' +
        '      <div class="modal-footer">' +
        '        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">' + t('Annuler') + '</button>' +
        '        <button type="button" class="btn btn-primary" id="btnValiderIpManuelle">' + t('Valider') + '</button>' +
        '      </div>' +
        '    </div>' +
        '  </div>' +
        '</div>';

    document.body.insertAdjacentHTML('beforeend', modaleHtml);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIpManuelle')).show();

    document.getElementById('btnValiderIpManuelle').addEventListener('click', function () {
        var ip = document.getElementById('ip_manuelle_input').value.trim();
        var choixOs = document.getElementById('os_manuel_select');
        var os = choixOs ? choixOs.value : '';

        if (ip === '') {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIpManuelle')).hide();
            return;
        }

        if (choixOs && os === '') {
            alert(t("Veuillez sélectionner un système d'exploitation."));
            return;
        }

        fetch(config.urlIp, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: 'ip_manuelle=' + encodeURIComponent(ip) + '&os_manuel=' + encodeURIComponent(os),
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.status === 'ok') {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIpManuelle')).hide();
                    window.location.reload();
                } else if (data.status === 'ip_deja_utilisee' || data.status === 'os_invalide') {
                    ouvrirModaleIp(config, data.message, true, ip, os);
                } else if (data.status === 'erreur') {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalIpManuelle')).hide();
                    alert(data.message);
                    window.location.reload();
                }
            })
            .catch(function () { alert(t("Erreur lors de l'enregistrement.")); });
    });
}