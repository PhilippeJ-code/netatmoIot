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
require_once dirname(__FILE__) . '/netatmoIotClient.class.php';

class netatmoIot extends eqLogic {
    public const PLUGIN_ID = 'netatmoIot';
    public const ENERGY_MODULE_TYPES = ['NAPlug', 'NATherm1', 'NRV', 'OTH', 'OTM'];
    public const ROOM_ENERGY_MODULE_TYPES = ['NATherm1', 'NRV', 'OTM'];
    public const CUSTOM_WIDGET_TEMPLATES = [
        'NRV' => 'nrv',
        'NATherm1' => 'thermostat',
        'OTM' => 'thermostat',
    ];
    public const REFRESH_COOLDOWN_SECONDS = 30;

    /** @var netatmoIotClient|null Optional injected client for tests */
    private static ?netatmoIotClient $clientInstance = null;

    public static function setClient(?netatmoIotClient $client): void {
        self::$clientInstance = $client;
    }

    public static function getClient(): netatmoIotClient {
        if (self::$clientInstance !== null) {
            return self::$clientInstance;
        }
        return new netatmoIotClient();
    }

    /* ************************* Crons Jeedom ************************* */

    public static function cron5(): void {
        self::runScheduledRefresh('cron5');
    }

    public static function cron10(): void {
        self::runScheduledRefresh('cron10');
    }

    public static function cron15(): void {
        self::runScheduledRefresh('cron15');
    }

    public static function cron30(): void {
        self::runScheduledRefresh('cron30');
    }

    public static function cronHourly(): void {
        self::runScheduledRefresh('cronHourly');
    }

    public static function cronDaily(): void {
        $client = self::getClient();
        if (!$client->isConnected()) {
            return;
        }
        try {
            $autoCreate = (int) config::byKey('auto_create', self::PLUGIN_ID, 1) === 1;
            self::syncHomes($autoCreate, false);
        } catch (Throwable $e) {
            log::add(self::PLUGIN_ID, 'error', 'Erreur lors de la synchronisation quotidienne : ' . $e->getMessage());
        }
    }

    private static function runScheduledRefresh(string $cronName): void {
        $configured = (string) config::byKey('refresh_cron', self::PLUGIN_ID, 'cron15');
        if ($configured !== $cronName) {
            return;
        }

        $client = self::getClient();
        if (!$client->isConnected()) {
            return;
        }

        try {
            self::refreshAllHomes(false);
        } catch (Throwable $e) {
            log::add(self::PLUGIN_ID, 'error', 'Erreur lors du rafraîchissement planifié (' . $cronName . ') : ' . $e->getMessage());
        }
    }

    /* ************************* Synchronisation & Polling ************************* */

