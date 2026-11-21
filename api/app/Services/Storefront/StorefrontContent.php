<?php

namespace App\Services\Storefront;

use App\Models\StorefrontImage;
use App\Models\StorefrontMenuItem;
use App\Models\StorefrontSection;
use App\Models\StorefrontVersion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Store\StoreCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The editable storefront: one draft and one published version, history of earlier published versions, validation, publish and restore.
 * Staff edit the DRAFT; only the PUBLISHED version is public. Every change is audited (who, what; long texts only as field names).
 */
class StorefrontContent
{
    public const HISTORY = 20;          // archived versions kept for "Restore previous"

    public const MENU_TOP = ['header' => 8, 'footer' => 12];

    public const MENU_CHILDREN = 8;

    public function __construct(private SectionTypes $types, private Theme $theme, private AuditLogger $audit, private StoreCatalogue $catalogue) {}

    // ---------------------------------------------------------------- versions

    /** Makes sure there is a published version (the starter, marked as sample) and a draft. Safe to call every time. */
    public function ensure(): void
    {
        if (! StorefrontVersion::where('status', 'published')->exists()) {
            DB::transaction(function () {
                if (StorefrontVersion::where('status', 'published')->exists()) {
                    return;
                }
                $v = StorefrontVersion::create(['status' => 'published', 'is_sample' => true, 'theme' => Theme::DEFAULTS, 'seo' => $this->defaultSeo(), 'note' => 'Starter content', 'published_at' => now()]);
                $this->fillStarter($v);
            });
        }
        if (! StorefrontVersion::where('status', 'draft')->exists()) {
            $this->copy($this->published(), 'draft', null);
        }
    }

    public function published(): StorefrontVersion
    {
        $this->ensurePublishedOnly();

        return StorefrontVersion::where('status', 'published')->latest('id')->firstOrFail();
    }

    public function draft(): StorefrontVersion
    {
        $this->ensure();

        return StorefrontVersion::where('status', 'draft')->latest('id')->firstOrFail();
    }

    private function ensurePublishedOnly(): void
    {
        if (! StorefrontVersion::where('status', 'published')->exists()) {
            $this->ensure();
        }
    }

    /** True while the live storefront is still the sample starter content (the dashboard and the preflight warn until it is replaced). */
    public function isSample(): bool
    {
        if (! Schema::hasTable('storefront_versions')) {
            return true;         // not migrated yet: nothing was ever published
        }

        return (bool) $this->published()->is_sample;
    }

    /** Copies a version's sections and menus into a new version. */
    public function copy(StorefrontVersion $from, string $status, ?User $by, ?int $restoredFrom = null): StorefrontVersion
    {
        return DB::transaction(function () use ($from, $status, $by, $restoredFrom) {
            $v = StorefrontVersion::create(['status' => $status, 'is_sample' => $status === 'draft' ? $from->is_sample : false, 'theme' => $from->theme, 'seo' => $from->seo, 'created_by' => $by?->id, 'restored_from_id' => $restoredFrom]);
            foreach ($from->sections as $s) {
                StorefrontSection::create(['version_id' => $v->id, 'type' => $s->type, 'position' => $s->position, 'enabled' => $s->enabled, 'settings' => $s->settings]);
            }
            $map = [];
            foreach ($from->menuItems()->orderByRaw('parent_id IS NOT NULL')->orderBy('position')->get() as $m) {
                $new = StorefrontMenuItem::create(['version_id' => $v->id, 'location' => $m->location, 'parent_id' => $m->parent_id ? ($map[$m->parent_id] ?? null) : null, 'position' => $m->position, 'label_en' => $m->label_en, 'label_bn' => $m->label_bn, 'url' => $m->url]);
                $map[$m->id] = $new->id;
            }

            return $v;
        });
    }

    // ---------------------------------------------------------------- reading for the admin

