<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Checks an Amazon SNS style signed message, as bKash's "Instant Payment Notification" webhook sends them
 * (https://developer.bka.sh, "Instant Payment Notification"), following AWS's "verifying the signature" documentation: the string to sign is
 * "Key\nValue\n" for the required keys in byte order (Subject only when present), SignatureVersion 1 = SHA1, 2 = SHA256, and the
 * certificate may only come from an https sns.<region>.amazonaws.com address.
 */
class SnsMessage
{
    private const FIELDS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /** An address on Amazon SNS itself (certificates and subscription links come only from there). */
    public static function isSnsAddress(?string $url): bool
    {
        $p = parse_url((string) $url);

        return ($p['scheme'] ?? '') === 'https' && ! isset($p['user']) && ! isset($p['port'])
            && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', strtolower($p['host'] ?? '')) === 1;
    }

    /** @param  array<string,mixed>  $m */
    public static function stringToSign(array $m): ?string
    {
        $fields = self::FIELDS[$m['Type'] ?? ''] ?? null;
        if (! $fields) {
            return null;
        }
        $out = '';
        foreach ($fields as $f) {
            if ($f === 'Subject' && ! isset($m[$f])) {
                continue;
            }
            if (! isset($m[$f]) || ! is_string($m[$f])) {
                return null;
            }
            $out .= "$f\n{$m[$f]}\n";
        }

        return $out;
    }

    /** @param  array<string,mixed>  $m */
    public function verify(array $m): bool
    {
        $string = self::stringToSign($m);
        $algorithm = ['1' => OPENSSL_ALGO_SHA1, '2' => OPENSSL_ALGO_SHA256][(string) ($m['SignatureVersion'] ?? '')] ?? null;
        $signature = base64_decode((string) ($m['Signature'] ?? ''), true);
        $certUrl = (string) ($m['SigningCertURL'] ?? '');
        if ($string === null || $algorithm === null || ! $signature || ! self::isSnsAddress($certUrl) || ! str_ends_with((string) parse_url($certUrl, PHP_URL_PATH), '.pem')) {
            return false;
        }
        $cert = $this->certificate($certUrl);
        $key = $cert ? openssl_pkey_get_public($cert) : false;

        return $key !== false && openssl_verify($string, $signature, $key, $algorithm) === 1;
    }

    private function certificate(string $url): ?string
    {
        $cached = Cache::get($k = 'sns-cert:'.sha1($url));
        if (is_string($cached)) {
            return $cached;
        }
        $res = Http::withOptions(['allow_redirects' => false])->timeout(10)->get($url);
        $body = $res->successful() ? $res->body() : '';
        if (! str_contains($body, 'BEGIN CERTIFICATE') || strlen($body) > 16384) {
            return null;
        }
        Cache::put($k, $body, 86400);

        return $body;
    }
}
