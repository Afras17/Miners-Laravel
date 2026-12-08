<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A pool address: stratum+tcp:// or stratum+ssl://, a real host and a port,
 * nothing else (no credentials, path, query, fragment or whitespace).
 */
class StratumUrl implements ValidationRule
{
    private const SCHEMES = ['stratum+tcp://', 'stratum+ssl://'];

    /**
     * The whole raw string: scheme, one host (hostname, IPv4 with octets 0 to
     * 255, or [IPv6]) and a port 1 to 65535. parse_url() alone is too lenient.
     */
    private const PATTERN = '/^stratum\+(tcp|ssl):\/\/'
        .'(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?'  // hostname, last label not numeric
        .'|(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)'  // IPv4
        .'|\[[0-9a-f:.]+\])'  // IPv6, checked properly in validHost()
        .':(?:6553[0-5]|655[0-2]\d|65[0-4]\d\d|6[0-4]\d{3}|[1-5]\d{4}|[1-9]\d{0,3})\z/i';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($value)) {
            $fail('The pool URL must look like stratum+tcp://host:port or stratum+ssl://host:port.');
        }
    }

    private function passes(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) > 255 || preg_match('/[\s\x00-\x1F\x7F]/', $value)) {
            return false;
        }

        if (! str_starts_with($value, self::SCHEMES[0]) && ! str_starts_with($value, self::SCHEMES[1])) {
            return false;
        }

        if (preg_match(self::PATTERN, $value) !== 1) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['host'], $parts['port'])) {
            return false;
        }

        foreach (['user', 'pass', 'path', 'query', 'fragment'] as $forbidden) {
            if (isset($parts[$forbidden])) {
                return false;
            }
        }

        // parse_url() already returns false for a port above 65535, but it
        // returns port 0 as 0, so only the lower bound needs checking here.
        if ($parts['port'] < 1) {
            return false;
        }

        return $this->validHost($parts['host']);
    }

    private function validHost(string $host): bool
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}
