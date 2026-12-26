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

'use strict';

(function initNetatmoIotPage() {
    function showAjaxError(request, status, error) {
        let msg = '';
        if (request && typeof request === 'object' && request.message) {
            msg = request.message;
        } else if (typeof handleAjaxError === 'function') {
            handleAjaxError(request, status, error);
            return;
        } else {
            msg = error || status || '{{Erreur de communication avec le serveur}}';
        }
        jeedomUtils.showAlert({ message: msg, level: 'danger' });
    }

    function bindPageEvents() {
        const btSync = document.getElementById('bt_syncNetatmoIot');
        if (btSync && btSync.dataset.netatmoBound !== '1') {
            btSync.dataset.netatmoBound = '1';
            btSync.addEventListener('click', function () {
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
                        if (total === 0) {
                            jeedomUtils.showAlert({
                                message: '{{Synchronisation terminée mais aucun équipement Energy trouvé (0 maison, 0 pièce, 0 module). Activez les logs en mode Debug pour voir le détail retourné par Netatmo.}}',
                                level: 'warning'
                            });
                            return;
                        }
                        jeedomUtils.showAlert({
                            message: '{{Synchronisation réussie}} : ' + (stats.homes || 0) + ' maison(s), ' + (stats.rooms || 0) + ' pièce(s), ' + (stats.modules || 0) + ' module(s) (' + (stats.created || 0) + ' créé(s)).',
                            level: 'success'
                        });
                        setTimeout(function () {
                            if (typeof jeedomUtils !== 'undefined' && typeof jeedomUtils.loadPage === 'function') {
                                jeedomUtils.loadPage('index.php?v=d&m=netatmoIot&p=netatmoIot');
                            } else {
                                window.location.reload();
                            }
                        }, 800);
                    }
                });
            });
        }

        const btRefresh = document.getElementById('bt_refreshNetatmoIot');
        if (btRefresh && btRefresh.dataset.netatmoBound !== '1') {
            btRefresh.dataset.netatmoBound = '1';
            btRefresh.addEventListener('click', function () {
                jeedomUtils.showAlert({ message: '{{Rafraîchissement des équipements Netatmo Energy en cours...}}', level: 'info' });
                domUtils.ajax({
                    type: 'POST',
                    url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                    data: { action: 'refreshAll' },
                    dataType: 'json',
                    error: showAjaxError,
                    success: function (data) {
                        if (data.state !== 'ok') {
                            jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                            return;
                        }
                        const res = data.result || {};
                        const errList = res.errors ? Object.values(res.errors) : [];
                        if (errList.length > 0) {
                            jeedomUtils.showAlert({
                                message: '{{Rafraîchissement partiel}} : ' + errList.join(' | '),
                                level: 'warning'
                            });
                            return;
                        }
                        jeedomUtils.showAlert({ message: '{{Rafraîchissement des équipements Netatmo Energy effectué}}', level: 'success' });
                    }
                });
            });
        }

        const btHealth = document.getElementById('bt_healthNetatmoIot');
        if (btHealth && btHealth.dataset.netatmoBound !== '1') {
            btHealth.dataset.netatmoBound = '1';
            btHealth.addEventListener('click', function () {
                if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
                    jeeDialog.dialog({
                        id: 'md_netatmoIotHealth',
                        title: '{{Santé Netatmo IoT}}',
                        contentUrl: 'index.php?v=d&plugin=netatmoIot&modal=health'
                    });
                } else if (typeof $ !== 'undefined' && $('#md_modal').length) {
                    $('#md_modal').dialog({ title: '{{Santé Netatmo IoT}}' });
                    $('#md_modal').load('index.php?v=d&plugin=netatmoIot&modal=health').dialog('open');
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindPageEvents);
    } else {
        bindPageEvents();
    }
})();

function printEqLogic(_eqLogic) {
    const deviceType = (_eqLogic && _eqLogic.configuration && _eqLogic.configuration.device_type) ? _eqLogic.configuration.device_type : '';
    const hasCustomWidget = ['NRV', 'NATherm1', 'OTM'].includes(deviceType);
    document.querySelectorAll('.netatmoIot-room-only').forEach(function (el) {
        el.style.display = (deviceType === 'room') ? '' : 'none';
    });
    document.querySelectorAll('.netatmoIot-widget-only').forEach(function (el) {
        el.style.display = hasCustomWidget ? '' : 'none';
        if (hasCustomWidget) {
            const cb = el.querySelector('input[data-l2key="use_custom_widget"]');
            if (cb && (!_eqLogic.configuration || typeof _eqLogic.configuration.use_custom_widget === 'undefined' || _eqLogic.configuration.use_custom_widget === '')) {
                cb.checked = true;
            }
        }
    });
}

function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        _cmd = { configuration: {} };
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }

    let tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">';
    tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>';
    tr += '<td>';
    tr += '<div class="input-group">';
    tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">';
    tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>';
    tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>';
    tr += '</div>';
    tr += '<span class="cmdAttr" data-l1key="logicalId" style="font-size:11px;opacity:0.65;"></span>';
    tr += '</td>';

    tr += '<td>';
    tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
    tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
    tr += '</td>';

    tr += '<td>';
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> ';
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" />{{Historiser}}</label> ';
    tr += '<div style="margin-top:6px;">';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:70px;display:inline-block;margin-right:4px;">';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:70px;display:inline-block;margin-right:4px;">';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:70px;display:inline-block;">';
    tr += '</div>';
    tr += '</td>';

    tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>';

    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>';
    }
    tr += '</td>';
    tr += '</tr>';

    const tbody = document.querySelector('#table_cmd tbody');
    if (!tbody) return;
    tbody.insertAdjacentHTML('beforeend', tr);

    const newRow = tbody.lastElementChild;
    newRow.setJeeValues(_cmd, '.cmdAttr');
    if (isset(_cmd.type)) {
        const typeSelect = newRow.querySelector('.cmdAttr[data-l1key="type"]');
        if (typeSelect) typeSelect.value = init(_cmd.type);
    }
    jeedom.cmd.changeType(newRow, init(_cmd.subType));
}
