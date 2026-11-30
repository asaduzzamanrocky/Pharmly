<?php

namespace App\Services\Images;

/**
 * US NLM DailyMed through its official web services (SPL search and the media list of a label).
 *
 * IMPORTANT: DailyMed and NLM do not state that these pictures are public domain. The labels and pictures are sent in by drug companies, and NLM
 * says content contributed by companies may be protected by copyright (docs/licences.md). So their licence is "unknown", which the allowlist
 * refuses, unless the Admin records a legal clearance (setting images_dailymed_cleared with a note). This source is only called then.
 * Every result shows a US product: it can only ever be a generic illustration.
 */
class DailyMedSource
{
    public const LABELS_PER_QUERY = 3;

    public function __construct(private OpenImageHttp $http) {}

    /** @return list<array<string,mixed>> same shape as the Wikimedia source */
    public function search(string $generic): array
    {
        $base = rtrim((string) config('images.fetch.dailymed_api'), '/');
        $labels = $this->http->json("$base/spls.json", ['drug_name' => $generic, 'name_type' => 'g', 'pagesize' => self::LABELS_PER_QUERY]);

        $out = [];
        foreach (array_slice($labels['data'] ?? [], 0, self::LABELS_PER_QUERY) as $label) {
            $setid = (string) ($label['setid'] ?? '');
            if (! preg_match('/^[0-9a-f\-]{36}$/i', $setid)) {
                continue;
            }
            $media = $this->http->json("$base/spls/$setid/media.json");
            foreach ($media['data']['media'] ?? [] as $m) {
                $url = (string) ($m['url'] ?? '');
                $mime = (string) ($m['mime_type'] ?? '');
                if (! str_starts_with($mime, 'image/')) {
                    continue;
                }
                $title = (string) ($label['title'] ?? '');
                $out[] = [
                    'source' => 'dailymed',
                    'title' => mb_substr($title.' / '.($m['name'] ?? ''), 0, 300),
                    'page_url' => "https://dailymed.nlm.nih.gov/dailymed/drugInfo.cfm?setid=$setid#".rawurlencode((string) ($m['name'] ?? '')),
                    'download_url' => $url,
                    'download_hosts' => (array) config('images.fetch.dailymed_download_hosts'),
                    'mime' => $mime,
                    'width' => 0,
                    'height' => 0,
                    'text' => $title,
                    'licence_code' => null,
                    'licence_name' => '',
                    'licence_url' => null,
                    'author' => '',
                    'restrictions' => '',
                ];
            }
        }

        return $out;
    }
}
