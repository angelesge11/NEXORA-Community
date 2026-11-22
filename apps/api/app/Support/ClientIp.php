<?php

namespace App\Support;

/**
 * Picks the real client IP from X-Forwarded-For without trusting what the client wrote.
 *
 * Attackers can prepend any entries on the LEFT of the header, but proxies we trust append on the RIGHT.
 * So we count from the right: skip `$trustedHops` entries added by our own infrastructure, take the next one.
 * Anything missing, malformed or ambiguous falls back to the TCP peer address (REMOTE_ADDR).
 * Framework-free on purpose so it can be unit tested anywhere.
 */
final class ClientIp
{
    public static function resolve(?string $remoteAddr, ?string $forwardedFor, int $trustedHops): ?string
    {
        if ($trustedHops < 1 || $forwardedFor === null || trim($forwardedFor) === '') {
            return $remoteAddr;
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $forwardedFor)), fn ($p) => $p !== ''));
        $index = count($parts) - 1 - $trustedHops;

        if ($index < 0) {
            return $remoteAddr; // fewer entries than trusted hops: the chain isn't what we expect
        }

        $candidate = $parts[$index];

        return filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : $remoteAddr;
    }
}
