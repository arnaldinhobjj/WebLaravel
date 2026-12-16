<?php

namespace App\Support;

/**
 * Links that leave the browser (emails, printed QR labels) are built from
 * APP_URL, never the request's Host header, so a forged or internal host
 * name can't end up in them.
 */
class AppUrl
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }
}
