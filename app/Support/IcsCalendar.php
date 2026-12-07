<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Builds an iCalendar (.ics) file, as calendar apps subscribe to:
 * escaped text, times in UTC and lines folded at 75 octets (RFC 5545).
 */
class IcsCalendar
{
    /** @var list<string> */
    private array $lines = [];

    public function __construct(private string $name) {}

    /**
     * An event with a start and end time.
     */
    public function timed(string $uid, string $summary, CarbonInterface $startsAt, CarbonInterface $endsAt, ?string $location = null, ?string $url = null): self
    {
        return $this->event($uid, $summary, [
            'DTSTART:'.$startsAt->copy()->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$endsAt->copy()->utc()->format('Ymd\THis\Z'),
        ], $location, $url);
    }

    /**
     * An event over whole days, both dates included.
     */
    public function allDay(string $uid, string $summary, CarbonInterface $from, CarbonInterface $to, ?string $url = null): self
    {
        return $this->event($uid, $summary, [
            'DTSTART;VALUE=DATE:'.$from->format('Ymd'),
            'DTEND;VALUE=DATE:'.$to->copy()->addDay()->format('Ymd'),
        ], null, $url);
    }

    public function render(): string
    {
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Fort Vale//Calendar feed//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($this->name), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H',
            ...$this->lines,
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /**
     * @param  list<string>  $dates
     */
    private function event(string $uid, string $summary, array $dates, ?string $location, ?string $url): self
    {
        $this->lines = [
            ...$this->lines,
            'BEGIN:VEVENT',
            'UID:'.self::escape($uid),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            ...$dates,
            'SUMMARY:'.self::escape($summary),
            ...($location !== null ? ['LOCATION:'.self::escape($location)] : []),
            ...($url !== null ? ['URL:'.$url] : []),
            'END:VEVENT',
        ];

        return $this;
    }

    public static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /**
     * Splits a line longer than 75 octets into continuation lines starting with a space, without breaking a character.
     */
    public static function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $cut = $limit;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $parts[] = substr($line, 0, $cut);
            $line = substr($line, $cut);
            $limit = 74;
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