    /**
     * Synchronizes Energy homes, rooms, and modules from /api/homesdata.
     *
     * @return array{homes: int, rooms: int, modules: int, created: int, updated: int}
     */
    public static function syncHomes(bool $createMissing = true, bool $refreshStatus = true): array {
        $client = self::getClient();
        $payload = $client->getHomesData();
        $homes = $payload['body']['homes'] ?? [];

        if (!is_array($homes)) {
            throw new RuntimeException('Structure homesdata inattendue : body.homes absent.');
        }

        $stats = [
            'homes' => 0,
            'rooms' => 0,
            'modules' => 0,
            'created' => 0,
            'updated' => 0,
            'orphans' => 0,
        ];
        $seenLogicalIds = [];

        $energyHomes = array_values(array_filter($homes, [self::class, 'isEnergyHome']));
        $multipleHomes = count($energyHomes) > 1;

        log::add(self::PLUGIN_ID, 'debug', sprintf(
            'homesdata reçu : %d maison(s) au total, %d maison(s) Energy retenue(s).',
            count($homes),
            count($energyHomes)
        ));

        foreach ($homes as $rawHome) {
            if (!is_array($rawHome)) {
                continue;
            }
            $modTypes = [];
            foreach (($rawHome['modules'] ?? []) as $m) {
                if (is_array($m) && isset($m['type'])) {
                    $modTypes[] = (string) $m['type'];
                }
            }
            log::add(self::PLUGIN_ID, 'debug', sprintf(
                'Maison Netatmo "%s" (id=%s) : %d pièce(s), modules=[%s], schedules=%d',
                (string) ($rawHome['name'] ?? '?'),
                (string) ($rawHome['id'] ?? '?'),
                is_array($rawHome['rooms'] ?? null) ? count($rawHome['rooms']) : 0,
                implode(', ', array_unique($modTypes)),
                is_array($rawHome['schedules'] ?? $rawHome['therm_schedules'] ?? null) ? count($rawHome['schedules'] ?? $rawHome['therm_schedules']) : 0
            ));
        }

        if (count($homes) > 0 && count($energyHomes) === 0) {
            log::add(
                self::PLUGIN_ID,
                'warning',
                'Aucune maison Netatmo Energy détectée parmi les ' . count($homes) . ' maison(s) retournée(s) par /api/homesdata. Types supportés : ' . implode(', ', self::ENERGY_MODULE_TYPES) . '. Activez les logs Debug pour voir les types de modules reçus.'
            );
        }

        foreach ($energyHomes as $home) {
            $homeId = (string) ($home['id'] ?? '');
            if ($homeId === '') {
                continue;
            }
            $homeName = trim((string) ($home['name'] ?? ('Maison ' . substr($homeId, 0, 6))));
            $stats['homes']++;

            // 1. Sync Home eqLogic
            $homeLogicalId = 'home_' . $homeId;
            $seenLogicalIds[$homeLogicalId] = true;
            $homeEq = self::syncSingleEquipment(
                $homeLogicalId,
                $homeName,
                'home',
                [
                    'home_id' => $homeId,
                    'home_name' => $homeName,
                    'therm_setpoint_default_duration' => (int) ($home['therm_setpoint_default_duration'] ?? 180),
                ],
                $createMissing,
                $stats
            );

            if ($homeEq !== null) {
                self::syncHomeSchedules($homeEq, $home);
            }

            // Build lookup maps for modules and rooms
            $modulesById = [];
            foreach (($home['modules'] ?? []) as $mod) {
                if (is_array($mod) && !empty($mod['id'])) {
                    $modulesById[(string) $mod['id']] = $mod;
                }
            }

            $roomsById = [];
            foreach (($home['rooms'] ?? []) as $room) {
                if (!is_array($room) || empty($room['id'])) {
                    continue;
                }
                $roomId = (string) $room['id'];
                $roomsById[$roomId] = $room;

                if (!self::isEnergyRoom($room, $modulesById)) {
                    continue;
                }

                $roomName = trim((string) ($room['name'] ?? ('Pièce ' . $roomId)));
                $displayName = $multipleHomes ? ($roomName . ' (' . $homeName . ')') : $roomName;
                $stats['rooms']++;

                // 2. Sync Room eqLogic
                $roomLogicalId = 'room_' . $homeId . '_' . $roomId;
                $seenLogicalIds[$roomLogicalId] = true;
                self::syncSingleEquipment(
                    $roomLogicalId,
                    $displayName,
                    'room',
                    [
                        'home_id' => $homeId,
                        'room_id' => $roomId,
                        'home_name' => $homeName,
                        'room_name' => $roomName,
                    ],
                    $createMissing,
                    $stats
                );
            }

            // 3. Sync Module eqLogics (1 eqLogic per physical Energy module)
            foreach ($modulesById as $moduleId => $mod) {
                $moduleType = (string) ($mod['type'] ?? '');
                if (!in_array($moduleType, self::ENERGY_MODULE_TYPES, true)) {
                    continue;
                }

                $roomId = (string) ($mod['room_id'] ?? '');
                $roomName = isset($roomsById[$roomId]['name']) ? (string) $roomsById[$roomId]['name'] : '';
                $moduleName = trim((string) ($mod['name'] ?? ($moduleType . ' ' . $moduleId)));
                $displayName = $multipleHomes ? ($moduleName . ' (' . $homeName . ')') : $moduleName;
                $stats['modules']++;

                $moduleLogicalId = 'module_' . $moduleId;
                $seenLogicalIds[$moduleLogicalId] = true;
                self::syncSingleEquipment(
                    $moduleLogicalId,
                    $displayName,
                    $moduleType,
                    [
                        'home_id' => $homeId,
                        'module_id' => $moduleId,
                        'room_id' => $roomId,
                        'bridge_id' => (string) ($mod['bridge'] ?? ''),
                        'home_name' => $homeName,
                        'room_name' => $roomName,
                    ],
                    $createMissing,
                    $stats
                );
            }

            if ($refreshStatus) {
                try {
                    self::refreshHomeStatus($homeId, true);
                } catch (Throwable $e) {
                    log::add(self::PLUGIN_ID, 'warning', 'Impossible de rafraîchir l\'état de la maison ' . $homeName . ' : ' . $e->getMessage());
                }
            }
        }

        // Detect local eqLogics no longer present in Netatmo homesdata (log only, never auto-delete)
        foreach (eqLogic::byType(self::PLUGIN_ID) as $existingEq) {
            $lid = (string) $existingEq->getLogicalId();
            if ($lid !== '' && !isset($seenLogicalIds[$lid])) {
                $stats['orphans']++;
                log::add(
                    self::PLUGIN_ID,
                    'warning',
                    sprintf(
                        'Équipement orphelin détecté : "%s" (logicalId=%s) n\'est plus présent dans /api/homesdata. Vous pouvez le supprimer manuellement s\'il a été retiré de votre compte Netatmo.',
                        $existingEq->getName(),
                        $lid
                    )
                );
            }
        }

        config::save('last_sync_at', time(), self::PLUGIN_ID);
        log::add(self::PLUGIN_ID, 'info', sprintf(
            'Synchronisation Netatmo Energy terminée : %d maison(s), %d pièce(s), %d module(s) (%d créé(s), %d mis à jour, %d orphelin(s)).',
            $stats['homes'],
            $stats['rooms'],
            $stats['modules'],
            $stats['created'],
            $stats['updated'],
            $stats['orphans']
        ));

        return $stats;
    }

    /**
     * Refreshes all distinct homes that have at least one enabled eqLogic.
     *
     * @return array{refreshed: int, errors: array<string, string>}
     */
    public static function refreshAllHomes(bool $force = false): array {
        $homeIds = [];
        foreach (eqLogic::byType(self::PLUGIN_ID, true) as $eqLogic) {
            $homeId = (string) $eqLogic->getConfiguration('home_id', '');
            if ($homeId !== '') {
                $homeIds[$homeId] = true;
            }
        }

        $refreshed = 0;
        $errors = [];

        foreach (array_keys($homeIds) as $homeId) {
            try {
                self::refreshHomeStatus($homeId, $force);
                $refreshed++;
            } catch (Throwable $e) {
                $errors[$homeId] = $e->getMessage();
                log::add(self::PLUGIN_ID, 'error', 'Erreur homestatus pour home_id=' . $homeId . ' : ' . $e->getMessage());
            }
        }

        return [
            'refreshed' => $refreshed,
            'errors' => $errors,
        ];
    }