    /** @return array<string,mixed> */
    public function adminView(StorefrontVersion $v): array
    {
        $v->loadMissing(['sections', 'menuItems', 'creator:id,name', 'publisher:id,name']);

        return [
            'id' => $v->id,
            'status' => $v->status,
            'is_sample' => $v->is_sample,
            'note' => $v->note,
            'published_at' => $v->published_at?->toIso8601String(),
            'published_by' => $v->publisher?->name,
            'restored_from_id' => $v->restored_from_id,
            'theme' => $v->theme ?: Theme::DEFAULTS,
            'seo' => $v->seo ?: $this->defaultSeo(),
            'sections' => $v->sections->map(fn ($s) => ['id' => $s->id, 'type' => $s->type, 'label' => SectionTypes::LABELS[$s->type] ?? $s->type, 'enabled' => $s->enabled, 'settings' => $s->settings])->values()->all(),
            'menus' => ['header' => $this->menuTree($v, 'header'), 'footer' => $this->menuTree($v, 'footer')],
            'warnings' => $this->warnings($v),
            'section_types' => collect(SectionTypes::LABELS)->map(fn ($label, $type) => ['type' => $type, 'label' => $label])->values()->all(),
            'icons' => SectionTypes::ICONS,
        ];
    }

    /** Draft versus published: is there anything to publish? */
    public function hasChanges(): bool
    {
        $a = $this->snapshot($this->draft());
        $b = $this->snapshot($this->published());

        return $a !== $b;
    }

    /** @return list<array<string,mixed>> */
    public function versions(): array
    {
        return StorefrontVersion::whereIn('status', ['published', 'archived'])->with('publisher:id,name')->orderByDesc('id')->limit(self::HISTORY + 1)->get()
            ->map(fn ($v) => ['id' => $v->id, 'status' => $v->status, 'is_sample' => $v->is_sample, 'note' => $v->note, 'published_at' => $v->published_at?->toIso8601String(), 'published_by' => $v->publisher?->name])->all();
    }

    /** @return list<array<string,mixed>> */
    public function menuTree(StorefrontVersion $v, string $location): array
    {
        $items = $v->menuItems->where('location', $location);
        $row = fn ($m) => ['label_en' => $m->label_en, 'label_bn' => $m->label_bn, 'url' => $m->url];

        return $items->whereNull('parent_id')->sortBy('position')->map(fn ($m) => $row($m) + ['children' => $items->where('parent_id', $m->id)->sortBy('position')->map($row)->values()->all()])->values()->all();
    }

    // ---------------------------------------------------------------- warnings (shown before publishing)

    /**
     * Things that are allowed but probably forgotten: Bangla text that is empty while the English is filled, pictures without alt text in both
     * languages. An Admin may publish with them after a confirmation.
     *
     * @return list<array{kind:string,where:string,message:string}>
     */
    public function warnings(StorefrontVersion $v): array
    {
        $out = [];
        $v->loadMissing(['sections', 'menuItems']);
        foreach ($v->sections as $i => $s) {
            $where = ($i + 1).'. '.(SectionTypes::LABELS[$s->type] ?? $s->type);
            $this->scanBangla($s->settings ?? [], $where, $out);
            $this->scanImages($s->settings ?? [], $where, $out);
        }
        foreach ($v->menuItems as $m) {
            if (trim($m->label_en) !== '' && trim($m->label_bn) === '') {
                $out[] = ['kind' => 'bangla_missing', 'where' => 'Menu: '.$m->label_en, 'message' => 'Bangla label is missing; English is shown.'];
            }
        }
        $seo = $v->seo ?: [];
        foreach (['title', 'description'] as $f) {
            if (trim((string) ($seo["default_{$f}_en"] ?? '')) !== '' && trim((string) ($seo["default_{$f}_bn"] ?? '')) === '') {
                $out[] = ['kind' => 'bangla_missing', 'where' => 'Search and sharing', 'message' => "Bangla default $f is missing; English is shown."];
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $node */
    private function scanBangla(array $node, string $where, array &$out): void
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $this->scanBangla($value, $where, $out);
            } elseif (is_string($key) && str_ends_with($key, '_en') && trim((string) $value) !== '') {
                $bn = substr($key, 0, -3).'_bn';
                if (array_key_exists($bn, $node) && trim(strip_tags((string) $node[$bn])) === '') {
                    $out[] = ['kind' => 'bangla_missing', 'where' => $where, 'message' => 'Bangla is missing for "'.mb_substr(trim(strip_tags((string) $value)), 0, 40).'"; English is shown.'];
                }
            }
        }
    }

