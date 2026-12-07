<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\SaaS\Services\PlatformAnalyticsService;
use App\Domain\SaaS\Services\PlatformReportExporter;
use App\Domain\SaaS\Support\SubscriptionAccessType;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class PlatformAnalyticsController extends Controller
{
    public function __construct(private readonly PlatformAnalyticsService $analytics) {}

    public function dashboard(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);
        $zone = 'Asia/Kolkata';
        $to = isset($data['to'])
            ? Carbon::parse($data['to'], $zone)->endOfDay()
            : now($zone)->endOfDay();
        $from = isset($data['from'])
            ? Carbon::parse($data['from'], $zone)->startOfDay()
            : $to->copy()->startOfMonth()->subMonths(5);

        return ApiResponse::success($this->analytics->dashboard($from, $to));
    }

    public function reports(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return ApiResponse::success($this->analytics->reports($from, $to));
    }

    public function export(Request $request, PlatformReportExporter $exporter): Response
    {
        $request->validate(['format' => ['required', 'in:xlsx,pdf']]);
        [$from, $to] = $this->range($request);

        return $exporter->download($this->analytics->reports($from, $to), (string) $request->string('format'));
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);
        $zone = 'Asia/Kolkata';
        $to = isset($data['to']) ? Carbon::parse($data['to'], $zone)->endOfDay() : now($zone)->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'], $zone)->startOfDay() : $to->copy()->startOfMonth()->subMonths(5);

        return [$from, $to];
    }

    public function companyStatusCounts(): JsonResponse
    {
        return ApiResponse::success(['companies' => $this->analytics->companyStatusCounts()]);
    }

    public function companySummaries(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_ids' => ['required', 'array', 'max:100'],
            'company_ids.*' => ['integer', 'min:1'],
        ]);

        return ApiResponse::success([
            'summaries' => $this->analytics->companySummaries(array_map('intval', $data['company_ids'])),
        ]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:160'],
            'status' => ['sometimes', 'nullable', 'string', 'max:32'],
            'access' => ['sometimes', 'nullable', Rule::in(SubscriptionAccessType::FILTERS)],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 20);
        $result = $this->analytics->subscriptionDirectory($page, $perPage, $data['search'] ?? null, $data['status'] ?? null, $data['access'] ?? null);

        return ApiResponse::success([
            'subscriptions' => $result['rows'],
            'counts' => $result['counts'],
        ], [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $result['total'],
        ]);
    }
}
