# Plugin Netatmo IoT (Energy)

Plugin Jeedom 4.4+ (PHP 8.x) permettant de se connecter à l'API officielle **Netatmo Connect** en OAuth 2.0 pour superviser et piloter les équipements **Netatmo Energy** (Maisons, Pièces, Relais `NAPlug` / `OTH`, Thermostats `NATherm1` / `OTM`, Vannes thermostatiques `NRV`).

## Prérequis

- Jeedom **4.4** ou supérieur
- **PHP 8.0+** avec l'extension `curl`
- Un accès externe HTTPS configuré sur Jeedom (nécessaire pour le retour OAuth 2.0)
- Un compte développeur gratuit sur [dev.netatmo.com](https://dev.netatmo.com/)

## Configuration pas à pas

1. Rendez-vous sur [dev.netatmo.com](https://dev.netatmo.com/) et créez une nouvelle application (**My Apps > Create**).
2. Copiez le **Client ID** et le **Client Secret** dans la page de configuration du plugin **Netatmo IoT** dans Jeedom.
3. Copiez l'**URL de redirection (Redirect URI)** affichée dans Jeedom (`https://<votre-jeedom>/plugins/netatmoIot/core/php/callback.php`) dans les paramètres de votre application Netatmo (**Redirect URI**).
4. Cliquez sur **Connecter à Netatmo** dans la configuration du plugin et autorisez l'accès (`read_thermostat`, `write_thermostat`).
5. Une fois le statut passé à **Connecté**, ouvrez le plugin (`Plugins > Chauffage > Netatmo IoT`) et cliquez sur **Synchroniser**.

## Équipements créés

Le plugin crée automatiquement un équipement Jeedom par entité Netatmo Energy :

- **Maison (`home`)** : mode global (`schedule`, `away`, `hg`), planning actif, nombre de pièces en chauffe, actions de changement de mode et de planning.
- **Pièce (`room`)** : température mesurée, consigne, mode de consigne, fin de consigne, demande de chauffe (%), état en chauffe, fenêtre ouverte, anticipation, joignable, slider de réglage de consigne (`5 °C` à `30 °C` par pas de `0.5 °C`), actions `Retour Planning`, `Mode Max`, `Mode Off`.
- **Modules physiques (`NAPlug`, `NATherm1`, `NRV`, `OTH`, `OTM`)** : état chaudière, batterie (% synchronisée avec le suivi batterie natif Jeedom + état + tension mV), signal RF/Wi-Fi, joignable, version firmware.

## Rafraîchissement & Quotas

- Un seul appel `GET /api/homestatus` par maison met à jour toutes les pièces et modules associés.
- Fréquence configurable dans la configuration du plugin (par défaut : toutes les 15 minutes).
- Une synchronisation quotidienne (`cronDaily`) met à jour les plannings et la topologie.
