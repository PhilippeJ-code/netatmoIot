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

declare(strict_types=1);

if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}

require_once dirname(__FILE__) . '/../../core/class/netatmoIot.class.php';

$plugin = plugin::byId('netatmoIot');
$eqLogics = eqLogic::byType($plugin->getId());
$client = netatmoIot::getClient();
$connStatus = $client->getConnectionStatus();

$lastSyncAt = (int) config::byKey('last_sync_at', 'netatmoIot', 0);
$refreshCron = (string) config::byKey('refresh_cron', 'netatmoIot', 'cron15');

$cronLabels = [
    'cron5' => '{{Toutes les 5 minutes}}',
    'cron10' => '{{Toutes les 10 minutes}}',
    'cron15' => '{{Toutes les 15 minutes}}',
    'cron30' => '{{Toutes les 30 minutes}}',
    'cronHourly' => '{{Toutes les heures}}',
];

$typeOrder = [
    'home' => 1,
    'room' => 2,
    'NAPlug' => 3,
    'OTH' => 4,
    'NATherm1' => 5,
    'OTM' => 6,
    'NRV' => 7,
];

$typeLabels = [
    'home' => '{{Maison}}',
    'room' => '{{Pièce}}',
    'NAPlug' => '{{Relais}} (NAPlug)',
    'OTH' => '{{Relais OpenTherm}} (OTH)',
    'NATherm1' => '{{Thermostat}} (NATherm1)',
    'OTM' => '{{Thermostat Modulant}} (OTM)',
    'NRV' => '{{Vanne}} (NRV)',
];

usort($eqLogics, static function ($a, $b) use ($typeOrder): int {
    $ta = (string) $a->getConfiguration('device_type', '');
    $tb = (string) $b->getConfiguration('device_type', '');
    $oa = $typeOrder[$ta] ?? 99;
    $ob = $typeOrder[$tb] ?? 99;
    if ($oa !== $ob) {
        return $oa <=> $ob;
    }
    return strcasecmp((string) $a->getName(), (string) $b->getName());
});

$readCmdVal = static function ($eqLogic, string $logicalId, $default = null) {
    $cmd = $eqLogic->getCmd('info', $logicalId);
    if (!$cmd instanceof cmd) {
        return $default;
    }
    $val = $cmd->execCmd();
    return ($val === null || $val === '') ? $default : $val;
};

$getLastUpdate = static function ($eqLogic): string {
    $lastComm = (string) $eqLogic->getStatus('lastCommunication', '');
    if ($lastComm !== '') {
        return $lastComm;
    }
    $latest = '';
    foreach ($eqLogic->getCmd('info') as $cmd) {
        $d = (string) $cmd->getValueDate();
        if ($d !== '' && ($latest === '' || strcmp($d, $latest) > 0)) {
            $latest = $d;
        }
    }
    return $latest;
};

$counts = [
    'home' => 0,
    'room' => 0,
    'module' => 0,
    'offline' => 0,
    'low_battery' => 0,
];

$rows = [];
foreach ($eqLogics as $eqLogic) {
    $deviceType = (string) $eqLogic->getConfiguration('device_type', '');
    if ($deviceType === 'home') {
        $counts['home']++;
    } elseif ($deviceType === 'room') {
        $counts['room']++;
    } else {
        $counts['module']++;
    }

    $reachable = $readCmdVal($eqLogic, 'reachable', null);
    if ($reachable !== null && (int) $reachable === 0) {
        $counts['offline']++;
    }

    $batteryPct = $readCmdVal($eqLogic, 'battery_percent', null);
    if (is_numeric($batteryPct) && (int) $batteryPct <= 20) {
        $counts['low_battery']++;
    }

    $rows[] = [
        'eqLogic' => $eqLogic,
        'deviceType' => $deviceType,
        'reachable' => $reachable,
        'batteryPct' => is_numeric($batteryPct) ? (int) $batteryPct : null,
        'batteryState' => (string) ($readCmdVal($eqLogic, 'battery_state', '') ?? ''),
        'batteryLevel' => $readCmdVal($eqLogic, 'battery_level', null),
        'rfStrength' => $readCmdVal($eqLogic, 'rf_strength', null),
        'wifiStrength' => $readCmdVal($eqLogic, 'wifi_strength', null),
        'firmware' => (string) ($readCmdVal($eqLogic, 'firmware_revision', '') ?? ''),
        'boilerStatus' => $readCmdVal($eqLogic, 'boiler_status', null),
        'roomTemp' => $readCmdVal($eqLogic, 'therm_measured_temperature', null),
        'roomSetpoint' => $readCmdVal($eqLogic, 'therm_setpoint_temperature', null),
        'roomMode' => (string) ($readCmdVal($eqLogic, 'therm_setpoint_mode', '') ?? ''),
        'heatingPower' => $readCmdVal($eqLogic, 'heating_power_request', null),
        'openWindow' => $readCmdVal($eqLogic, 'open_window', null),
        'homeMode' => (string) ($readCmdVal($eqLogic, 'therm_mode', '') ?? ''),
        'scheduleName' => (string) ($readCmdVal($eqLogic, 'schedule_name', '') ?? ''),
        'heatingRoomsCount' => $readCmdVal($eqLogic, 'heating_rooms_count', null),
        'lastUpdate' => $getLastUpdate($eqLogic),
    ];
}
?>

