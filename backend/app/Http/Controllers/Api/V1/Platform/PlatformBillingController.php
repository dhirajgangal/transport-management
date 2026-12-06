<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPlanVersion;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class PlatformBillingController extends Controller
{
    public function invoices(Request $request): JsonResponse
    {
        $query = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->directory(SaasInvoice::query(), $query, 'saas_invoices.invoice_number');

        return ApiResponse::success([
            'invoices' => collect($page->items())->map(fn (SaasInvoice $invoice): array => [
                'id' => $invoice->id,
                'company_id' => $invoice->company_id,
                'company_name' => $invoice->getAttribute('company_name'),
                'company_code' => $invoice->getAttribute('company_code'),
                'saas_subscription_id' => $invoice->saas_subscription_id,
                'invoice_number' => $invoice->invoice_number,
                'currency' => $invoice->currency,
                'total' => (string) $invoice->total,
                'status' => $invoice->status,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'due_at' => $invoice->due_at?->toIso8601String(),
                'paid_at' => $invoice->paid_at?->toIso8601String(),
                'outstanding' => $invoice->status === 'issued' ? (string) $invoice->total : '0.00',
            ])->all(),
            'summary' => [
                'paid' => $this->totals(SaasInvoice::query()->where('status', 'paid'), 'total'),
                'pending' => $this->totals(SaasPaymentAttempt::query()->where('status', 'pending'), 'amount'),
                'outstanding' => $this->totals(SaasInvoice::query()->where('status', 'issued'), 'total'),
            ],
        ], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $query = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->directory(SaasPaymentAttempt::query(), $query, 'saas_payment_attempts.provider_reference');

        return ApiResponse::success([
            'payments' => collect($page->items())->map(fn (SaasPaymentAttempt $payment): array => [
                'id' => $payment->id,
                'company_id' => $payment->company_id,
                'company_name' => $payment->getAttribute('company_name'),
                'saas_invoice_id' => $payment->saas_invoice_id === null ? null : (int) $payment->saas_invoice_id,
                'invoice_number' => $payment->getAttribute('invoice_number'),
                'provider' => $payment->provider,
                'provider_reference' => $payment->provider_reference,
                'currency' => $payment->currency,
                'amount' => (string) $payment->amount,
                'status' => $payment->status,
                'verified_at' => $payment->verified_at?->toIso8601String(),
            ])->all(),
        ], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function pdf(int $invoice): Response
    {
        $row = SaasInvoice::query()->withoutGlobalScope('company')->with('lines')->whereKey($invoice)->firstOrFail();
        $company = Company::query()->find($row->company_id);
        $html = $this->html($row, $company);
        $pdf = $this->pdfDocument($html);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$row->invoice_number.'.pdf"',
        ]);
    }

    /**
     * @template TRow of SaasInvoice|SaasPaymentAttempt
     *
     * @param  Builder<TRow>  $rows
     * @param  array<string, mixed>  $query
     * @return LengthAwarePaginator<int, TRow>
     */
    private function directory(Builder $rows, array $query, string $referenceColumn): LengthAwarePaginator
    {
        $invoice = $rows->getModel() instanceof SaasInvoice;
        $table = $invoice ? 'saas_invoices' : 'saas_payment_attempts';
        $directory = $rows->withoutGlobalScope('company')
            ->leftJoin('companies', 'companies.id', '=', $table.'.company_id')
            ->when(! $invoice, fn (Builder $builder) => $builder->leftJoin('saas_invoices', 'saas_invoices.id', '=', 'saas_payment_attempts.saas_invoice_id'))
            ->select($table.'.*', 'companies.name as company_name', 'companies.code as company_code')
            ->when(! $invoice, fn (Builder $builder) => $builder->addSelect('saas_invoices.invoice_number'))
            ->orderByDesc($table.'.id');
        $search = trim((string) ($query['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $directory->where(function (Builder $inner) use ($like, $referenceColumn, $invoice): void {
                $inner->where($referenceColumn, 'like', $like)
                    ->orWhere('companies.name', 'like', $like)
                    ->orWhere('companies.code', 'like', $like);
                if (! $invoice) {
                    $inner->orWhere('saas_invoices.invoice_number', 'like', $like);
                }
            });
        }
        if (! empty($query['status']) && $query['status'] !== 'all') {
            $directory->where($table.'.status', $query['status']);
        }

        return $directory->paginate((int) ($query['per_page'] ?? 20));
    }

    /**
     * @param  Builder<SaasInvoice>|Builder<SaasPaymentAttempt>  $rows
     * @return list<array{currency: string, amount: string}>
     */
    private function totals(Builder $rows, string $column): array
    {
        $table = $rows->getModel()->getTable();

        return $rows->withoutGlobalScope('company')
            ->select('currency', DB::raw('SUM('.$table.'.'.$column.') as amount'))
            ->groupBy('currency')
            ->get()
            ->map(fn (object $row): array => [
                'currency' => (string) $row->currency,
                'amount' => Money::normalize(bcadd((string) $row->getAttribute('amount'), '0', 2)),
            ])->all();
    }

    private function html(SaasInvoice $invoice, ?Company $company): string
    {
        $line = fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $rows = '';
        foreach ($invoice->lines as $item) {
            $rows .= '<tr><td>'.$line($item->description).'</td><td>'.$line((string) $item->quantity).'</td><td>'.$line((string) $item->unit_amount).'</td><td>'.$line((string) $item->line_total).'</td></tr>';
        }
        $snapshot = is_array($invoice->price_snapshot) ? $invoice->price_snapshot : [];
        $versionId = $snapshot['plan_version_id'] ?? null;
        $plan = null;
        if (is_numeric($versionId)) {
            $version = SaasPlanVersion::query()->with('plan:id,name')->whereKey((int) $versionId)->first();
            if ($version !== null) {
                $plan = ($version->plan->name ?? '').' v'.$version->version_number;
            }
        }

        return '<h1>TransportPro invoice</h1>'
            .'<p>'.$line($company?->name).' · '.$line($company?->code).'</p>'
            .'<p>'.$line($company?->legal_name).'</p>'
            .'<p>'.$line($invoice->invoice_number).' · '.$line($invoice->status).' · '.$line($invoice->currency).'</p>'
            .'<p>Subscription '.$line((string) $invoice->saas_subscription_id).' · '.$line($plan).' · '.$line(isset($snapshot['billing_interval']) ? (string) $snapshot['billing_interval'] : null).'</p>'
            .'<table border="1" cellpadding="6"><tr><th>Description</th><th>Qty</th><th>Amount</th><th>Total</th></tr>'.$rows.'</table>'
            .'<p>Subtotal '.$line((string) $invoice->subtotal).' · Tax '.$line((string) $invoice->tax_total).' · Total '.$line((string) $invoice->total).'</p>';
    }

    private function pdfDocument(string $html): string
    {
        $tmp = storage_path('app/private/mpdf-tmp');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0755, true);
        }
        $font = resource_path('fonts/NotoSansGujarati-Regular.ttf');
        $config = [
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tmp,
            'default_font' => 'dejavusans',
        ];
        if (is_file($font)) {
            $defaults = (new FontVariables)->getDefaults();
            $config['fontDir'] = array_merge((new ConfigVariables)->getDefaults()['fontDir'], [resource_path('fonts')]);
            $config['fontdata'] = $defaults['fontdata'] + ['notosansgujarati' => ['R' => 'NotoSansGujarati-Regular.ttf']];
            $config['default_font'] = 'notosansgujarati';
        }
        $pdf = new Mpdf($config);
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