    /**
     * Calls GET /api/homestatus for a single home and updates its Home, Room, and Module eqLogics.
     */
    public static function refreshHomeStatus(string $homeId, bool $force = false): void {
        if ($homeId === '') {
            return;
        }

        $cooldownKey = self::PLUGIN_ID . '::last_refresh::' . $homeId;
        if (!$force) {
            $lastRefresh = (int) cache::byKey($cooldownKey)->getValue(0);
            if ($lastRefresh > 0 && (time() - $lastRefresh) < self::REFRESH_COOLDOWN_SECONDS) {
                log::add(self::PLUGIN_ID, 'debug', 'Rafraîchissement ignoré (cooldown actif) pour home_id=' . $homeId);
                return;
            }
        }

        $client = self::getClient();
        $payload = $client->getHomeStatus($homeId);
        $homeStatus = $payload['body']['home'] ?? null;

        if (!is_array($homeStatus)) {
            throw new RuntimeException('Réponse homestatus incomplète pour home_id=' . $homeId);
        }

        cache::set($cooldownKey, time(), 300);

        $now = date('Y-m-d H:i:s');
        $heatingRoomsCount = 0;
        $observedRoomModes = [];
        $updatedRoomIds = [];

        // 1. Update rooms
        foreach (($homeStatus['rooms'] ?? []) as $roomData) {
            if (!is_array($roomData) || empty($roomData['id'])) {
                continue;
            }
            $roomId = (string) $roomData['id'];
            $roomEq = eqLogic::byLogicalId('room_' . $homeId . '_' . $roomId, self::PLUGIN_ID);

            $heatingPower = (int) ($roomData['heating_power_request'] ?? 0);
            if ($heatingPower > 0) {
                $heatingRoomsCount++;
            }
            if (isset($roomData['therm_setpoint_mode'])) {
                $observedRoomModes[] = (string) $roomData['therm_setpoint_mode'];
            }

            if (!$roomEq instanceof self || !$roomEq->getIsEnable()) {
                continue;
            }

            if (isset($roomData['therm_measured_temperature'])) {
                $roomEq->checkAndUpdateCmd('therm_measured_temperature', (float) $roomData['therm_measured_temperature']);
            }
            if (isset($roomData['therm_setpoint_temperature'])) {
                $roomEq->checkAndUpdateCmd('therm_setpoint_temperature', (float) $roomData['therm_setpoint_temperature']);
            }
            if (isset($roomData['therm_setpoint_mode'])) {
                $roomEq->checkAndUpdateCmd('therm_setpoint_mode', (string) $roomData['therm_setpoint_mode']);
            }

            $endTime = (int) ($roomData['therm_setpoint_end_time'] ?? 0);
            $roomEq->checkAndUpdateCmd('therm_setpoint_end_time', $endTime > 0 ? date('Y-m-d H:i', $endTime) : '');

            $roomReachable = array_key_exists('reachable', $roomData) ? (!empty($roomData['reachable']) ? 1 : 0) : 1;
            $roomEq->checkAndUpdateCmd('heating_power_request', $heatingPower);
            $roomEq->checkAndUpdateCmd('heating_state', $heatingPower > 0 ? 1 : 0);
            $roomEq->checkAndUpdateCmd('open_window', !empty($roomData['open_window']) ? 1 : 0);
            $roomEq->checkAndUpdateCmd('anticipating', !empty($roomData['anticipating']) ? 1 : 0);
            $roomEq->checkAndUpdateCmd('reachable', $roomReachable);

            if ($roomReachable === 1) {
                $roomEq->setStatus('lastCommunication', $now);
            }
            $updatedRoomIds[$roomId] = true;
        }

        // 2. Update modules
        foreach (($homeStatus['modules'] ?? []) as $moduleData) {
            if (!is_array($moduleData) || empty($moduleData['id'])) {
                continue;
            }
            $moduleId = (string) $moduleData['id'];
            $moduleEq = eqLogic::byLogicalId('module_' . $moduleId, self::PLUGIN_ID);
            if (!$moduleEq instanceof self || !$moduleEq->getIsEnable()) {
                continue;
            }

            $deviceType = (string) $moduleEq->getConfiguration('device_type', $moduleData['type'] ?? '');

            $moduleReachable = array_key_exists('reachable', $moduleData) ? (!empty($moduleData['reachable']) ? 1 : 0) : 1;
            if (array_key_exists('reachable', $moduleData)) {
                $moduleEq->checkAndUpdateCmd('reachable', $moduleReachable);
            }
            if (array_key_exists('boiler_status', $moduleData)) {
                $moduleEq->checkAndUpdateCmd('boiler_status', !empty($moduleData['boiler_status']) ? 1 : 0);
            }
            if (isset($moduleData['wifi_strength'])) {
                $moduleEq->checkAndUpdateCmd('wifi_strength', (int) $moduleData['wifi_strength']);
            }
            if (isset($moduleData['rf_strength'])) {
                $moduleEq->checkAndUpdateCmd('rf_strength', (int) $moduleData['rf_strength']);
            }
            if (array_key_exists('anticipating', $moduleData)) {
                $moduleEq->checkAndUpdateCmd('anticipating', !empty($moduleData['anticipating']) ? 1 : 0);
            }
            if (isset($moduleData['firmware_revision'])) {
                $moduleEq->checkAndUpdateCmd('firmware_revision', (string) $moduleData['firmware_revision']);
            }

            $hasBatteryLevel = isset($moduleData['battery_level']);
            $hasBatteryState = isset($moduleData['battery_state']);
            if ($hasBatteryLevel || $hasBatteryState) {
                $batteryLevel = $hasBatteryLevel ? (int) $moduleData['battery_level'] : null;
                $batteryState = $hasBatteryState ? (string) $moduleData['battery_state'] : null;

                if ($batteryLevel !== null) {
                    $moduleEq->checkAndUpdateCmd('battery_level', $batteryLevel);
                }
                if ($batteryState !== null) {
                    $moduleEq->checkAndUpdateCmd('battery_state', $batteryState);
                }

                $batteryPercent = self::computeBatteryPercent($deviceType, $batteryLevel, $batteryState);
                if ($batteryPercent !== null) {
                    $moduleEq->checkAndUpdateCmd('battery_percent', $batteryPercent);
                    $moduleEq->batteryStatus($batteryPercent);
                }
            }

            if ($moduleReachable === 1) {
                $moduleEq->setStatus('lastCommunication', $now);
            }
        }

        // 3. Update Home summary
        $homeEq = eqLogic::byLogicalId('home_' . $homeId, self::PLUGIN_ID);
        if ($homeEq instanceof self && $homeEq->getIsEnable()) {
            $homeEq->checkAndUpdateCmd('heating_rooms_count', $heatingRoomsCount);
            $homeMode = self::resolveHomeThermMode($homeStatus, $observedRoomModes);
            if ($homeMode !== null) {
                $homeEq->checkAndUpdateCmd('therm_mode', $homeMode);
            }
            $homeEq->setStatus('lastCommunication', $now);
        }

        // 4. Refresh linked NRV widgets once after both rooms and modules are up to date
        if (!empty($updatedRoomIds)) {
            self::refreshLinkedValvesWidgetBatch($homeId, $updatedRoomIds);
        }
    }