<div class="netatmoIot-health-summary" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px;padding:10px 12px;border:1px solid rgba(128,128,128,0.25);border-radius:8px;align-items:center;justify-content:space-between;">
    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;">
        <span>
            <strong>{{API Netatmo}} :</strong>
            <?php if (!empty($connStatus['connected'])) : ?>
                <span class="label label-success"><i class="fas fa-check-circle"></i> {{Connecté}}</span>
            <?php else : ?>
                <span class="label label-danger"><i class="fas fa-times-circle"></i> {{Non connecté}}</span>
            <?php endif; ?>
        </span>
        <?php if (!empty($connStatus['expires_at_formatted'])) : ?>
            <span><strong>{{Expiration jeton}} :</strong> <span class="label label-info"><?php echo htmlspecialchars((string) $connStatus['expires_at_formatted'], ENT_QUOTES, 'UTF-8'); ?></span></span>
        <?php endif; ?>
        <span><strong>{{Fréquence}} :</strong> <span class="label label-default"><?php echo $cronLabels[$refreshCron] ?? htmlspecialchars($refreshCron, ENT_QUOTES, 'UTF-8'); ?></span></span>
        <span><strong>{{Dernière synchro}} :</strong> <span class="label label-default"><?php echo $lastSyncAt > 0 ? date('Y-m-d H:i:s', $lastSyncAt) : '{{Jamais}}'; ?></span></span>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
        <span class="label label-info"><?php echo $counts['home']; ?> {{maison(s)}}</span>
        <span class="label label-info"><?php echo $counts['room']; ?> {{pièce(s)}}</span>
        <span class="label label-info"><?php echo $counts['module']; ?> {{module(s)}}</span>
        <?php if ($counts['offline'] > 0) : ?>
            <span class="label label-danger"><?php echo $counts['offline']; ?> {{hors ligne}}</span>
        <?php endif; ?>
        <?php if ($counts['low_battery'] > 0) : ?>
            <span class="label label-warning"><?php echo $counts['low_battery']; ?> {{batterie faible}}</span>
        <?php endif; ?>
        <a class="btn btn-xs btn-primary" id="bt_netatmoIot_healthRefresh" style="margin-left:6px;">
            <i class="fas fa-sync-alt"></i> {{Rafraîchir}}
        </a>
    </div>
</div>

