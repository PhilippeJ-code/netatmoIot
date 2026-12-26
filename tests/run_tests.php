<?php

declare(strict_types=1);

/**
 * Standalone unit test suite for netatmoIot (runs without a live Jeedom instance).
 * Usage: php tests/run_tests.php
 */

// ---------------------------------------------------------------------------
// Minimal Jeedom Core stubs for isolated testing
// ---------------------------------------------------------------------------

class config {
    public static array $store = [];

    public static function save(string $key, $value, string $plugin = 'core'): void {
        self::$store[$plugin][$key] = $value;
    }

    public static function byKey(string $key, string $plugin = 'core', $default = '', bool $forceRefresh = false) {
        return self::$store[$plugin][$key] ?? $default;
    }

    public static function remove(string $key, string $plugin = 'core'): void {
        unset(self::$store[$plugin][$key]);
    }
}

class cacheEntry {
    private string $key;

    public function __construct(string $key) {
        $this->key = $key;
    }

    public function getValue($default = '') {
        return cache::$store[$this->key] ?? $default;
    }

    public function remove(): void {
        unset(cache::$store[$this->key]);
    }
}

class cache {
    public static array $store = [];

    public static function set(string $key, $value, int $lifetime = 0): void {
        self::$store[$key] = $value;
    }

    public static function byKey(string $key): cacheEntry {
        return new cacheEntry($key);
    }
}

class log {
    public static array $entries = [];

    public static function add(string $plugin, string $level, string $message): void {
        self::$entries[] = [$plugin, $level, $message];
    }
}

class message {
    public static array $entries = [];

    public static function add(string $plugin, string $message, string $action = '', string $logicalId = ''): void {
        self::$entries[] = [$plugin, $message, $logicalId];
    }
}

class network {
    public static string $externalUrl = 'https://jeedom.example.test';

    public static function getNetworkAccess(string $type = 'external'): string {
        return self::$externalUrl;
    }
}

class jeedom {
    public static function getTmpFolder(string $plugin = ''): string {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jeedom_test_' . $plugin;
    }

    public static function versionAlias(string $version): string {
        return $version === 'mview' ? 'mobile' : ($version === 'dview' ? 'dashboard' : $version);
    }
}

function getTemplate(string $folder, string $version, string $filename, string $plugin = ''): string {
    $path = __DIR__ . '/../' . $folder . '/template/' . $version . '/' . $filename . '.html';
    return is_file($path) ? (string) file_get_contents($path) : '';
}

function template_replace(array $replace, string $template): string {
    return str_replace(array_keys($replace), array_values($replace), $template);
}

class translate {
    public static function exec(string $content, string $name = '', bool $backslash = false): string {
        return preg_replace('/\{\{(.*?)\}\}/s', '$1', $content) ?? $content;
    }
}

class cmd {
    private static int $nextId = 1;
    public static array $all = [];

    private ?int $id = null;
    private ?int $eqLogic_id = null;
    private string $logicalId = '';
    private string $name = '';
    private string $type = 'info';
    private string $subType = 'string';
    private int $isVisible = 1;
    private int $isHistorized = 0;
    private int $order = 0;
    private string $unite = '';
    private string $generic_type = '';
    private $value = null;
    private array $configuration = [];
    private array $display = [];

    public function save(): void {
        if ($this->id === null) {
            $this->id = self::$nextId++;
        }
        self::$all[$this->id] = $this;
    }

    public function getId(): ?int { return $this->id; }
    public function setEqLogic_id(?int $id): void { $this->eqLogic_id = $id; }
    public function getEqLogic_id(): ?int { return $this->eqLogic_id; }
    public function getEqLogic(): ?eqLogic { return eqLogic::$byId[$this->eqLogic_id] ?? null; }
    public function setLogicalId(string $id): void { $this->logicalId = $id; }
    public function getLogicalId(): string { return $this->logicalId; }
    public function setName(string $name): void { $this->name = $name; }
    public function getName(): string { return $this->name; }
    public function setType(string $type): void { $this->type = $type; }
    public function getType(): string { return $this->type; }
    public function setSubType(string $subType): void { $this->subType = $subType; }
    public function getSubType(): string { return $this->subType; }
    public function setIsVisible(int $v): void { $this->isVisible = $v; }
    public function setIsHistorized(int $v): void { $this->isHistorized = $v; }
    public function setOrder(int $o): void { $this->order = $o; }
    public function setUnite(string $u): void { $this->unite = $u; }
    public function setGeneric_type(string $g): void { $this->generic_type = $g; }
    public function setValue($v): void { $this->value = $v; }
    public function getValue() { return $this->value; }
    public function setConfiguration(string $k, $v): void { $this->configuration[$k] = $v; }
    public function getConfiguration(string $k, $default = '') { return $this->configuration[$k] ?? $default; }
    public function setDisplay(string $k, $v): void { $this->display[$k] = $v; }
    public function getDisplay(string $k, $default = '') { return $this->display[$k] ?? $default; }