    /**
     * Converts Netatmo battery level (mV) or state string into a 0-100 percentage for Jeedom.
     */
    public static function computeBatteryPercent(string $deviceType, ?int $batteryLevelMv, ?string $batteryState): ?int {
        if ($batteryLevelMv !== null && $batteryLevelMv > 0) {
            $ranges = [
                'NATherm1' => [3000, 4500],
                'OTM' => [3000, 4500],
                'NRV' => [2200, 3200],
            ];
            if (isset($ranges[$deviceType])) {
                [$minMv, $maxMv] = $ranges[$deviceType];
                $ratio = ($batteryLevelMv - $minMv) / ($maxMv - $minMv);
                return max(0, min(100, (int) round($ratio * 100)));
            }
        }

        if ($batteryState !== null && $batteryState !== '') {
            $map = [
                'max' => 100,
                'full' => 100,
                'high' => 80,
                'medium' => 50,
                'low' => 20,
                'very_low' => 5,
            ];
            $key = strtolower($batteryState);
            if (isset($map[$key])) {
                return $map[$key];
            }
        }

        return null;
    }

    /**
     * Converts Netatmo RF strength (attenuation) to 0..4 signal bars.
     */
    public static function computeRfBars(?int $rfStrength): int {
        if ($rfStrength === null || $rfStrength <= 0) {
            return 0;
        }
        if ($rfStrength <= 60) {
            return 4;
        }
        if ($rfStrength <= 70) {
            return 3;
        }
        if ($rfStrength <= 80) {
            return 2;
        }
        return 1;
    }

    /**
     * Refreshes dashboard widget cache for NRV valves attached to a given room.
     */
    public static function refreshLinkedValvesWidget(string $homeId, string $roomId): void {
        if ($homeId === '' || $roomId === '') {
            return;
        }
        self::refreshLinkedValvesWidgetBatch($homeId, [$roomId => true]);
    }

    /**
     * Refreshes dashboard widget cache in a single pass for custom-widget modules (NRV, NATherm1, OTM) attached to any of the given room IDs.
     *
     * @param array<string, bool> $roomIdsMap
     */
    private static function refreshLinkedValvesWidgetBatch(string $homeId, array $roomIdsMap): void {
        if ($homeId === '' || empty($roomIdsMap)) {
            return;
        }
        foreach (eqLogic::byType(self::PLUGIN_ID, true) as $eq) {
            if (!$eq instanceof self) {
                continue;
            }
            $deviceType = (string) $eq->getConfiguration('device_type', '');
            if (!isset(self::CUSTOM_WIDGET_TEMPLATES[$deviceType])) {
                continue;
            }
            $eqRoomId = (string) $eq->getConfiguration('room_id', '');
            if ((string) $eq->getConfiguration('home_id', '') === $homeId && isset($roomIdsMap[$eqRoomId])) {
                $eq->refreshWidget();
            }
        }
    }

    /* ************************* Helpers internes de synchro ************************* */

    private static function isEnergyHome(array $home): bool {
        foreach (($home['modules'] ?? []) as $module) {
            if (is_array($module) && in_array((string) ($module['type'] ?? ''), self::ENERGY_MODULE_TYPES, true)) {
                return true;
            }
        }
        foreach (($home['schedules'] ?? []) as $schedule) {
            if (is_array($schedule) && (($schedule['type'] ?? 'therm') === 'therm')) {
                return true;
            }
        }
        return !empty($home['therm_schedules']);
    }

