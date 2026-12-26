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

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    require_once dirname(__FILE__) . '/../class/netatmoIot.class.php';

    ajax::init();

    $action = (string) init('action', '');
    $client = netatmoIot::getClient();

    switch ($action) {
        case 'getAuthUrl':
            $clientId = trim((string) init('client_id', ''));
            $clientSecret = trim((string) init('client_secret', ''));
            $redirectOverride = trim((string) init('redirect_uri_override', ''));

            if ($clientId !== '') {
                config::save('client_id', $clientId, netatmoIot::PLUGIN_ID);
            }
            if ($clientSecret !== '') {
                config::save('client_secret', $clientSecret, netatmoIot::PLUGIN_ID);
            }
            if (init('redirect_uri_override', null) !== null) {
                config::save('redirect_uri_override', $redirectOverride, netatmoIot::PLUGIN_ID);
            }

            $authUrl = $client->createAuthorizationUrl();
            ajax::success([
                'url' => $authUrl,
                'redirect_uri' => netatmoIotClient::getRedirectUri(),
            ]);
            break;

        case 'getConnectionStatus':
            ajax::success($client->getConnectionStatus());
            break;

        case 'refreshToken':
            $client->refreshAccessToken(true);
            ajax::success($client->getConnectionStatus());
            break;

        case 'disconnect':
            $client->disconnect();
            ajax::success($client->getConnectionStatus());
            break;

        case 'sync':
            $stats = netatmoIot::syncHomes(true, true);
            ajax::success($stats);
            break;

        case 'refreshAll':
            $result = netatmoIot::refreshAllHomes(true);
            if ($result['refreshed'] === 0 && !empty($result['errors'])) {
                throw new RuntimeException(implode(' | ', array_values($result['errors'])));
            }
            ajax::success($result);
            break;

        default:
            throw new Exception(__('Aucune méthode correspondante à : ', __FILE__) . $action);
    }
} catch (Throwable $e) {
    $msg = ($e instanceof Exception) ? displayException($e) : $e->getMessage();
    ajax::error($msg, $e->getCode());
}
