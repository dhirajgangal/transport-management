<?php

namespace App\Domain\Accounting\Services\Reporting;

use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fleet\Models\VehicleGroupMember;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Services\TripContributionService;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One shape for every report so the screen and the exported file show the same figures.
 * Trip contribution (operational), recognized income and recorded P&L are separate keys and
 * are never added together. Read only: nothing here recognizes revenue or posts a journal.
 */
final class ReportTableService
{
    public const TYPES = ['trips', 'vehicles', 'groups', 'profit_loss', 'annual', 'diesel', 'expenses',
        'driver_pay', 'cash_flow', 'trial_balance', 'balance_sheet', 'partners', 'investments', 'profit_sharing'];

    /** These name partners and their money, so they also need capital access. */
    public const PARTNER_TYPES = ['partners', 'investments', 'profit_sharing'];

    public const RULES = [
        'from_date' => ['nullable', 'date_format:Y-m-d'],
        'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        'vehicle_id' => ['nullable', 'integer'],
        'driver_id' => ['nullable', 'integer'],
        'vehicle_group_id' => ['nullable', 'integer'],
        'q' => ['nullable', 'string', 'max:100'],
    ];

    public function __construct(
        private readonly JournalLedgerQuery $ledger,
        private readonly FinancialStatementService $statements,
        private readonly TripContributionService $contribution,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(int $companyId, string $type, array $filters): array
    {
        $today = BusinessDate::now($companyId);
        $to = (string) ($filters['to_date'] ?? $today->toDateString());
        // The year view defaults to the Indian April–March year; other reports to this month.
        $defaultFrom = $type === 'annual'
            ? CarbonImmutable::parse($to)->subMonthsNoOverflow(3)->startOfYear()->addMonths(3)
            : CarbonImmutable::parse($to)->startOfMonth();
        $from = (string) ($filters['from_date'] ?? $defaultFrom->toDateString());

        $report = match ($type) {
            'trips' => $this->trips($companyId, $from, $to, $filters),
            'vehicles' => $this->vehicles($companyId, $from, $to, $filters),
            'groups' => $this->groups($companyId, $from, $to, $filters),
            'profit_loss' => $this->profitLoss($companyId, $from, $to, $filters),
            'annual' => $this->annual($companyId, $from, $to),
            'diesel' => $this->diesel($companyId, $from, $to, $filters),
            'expenses' => $this->expenses($companyId, $from, $to, $filters),
            'driver_pay' => $this->driverPay($companyId, $from, $to, $filters),
            'cash_flow' => $this->cashFlow($companyId, $from, $to),
            'trial_balance' => $this->trialBalance($companyId, $from, $to),
            'partners' => $this->partners($companyId, $to, $filters),
            'investments' => $this->investments($companyId, $to, $filters),
            'profit_sharing' => $this->profitSharing($companyId, $to, $filters),
            default => $this->balanceSheet($companyId, $to),
        };

        return ['type' => $type, 'from_date' => in_array($type, ['balance_sheet', ...self::PARTNER_TYPES], true) ? null : $from, 'to_date' => $to, 'status' => 'draft'] + $report;
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function trips(int $companyId, string $from, string $to, array $f): array
    {
        $rows = $this->search($this->tripRows($companyId, $from, $to, $f), $f);

        return [
            'columns' => $this->columns('date:date trip:text vehicle:text driver:text freight:money trip_cost:money contribution:money missing_freight:number'),
            'rows' => $rows,
            'summary' => [
                $this->count('trips', $rows),
                $this->total('freight', $rows),
                $this->total('trip_cost', $rows),
                $this->total('contribution', $rows),
                ['key' => 'missing_freight', 'kind' => 'number', 'value' => (string) array_sum(array_column($rows, 'missing_freight'))],
            ],
            'chart' => $this->chart($rows, 'trip', 'contribution'),
            'notes' => ['contribution_not_profit', 'advances_not_expense', 'shared_once'],
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return list<array<string, mixed>>
     */
    private function tripRows(int $companyId, string $from, string $to, array $f): array
    {
        return Trip::query()->where('company_id', $companyId)
            // A trip with no planned date is placed on the day it was created, never left out.
            ->whereRaw('COALESCE(planned_start_date, DATE(created_at)) between ? and ?', [$from, $to])
            ->where('status', '!=', 'cancelled')
            ->when($f['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($f['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->orderByRaw('COALESCE(planned_start_date, DATE(created_at))')->orderBy('id')->get()
            ->map(function (Trip $trip): array {
                $c = $this->contribution->preview($trip);

                return [
                    'date' => DateValue::toDateString($trip->planned_start_date ?? $trip->created_at),
                    'trip' => (string) $trip->trip_number,
                    'vehicle' => (string) $trip->vehicle_registration_snapshot,
                    'vehicle_id' => $trip->vehicle_id,
                    'driver' => (string) $trip->driver_name_snapshot,
                    'freight' => $c['known_freight_subtotal'],
                    'trip_cost' => $c['total_expense_amount'],
                    'contribution' => $c['contribution_amount'],
                    'missing_freight' => $c['missing_freight_count'],
                ];
            })->all();
    }

    /**
     * Per vehicle: operational contribution from trips beside income and expenses posted in the books.
     *
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function vehicles(int $companyId, string $from, string $to, array $f, ?array $only = null): array
    {
        $trips = collect($this->tripRows($companyId, $from, $to, ['vehicle_id' => $f['vehicle_id'] ?? null]))->groupBy('vehicle_id');
        $books = $this->ledger->movements($companyId, $from, $to, isset($f['vehicle_id']) ? (int) $f['vehicle_id'] : null, false)->groupBy('vehicle_id');
        $names = DB::table('vehicles')->where('company_id', $companyId)->pluck('registration_number', 'id');
        $rows = [];
        foreach ($names as $id => $name) {
            if (($only !== null && ! in_array((int) $id, $only, true)) || (! empty($f['vehicle_id']) && (int) $f['vehicle_id'] !== (int) $id)) {
                continue;
            }
            if (! $trips->has($id) && ! $books->has($id)) {
                continue;
            }
            [$income, $expense] = $this->incomeAndExpense($books->get($id, collect()));
            $mine = $trips->get($id, collect())->all();
            $rows[] = [
                'vehicle' => (string) $name,
                'vehicle_id' => (int) $id,
                'trips' => count($mine),
                'freight' => $this->sum($mine, 'freight'),
                'trip_cost' => $this->sum($mine, 'trip_cost'),
                'contribution' => $this->sum($mine, 'contribution'),
                'income' => $income,
                'expense' => $expense,
                'profit' => Money::subtract($income, $expense),
            ];
        }
        $rows = $this->search($rows, $f);
        $summary = [$this->total('contribution', $rows), $this->total('income', $rows), $this->total('expense', $rows), $this->total('profit', $rows)];
        $notes = ['contribution_not_profit', 'recognized_only', 'advances_not_expense'];
        // Only the unfiltered view can be compared with the company's books.
        if ($only === null && empty($f['vehicle_id']) && trim((string) ($f['q'] ?? '')) === '') {
            $summary = [...$summary, ...$this->booksSummary($companyId, $from, $to)];
            $notes[] = 'company_once';
        }

        return [
            'columns' => $this->columns('vehicle:text trips:number freight:money trip_cost:money contribution:money income:money expense:money profit:money'),
            'rows' => $rows,
            'summary' => $summary,
            'chart' => $this->chart($rows, 'vehicle', 'contribution'),
            'notes' => $notes,
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function groups(int $companyId, string $from, string $to, array $f): array
    {
        $rows = [];
        $groups = VehicleGroup::query()->where('company_id', $companyId)
            ->when($f['vehicle_group_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('name')->get();
        foreach ($groups as $group) {
            $members = VehicleGroupMember::query()->where('company_id', $companyId)->where('vehicle_group_id', $group->id)
                ->whereDate('effective_from', '<=', $to)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                ->pluck('vehicle_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
            $mine = $this->vehicles($companyId, $from, $to, [], $members)['rows'];
            $rows[] = [
                'group' => (string) $group->name,
                'vehicles' => count($members),
                'trips' => array_sum(array_column($mine, 'trips')),
                'contribution' => $this->sum($mine, 'contribution'),
                'income' => $this->sum($mine, 'income'),
                'expense' => $this->sum($mine, 'expense'),
                'profit' => $this->sum($mine, 'profit'),
            ];
        }
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('group:text vehicles:number trips:number contribution:money income:money expense:money profit:money'),
            'rows' => $rows,
            // No grand total: a vehicle can belong to more than one group.
            'summary' => [$this->count('groups', $rows), ...$this->booksSummary($companyId, $from, $to)],
            'chart' => $this->chart($rows, 'group', 'contribution'),
            'notes' => ['contribution_not_profit', 'groups_may_overlap', 'company_once'],
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function profitLoss(int $companyId, string $from, string $to, array $f): array
    {
        $pl = $this->statements->profitAndLoss($companyId, $from, $to);
        $rows = [];
        foreach (['income' => $pl['income_lines'], 'expense' => $pl['expense_lines']] as $section => $lines) {
            foreach ($lines as $line) {
                $rows[] = ['section' => $section, 'code' => $line['code'], 'account' => $line['name'], 'amount' => $line['balance']];
            }
        }
        $trips = $this->tripRows($companyId, $from, $to, []);

        return [
            'columns' => $this->columns('section:code code:text account:text amount:money'),
            'rows' => $this->search($rows, $f),
            'summary' => [
                ['key' => 'contribution', 'kind' => 'money', 'value' => $this->sum($trips, 'contribution')],
                ['key' => 'income', 'kind' => 'money', 'value' => $pl['total_income']],
                ['key' => 'expense', 'kind' => 'money', 'value' => $pl['total_expenses']],
                ['key' => 'profit', 'kind' => 'money', 'value' => $pl['accounting_profit_or_loss']],
            ],
            'chart' => $this->chart($rows, 'account', 'amount'),
            'notes' => ['contribution_not_profit', 'recognized_only', 'not_final', 'principal_recharge_not_expense'],
        ];
    }

    /** @return array<string, mixed> */
    private function annual(int $companyId, string $from, string $to): array
    {
        $rows = array_map(function (array $m) use ($companyId): array {
            $start = CarbonImmutable::createFromFormat('Y-m-d', $m['period_code'].'-01');
            $pl = $this->statements->profitAndLoss($companyId, $start->toDateString(), $start->endOfMonth()->toDateString());

            return [
                'month' => $m['period_code'],
                'income' => $pl['total_income'],
                'expense' => $pl['total_expenses'],
                'profit' => $pl['accounting_profit_or_loss'],
                'state' => 'not_final',
            ];
        }, $this->statements->annualProfit($companyId, $from, $to)['months']);

        return [
            'columns' => $this->columns('month:text income:money expense:money profit:money state:code'),
            'rows' => $rows,
            'summary' => [$this->total('income', $rows), $this->total('expense', $rows), $this->total('profit', $rows)],
            'chart' => $this->chart($rows, 'month', 'profit', false),
            'notes' => ['recognized_only', 'not_final'],
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function diesel(int $companyId, string $from, string $to, array $f): array
    {
        $vehicles = DB::table('vehicles')->where('company_id', $companyId)->pluck('registration_number', 'id');
        $pumps = DB::table('fuel_pumps')->where('company_id', $companyId)->pluck('name', 'id');
        $trips = DB::table('trips')->where('company_id', $companyId)->pluck('trip_number', 'id');
        $rows = DieselEntry::query()->where('company_id', $companyId)
            ->whereDate('filled_on', '>=', $from)->whereDate('filled_on', '<=', $to)
            ->when($f['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($f['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->orderBy('filled_on')->orderBy('id')->get()
            ->map(fn (DieselEntry $d): array => [
                'date' => DateValue::toDateString($d->filled_on),
                'vehicle' => (string) ($vehicles[$d->vehicle_id] ?? ''),
                'trip' => (string) ($trips[$d->trip_id] ?? ''),
                'pump' => (string) ($pumps[$d->fuel_pump_id] ?? ''),
                'payment' => EnumValue::toString($d->payment_mode) ?? '',
                'litres' => (string) $d->litres,
                'rate' => (string) $d->rate_per_litre,
                'amount' => Money::toApiString($d->amount ?? '0'),
            ])->all();
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('date:date vehicle:text trip:text pump:text payment:code litres:number rate:number amount:money'),
            'rows' => $rows,
            'summary' => [
                $this->count('entries', $rows),
                ['key' => 'litres', 'kind' => 'number', 'value' => number_format(array_sum(array_map('floatval', array_column($rows, 'litres'))), 3, '.', '')],
                $this->total('amount', $rows),
            ],
            'chart' => $this->chart($rows, 'vehicle', 'amount'),
            'notes' => ['purchases_not_payments'],
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function expenses(int $companyId, string $from, string $to, array $f): array
    {
        $categories = DB::table('expense_categories')->pluck('name', 'id');
        $trips = Trip::query()->where('company_id', $companyId)->get(['id', 'trip_number', 'vehicle_id', 'driver_id', 'vehicle_registration_snapshot'])->keyBy('id');
        $rows = TripExpense::query()->where('company_id', $companyId)
            ->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)
            ->orderBy('expense_date')->orderBy('id')->get()
            ->filter(fn (TripExpense $e): bool => (empty($f['vehicle_id']) || (int) $trips[$e->trip_id]?->vehicle_id === (int) $f['vehicle_id'])
                && (empty($f['driver_id']) || (int) $trips[$e->trip_id]?->driver_id === (int) $f['driver_id']))
            ->map(fn (TripExpense $e): array => [
                'date' => DateValue::toDateString($e->expense_date),
                'trip' => (string) ($trips[$e->trip_id]?->trip_number),
                'vehicle' => (string) ($trips[$e->trip_id]?->vehicle_registration_snapshot),
                'category' => (string) ($e->expense_name ?: ($categories[$e->expense_category_id] ?? '')),
                'state' => EnumValue::toString($e->approval_status) ?? '',
                'amount' => Money::toApiString($e->amount ?? '0'),
            ])->values()->all();
        // A driver filter means trip costs only: other costs carry no driver.
        if (empty($f['driver_id'])) {
            $rows = [...$rows, ...$this->nonTripCosts($companyId, $from, $to, $f)];
            usort($rows, fn (array $a, array $b): int => $a['date'] <=> $b['date']);
        }
        $rows = $this->search($rows, $f);
        $by = fn (string $state): array => array_values(array_filter($rows, fn (array $r): bool => $r['state'] === $state));

        return [
            'columns' => $this->columns('date:date trip:text vehicle:text category:text state:code amount:money'),
            'rows' => $rows,
            'summary' => [
                ['key' => 'approved', 'kind' => 'money', 'value' => $this->sum($by('approved'), 'amount')],
                ['key' => 'pending', 'kind' => 'money', 'value' => $this->sum($by('pending'), 'amount')],
                ['key' => 'rejected', 'kind' => 'money', 'value' => $this->sum($by('rejected'), 'amount')],
                ['key' => 'vehicle_not_in_books', 'kind' => 'money', 'value' => $this->sum($by('not_in_books'), 'amount')],
                ['key' => 'non_trip_in_books', 'kind' => 'money', 'value' => $this->sum($by('in_books'), 'amount')],
                ['key' => 'unallocated_in_books', 'kind' => 'money', 'value' => $this->sum(array_values(array_filter($by('in_books'), fn (array $r): bool => $r['vehicle'] === '')), 'amount')],
            ],
            'chart' => $this->chart($by('approved'), 'category', 'amount'),
            'notes' => ['costs_not_added', 'advances_not_expense'],
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function driverPay(int $companyId, string $from, string $to, array $f): array
    {
        $drivers = DB::table('drivers')->where('company_id', $companyId)->pluck('name', 'id');
        $rows = DriverCompensationEntry::query()->where('company_id', $companyId)
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->when($f['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->get()->map(fn (DriverCompensationEntry $e): array => [
                'date' => DateValue::toDateString($e->entry_date),
                'driver' => (string) ($drivers[$e->driver_id] ?? ''),
                'kind' => EnumValue::toString($e->compensation_type_snapshot) ?? '',
                'state' => EnumValue::toString($e->posting_status) ?? '',
                'amount' => Money::toApiString($e->amount ?? '0'),
                'paid' => Money::toApiString($e->paid_amount ?? '0'),
            ])->all();
        // Salary periods are listed by their end date.
        foreach (DB::table('driver_salary_records')->where('company_id', $companyId)->whereNull('deleted_at')
            ->whereDate('period_end', '>=', $from)->whereDate('period_end', '<=', $to)
            ->when($f['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))->get() as $s) {
            $rows[] = [
                'date' => substr((string) $s->period_end, 0, 10),
                'driver' => (string) ($drivers[$s->driver_id] ?? ''),
                'kind' => 'salary',
                'state' => (string) $s->status,
                'amount' => Money::toApiString((string) $s->payable_amount),
                // Settled: cash paid plus salary advance set off, so unpaid matches what is still due.
                'paid' => Money::add((string) $s->paid_amount, (string) $s->advance_allocated_amount),
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['driver']] <=> [$b['date'], $b['driver']]);
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('date:date driver:text kind:code state:code amount:money paid:money'),
            'rows' => $rows,
            'summary' => [
                $this->total('amount', $rows),
                $this->total('paid', $rows),
                ['key' => 'unpaid', 'kind' => 'money', 'value' => Money::subtract($this->sum($rows, 'amount'), $this->sum($rows, 'paid'))],
            ],
            'chart' => $this->chart($rows, 'driver', 'amount'),
            'notes' => ['advances_not_salary'],
        ];
    }

    /** @return array<string, mixed> */
    private function cashFlow(int $companyId, string $from, string $to): array
    {
        $flow = $this->statements->cashFlow($companyId, $from, $to);
        $ids = DB::table('accounts')->where('company_id', $companyId)->whereIn('code', ['1000', '1010'])->pluck('id');
        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.company_id', $companyId)->where('e.status', 'posted')->whereIn('l.account_id', $ids)
            ->whereDate('e.accounting_date', '>=', $from)->whereDate('e.accounting_date', '<=', $to)
            ->orderBy('e.accounting_date')->orderBy('e.id')
            ->get(['e.accounting_date', 'e.journal_number', 'e.description', 'l.debit', 'l.credit'])
            ->map(fn (object $r): array => [
                'date' => substr((string) $r->accounting_date, 0, 10),
                'reference' => (string) $r->journal_number,
                'details' => (string) $r->description,
                'money_in' => Money::toApiString((string) $r->debit),
                'money_out' => Money::toApiString((string) $r->credit),
            ])->all();
        $money = fn (string $key, string $value): array => ['key' => $key, 'kind' => 'money', 'value' => $value];

        return [
            'columns' => $this->columns('date:date reference:text details:text money_in:money money_out:money'),
            'rows' => $rows,
            'summary' => [
                $money('cash_movement', $flow['cash_movement']),
                $money('bank_movement', $flow['bank_movement']),
                $money('net_movement', $flow['net_cash_and_bank_movement']),
                $money('loan_principal', $flow['non_operating_cash_items']['loan_principal_repayment']),
                $money('fastag_recharge', $flow['non_operating_cash_items']['fastag_recharge']),
            ],
            'chart' => [
                ['label' => 'money_in', 'value' => $this->sum($rows, 'money_in')],
                ['label' => 'money_out', 'value' => $this->sum($rows, 'money_out')],
            ],
            'notes' => ['cash_not_profit', 'principal_recharge_not_expense'],
        ];
    }

    /** @return array<string, mixed> */
    private function trialBalance(int $companyId, string $from, string $to): array
    {
        $tb = $this->ledger->trialBalance($companyId, $to, $from);
        $rows = array_map(fn (array $l): array => [
            'code' => $l['code'], 'account' => $l['name'], 'section' => $l['classification'],
            'debit' => $l['debit'], 'credit' => $l['credit'], 'balance' => $l['balance'],
        ], $tb['lines']);

        return [
            'columns' => $this->columns('code:text account:text section:code debit:money credit:money balance:money'),
            'rows' => $rows,
            'summary' => [
                ['key' => 'debit', 'kind' => 'money', 'value' => $tb['total_debit']],
                ['key' => 'credit', 'kind' => 'money', 'value' => $tb['total_credit']],
                ['key' => 'balanced', 'kind' => 'code', 'value' => $tb['balanced'] ? 'yes' : 'no'],
            ],
            'chart' => [],
            'notes' => ['not_final'],
        ];
    }

    /** @return array<string, mixed> */
    private function balanceSheet(int $companyId, string $asOf): array
    {
        $sheet = $this->statements->balanceSheet($companyId, $asOf);
        $rows = [];
        foreach (['asset' => $sheet['assets'], 'liability' => $sheet['liabilities'], 'equity' => $sheet['equity']] as $section => $lines) {
            foreach ($lines as $l) {
                $rows[] = ['section' => $section, 'code' => $l['code'], 'account' => $l['name'], 'balance' => $l['balance']];
            }
        }
        $t = $sheet['totals'];
        $money = fn (string $key, string $value): array => ['key' => $key, 'kind' => 'money', 'value' => $value];

        return [
            'columns' => $this->columns('section:code code:text account:text balance:money'),
            'rows' => $rows,
            'summary' => [
                $money('assets', $t['assets']),
                $money('liabilities', $t['liabilities']),
                $money('equity', $t['equity']),
                $money('unclosed_profit', $t['period_pl_included_in_equity_presentation']),
                ['key' => 'balanced', 'kind' => 'code', 'value' => $t['equation_holds'] ? 'yes' : 'no'],
            ],
            'chart' => [
                ['label' => 'assets', 'value' => $t['assets']],
                ['label' => 'liabilities', 'value' => $t['liabilities']],
                ['label' => 'equity', 'value' => $t['equity_including_pl']],
            ],
            'notes' => ['not_statutory', 'not_final'],
        ];
    }

    /**
     * Costs that belong to no trip: vehicle expense records, and expenses posted in the books.
     * The two are listed apart and never added together.
     *
     * @param  array<string, mixed>  $f
     * @return list<array<string, mixed>>
     */
    private function nonTripCosts(int $companyId, string $from, string $to, array $f): array
    {
        $vehicles = DB::table('vehicles')->where('company_id', $companyId)->pluck('registration_number', 'id');
        $vehicleId = $f['vehicle_id'] ?? null;
        $row = fn (string $date, mixed $vehicle, string $category, string $state, string $amount): array => [
            'date' => substr($date, 0, 10), 'trip' => '', 'vehicle' => (string) ($vehicles[$vehicle] ?? ''),
            'category' => $category, 'state' => $state, 'amount' => Money::toApiString($amount),
        ];
        $records = DB::table('vehicle_expenses as v')->join('expense_categories as c', 'c.id', '=', 'v.expense_category_id')
            ->where('v.company_id', $companyId)->whereNull('v.deleted_at')
            ->whereDate('v.expense_date', '>=', $from)->whereDate('v.expense_date', '<=', $to)
            ->when($vehicleId, fn ($q, $id) => $q->where('v.vehicle_id', $id))
            ->get(['v.expense_date', 'v.vehicle_id', 'c.name', 'v.amount'])
            ->map(fn (object $r): array => $row((string) $r->expense_date, $r->vehicle_id, (string) $r->name, 'not_in_books', (string) $r->amount));
        $books = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.company_id', $companyId)->where('e.status', 'posted')->where('a.classification', 'expense')
            ->whereNull('l.trip_id')
            ->whereDate('e.accounting_date', '>=', $from)->whereDate('e.accounting_date', '<=', $to)
            ->when($vehicleId, fn ($q, $id) => $q->where('l.vehicle_id', $id))
            ->get(['e.accounting_date', 'l.vehicle_id', 'a.name', 'l.debit', 'l.credit'])
            ->map(fn (object $r): array => $row((string) $r->accounting_date, $r->vehicle_id, (string) $r->name, 'in_books',
                Money::subtract((string) $r->debit, (string) $r->credit)));

        return [...$records->all(), ...$books->all()];
    }

    /**
     * The whole company from the books, each entry once, with the part tagged to no vehicle shown apart.
     *
     * @return list<array{key: string, kind: string, value: string}>
     */
    private function booksSummary(int $companyId, string $from, string $to): array
    {
        $all = $this->ledger->movements($companyId, $from, $to, null, true);
        [$income, $expense] = $this->incomeAndExpense($all);
        [$looseIncome, $looseExpense] = $this->incomeAndExpense($all->filter(fn ($m): bool => $m->vehicle_id === null));
        $money = fn (string $key, string $value): array => ['key' => $key, 'kind' => 'money', 'value' => $value];

        return [
            $money('unallocated_income', $looseIncome),
            $money('unallocated_expense', $looseExpense),
            $money('company_profit', Money::subtract($income, $expense)),
        ];
    }

    /** Signed totals of posted partner entries up to a date, keyed by "partner:vehicle". */
    private function capitalTotals(int $companyId, string $asOf): array
    {
        $totals = [];
        foreach (DB::table('capital_transactions')->where('company_id', $companyId)->where('status', 'posted')
            ->whereDate('transaction_date', '<=', $asOf)->get(['partner_id', 'vehicle_id', 'transaction_type', 'amount']) as $t) {
            $key = $t->partner_id.':'.(int) $t->vehicle_id;
            $totals[$key] ??= ['contributed' => '0.00', 'withdrawn' => '0.00'];
            $side = $t->transaction_type === 'withdrawal' ? 'withdrawn' : 'contributed';
            $totals[$key][$side] = Money::add($totals[$key][$side], (string) $t->amount);
        }

        return $totals;
    }

    /** @param array<string, mixed> $f
     * @return array<string, mixed> */
    private function partners(int $companyId, string $asOf, array $f): array
    {
        $capital = $this->capitalTotals($companyId, $asOf);
        $current = [];
        foreach (DB::table('partner_current_transactions')->where('company_id', $companyId)->where('status', 'posted')
            ->whereDate('transaction_date', '<=', $asOf)->get(['partner_id', 'transaction_type', 'amount']) as $t) {
            $out = in_array($t->transaction_type, ['debit', 'payment'], true);
            $current[$t->partner_id] = Money::add($current[$t->partner_id] ?? '0.00', $out ? Money::subtract('0.00', (string) $t->amount) : (string) $t->amount);
        }
        $rows = [];
        foreach (DB::table('partners')->where('company_id', $companyId)->orderBy('name')->get(['id', 'name']) as $p) {
            $mine = array_filter($capital, fn (string $key): bool => str_starts_with($key, $p->id.':'), ARRAY_FILTER_USE_KEY);
            $in = $this->sum(array_values($mine), 'contributed');
            $out = $this->sum(array_values($mine), 'withdrawn');
            $rows[] = [
                'partner' => (string) $p->name,
                'contributed' => $in,
                'withdrawn' => $out,
                'capital_balance' => Money::subtract($in, $out),
                'current_balance' => $current[$p->id] ?? '0.00',
            ];
        }
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('partner:text contributed:money withdrawn:money capital_balance:money current_balance:money'),
            'rows' => $rows,
            'summary' => [$this->total('capital_balance', $rows), $this->total('current_balance', $rows)],
            'chart' => $this->chart($rows, 'partner', 'capital_balance'),
            'notes' => ['current_is_owed'],
        ];
    }

    /** Each partner's share in force on the date, keyed by "partner:vehicle" then share type. */
    private function sharesAsOf(int $companyId, string $asOf): array
    {
        $shares = [];
        foreach (DB::table('vehicle_partners')->where('company_id', $companyId)->whereIn('status', ['active', 'ended'])
            ->whereDate('effective_from', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf))
            ->orderBy('effective_from')->orderBy('id')->get(['partner_id', 'vehicle_id', 'share_type', 'share_percent']) as $s) {
            $shares[$s->partner_id.':'.$s->vehicle_id][$s->share_type] = number_format((float) $s->share_percent, 2, '.', '').'%';
        }

        return $shares;
    }

    /** @param array<string, mixed> $f
     * @return array<string, mixed> */
    private function investments(int $companyId, string $asOf, array $f): array
    {
        $capital = $this->capitalTotals($companyId, $asOf);
        $shares = $this->sharesAsOf($companyId, $asOf);
        $partners = DB::table('partners')->where('company_id', $companyId)->pluck('name', 'id');
        $vehicles = DB::table('vehicles')->where('company_id', $companyId)->pluck('registration_number', 'id');
        $basis = [];
        foreach (DB::table('vehicle_acquisitions')->where('company_id', $companyId)->whereDate('acquisition_date', '<=', $asOf)
            ->when($f['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))->get(['vehicle_id', 'investment_basis_amount']) as $a) {
            $basis[$a->vehicle_id] = Money::add($basis[$a->vehicle_id] ?? '0.00', (string) $a->investment_basis_amount);
        }
        $rows = [];
        foreach (array_unique([...array_keys($capital), ...array_keys($shares)]) as $key) {
            [$partner, $vehicle] = array_map('intval', explode(':', $key));
            if (! empty($f['vehicle_id']) && (int) $f['vehicle_id'] !== $vehicle) {
                continue;
            }
            $mine = $capital[$key] ?? ['contributed' => '0.00', 'withdrawn' => '0.00'];
            $rows[] = [
                'vehicle' => (string) ($vehicles[$vehicle] ?? ''),
                'partner' => (string) ($partners[$partner] ?? ''),
                'ownership' => $shares[$key]['ownership'] ?? '',
                'profit_share' => $shares[$key]['profit'] ?? '',
                'capital_balance' => Money::subtract($mine['contributed'], $mine['withdrawn']),
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$a['vehicle'], $a['partner']] <=> [$b['vehicle'], $b['partner']]);
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('vehicle:text partner:text ownership:text profit_share:text capital_balance:money'),
            'rows' => $rows,
            'summary' => [
                ['key' => 'investment_basis', 'kind' => 'money', 'value' => array_reduce($basis, fn (string $c, string $v): string => Money::add($c, $v), '0.00')],
                $this->total('capital_balance', $rows),
            ],
            'chart' => $this->chart($rows, 'partner', 'capital_balance'),
            'notes' => ['percentages_independent', 'basis_not_capitalized'],
        ];
    }

    /** The distribution scheme versions in force on the date, one row per stage member.
     * @param array<string, mixed> $f
     * @return array<string, mixed> */
    private function profitSharing(int $companyId, string $asOf, array $f): array
    {
        $rows = DB::table('distribution_stage_members as m')
            ->join('distribution_stages as s', 's.id', '=', 'm.distribution_stage_id')
            ->join('distribution_scheme_versions as v', 'v.id', '=', 's.distribution_scheme_version_id')
            ->join('distribution_schemes as d', 'd.id', '=', 'v.distribution_scheme_id')
            ->join('partners as p', 'p.id', '=', 'm.partner_id')
            ->leftJoin('vehicles as c', 'c.id', '=', 'd.vehicle_id')
            ->leftJoin('vehicle_groups as g', 'g.id', '=', 'd.vehicle_group_id')
            ->where('d.company_id', $companyId)->where('v.status', 'active')
            ->whereDate('v.effective_from', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('v.effective_to')->orWhereDate('v.effective_to', '>=', $asOf))
            ->orderBy('d.name')->orderBy('s.sort_order')->orderBy('m.sort_order')
            ->get(['d.name as scheme', 'c.registration_number', 'g.name as group_name', 'v.effective_from', 'v.effective_to', 's.name as stage', 's.allocation_method', 'p.name as partner', 'm.percentage'])
            ->map(fn (object $r): array => [
                'scheme' => (string) $r->scheme,
                'target' => (string) ($r->registration_number ?? $r->group_name),
                'stage' => (string) $r->stage,
                'partner' => (string) $r->partner,
                'percentage' => $r->percentage === null ? '' : rtrim(rtrim((string) $r->percentage, '0'), '.').'%',
                'method' => (string) $r->allocation_method,
                'effective_from' => substr((string) $r->effective_from, 0, 10),
                'effective_to' => substr((string) $r->effective_to, 0, 10),
            ])->all();
        $rows = $this->search($rows, $f);

        return [
            'columns' => $this->columns('scheme:text target:text stage:text partner:text method:code percentage:text effective_from:date effective_to:date'),
            'rows' => $rows,
            'summary' => [$this->count('entries', $rows)],
            'chart' => [],
            'notes' => ['percentages_independent'],
        ];
    }

    /** @return array{0: string, 1: string} */
    private function incomeAndExpense(iterable $movements): array
    {
        $income = '0.00';
        $expense = '0.00';
        foreach ($movements as $m) {
            if ($m->classification === 'income') {
                $income = Money::add($income, Money::subtract($m->credit, $m->debit));
            } elseif ($m->classification === 'expense') {
                $expense = Money::add($expense, Money::subtract($m->debit, $m->credit));
            }
        }

        return [$income, $expense];
    }

    /** @return list<array{key: string, kind: string}> */
    private function columns(string $spec): array
    {
        return array_map(function (string $c): array {
            [$key, $kind] = explode(':', $c);

            return ['key' => $key, 'kind' => $kind];
        }, explode(' ', $spec));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $f
     * @return list<array<string, mixed>>
     */
    private function search(array $rows, array $f): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));

        return $q === '' ? $rows : array_values(array_filter($rows,
            fn (array $r): bool => str_contains(mb_strtolower(implode(' ', $r)), $q)));
    }

    /** @param list<array<string, mixed>> $rows */
    private function sum(array $rows, string $key): string
    {
        return array_reduce($rows, fn (string $carry, array $r): string => Money::add($carry, (string) $r[$key]), '0.00');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{key: string, kind: string, value: string}
     */
    private function total(string $key, array $rows): array
    {
        return ['key' => $key, 'kind' => 'money', 'value' => $this->sum($rows, $key)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{key: string, kind: string, value: string}
     */
    private function count(string $key, array $rows): array
    {
        return ['key' => $key, 'kind' => 'number', 'value' => (string) count($rows)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, value: string}>
     */
    private function chart(array $rows, string $label, string $value, bool $largestFirst = true): array
    {
        $sums = [];
        foreach ($rows as $r) {
            $name = (string) $r[$label];
            $sums[$name] = Money::add($sums[$name] ?? '0.00', (string) $r[$value]);
        }
        if ($largestFirst) {
            uasort($sums, fn (string $a, string $b): int => abs((float) $b) <=> abs((float) $a));
            $sums = array_slice($sums, 0, 8, true);
        }

        return array_map(fn ($name, string $v): array => ['label' => (string) $name, 'value' => $v], array_keys($sums), array_values($sums));
    }
}
