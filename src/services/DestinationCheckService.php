<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Support\Facades\Sites;
use Throwable;

/**
 * Service to validate redirect destination URLs with strict SSRF protection.
 * Protects internal/private infrastructure while supporting legitimate local development websites.
 */
class DestinationCheckService
{
    /**
     * Dangerous cloud metadata and link-local hostnames/IPs that are ALWAYS blocked.
     */
    private const array BLOCKED_METADATA_HOSTS = [
        '169.254.169.254',
        'metadata.google.internal',
        'metadata.internal',
        'instance-data',
        'fd00:ec2::254',
    ];

    /**
     * Validate destination health and safety.
     *
     * @return array{healthy: bool, statusCode: int|null, message: string, ssrfSafe: bool}
     */
    public function checkDestination(string $destination): array
    {
        $destination = trim($destination);

        // Relative URLs are internal site paths, checked locally
        if (str_starts_with($destination, '/')) {
            $site = Sites::getCurrentSite();
            $baseUrl = $site && $site->getBaseUrl() ? rtrim((string)$site->getBaseUrl(), '/') : 'http://localhost';
            $testUrl = $baseUrl . $destination;
            return $this->testHttpUrl($testUrl, true);
        }

        // Absolute URL: perform protocol check
        if (!preg_match('#^https?://#i', $destination)) {
            return [
                'healthy' => false,
                'statusCode' => null,
                'message' => 'Invalid destination protocol (only HTTP and HTTPS supported).',
                'ssrfSafe' => false,
            ];
        }

        $host = parse_url($destination, PHP_URL_HOST);
        if (!$host) {
            return [
                'healthy' => false,
                'statusCode' => null,
                'message' => 'Unable to determine host from destination URL.',
                'ssrfSafe' => false,
            ];
        }

        $isAllowedLocal = false;
        if (!$this->isSafeDestination($destination, $isAllowedLocal)) {
            return [
                'healthy' => false,
                'statusCode' => 403,
                'message' => 'Destination blocked by SSRF security check (private or loopback IP range).',
                'ssrfSafe' => false,
            ];
        }

        return $this->testHttpUrl($destination, $isAllowedLocal);
    }

    /**
     * Check if destination host is safe against SSRF.
     *
     * @param-out bool $isAllowedLocal True if host passed because it is an authorized local development or site host.
     */
    public function isSafeDestination(string $url, ?bool &$isAllowedLocal = null): bool
    {
        $isAllowedLocal = false;

        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }

        $lowerHost = strtolower($host);

        // 1. Unconditionally block known cloud metadata endpoints
        if (in_array($lowerHost, self::BLOCKED_METADATA_HOSTS, true)) {
            return false;
        }

        // 2. Allow configured Craft site base URLs (the CMS's own sites)
        if ($this->isOwnSiteHost($lowerHost)) {
            $isAllowedLocal = true;
            return true;
        }

        // 3. Allow explicitly configured allowlist hosts in plugin settings
        if ($this->isAllowlistedHost($lowerHost)) {
            $isAllowedLocal = true;
            return true;
        }

        // 4. In development environments / devMode, allow recognized local development domains
        if ($this->isLocalDevEnvironment() && $this->isLocalDevDomain($lowerHost)) {
            $isAllowedLocal = true;
            return true;
        }

