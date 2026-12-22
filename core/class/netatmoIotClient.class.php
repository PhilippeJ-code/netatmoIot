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

class netatmoIotClient {
    public const PLUGIN_ID = 'netatmoIot';
    public const OAUTH_AUTHORIZE_URL = 'https://api.netatmo.com/oauth2/authorize';
    public const OAUTH_TOKEN_URL = 'https://api.netatmo.com/oauth2/token';
    public const API_BASE_URL = 'https://api.netatmo.com/api';
    public const DEFAULT_SCOPES = 'read_thermostat write_thermostat';

    public const TOKEN_REFRESH_MARGIN = 120;
    public const HTTP_TIMEOUT = 15;
    public const HTTP_CONNECT_TIMEOUT = 8;

    public const ALLOWED_THERM_MODES = ['schedule', 'away', 'hg'];
    public const ALLOWED_ROOM_MODES = ['manual', 'home', 'max', 'off'];

    /** @var callable|null Custom HTTP transport for testing */
    private $httpHandler;

    public function __construct(?callable $httpHandler = null) {
        $this->httpHandler = $httpHandler;
    }

    /**
     * Returns the OAuth2 redirect URI to configure in dev.netatmo.com.
     */
    public static function getRedirectUri(): string {
        $override = trim((string) config::byKey('redirect_uri_override', self::PLUGIN_ID, ''));
        if ($override !== '') {
            return $override;
        }
        $externalUrl = rtrim((string) network::getNetworkAccess('external'), '/');
        return $externalUrl . '/plugins/' . self::PLUGIN_ID . '/core/php/callback.php';
    }

    /**
     * Generates the Netatmo OAuth2 authorize URL and stores a single-use CSRF state token.
     */
    public function createAuthorizationUrl(): string {
        $clientId = trim((string) config::byKey('client_id', self::PLUGIN_ID, ''));
        $clientSecret = trim((string) config::byKey('client_secret', self::PLUGIN_ID, ''));

        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Veuillez renseigner le Client ID et le Client Secret avant de connecter votre compte Netatmo.');
        }

        $redirectUri = self::getRedirectUri();
        if (!str_starts_with($redirectUri, 'http://') && !str_starts_with($redirectUri, 'https://')) {
            throw new RuntimeException('L\'URL externe Jeedom n\'est pas configurée. Configurez-la dans Réglages > Système > Configuration > Réseaux.');
        }

