<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/** A one-page A4 invoice in the brand colours, drawn without a PDF library. */
class InvoicePdf
{
    private const NAVY = '0.059 0.090 0.165';
    private const CORAL = '1 0.420 0.357';
    private const TINT = '1 0.914 0.902';
    private const SURFACE = '0.945 0.961 0.976';
    private const MUTED = '0.392 0.455 0.545';
    private const WHITE = '1 1 1';

    /** Helvetica and Helvetica-Bold advance widths for characters 32 to 126. */
    private const WIDTHS = [
        'F1' => '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584',
        'F2' => '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584',
    ];

    private string $out = '';

    /**
     * @param array{brand:string,logo:?string,email:?string,number:string,date:string,status:string,customer:string,customer_email:string,description:string,period:?string,amount:string,refunded:?string} $d
     */
    public static function make(array $d): string
    {
        return (new self)->build($d);
    }

    private function build(array $d): string
    {
        $logo = $this->logo($d['logo']);
        $refunded = $d['refunded'] !== null;

        $this->rect(0, 832, 595, 10, self::CORAL);

        // Header: logo, or the brand name when there is none.
        if ($logo) {
            $scale = min(170 / $logo['w'], 48 / $logo['h']);
            $w = $logo['w'] * $scale;
            $h = $logo['h'] * $scale;
            $this->out .= sprintf("q %.2F 0 0 %.2F 48 %.2F cm /Logo Do Q\n", $w, $h, 798 - $h);
        } else {
            $this->text(48, 770, $d['brand'], 24, 'F2', self::NAVY, 260);
        }
        $this->right(547, 772, 'INVOICE', 28, 'F2', self::NAVY);
        $this->right(547, 754, $d['number'], 10, 'F1', self::MUTED);
        $this->rect(48, 726, 499, 1, self::SURFACE);

        // Who it is for, and the invoice details.
        $this->text(48, 700, 'BILLED TO', 8, 'F2', self::CORAL);
        $this->text(48, 682, $d['customer'], 13, 'F2', self::NAVY, 260);
        $this->text(48, 666, $d['customer_email'], 10, 'F1', self::MUTED, 260);

        $this->text(360, 700, 'DATE PAID', 8, 'F2', self::MUTED);
        $this->right(547, 700, $d['date'], 10, 'F1', self::NAVY);
        $this->text(360, 680, 'STATUS', 8, 'F2', self::MUTED);
        $label = $refunded ? 'REFUNDED' : strtoupper($d['status']);
        $pill = $this->width($label, 9, 'F2') + 20;
        $this->rect(547 - $pill, 674, $pill, 18, $refunded ? self::SURFACE : self::TINT);
        $this->right(537, 680, $label, 9, 'F2', $refunded ? self::MUTED : self::CORAL);

        // Line items.
        $this->rect(48, 604, 499, 28, self::NAVY);
        $this->text(62, 614, 'DESCRIPTION', 8, 'F2', self::WHITE);
        $this->right(533, 614, 'AMOUNT', 8, 'F2', self::WHITE);
        $this->text(62, 580, $d['description'], 12, 'F2', self::NAVY, 340);
        if ($d['period']) {
            $this->text(62, 563, $d['period'], 9, 'F1', self::MUTED, 340);
        }
        $this->right(533, 580, $d['amount'], 12, 'F1', self::NAVY);
        $this->rect(48, 546, 499, 1, self::SURFACE);

        // Totals.
        $this->text(340, 520, 'Subtotal', 10, 'F1', self::MUTED);
        $this->right(533, 520, $d['amount'], 10, 'F1', self::NAVY);
        $this->rect(326, 472, 221, 34, self::CORAL);
        $this->text(340, 484, $refunded ? 'Total' : 'Total paid', 11, 'F2', self::WHITE);
        $this->right(533, 484, $d['amount'], 14, 'F2', self::WHITE);
        if ($refunded) {
            $this->right(533, 452, 'Refunded on '.$d['refunded'], 10, 'F1', self::MUTED);
        }

        // Footer.
        $this->rect(48, 96, 499, 1, self::SURFACE);
        $this->text(48, 74, 'Thank you for your business.', 11, 'F2', self::NAVY);
        if ($d['email']) {
            $this->text(48, 58, 'Questions about this invoice? Write to '.$d['email'], 9, 'F1', self::MUTED, 499);
        }
        $this->right(547, 74, $d['brand'], 10, 'F2', self::CORAL);
        $this->rect(0, 0, 595, 10, self::NAVY);

        return $this->document($logo);
    }

    private function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $this->out .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $color, $x, $y, $w, $h);
    }

    private function text(float $x, float $y, string $text, float $size, string $font, string $color, ?float $max = null): void
    {
        $plain = $this->encode($text);
        if ($max && $this->measure($plain, $size, $font) > $max) {
            while ($plain !== '' && $this->measure($plain.'...', $size, $font) > $max) {
                $plain = substr($plain, 0, -1);
            }
            $plain .= '...';
        }
        $escaped = strtr($plain, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
        $this->out .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $font, $size, $color, $x, $y, $escaped);
    }

    private function right(float $x, float $y, string $text, float $size, string $font, string $color): void
    {
        $this->text($x - $this->width($text, $size, $font), $y, $text, $size, $font, $color);
    }

    private function width(string $text, float $size, string $font): float
    {
        return $this->measure($this->encode($text), $size, $font);
    }

    private function measure(string $plain, float $size, string $font): float
    {
        static $tables = [];
        $table = $tables[$font] ??= array_map('intval', explode(' ', self::WIDTHS[$font]));
        $total = 0;
        foreach (str_split($plain) as $char) {
            $total += $table[ord($char) - 32] ?? 556;
        }

        return $total * $size / 1000;
    }

    private function encode(string $text): string
    {
        return iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: '';
    }

    /** The logo as a JPEG on white, or null so the brand name is used instead. Needs GD; SVG is not supported. */
    private function logo(?string $url): ?array
    {
        if (! $url || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        return rescue(function () use ($url) {
            $response = Http::timeout(5)->get($url);
            $source = $response->successful() ? @imagecreatefromstring($response->body()) : false;
            if (! $source) {
                return null;
            }
            $w = imagesx($source);
            $h = imagesy($source);
            $flat = imagecreatetruecolor($w, $h);
            imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
            imagecopy($flat, $source, 0, 0, 0, 0, $w, $h);
            ob_start();
            imagejpeg($flat, null, 92);

            return ['data' => ob_get_clean(), 'w' => $w, 'h' => $h];
        }, null, false);
    }

    private function document(?array $logo): string
    {
        $resources = '/Font << /F1 4 0 R /F2 5 0 R >>'.($logo ? ' /XObject << /Logo 7 0 R >>' : '');
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << '.$resources.' >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($this->out)." >>\nstream\n".$this->out."\nendstream",
        ];
        if ($logo) {
            $objects[] = '<< /Type /XObject /Subtype /Image /Width '.$logo['w'].' /Height '.$logo['h']
                .' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($logo['data'])." >>\nstream\n".$logo['data']."\nendstream";
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n".implode('', array_map(fn ($o) => sprintf("%010d 00000 n \n", $o), $offsets));

        return $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    }
}
