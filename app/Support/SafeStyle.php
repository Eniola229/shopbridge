<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Keeps the styling the editor's buttons make and drops everything else (position, url(), and so on). */
class SafeStyle implements AttributeSanitizerInterface
{
    private const ALLOWED = ['color', 'background-color', 'background', 'text-align', 'font-size', 'font-family', 'font-weight', 'font-style',
        'text-decoration', 'line-height', 'width', 'height', 'max-width', 'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom',
        'padding', 'border', 'border-top', 'border-radius', 'border-collapse', 'display', 'float', 'vertical-align', 'list-style-type'];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $keep = [];
        foreach (explode(';', $value) as $rule) {
            [$name, $v] = array_pad(array_map('trim', explode(':', $rule, 2)), 2, '');
            $name = strtolower($name);
            if ($v !== '' && in_array($name, self::ALLOWED, true) && ! preg_match('/url\s*\(|expression|javascript|[\\\\<>@]/i', $v)) {
                $keep[] = $name.':'.$v;
            }
        }

        return $keep ? implode(';', $keep) : null;
    }
}
