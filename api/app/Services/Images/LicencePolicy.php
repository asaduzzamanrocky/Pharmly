<?php

namespace App\Services\Images;

/**
 * Which open licences a picture may have. Always allowed: public domain and CC0. Allowed only when an Admin switched them on: CC BY and
 * CC BY-SA (their attribution is stored and shown). Never: anything with NC or ND, "all rights reserved", "fair use", or a licence we cannot
 * read: an unknown licence is a refused licence.
 */
class LicencePolicy
{
    public function __construct(private ImageSettings $settings) {}

    /**
     * From the machine-readable licence code of Wikimedia Commons ("pd", "cc0", "cc-by-sa-4.0" ...) and its short name.
     *
     * @return array{ok:bool,reason?:string,code?:?string,name?:string,attribution?:bool}
     */
    public function fromCode(?string $code, ?string $shortName = null): array
    {
        $c = strtolower(trim((string) $code));
        $name = trim((string) $shortName);
        if ($c === '') {
            return ['ok' => false, 'reason' => 'unknown licence'.($name !== '' ? " (\"$name\")" : '')];
        }
        if (preg_match('/(^|-)(nc|nd)(-|$)/', $c)) {
            return ['ok' => false, 'reason' => "non-commercial or no-derivatives licence ($c)"];
        }
        if ($c === 'pd') {
            return ['ok' => true, 'code' => 'pd', 'name' => $name !== '' ? $name : 'Public domain', 'attribution' => false];
        }
        if ($c === 'cc0' || $c === 'cc-zero') {
            return ['ok' => true, 'code' => 'cc0', 'name' => $name !== '' ? $name : 'CC0', 'attribution' => false];
        }
        if (preg_match('/^cc-by-sa-[1-4]\.0(-[a-z]{2,6})?$/', $c)) {
            return $this->settings->allowCcBySa()
                ? ['ok' => true, 'code' => $c, 'name' => $name !== '' ? $name : strtoupper($c), 'attribution' => true]
                : ['ok' => false, 'reason' => 'CC BY-SA is switched off'];
        }
        if (preg_match('/^cc-by-[1-4]\.0(-[a-z]{2,6})?$/', $c)) {
            return $this->settings->allowCcBy()
                ? ['ok' => true, 'code' => $c, 'name' => $name !== '' ? $name : strtoupper($c), 'attribution' => true]
                : ['ok' => false, 'reason' => 'CC BY is switched off'];
        }

        return ['ok' => false, 'reason' => "licence not on the allowlist ($c)"];
    }

    /**
     * From the free text of a "permission or licence" note (ZIP import). A text that names an open licence is held to the allowlist; any other
     * text is a written permission the Admin vouches for (kept with the picture and in the audit log).
     *
     * @return array{ok:bool,reason?:string,code?:?string,name?:string,attribution?:bool}
     */
    public function fromText(string $text): array
    {
        $t = strtolower(trim($text));
        if (preg_match('/\bcc[\s-]*by[\s-]*(sa[\s-]*)?(nc|nd)\b|non[\s-]*commercial|no[\s-]*deriv|all rights reserved|fair use/', $t)) {
            return ['ok' => false, 'reason' => 'this licence is never accepted (non-commercial, no-derivatives, all rights reserved or fair use)'];
        }
        if (preg_match('/\bcc[\s-]*by[\s-]*sa\b(?:[\s-]*([1-4]\.0))?/', $t, $m)) {
            return $this->fromCode('cc-by-sa-'.($m[1] ?? '4.0'), 'CC BY-SA '.($m[1] ?? '4.0'));
        }
        if (preg_match('/\bcc[\s-]*by\b(?:[\s-]*([1-4]\.0))?/', $t, $m)) {
            return $this->fromCode('cc-by-'.($m[1] ?? '4.0'), 'CC BY '.($m[1] ?? '4.0'));
        }
        if (preg_match('/\bcc[\s-]?0\b/', $t)) {
            return ['ok' => true, 'code' => 'cc0', 'name' => 'CC0', 'attribution' => false];
        }
        if (preg_match('/\bpublic domain\b/', $t)) {
            return ['ok' => true, 'code' => 'pd', 'name' => 'Public domain', 'attribution' => false];
        }

        return ['ok' => true, 'code' => null, 'name' => 'Written permission', 'attribution' => false];
    }

    /** Is a stored open-licence code still allowed (checked again when an Admin approves)? A written permission (no code) is always fine. */
    public function stillAllowed(?string $code): bool
    {
        return $code === null || $code === '' || $this->fromCode($code)['ok'];
    }

    public static function needsAttribution(?string $code): bool
    {
        return $code !== null && str_starts_with($code, 'cc-by');
    }
}