        $state = bin2hex(random_bytes(24));
        cache::set(self::PLUGIN_ID . '::oauth_state', $state, 600);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => self::DEFAULT_SCOPES,
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::OAUTH_AUTHORIZE_URL . '?' . $query;
    }

    /**
     * Validates and consumes the single-use CSRF state token.
     */
    public function validateOAuthState(string $state): bool {
        $cacheKey = self::PLUGIN_ID . '::oauth_state';
        $expected = (string) cache::byKey($cacheKey)->getValue('');
        cache::byKey($cacheKey)->remove();

        if ($expected === '' || $state === '') {
            return false;
        }

        return hash_equals($expected, $state);
    }

    /**
     * Exchanges an OAuth2 authorization code for access and refresh tokens.
     */
    public function exchangeAuthorizationCode(string $code): array {
        $clientId = trim((string) config::byKey('client_id', self::PLUGIN_ID, ''));
        $clientSecret = trim((string) config::byKey('client_secret', self::PLUGIN_ID, ''));

        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Client ID ou Client Secret manquant.');
        }

        $response = $this->httpRequest('POST', self::OAUTH_TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'redirect_uri' => self::getRedirectUri(),
            'scope' => self::DEFAULT_SCOPES,
        ], [
            'Accept: application/json',
        ]);

        $data = $this->decodeJsonResponse($response, 'OAuth2 token exchange');
        $this->persistTokens($data);

        log::add(self::PLUGIN_ID, 'info', 'Connexion OAuth2 Netatmo réussie.');
        return $this->getConnectionStatus();
    }

    /**
     * Refreshes the OAuth2 access token using a file lock to protect refresh_token rotation.
     */
    public function refreshAccessToken(bool $force = false): string {
        $lockHandle = $this->acquireTokenLock();

        try {
            $currentAccessToken = (string) config::byKey('access_token', self::PLUGIN_ID, '', true);
            $expiresAt = (int) config::byKey('expires_at', self::PLUGIN_ID, 0, true);

            if (!$force && $currentAccessToken !== '' && ($expiresAt - self::TOKEN_REFRESH_MARGIN) > time()) {
                return $currentAccessToken;
            }

            $refreshToken = (string) config::byKey('refresh_token', self::PLUGIN_ID, '', true);
            $clientId = trim((string) config::byKey('client_id', self::PLUGIN_ID, '', true));
            $clientSecret = trim((string) config::byKey('client_secret', self::PLUGIN_ID, '', true));

            if ($refreshToken === '' || $clientId === '' || $clientSecret === '') {
                throw new RuntimeException('Compte Netatmo non connecté. Veuillez lancer l\'authentification OAuth2 dans la configuration du plugin.');
            }

            log::add(self::PLUGIN_ID, 'debug', 'Renouvellement du token OAuth2 Netatmo...');

            $response = $this->httpRequest('POST', self::OAUTH_TOKEN_URL, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ], [
                'Accept: application/json',
            ]);

            $data = $this->decodeJsonResponse($response, 'OAuth2 token refresh', true);
            $this->persistTokens($data);

            return (string) $data['access_token'];
        } finally {
            $this->releaseTokenLock($lockHandle);
        }
    }

    /**
     * Returns a valid access token, refreshing automatically when needed.
     */
    public function getValidAccessToken(): string {
        $accessToken = (string) config::byKey('access_token', self::PLUGIN_ID, '');
        $expiresAt = (int) config::byKey('expires_at', self::PLUGIN_ID, 0);

        if ($accessToken !== '' && ($expiresAt - self::TOKEN_REFRESH_MARGIN) > time()) {
            return $accessToken;
        }

        return $this->refreshAccessToken(false);
    }

    /**
     * Clears stored OAuth2 tokens.
     */
    public function disconnect(): void {
        foreach (['access_token', 'refresh_token', 'expires_at', 'oauth_scope'] as $key) {
            config::remove($key, self::PLUGIN_ID);
        }
        cache::byKey(self::PLUGIN_ID . '::oauth_state')->remove();
        log::add(self::PLUGIN_ID, 'info', 'Déconnexion du compte Netatmo effectuée.');
    }

    /**
     * Checks whether OAuth2 credentials are currently stored.
     */
    public function isConnected(): bool {
        $refreshToken = (string) config::byKey('refresh_token', self::PLUGIN_ID, '');
        $accessToken = (string) config::byKey('access_token', self::PLUGIN_ID, '');
        $expiresAt = (int) config::byKey('expires_at', self::PLUGIN_ID, 0);

        return $refreshToken !== '' || ($accessToken !== '' && $expiresAt > time());
    }

    /**
     * Returns safe connection status metadata for the UI (without exposing raw tokens).
     */
    public function getConnectionStatus(): array {
        $expiresAt = (int) config::byKey('expires_at', self::PLUGIN_ID, 0);
        $hasRefresh = (string) config::byKey('refresh_token', self::PLUGIN_ID, '') !== '';
        $scope = (string) config::byKey('oauth_scope', self::PLUGIN_ID, '');

        return [
            'connected' => $this->isConnected(),
            'has_refresh_token' => $hasRefresh,
            'expires_at' => $expiresAt,
            'expires_at_formatted' => $expiresAt > 0 ? date('Y-m-d H:i:s', $expiresAt) : '',
            'expires_in' => max(0, $expiresAt - time()),
            'scope' => $scope,
        ];
    }

    /**
     * GET /api/homesdata — Retrieves topology of homes, rooms, modules, and schedules.
     */
    public function getHomesData(?string $homeId = null): array {
        $params = [];
        if ($homeId !== null && $homeId !== '') {
            $params['home_id'] = $homeId;
        }
        return $this->apiRequest('GET', '/homesdata', $params);
    }

    /**
     * GET /api/homestatus — Retrieves real-time status of rooms and modules for one home.
     */
    public function getHomeStatus(string $homeId): array {
        if (trim($homeId) === '') {
            throw new InvalidArgumentException('home_id requis pour getHomeStatus.');
        }
        return $this->apiRequest('GET', '/homestatus', ['home_id' => $homeId]);
    }

    /**
     * POST /api/setthermmode — Changes the heating mode for a home (schedule, away, hg).
     */
    public function setThermMode(string $homeId, string $mode, ?int $endTime = null, ?string $scheduleId = null): array {
        if (!in_array($mode, self::ALLOWED_THERM_MODES, true)) {
            throw new InvalidArgumentException('Mode maison invalide : ' . $mode . '. Valeurs autorisées : ' . implode(', ', self::ALLOWED_THERM_MODES));
        }

        $params = [
            'home_id' => $homeId,
            'mode' => $mode,
        ];

        if ($endTime !== null && $endTime > 0 && in_array($mode, ['away', 'hg'], true)) {
            $params['endtime'] = $endTime;
        }
        if ($scheduleId !== null && $scheduleId !== '' && $mode === 'schedule') {
            $params['schedule_id'] = $scheduleId;
        }

        return $this->apiRequest('POST', '/setthermmode', $params);
    }

    /**
     * POST /api/setroomthermpoint — Changes the temperature setpoint or mode of a room.
     */
    public function setRoomThermPoint(string $homeId, string $roomId, string $mode, ?float $temp = null, ?int $endTime = null): array {
        if (!in_array($mode, self::ALLOWED_ROOM_MODES, true)) {
            throw new InvalidArgumentException('Mode pièce invalide : ' . $mode . '. Valeurs autorisées : ' . implode(', ', self::ALLOWED_ROOM_MODES));
        }

        $params = [
            'home_id' => $homeId,
            'room_id' => $roomId,
            'mode' => $mode,
        ];

        if ($mode === 'manual') {
            if ($temp === null) {
                throw new InvalidArgumentException('Une température est requise pour le mode manual.');
            }
            $clampedTemp = max(5.0, min(30.0, round($temp * 2) / 2));
            $params['temp'] = $clampedTemp;
        }

        if ($endTime !== null && $endTime > 0 && in_array($mode, ['manual', 'max'], true)) {
            $params['endtime'] = $endTime;
        }

        return $this->apiRequest('POST', '/setroomthermpoint', $params);
    }

    /**
     * POST /api/switchhomeschedule — Switches the active heating schedule of a home.
     */
    public function switchHomeSchedule(string $homeId, string $scheduleId): array {
        if (trim($homeId) === '' || trim($scheduleId) === '') {
            throw new InvalidArgumentException('home_id et schedule_id sont requis pour switchHomeSchedule.');
        }

        return $this->apiRequest('POST', '/switchhomeschedule', [
            'home_id' => $homeId,
            'schedule_id' => $scheduleId,
        ]);
    }

    /**
     * Executes an authenticated call against the Netatmo API with automatic 401 token retry.
     */
    public function apiRequest(string $method, string $endpoint, array $params = [], bool $retryOnUnauthorized = true): array {
        $accessToken = $this->getValidAccessToken();
        $url = self::API_BASE_URL . '/' . ltrim($endpoint, '/');

        log::add(self::PLUGIN_ID, 'debug', sprintf(
            'API %s %s params=%s',
            $method,
            $endpoint,
            json_encode($this->redactSensitiveData($params), JSON_UNESCAPED_UNICODE)
        ));

        $response = $this->httpRequest($method, $url, $params, [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/json',
        ]);

        if ($response['status'] === 401 && $retryOnUnauthorized) {
            log::add(self::PLUGIN_ID, 'debug', 'HTTP 401 reçu sur ' . $endpoint . ', tentative de renouvellement du token...');
            $this->refreshAccessToken(true);
            return $this->apiRequest($method, $endpoint, $params, false);
        }

        if ($response['status'] === 429) {
            throw new RuntimeException('Quota API Netatmo dépassé (HTTP 429). Réessayez ultérieurement ou augmentez l\'intervalle de rafraîchissement.');
        }

        return $this->decodeJsonResponse($response, 'API ' . $endpoint);
    }

    /**
     * Performs an HTTP request via cURL (or injected test handler).
     *
     * @return array{status: int, body: string, error: string}
     */
    protected function httpRequest(string $method, string $url, array $params = [], array $headers = []): array {
        if ($this->httpHandler !== null) {
            return ($this->httpHandler)($method, $url, $params, $headers);
        }

        $methodUpper = strtoupper($method);
        $ch = curl_init();
        if ($ch === false) {
            throw new RuntimeException('Impossible d\'initialiser cURL.');
        }

        if ($methodUpper === 'GET' && !empty($params)) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator . http_build_query($params);
        }

        if ($methodUpper === 'POST' || ($methodUpper !== 'GET' && !empty($params))) {
            $hasContentType = false;
            foreach ($headers as $h) {
                if (stripos($h, 'Content-Type:') === 0) {
                    $hasContentType = true;
                    break;
                }
            }
            if (!$hasContentType) {
                $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            }
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::HTTP_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::HTTP_CONNECT_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Jeedom-netatmoIot/1.0',
        ]);

        if ($methodUpper === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        } elseif ($methodUpper !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methodUpper);
            if (!empty($params)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            }
        }

        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Erreur réseau lors de l\'appel Netatmo : ' . $error);
        }

        return [
            'status' => $status,
            'body' => (string) $body,
            'error' => $error,
        ];
    }

    /**
     * Decodes a Netatmo JSON response and raises meaningful exceptions on errors.
     */
    private function decodeJsonResponse(array $response, string $context, bool $isOAuthRefresh = false): array {
        $status = (int) ($response['status'] ?? 0);
        $rawBody = (string) ($response['body'] ?? '');
        $decoded = json_decode($rawBody, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf(
                'Réponse Netatmo invalide (%s, HTTP %d) : %s',
                $context,
                $status,
                substr($rawBody, 0, 200)
            ));
        }

        if ($status >= 400 || isset($decoded['error'])) {
            $errorCode = '';
            $errorMessage = 'Erreur inconnue';

            if (is_array($decoded['error'] ?? null)) {
                $errorCode = (string) ($decoded['error']['code'] ?? '');
                $errorMessage = (string) ($decoded['error']['message'] ?? $errorMessage);
            } elseif (is_string($decoded['error'] ?? null)) {
                $errorCode = $decoded['error'];
                $errorMessage = (string) ($decoded['error_description'] ?? $decoded['error']);
            }

            if ($isOAuthRefresh && in_array($errorCode, ['invalid_grant', 'invalid_client', 'unauthorized_client'], true)) {
                $alert = 'Authentification Netatmo expirée ou révoquée (' . $errorCode . '). Veuillez reconnecter votre compte dans la configuration du plugin Netatmo IoT.';
                log::add(self::PLUGIN_ID, 'error', $alert);
                message::add(self::PLUGIN_ID, $alert, '', 'oauth_expired');
            }

            throw new RuntimeException(sprintf(
                'Erreur Netatmo (%s, HTTP %d, code=%s) : %s',
                $context,
                $status,
                $errorCode !== '' ? $errorCode : 'n/a',
                $errorMessage
            ));
        }

        return $decoded;
    }

    /**
     * Persists OAuth2 token payload in Jeedom configuration.
     */
    private function persistTokens(array $data): void {
        if (empty($data['access_token'])) {
            throw new RuntimeException('Réponse OAuth2 Netatmo incomplète : access_token absent.');
        }

        $expiresIn = (int) ($data['expires_in'] ?? $data['expire_in'] ?? 10800);
        $expiresAt = time() + max(60, $expiresIn);

        config::save('access_token', (string) $data['access_token'], self::PLUGIN_ID);
        if (!empty($data['refresh_token'])) {
            config::save('refresh_token', (string) $data['refresh_token'], self::PLUGIN_ID);
        }
        config::save('expires_at', $expiresAt, self::PLUGIN_ID);

        if (isset($data['scope'])) {
            $scope = is_array($data['scope']) ? implode(' ', $data['scope']) : (string) $data['scope'];
            config::save('oauth_scope', $scope, self::PLUGIN_ID);
        }
    }

    /**
     * Acquires an exclusive filesystem lock to prevent concurrent refresh_token rotation races.
     *
     * @return resource|null
     */
    private function acquireTokenLock() {
        $tmpDir = jeedom::getTmpFolder(self::PLUGIN_ID);
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $lockFile = rtrim($tmpDir, '/\\') . DIRECTORY_SEPARATOR . 'token.lock';
        $handle = @fopen($lockFile, 'c+');
        if ($handle !== false) {
            @flock($handle, LOCK_EX);
            return $handle;
        }
        return null;
    }

    /**
     * Releases the token file lock.
     *
     * @param resource|null $handle
     */
    private function releaseTokenLock($handle): void {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /**
     * Masks sensitive keys before logging.
     */
    private function redactSensitiveData(array $data): array {
        $sensitiveKeys = ['client_secret', 'access_token', 'refresh_token', 'code', 'Authorization'];
        $sanitized = $data;
        foreach ($sensitiveKeys as $key) {
            if (array_key_exists($key, $sanitized)) {
                $sanitized[$key] = '***REDACTED***';
            }
        }
        return $sanitized;
    }
}
