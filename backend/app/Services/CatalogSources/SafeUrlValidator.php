<?php

namespace App\Services\CatalogSources;

use InvalidArgumentException;

class SafeUrlValidator
{
    /**
     * Validate an external URL against SSRF vectors (disallowed schemes, loopback, private/reserved IPs).
     *
     * @throws InvalidArgumentException
     */
    public static function validate(string $url, bool $allowHttpInLocal = false): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            throw new InvalidArgumentException('URL não informada.');
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException("URL inválida: {$trimmed}");
        }

        $scheme = strtolower($parts['scheme']);
        $httpAllowed = $allowHttpInLocal || app()->environment('local', 'testing');

        if ($scheme !== 'https' && !($httpAllowed && $scheme === 'http')) {
            throw new InvalidArgumentException("Esquema de URL não permitido ({$scheme}). Use https://.");
        }

        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new InvalidArgumentException("Host local/interno bloqueado por segurança: {$host}");
        }

        // Direct IP check
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            self::assertPublicIp($host);

            return $trimmed;
        }

        // Resolve DNS records when available and block private/reserved ranges
        $resolvedIps = @gethostbynamel($host);
        if (is_array($resolvedIps)) {
            foreach ($resolvedIps as $ip) {
                self::assertPublicIp($ip);
            }
        }

        return $trimmed;
    }

    private static function assertPublicIp(string $ip): void
    {
        $isPublic = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );

        if ($isPublic === false) {
            throw new InvalidArgumentException("Endereço IP privado ou reservado bloqueado por segurança: {$ip}");
        }
    }
}
