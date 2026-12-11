<?php

namespace App\Support;

use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/** The cookie that ties a run to the phone that is racing it. */
class DeviceCookie
{
    public const NAME = 'device';

    /** Lifetime in minutes (one year). */
    private const MINUTES = 60 * 24 * 365;

    public static function make(string $token): SymfonyCookie
    {
        return Cookie::make(self::NAME, $token, self::MINUTES, httpOnly: true, sameSite: 'lax');
    }
}