    public function execCmd($_options = null) {
        $eq = $this->getEqLogic();
        if ($eq instanceof eqLogic && array_key_exists($this->logicalId, $eq->cmdValues)) {
            return $eq->cmdValues[$this->logicalId];
        }
        return '';
    }
}

class eqLogic {
    private static int $nextId = 1;
    public static array $byId = [];
    public static array $byLogicalId = [];

    private ?int $id = null;
    private string $eqType_name = '';
    private string $logicalId = '';
    private string $name = '';
    private int $isEnable = 1;
    private int $isVisible = 1;
    private array $category = [];
    private array $configuration = [];
    private array $display = [];
    public array $cmdValues = [];
    public ?int $lastBatteryStatus = null;

    public static function resetAll(): void {
        self::$nextId = 1;
        self::$byId = [];
        self::$byLogicalId = [];
        cmd::$all = [];
        config::$store = [];
        cache::$store = [];
        log::$entries = [];
        message::$entries = [];
    }

    public static function byLogicalId(string $logicalId, string $eqType): ?eqLogic {
        return self::$byLogicalId[$eqType . '::' . $logicalId] ?? null;
    }

    public static function byType(string $eqType, bool $onlyEnable = false): array {
        $result = [];
        foreach (self::$byId as $eq) {
            if ($eq->eqType_name !== $eqType) {
                continue;
            }
            if ($onlyEnable && !$eq->isEnable) {
                continue;
            }
            $result[] = $eq;
        }
        return $result;
    }

    public function save(): void {
        if ($this->id === null) {
            $this->id = self::$nextId++;
        }
        self::$byId[$this->id] = $this;
        self::$byLogicalId[$this->eqType_name . '::' . $this->logicalId] = $this;
        if (method_exists($this, 'postSave')) {
            $this->postSave();
        }
    }

    public function getId(): ?int { return $this->id; }
    public function setEqType_name(string $t): void { $this->eqType_name = $t; }
    public function setLogicalId(string $l): void { $this->logicalId = $l; }
    public function getLogicalId(): string { return $this->logicalId; }
    public function setName(string $n): void { $this->name = $n; }
    public function getName(): string { return $this->name; }
    public function getHumanName(): string { return '[' . $this->name . ']'; }
    public function setIsEnable(int $e): void { $this->isEnable = $e; }
    public function getIsEnable(): int { return $this->isEnable; }
    public function setIsVisible(int $v): void { $this->isVisible = $v; }
    public function setCategory(string $k, $v): void { $this->category[$k] = $v; }
    public function setConfiguration(string $k, $v): void { $this->configuration[$k] = $v; }
    public function getConfiguration(string $k, $default = '') { return $this->configuration[$k] ?? $default; }
    public function setDisplay(string $k, $v): void { $this->display[$k] = $v; }
    public function getDisplay(string $k, $default = '') { return $this->display[$k] ?? $default; }

    public function getCmd(?string $type = null, ?string $logicalId = null): ?cmd {
        foreach (cmd::$all as $c) {
            if ($c->getEqLogic_id() !== $this->id) {
                continue;
            }
            if ($type !== null && $c->getType() !== $type) {
                continue;
            }
            if ($logicalId !== null && $c->getLogicalId() !== $logicalId) {
                continue;
            }
            return $c;
        }
        return null;
    }

    public function checkAndUpdateCmd(string $logicalId, $value): void {
        $this->cmdValues[$logicalId] = $value;
    }

    public function batteryStatus(int $percent): void {
        $this->lastBatteryStatus = $percent;
    }

    public int $widgetRefreshCount = 0;
    public int $emptyCacheWidgetCount = 0;
    public array $statuses = [];

    public function refreshWidget(): void {
        $this->widgetRefreshCount++;
    }

    public function emptyCacheWidget(): void {
        $this->emptyCacheWidgetCount++;
    }

