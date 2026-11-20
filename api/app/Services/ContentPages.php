<?php

namespace App\Services;

use App\Models\ContentPage;
use App\Models\User;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** The content pages: saving (sanitised, audited), the review rule, and showing a page with its {{tokens}} filled in. */
class ContentPages
{
    public function __construct(private BusinessSettings $settings, private ShopIdentity $identity, private AuditLogger $audit) {}

    /** Page titles may use these in the text: filled in from Shop identity and the privacy settings every time the page is shown. @return array<string,string> */
    public function tokens(string $lang = 'en'): array
    {
        $s = $this->settings->all();
        $c = $this->identity->core();
        $name = $lang === 'bn' && trim($c['name_bn']) !== '' ? $c['name_bn'] : $c['name'];

        return [
            'shop_name' => $name, 'shop_address' => $c['address'], 'shop_phone' => $c['phone'], 'shop_email' => $c['email'], 'licence_no' => $c['licence'],
            'retention_audit_days' => $s['audit_retention_days'], 'retention_chat_days' => $s['chat_retention_days'],
            'retention_request_days' => $s['request_retention_days'], 'retention_task_days' => $s['task_note_retention_days'],
            'rx_ai_sentence' => $s['rx_image_to_ai_enabled'] === '1'
                ? 'The picture may be read by an automated reading tool run by an outside company; a pharmacist always checks the result.'
                : 'Your prescription is not sent to any outside automated reading service.',
        ];
    }

    /** Safe HTML with the tokens replaced by (escaped) values. */
    public function fill(string $html, string $lang = 'en'): string
    {
        $html = SafeHtml::clean($html);
        $values = $this->tokens($lang);

        return (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($m) => isset($values[$m[1]]) ? e($values[$m[1]]) : $m[0], $html);
    }

    /** What a visitor sees, in the visitor's language (English where the Bangla text is empty). @return array<string,mixed> */
    public function publicView(ContentPage $p, string $lang): array
    {
        $bn = $lang === 'bn';
        $pick = fn (string $en, ?string $b) => $bn && trim((string) $b) !== '' ? $b : $en;
        $usedBn = $bn && trim((string) $p->body_bn) !== '';

        return [
            'slug' => $p->slug,
            'title' => $pick($p->title_en, $p->title_bn),
            'description' => trim(strip_tags($this->fill($pick($p->description_en, $p->description_bn), $lang))),
            'body' => $this->fill($usedBn ? (string) $p->body_bn : $p->body_en, $lang),
            'language' => $usedBn ? 'bn' : 'en',
            'status' => $p->status(),
            'updated_at' => ($p->edited_at ?? $p->updated_at)?->toIso8601String(),
        ];
    }

    /** @return list<ContentPage> pages an Admin has not reviewed yet (template or edited since the last review) */
    public function unreviewed(): array
    {
        if (! Schema::hasTable('content_pages')) {
            return [];
        }

        return ContentPage::query()->whereNull('reviewed_at')->orderBy('id')->get()->all();
    }

    /**
     * Saves a page (Admin or Manager). The text is cleaned; a real change marks the page edited and clears an earlier review.
     *
     * @param  array<string,?string>  $data  title_en, title_bn, description_en, description_bn, body_en, body_bn
     */
    public function update(ContentPage $p, array $data, User $by): ContentPage
    {
        $new = [];
        foreach (['title_en', 'title_bn', 'description_en', 'description_bn'] as $k) {
            if (array_key_exists($k, $data)) {
                $new[$k] = trim(strip_tags((string) $data[$k]));
            }
        }
        foreach (['body_en', 'body_bn'] as $k) {
            if (array_key_exists($k, $data)) {
                $new[$k] = SafeHtml::clean($data[$k]);
            }
        }
        if (isset($new['title_en']) && $new['title_en'] === '') {
            throw ValidationException::withMessages(['title_en' => 'The English title cannot be empty.']);
        }
        if (isset($new['body_en']) && trim(strip_tags($new['body_en'])) === '') {
            throw ValidationException::withMessages(['body_en' => 'The English text cannot be empty.']);
        }

        $changed = [];
        foreach ($new as $k => $v) {
            if ((string) $p->{$k} !== $v) {
                $changed[] = $k;
            }
        }
        if (! $changed) {
            return $p;
        }

        $p->fill($new);
        $p->forceFill(['edited_at' => now(), 'edited_by' => $by->id, 'reviewed_at' => null, 'reviewed_by' => null])->save();
        // the log says which fields changed, never the text itself
        $this->audit->record('content_page.updated', $by, null, "Content page \"{$p->slug}\" edited: ".implode(', ', $changed), ['slug' => $p->slug, 'fields' => $changed]);

        return $p->fresh();
    }

    /** Why a page cannot be marked as reviewed yet, or null. */
    public function reviewBlocker(ContentPage $p): ?string
    {
        if ($p->edited_at === null) {
            return 'This page is still the template: edit it first.';
        }
        foreach (['body_en', 'body_bn'] as $k) {
            if (str_contains((string) $p->{$k}, ContentPageTemplates::NOTICE) || str_contains((string) $p->{$k}, '[Shop')) {
                return 'The text still has the TEMPLATE notice or a "[Shop to write...]" gap: finish and remove it first.';
            }
        }

        return null;
    }

    /** An Admin confirms the page was read by the shop (and a lawyer where it matters). */
    public function review(ContentPage $p, User $by): ContentPage
    {
        if ($blocker = $this->reviewBlocker($p)) {
            throw ValidationException::withMessages(['page' => $blocker]);
        }
        $p->forceFill(['reviewed_at' => now(), 'reviewed_by' => $by->id])->save();
        $this->audit->record('content_page.reviewed', $by, null, "Content page \"{$p->slug}\" marked as reviewed", ['slug' => $p->slug]);

        return $p->fresh();
    }

    /** @return array<string,mixed> */
    public function adminView(ContentPage $p): array
    {
        return [
            'slug' => $p->slug, 'title_en' => $p->title_en, 'title_bn' => $p->title_bn, 'description_en' => $p->description_en, 'description_bn' => (string) $p->description_bn,
            'body_en' => $p->body_en, 'body_bn' => (string) $p->body_bn, 'status' => $p->status(),
            'edited_at' => $p->edited_at?->toIso8601String(), 'edited_by' => $p->editor?->name,
            'reviewed_at' => $p->reviewed_at?->toIso8601String(), 'reviewed_by' => $p->reviewer?->name,
            'review_blocker' => $p->reviewed_at ? null : $this->reviewBlocker($p),
            'tokens' => array_keys($this->tokens()),
        ];
    }
}