    /** @param array<string,mixed> $node */
    private function scanImages(array $node, string $where, array &$out): void
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $this->scanImages($value, $where, $out);
            } elseif ($key === 'image' && is_string($value) && BrandImages::isRef($value)) {
                $b = app(BrandImages::class)->all()[substr($value, strlen(BrandImages::PREFIX))] ?? null;
                if ($b && trim((string) ($b['alt_bn'] ?? '')) === '') {
                    $out[] = ['kind' => 'alt_missing', 'where' => $where, 'message' => 'A library picture has no alt text in Bangla.'];
                }
            } elseif ($key === 'image' && is_string($value) && $value !== '') {
                $img = StorefrontImage::where('token', $value)->first();
                if ($img && (trim($img->alt_en) === '' || trim($img->alt_bn) === '')) {
                    $out[] = ['kind' => 'alt_missing', 'where' => $where, 'message' => 'A picture has no alt text in '.(trim($img->alt_en) === '' ? 'English' : 'Bangla').'.'];
                }
            }
        }
    }

    // ---------------------------------------------------------------- saving the draft

    /**
     * Replaces the sections and / or menus of the draft (whatever is in $payload) and, for an Admin, the theme and the search defaults.
     * Everything is checked first; nothing is saved when anything is wrong.
     *
     * @param  array<string,mixed>  $payload  {sections?, menus?, theme?, seo?}
     * @return array<string,mixed>
     */
    public function saveDraft(array $payload, User $by): array
    {
        $errors = [];
        $draft = $this->draft();
        $isAdmin = $by->hasAnyRole(['Admin']);

        $sections = null;
        if (array_key_exists('sections', $payload)) {
            $sections = $this->cleanSections($payload['sections'], $errors);
        }
        $menus = null;
        if (array_key_exists('menus', $payload)) {
            $menus = $this->cleanMenus($payload['menus'], $errors);
        }
        $theme = null;
        if (array_key_exists('theme', $payload) && is_array($payload['theme'])) {
            $theme = $this->theme->clean(array_merge($draft->theme ?: Theme::DEFAULTS, $payload['theme']), $errors);
            if ($theme == ($draft->theme ?: Theme::DEFAULTS)) {
                $theme = null;                                  // nothing changed: a Manager sending the unchanged values back is fine
            }
        }
        $seo = null;
        if (array_key_exists('seo', $payload) && is_array($payload['seo'])) {
            $seo = $this->cleanSeo($payload['seo'], $errors);
            if ($seo == ($draft->seo ?: $this->defaultSeo())) {
                $seo = null;
            }
        }
        if (($theme !== null || $seo !== null) && ! $isAdmin) {
            abort(403, __('Only an Admin can change the colours, the look and the search and sharing defaults.'));
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($draft, $sections, $menus, $theme, $seo, $by) {
            $meta = [];
            if ($sections !== null) {
                $meta['sections'] = $this->diffSections($draft, $sections);
                $draft->sections()->delete();
                foreach ($sections as $i => $s) {
                    StorefrontSection::create(['version_id' => $draft->id, 'type' => $s['type'], 'position' => $i, 'enabled' => $s['enabled'], 'settings' => $s['settings']]);
                }
            }
            if ($menus !== null) {
                $before = ['header' => $this->menuTree($draft, 'header'), 'footer' => $this->menuTree($draft, 'footer')];
                if ($before != $menus) {
                    $meta['menus'] = array_keys(array_filter($menus, fn ($tree, $loc) => $tree != $before[$loc], ARRAY_FILTER_USE_BOTH));
                }
                $draft->menuItems()->delete();
                foreach ($menus as $location => $tree) {
                    foreach ($tree as $pos => $item) {
                        $top = StorefrontMenuItem::create(['version_id' => $draft->id, 'location' => $location, 'parent_id' => null, 'position' => $pos, 'label_en' => $item['label_en'], 'label_bn' => $item['label_bn'], 'url' => $item['url']]);
                        foreach ($item['children'] as $cpos => $child) {
                            StorefrontMenuItem::create(['version_id' => $draft->id, 'location' => $location, 'parent_id' => $top->id, 'position' => $cpos, 'label_en' => $child['label_en'], 'label_bn' => $child['label_bn'], 'url' => $child['url']]);
                        }
                    }
                }
            }
            if ($theme !== null) {
                $this->audit->record('storefront.theme.changed', $by, null, 'Storefront theme changed in the draft', ['changes' => AuditLogger::changes($draft->theme ?: Theme::DEFAULTS, $theme)]);
                $draft->theme = $theme;
            }
            if ($seo !== null) {
                $this->audit->record('storefront.seo.changed', $by, null, 'Storefront search and sharing defaults changed in the draft', ['fields' => array_keys(AuditLogger::changes($draft->seo ?: $this->defaultSeo(), $seo))]);
                $draft->seo = $seo;
            }
            $draft->save();
            if (($meta['sections'] ?? null) || ($meta['menus'] ?? null)) {
                $this->audit->record('storefront.draft.saved', $by, null, 'Storefront draft saved', array_filter($meta));
            }
        });

        return $this->adminView($draft->fresh());
    }

    /** @return list<array{type:string,enabled:bool,settings:array}> */
    private function cleanSections(mixed $in, array &$errors): array
    {
        if (! is_array($in) || ! array_is_list($in)) {
            $errors['sections'] = 'Sections must be a list.';

            return [];
        }
        if (count($in) > SectionTypes::MAX_SECTIONS) {
            $errors['sections'] = 'A page can have at most '.SectionTypes::MAX_SECTIONS.' sections.';
            $in = array_slice($in, 0, SectionTypes::MAX_SECTIONS);
        }
        $out = [];
        $count = [];
        foreach ($in as $i => $s) {
            $type = is_array($s) ? (string) ($s['type'] ?? '') : '';
            if (! in_array($type, SectionTypes::TYPES, true)) {
                $errors["sections.$i.type"] = 'This section type does not exist.';

                continue;
            }
            $count[$type] = ($count[$type] ?? 0) + 1;
            if (in_array($type, ['hero', 'announcement', 'request_banner', 'delivery_strip', 'contact_hours', 'callouts', 'form_tiles'], true) && $count[$type] > 1) {
                $errors["sections.$i.type"] = 'The '.strtolower(SectionTypes::LABELS[$type]).' can be added only once.';
            }
            $out[] = ['type' => $type, 'enabled' => ! array_key_exists('enabled', $s) || filter_var($s['enabled'], FILTER_VALIDATE_BOOLEAN), 'settings' => $this->types->clean($type, $s['settings'] ?? [], "sections.$i.settings", $errors)];
        }

        return $out;
    }

    /** @return array{header:list<array>,footer:list<array>} */
    private function cleanMenus(mixed $in, array &$errors): array
    {
        $in = is_array($in) ? $in : [];
        $out = ['header' => [], 'footer' => []];
        foreach (['header', 'footer'] as $loc) {
            $items = $in[$loc] ?? [];
            if (! is_array($items) || ! array_is_list($items)) {
                $errors["menus.$loc"] = 'The menu must be a list.';

                continue;
            }
            if (count($items) > self::MENU_TOP[$loc]) {
                $errors["menus.$loc"] = 'The '.$loc.' menu can have at most '.self::MENU_TOP[$loc].' links.';
                $items = array_slice($items, 0, self::MENU_TOP[$loc]);
            }
            foreach ($items as $i => $item) {
                $p = "menus.$loc.$i";
                $row = $this->menuItem(is_array($item) ? $item : [], $p, $errors);
                $row['children'] = [];
                $children = is_array($item['children'] ?? null) ? $item['children'] : [];
                if (count($children) > self::MENU_CHILDREN) {
                    $errors["$p.children"] = 'A menu link can have at most '.self::MENU_CHILDREN.' links under it.';
                    $children = array_slice($children, 0, self::MENU_CHILDREN);
                }
                foreach ($children as $c => $child) {
                    if (! empty($child['children'])) {
                        $errors["$p.children.$c"] = 'Menus can be nested only two levels deep.';
                    }
                    $row['children'][] = $this->menuItem(is_array($child) ? $child : [], "$p.children.$c", $errors);
                }
                $out[$loc][] = $row;
            }
        }

        return $out;
    }

    /** @return array{label_en:string,label_bn:string,url:string} */
    private function menuItem(array $item, string $p, array &$errors): array
    {
        $label = $this->types->pair($item, $p, $errors, ['label' => [80, true]]);

        return $label + ['url' => (string) $this->types->link($item['url'] ?? null, "$p.url", $errors, required: true)];
    }

    /** @return array<string,string> */
    private function cleanSeo(array $in, array &$errors): array
    {
        $out = [];
        foreach (['default_title' => 70, 'default_description' => 160] as $name => $max) {
            foreach (['en', 'bn'] as $lang) {
                $out["{$name}_$lang"] = $this->types->text($in["{$name}_$lang"] ?? '', $max, false, "seo.{$name}_$lang", $errors);
            }
        }
        $img = trim((string) ($in['share_image'] ?? ''));
        if ($img !== '' && ! (BrandImages::isRef($img) && app(BrandImages::class)->has($img)) && (! preg_match('/^[a-z0-9]{32}$/', $img) || ! StorefrontImage::where('token', $img)->exists())) {
            $errors['seo.share_image'] = 'This picture was not found. Upload it again.';
            $img = '';
        }
        $out['share_image'] = $img;

        return $out;
    }

    /** @return array<string,string> */
    public function defaultSeo(): array
    {
        return ['default_title_en' => '', 'default_title_bn' => '', 'default_description_en' => '', 'default_description_bn' => '', 'share_image' => ''];
    }

    /** What changed in the sections, by name only (never the text itself). @return array<string,mixed> */
    private function diffSections(StorefrontVersion $draft, array $new): array
    {
        $old = $draft->sections()->get()->map(fn ($s) => ['type' => $s->type, 'enabled' => $s->enabled, 'settings' => $s->settings])->all();
        $changed = [];
        foreach ($new as $i => $s) {
            $o = $old[$i] ?? null;
            if (! $o || $o['type'] !== $s['type']) {
                $changed[] = ($i + 1).':'.$s['type'].' (new or moved)';

                continue;
            }
            if ($o['enabled'] !== $s['enabled']) {
                $changed[] = ($i + 1).':'.$s['type'].' '.($s['enabled'] ? 'enabled' : 'disabled');
            }
            $fields = array_keys(array_filter($s['settings'], fn ($v, $k) => ($o['settings'][$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH));
            if ($fields) {
                $changed[] = ($i + 1).':'.$s['type'].' '.implode(',', $fields);
            }
        }

        return ['before' => count($old), 'after' => count($new), 'changed' => array_slice($changed, 0, 30)];
    }

    // ---------------------------------------------------------------- publish and restore

    /**
     * Makes the draft live in one transaction and keeps the previous published version. Medicines that are not allowed are taken out of manual
     * rows first. With warnings the call is refused unless an Admin confirms.
     *
     * @return array{published:?array<string,mixed>,removed_medicines:int,warnings:list<array>}
     */
    public function publish(User $by, bool $confirmWarnings = false, ?string $note = null): array
    {
        $draft = $this->draft();
        $errors = [];
        $sections = $this->cleanSections($draft->sections->map(fn ($s) => ['type' => $s->type, 'enabled' => $s->enabled, 'settings' => $s->settings])->all(), $errors);
        if ($errors) {
            throw ValidationException::withMessages(['draft' => 'The draft has problems and cannot be published: '.implode(' ', array_slice(array_values($errors), 0, 3))]);
        }

        $warnings = $this->warnings($draft);
        if ($warnings && ! $confirmWarnings) {
            return ['published' => null, 'removed_medicines' => 0, 'warnings' => $warnings];
        }
        if ($warnings && $confirmWarnings && ! $by->hasAnyRole(['Admin'])) {
            abort(403, __('Only an Admin can publish with warnings.'));
        }

        $removed = 0;
        DB::transaction(function () use ($draft, $by, $note, $sections, &$removed, $warnings) {
            // Medicine safety at publish time: controlled, gate-held, inactive (and Rx while online prescriptions are off) are taken out.
            foreach ($sections as $i => $s) {
                if ($s['type'] === 'medicine_row' && $s['settings']['source'] === 'manual') {
                    $allowed = $this->catalogue->sectionAllowedIds($s['settings']['medicine_ids']);
                    $keep = array_values(array_filter($s['settings']['medicine_ids'], fn ($id) => in_array($id, $allowed, true)));
                    $removed += count($s['settings']['medicine_ids']) - count($keep);
                    if ($keep !== $s['settings']['medicine_ids']) {
                        StorefrontSection::where('version_id', $draft->id)->where('position', $i)->update(['settings' => json_encode(['medicine_ids' => $keep] + $s['settings'])]);
                    }
                }
            }
            StorefrontVersion::where('status', 'published')->update(['status' => 'archived']);
            $draft->update(['status' => 'published', 'is_sample' => false, 'published_by' => $by->id, 'published_at' => now(), 'note' => $note ? mb_substr(trim(strip_tags($note)), 0, 200) : null]);
            $this->audit->record('storefront.published', $by, null, 'Storefront published (version #'.$draft->id.')', ['version' => $draft->id, 'removed_medicines' => $removed, 'warnings_overridden' => count($warnings)]);
            $this->prune();
        });
        $this->copy($draft->fresh(), 'draft', $by);

        return ['published' => $this->adminView($draft->fresh()), 'removed_medicines' => $removed, 'warnings' => $warnings];
    }

    /** Copies an earlier version into the draft (the owner then previews and publishes it). The live storefront does not change. */
    public function restore(int $versionId, User $by): array
    {
        $from = StorefrontVersion::whereIn('status', ['published', 'archived'])->findOrFail($versionId);
        DB::transaction(function () use ($from, $by) {
            StorefrontVersion::where('status', 'draft')->delete();
            $this->copy($from, 'draft', $by, $from->id);
            $this->audit->record('storefront.restored', $by, null, 'Storefront version #'.$from->id.' copied into the draft', ['version' => $from->id]);
        });

        return $this->adminView($this->draft());
    }

    /** Throws the draft away and starts again from the published version. */
    public function discardDraft(User $by): array
    {
        DB::transaction(function () use ($by) {
            StorefrontVersion::where('status', 'draft')->delete();
            $this->copy($this->published(), 'draft', $by);
            $this->audit->record('storefront.draft.discarded', $by, null, 'Storefront draft discarded');
        });

        return $this->adminView($this->draft());
    }

    private function prune(): void
    {
        $old = StorefrontVersion::where('status', 'archived')->orderByDesc('id')->pluck('id')->slice(self::HISTORY);
        if ($old->isNotEmpty()) {
            StorefrontVersion::whereIn('id', $old)->delete();
        }
    }

    /** @return array<string,mixed> comparable content of a version */
    private function snapshot(StorefrontVersion $v): array
    {
        return ['sections' => $v->sections()->get()->map(fn ($s) => [$s->type, $s->enabled, $s->settings])->all(), 'menus' => [$this->menuTree($v->fresh(['menuItems']), 'header'), $this->menuTree($v->fresh(['menuItems']), 'footer')], 'theme' => $v->theme, 'seo' => $v->seo];
    }

    // ---------------------------------------------------------------- starter content

    private function fillStarter(StorefrontVersion $v): void
    {
        $e = fn (string $en, string $bn = '') => ['en' => $en, 'bn' => $bn];
        $pair = fn (string $name, string $en) => ["{$name}_en" => $en, "{$name}_bn" => ''];
        $sections = [
            ['hero', ['slides' => [['title_en' => 'Genuine medicines, delivered to your door', 'title_bn' => '', 'subtext_en' => 'Order online from a licensed pharmacy. Pay on delivery, bKash, Nagad or card.', 'subtext_bn' => '', 'button_en' => 'Shop medicines', 'button_bn' => '', 'link' => '/products', 'image' => 'brand:pharmacy-interior']]]],
            ['callouts', ['items' => [
                ['icon' => 'badge-check'] + $pair('title', 'Upload a prescription') + $pair('text', 'Prescription medicines need a valid prescription. See how it works.') + $pair('button', 'How it works') + ['link' => '/prescription-medicine-policy'],
                ['icon' => 'package'] + $pair('title', 'Request a medicine') + $pair('text', 'Cannot find it? Tell us and we will contact you when it is available.') + $pair('button', 'Request') + ['link' => '/request'],
            ]]],
            ['form_tiles', $pair('title', 'Shop by form') + ['tiles' => array_map(fn ($f) => ['form' => $f[0]] + $pair('label', $f[1]) + ['image' => null], [['Tablet', 'Tablets'], ['Capsule', 'Capsules'], ['Syrup', 'Syrups'], ['Injection', 'Injections'], ['Cream', 'Creams'], ['Drops', 'Drops'], ['Inhaler', 'Inhalers']])]],
            ['trust_strip', ['items' => [
                ['icon' => 'badge-check'] + $pair('title', 'Licensed pharmacy') + $pair('text', 'Genuine medicines from approved suppliers.'),
                ['icon' => 'headset'] + $pair('title', 'Pharmacist on call') + $pair('text', 'Call or message us with any question.'),
                ['icon' => 'truck'] + $pair('title', 'Home delivery') + $pair('text', 'Delivered to your door.'),
                ['icon' => 'shield-check'] + $pair('title', 'Secure ordering') + $pair('text', 'Your details stay private.'),
            ]]],
            ['medicine_row', ['title_en' => 'Available now', 'title_bn' => '', 'source' => 'newest', 'limit' => 8, 'medicine_ids' => [], 'category_id' => null, 'brand_id' => null]],
            ['promo_banner', $pair('title', 'Delivery to your door') + $pair('text', 'Delivery charges and times depend on your area. You can also collect your order from the pharmacy.') + $pair('button', 'Delivery information') + ['link' => '/delivery-information', 'image' => 'brand:pharmacy-shelves-white', 'align' => 'left']],
            ['request_banner', ['title_en' => "Can't find your medicine?", 'title_bn' => '', 'text_en' => 'Tell us what you need and we will contact you when it is available.', 'text_bn' => '', 'button_en' => 'Request a medicine', 'button_bn' => '']],
            ['delivery_strip', $pair('text', 'Track any order with its order number and your phone number.')],
            ['contact_hours', ['title_en' => 'Visit or call us', 'title_bn' => '']],
        ];
        unset($e);
        foreach ($sections as $i => [$type, $settings]) {
            StorefrontSection::create(['version_id' => $v->id, 'type' => $type, 'position' => $i, 'enabled' => true, 'settings' => $settings]);
        }
        $header = [['Medicines', '/products'], ['Medicine directory', '/directory'], ['Track order', '/track'], ['Request a medicine', '/request']];
        foreach ($header as $i => [$label, $url]) {
            StorefrontMenuItem::create(['version_id' => $v->id, 'location' => 'header', 'parent_id' => null, 'position' => $i, 'label_en' => $label, 'label_bn' => '', 'url' => $url]);
        }
        $footer = [['Medicines', '/products'], ['Track order', '/track'], ['About', '/about'], ['Contact', '/contact'], ['Delivery information', '/delivery-information'], ['Returns and refunds', '/returns-and-refunds'], ['Privacy policy', '/privacy-policy'], ['Terms', '/terms']];
        foreach ($footer as $i => [$label, $url]) {
            StorefrontMenuItem::create(['version_id' => $v->id, 'location' => 'footer', 'parent_id' => null, 'position' => $i, 'label_en' => $label, 'label_bn' => '', 'url' => $url]);
        }
    }
}