    public function setStatus(string $key, $value): void {
        $this->statuses[$key] = $value;
    }

    public function getStatus(string $key, $default = '') {
        return $this->statuses[$key] ?? $default;
    }

    public function preToHtml(string $version = 'dashboard'): array {
        return [
            '#id#' => (string) $this->id,
            '#uid#' => 'eqLogic' . $this->id . '__test__',
            '#eqType#' => $this->eqType_name,
            '#name_display#' => $this->name,
            '#object_name#' => '',
            '#eqLink#' => '#eq-' . $this->id,
            '#version#' => $version,
            '#category#' => 'heating',
            '#custom_layout#' => '',
            '#eqLogic_class#' => '',
            '#class#' => '',
            '#width#' => '260px',
            '#height#' => '260px',
            '#style#' => '',
        ];
    }

    public function postToHtml(string $version, string $html): string {
        return $html;
    }

    public function toHtml($_version = 'dashboard') {
        return '<default-jeedom-tile id="' . $this->id . '"/>';
    }
}

// Create a stub core.inc.php check bypass by loading classes directly
require_once __DIR__ . '/../core/class/netatmoIotClient.class.php';

// Load netatmoIot.class.php without executing the missing Jeedom core.inc.php require
$classSource = file_get_contents(__DIR__ . '/../core/class/netatmoIot.class.php');
$classSource = str_replace("require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';", '', $classSource);
$classSource = str_replace("require_once dirname(__FILE__) . '/netatmoIotClient.class.php';", '', $classSource);
$classSource = str_replace("dirname(__FILE__)", "'" . addslashes(realpath(__DIR__ . '/../core/class')) . "'", $classSource);
$classSource = preg_replace('/^<\?php\s*/', '', $classSource);
$classSource = preg_replace('/declare\(strict_types=1\);\s*/', '', $classSource);
eval($classSource);

// ---------------------------------------------------------------------------
// Test runner helpers
// ---------------------------------------------------------------------------

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertSame($expected, $actual, string $label): void {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label} — expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
    }
}

// ---------------------------------------------------------------------------
// Test 1: OAuth2 Authorization URL, state validation, token exchange & refresh
// ---------------------------------------------------------------------------
eqLogic::resetAll();
config::save('client_id', 'test_client_id', 'netatmoIot');
config::save('client_secret', 'test_client_secret', 'netatmoIot');

$calls = [];
$mockHttp = function (string $method, string $url, array $params, array $headers) use (&$calls): array {
    $calls[] = compact('method', 'url', 'params', 'headers');

    if ($url === netatmoIotClient::OAUTH_TOKEN_URL) {
        if (($params['grant_type'] ?? '') === 'authorization_code') {
            return [
                'status' => 200,
                'body' => json_encode([
                    'access_token' => 'acc_initial_123',
                    'refresh_token' => 'ref_initial_456',
                    'expires_in' => 10800,
                    'scope' => ['read_thermostat', 'write_thermostat'],
                ]),
                'error' => '',
            ];
        }
        if (($params['grant_type'] ?? '') === 'refresh_token') {
            return [
                'status' => 200,
                'body' => json_encode([
                    'access_token' => 'acc_refreshed_789',
                    'refresh_token' => 'ref_rotated_999',
                    'expires_in' => 10800,
                ]),
                'error' => '',
            ];
        }
    }

    return ['status' => 404, 'body' => '{}', 'error' => ''];
};

$client = new netatmoIotClient($mockHttp);
$authUrl = $client->createAuthorizationUrl();
assertTrue(str_contains($authUrl, 'client_id=test_client_id'), 'OAuth URL includes client_id');
assertTrue(str_contains($authUrl, 'read_thermostat%20write_thermostat'), 'OAuth URL includes Energy read/write scopes');

parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $authQuery);
assertTrue($client->validateOAuthState((string) $authQuery['state']), 'OAuth CSRF state validates once');
assertTrue(!$client->validateOAuthState((string) $authQuery['state']), 'OAuth CSRF state is single-use');

$status = $client->exchangeAuthorizationCode('auth_code_xyz');
assertTrue($status['connected'], 'Client connected after code exchange');
assertSame('acc_initial_123', config::byKey('access_token', 'netatmoIot'), 'Initial access_token saved');
assertSame('ref_initial_456', config::byKey('refresh_token', 'netatmoIot'), 'Initial refresh_token saved');

