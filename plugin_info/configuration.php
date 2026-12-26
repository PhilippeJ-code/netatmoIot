<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');

if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

require_once dirname(__FILE__) . '/../core/class/netatmoIotClient.class.php';

$client = new netatmoIotClient();
$status = $client->getConnectionStatus();
$redirectUri = netatmoIotClient::getRedirectUri();
?>

<form class="form-horizontal">
    <fieldset>
        <legend><i class="fas fa-key"></i> {{Application Netatmo Connect (OAuth 2.0)}}</legend>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Client ID}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Identifiant de votre application créée sur dev.netatmo.com}}"></i></sup>
            </label>
            <div class="col-md-6">
                <input class="configKey form-control" data-l1key="client_id" id="netatmoIot_client_id" autocomplete="off" />
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Client Secret}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Clé secrète de votre application sur dev.netatmo.com}}"></i></sup>
            </label>
            <div class="col-md-6">
                <div class="input-group">
                    <input type="password" class="configKey form-control" data-l1key="client_secret" id="netatmoIot_client_secret" autocomplete="off" />
                    <span class="input-group-btn">
                        <a class="btn btn-default" id="bt_netatmoIot_toggleSecret" title="{{Afficher / Masquer}}">
                            <i class="fas fa-eye"></i>
                        </a>
                    </span>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{URL de redirection (Redirect URI)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{URL à copier dans les paramètres de votre application sur dev.netatmo.com}}"></i></sup>
            </label>
            <div class="col-md-6">
                <div class="input-group">
                    <input type="text" class="form-control" id="netatmoIot_redirect_uri" value="<?php echo htmlspecialchars($redirectUri, ENT_QUOTES, 'UTF-8'); ?>" readonly />
                    <span class="input-group-btn">
                        <a class="btn btn-default" id="bt_netatmoIot_copyRedirect" title="{{Copier l'URL}}">
                            <i class="fas fa-copy"></i>
                        </a>
                    </span>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Surcharge URL de redirection (optionnel)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Laissez vide pour utiliser automatiquement l'URL externe Jeedom}}"></i></sup>
            </label>
            <div class="col-md-6">
                <input type="text" class="configKey form-control" data-l1key="redirect_uri_override" id="netatmoIot_redirect_override" placeholder="https://mon-jeedom.exemple.fr/plugins/netatmoIot/core/php/callback.php" />
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Statut de la connexion}}</label>
            <div class="col-md-6" id="netatmoIot_connection_status" style="padding-top: 6px;">
                <?php if ($status['connected']) : ?>
                    <span class="label label-success"><i class="fas fa-check-circle"></i> {{Connecté}}</span>
                    <?php if (!empty($status['expires_at_formatted'])) : ?>
                        <span class="help-inline" style="margin-left: 8px;">{{Expiration du jeton}} : <?php echo htmlspecialchars($status['expires_at_formatted'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                <?php else : ?>
                    <span class="label label-danger"><i class="fas fa-times-circle"></i> {{Non connecté}}</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Actions OAuth 2.0}}</label>
            <div class="col-md-8">
                <a class="btn btn-success" id="bt_netatmoIot_connect">
                    <i class="fas fa-plug"></i> {{Connecter à Netatmo}}
                </a>
                <a class="btn btn-info" id="bt_netatmoIot_refreshToken">
                    <i class="fas fa-sync"></i> {{Tester / Rafraîchir le token}}
                </a>
                <a class="btn btn-primary" id="bt_netatmoIot_syncNow">
                    <i class="fas fa-download"></i> {{Synchroniser les équipements}}
                </a>
                <a class="btn btn-danger" id="bt_netatmoIot_disconnect">
                    <i class="fas fa-unlink"></i> {{Déconnecter}}
                </a>
            </div>
        </div>

        <legend><i class="fas fa-sliders-h"></i> {{Synchronisation & Pilotage Energy}}</legend>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Fréquence de mise à jour (homestatus)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{1 appel API par maison à chaque exécution. 15 minutes recommandé pour préserver les quotas Netatmo.}}"></i></sup>
            </label>
            <div class="col-md-4">
                <select class="configKey form-control" data-l1key="refresh_cron">
                    <option value="cron5">{{Toutes les 5 minutes}}</option>
                    <option value="cron10">{{Toutes les 10 minutes}}</option>
                    <option value="cron15">{{Toutes les 15 minutes (recommandé)}}</option>
                    <option value="cron30">{{Toutes les 30 minutes}}</option>
                    <option value="cronHourly">{{Toutes les heures}}</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Durée par défaut d'une consigne manuelle (minutes)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Durée appliquée lors d'un changement manuel de température ou mode Max. Mettre 0 pour utiliser la durée par défaut configurée dans l'app Netatmo.}}"></i></sup>
            </label>
            <div class="col-md-3">
                <input type="number" min="0" max="1440" step="15" class="configKey form-control" data-l1key="manual_duration" placeholder="180" />
            </div>
        </div>

        <div class="form-group">
            <label class="col-md-4 control-label">{{Création automatique quotidienne}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Crée automatiquement les nouvelles pièces ou modules détectés lors de la synchronisation quotidienne.}}"></i></sup>
            </label>
            <div class="col-md-4">
                <input type="checkbox" class="configKey" data-l1key="auto_create" />
            </div>
        </div>
    </fieldset>