        // 5. Block literal localhost and loopbacks for non-site hosts
        if (in_array($lowerHost, ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }

        // 6. Resolve DNS and test IP against private/reserved ranges
        $ips = @dns_get_record($lowerHost, DNS_A + DNS_AAAA);
        if (empty($ips)) {
            $ip = @gethostbyname($lowerHost);
            if ($ip && $ip !== $lowerHost) {
                return $this->isSafeIp($ip);
            }
            return false;
        }

        foreach ($ips as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip && !$this->isSafeIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if host matches any configured Craft site's host or current request host.
     */
    public function isOwnSiteHost(string $host): bool
    {
        try {
            if (!app()->runningInConsole()) {
                $currentHost = strtolower((string)request()->getHost());
                if ($currentHost !== '' && !in_array($currentHost, ['localhost', '127.0.0.1', '::1'], true) && $currentHost === $host) {
                    return true;
                }
            }
        } catch (Throwable) {
            // CLI fallback
        }

        try {
            $sites = Sites::getAllSites();
            foreach ($sites as $site) {
                $siteUrl = (string)$site->getBaseUrl();
                $siteHost = strtolower((string)parse_url($siteUrl, PHP_URL_HOST));
                if ($siteHost !== '' && $siteHost === $host) {
                    return true;
                }
            }
        } catch (Throwable) {
            // fallback
        }

        return false;
    }

    /**
     * Check if host matches custom allowlisted hosts configured in settings.
     */
    public function isAllowlistedHost(string $host): bool
    {
        $settings = Plugin::getInstance()->getSettings();
        $allowed = $settings->allowedSsrfHosts ?? [];

        foreach ($allowed as $pattern) {
            $pattern = strtolower(trim((string)$pattern));
            if ($pattern === '') {
                continue;
            }
            if ($pattern === $host || fnmatch($pattern, $host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if host matches typical local development domain patterns.
     */
    public function isLocalDevDomain(string $host): bool
    {
        $devSuffixes = [
            '.local',
            '.test',
            '.example',
            '.invalid',
            '.localhost',
            '.ddev.site',
            '.orb.local',
        ];

        foreach ($devSuffixes as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if Craft is currently in devMode or running in a local environment.
     */
    public function isLocalDevEnvironment(): bool
    {
        try {
            if (app()->environment('local', 'dev', 'development')) {
                return true;
            }
            if (config('app.debug', false)) {
                return true;
            }
        } catch (Throwable) {
            // fallback
        }

        return false;
    }

    /**
     * Verify an IP address is not private, loopback, or reserved.
     */
    public function isSafeIp(string $ip): bool
    {
        // First check for link-local / metadata addresses explicitly
        if (str_starts_with($ip, '169.254.') || str_starts_with($ip, '127.')) {
            return false;
        }

        return (bool)filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * Test HTTP response.
     */
    protected function testHttpUrl(string $url, bool $isLocalOrAllowed): array
    {
        try {
            if (extension_loaded('curl')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_NOBODY => true, // HEAD request
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 5,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_USERAGENT => 'CraftCMS-SeoManager-DestinationChecker/1.0',
                    // On local dev, allow self-signed certificates for testing local sites safely
                    CURLOPT_SSL_VERIFYPEER => !$isLocalOrAllowed,
                    CURLOPT_SSL_VERIFYHOST => $isLocalOrAllowed ? 0 : 2,
                ]);

                curl_exec($ch);
                $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = curl_error($ch);
                curl_close($ch);

                if ($statusCode === 0) {
                    return [
                        'healthy' => false,
                        'statusCode' => null,
                        'message' => 'Unable to connect to destination server: ' . ($error ?: 'Connection timed out.'),
                        'ssrfSafe' => true,
                    ];
                }

                $isHealthy = ($statusCode >= 200 && $statusCode < 400);
                return [
                    'healthy' => $isHealthy,
                    'statusCode' => $statusCode,
                    'message' => $isHealthy ? "Destination responded with HTTP {$statusCode}." : "Destination returned HTTP {$statusCode}.",
                    'ssrfSafe' => true,
                ];
            }

            // Stream context fallback
            $context = stream_context_create([
                'http' => [
                    'method' => 'HEAD',
                    'timeout' => 5,
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'user_agent' => 'CraftCMS-SeoManager-DestinationChecker/1.0',
                ],
                'ssl' => [
                    'verify_peer' => !$isLocalOrAllowed,
                    'verify_peer_name' => !$isLocalOrAllowed,
                ],
            ]);

            $headers = @get_headers($url, false, $context);
            if (!$headers || empty($headers[0])) {
                return [
                    'healthy' => false,
                    'statusCode' => null,
                    'message' => 'Unable to connect to destination server.',
                    'ssrfSafe' => true,
                ];
            }

            preg_match('#HTTP/\S+\s+(\d{3})#i', $headers[0], $m);
            $statusCode = isset($m[1]) ? (int)$m[1] : 200;
            $isHealthy = ($statusCode >= 200 && $statusCode < 400);

            return [
                'healthy' => $isHealthy,
                'statusCode' => $statusCode,
                'message' => $isHealthy ? "Destination responded with HTTP {$statusCode}." : "Destination returned HTTP {$statusCode}.",
                'ssrfSafe' => true,
            ];
        } catch (Throwable $e) {
            return [
                'healthy' => false,
                'statusCode' => null,
                'message' => 'Request failed: ' . $e->getMessage(),
                'ssrfSafe' => true,
            ];
        }
    }

    /**
     * Scan an array of Redirect models and return health status for each destination.
     *
     * @param array $redirects
     * @return array<int, array{id: int|null, source: string, destination: string, healthy: bool, statusCode: int|null, message: string, ssrfSafe: bool}>
     */
    public function scanRedirects(array $redirects): array
    {
        $results = [];
        foreach ($redirects as $redirect) {
            $dest = is_object($redirect) ? (string)$redirect->destination : (string)($redirect['destination'] ?? '');
            $source = is_object($redirect) ? (string)$redirect->source : (string)($redirect['source'] ?? '');
            $id = is_object($redirect) ? $redirect->id : ($redirect['id'] ?? null);

            $check = $this->checkDestination($dest);
            $results[] = [
                'id' => $id,
                'source' => $source,
                'destination' => $dest,
                'healthy' => $check['healthy'],
                'statusCode' => $check['statusCode'],
                'message' => $check['message'],
                'ssrfSafe' => $check['ssrfSafe'],
            ];
        }
        return $results;
    }
}
