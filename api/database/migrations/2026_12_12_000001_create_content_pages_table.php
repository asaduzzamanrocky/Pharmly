<?php

use App\Services\ContentPageTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The editable content pages (About, Contact, Delivery, Returns, Privacy, Terms, Prescription policy, FAQ), seeded with clearly marked TEMPLATE texts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('title_en', 160);
            $t->string('title_bn', 160)->default('');
            $t->text('description_en');
            $t->text('description_bn')->nullable();
            $t->longText('body_en');
            $t->longText('body_bn')->nullable();
            $t->timestamp('edited_at')->nullable();                                   // null = still the seeded template
            $t->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();                                 // an Admin confirmed the text; any later edit clears it
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $now = now();
        foreach (ContentPageTemplates::all() as $slug => $page) {
            DB::table('content_pages')->insert([
                'slug' => $slug, 'title_en' => $page['title'], 'title_bn' => '', 'description_en' => $page['description'], 'description_bn' => null,
                'body_en' => $page['body'], 'body_bn' => null, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_pages');
    }
};