</form>

<script>
(function () {
    function showAjaxError(request, status, error) {
        if (request && typeof request === 'object' && request.message) {
            jeedomUtils.showAlert({ message: request.message, level: 'danger' });
            return;
        }
        if (typeof handleAjaxError === 'function') {
            handleAjaxError(request, status, error);
            return;
        }
        jeedomUtils.showAlert({ message: error || status || '{{Erreur de communication avec le serveur}}', level: 'danger' });
    }

    function renderConnectionStatus(status) {
        const container = document.getElementById('netatmoIot_connection_status');
        if (!container) return;

        container.textContent = '';

        if (status && status.connected) {
            const badge = document.createElement('span');
            badge.className = 'label label-success';
            badge.innerHTML = '<i class="fas fa-check-circle"></i> ';
            badge.appendChild(document.createTextNode('{{Connecté}}'));
            container.appendChild(badge);

            if (status.expires_at_formatted) {
                const exp = document.createElement('span');
                exp.className = 'help-inline';
                exp.style.marginLeft = '8px';
                exp.textContent = '{{Expiration du jeton}} : ' + String(status.expires_at_formatted);
                container.appendChild(exp);
            }
            if (status.scope) {
                const scopeDiv = document.createElement('div');
                const small = document.createElement('small');
                small.textContent = 'Scopes : ' + String(status.scope);
                scopeDiv.appendChild(small);
                container.appendChild(scopeDiv);
            }
        } else {
            const badge = document.createElement('span');
            badge.className = 'label label-danger';
            badge.innerHTML = '<i class="fas fa-times-circle"></i> ';
            badge.appendChild(document.createTextNode('{{Non connecté}}'));
            container.appendChild(badge);
        }
    }

    function reloadConnectionStatus() {
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
            data: { action: 'getConnectionStatus' },
            dataType: 'json',
            success: function (data) {
                if (data.state === 'ok') {
                    renderConnectionStatus(data.result);
                }
            }
        });
    }

    const btnToggleSecret = document.getElementById('bt_netatmoIot_toggleSecret');
    if (btnToggleSecret) {
        btnToggleSecret.addEventListener('click', function () {
            const input = document.getElementById('netatmoIot_client_secret');
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    }

    const btnCopyRedirect = document.getElementById('bt_netatmoIot_copyRedirect');
    if (btnCopyRedirect) {
        btnCopyRedirect.addEventListener('click', function () {
            const input = document.getElementById('netatmoIot_redirect_uri');
            if (!input) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(function () {
                    jeedomUtils.showAlert({ message: '{{URL de redirection copiée dans le presse-papiers}}', level: 'success' });
                });
            } else {
                input.select();
                document.execCommand('copy');
                jeedomUtils.showAlert({ message: '{{URL de redirection copiée}}', level: 'success' });
            }
        });
    }

    const btnConnect = document.getElementById('bt_netatmoIot_connect');
    if (btnConnect) {
        btnConnect.addEventListener('click', function () {
            const clientId = (document.getElementById('netatmoIot_client_id') || {}).value || '';
            const clientSecret = (document.getElementById('netatmoIot_client_secret') || {}).value || '';
            const redirectOverride = (document.getElementById('netatmoIot_redirect_override') || {}).value || '';

            // Open popup synchronously on user click to prevent browser popup blockers
            const popup = window.open('about:blank', 'netatmoIotOAuth', 'width=640,height=780,menubar=no,toolbar=no');

            domUtils.ajax({
                type: 'POST',
                url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                data: {
                    action: 'getAuthUrl',
                    client_id: clientId,
                    client_secret: clientSecret,
                    redirect_uri_override: redirectOverride
                },
                dataType: 'json',
                error: function (request, status, error) {
                    if (popup && !popup.closed) popup.close();
                    showAjaxError(request, status, error);
                },
                success: function (data) {
                    if (data.state !== 'ok') {
                        if (popup && !popup.closed) popup.close();
                        jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                        return;
                    }
                    if (data.result && data.result.redirect_uri) {
                        const redirectInput = document.getElementById('netatmoIot_redirect_uri');
                        if (redirectInput) redirectInput.value = data.result.redirect_uri;
                    }
                    if (popup && !popup.closed) {
                        popup.location.href = data.result.url;
                        popup.focus();
                    } else {
                        const fallback = window.open(data.result.url, 'netatmoIotOAuth', 'width=640,height=780,menubar=no,toolbar=no');
                        if (!fallback) {
                            jeedomUtils.showAlert({
                                message: '{{La fenêtre d\'authentification a été bloquée par votre navigateur. Autorisez les popups pour Jeedom puis réessayez.}}',
                                level: 'warning'
                            });
                        }
                    }
                }
            });
        });
    }

    const btnRefreshToken = document.getElementById('bt_netatmoIot_refreshToken');
    if (btnRefreshToken) {
        btnRefreshToken.addEventListener('click', function () {
            domUtils.ajax({
                type: 'POST',
                url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                data: { action: 'refreshToken' },
                dataType: 'json',
                error: showAjaxError,
                success: function (data) {
                    if (data.state !== 'ok') {
                        jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                        return;
                    }
                    renderConnectionStatus(data.result);
                    jeedomUtils.showAlert({ message: '{{Jeton OAuth2 renouvelé avec succès}}', level: 'success' });
                }
            });
        });
    }

    const btnSyncNow = document.getElementById('bt_netatmoIot_syncNow');
    if (btnSyncNow) {
        btnSyncNow.addEventListener('click', function () {
            jeedomUtils.showAlert({ message: '{{Synchronisation Netatmo Energy en cours...}}', level: 'info' });
            domUtils.ajax({
                type: 'POST',
                url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                data: { action: 'sync' },
                dataType: 'json',
                error: showAjaxError,
                success: function (data) {
                    if (data.state !== 'ok') {
                        jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                        return;
                    }
                    const stats = data.result || {};
                    const total = (stats.homes || 0) + (stats.rooms || 0) + (stats.modules || 0);
                    jeedomUtils.showAlert({
                        message: total > 0
                            ? ('{{Synchronisation réussie}} : ' + (stats.homes || 0) + ' maison(s), ' + (stats.rooms || 0) + ' pièce(s), ' + (stats.modules || 0) + ' module(s) (' + (stats.created || 0) + ' créé(s)).')
                            : '{{Aucun équipement Energy détecté. Vérifiez les logs en mode Debug.}}',
                        level: total > 0 ? 'success' : 'warning'
                    });
                }
            });
        });
    }

    const btnDisconnect = document.getElementById('bt_netatmoIot_disconnect');
    if (btnDisconnect) {
        btnDisconnect.addEventListener('click', function () {
            domUtils.ajax({
                type: 'POST',
                url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                data: { action: 'disconnect' },
                dataType: 'json',
                error: showAjaxError,
                success: function (data) {
                    if (data.state !== 'ok') {
                        jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                        return;
                    }
                    renderConnectionStatus(data.result);
                    jeedomUtils.showAlert({ message: '{{Compte Netatmo déconnecté}}', level: 'info' });
                }
            });
        });
    }

    if (window._netatmoIotOAuthMessageHandler) {
        window.removeEventListener('message', window._netatmoIotOAuthMessageHandler);
    }
    window._netatmoIotOAuthMessageHandler = function (event) {
        if (!event || event.origin !== window.location.origin) {
            return;
        }
        if (event.data && event.data.type === 'netatmoIot:oauth_connected') {
            reloadConnectionStatus();
            jeedomUtils.showAlert({ message: '{{Connexion Netatmo validée ! Vous pouvez maintenant synchroniser vos équipements.}}', level: 'success' });
        }
    };
    window.addEventListener('message', window._netatmoIotOAuthMessageHandler);
})();
</script>
