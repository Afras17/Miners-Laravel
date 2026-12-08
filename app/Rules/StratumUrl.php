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
