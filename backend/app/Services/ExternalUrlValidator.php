<?php

namespace App\Services;

class ExternalUrlValidator
{
    /**
     * @param  callable(string): array<int, string>|null  $resolver
     * @return array{valid: bool, error: ?string}
     */
    public static function validate(string $url, ?bool $allowLocal = null, ?callable $resolver = null): array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return ['valid' => false, 'error' => 'A URL base não pode estar vazia.'];
        }

        $parts = parse_url($trimmed);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return ['valid' => false, 'error' => 'Informe uma URL base válida (ex: https://api.openai.com/v1).'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['valid' => false, 'error' => 'Credenciais embutidas na URL não são permitidas.'];
        }

        $allowLocal ??= (bool) config('services.ai.allow_local_endpoints', false);
        $scheme = strtolower($parts['scheme']);
        $allowedSchemes = $allowLocal ? ['https', 'http'] : ['https'];

        if (! in_array($scheme, $allowedSchemes, true)) {
            return ['valid' => false, 'error' => 'A URL base deve usar HTTPS.'];
        }

        if ($allowLocal) {
            return ['valid' => true, 'error' => null];
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $hostWithoutBrackets = trim($host, '[]');

        if (
            $hostWithoutBrackets === 'localhost'
            || str_ends_with($hostWithoutBrackets, '.localhost')
            || str_ends_with($hostWithoutBrackets, '.local')
            || str_ends_with($hostWithoutBrackets, '.internal')
            || str_ends_with($hostWithoutBrackets, '.localdomain')
        ) {
            return ['valid' => false, 'error' => 'Endereços locais ou internos não são permitidos como URL base.'];
        }

        if (filter_var($hostWithoutBrackets, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublicIp($hostWithoutBrackets)) {
                return ['valid' => false, 'error' => 'Endereços IP privados ou reservados não são permitidos como URL base.'];
            }

            return ['valid' => true, 'error' => null];
        }

        $ips = $resolver !== null
            ? (array) $resolver($hostWithoutBrackets)
            : self::resolveHostIps($hostWithoutBrackets);

        foreach ($ips as $ip) {
            if (! self::isPublicIp((string) $ip)) {
                return ['valid' => false, 'error' => 'O host informado resolve para um endereço IP privado ou reservado.'];
            }
        }

        return ['valid' => true, 'error' => null];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }

            // 100.64.0.0/10 (CGNAT) and 169.254.0.0/16 (link-local / cloud metadata)
            if (
                ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'))
                || ($long >= ip2long('169.254.0.0') && $long <= ip2long('169.254.255.255'))
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    protected static function resolveHostIps(string $host): array
    {
        $ips = [];

        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            $ips = array_merge($ips, $ipv4);
        }

        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $record) {
                    if (! empty($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