$newToken = $client->refreshAccessToken(true);
assertSame('acc_refreshed_789', $newToken, 'Refresh returns new access_token');
assertSame('ref_rotated_999', config::byKey('refresh_token', 'netatmoIot'), 'Rotated refresh_token persisted');

// ---------------------------------------------------------------------------
// Test 2: Full Energy syncHomes + refreshHomeStatus + 1 eqLogic per module
// ---------------------------------------------------------------------------
eqLogic::resetAll();
config::save('client_id', 'cid', 'netatmoIot');
config::save('client_secret', 'csec', 'netatmoIot');
config::save('access_token', 'valid_token', 'netatmoIot');
config::save('refresh_token', 'valid_refresh', 'netatmoIot');
config::save('expires_at', time() + 3600, 'netatmoIot');
config::save('manual_duration', 120, 'netatmoIot');

$apiCalls = [];
$energyMockHttp = function (string $method, string $url, array $params, array $headers) use (&$apiCalls): array {
    $apiCalls[] = ['method' => $method, 'url' => $url, 'params' => $params];

    if (str_ends_with($url, '/homesdata')) {
        return [
            'status' => 200,
            'error' => '',
            'body' => json_encode([
                'status' => 'ok',
                'body' => [
                    'homes' => [
                        [
                            'id' => 'home_abc',
                            'name' => 'Maison Principale',
                            'therm_setpoint_default_duration' => 180,
                            'rooms' => [
                                ['id' => '101', 'name' => 'Salon', 'module_ids' => ['04:00:00:00:00:01']],
                                ['id' => '102', 'name' => 'Chambre', 'module_ids' => ['09:00:00:00:00:02']],
                                ['id' => '103', 'name' => 'Jardin (Camera)', 'module_ids' => ['70:ee:50:99:99:99']],
                            ],
                            'modules' => [
                                ['id' => '70:ee:50:00:00:00', 'type' => 'NAPlug', 'name' => 'Relais Salon'],
                                ['id' => '04:00:00:00:00:01', 'type' => 'NATherm1', 'name' => 'Thermostat Salon', 'room_id' => '101', 'bridge' => '70:ee:50:00:00:00'],
                                ['id' => '09:00:00:00:00:02', 'type' => 'NRV', 'name' => 'Vanne Chambre', 'room_id' => '102', 'bridge' => '70:ee:50:00:00:00'],
                                ['id' => '70:ee:50:99:99:99', 'type' => 'NOC', 'name' => 'Caméra Extérieure', 'room_id' => '103'],
                            ],
                            'schedules' => [
                                ['id' => 'sched_1', 'name' => 'Semaine', 'type' => 'therm', 'selected' => true],
                                ['id' => 'sched_2', 'name' => 'Vacances', 'type' => 'therm', 'selected' => false],
                            ],
                        ],
                    ],
                ],
            ]),
        ];
    }

    if (str_ends_with($url, '/homestatus')) {
        return [
            'status' => 200,
            'error' => '',
            'body' => json_encode([
                'status' => 'ok',
                'body' => [
                    'home' => [
                        'id' => 'home_abc',
                        'rooms' => [
                            [
                                'id' => '101',
                                'reachable' => true,
                                'therm_measured_temperature' => 19.8,
                                'therm_setpoint_temperature' => 21.0,
                                'therm_setpoint_mode' => 'schedule',
                                'heating_power_request' => 100,
                                'open_window' => false,
                                'anticipating' => true,
                            ],
                            [
                                'id' => '102',
                                'reachable' => true,
                                'therm_measured_temperature' => 18.2,
                                'therm_setpoint_temperature' => 18.0,
                                'therm_setpoint_mode' => 'schedule',
                                'heating_power_request' => 0,
                                'open_window' => true,
                                'anticipating' => false,
                            ],
                        ],
                        'modules' => [
                            [
                                'id' => '70:ee:50:00:00:00',
                                'type' => 'NAPlug',
                                'reachable' => true,
                                'wifi_strength' => 54,
                                'firmware_revision' => 240,
                            ],
                            [
                                'id' => '04:00:00:00:00:01',
                                'type' => 'NATherm1',
                                'reachable' => true,
                                'boiler_status' => true,
                                'battery_state' => 'high',
                                'battery_level' => 3900,
                                'rf_strength' => 68,
                                'firmware_revision' => 76,
                            ],
                            [
                                'id' => '09:00:00:00:00:02',
                                'type' => 'NRV',
                                'reachable' => true,
                                'battery_state' => 'medium',
                                'battery_level' => 2700,
                                'rf_strength' => 72,
                                'firmware_revision' => 85,
                            ],
                        ],
                    ],
                ],
            ]),
        ];
    }

    if (str_ends_with($url, '/setroomthermpoint') || str_ends_with($url, '/setthermmode') || str_ends_with($url, '/switchhomeschedule')) {
        return ['status' => 200, 'error' => '', 'body' => json_encode(['status' => 'ok'])];
    }

    return ['status' => 404, 'error' => '', 'body' => '{}'];
};

