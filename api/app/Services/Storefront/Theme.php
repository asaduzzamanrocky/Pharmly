<?php

namespace App\Services\Storefront;

/**
 * Look settings of the storefront (Admin only). The brand colour is used behind white text (header, footer, buttons) and as text on white
 * (outline buttons), the accent colour carries text in the brand colour. Both pairs must reach WCAG AA (4.5 : 1), otherwise the colour is refused.
 */
class Theme
{
    public const DEFAULTS = ['brand_color' => '#c8323c', 'accent_color' => '#fff1f0', 'button_style' => 'square', 'font_scale' => 1.0, 'animation' => 'pharmacy-bag-with-medicines'];

    public const STYLES = ['square', 'rounded'];

    public const MIN_SCALE = 0.9;

    public const MAX_SCALE = 1.15;

    public const AA = 4.5;

    /**
     * @param  array<string,mixed>  $in
     * @param  array<string,string>  $errors
     * @return array{brand_color:string,accent_color:string,button_style:string,font_scale:float,animation:string}
     */
    public function clean(array $in, array &$errors): array
    {
        $out = self::DEFAULTS;
        foreach (['brand_color', 'accent_color'] as $k) {
            if (array_key_exists($k, $in)) {
                $hex = $this->hex($in[$k]);
                if ($hex === null) {
                    $errors["theme.$k"] = 'Use a colour like #c8323c.';
                } else {
                    $out[$k] = $hex;
                }
            }
        }
        if (isset($in['button_style'])) {
            if (in_array($in['button_style'], self::STYLES, true)) {
                $out['button_style'] = $in['button_style'];
            } else {
                $errors['theme.button_style'] = 'Choose square or rounded.';
            }
        }
        if (isset($in['animation'])) {
            // the Lottie animation shown on the empty cart and the order confirmation: one from the brand library, or none
            if ($in['animation'] === 'none' || in_array($in['animation'], app(BrandImages::class)->animations(), true)) {
                $out['animation'] = $in['animation'];
            } else {
                $errors['theme.animation'] = 'Choose an animation from the list, or none.';
            }
        }
        if (isset($in['font_scale'])) {
            $scale = is_numeric($in['font_scale']) ? round((float) $in['font_scale'], 2) : null;
            if ($scale === null || $scale < self::MIN_SCALE || $scale > self::MAX_SCALE) {
                $errors['theme.font_scale'] = 'The text size must be between '.self::MIN_SCALE.' and '.self::MAX_SCALE.'.';
            } else {
                $out['font_scale'] = $scale;
            }
        }

        if (! isset($errors['theme.brand_color']) && $this->contrast($out['brand_color'], '#ffffff') < self::AA) {
            $errors['theme.brand_color'] = 'White text on this brand colour is hard to read (contrast '.number_format($this->contrast($out['brand_color'], '#ffffff'), 1).' : 1, at least 4.5 : 1 is needed). Choose a darker colour.';
        }
        if (! isset($errors['theme.accent_color']) && ! isset($errors['theme.brand_color']) && $this->contrast($out['accent_color'], $out['brand_color']) < self::AA) {
            $errors['theme.accent_color'] = 'Text in the brand colour on this accent colour is hard to read (contrast '.number_format($this->contrast($out['accent_color'], $out['brand_color']), 1).' : 1, at least 4.5 : 1 is needed). Choose a lighter accent.';
        }

        return $out;
    }

    /** "#RRGGBB" in lower case, or null. Short forms and names are not accepted. */
    public function hex(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', trim($v)) ? strtolower(trim($v)) : null;
    }

    /** WCAG contrast ratio of two #rrggbb colours (1 to 21). */
    public function contrast(string $a, string $b): float
    {
        $la = $this->luminance($a);
        $lb = $this->luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
