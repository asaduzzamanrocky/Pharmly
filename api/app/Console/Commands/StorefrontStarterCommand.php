<?php

namespace App\Console\Commands;

use App\Services\Storefront\StorefrontContent;
use Illuminate\Console\Command;

/** Makes sure the storefront has its sample starter content (home sections, menus, theme). Never overwrites anything that exists. Used by the installer / deployment steps. */
class StorefrontStarterCommand extends Command
{
    protected $signature = 'storefront:starter';

    protected $description = 'Create the sample starter storefront content if there is none (never overwrites)';

    public function handle(StorefrontContent $content): int
    {
        $content->ensure();
        $this->info($content->isSample() ? 'The storefront shows the SAMPLE starter content: edit it in the admin (Storefront) and publish it before going live.' : 'The storefront already has published content; nothing was changed.');

        return self::SUCCESS;
    }
}