netatmoIot::setClient(new netatmoIotClient($energyMockHttp));
$stats = netatmoIot::syncHomes(true, true);

assertSame(1, $stats['homes'], 'Sync discovers 1 Energy home');
assertSame(2, $stats['rooms'], 'Sync discovers 2 Energy rooms (ignores Camera room)');
assertSame(3, $stats['modules'], 'Sync discovers 3 Energy modules (ignores Camera NOC)');
assertSame(6, $stats['created'], 'Total 6 eqLogics created (1 home + 2 rooms + 3 modules)');

$homeEq = eqLogic::byLogicalId('home_home_abc', 'netatmoIot');
assertTrue($homeEq instanceof netatmoIot, 'Home eqLogic exists');
assertSame('sched_1', $homeEq->cmdValues['schedule_id'], 'Selected schedule_id populated');
assertSame('Semaine', $homeEq->cmdValues['schedule_name'], 'Selected schedule_name populated');
assertSame(1, $homeEq->cmdValues['heating_rooms_count'], 'Home heating_rooms_count = 1');
assertSame('schedule', $homeEq->cmdValues['therm_mode'], 'Home therm_mode = schedule');

$setScheduleCmd = $homeEq->getCmd('action', 'set_schedule');
assertSame('sched_1|Semaine;sched_2|Vacances', $setScheduleCmd->getConfiguration('listValue'), 'set_schedule listValue populated');

$salonEq = eqLogic::byLogicalId('room_home_abc_101', 'netatmoIot');
assertSame(19.8, $salonEq->cmdValues['therm_measured_temperature'], 'Salon measured temp = 19.8');
assertSame(21.0, $salonEq->cmdValues['therm_setpoint_temperature'], 'Salon setpoint = 21.0');
assertSame(1, $salonEq->cmdValues['heating_state'], 'Salon heating_state = 1');
assertSame(1, $salonEq->cmdValues['anticipating'], 'Salon anticipating = 1');

$chambreEq = eqLogic::byLogicalId('room_home_abc_102', 'netatmoIot');
assertSame(0, $chambreEq->cmdValues['heating_state'], 'Chambre heating_state = 0');
assertSame(1, $chambreEq->cmdValues['open_window'], 'Chambre open_window = 1');

$thermEq = eqLogic::byLogicalId('module_04:00:00:00:00:01', 'netatmoIot');
assertSame(1, $thermEq->cmdValues['boiler_status'], 'Thermostat boiler_status = 1');
assertSame(60, $thermEq->cmdValues['battery_percent'], 'NATherm1 3900mV => 60%');
assertSame(60, $thermEq->lastBatteryStatus, 'Jeedom batteryStatus() updated for NATherm1');

$nrvEq = eqLogic::byLogicalId('module_09:00:00:00:00:02', 'netatmoIot');
assertSame(50, $nrvEq->cmdValues['battery_percent'], 'NRV 2700mV => 50%');
assertSame(50, $nrvEq->lastBatteryStatus, 'Jeedom batteryStatus() updated for NRV');

// ---------------------------------------------------------------------------
// Test 3: Control actions (set_temp, mode_home, mode_away, set_schedule)
// ---------------------------------------------------------------------------
$apiCalls = [];

/** @var netatmoIotCmd $setTempCmd */
$setTempCmd = $salonEq->getCmd('action', 'set_temp');
$setTempCmd->execute(['slider' => 21.4]);
assertSame('/setroomthermpoint', substr($apiCalls[0]['url'], -18), 'set_temp calls /setroomthermpoint');
assertSame('manual', $apiCalls[0]['params']['mode'], 'set_temp sends mode=manual');
assertSame(21.5, $apiCalls[0]['params']['temp'], 'set_temp rounds to nearest 0.5°C (21.5)');
assertTrue(!empty($apiCalls[0]['params']['endtime']), 'set_temp includes endtime from manual_duration');
assertSame(21.5, $salonEq->cmdValues['therm_setpoint_temperature'], 'Salon setpoint optimistically updated');

