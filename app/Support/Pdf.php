<?php

namespace App\Support;

/**
 * A plain A4 PDF of headings and lines of text, for reports sent by email.
 * It uses the PDF viewer's built-in Helvetica, so it needs no library, and
 * writes Western European text (anything else becomes "?").
 */
class Pdf
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    private const MARGIN = 50;

    /** Roughly how wide an average Helvetica character is, per point of size. */
    private const CHAR_WIDTH = 0.5;

    /** @var list<list<array{font: string, size: float, y: float, text: string, grey: bool}>> */
    private array $pages = [];

    private float $y = 0;

    public function __construct(private string $title)
    {
        $this->newPage();
    }

    public function title(string $text, ?string $subtitle = null): self
    {
        $this->write($text, 'F2', 18, gap: 8);
        if ($subtitle !== null) {
            $this->write($subtitle, 'F1', 10, grey: true, gap: 10);
        }

        return $this;
    }

    public function heading(string $text): self
    {
        $this->y -= 10;
        if ($this->y < self::MARGIN + 60) {
            $this->newPage();
        }

        return $this->write($text, 'F2', 12, gap: 4);
    }

    public function line(string $text, bool $grey = false): self
    {
        return $this->write($text, 'F1', 10, grey: $grey, gap: 2);
    }

    /**
     * The finished file.
     */
    public function render(): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Title ('.$this->escape($this->title).') /Producer (Fort Vale) >>',
        ];
        $kids = [];
        $number = 6;
        foreach ($this->pages as $index => $lines) {
            $stream = $this->pageStream($lines, $index + 1);
            $objects[$number] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::PAGE_WIDTH.' '.self::PAGE_HEIGHT.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($number + 1).' 0 R >>';
            $objects[$number + 1] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
            $kids[] = "{$number} 0 R";
            $number += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function write(string $text, string $font, float $size, bool $grey = false, float $gap = 0): self
    {
        $perLine = max(10, (int) floor((self::PAGE_WIDTH - 2 * self::MARGIN) / ($size * self::CHAR_WIDTH * ($font === 'F2' ? 1.08 : 1))));
        foreach (explode("\n", wordwrap($this->encode($text), $perLine, "\n", true)) as $part) {
            if ($this->y - $size < self::MARGIN) {
                $this->newPage();
            }
            $this->y -= $size * 1.25;
            $this->pages[array_key_last($this->pages)][] = ['font' => $font, 'size' => $size, 'y' => $this->y, 'text' => $part, 'grey' => $grey];
        }
        $this->y -= $gap;

        return $this;
    }

    private function newPage(): void
    {
        $this->pages[] = [];
        $this->y = self::PAGE_HEIGHT - self::MARGIN;
    }

    /**
     * @param  list<array{font: string, size: float, y: float, text: string, grey: bool}>  $lines
     */
    private function pageStream(array $lines, int $page): string
    {
        $stream = '';
        foreach ($lines as $line) {
            $stream .= ($line['grey'] ? '0.4 g' : '0 g')." BT /{$line['font']} {$line['size']} Tf ".self::MARGIN." {$line['y']} Td ({$this->escapeEncoded($line['text'])}) Tj ET\n";
        }
        $footer = $this->encode("{$this->title} · page {$page} of ".count($this->pages));

        return $stream.'0.4 g BT /F1 8 Tf '.self::MARGIN.' 30 Td ('.$this->escapeEncoded($footer).") Tj ET\n";
    }

    private function encode(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', str_replace("\n", ' ', $text)) ?? '';

        return mb_convert_encoding(trim($text), 'Windows-1252', 'UTF-8');
    }

    private function escape(string $text): string
    {
        return $this->escapeEncoded($this->encode($text));
    }

    private function escapeEncoded(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '']);
    }
}
