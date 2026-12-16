<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * The site rules (or NDA) visitors agree to when they sign in on the
 * reception tablet. Each change is a new version, so the log shows which
 * wording a visitor agreed to. No text means visitors aren't asked.
 */
class VisitorAgreement
{
    private const KEY = 'visitors.agreement';

    public const MAX_TEXT = 5000;

    /**
     * @return array{title: string, text: string, version: int}|null
     */
    public static function current(): ?array
    {
        $saved = AppSetting::get(self::KEY);
        if (! is_array($saved) || blank($saved['text'] ?? null)) {
            return null;
        }

        return ['title' => (string) ($saved['title'] ?? 'Site rules'), 'text' => (string) $saved['text'], 'version' => (int) ($saved['version'] ?? 1)];
    }

    /**
     * @return array{title: string, text: string, version: int}
     */
    public static function saved(): array
    {
        $saved = AppSetting::get(self::KEY);

        return ['title' => (string) ($saved['title'] ?? ''), 'text' => (string) ($saved['text'] ?? ''), 'version' => (int) ($saved['version'] ?? 0)];
    }

    /**
     * Saves the wording; a change to it is a new version.
     */
    public static function save(string $title, string $text): void
    {
        $saved = self::saved();
        $text = trim(str_replace("\r\n", "\n", $text));
        $changed = $text !== $saved['text'] || $title !== $saved['title'];

        AppSetting::put(self::KEY, ['title' => $title, 'text' => $text, 'version' => $saved['version'] + ($changed && $text !== '' ? 1 : 0)]);
    }
}