$apiCalls = [];
$modeAwayCmd = $homeEq->getCmd('action', 'mode_away');
$modeAwayCmd->execute();
assertSame(1, count($apiCalls), 'mode_away performs single API call (no stale homestatus overwrite)');
assertSame('away', $apiCalls[0]['params']['mode'], 'mode_away calls setthermmode with mode=away');
assertSame('away', $homeEq->cmdValues['therm_mode'], 'home therm_mode remains away');

$apiCalls = [];
$setScheduleCmd->execute(['select' => 'sched_2']);
assertSame(1, count($apiCalls), 'set_schedule performs single API call');
assertSame('sched_2', $apiCalls[0]['params']['schedule_id'], 'set_schedule calls switchhomeschedule with sched_2');
assertSame('Vacances', $homeEq->cmdValues['schedule_name'], 'schedule_name updated to Vacances');

// Verify lastCommunication is recorded on reachable equipments
assertTrue($salonEq->getStatus('lastCommunication', '') !== '', 'Reachable room records lastCommunication');
assertTrue($nrvEq->getStatus('lastCommunication', '') !== '', 'Reachable NRV records lastCommunication');
assertTrue($homeEq->getStatus('lastCommunication', '') !== '', 'Home records lastCommunication');
assertTrue($nrvEq->emptyCacheWidgetCount > 0, 'postSave invalidates widget cache via emptyCacheWidget');

// ---------------------------------------------------------------------------
// Test 4: Dedicated NRV valve widget rendering (dashboard & mobile)
// ---------------------------------------------------------------------------
assertSame(4, netatmoIot::computeRfBars(58), 'RF <= 60 => 4 bars');
assertSame(3, netatmoIot::computeRfBars(68), 'RF 68 => 3 bars');
assertSame(2, netatmoIot::computeRfBars(75), 'RF 75 => 2 bars');
assertSame(1, netatmoIot::computeRfBars(92), 'RF 92 => 1 bar');
assertSame(0, netatmoIot::computeRfBars(null), 'RF null => 0 bars');

$nrvHtml = $nrvEq->toHtml('dashboard');
assertTrue(str_contains($nrvHtml, 'netatmoIot-nrv-widget'), 'NRV renders dedicated dashboard widget');
assertTrue(str_contains($nrvHtml, 'class="widget-name nrv-header "'), 'NRV shows title bar by default when Masquer le nom is unchecked');
assertTrue(str_contains($nrvHtml, 'Chambre'), 'NRV widget displays linked room name');
assertTrue(str_contains($nrvHtml, '18.2'), 'NRV widget displays linked room measured temp');
assertTrue(str_contains($nrvHtml, '18.0'), 'NRV widget displays linked room setpoint');
assertTrue(str_contains($nrvHtml, '50%'), 'NRV widget displays battery percent');
assertTrue(str_contains($nrvHtml, 'v85'), 'NRV widget displays firmware version');
assertTrue(str_contains($nrvHtml, '<button type="button" class="nrv-refresh-btn'), 'NRV places prominent refresh button in footer');
assertTrue(str_contains($nrvHtml, 'nrv-badges '), 'NRV badges container shown when open_window=1');
assertTrue(!str_contains($nrvHtml, '#room_setpoint#') && !str_contains($nrvHtml, '#hide_header#') && !str_contains($nrvHtml, '#room_anticipating_id#') && !str_contains($nrvHtml, '#badges_hidden#'), 'NRV dashboard template has no unreplaced placeholders');
assertTrue(!str_contains($nrvHtml, '{{') && !str_contains($nrvHtml, '}}'), 'NRV dashboard template has all {{ }} translated');

// Verify .nrv-badges is hidden when no alert badge is active
$chambreEq->checkAndUpdateCmd('open_window', 0);
$chambreEq->checkAndUpdateCmd('anticipating', 0);
$nrvEq->checkAndUpdateCmd('anticipating', 0);
$nrvHtmlNoBadges = $nrvEq->toHtml('dashboard');
assertTrue(str_contains($nrvHtmlNoBadges, 'class="nrv-badges hidden"'), 'NRV hides badges container when no alert badge is active');

