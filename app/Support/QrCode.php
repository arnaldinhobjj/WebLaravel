<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes as inline SVG, for authenticator apps and asset labels.
 */
class QrCode
{
    public static function svg(string $text, int $size = 180): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text);

        // Drop the XML declaration so it can sit inside a page.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
