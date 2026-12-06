<?php

declare(strict_types=1);

namespace App\Services;

final class Network
{
    /** One IPv6 /64 is one network, so it shares a single rate-limit bucket; IPv4-mapped addresses stay per IPv4 address. */
    public static function of(string $ip): string
    {
        $binary = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($ip);

        if ($binary === false) {
            return $ip;
        }

        if (mb_substr($binary, 0, 12, '8bit') === str_repeat("\0", 10)."\xff\xff") {
            return (string) inet_ntop(mb_substr($binary, 12, 4, '8bit'));
        }

        return (string) inet_ntop(mb_substr($binary, 0, 8, '8bit').str_repeat("\0", 8));
    }
}
