<?php

namespace App\Service;

/**
 * Turns a User-Agent into a short device/browser label for admin lists.
 */
class DeviceInfo
{
    public static function label(?string $userAgent): string
    {
        $ua = trim((string) $userAgent);
        if ('' === $ua) {
            return 'Unknown device';
        }

        $browser = 'Browser';
        if (preg_match('/Edg\//', $ua)) {
            $browser = 'Edge';
        } elseif (preg_match('/Chrome\//', $ua) && !preg_match('/Edg\//', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/Firefox\//', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/Safari\//', $ua) && !preg_match('/Chrome\//', $ua)) {
            $browser = 'Safari';
        }

        $os = 'Unknown OS';
        if (preg_match('/Windows NT/', $ua)) {
            $os = 'Windows';
        } elseif (preg_match('/Mac OS X|Macintosh/', $ua)) {
            $os = 'macOS';
        } elseif (preg_match('/Android/', $ua)) {
            $os = 'Android';
        } elseif (preg_match('/iPhone|iPad/', $ua)) {
            $os = 'iOS';
        } elseif (preg_match('/Linux/', $ua)) {
            $os = 'Linux';
        }

        $form = preg_match('/Mobile|Android|iPhone|iPad/', $ua) ? 'Mobile' : 'Desktop';

        return sprintf('%s · %s · %s', $browser, $os, $form);
    }
}
