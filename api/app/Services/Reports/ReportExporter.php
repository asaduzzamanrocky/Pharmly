<?php

namespace App\Services\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Turns a report (from ReportService::build) into an Excel file or a PDF. */
class ReportExporter
{
    /** Write an .xlsx file to a temporary path and return it (the caller deletes it after sending). */
    public function xlsx(array $report, string $shopName): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pfr').'.xlsx';

        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();

        $writer->addRow(Row::fromValues([$shopName], $bold));
        $writer->addRow(Row::fromValues([$report['title'].' - '.$report['subtitle']], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(array_column($report['columns'], 'label'), $bold));

        foreach ($report['rows'] as $row) {
            $writer->addRow(Row::fromValues($this->cells($report['columns'], $row), ($row['kind'] ?? null) === 'total' || ($row['kind'] ?? null) === 'subtotal' ? $bold : null));
        }
        if ($report['totals']) {
            $writer->addRow(Row::fromValues($this->cells($report['columns'], $report['totals']), $bold));
        }
        if ($report['notes']) {
            $writer->addRow(Row::fromValues([]));
            foreach ($report['notes'] as $note) {
                $writer->addRow(Row::fromValues([$note]));
            }
        }
        $writer->close();

        return $path;
    }

    /** @return array<int,string|int|float|null> numbers stay numbers so Excel can add them up */
    private function cells(array $columns, array $row): array
    {
        return array_map(function ($c) use ($row) {
            $v = $row[$c['key']] ?? null;
            if ($v === null || $v === '') {
                return null;
            }

            return match ($c['type']) {
                'money' => (float) $v,
                'int' => (int) $v,
                default => (string) $v,
            };
        }, $columns);
    }

    /** The PDF as a binary string. Money is labelled BDT (the PDF font has no taka sign). */
    public function pdf(array $report, string $shopName): string
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($report, $shopName));
        $dompdf->setPaper('A4', count($report['columns']) > 6 ? 'landscape' : 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function html(array $report, string $shopName): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $align = fn ($c) => in_array($c['type'], ['money', 'int'], true) ? 'right' : 'left';

        $head = '';
        foreach ($report['columns'] as $c) {
            $head .= '<th style="text-align:'.$align($c).'">'.$e($c['label']).'</th>';
        }

        $line = function (array $row, bool $bold = false) use ($report, $e, $align) {
            $cells = '';
            foreach ($report['columns'] as $c) {
                $v = $row[$c['key']] ?? '';
                $cells .= '<td style="text-align:'.$align($c).'">'.$e($v).'</td>';
            }

            return '<tr'.($bold ? ' class="b"' : '').'>'.$cells.'</tr>';
        };

        $body = '';
        foreach ($report['rows'] as $row) {
            $body .= $line($row, in_array($row['kind'] ?? null, ['subtotal', 'total'], true));
        }
        if ($report['totals']) {
            $body .= $line($report['totals'], true);
        }

        $notes = '';
        foreach ($report['notes'] as $n) {
            $notes .= '<p class="n">'.$e($n).'</p>';
        }

        return '<html><head><meta charset="utf-8"><style>
            body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #111; }
            h1 { font-size: 15px; margin: 0; } h2 { font-size: 11px; margin: 2px 0 8px; font-weight: normal; color: #444; }
            table { width: 100%; border-collapse: collapse; } th { background: #eee; font-size: 8.5px; }
            th, td { border-bottom: 1px solid #ccc; padding: 3px 4px; vertical-align: top; }
            tr.b td { font-weight: bold; background: #f6f6f6; } .n { color: #555; margin: 6px 0 0; font-size: 8px; }
            .f { margin-top: 10px; color: #777; font-size: 7.5px; }
        </style></head><body>
            <h1>'.$e($shopName).'</h1><h2>'.$e($report['title']).' &mdash; '.$e($report['subtitle']).' &middot; amounts in BDT</h2>
            <table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table>'.$notes.'
            <div class="f">Generated '.$e(now(config('app.shop_timezone'))->format('Y-m-d H:i')).' (Asia/Dhaka)</div>
        </body></html>';
    }
}
