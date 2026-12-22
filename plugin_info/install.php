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

function netatmoIot_install(): void {
    if (config::byKey('refresh_cron', 'netatmoIot', '') === '') {
        config::save('refresh_cron', 'cron15', 'netatmoIot');
    }
    if (config::byKey('manual_duration', 'netatmoIot', '') === '') {
        config::save('manual_duration', 180, 'netatmoIot');
    }
    if (config::byKey('auto_create', 'netatmoIot', '') === '') {
        config::save('auto_create', 1, 'netatmoIot');
    }
}

function netatmoIot_update(): void {
    netatmoIot_install();
    foreach (eqLogic::byType('netatmoIot') as $eqLogic) {
        if ($eqLogic instanceof netatmoIot) {
            $eqLogic->applyDeviceConfig();
            if (method_exists($eqLogic, 'emptyCacheWidget')) {
                $eqLogic->emptyCacheWidget();
            }
        }
    }
}

function netatmoIot_remove(): void {
    $keysToClean = [
        'access_token',
        'refresh_token',
        'expires_at',
        'oauth_scope',
        'last_sync_at',
    ];
    foreach ($keysToClean as $key) {
        config::remove($key, 'netatmoIot');
    }
    cache::byKey('netatmoIot::oauth_state')->remove();
}