// Hiding title bar when "Masquer le nom" is checked (showNameOndashboard=0)
$nrvEq->setDisplay('showNameOndashboard', 0);
$nrvHtmlNoName = $nrvEq->toHtml('dashboard');
assertTrue(str_contains($nrvHtmlNoName, 'nrv-header hidden'), 'NRV hides title bar when showNameOndashboard=0 (Masquer le nom)');

// Re-enabling name shows title bar again
$nrvEq->setDisplay('showNameOndashboard', 1);
$nrvHtmlWithHeader = $nrvEq->toHtml('dashboard');
assertTrue(str_contains($nrvHtmlWithHeader, 'class="widget-name nrv-header "'), 'NRV shows title bar again when showNameOndashboard=1');

$nrvMobileHtml = $nrvEq->toHtml('mobile');
assertTrue(str_contains($nrvMobileHtml, 'netatmoIot-nrv-mobile'), 'NRV renders dedicated mobile widget');
assertTrue(str_contains($nrvMobileHtml, 'widget-name nrvm-head'), 'NRV mobile header includes Jeedom widget-name class');
assertTrue(str_contains($nrvMobileHtml, '18.2'), 'NRV mobile widget displays room temp');
assertTrue(!str_contains($nrvMobileHtml, '{{') && !str_contains($nrvMobileHtml, '}}'), 'NRV mobile template has all {{ }} translated');

// NATherm1 renders dedicated Thermostat dashboard & mobile widgets
$thermHtml = $thermEq->toHtml('dashboard');
assertTrue(str_contains($thermHtml, 'netatmoIot-thm-widget'), 'NATherm1 renders dedicated dashboard Thermostat widget');
assertTrue(str_contains($thermHtml, 'Chaudière ON'), 'NATherm1 widget displays boiler ON status');
assertTrue(str_contains($thermHtml, '19.8'), 'NATherm1 widget displays linked Salon temp');
assertTrue(str_contains($thermHtml, 'class="widget-name thm-header "'), 'NATherm1 shows title bar by default');
$thermEq->setDisplay('showNameOndashboard', 0);
assertTrue(str_contains($thermEq->toHtml('dashboard'), 'thm-header hidden'), 'NATherm1 hides title bar when showNameOndashboard=0');
assertTrue(!str_contains($thermHtml, '{{') && !str_contains($thermHtml, '}}'), 'NATherm1 dashboard template has all {{ }} translated');

$thermMobileHtml = $thermEq->toHtml('mobile');
assertTrue(str_contains($thermMobileHtml, 'netatmoIot-thm-mobile'), 'NATherm1 renders dedicated mobile Thermostat widget');
assertTrue(!str_contains($thermMobileHtml, '{{') && !str_contains($thermMobileHtml, '}}'), 'NATherm1 mobile template has all {{ }} translated');

// NAPlug relay still falls back to standard Jeedom tile
$relayEq = eqLogic::byLogicalId('module_70:ee:50:00:00:00', 'netatmoIot');
assertTrue(str_contains($relayEq->toHtml('dashboard'), '<default-jeedom-tile'), 'NAPlug relay uses standard Jeedom tile');

// Disabling custom widget on NRV and NATherm1 falls back to standard Jeedom tile
$nrvEq->setConfiguration('use_custom_widget', 0);
$nrvFallbackHtml = $nrvEq->toHtml('dashboard');
assertTrue(str_contains($nrvFallbackHtml, '<default-jeedom-tile'), 'NRV falls back to standard tile when use_custom_widget=0');
$thermEq->setConfiguration('use_custom_widget', 0);
assertTrue(str_contains($thermEq->toHtml('dashboard'), '<default-jeedom-tile'), 'NATherm1 falls back to standard tile when use_custom_widget=0');

// Linked room update triggers refreshWidget on attached NRV + clears end_time when manual_duration=0
$beforeRefresh = $nrvEq->widgetRefreshCount;
$chambreEq->checkAndUpdateCmd('therm_setpoint_end_time', '2026-12-26 15:00');
$chambreEq->setConfiguration('manual_duration', 0);
$chambreSetTemp = $chambreEq->getCmd('action', 'set_temp');
$chambreSetTemp->execute(['slider' => 20.5]);
assertTrue($nrvEq->widgetRefreshCount > $beforeRefresh, 'Room setpoint change refreshes linked NRV widget');
assertSame('', $chambreEq->cmdValues['therm_setpoint_end_time'], 'set_temp clears stale end_time when manual_duration=0');

