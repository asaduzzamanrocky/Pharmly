<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editable storefront. A VERSION holds one whole look of the storefront (sections, menus, theme, SEO defaults). There is at most one
 * draft and one published version; older published versions are kept (archived) so the owner can go back to one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_versions', function (Blueprint $t) {
            $t->id();
            $t->string('status', 12)->index();                  // draft | published | archived
            $t->boolean('is_sample')->default(false);           // the starter content: sample text that must be replaced before go-live
            $t->json('theme')->nullable();                      // brand_color, accent_color, button_style, font_scale (Admin only)
            $t->json('seo')->nullable();                        // default title / description in English and Bangla (Admin only)
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->foreignId('restored_from_id')->nullable();      // the version this draft was copied from by "Restore previous"
            $t->timestamps();
        });

        Schema::create('storefront_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('version_id')->constrained('storefront_versions')->cascadeOnDelete();
            $t->string('type', 30);
            $t->unsignedSmallInteger('position');
            $t->boolean('enabled')->default(true);
            $t->json('settings');                               // validated per type (see App\Services\Storefront\SectionTypes)
            $t->timestamps();
            $t->index(['version_id', 'position']);
        });

        Schema::create('storefront_menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('version_id')->constrained('storefront_versions')->cascadeOnDelete();
            $t->string('location', 10);                         // header | footer
            $t->unsignedBigInteger('parent_id')->nullable();    // one level of nesting under a top item (two levels in all)
            $t->unsignedSmallInteger('position');
            $t->string('label_en', 80);
            $t->string('label_bn', 80)->default('');
            $t->string('url', 300);
            $t->timestamps();
            $t->index(['version_id', 'location', 'position']);
        });

        Schema::create('storefront_images', function (Blueprint $t) {
            $t->id();
            $t->string('token', 32)->unique();                  // random; part of every file name and of the public address
            $t->json('widths');
            $t->unsignedSmallInteger('width');
            $t->unsignedSmallInteger('height');
            $t->string('alt_en', 200)->default('');
            $t->string('alt_bn', 200)->default('');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_images');
        Schema::dropIfExists('storefront_menu_items');
        Schema::dropIfExists('storefront_sections');
        Schema::dropIfExists('storefront_versions');
    }
};
