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

    /**
     * A path inside Fort Vale, such as "/contracts/3", as a full link.
     */
    public static function path(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }
}
