<?php

namespace App\Support;

/**
 * Safe rich text for the content pages: only paragraph, heading (h2, h3), bold, italic, list and link survive. Everything else is removed
 * (scripts, styles, frames, forms, images, event attributes, styles, ids, classes ...). Links may only be https, http, mailto or tel.
 * It is run on save AND on output, so even a row written some other way is cleaned before a visitor sees it.
 */
final class SafeHtml
{
    private const KEEP = ['p', 'h2', 'h3', 'strong', 'em', 'ul', 'ol', 'li', 'a', 'br'];

    /** Tags that become one of the allowed ones. */
    private const MAP = ['b' => 'strong', 'i' => 'em', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3', 'div' => 'p'];

    /** Removed together with everything inside them. */
    private const DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'noscript', 'template', 'head', 'title', 'canvas', 'video', 'audio', 'img', 'picture', 'source', 'base', 'xml'];

    public static function clean(?string $html, int $maxBytes = 30000): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }
        $html = mb_strcut($html, 0, $maxBytes, 'UTF-8');

        $in = new \DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $in->loadHTML('<?xml encoding="UTF-8"><div id="safe-root">'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $out = new \DOMDocument('1.0', 'UTF-8');
        $root = $out->createElement('div');
        $out->appendChild($root);
        $source = $in->getElementById('safe-root');
        if ($source) {
            foreach (iterator_to_array($source->childNodes) as $child) {
                self::copy($child, $out, $root);
            }
        }

        $result = '';
        foreach ($root->childNodes as $node) {
            $result .= $out->saveHTML($node);
        }
        // empty paragraphs and stray whitespace between blocks
        $result = (string) preg_replace('#<p>(\s|&nbsp;)*</p>#u', '', $result);

        return trim($result);
    }

    private static function copy(\DOMNode $node, \DOMDocument $out, \DOMNode $parent): void
    {
        if ($node instanceof \DOMText) {
            $parent->appendChild($out->createTextNode($node->nodeValue ?? ''));

            return;
        }
        if (! $node instanceof \DOMElement) {
            return;   // comments, processing instructions, CDATA
        }
        $name = strtolower($node->nodeName);
        if (in_array($name, self::DROP, true)) {
            return;
        }
        $name = self::MAP[$name] ?? $name;

        if (! in_array($name, self::KEEP, true)) {
            foreach (iterator_to_array($node->childNodes) as $child) {     // unknown tag: keep its text, lose the tag
                self::copy($child, $out, $parent);
            }

            return;
        }

        // a list item outside a list becomes a paragraph
        if ($name === 'li' && ! in_array(strtolower($parent->nodeName), ['ul', 'ol'], true)) {
            $name = 'p';
        }
        if ($name === 'a') {
            $href = self::href($node->getAttribute('href'));
            if ($href === null) {
                foreach (iterator_to_array($node->childNodes) as $child) {
                    self::copy($child, $out, $parent);
                }

                return;
            }
            $el = $out->createElement('a');
            $el->setAttribute('href', $href);
            if (str_starts_with($href, 'http')) {
                $el->setAttribute('target', '_blank');
                $el->setAttribute('rel', 'noopener noreferrer nofollow');
            }
        } else {
            $el = $out->createElement($name);
        }
        $parent->appendChild($el);
        if ($name === 'br') {
            return;
        }
        foreach (iterator_to_array($node->childNodes) as $child) {
            self::copy($child, $out, $el);
        }
    }

    /** A link for a button or a menu: http(s), mailto, tel, or (when $internal) a path inside the shop such as /products. Anything else gives null. */
    public static function link(?string $raw, bool $internal = false): ?string
    {
        $raw = trim((string) $raw);
        if ($internal && strlen($raw) <= 300 && preg_match('#^/(?!/)[A-Za-z0-9\-._~/?=&%\#]*$#', $raw)) {
            return $raw;
        }

        return self::href($raw);
    }

    /** Only https, http, mailto and tel links; anything else (javascript:, data:, vbscript: ...) is refused. */
    private static function href(string $raw): ?string
    {
        $url = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $url = (string) preg_replace('/[\x00-\x20\x7f]+/', '', $url);   // control characters and spaces hide schemes ("java\tscript:")
        if ($url === '' || strlen($url) > 500) {
            return null;
        }
        if (preg_match('#^(https?)://[^/\s]+#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
        }
        if (preg_match('#^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$#i', $url) || preg_match('#^tel:\+?[0-9]{5,16}$#', $url)) {
            return $url;
        }

        return null;
    }
}