<table class="table table-condensed tablesorter" id="table_healthNetatmoIot">
    <thead>
        <tr>
            <th>{{Équipement}}</th>
            <th>{{Type}}</th>
            <th>{{Maison / Pièce}}</th>
            <th>{{Identifiant}}</th>
            <th>{{Statut}}</th>
            <th>{{État / Chauffe}}</th>
            <th>{{Batterie}}</th>
            <th>{{Signal}}</th>
            <th>{{Firmware}}</th>
            <th>{{Dernière mise à jour}}</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($rows)) : ?>
            <tr>
                <td colspan="10" class="text-center">{{Aucun équipement Netatmo Energy trouvé.}}</td>
            </tr>
        <?php else : ?>
            <?php foreach ($rows as $row) : ?>
                <?php
                /** @var netatmoIot $eq */
                $eq = $row['eqLogic'];
                $deviceType = $row['deviceType'];
                $homeName = (string) $eq->getConfiguration('home_name', '');
                $roomName = (string) $eq->getConfiguration('room_name', '');
                $location = $homeName;
                if ($roomName !== '' && $deviceType !== 'home') {
                    $location .= ($location !== '' ? ' / ' : '') . $roomName;
                }

                $identifier = (string) $eq->getConfiguration('module_id', '');
                if ($identifier === '') {
                    $identifier = $deviceType === 'room'
                        ? (string) $eq->getConfiguration('room_id', '')
                        : (string) $eq->getConfiguration('home_id', '');
                }
                ?>
                <tr>
                    <td>
                        <img src="<?php echo htmlspecialchars($eq->getImage(), ENT_QUOTES, 'UTF-8'); ?>" style="height:22px;width:22px;margin-right:6px;vertical-align:middle;" alt="" />
                        <a href="<?php echo htmlspecialchars($eq->getLinkToConfiguration(), ENT_QUOTES, 'UTF-8'); ?>" style="text-decoration:none;"><?php echo $eq->getHumanName(true); ?></a>
                        <?php if (!$eq->getIsEnable()) : ?>
                            <span class="label label-default" style="margin-left:4px;">{{Désactivé}}</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="label label-info"><?php echo $typeLabels[$deviceType] ?? htmlspecialchars($deviceType !== '' ? $deviceType : 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars($location !== '' ? $location : '-', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><span style="font-family:monospace;font-size:0.9em;"><?php echo htmlspecialchars($identifier !== '' ? $identifier : '-', ENT_QUOTES, 'UTF-8'); ?></span></td>
                    <td>
                        <?php if ($row['reachable'] === null) : ?>
                            <span class="label label-default">N/A</span>
                        <?php elseif ((int) $row['reachable'] === 1) : ?>
                            <span class="label label-success">{{En ligne}}</span>
                        <?php else : ?>
                            <span class="label label-danger">{{Hors ligne}}</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($deviceType === 'room') : ?>
                            <?php
                            $t = is_numeric($row['roomTemp']) ? number_format((float) $row['roomTemp'], 1, '.', '') . ' °C' : '--';
                            $sp = is_numeric($row['roomSetpoint']) ? number_format((float) $row['roomSetpoint'], 1, '.', '') . ' °C' : '--';
                            $hp = is_numeric($row['heatingPower']) ? (int) $row['heatingPower'] : 0;
                            ?>
                            <span class="label label-default"><?php echo $t; ?> &rarr; <?php echo $sp; ?></span>
                            <?php if ($hp > 0) : ?>
                                <span class="label label-warning"><i class="fas fa-fire"></i> <?php echo $hp; ?>%</span>
                            <?php endif; ?>
                            <?php if ($row['roomMode'] !== '') : ?>
                                <span class="label label-info"><?php echo htmlspecialchars($row['roomMode'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($row['openWindow'])) : ?>
                                <span class="label label-danger"><i class="fas fa-wind"></i> {{Fenêtre}}</span>
                            <?php endif; ?>
                        <?php elseif ($deviceType === 'home') : ?>
                            <?php if ($row['homeMode'] !== '') : ?>
                                <span class="label label-info"><?php echo htmlspecialchars($row['homeMode'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <?php if ($row['scheduleName'] !== '') : ?>
                                <span class="label label-default"><?php echo htmlspecialchars($row['scheduleName'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                            <?php if (is_numeric($row['heatingRoomsCount'])) : ?>
                                <span class="label <?php echo ((int) $row['heatingRoomsCount'] > 0) ? 'label-warning' : 'label-default'; ?>">
                                    <i class="fas fa-fire"></i> <?php echo (int) $row['heatingRoomsCount']; ?>
                                </span>
                            <?php endif; ?>
                        <?php elseif ($row['boilerStatus'] !== null) : ?>
                            <?php if ((int) $row['boilerStatus'] === 1) : ?>
                                <span class="label label-warning"><i class="fas fa-fire"></i> {{Chaudière ON}}</span>
                            <?php else : ?>
                                <span class="label label-default">{{Chaudière OFF}}</span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span>-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['batteryPct'] !== null) : ?>
                            <?php
                            $batClass = $row['batteryPct'] <= 20 ? 'label-danger' : ($row['batteryPct'] <= 50 ? 'label-warning' : 'label-success');
                            $batTitle = trim($row['batteryState'] . (is_numeric($row['batteryLevel']) ? ' (' . (int) $row['batteryLevel'] . ' mV)' : ''));
                            ?>
                            <span class="label <?php echo $batClass; ?>" title="<?php echo htmlspecialchars($batTitle, ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-battery-three-quarters"></i> <?php echo $row['batteryPct']; ?>%
                            </span>
                        <?php elseif (in_array($deviceType, ['NAPlug', 'OTH'], true)) : ?>
                            <span class="label label-primary"><i class="fas fa-plug"></i> {{Secteur}}</span>
                        <?php else : ?>
                            <span>-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (is_numeric($row['rfStrength'])) : ?>
                            <?php
                            $rf = (int) $row['rfStrength'];
                            $rfBars = netatmoIot::computeRfBars($rf);
                            $rfClass = $rfBars >= 3 ? 'label-success' : ($rfBars === 2 ? 'label-warning' : 'label-danger');
                            ?>
                            <span class="label <?php echo $rfClass; ?>" title="{{Signal RF Netatmo (plus la valeur est basse, meilleur est le signal)}}">
                                RF <?php echo $rf; ?> (<?php echo $rfBars; ?>/4)
                            </span>
                        <?php elseif (is_numeric($row['wifiStrength'])) : ?>
                            <?php
                            $wifi = (int) $row['wifiStrength'];
                            $wifiClass = $wifi <= 70 ? 'label-success' : ($wifi <= 85 ? 'label-warning' : 'label-danger');
                            ?>
                            <span class="label <?php echo $wifiClass; ?>" title="{{Signal Wi-Fi Netatmo (plus la valeur est basse, meilleur est le signal)}}">
                                <i class="fas fa-wifi"></i> <?php echo $wifi; ?>
                            </span>
                        <?php else : ?>
                            <span>-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo $row['firmware'] !== '' ? '<span class="label label-default">v' . htmlspecialchars($row['firmware'], ENT_QUOTES, 'UTF-8') . '</span>' : '-'; ?>
                    </td>
                    <td>
                        <span class="label label-info"><?php echo $row['lastUpdate'] !== '' ? htmlspecialchars($row['lastUpdate'], ENT_QUOTES, 'UTF-8') : '-'; ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<script>
(function () {
    if (typeof jeedomUtils !== 'undefined' && typeof jeedomUtils.initTableSorter === 'function') {
        jeedomUtils.initTableSorter();
    }

    const btnRefresh = document.getElementById('bt_netatmoIot_healthRefresh');
    if (btnRefresh && btnRefresh.dataset.netatmoBound !== '1') {
        btnRefresh.dataset.netatmoBound = '1';
        btnRefresh.addEventListener('click', function () {
            const icon = btnRefresh.querySelector('i');
            if (icon) icon.classList.add('fa-spin');
            btnRefresh.classList.add('disabled');

            domUtils.ajax({
                type: 'POST',
                url: 'plugins/netatmoIot/core/ajax/netatmoIot.ajax.php',
                data: { action: 'refreshAll' },
                dataType: 'json',
                error: function (request, status, error) {
                    if (icon) icon.classList.remove('fa-spin');
                    btnRefresh.classList.remove('disabled');
                    const msg = (request && typeof request === 'object' && request.message) ? request.message : (error || status || '{{Erreur de rafraîchissement}}');
                    jeedomUtils.showAlert({ message: msg, level: 'danger' });
                },
                success: function (data) {
                    if (data.state !== 'ok') {
                        if (icon) icon.classList.remove('fa-spin');
                        btnRefresh.classList.remove('disabled');
                        jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                        return;
                    }
                    const res = data.result || {};
                    const errList = res.errors ? Object.values(res.errors) : [];
                    if (errList.length > 0) {
                        jeedomUtils.showAlert({ message: '{{Rafraîchissement partiel}} : ' + errList.join(' | '), level: 'warning' });
                    }
                    if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.dialog === 'function') {
                        jeeDialog.dialog({
                            id: 'md_netatmoIotHealth',
                            title: '{{Santé Netatmo IoT}}',
                            contentUrl: 'index.php?v=d&plugin=netatmoIot&modal=health'
                        });
                    } else if (typeof $ !== 'undefined' && $('#md_modal').length) {
                        $('#md_modal').load('index.php?v=d&plugin=netatmoIot&modal=health');
                    }
                }
            });
        });
    }
})();
</script>
