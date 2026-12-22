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

require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
require_once dirname(__FILE__) . '/../class/netatmoIotClient.class.php';

$success = false;
$title = 'Connexion Netatmo IoT';
$message = '';

try {
    $error = (string) init('error', '');
    if ($error !== '') {
        $errorDescription = (string) init('error_description', '');
        throw new RuntimeException('Autorisation refusée par Netatmo : ' . $error . ($errorDescription !== '' ? ' (' . $errorDescription . ')' : ''));
    }

    $code = (string) init('code', '');
    $state = (string) init('state', '');

    if ($code === '' || $state === '') {
        throw new RuntimeException('Paramètres OAuth2 manquants (code ou state).');
    }

    $client = new netatmoIotClient();
    if (!$client->validateOAuthState($state)) {
        throw new RuntimeException('Jeton de sécurité OAuth2 (state) invalide ou expiré. Veuillez relancer la connexion depuis Jeedom.');
    }

    $status = $client->exchangeAuthorizationCode($code);
    $success = true;
    $message = 'Votre compte Netatmo est maintenant connecté à Jeedom (expiration du jeton : ' . ($status['expires_at_formatted'] ?? '') . '). Vous pouvez fermer cette fenêtre.';
} catch (Throwable $e) {
    log::add('netatmoIot', 'error', 'Échec du callback OAuth2 : ' . $e->getMessage());
    $message = $e->getMessage();
}

$safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
$safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
$badgeBg = $success ? '#16a34a' : '#dc2626';
$badgeText = $success ? 'Connexion réussie' : 'Erreur de connexion';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $safeTitle; ?></title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #0f172a;
            color: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            padding: 16px;
        }
        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            max-width: 520px;
            width: 100%;
            padding: 28px;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.35);
        }
        .badge {
            display: inline-block;
            background: <?php echo $badgeBg; ?>;
            color: #ffffff;
            font-size: 13px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        h1 {
            font-size: 20px;
            margin: 0 0 12px 0;
        }
        p {
            line-height: 1.5;
            color: #cbd5e1;
            margin: 0 0 20px 0;
        }
        button {
            background: #38bdf8;
            color: #0f172a;
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover {
            background: #7dd3fc;
        }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge"><?php echo $badgeText; ?></span>
        <h1><?php echo $safeTitle; ?></h1>
        <p><?php echo $safeMessage; ?></p>
        <button type="button" onclick="window.close();">Fermer la fenêtre</button>
    </div>
    <?php if ($success) : ?>
    <script>
        if (window.opener && !window.opener.closed) {
            try {
                window.opener.postMessage({ type: 'netatmoIot:oauth_connected' }, window.location.origin);
            } catch (e) {}
        }
    </script>
    <?php endif; ?>
</body>
</html>
