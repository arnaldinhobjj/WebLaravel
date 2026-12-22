<?php

namespace App\Support;

/**
 * Cleans a photo sent with an anonymous report so it can't give the reporter
 * away. JPEG and PNG files are rebuilt from their image data alone: camera
 * details, GPS position, dates, comments, thumbnails, colour profiles and
 * anything stuck on after the end of the image are all left behind. The only
 * thing kept from a JPEG's EXIF block is which way up the photo goes.
 *
 * Works on the bytes alone, so it needs no image extension, and refuses
 * anything it can't read as a whole JPEG or PNG.
 */
class AnonymousPhoto
{
    /** Images larger than this on either side are refused. */
    public const MAX_SIDE = 12000;

    /** @var array<string, string> mime => extension */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** PNG chunks that only describe how to draw the pixels. Everything else goes. */
    private const PNG_KEPT = ['IHDR', 'PLTE', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'IDAT', 'IEND'];

    /**
     * The cleaned photo, or null when it isn't a JPEG or PNG that can be read.
     *
     * @return array{bytes: string, mime: string, extension: string}|null
     */
    public static function clean(string $bytes): ?array
    {
        $cleaned = match (true) {
            str_starts_with($bytes, "\xFF\xD8") => ['mime' => 'image/jpeg', 'bytes' => self::cleanJpeg($bytes)],
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => ['mime' => 'image/png', 'bytes' => self::cleanPng($bytes)],
            default => null,
        };
        if ($cleaned === null || $cleaned['bytes'] === null) {
            return null;
        }

        $size = @getimagesizefromstring($cleaned['bytes']);
        if ($size === false || ($size['mime'] ?? null) !== $cleaned['mime'] || $size[0] < 1 || $size[1] < 1 || $size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE) {
            return null;
        }

        return ['bytes' => $cleaned['bytes'], 'mime' => $cleaned['mime'], 'extension' => self::TYPES[$cleaned['mime']]];
    }

    /**
     * Keeps the markers needed to decode the image (tables, frame and scan
     * headers and the scan data) and drops every APPn block except Adobe's
     * colour-transform one, every comment and anything after the end.
     */
    private static function cleanJpeg(string $bytes): ?string
    {
        $length = strlen($bytes);
        $out = "\xFF\xD8";
        $orientation = null;
        $position = 2;
        $sawFrame = false;

        while ($position < $length) {
            if ($bytes[$position] !== "\xFF") {
                return null;
            }
            // Fill bytes before a marker are allowed.
            while ($position < $length && $bytes[$position] === "\xFF") {
                $position++;
            }
            if ($position >= $length) {
                return null;
            }
            $marker = ord($bytes[$position]);
            $position++;

            if ($marker === 0xD9) {
                return $sawFrame ? self::withOrientation($out, $orientation)."\xFF\xD9" : null;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                return null;
            }
            if ($position + 2 > $length) {
                return null;
            }
            $segmentLength = unpack('n', substr($bytes, $position, 2))[1];
            if ($segmentLength < 2 || $position + $segmentLength > $length) {
                return null;
            }
            $segment = substr($bytes, $position, $segmentLength);
            $position += $segmentLength;

            if ($marker === 0xE1 && str_starts_with(substr($segment, 2), "Exif\0\0")) {
                $orientation ??= self::exifOrientation(substr($segment, 8));
            }
            if (($marker >= 0xE0 && $marker <= 0xEF && $marker !== 0xEE) || $marker === 0xFE) {
                continue;
            }
            if (in_array($marker, [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF], true)) {
                $sawFrame = true;
            }
            $out .= "\xFF".chr($marker).$segment;

            if ($marker === 0xDA) {
                // Scan data runs until the next marker that isn't a stuffed 0xFF00 or a restart.
                $start = $position;
                while (true) {
                    $position = strpos($bytes, "\xFF", $position);
                    if ($position === false || $position + 1 >= $length) {
                        return null;
                    }
                    $next = ord($bytes[$position + 1]);
                    if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7) || $next === 0xFF) {
                        $position += $next === 0xFF ? 1 : 2;

                        continue;
                    }
                    break;
                }
                $out .= substr($bytes, $start, $position - $start);
            }
        }

        return null;
    }

    /**
     * The orientation tag (1 to 8) from the first IFD of an EXIF block.
     */
    private static function exifOrientation(string $tiff): ?int
    {
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return null;
        }
        $short = fn (int $at): ?int => strlen($tiff) >= $at + 2 ? unpack($order === 'II' ? 'v' : 'n', substr($tiff, $at, 2))[1] : null;
        $long = fn (int $at): ?int => strlen($tiff) >= $at + 4 ? unpack($order === 'II' ? 'V' : 'N', substr($tiff, $at, 4))[1] : null;

        $ifd = $long(4);
        $count = $ifd === null ? null : $short($ifd);
        if ($count === null) {
            return null;
        }
        for ($entry = 0; $entry < min($count, 200); $entry++) {
            $at = $ifd + 2 + $entry * 12;
            if ($short($at) === 0x0112) {
                $value = $short($at + 8);

                return $value !== null && $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /**
     * Puts a tiny EXIF block holding only the orientation straight after the
     * start-of-image marker, so a sideways phone photo still shows upright.
     */
    private static function withOrientation(string $jpeg, ?int $orientation): string
    {
        if ($orientation === null || $orientation === 1) {
            return $jpeg;
        }
        $tiff = "MM\x00\x2A".pack('N', 8).pack('n', 1).pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0).pack('N', 0);
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    /**
     * Keeps only the chunks that draw the image and stops at IEND.
     */
    private static function cleanPng(string $bytes): ?string
    {
        $length = strlen($bytes);
        $out = substr($bytes, 0, 8);
        $position = 8;
        $first = true;

        while ($position + 12 <= $length) {
            $chunkLength = unpack('N', substr($bytes, $position, 4))[1];
            $type = substr($bytes, $position + 4, 4);
            if ($position + 12 + $chunkLength > $length || ($first && $type !== 'IHDR')) {
                return null;
            }
            $first = false;
            if (in_array($type, self::PNG_KEPT, true)) {
                $out .= substr($bytes, $position, 12 + $chunkLength);
            }
            $position += 12 + $chunkLength;
            if ($type === 'IEND') {
                return $out;
            }
        }

        return null;
    }
}
