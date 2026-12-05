<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Accounting\Enums\ReportExportStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\DriverSalaryLedgerService;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Accounting\Services\PartnerCapitalService;
use App\Domain\Accounting\Services\PartnerCurrentAccountService;
use App\Domain\Accounting\Services\PartyLedgerService;
use App\Domain\Accounting\Services\PaymentAccountStatementService;
use App\Domain\Accounting\Services\PumpLedgerService;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Services\RoundTripReportBuilder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Exception\FontException;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportExportService
{
    /** Account statements: `scope_id` names the record and the dates are optional. */
    public const STATEMENTS = ['party_ledger', 'pump_ledger', 'payment_account_statement', 'fastag_statement', 'driver_ledger'];

    public function __construct(
        private readonly ProfitAndLossReportService $pnl,
        private readonly FinancialStatementService $statements,
        private readonly MonthlyClosingReadinessService $readiness,
        private readonly RoundTripReportBuilder $roundTrips,
        private readonly PartyLedgerService $partyLedger,
        private readonly PumpLedgerService $pumpLedger,
        private readonly PaymentAccountStatementService $paymentStatements,
        private readonly FastagAccountService $fastag,
        private readonly ReportTableService $tables,
        private readonly PartnerCapitalService $capital,
        private readonly PartnerCurrentAccountService $current,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function request(int $companyId, array $input, User $actor): ReportExport
    {
        $format = strtolower((string) ($input['format'] ?? 'xlsx'));
        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            throw new AccountingException('Unsupported export format.', 'invalid_export_format', 422);
        }

        $reportType = (string) $input['report_type'];
        $idem = $input['idempotency_key'] ?? null;

        return DB::transaction(function () use ($companyId, $input, $actor, $format, $reportType, $idem) {
            if (is_string($idem) && $idem !== '') {
                $existing = ReportExport::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $idem)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            $export = ReportExport::query()->create([
                'company_id' => $companyId,
                'report_type' => $reportType,
                'format' => $format,
                'status' => ReportExportStatus::Processing,
                'locale' => (string) ($input['locale'] ?? 'en'),
                'from_date' => $input['from_date'] ?? null,
                'to_date' => $input['to_date'] ?? null,
                'period_code' => $input['period_code'] ?? null,
                'scope_type' => $input['scope_type'] ?? null,
                'scope_id' => $input['scope_id'] ?? null,
                'filters' => $input['filters'] ?? null,
                'disk' => 'local',
                'idempotency_key' => is_string($idem) && $idem !== '' ? $idem : null,
                'requested_by' => $actor->id,
                'expires_at' => now()->addDays(7),
            ]);

            try {
                $payload = $this->buildPayload($companyId, $export);
                if ($format === 'xlsx') {
                    $this->writeXlsx($export, $payload);
                } else {
                    $this->writePdf($export, $payload);
                }
                $export->forceFill([
                    'status' => ReportExportStatus::Ready,
                    'error_message' => null,
                ])->save();
            } catch (\Throwable $e) {
                $export->forceFill([
                    'status' => ReportExportStatus::Failed,
                    'error_message' => $e->getMessage(),
                ])->save();
                throw $e instanceof AccountingException
                    ? $e
                    : new AccountingException('Export generation failed.', 'export_failed', 500);
            }

            return $export->fresh();
        });
    }

    public function markDownloaded(ReportExport $export): ReportExport
    {
        if (! $export->isDownloadable()) {
            throw new AccountingException('Export is not available for download.', 'export_unavailable', 410);
        }

        $export->forceFill([
            'downloaded_at' => now(),
            'download_count' => ((int) $export->download_count) + 1,
        ])->save();

        return $export->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(int $companyId, ReportExport $export): array
    {
        $type = $export->report_type;
        if (str_starts_with($type, 'table_')) {
            return $this->tablePayload($companyId, $export);
        }
        if ($type === 'partner_current_statement') {
            return $this->currentPayload($companyId, $export);
        }
        if ($type === 'distribution_run') {
            return $this->distributionPayload($companyId, $export);
        }
        if ($type === 'capital_statement') {
            return $this->capitalPayload($companyId, $export);
        }
        $period = (string) ($export->period_code ?? now('Asia/Kolkata')->format('Y-m'));
        [$from, $to] = $this->pnl->periodBounds($period);
        if (in_array($type, self::STATEMENTS, true)) {
            return $this->statementPayload($companyId, $export);
        }
        $from = $export->fromDateString() ?? $from;
        $to = $export->toDateString() ?? $to;

        return match ($type) {
            'monthly_vehicle_profit' => $this->pnl->monthlyVehicle($companyId, (int) $export->scope_id, $period),
            'monthly_group_profit' => $this->pnl->monthlyGroup($companyId, (int) $export->scope_id, $period),
            'monthly_company_profit' => $this->pnl->monthlyCompany($companyId, $period),
            'annual_profit' => $this->statements->annualProfit($companyId, $from, $to),
            'annual_distribution' => $this->statements->annualDistribution($companyId, $from, $to),
            'cash_flow' => $this->statements->cashFlow($companyId, $from, $to),
            'trial_balance' => $this->statements->trialBalance($companyId, $to, $from),
            'balance_sheet' => $this->statements->balanceSheet($companyId, $to),
            'monthly_readiness' => $this->readiness->forPeriod($companyId, $period),
            'round_trip_detail' => $this->roundTripPayload($companyId, (int) $export->scope_id),
            'profit_and_loss' => $this->statements->profitAndLoss($companyId, $from, $to),
            default => throw new AccountingException('Unknown report type.', 'unknown_report_type', 422),
        };
    }

    /**
     * The same rows and totals the screen shows, with every row instead of one page.
     *
     * @return array<string, mixed>
     */
    private function tablePayload(int $companyId, ReportExport $export): array
    {
        $type = substr($export->report_type, 6);
        if (! in_array($type, ReportTableService::TYPES, true)) {
            throw new AccountingException('Unknown report type.', 'unknown_report_type', 422);
        }
        $filters = (array) $export->filters;
        $report = $this->tables->build($companyId, $type, array_filter([
            'from_date' => $export->fromDateString(),
            'to_date' => $export->toDateString(),
            'vehicle_id' => $filters['vehicle_id'] ?? null,
            'driver_id' => $filters['driver_id'] ?? null,
            'vehicle_group_id' => $filters['vehicle_group_id'] ?? null,
            'q' => $filters['q'] ?? null,
        ]));
        $locale = $export->locale;
        $word = fn (string $key): string => ReportLabels::word($key, $locale);
        $keys = array_column($report['columns'], 'key');
        $codes = array_column(array_filter($report['columns'], fn (array $c): bool => $c['kind'] === 'code'), 'key');
        $rows = array_map(fn (array $row): array => array_map(
            fn (string $k): mixed => in_array($k, $codes, true) ? $word((string) $row[$k]) : $row[$k], $keys), $report['rows']);
        $rows[] = array_fill(0, count($keys), '');
        foreach ($report['summary'] as $s) {
            $rows[] = array_pad([$word($s['key']), $s['kind'] === 'code' ? $word($s['value']) : $s['value']], count($keys), '');
        }

        return [
            'status' => $word('draft'),
            'name' => $word($type),
            'period' => $report['from_date'] === null ? $report['to_date'] : $report['from_date'].' – '.$report['to_date'],
            'headers' => array_map($word, $keys),
            'rows' => $rows,
        ];
    }

    /** @return array<string, mixed> */
    private function capitalPayload(int $companyId, ReportExport $export): array
    {
        return $this->partnerStatement($companyId, $export, $this->capital->statement($companyId, (int) $export->scope_id), 'capital_statement');
    }

    /** @return array<string, mixed> */
    private function currentPayload(int $companyId, ReportExport $export): array
    {
        return $this->partnerStatement($companyId, $export, $this->current->statement($companyId, (int) $export->scope_id), 'partner_current_statement');
    }

    /**
     * A saved calculation exactly as it was stored. Nothing is recalculated.
     *
     * @return array<string, mixed>
     */
    private function distributionPayload(int $companyId, ReportExport $export): array
    {
        $run = DistributionRun::query()->with('items')->where('company_id', $companyId)->whereKey((int) $export->scope_id)->firstOrFail();
        $names = DB::table('partners')->where('company_id', $companyId)->pluck('name', 'id');
        $word = fn (string $key): string => ReportLabels::word($key, $export->locale);
        $rows = [];
        foreach ($run->items->sortBy(['stage_sort_order', 'member_sort_order']) as $item) {
            $rows[] = [$item->stage_name, (string) ($names[$item->partner_id] ?? ''), Money::toApiString((string) $item->basis_amount),
                $item->percentage === null ? $word('equal_split') : rtrim(rtrim((string) $item->percentage, '0'), '.').'%', Money::toApiString((string) $item->amount)];
        }
        $rows[] = ['', '', '', '', ''];
        $rows[] = [$word('input_amount'), '', '', '', Money::toApiString((string) $run->input_distributable_amount)];
        foreach ((array) $run->beneficiary_totals as $total) {
            $rows[] = [$word('partner_total'), (string) ($names[$total['partner_id']] ?? ''), '', '', (string) $total['total_amount']];
        }

        return [
            'status' => $word('preview_not_posted'),
            'name' => $word('distribution_run').' · '.($run->scheme_snapshot['scheme']['name'] ?? ''),
            'period' => (string) ($run->period_label ?? $run->calculated_at?->toDateString()),
            'headers' => array_map($word, ['stage', 'partner', 'basis', 'percentage', 'amount']),
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function partnerStatement(int $companyId, ReportExport $export, array $data, string $title): array
    {
        $locale = $export->locale;
        $from = $export->fromDateString();
        $to = $export->toDateString();
        $rows = [];
        // Running balances cover all history; the dates only choose which entries are listed.
        foreach ($data['lines'] as $l) {
            if (($from !== null && $l['date'] < $from) || ($to !== null && $l['date'] > $to)) {
                continue;
            }
            $key = $l['type'] === 'contribution' ? 'contribution_entry' : $l['type'];
            $rows[] = [$l['date'], ReportLabels::word($key, $locale), $l['signed_amount'], $l['running_balance']];
        }
        $partner = (string) DB::table('partners')->where('company_id', $companyId)->where('id', $data['partner_id'])->value('name');

        return [
            'status' => 'posted',
            'name' => ReportLabels::word($title, $locale).' · '.$partner,
            'headers' => array_map(fn (string $k): string => ReportLabels::word($k, $locale), ['date', 'kind', 'amount', 'balance']),
            'rows' => $rows,
        ];
    }

    /**
     * Rows as [date, reference, in or debit, out or credit, balance].
     *
     * @return array<string, mixed>
     */
    private function statementPayload(int $companyId, ReportExport $export): array
    {
        $id = (int) $export->scope_id;
        $from = $export->fromDateString();
        $to = $export->toDateString();
        $dates = ['from' => $from, 'to' => $to];
        if ($export->report_type === 'driver_ledger') {
            return $this->driverLedgerPayload($companyId, $export);
        }
        $model = match ($export->report_type) {
            'party_ledger' => Party::withTrashed(),
            'pump_ledger' => FuelPump::withTrashed(),
            'payment_account_statement' => PaymentAccount::query(),
            default => FastagAccount::query(),
        };
        $name = (string) $model->where('company_id', $companyId)->whereKey($id)->firstOrFail()->getAttribute('name');
        $rows = [];

        if ($export->report_type === 'payment_account_statement') {
            $data = $this->paymentStatements->statement($companyId, $id, $from, $to);
            $rows[] = ['', 'OPENING', '', '', $data['opening_balance']];
            foreach ($data['lines'] as $line) {
                $rows[] = [$line['date'], $line['journal_number'], $line['debit'], $line['credit'], $line['running_balance']];
            }
        } elseif ($export->report_type === 'fastag_statement') {
            // The wallet balance runs over all history; the dates only choose which rows are shown.
            foreach ($this->fastag->statement($companyId, $id)['transactions'] as $txn) {
                if (($from !== null && $txn['date'] < $from) || ($to !== null && $txn['date'] > $to)) {
                    continue;
                }
                $out = str_starts_with((string) $txn['signed_amount'], '-');
                $rows[] = [$txn['date'], ReportLabels::word($txn['type'], $export->locale), $out ? '' : $txn['amount'], $out ? $txn['amount'] : '', $txn['running_balance']];
            }
        } else {
            $party = $export->report_type === 'party_ledger';
            $data = $party ? $this->partyLedger->statement($companyId, $id, $dates) : $this->pumpLedger->statement($companyId, $id, $dates);
            if ($party && $from !== null) {
                $rows[] = ['', 'OPENING', '', '', $data['opening_balance']];
            }
            // The same match the screen uses. Balances stay those of the whole statement.
            $needle = mb_strtolower(trim((string) (((array) $export->filters)['q'] ?? '')));
            foreach ($data['lines'] as $line) {
                if ($needle !== '' && ! str_contains(mb_strtolower($line['reference'].' '.$line['debit'].' '.$line['credit']), $needle)) {
                    continue;
                }
                $rows[] = [$line['date'], $line['reference'], $line['debit'], $line['credit'], $line['running_balance'] ?? ''];
            }
            if ($needle !== '') {
                $name .= ' · "'.$needle.'"';
            }
        }

        return ['status' => 'posted', 'name' => $name, 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    private function driverLedgerPayload(int $companyId, ReportExport $export): array
    {
        $driver = Driver::withTrashed()->where('company_id', $companyId)->whereKey((int) $export->scope_id)->firstOrFail();
        $data = app(DriverSalaryLedgerService::class)->statement($companyId, $driver->id, [
            'from' => $export->fromDateString(),
            'to' => $export->toDateString(),
            'type' => (string) (((array) $export->filters)['type'] ?? ''),
        ]);
        [$headers, $words] = match ($export->locale) {
            'hi' => [['तारीख', 'प्रविष्टि', 'अर्जित', 'निकाला', 'शेष'], ['salary' => 'वेतन', 'payment' => 'वेतन भुगतान', 'advance' => 'वेतन अग्रिम', 'opening' => 'पिछला शेष', 'month' => 'महीना']],
            'gu' => [['તારીખ', 'નોંધ', 'કમાણી', 'ઉપાડ', 'બેલેન્સ'], ['salary' => 'પગાર', 'payment' => 'પગાર ચૂકવણી', 'advance' => 'પગાર એડવાન્સ', 'opening' => 'આગળની બાકી', 'month' => 'મહિનો']],
            default => [['Date', 'Entry', 'Earned', 'Drawn', 'Balance'], ['salary' => 'Salary', 'payment' => 'Salary paid', 'advance' => 'Salary advance', 'opening' => 'Carried forward', 'month' => 'Month']],
        };
        $rows = [['', $words['opening'], '', '', $data['opening_balance']]];
        foreach ($data['lines'] as $line) {
            $rows[] = [$line['date'], trim($words[$line['type']].' '.$line['label']), $line['earned'], $line['given'], $line['balance']];
        }
        // Each month starts from what the one before it closed with.
        $rows[] = ['', '', '', '', ''];
        foreach ($data['months'] as $month) {
            $rows[] = [$month['month'], $words['month'].' · '.$words['opening'].' '.$month['opening'], $month['earned'], $month['given'], $month['closing']];
        }

        return ['status' => 'posted', 'name' => $driver->name, 'headers' => $headers, 'rows' => $rows];
    }

    /**
     * @return array<string, mixed>
     */
    private function roundTripPayload(int $companyId, int $tripId): array
    {
        $trip = Trip::query()->where('company_id', $companyId)->whereKey($tripId)->firstOrFail();

        return $this->roundTrips->build($trip);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeXlsx(ReportExport $export, array $payload): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($export->report_type, 0, 31));

        $locale = $export->locale;
        $headers = $payload['headers'] ?? $this->headersFor($export->report_type, $locale);
        $col = 1;
        foreach ($headers as $header) {
            $safe = $this->sanitizeCell((string) $header);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col).'1', $safe);
            $col++;
        }
        $sheet->freezePane('A2');

        $rows = $payload['rows'] ?? $this->flattenRows($export->report_type, $payload);
        $rowNum = 2;
        foreach ($rows as $row) {
            $col = 1;
            foreach ($row as $value) {
                $coord = Coordinate::stringFromColumnIndex($col).$rowNum;
                if (is_numeric($value) && is_string($value) && preg_match('/^-?\d+\.\d{2}$/', $value)) {
                    $sheet->setCellValue($coord, (float) $value);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0.00');
                } elseif ($value instanceof \DateTimeInterface) {
                    $sheet->setCellValue($coord, Date::PHPToExcel($value));
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
                } else {
                    $sheet->setCellValue($coord, $this->sanitizeCell($value === null ? '' : (string) $value));
                }
                $col++;
            }
            $rowNum++;
        }

        foreach (range(1, max(1, count($headers))) as $i) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(18);
        }

        $metaRow = $rowNum + 1;
        $sheet->setCellValue('A'.$metaRow, $this->sanitizeCell('Generated at'));
        $sheet->setCellValue('B'.$metaRow, now()->toIso8601String());
        $sheet->setCellValue('A'.($metaRow + 1), $this->sanitizeCell('Status'));
        $sheet->setCellValue('B'.($metaRow + 1), $this->sanitizeCell((string) ($payload['status'] ?? 'draft')));
        $sheet->setCellValue('A'.($metaRow + 2), $this->sanitizeCell('Company ID'));
        $sheet->setCellValue('B'.($metaRow + 2), (string) $export->company_id);

        $relative = sprintf(
            'company_%d/exports/%s/%s.xlsx',
            $export->company_id,
            $export->uuid,
            $export->report_type,
        );
        $full = Storage::disk('local')->path($relative);
        $dir = dirname($full);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        (new Xlsx($spreadsheet))->save($full);
        $spreadsheet->disconnectWorksheets();

        $export->forceFill([
            'storage_path' => $relative,
            'original_filename' => $export->report_type.'.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'byte_size' => filesize($full) ?: 0,
            'checksum_sha256' => hash_file('sha256', $full) ?: null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writePdf(ReportExport $export, array $payload): void
    {
        $locale = strtolower((string) ($export->locale ?? 'en'));
        $font = match ($locale) {
            'gu' => 'notosansgujarati',
            'hi' => 'notosansdevanagari',
            default => 'dejavusans',
        };
        // Statements and report tables carry their own title; the older types keep the font sample.
        $isStatement = isset($payload['name']);
        $title = $isStatement ? (string) $payload['name'] : ($this->headersFor($export->report_type, $export->locale)[0] ?? $export->report_type);
        $headers = $payload['headers'] ?? $this->headersFor($export->report_type, $export->locale);
        $rows = $payload['rows'] ?? $this->flattenRows($export->report_type, $payload);
        // FreeSerif shapes Hindi and Gujarati vowel signs correctly and also carries English and ₹,
        // whatever the language of the file. Its bold face has no Gujarati, so nothing is bold.
        if ($isStatement) {
            $font = 'freeserif';
        }
        $weight = $isStatement ? 'h1,th{font-weight:normal}' : '';
        $html = '<html><head><meta charset="UTF-8"><style>
            body{font-family:'.$font.',dejavusans,sans-serif;font-size:10pt}
            h1{font-size:14pt}
            table{width:100%;border-collapse:collapse}
            th,td{border:1px solid #ccc;padding:4px;text-align:left}
            th{background:#F1F7FD}
            .meta{color:#555;margin-bottom:12px}
            .indic{font-size:11pt;margin:8px 0}
            '.$weight.'
        </style></head><body>';
        $html .= '<h1>'.htmlspecialchars($this->sanitizeCell((string) $title), ENT_QUOTES, 'UTF-8').'</h1>';
        $html .= '<div class="meta">'.htmlspecialchars(
            ReportLabels::word('period', $locale).': '.($payload['period'] ?? $export->period_code ?? ($export->fromDateString().' – '.$export->toDateString())),
            ENT_QUOTES,
            'UTF-8',
        ).' | '.htmlspecialchars(now()->toIso8601String(), ENT_QUOTES, 'UTF-8').' | '
            .htmlspecialchars((string) ($payload['status'] ?? 'draft'), ENT_QUOTES, 'UTF-8').'</div>';

        if (! $isStatement) {
            // Indic samples for glyph/conjunct/vowel verification (not header-only).
            $html .= '<div class="indic">'.htmlspecialchars('ભાડું · ગ્રીસ ફોડાય · ટિકિટ ભાડું · માસિક નફો', ENT_QUOTES, 'UTF-8').'</div>';
            $html .= '<div class="indic">'.htmlspecialchars('भाड़ा · ड्राइवर भत्ता · मासिक लाभ · ग्रीस फोडाय', ENT_QUOTES, 'UTF-8').'</div>';
        }

        $html .= '<table><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>'.htmlspecialchars($this->sanitizeCell((string) $h), ENT_QUOTES, 'UTF-8').'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $text = $cell === null ? '' : (string) $cell;
                // A negative amount is a number, not a formula, so it keeps its plain minus sign.
                $html .= '<td>'.htmlspecialchars(is_numeric($text) ? $text : $this->sanitizeCell($text), ENT_QUOTES, 'UTF-8').'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';

        $tmp = storage_path('app/private/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0755, true);
        }

        $mpdf = $this->makeIndicMpdf($tmp, $font);
        $mpdf->SetFooter('{PAGENO}/{nbpg}');
        $mpdf->WriteHTML($html);

        $relative = sprintf(
            'company_%d/exports/%s/%s.pdf',
            $export->company_id,
            $export->uuid,
            $export->report_type,
        );
        $full = Storage::disk('local')->path($relative);
        $dir = dirname($full);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $mpdf->Output($full, Destination::FILE);

        $export->forceFill([
            'storage_path' => $relative,
            'original_filename' => $export->report_type.'.pdf',
            'mime_type' => 'application/pdf',
            'byte_size' => filesize($full) ?: 0,
            'checksum_sha256' => hash_file('sha256', $full) ?: null,
        ])->save();
    }

    /**
     * Build mPDF with Noto Indic fonts. Prefer OTL shaping; fall back if font GPOS tables unsupported.
     */
    private function makeIndicMpdf(string $tmp, string $defaultFont): Mpdf
    {
        $defaultConfig = (new ConfigVariables)->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];
        $defaultFontConfig = (new FontVariables)->getDefaults();
        $fontData = $defaultFontConfig['fontdata'];

        $withOtl = [
            'notosansgujarati' => [
                'R' => 'NotoSansGujarati-Regular.ttf',
                'useOTL' => 0xFF,
            ],
            'notosansdevanagari' => [
                'R' => 'NotoSansDevanagari-Regular.ttf',
                'useOTL' => 0xFF,
            ],
        ];
        $withoutOtl = [
            'notosansgujarati' => [
                'R' => 'NotoSansGujarati-Regular.ttf',
            ],
            'notosansdevanagari' => [
                'R' => 'NotoSansDevanagari-Regular.ttf',
            ],
        ];

        $config = [
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tmp,
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'default_font' => $defaultFont,
            // Avoid autoLangToFont — it pulls FreeSerif SIP subsets and can OOM under PHPUnit.
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ];

        try {
            return new Mpdf($config + ['fontdata' => $fontData + $withOtl]);
        } catch (FontException) {
            // Current Noto GPOS Lookup Type 5/Format 3 is unsupported by mPDF metrics; still embed glyphs.
            return new Mpdf($config + ['fontdata' => $fontData + $withoutOtl]);
        }
    }

    /**
     * Prevent formula injection from customer-entered strings.
     */
    public function sanitizeCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function headersFor(string $reportType, string $locale): array
    {
        $freight = match ($locale) {
            'gu' => 'ભાડું',
            'hi' => 'भाड़ा',
            default => 'Freight',
        };

        if (in_array($reportType, self::STATEMENTS, true)) {
            return match ($locale) {
                'gu' => ['તારીખ', 'સંદર્ભ', 'ડેબિટ', 'ક્રેડિટ', 'બેલેન્સ'],
                'hi' => ['तारीख', 'संदर्भ', 'डेबिट', 'क्रेडिट', 'शेष'],
                default => ['Date', 'Reference', 'Debit', 'Credit', 'Balance'],
            };
        }

        return match ($reportType) {
            'round_trip_detail' => ['Sequence', 'Origin', 'Destination', 'Party', $freight, 'Empty', 'Notes'],
            'trial_balance' => ['Code', 'Name', 'Classification', 'Debit', 'Credit', 'Balance'],
            'monthly_vehicle_profit', 'monthly_company_profit', 'monthly_group_profit' => [
                'Section', 'Label', 'Amount',
            ],
            'annual_profit', 'annual_distribution' => ['Period', 'Status', 'Accounting P/L', 'Notes'],
            'cash_flow' => ['Item', 'Amount'],
            'balance_sheet' => ['Section', 'Code', 'Name', 'Balance'],
            default => ['Key', 'Value'],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<list<mixed>>
     */
    private function flattenRows(string $reportType, array $payload): array
    {
        if (in_array($reportType, self::STATEMENTS, true)) {
            return $payload['rows'];
        }

        return match ($reportType) {
            'round_trip_detail' => $this->roundTripRows($payload),
            'trial_balance' => collect($payload['lines'] ?? [])->map(fn (array $l): array => [
                $l['code'], $l['name'], $l['classification'], $l['debit'], $l['credit'], $l['balance'],
            ])->all(),
            'monthly_vehicle_profit' => [
                ['Revenue', 'Recognized freight', $payload['revenue']['recognized_freight'] ?? '0.00'],
                ['Revenue', 'Total recognized', $payload['revenue']['total'] ?? '0.00'],
                ['Summary', 'Total expenses', $payload['financial_summary']['total_recognized_expenses'] ?? '0.00'],
                ['Summary', 'Accounting profit/loss', $payload['financial_summary']['accounting_profit_or_loss'] ?? '0.00'],
            ],
            'monthly_company_profit' => [
                ['Totals', 'Vehicle profit', $payload['vehicle_totals']['accounting_profit_or_loss'] ?? '0.00'],
                ['Totals', 'Unallocated profit', $payload['unallocated_company']['accounting_profit_or_loss'] ?? '0.00'],
                ['Totals', 'Posted company profit', $payload['consolidated']['posted_accounting_profit_or_loss'] ?? '0.00'],
            ],
            'monthly_group_profit' => collect($payload['vehicles'] ?? [])->map(fn (array $v): array => [
                'Vehicle', $v['registration_number'] ?? (string) $v['vehicle_id'], $v['accounting_profit_or_loss'],
            ])->all(),
            'annual_profit', 'annual_distribution' => collect($payload['months'] ?? [])->map(fn (array $m): array => [
                $m['period_code'], $m['status'], $m['accounting_profit_or_loss'], $m['finalized'] ? 'final' : 'not_final',
            ])->all(),
            'cash_flow' => [
                ['Cash movement', $payload['cash_movement'] ?? '0.00'],
                ['Bank movement', $payload['bank_movement'] ?? '0.00'],
                ['Net cash and bank', $payload['net_cash_and_bank_movement'] ?? '0.00'],
                ['Loan principal repayment', $payload['non_operating_cash_items']['loan_principal_repayment'] ?? '0.00'],
                ['FASTag recharge', $payload['non_operating_cash_items']['fastag_recharge'] ?? '0.00'],
            ],
            'balance_sheet' => collect($payload['assets'] ?? [])->map(fn (array $l): array => [
                'Asset', $l['code'], $l['name'], $l['balance'],
            ])->all(),
            default => [['payload_json', Money::toApiString('0'), json_encode($payload)]],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<list<mixed>>
     */
    private function roundTripRows(array $payload): array
    {
        $rows = [];
        foreach ($payload['freight_movements'] ?? [] as $m) {
            $rows[] = [
                $m['sequence'] ?? '',
                $m['origin'] ?? '',
                $m['destination'] ?? '',
                $m['party'] ?? '',
                $m['freight_amount'],
                ! empty($m['is_empty_travel']) ? 'yes' : 'no',
                $m['notes'] ?? '',
            ];
        }
        // Shared expenses once after freight rows.
        $rows[] = ['', '', '', 'SHARED_EXPENSE_TOTAL', $payload['totals']['total_expense_amount'] ?? '0.00', '', 'counted_once'];
        $rows[] = ['', '', '', 'KNOWN_FREIGHT', $payload['totals']['known_freight_subtotal'] ?? '0.00', '', ''];
        $rows[] = ['', '', '', 'CONTRIBUTION', $payload['totals']['contribution_amount'] ?? '0.00', '', ''];

        return $rows;
    }
}