    private static function isEnergyRoom(array $room, array $modulesById): bool {
        foreach (($room['module_ids'] ?? []) as $moduleId) {
            $mod = $modulesById[(string) $moduleId] ?? null;
            if (is_array($mod) && in_array((string) ($mod['type'] ?? ''), self::ROOM_ENERGY_MODULE_TYPES, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Infers the home global heating mode from homestatus payload or room modes.
     */
    private static function resolveHomeThermMode(array $homeStatus, array $observedRoomModes): ?string {
        if (!empty($homeStatus['therm_mode'])) {
            return (string) $homeStatus['therm_mode'];
        }
        if (empty($observedRoomModes)) {
            return null;
        }
        $uniqueModes = array_values(array_unique($observedRoomModes));
        if (count($uniqueModes) === 1 && in_array($uniqueModes[0], ['hg', 'away'], true)) {
            return $uniqueModes[0];
        }
        return 'schedule';
    }

    private static function syncSingleEquipment(
        string $logicalId,
        string $defaultName,
        string $deviceType,
        array $configurations,
        bool $createMissing,
        array &$stats
    ): ?self {
        $eqLogic = eqLogic::byLogicalId($logicalId, self::PLUGIN_ID);
        $isNew = false;

        if (!$eqLogic instanceof self) {
            if (!$createMissing) {
                return null;
            }
            $eqLogic = new self();
            $eqLogic->setEqType_name(self::PLUGIN_ID);
            $eqLogic->setLogicalId($logicalId);
            $eqLogic->setName($defaultName);
            $eqLogic->setIsEnable(1);
            $eqLogic->setIsVisible(1);
            $eqLogic->setCategory('heating', 1);
            $isNew = true;
        }

        $eqLogic->setConfiguration('device_type', $deviceType);
        foreach ($configurations as $key => $value) {
            $eqLogic->setConfiguration($key, $value);
        }
        $eqLogic->save();

        if ($isNew) {
            $stats['created']++;
        } else {
            $stats['updated']++;
        }

        return $eqLogic;
    }

    private static function syncHomeSchedules(self $homeEq, array $homeData): void {
        $rawSchedules = $homeData['schedules'] ?? $homeData['therm_schedules'] ?? [];
        if (!is_array($rawSchedules)) {
            return;
        }

        $options = [];
        $selectedId = '';
        $selectedName = '';

        foreach ($rawSchedules as $schedule) {
            if (!is_array($schedule) || empty($schedule['id'])) {
                continue;
            }
            if (isset($schedule['type']) && $schedule['type'] !== 'therm') {
                continue;
            }

            $id = (string) $schedule['id'];
            $name = str_replace(['|', ';'], ' ', trim((string) ($schedule['name'] ?? $id)));
            $options[] = $id . '|' . $name;

            if (!empty($schedule['selected'])) {
                $selectedId = $id;
                $selectedName = $name;
            }
        }

        $setScheduleCmd = $homeEq->getCmd('action', 'set_schedule');
        if ($setScheduleCmd instanceof cmd) {
            $newListValue = implode(';', $options);
            if ($setScheduleCmd->getConfiguration('listValue') !== $newListValue) {
                $setScheduleCmd->setConfiguration('listValue', $newListValue);
                $setScheduleCmd->save();
            }
        }

        if ($selectedId !== '') {
            $homeEq->checkAndUpdateCmd('schedule_id', $selectedId);
            $homeEq->checkAndUpdateCmd('schedule_name', $selectedName);
        }
    }

    /* ************************* Méthodes d'instance eqLogic ************************* */

    public function postSave(): void {
        if ($this->getConfiguration('device_type', '') !== '') {
            $this->applyDeviceConfig();
        }
        if (method_exists($this, 'emptyCacheWidget')) {
            $this->emptyCacheWidget();
        }
    }

    /**
     * Creates missing commands from core/config/devices/<device_type>.json and links info/action pairs.
     */
    public function applyDeviceConfig(): void {
        $deviceType = (string) $this->getConfiguration('device_type', '');
        if ($deviceType === '') {
            return;
        }

        $configFile = dirname(__FILE__) . '/../config/devices/' . basename($deviceType) . '.json';
        if (!is_file($configFile)) {
            log::add(self::PLUGIN_ID, 'warning', 'Fichier de configuration introuvable pour le type : ' . $deviceType);
            return;
        }

        $raw = file_get_contents($configFile);
        $definition = json_decode((string) $raw, true);
        if (!is_array($definition) || empty($definition['commands']) || !is_array($definition['commands'])) {
            return;
        }

        $cmdsByLogicalId = [];
        $order = 0;

        foreach ($definition['commands'] as $cmdDef) {
            if (!is_array($cmdDef) || empty($cmdDef['logicalId'])) {
                continue;
            }
            $logicalId = (string) $cmdDef['logicalId'];
            $cmd = $this->getCmd(null, $logicalId);

            if (!$cmd instanceof netatmoIotCmd) {
                $cmd = new netatmoIotCmd();
                $cmd->setEqLogic_id($this->getId());
                $cmd->setLogicalId($logicalId);
                $cmd->setName((string) ($cmdDef['name'] ?? $logicalId));
                $cmd->setType((string) ($cmdDef['type'] ?? 'info'));
                $cmd->setSubType((string) ($cmdDef['subType'] ?? 'string'));
                $cmd->setIsVisible((int) ($cmdDef['isVisible'] ?? 1));
                $cmd->setIsHistorized((int) ($cmdDef['isHistorized'] ?? 0));
                $cmd->setOrder($order);

                if (isset($cmdDef['unite'])) {
                    $cmd->setUnite((string) $cmdDef['unite']);
                }
                if (isset($cmdDef['generic_type'])) {
                    $cmd->setGeneric_type((string) $cmdDef['generic_type']);
                }
                if (isset($cmdDef['configuration']) && is_array($cmdDef['configuration'])) {
                    foreach ($cmdDef['configuration'] as $cfgKey => $cfgVal) {
                        $cmd->setConfiguration($cfgKey, $cfgVal);
                    }
                }
                if (isset($cmdDef['display']) && is_array($cmdDef['display'])) {
                    foreach ($cmdDef['display'] as $dispKey => $dispVal) {
                        $cmd->setDisplay($dispKey, $dispVal);
                    }
                }
                $cmd->save();
            }

            $cmdsByLogicalId[$logicalId] = $cmd;
            $order++;
        }

        // Link action commands to their paired info command
        foreach ($definition['commands'] as $cmdDef) {
            if (empty($cmdDef['linkedInfo']) || empty($cmdDef['logicalId'])) {
                continue;
            }
            $actionCmd = $cmdsByLogicalId[(string) $cmdDef['logicalId']] ?? null;
            $infoCmd = $cmdsByLogicalId[(string) $cmdDef['linkedInfo']] ?? null;
            if ($actionCmd instanceof cmd && $infoCmd instanceof cmd && (string) $actionCmd->getValue() !== (string) $infoCmd->getId()) {
                $actionCmd->setValue($infoCmd->getId());
                $actionCmd->save();
            }
        }
    }

    /**
     * Returns the custom SVG icon path corresponding to the Netatmo device type.
     */
    public function getImage(): string {
        $deviceType = basename((string) $this->getConfiguration('device_type', ''));
        if ($deviceType !== '') {
            $relative = 'plugins/' . self::PLUGIN_ID . '/core/img/' . $deviceType . '.svg';
            if (is_file(dirname(__FILE__) . '/../img/' . $deviceType . '.svg')) {
                return $relative;
            }
        }
        return 'plugins/' . self::PLUGIN_ID . '/plugin_info/' . self::PLUGIN_ID . '_icon.png';
    }

    /**
     * Computes optional manual override endtime based on room or global configuration.
     */
    public function computeManualEndTime(): ?int {
        $roomDuration = $this->getConfiguration('manual_duration', '');
        if ($roomDuration !== '' && is_numeric($roomDuration)) {
            $minutes = (int) $roomDuration;
        } else {
            $minutes = (int) config::byKey('manual_duration', self::PLUGIN_ID, 180);
        }

        if ($minutes <= 0) {
            return null;
        }

        return time() + ($minutes * 60);
    }

    /**
     * Custom dedicated widget rendering for Netatmo NRV valves and Thermostats (NATherm1 / OTM).
     */
    public function toHtml($_version = 'dashboard') {
        $deviceType = (string) $this->getConfiguration('device_type', '');
        $templateName = self::CUSTOM_WIDGET_TEMPLATES[$deviceType] ?? null;

        if ($templateName === null || (int) $this->getConfiguration('use_custom_widget', 1) === 0) {
            return parent::toHtml($_version);
        }

        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }

        $version = jeedom::versionAlias($_version);
        $hideByCore = trim((string) ($replace['#hide_name#'] ?? '')) !== '';
        $replace = array_merge($replace, $this->buildNrvWidgetVariables($version, $hideByCore));

        $html = template_replace($replace, getTemplate('core', $version, $templateName, self::PLUGIN_ID));
        $html = translate::exec($html, 'plugins/' . self::PLUGIN_ID . '/core/template/' . $version . '/' . $templateName . '.html');
        return $this->postToHtml($_version, $html);
    }

    /**
     * Builds template placeholder values for dedicated NRV / Thermostat widgets.
     */
    public function buildNrvWidgetVariables(string $version = 'dashboard', bool $hideByCore = false): array {
        $deviceType = (string) $this->getConfiguration('device_type', '');
        $homeId = (string) $this->getConfiguration('home_id', '');
        $roomId = (string) $this->getConfiguration('room_id', '');
        $roomName = trim((string) $this->getConfiguration('room_name', ''));

        $showName = (int) $this->getDisplay('showNameOn' . $version, 1) === 1;
        $hideHeader = (!$showName || $hideByCore) ? 'hidden' : '';

        $roomEq = ($homeId !== '' && $roomId !== '')
            ? eqLogic::byLogicalId('room_' . $homeId . '_' . $roomId, self::PLUGIN_ID)
            : null;
        $hasRoom = $roomEq instanceof self;

        if ($roomName === '' && $hasRoom) {
            $roomName = $roomEq->getName();
        }
        if ($roomName === '') {
            $roomName = $deviceType === 'NRV' ? 'Vanne NRV' : 'Thermostat';
        }

        // Module telemetry
        $reachableVal = $this->readInfoCmdValue('reachable', 1);
        $isOnline = (int) $reachableVal === 1;

        $boilerOn = (int) $this->readInfoCmdValue('boiler_status', 0) === 1;

        $batteryPercentRaw = $this->readInfoCmdValue('battery_percent', '');
        $batteryPercent = is_numeric($batteryPercentRaw) ? max(0, min(100, (int) $batteryPercentRaw)) : null;
        $batteryState = (string) $this->readInfoCmdValue('battery_state', '--');
        $batteryLevel = (string) $this->readInfoCmdValue('battery_level', '--');

        $batteryClass = $deviceType === 'NRV' ? 'nrv-bat-ok' : 'thm-bat-ok';
        $batteryIcon = 'fas fa-battery-full';
        $batPrefix = $deviceType === 'NRV' ? 'nrv' : 'thm';
        if ($batteryPercent !== null) {
            if ($batteryPercent <= 20) {
                $batteryClass = $batPrefix . '-bat-low';
            } elseif ($batteryPercent <= 45) {
                $batteryClass = $batPrefix . '-bat-warn';
            }
            if ($batteryPercent >= 85) {
                $batteryIcon = 'fas fa-battery-full';
            } elseif ($batteryPercent >= 60) {
                $batteryIcon = 'fas fa-battery-three-quarters';
            } elseif ($batteryPercent >= 35) {
                $batteryIcon = 'fas fa-battery-half';
            } elseif ($batteryPercent >= 15) {
                $batteryIcon = 'fas fa-battery-quarter';
            } else {
                $batteryIcon = 'fas fa-battery-empty';
            }
        }

        $rfRaw = $this->readInfoCmdValue('rf_strength', '');
        $rfInt = is_numeric($rfRaw) ? (int) $rfRaw : null;
        $rfBars = self::computeRfBars($rfInt);

        $fwRaw = trim((string) $this->readInfoCmdValue('firmware_revision', ''));
        $fwDisplay = $fwRaw !== '' ? ('v' . $fwRaw) : '';

        $anticipating = (int) $this->readInfoCmdValue('anticipating', 0) === 1;

        // Linked room values & actions
        $roomTempStr = '--';
        $roomSetpointStr = '--';
        $roomSetpointRaw = '';
        $einkDisplay = '--°';
        $roomMode = '';
        $heatingPower = 0;
        $openWindow = false;

        $roomCmdIds = [
            'temp' => '',
            'setpoint' => '',
            'mode' => '',
            'heating_power' => '',
            'open_window' => '',
            'anticipating' => '',
            'set_temp' => '',
            'mode_home' => '',
            'mode_max' => '',
            'mode_off' => '',
        ];

        if ($hasRoom) {
            $tempVal = $roomEq->readInfoCmdValue('therm_measured_temperature', '');
            if (is_numeric($tempVal)) {
                $roomTempStr = number_format((float) $tempVal, 1, '.', '');
            }

            $spVal = $roomEq->readInfoCmdValue('therm_setpoint_temperature', '');
            if (is_numeric($spVal)) {
                $roomSetpointStr = number_format((float) $spVal, 1, '.', '');
                $roomSetpointRaw = $roomSetpointStr;
                $einkDisplay = $roomSetpointStr . '°';
            }

            $roomMode = strtolower((string) $roomEq->readInfoCmdValue('therm_setpoint_mode', ''));
            $heatingPowerRaw = $roomEq->readInfoCmdValue('heating_power_request', 0);
            $heatingPower = is_numeric($heatingPowerRaw) ? max(0, min(100, (int) $heatingPowerRaw)) : 0;
            $openWindow = (int) $roomEq->readInfoCmdValue('open_window', 0) === 1;
            if (!$anticipating) {
                $anticipating = (int) $roomEq->readInfoCmdValue('anticipating', 0) === 1;
            }

            $roomCmdIds = [
                'temp' => $roomEq->readCmdId('therm_measured_temperature'),
                'setpoint' => $roomEq->readCmdId('therm_setpoint_temperature'),
                'mode' => $roomEq->readCmdId('therm_setpoint_mode'),
                'heating_power' => $roomEq->readCmdId('heating_power_request'),
                'open_window' => $roomEq->readCmdId('open_window'),
                'anticipating' => $roomEq->readCmdId('anticipating'),
                'set_temp' => $roomEq->readCmdId('set_temp'),
                'mode_home' => $roomEq->readCmdId('mode_home'),
                'mode_max' => $roomEq->readCmdId('mode_max'),
                'mode_off' => $roomEq->readCmdId('mode_off'),
            ];
        }

        $modeLabels = [
            'schedule' => '{{Planning}}',
            'home' => '{{Planning}}',
            'manual' => '{{Manuel}}',
            'max' => '{{Max}}',
            'off' => '{{Off}}',
            'away' => '{{Absent}}',
            'hg' => '{{Hors-gel}}',
        ];

        $refreshId = $this->readCmdId('refresh');
        $hasBadges = $openWindow || $anticipating;

        return [
            '#hide_header#' => $hideHeader,
            '#room_name#' => htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'),
            '#reachable_class#' => $isOnline ? '' : 'is-offline',
            '#reachable_title#' => $isOnline ? '{{En ligne}}' : '{{Hors ligne}}',
            '#heating_class#' => $heatingPower > 0 ? 'is-heating' : '',
            '#boiler_hero_class#' => $boilerOn ? 'is-heating' : '',
            '#boiler_pill_class#' => $boilerOn ? 'is-on' : '',
            '#boiler_label#' => $boilerOn ? '{{Chaudière ON}}' : '{{Chaudière OFF}}',
            '#boiler_short_label#' => $boilerOn ? 'ON' : 'OFF',
            '#eink_display#' => $einkDisplay,
            '#room_temp#' => $roomTempStr,
            '#heating_power#' => (string) $heatingPower,
            '#room_setpoint#' => $roomSetpointStr,
            '#room_setpoint_raw#' => $roomSetpointRaw,
            '#room_mode_label#' => $modeLabels[$roomMode] ?? ($roomMode !== '' ? htmlspecialchars($roomMode, ENT_QUOTES, 'UTF-8') : '--'),
            '#mode_schedule_active#' => in_array($roomMode, ['schedule', 'home'], true) ? 'is-active' : '',
            '#mode_max_active#' => $roomMode === 'max' ? 'is-active' : '',
            '#mode_off_active#' => $roomMode === 'off' ? 'is-active' : '',
            '#badges_hidden#' => $hasBadges ? '' : 'hidden',
            '#open_window_hidden#' => $openWindow ? '' : 'hidden',
            '#anticipating_hidden#' => $anticipating ? '' : 'hidden',
            '#room_controls_hidden#' => $hasRoom ? '' : 'hidden',
            '#no_room_hidden#' => $hasRoom ? 'hidden' : '',
            '#refresh_hidden#' => $refreshId !== '' ? '' : 'hidden',
            '#battery_percent#' => $batteryPercent !== null ? (string) $batteryPercent : '--',
            '#battery_state#' => htmlspecialchars($batteryState, ENT_QUOTES, 'UTF-8'),
            '#battery_level#' => htmlspecialchars($batteryLevel, ENT_QUOTES, 'UTF-8'),
            '#battery_class#' => $batteryClass,
            '#battery_icon#' => $batteryIcon,
            '#rf_strength#' => $rfInt !== null ? (string) $rfInt : '--',
            '#rf_bars#' => (string) $rfBars,
            '#rf_bar_1#' => $rfBars >= 1 ? 'on' : '',
            '#rf_bar_2#' => $rfBars >= 2 ? 'on' : '',
            '#rf_bar_3#' => $rfBars >= 3 ? 'on' : '',
            '#rf_bar_4#' => $rfBars >= 4 ? 'on' : '',
            '#firmware_display#' => htmlspecialchars($fwDisplay, ENT_QUOTES, 'UTF-8'),
            '#refresh_id#' => $refreshId,
            '#reachable_id#' => $this->readCmdId('reachable'),
            '#boiler_status_id#' => $this->readCmdId('boiler_status'),
            '#battery_percent_id#' => $this->readCmdId('battery_percent'),
            '#rf_strength_id#' => $this->readCmdId('rf_strength'),
            '#anticipating_id#' => $this->readCmdId('anticipating'),
            '#room_temp_id#' => $roomCmdIds['temp'],
            '#room_setpoint_id#' => $roomCmdIds['setpoint'],
            '#room_mode_id#' => $roomCmdIds['mode'],
            '#room_heating_power_id#' => $roomCmdIds['heating_power'],
            '#room_open_window_id#' => $roomCmdIds['open_window'],
            '#room_anticipating_id#' => $roomCmdIds['anticipating'],
            '#room_set_temp_id#' => $roomCmdIds['set_temp'],
            '#room_mode_home_id#' => $roomCmdIds['mode_home'],
            '#room_mode_max_id#' => $roomCmdIds['mode_max'],
            '#room_mode_off_id#' => $roomCmdIds['mode_off'],
        ];
    }

    private function readInfoCmdValue(string $logicalId, $default = '') {
        $cmd = $this->getCmd('info', $logicalId);
        if (!$cmd instanceof cmd) {
            return $default;
        }
        $val = $cmd->execCmd();
        return ($val === null || $val === '') ? $default : $val;
    }

    private function readCmdId(string $logicalId): string {
        $cmd = $this->getCmd(null, $logicalId);
        return ($cmd instanceof cmd && $cmd->getId() !== null) ? (string) $cmd->getId() : '';
    }
}

class netatmoIotCmd extends cmd {
    public function execute($_options = []) {
        if ($this->getType() !== 'action') {
            return null;
        }

        /** @var netatmoIot $eqLogic */
        $eqLogic = $this->getEqLogic();
        $logicalId = (string) $this->getLogicalId();
        $deviceType = (string) $eqLogic->getConfiguration('device_type', '');
        $homeId = (string) $eqLogic->getConfiguration('home_id', '');
        $roomId = (string) $eqLogic->getConfiguration('room_id', '');

        if ($homeId === '') {
            throw new RuntimeException('Configuration home_id manquante sur l\'équipement ' . $eqLogic->getHumanName());
        }

        if ($logicalId === 'refresh') {
            netatmoIot::refreshHomeStatus($homeId, true);
            return null;
        }

        $client = netatmoIot::getClient();

        // Home control actions (optimistic update without immediate homestatus race)
        if ($deviceType === 'home') {
            switch ($logicalId) {
                case 'set_therm_mode':
                    $mode = (string) ($_options['select'] ?? '');
                    $client->setThermMode($homeId, $mode);
                    $eqLogic->checkAndUpdateCmd('therm_mode', $mode);
                    return null;

                case 'mode_schedule':
                    $client->setThermMode($homeId, 'schedule');
                    $eqLogic->checkAndUpdateCmd('therm_mode', 'schedule');
                    return null;

                case 'mode_away':
                    $client->setThermMode($homeId, 'away');
                    $eqLogic->checkAndUpdateCmd('therm_mode', 'away');
                    return null;

                case 'mode_hg':
                    $client->setThermMode($homeId, 'hg');
                    $eqLogic->checkAndUpdateCmd('therm_mode', 'hg');
                    return null;

                case 'set_schedule':
                    $scheduleId = (string) ($_options['select'] ?? '');
                    $client->switchHomeSchedule($homeId, $scheduleId);
                    $eqLogic->checkAndUpdateCmd('schedule_id', $scheduleId);
                    $scheduleName = $this->resolveSelectLabel($scheduleId);
                    if ($scheduleName !== '') {
                        $eqLogic->checkAndUpdateCmd('schedule_name', $scheduleName);
                    }
                    return null;
            }
        }

        // Room control actions
        if ($deviceType === 'room') {
            if ($roomId === '') {
                throw new RuntimeException('Configuration room_id manquante sur l\'équipement ' . $eqLogic->getHumanName());
            }

            switch ($logicalId) {
                case 'set_temp':
                    $temp = isset($_options['slider']) ? (float) $_options['slider'] : null;
                    if ($temp === null) {
                        throw new InvalidArgumentException('Température cible manquante pour la commande set_temp.');
                    }
                    $temp = max(5.0, min(30.0, round($temp * 2) / 2));
                    $endTime = $eqLogic->computeManualEndTime();
                    $client->setRoomThermPoint($homeId, $roomId, 'manual', $temp, $endTime);
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_temperature', $temp);
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_mode', 'manual');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_end_time', $endTime !== null ? date('Y-m-d H:i', $endTime) : '');
                    netatmoIot::refreshLinkedValvesWidget($homeId, $roomId);
                    return null;

                case 'mode_home':
                    $client->setRoomThermPoint($homeId, $roomId, 'home');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_mode', 'schedule');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_end_time', '');
                    netatmoIot::refreshHomeStatus($homeId, true);
                    return null;

                case 'mode_max':
                    $endTime = $eqLogic->computeManualEndTime();
                    $client->setRoomThermPoint($homeId, $roomId, 'max', null, $endTime);
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_mode', 'max');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_end_time', $endTime !== null ? date('Y-m-d H:i', $endTime) : '');
                    netatmoIot::refreshLinkedValvesWidget($homeId, $roomId);
                    return null;

                case 'mode_off':
                    $client->setRoomThermPoint($homeId, $roomId, 'off');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_mode', 'off');
                    $eqLogic->checkAndUpdateCmd('therm_setpoint_end_time', '');
                    netatmoIot::refreshLinkedValvesWidget($homeId, $roomId);
                    return null;
            }
        }

        log::add(netatmoIot::PLUGIN_ID, 'warning', 'Action non gérée : ' . $logicalId . ' sur type ' . $deviceType);
        return null;
    }

    /**
     * Resolves a human label from the select command's listValue configuration.
     */
    private function resolveSelectLabel(string $value): string {
        $listValue = (string) $this->getConfiguration('listValue', '');
        foreach (explode(';', $listValue) as $pair) {
            $parts = explode('|', $pair, 2);
            if (count($parts) === 2 && $parts[0] === $value) {
                return $parts[1];
            }
        }
        return '';
    }
}
