<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\User;
use App\Services\BusinessSettings;
use App\Services\PosSearchService;
use Illuminate\Support\Facades\Storage;

/**
 * When a prescription is uploaded: reads the image, matches what it finds to the catalogue and flags anything unclear.
 * It never verifies a prescription and never substitutes a medicine: approving only attaches the reading to the
 * prescription as a note for the pharmacist, who always checks the original.
 *
 * It is OFF by default (setting rx_image_to_ai_enabled, Admin only), because reading means sending a patient's prescription image to the AI provider.
 */
class PrescriptionReaderAgent extends Agent
{
    public function key(): string
    {
        return 'prescription_reader';
    }

    public function label(): string
    {
        return 'Prescription reader';
    }

    public function description(): string
    {
        return 'Reads an uploaded prescription, matches the medicines to the catalogue and flags unclear items. A pharmacist always verifies.';
    }

    public function systemPrompt(): string
    {
        return 'You read a photographed or scanned medical prescription for a pharmacist. List each medicine exactly as written (name, strength, form, dose '
            .'instructions as written, quantity if given) and the doctor\'s name if visible. If anything is hard to read, put it in "unclear" instead of guessing. '
            .'Do not give medical advice, do not suggest substitutes, do not say whether the prescription is valid. Answer ONLY with JSON: '
            .'{"doctor": string|null, "medicines": [{"text": string, "strength": string|null, "instructions": string|null}], "unclear": [string]}.';
    }

    public function approverRoles(): array
    {
        return ['Admin', 'Pharmacist'];
    }

    /** Triggered with the prescription id. */
    public function read(int $prescriptionId): void
    {
        // Off until an Admin switches it on in Settings > Business: reading sends a patient's prescription image to the AI provider.
        if (app(BusinessSettings::class)->all()['rx_image_to_ai_enabled'] !== '1') {
            return;
        }

        $rx = Prescription::find($prescriptionId);
        if (! $rx || $rx->status !== 'pending' || ! Storage::disk('local')->exists($rx->image_path)) {
            return;
        }

        $reading = config('agents.driver') === 'live' ? $this->readWithModel($rx) : [
            'doctor' => null, 'medicines' => [],
            'unclear' => ['Automatic reading is not available with the fake model. Please read the prescription yourself.'],
        ];

        $matched = [];
        $display = [];
        foreach ($reading['medicines'] as $line) {
            $text = trim(($line['text'] ?? '').' '.($line['strength'] ?? ''));
            $found = $text === '' ? [] : array_slice(app(PosSearchService::class)->search($text, 3), 0, 3);
            $matches = array_map(fn ($m) => [
                'id' => $m['id'], 'name' => trim($m['name'].' '.($m['strength'] ?? '')), 'in_stock' => $m['in_stock'],
                'requires_prescription' => $m['requires_prescription'], 'is_controlled' => $m['is_controlled'],
            ], $found);
            $matched[] = ['written' => $line, 'matches' => $matches];
            $display[] = "Written: \"{$text}\"".(($line['instructions'] ?? null) ? " ({$line['instructions']})" : '').' -> '
                .($matches ? implode(' / ', array_map(fn ($m) => $m['name'].($m['is_controlled'] ? ' [controlled]' : '').($m['in_stock'] ? '' : ' [out of stock]'), $matches)) : 'no match in the catalogue');
        }
        foreach ($reading['unclear'] as $u) {
            $display[] = "UNCLEAR: $u";
        }
        $display[] = 'Check all of this against the original. Approving only saves this reading on the prescription; it does not verify it.';

        $this->tasks->propose($this->key(), 'attach_reading', "Reading of prescription #{$rx->id}",
            $this->runner->ask($this, 'Say in one plain sentence that a suggested reading of this prescription is ready for the pharmacist to check, and mention if parts were unclear. Unclear parts: '.(implode('; ', $reading['unclear']) ?: 'none').'.'),
            ['prescription_id' => $rx->id, 'reading' => ['doctor' => $reading['doctor'], 'medicines' => $matched, 'unclear' => $reading['unclear']], 'display' => $display],
            ['prescription_id' => $rx->id], $rx, "rx:{$rx->id}");
    }

    /** @return array{doctor:?string,medicines:array<int,array<string,mixed>>,unclear:array<int,string>} */
    private function readWithModel(Prescription $rx): array
    {
        $data = base64_encode((string) Storage::disk('local')->get($rx->image_path));
        $isPdf = $rx->mime === 'application/pdf';
        $block = $isPdf
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $rx->mime, 'data' => $data]];

        $text = $this->runner->converse($this, [['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => 'Read this prescription.']]]])['text'];

        $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/s', '', $text), true);
        if (! is_array($json)) {
            return ['doctor' => null, 'medicines' => [], 'unclear' => ['The model did not return a readable answer. Please read the prescription yourself.']];
        }

        return [
            'doctor' => is_string($json['doctor'] ?? null) ? $json['doctor'] : null,
            'medicines' => array_values(array_filter((array) ($json['medicines'] ?? []), 'is_array')),
            'unclear' => array_values(array_map('strval', (array) ($json['unclear'] ?? []))),
        ];
    }

    public function execute(AgentTask $task, User $by): array
    {
        $rx = Prescription::findOrFail($task->proposal['prescription_id']);
        $rx->update(['agent_reading' => $task->proposal['reading'] + ['approved_by' => $by->name, 'approved_at' => now()->toIso8601String()]]);

        return ['saved_on_prescription' => $rx->id, 'verified' => false];
    }
}
