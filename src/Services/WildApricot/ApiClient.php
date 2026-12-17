<?php
declare(strict_types=1);

namespace NSXCA\Services\WildApricot;

use RuntimeException;

/**
 * Thin Wild Apricot API v2.2 client.
 *
 * - App token: client_credentials grant using the account API key.
 * - Member login: OAuth authorization-code flow against the WA-hosted login
 *   page (ported from Beta/fredlogin.php + fredcallback.php). The member's
 *   password is only ever typed into Wild Apricot.
 * - Member logout: WA SSO logout via a nonce (Beta/fredlogout.php), so the
 *   member is also signed out of the WA portal used for checkout.
 * - GET responses are cached on disk; the WA API is slow and rate-limited.
 *
 * NOTE: not yet exercised against the live account — the site runs on mock
 * data until credentials are added to config/config.local.php.
 */
final class ApiClient
{
    private const AUTH_URL = 'https://oauth.wildapricot.org/auth/token';
    private const API_URL  = 'https://api.wildapricot.org/v2.2';

    private ?string $token = null;
    private ?int $accountId;

    public function __construct(private array $config, private string $cacheDir)
    {
        $this->accountId = $config['account_id'] ?? null;
    }

    public function accountId(): int
    {
        if ($this->accountId === null) {
            $this->appToken();
        }
        return (int) $this->accountId;
    }

    /** GET /accounts/{id}/{path} */
    public function get(string $path, array $query = [], ?int $ttl = null): array
    {
        $url = self::API_URL . '/accounts/' . $this->accountId() . '/' . ltrim($path, '/');
        if ($query) {
            $url .= '?' . http_build_query($query);
        }
        $ttl ??= (int) ($this->config['cache_ttl'] ?? 300);
        $cacheFile = $this->cacheDir . '/wa_' . sha1($url) . '.json';
        if ($ttl > 0 && is_file($cacheFile) && filemtime($cacheFile) > time() - $ttl) {
            return json_decode((string) file_get_contents($cacheFile), true);
        }
        $data = $this->request('GET', $url, $this->appToken());
        if ($ttl > 0) {
            @mkdir($this->cacheDir, 0775, true);
            file_put_contents($cacheFile, json_encode($data));
        }
        return $data;
    }

    /** Uncached call with an explicit bearer token (e.g. a member token). */
    public function call(string $method, string $path, string $token, ?array $body = null): array
    {
        $url = str_starts_with($path, 'http') ? $path : self::API_URL . '/' . ltrim($path, '/');
        return $this->request($method, $url, $token, $body);
    }

    /** Uncached call using the server API key (fallback when a member token isn't allowed). */
    public function appCall(string $method, string $path, ?array $body = null): array
    {
        return $this->request($method, self::API_URL . '/accounts/' . $this->accountId() . '/' . ltrim($path, '/'), $this->appToken(), $body);
    }

    /** WA-hosted login page the member is sent to. */
    public function authorizeUrl(string $state, string $redirectUri): string
    {
        return rtrim($this->config['portal_url'], '/') . '/sys/login/OAuthLogin?' . http_build_query([
            'client_id'     => $this->config['client_id'],
            'redirect_uri'  => $redirectUri,
            'scope'         => 'auto',
            'state'         => $state,
            'response_type' => 'code',
        ]);
    }

    /** Exchange the one-time code from the login redirect for a member token. */
    public function codeToken(string $code, string $redirectUri): array
    {
        $res = $this->tokenRequest($this->clientBasic(), [
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'client_id'    => $this->config['client_id'],
            'redirect_uri' => $redirectUri,
            'scope'        => 'auto',
        ]);
        $this->accountId ??= isset($res['Permissions'][0]['AccountId']) ? (int) $res['Permissions'][0]['AccountId'] : null;
        return $res;
    }

    /** Swap a member's refresh token for a new access token (member tokens expire). */
    public function refreshToken(string $refreshToken): array
    {
        return $this->tokenRequest($this->clientBasic(), [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * WA SSO logout: POST /sys/login/logoutnonce with the member token, then the
     * browser visits /sys/login/logout?nonce=... and WA bounces to $returnUrl.
     * Returns null if WA doesn't hand back a nonce (token already expired, etc).
     */
    public function logoutUrl(string $memberToken, string $email, string $returnUrl): ?string
    {
        $portal = rtrim($this->config['portal_url'], '/');
        $ch = curl_init($portal . '/sys/login/logoutnonce');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(['token' => $memberToken, 'email' => $email, 'redirectUrl' => $returnUrl]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        try {
            $nonce = $this->finish($ch)['nonce'] ?? null;
        } catch (RuntimeException) {
            return null;
        }
        return $nonce ? $portal . '/sys/login/logout?nonce=' . rawurlencode((string) $nonce) : null;
    }

    public function hasApiKey(): bool
    {
        return ($this->config['api_key'] ?? '') !== '';
    }

    private function clientBasic(): string
    {
        return base64_encode($this->config['client_id'] . ':' . $this->config['client_secret']);
    }

    private function appToken(): string
    {
        if ($this->token === null) {
            $res = $this->tokenRequest(
                base64_encode('APIKEY:' . $this->config['api_key']),
                ['grant_type' => 'client_credentials', 'scope' => 'auto']
            );
            $this->token = $res['access_token'];
            $this->accountId ??= (int) ($res['Permissions'][0]['AccountId'] ?? 0);
        }
        return $this->token;
    }

    private function tokenRequest(string $basic, array $form): array
    {
        $ch = curl_init(self::AUTH_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($form),
            CURLOPT_HTTPHEADER     => ['Authorization: Basic ' . $basic, 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ]);
        return $this->finish($ch);
    }

    private function request(string $method, string $url, string $token, ?array $body = null): array
    {
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer ' . $token, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
        ]);
        return $this->finish($ch);
    }

    private function finish(\CurlHandle $ch): array
    {
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $status >= 400) {
            // Exception code = HTTP status, so callers can tell 401 (expired) from 403 (not allowed).
            throw new RuntimeException("Wild Apricot API error ({$status}): " . ($err ?: substr((string) $raw, 0, 300)), (int) $status);
        }
        $data = json_decode((string) $raw, true);
        // Some calls answer with a bare value (POST /events returns the new event's id).
        return is_array($data) ? $data : ($data === null ? [] : ['value' => $data]);
    }

    /** Forget cached GET responses, e.g. after an event is created, approved or deleted. */
    public function clearCache(): void
    {
        foreach (glob($this->cacheDir . '/wa_*.json') ?: [] as $f) {
            @unlink($f);
        }
    }
}
