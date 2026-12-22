# Changelog Netatmo IoT

## 1.0.0

- Authentification OAuth 2.0 Authorization Code Grant avec protection CSRF (`state`) et verrouillage sur la rotation du `refresh_token`.
- Découverte et synchronisation automatique via `/api/homesdata` (Maisons, Pièces, Modules `NAPlug`, `NATherm1`, `NRV`, `OTH`, `OTM`).
- Mise à jour temps réel via `/api/homestatus` avec cron configurable (5 min à 1 h) et anti-spam sur le rafraîchissement.
- Pilotage Energy inclus : changement de mode maison (`setthermmode`), changement de planning (`switchhomeschedule`), réglage de consigne manuelle et modes pièce (`setroomthermpoint`).
- Intégration native des batteries Jeedom (`batteryStatus`) et des `generic_type`.
