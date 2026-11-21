<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\ControlledList;
use App\Services\Directory\DirectorySettings;
use App\Services\Directory\InterimScreen;
use App\Services\Directory\MedicineDirectory;
use App\Services\Storefront\BrandImages;
use App\Services\Storefront\StorefrontRevalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * /api/directory/settings (Admin only): the directory switches and texts, the three states as plain data (directory visibility, ordering gate,
 * controlled list), and the counts. Every change is audited with who, old and new.
 */
class DirectoryAdminController extends Controller
{
    public function __construct(private DirectorySettings $settings, private MedicineDirectory $directory, private ControlledList $controlled, private InterimScreen $screen) {}

    private function admin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin manages the Medicine directory.');
    }

    /** @return array<string,mixed> */
    private function payload(): array
    {
        $status = $this->controlled->status();

        return [
            'settings' => $this->settings->forAdmin(),
            'counts' => $this->directory->counts(),
            'states' => [
                'directory' => ['enabled' => $this->settings->enabled(), 'verified' => $this->settings->verified(), 'interim_info_only' => $this->settings->interimInfoOnly(), 'show_prices' => $this->settings->showPrices()],
                'ordering_gate' => ['active' => $this->controlled->gateActive(), 'held' => $this->controlled->heldCount()],
                'controlled_list' => ['official_loaded' => $status['official_loaded'], 'entries' => $status['entries'], 'official_entries' => $status['official_entries']],
            ],
            'interim_screen' => $this->screen->info(),
        ];
    }

    /** GET /api/directory/settings */
    public function show(Request $request): JsonResponse
    {
        $this->admin($request);

        return response()->json($this->payload());
    }

    /** PUT /api/directory/settings */
    public function update(Request $request): JsonResponse
    {
        $this->admin($request);

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'show_prices' => ['sometimes', 'boolean'],
            'verified' => ['sometimes', 'boolean'],
            'interim_info_only' => ['sometimes', 'boolean'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:80'], 'title_bn' => ['sometimes', 'nullable', 'string', 'max:80'],
            'intro_en' => ['sometimes', 'nullable', 'string', 'max:600'], 'intro_bn' => ['sometimes', 'nullable', 'string', 'max:600'],
            'disclaimer_en' => ['sometimes', 'nullable', 'string', 'max:600'], 'disclaimer_bn' => ['sometimes', 'nullable', 'string', 'max:600'],
            'hero_image' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sections' => ['sometimes', 'array'],
            'sections.*' => ['boolean'],
        ]);

        if (! empty($data['hero_image']) && ! app(BrandImages::class)->has($data['hero_image'])) {
            throw ValidationException::withMessages(['hero_image' => 'Choose a picture from the brand library.']);
        }
        if (array_key_exists('sections', $data)) {
            $unknown = array_diff(array_keys($data['sections']), DirectorySettings::SECTIONS);
            if ($unknown) {
                throw ValidationException::withMessages(['sections' => 'Unknown section: '.implode(', ', $unknown)]);
            }
        }

        DB::transaction(function () use ($data, $request) {
            [$before, $after] = $this->settings->save($data);
            $changes = AuditLogger::changes($before, $after);
            if ($changes) {
                $row = app(AuditLogger::class)->record('directory.settings.changed', $request->user(), null, 'Medicine directory settings changed: '.implode(', ', array_keys($changes)), ['changes' => $changes]);
                if ($row === null) {
                    throw new \RuntimeException('The audit log could not be written, so the directory settings were not changed.');
                }
            }
        });

        // best effort: the storefront drops its cached directory pages at once (it refreshes by itself within 10 seconds anyway)
        app(StorefrontRevalidator::class)->ping();

        return response()->json($this->payload());
    }
}
