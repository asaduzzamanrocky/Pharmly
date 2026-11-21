<?php

namespace Tests\Feature;

use App\Services\Storefront\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Assets redesign: the brand picture library, the animation setting, the new section types and the starter storefront. */
class StorefrontBrandTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function hero(array $slide = []): array
    {
        return ['type' => 'hero', 'enabled' => true, 'settings' => ['slides' => [array_merge(['title_en' => 'Welcome', 'title_bn' => 'BN', 'subtext_en' => '', 'subtext_bn' => '', 'button_en' => 'Shop', 'button_bn' => '', 'link' => '/products', 'image' => null], $slide)]]];
    }

    private function save(array $payload, ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Admin'))->putJson('/api/storefront/draft', $payload);
    }

    private function publish(?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Admin'))->postJson('/api/storefront/publish', ['confirm_warnings' => true]);
    }

    public function test_a_hero_can_use_a_picture_from_the_brand_library_and_the_public_config_gets_avif_and_webp_sources_with_alt_text_and_a_blur(): void
    {
        $this->save(['sections' => [$this->hero(['image' => 'brand:pharmacy-interior'])]])->assertOk();
        $this->publish()->assertOk();
        $img = $this->getJson('/api/store/config')->json('sections.0.slides.0.image');
        $this->assertStringContainsString('/images/brand/pharmacy-interior-640.webp 640w', $img['srcset']);
        $this->assertStringContainsString('/images/brand/pharmacy-interior-1920.avif 1920w', $img['avif_srcset']);
        $this->assertSame('/images/brand/pharmacy-interior-1280.webp', $img['src']);
        $this->assertNotSame('', $img['alt']);
        $this->assertStringStartsWith('data:image/webp;base64,', $img['blur']);
        $this->assertGreaterThan(0, $img['width']);
        $this->save(['sections' => [$this->hero(['image' => 'brand:does-not-exist'])]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.slides.0.image');
        $this->save(['sections' => [$this->hero(['image' => 'brand:../../etc/passwd'])]])->assertUnprocessable();
    }

    public function test_the_brand_library_is_listed_for_the_editor_and_only_to_admin_and_manager(): void
    {
        $res = $this->asStaff($this->staff('Manager'))->getJson('/api/storefront/brand-images')->assertOk();
        $this->assertContains('brand:pharmacy-interior', collect($res->json('images'))->pluck('ref')->all());
        $this->assertContains('pharmacy-bag-with-medicines', $res->json('animations'));
        $this->asStaff($this->staff('Cashier'))->getJson('/api/storefront/brand-images')->assertForbidden();
    }

    public function test_the_animation_is_an_admin_theme_choice_from_the_library_or_none(): void
    {
        $admin = $this->staff('Admin');
        $this->save(['theme' => ['animation' => 'none']], $admin)->assertOk()->assertJsonPath('theme.animation', 'none');
        $this->save(['theme' => ['animation' => 'something-else']], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.animation');
        $this->publish($admin)->assertOk();
        $this->assertSame('none', $this->getJson('/api/store/config')->json('theme.animation'));
        $this->save(['theme' => ['animation' => 'pharmacy-bag-with-medicines']], $admin)->assertOk();
        $this->save(['theme' => ['animation' => 'none']], $this->staff('Manager'))->assertForbidden();
        $this->assertSame('pharmacy-bag-with-medicines', Theme::DEFAULTS['animation']);
    }

    public function test_the_picture_banner_callouts_and_form_tiles_are_validated_and_rendered_in_the_visitors_language(): void
    {
        $call = ['icon' => 'package', 'title_en' => 'Upload', 'button_en' => 'Go', 'link' => '/request'];
        $sections = [
            ['type' => 'promo_banner', 'settings' => ['title_en' => 'Delivery', 'title_bn' => 'BN DELIVERY', 'text_en' => 'T', 'button_en' => 'Info', 'link' => '/delivery-information', 'image' => 'brand:pharmacy-shelves-white', 'align' => 'right']],
            ['type' => 'callouts', 'settings' => ['items' => [$call]]],
            ['type' => 'form_tiles', 'settings' => ['tiles' => [['form' => 'Tablet', 'label_en' => 'Tablets']]]],
        ];
        $this->save(['sections' => $sections])->assertOk();
        $this->publish()->assertOk();
        $cfg = $this->withHeaders(['X-Language' => 'bn'])->getJson('/api/store/config')->json('sections');
        $this->assertSame('BN DELIVERY', $cfg[0]['title']);
        $this->assertSame('right', $cfg[0]['align']);
        $this->assertSame('Upload', $cfg[1]['items'][0]['title']);
        $this->assertSame('Tablet', $cfg[2]['tiles'][0]['form']);

        $bad = fn (array $one) => $this->save(['sections' => [$one]])->assertUnprocessable();
        $bad(['type' => 'promo_banner', 'settings' => ['title_en' => '', 'link' => 'javascript:x']]);
        $bad(['type' => 'promo_banner', 'settings' => ['title_en' => 'x', 'button_en' => 'Go']])->assertJsonValidationErrors('sections.0.settings.link');
        $bad(['type' => 'callouts', 'settings' => ['items' => [array_merge($call, ['icon' => '<b>'])]]])->assertJsonValidationErrors('sections.0.settings.items.0.icon');
        $bad(['type' => 'callouts', 'settings' => ['items' => array_fill(0, 4, $call)]]);
        $bad(['type' => 'form_tiles', 'settings' => ['tiles' => [['form' => 'Tablet', 'label_en' => 'A'], ['form' => 'tablet', 'label_en' => 'B']]]])->assertJsonValidationErrors('sections.0.settings.tiles.1.form');
        $this->save(['sections' => [['type' => 'callouts', 'settings' => ['items' => [$call]]], ['type' => 'callouts', 'settings' => ['items' => [$call]]]]])->assertUnprocessable();
    }

    public function test_the_starter_storefront_has_a_brand_photo_hero_callouts_form_tiles_and_a_picture_banner(): void
    {
        $types = collect($this->getJson('/api/store/config')->json('sections'));
        foreach (['hero', 'callouts', 'form_tiles', 'trust_strip', 'promo_banner', 'request_banner', 'contact_hours'] as $t) {
            $this->assertContains($t, $types->pluck('type')->all(), $t);
        }
        $this->assertStringContainsString('pharmacy-interior', $types->firstWhere('type', 'hero')['slides'][0]['image']['src']);
    }
}
