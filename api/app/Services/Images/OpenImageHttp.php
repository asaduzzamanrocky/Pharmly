<?php

namespace App\Services\Images;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * The only way the open-licence fetch talks to the outside: GET requests to the official APIs and their download hosts, one at a time with a
 * pause, a descriptive User-Agent with the owner's contact, Retry-After respected on 429 and 503, exponential back-off, and a size cap. It
 * never follows a redirect to another host.
 */
class OpenImageHttp
{
    public const TRIES = 3;

    private ?float $last = null;

    private bool $slow = false;

    public function __construct(private ImageSettings $settings) {}

    public function userAgent(): string
    {
        $contact = $this->settings->contact();
        if ($contact === '') {
            throw new RuntimeException('Enter a contact (a website or an e-mail address) for the picture fetch first: Wikimedia asks every automated client for one.');
        }

        // No shop or project name: only the client name and the contact the owner chose.
        return config('images.fetch.client').' (bot; '.preg_replace('/[\r\n()]+/', ' ', $contact).')';
    }

    private function pause(): void
    {
        $gap = max(0, (int) config('images.fetch.delay_ms'));
        // Wikimedia: after a request that took more than a second, wait five seconds.
        if ($this->slow && $gap > 0) {
            $gap = max($gap, 5000);
        }
        if ($this->last !== null && $gap > 0) {
            $wait = (int) ($gap - (microtime(true) - $this->last) * 1000);
            if ($wait > 0) {
                Sleep::for($wait)->milliseconds();
            }
        }
    }

    private function send(string $url, array $query = []): Response
    {
        for ($try = 1; ; $try++) {
            $this->pause();
            $started = microtime(true);
            $response = Http::withUserAgent($this->userAgent())->withOptions(['allow_redirects' => false, 'decode_content' => true])
                ->withHeaders(['Accept-Encoding' => 'gzip'])->timeout(30)->get($url, $query ?: null);
            $this->last = microtime(true);
            $this->slow = ($this->last - $started) > 1.0;

            $lagged = $response->successful() && $response->json('error.code') !== null && in_array($response->json('error.code'), ['maxlag', 'ratelimited'], true);
            if (! in_array($response->status(), [429, 500, 502, 503, 504], true) && ! $lagged) {
                return $response;
            }
            if ($try >= self::TRIES) {
                throw new RuntimeException('The service is busy (HTTP '.$response->status().'). Try again later.');
            }
            $after = (int) $response->header('Retry-After');
            Sleep::for(min(120, $after > 0 ? $after : 2 ** $try))->seconds();
        }
    }

    /** @return array<string,mixed> */
    public function json(string $url, array $query = []): array
    {
        $response = $this->send($url, $query);
        if ($response->status() === 404) {
            return [];
        }
        if (! $response->successful()) {
            throw new RuntimeException('The service answered HTTP '.$response->status().'.');
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('The service did not answer with JSON.');
        }
        if (isset($data['error'])) {
            throw new RuntimeException('The service reported an error: '.mb_substr((string) ($data['error']['info'] ?? 'unknown'), 0, 200));
        }

        return $data;
    }

    /** Downloads a picture the API pointed at, only over https from one of the source's own download hosts. @param  list<string>  $allowedHosts */
    public function download(string $url, array $allowedHosts): string
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! in_array(strtolower($parts['host'] ?? ''), $allowedHosts, true) || isset($parts['user']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw new RuntimeException('The picture address is not on the allowed host.');
        }
        $response = $this->send($url);
        if (! $response->successful()) {
            throw new RuntimeException('The download answered HTTP '.$response->status().'.');
        }
        $max = (int) config('images.fetch.max_download_mb') * 1024 * 1024;
        if ((int) $response->header('Content-Length') > $max || strlen($response->body()) > $max) {
            throw new RuntimeException('The picture is larger than '.config('images.fetch.max_download_mb').' MB.');
        }

        return $response->body();
    }
}
