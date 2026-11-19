<?php

namespace App\Services\Messaging\Sms;

/**
 * How many SMS parts a text costs. A text with any character outside the basic GSM alphabet (every Bangla letter, the taka sign, curly quotes,
 * most emoji) is sent as Unicode (UCS-2): 70 characters in one SMS and only 67 per part once it needs two or more. A plain English text is
 * 160 / 153. Characters outside the basic plane (emoji) count as two. This is the usual rule; the provider's own documentation has the final
 * word, and the sizes are in config/sms.php.
 */
final class SmsSegments
{
    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** Characters that exist in GSM but take two units (escape + character). */
    private const GSM_EXTENSION = "^{}\\[~]|€\f";

    /** @return array{encoding:string,characters:int,units:int,segments:int,per_segment:int,single_limit:int,fits_one:bool} */
    public static function analyse(string $text): array
    {
        $cfg = (array) config('sms.segments');
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);

        $gsm = true;
        $gsmUnits = 0;
        foreach ($chars as $c) {
            if (str_contains(self::GSM_BASIC, $c)) {
                $gsmUnits += 1;
            } elseif (str_contains(self::GSM_EXTENSION, $c)) {
                $gsmUnits += 2;
            } else {
                $gsm = false;
                break;
            }
        }

        if ($gsm) {
            $units = $gsmUnits;
            [$single, $multi, $encoding] = [(int) $cfg['gsm_single'], (int) $cfg['gsm_multi'], 'GSM-7'];
        } else {
            // UCS-2 counts UTF-16 code units: a character outside the basic plane is two
            $units = (int) (strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2);
            [$single, $multi, $encoding] = [(int) $cfg['ucs2_single'], (int) $cfg['ucs2_multi'], 'Unicode'];
        }

        $segments = $units === 0 ? 0 : ($units <= $single ? 1 : (int) ceil($units / $multi));

        return ['encoding' => $encoding, 'characters' => $count, 'units' => $units, 'segments' => $segments, 'per_segment' => $segments > 1 ? $multi : $single, 'single_limit' => $single, 'fits_one' => $segments <= 1];
    }
}