// Orphan equipment detection during syncHomes
$orphan = new netatmoIot();
$orphan->setEqType_name('netatmoIot');
$orphan->setLogicalId('module_dead:be:ef:00:00:00');
$orphan->setName('Ancienne Vanne');
$orphan->setConfiguration('device_type', 'NRV');
$orphan->setConfiguration('home_id', 'home_abc');
$orphan->save();
$statsWithOrphan = netatmoIot::syncHomes(true, false);
assertSame(1, $statsWithOrphan['orphans'], 'syncHomes detects 1 orphan equipment');
assertTrue(eqLogic::byLogicalId('module_dead:be:ef:00:00:00', 'netatmoIot') instanceof netatmoIot, 'Orphan equipment is not auto-deleted');

// refreshAllHomes returns error map when homestatus fails
netatmoIot::setClient(new netatmoIotClient(fn(): array => ['status' => 429, 'error' => '', 'body' => '{}']));
$refreshRes = netatmoIot::refreshAllHomes(true);
assertSame(0, $refreshRes['refreshed'], 'refreshAllHomes reports 0 refreshed on 429');
assertTrue(!empty($refreshRes['errors']['home_abc']), 'refreshAllHomes returns error details per home');

// ---------------------------------------------------------------------------
// Test 5: HTTP 401 retry, HTTP 429 rate-limit, invalid_grant alert & Cron gating
// ---------------------------------------------------------------------------
eqLogic::resetAll();
config::save('client_id', 'cid', 'netatmoIot');
config::save('client_secret', 'csec', 'netatmoIot');
config::save('access_token', 'stale_token', 'netatmoIot');
config::save('refresh_token', 'valid_refresh', 'netatmoIot');
config::save('expires_at', time() + 3600, 'netatmoIot');

$attempt = 0;
$retryClient = new netatmoIotClient(function (string $method, string $url, array $params, array $headers) use (&$attempt): array {
    if ($url === netatmoIotClient::OAUTH_TOKEN_URL) {
        return [
            'status' => 200,
            'error' => '',
            'body' => json_encode([
                'access_token' => 'fresh_token_after_401',
                'refresh_token' => 'rotated_refresh_after_401',
                'expires_in' => 10800,
            ]),
        ];
    }
    $attempt++;
    if ($attempt === 1) {
        return ['status' => 401, 'error' => '', 'body' => json_encode(['error' => ['code' => 2, 'message' => 'Invalid access token']])];
    }
    return ['status' => 200, 'error' => '', 'body' => json_encode(['status' => 'ok', 'body' => ['homes' => []]])];
});

$res401 = $retryClient->getHomesData();
assertSame('ok', $res401['status'] ?? '', 'HTTP 401 triggers refresh and succeeds on retry');
assertSame('fresh_token_after_401', config::byKey('access_token', 'netatmoIot'), 'Access token updated after 401 retry');

// HTTP 429 rate limit
$rateLimitClient = new netatmoIotClient(fn(): array => ['status' => 429, 'error' => '', 'body' => '{}']);
$got429 = false;
try {
    $rateLimitClient->getHomesData();
} catch (RuntimeException $e) {
    $got429 = str_contains($e->getMessage(), '429');
}
assertTrue($got429, 'HTTP 429 throws explicit quota exception');

// OAuth invalid_grant adds Jeedom alert message
$revokedClient = new netatmoIotClient(fn(): array => [
    'status' => 400,
    'error' => '',
    'body' => json_encode(['error' => 'invalid_grant', 'error_description' => 'Refresh token revoked']),
]);
$gotRevoked = false;
try {
    $revokedClient->refreshAccessToken(true);
} catch (RuntimeException $e) {
    $gotRevoked = str_contains($e->getMessage(), 'invalid_grant');
}
assertTrue($gotRevoked, 'Revoked refresh token raises invalid_grant exception');
assertTrue(count(message::$entries) === 1 && message::$entries[0][2] === 'oauth_expired', 'invalid_grant adds oauth_expired alert to Jeedom message center');

// Cron gating check
config::save('refresh_cron', 'cron30', 'netatmoIot');
$cronCalled = false;
netatmoIot::setClient(new netatmoIotClient(function () use (&$cronCalled): array {
    $cronCalled = true;
    return ['status' => 200, 'error' => '', 'body' => json_encode(['status' => 'ok', 'body' => ['home' => ['id' => 'h1', 'rooms' => [], 'modules' => []]]])];
}));
netatmoIot::cron15();
assertTrue(!$cronCalled, 'cron15 does nothing when refresh_cron is cron30');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
