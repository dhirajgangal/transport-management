<?php

namespace App\Domain\SaaS\Services;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

final class PlatformReportExporter
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function download(array $report, string $format): Response
    {
        $filename = 'platform-report-'.$report['period']['from'].'-'.$report['period']['to'];
        if ($format === 'xlsx') {
            return response($this->xlsx($report), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.xlsx"',
            ]);
        }

        return response($this->pdf($report), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function xlsx(array $report): string
    {
        $book = new Spreadsheet;
        $summary = $book->getActiveSheet();
        $summary->setTitle('Summary');
        $summary->fromArray([
            ['Period', $report['period']['from'], $report['period']['to']],
            ['Companies', $report['companies']['total'] ?? 0],
            ['New companies', $report['companies']['new_in_period'] ?? 0],
            ['Active subscriptions', $report['subscriptions']['active'] ?? 0],
            ['Trial', $report['subscriptions']['trial'] ?? 0],
            ['Expired', $report['subscriptions']['expired'] ?? 0],
            ['Cancelled', $report['subscriptions']['cancelled'] ?? 0],
            ['Vehicles', $report['operations']['fleet']['vehicles'] ?? 0],
            ['Drivers', $report['operations']['fleet']['drivers'] ?? 0],
        ]);
        $this->sheet($book, 'Growth', ['Month', 'Companies'], array_map(
            fn (array $point): array => [$point['month'], $point['count']],
            $report['company_growth']['points'] ?? [],
        ));
        $this->sheet($book, 'MRR', ['Currency', 'Amount'], array_map(
            fn (array $row): array => [$row['currency'], $row['amount']],
            $report['revenue']['contracted_mrr'] ?? [],
        ));
        $this->sheet($book, 'Outstanding', ['Currency', 'Amount'], array_map(
            fn (array $row): array => [$row['currency'], $row['amount']],
            $report['revenue']['outstanding_invoices'] ?? [],
        ));
        $this->sheet($book, 'Plans', ['Plan', 'Subscriptions', 'Active', 'Vehicles', 'Drivers', 'Users'], array_map(
            fn (array $plan): array => [
                $plan['plan_name'], $plan['subscriptions'], $plan['active'],
                $plan['usage']['vehicles'], $plan['usage']['drivers'], $plan['usage']['users'],
            ],
            $report['plans'] ?? [],
        ));
        $this->sheet($book, 'Expirations', ['Company', 'Plan', 'Kind', 'Ends'], array_map(
            fn (array $row): array => [$row['company_name'], $row['plan_name'], $row['kind'], $row['ends_at']],
            $report['upcoming_period_expirations']['rows'] ?? [],
        ));
        $this->sheet($book, 'Trips', ['Status', 'Count'], array_map(
            fn (array $row): array => [$row['status'], $row['count']],
            $report['operations']['trips'] ?? [],
        ));
        $this->sheet($book, 'Support', ['Status', 'Count'], array_map(
            fn (array $row): array => [$row['status'], $row['count']],
            $report['operations']['support'] ?? [],
        ));
        $writer = new Xlsx($book);
        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     * @param  list<string>  $header
     */
    private function sheet(Spreadsheet $book, string $title, array $header, array $rows): void
    {
        $sheet = $book->createSheet();
        $sheet->setTitle($title);
        $sheet->fromArray(array_merge([$header], $rows));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function pdf(array $report): string
    {
        $line = fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES);
        $money = fn (array $rows): string => $rows === [] ? '0.00' : implode(', ', array_map(
            fn (array $row): string => $line($row['currency']).' '.$line($row['amount']),
            $rows,
        ));
        $html = '<h1>Platform report</h1>'
            .'<p>'.$line($report['period']['from']).' to '.$line($report['period']['to']).'</p>'
            .'<p>Companies '.$line($report['companies']['total'] ?? 0).' · New '.$line($report['companies']['new_in_period'] ?? 0).'</p>'
            .'<p>Active '.$line($report['subscriptions']['active'] ?? 0).' · Trial '.$line($report['subscriptions']['trial'] ?? 0)
            .' · Expired '.$line($report['subscriptions']['expired'] ?? 0).' · Cancelled '.$line($report['subscriptions']['cancelled'] ?? 0).'</p>'
            .'<p>Contracted MRR '.$money($report['revenue']['contracted_mrr'] ?? []).'</p>'
            .'<p>Outstanding '.$money($report['revenue']['outstanding_invoices'] ?? []).'</p>'
            .'<p>Vehicles '.$line($report['operations']['fleet']['vehicles'] ?? 0).' · Drivers '.$line($report['operations']['fleet']['drivers'] ?? 0).'</p>'
            .'<p>SaaS billing only. Tenant ledgers are not included.</p>';
        $tmp = storage_path('app/private/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0755, true);
        }
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp]);
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
