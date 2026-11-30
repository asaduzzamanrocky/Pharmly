<?php

namespace App\Services\Images;

/** Wikimedia Commons through its official Action API (generator=search + imageinfo with extmetadata). */
class WikimediaCommonsSource
{
    public function __construct(private OpenImageHttp $http) {}

    /**
     * @return list<array{source:string,title:string,page_url:string,download_url:string,download_hosts:list<string>,mime:string,width:int,height:int,text:string,licence_code:?string,licence_name:string,licence_url:?string,author:string,restrictions:string}>
     */
    public function search(string $terms): array
    {
        $data = $this->http->json((string) config('images.fetch.commons_api'), [
            'action' => 'query', 'format' => 'json', 'formatversion' => 2, 'maxlag' => 5,
            'generator' => 'search', 'gsrnamespace' => 6, 'gsrlimit' => (int) config('images.fetch.candidates_per_query'), 'gsrsearch' => $terms.' filetype:bitmap',
            'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => (int) config('images.fetch.thumb_width'),
        ]);
        $pages = $data['query']['pages'] ?? [];
        usort($pages, fn ($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));

        $out = [];
        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (! $info) {
                continue;
            }
            $meta = $info['extmetadata'] ?? [];
            $get = fn (string $k) => self::plain($meta[$k]['value'] ?? '');
            $title = preg_replace('/^File:/', '', (string) ($page['title'] ?? ''));
            $out[] = [
                'source' => 'wikimedia_commons',
                'title' => $title,
                'page_url' => (string) ($info['descriptionurl'] ?? ''),
                'download_url' => (string) ($info['thumburl'] ?? $info['url'] ?? ''),
                'download_hosts' => (array) config('images.fetch.commons_download_hosts'),
                'mime' => (string) ($info['mime'] ?? ''),
                'width' => (int) ($info['width'] ?? 0),
                'height' => (int) ($info['height'] ?? 0),
                'text' => trim(preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $title).' | '.$get('ObjectName').' | '.$get('ImageDescription')),
                'licence_code' => $get('License') ?: null,
                'licence_name' => $get('LicenseShortName'),
                'licence_url' => $get('LicenseUrl') ?: null,
                'author' => mb_substr($get('Artist') ?: $get('Credit'), 0, 200),
                'restrictions' => $get('Restrictions'),
            ];
        }

        return $out;
    }

    /** extmetadata values are HTML: keep the words only. */
    private static function plain(mixed $html): string
    {
        $s = html_entity_decode(strip_tags(is_string($html) ? $html : (string) json_encode($html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
