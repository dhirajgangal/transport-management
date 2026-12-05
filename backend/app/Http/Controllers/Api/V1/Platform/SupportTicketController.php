<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Platform\Services\SupportTicketService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use App\Http\Controllers\Concerns\RetriesContention;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportTicketController extends Controller
{
    use RetriesContention;

    public function __construct(
        private readonly SupportTicketService $tickets,
        private readonly TenantContext $tenant,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $this->filters($request);
        $page = $this->tickets->list(null, $data['status'] ?? null, $data['q'] ?? null, (int) ($data['per_page'] ?? 20));

        return $this->page($page);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->opening($request);
        $data['company_id'] = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id']])['company_id'];
        $company = Company::query()->findOrFail($data['company_id']);
        $ticket = $this->tickets->open($company, $request->user(), $data);

        return ApiResponse::success(['ticket' => $this->tickets->detail($ticket)], status: 201);
    }

    public function show(SupportTicket $ticket): JsonResponse
    {
        return ApiResponse::success(['ticket' => $this->tickets->detail($ticket)]);
    }

    public function update(Request $request, SupportTicket $ticket): JsonResponse
    {
        $data = $request->validate([
            'priority' => ['sometimes', 'in:low,normal,high'],
            'status' => ['sometimes', 'in:open,pending,resolved'],
            'resolution' => ['nullable', 'string', 'max:500', 'required_if:status,resolved'],
        ]);
        $ticket = $this->tickets->update($ticket, $data);

        return ApiResponse::success(['ticket' => $this->tickets->detail($ticket)]);
    }

    public function reply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $ticket = $this->tickets->reply($ticket, $request->user(), $data['body'], false);

        return ApiResponse::success(['ticket' => $this->tickets->detail($ticket)]);
    }

    public function tenantIndex(Request $request): JsonResponse
    {
        if ($denied = $this->denyDriver()) {
            return $denied;
        }
        $data = $this->filters($request);
        $page = $this->tickets->list((int) $this->tenant->companyId(), $data['status'] ?? null, $data['q'] ?? null, (int) ($data['per_page'] ?? 20));

        return $this->page($page);
    }

    public function tenantStore(Request $request): JsonResponse
    {
        if ($denied = $this->denyDriver()) {
            return $denied;
        }
        $company = Company::query()->findOrFail($this->tenant->companyId());
        $data = $this->opening($request);

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), function () use ($request, $company, $data): JsonResponse {
            $ticket = $this->tickets->open($company, $request->user(), $data);

            return ApiResponse::success(['ticket' => $this->tickets->detail($ticket)], status: 201);
        }));
    }

    public function tenantShow(int $ticket): JsonResponse
    {
        if ($denied = $this->denyDriver()) {
            return $denied;
        }

        return ApiResponse::success(['ticket' => $this->tickets->detail($this->tickets->findForCompany($ticket, (int) $this->tenant->companyId()))]);
    }

    public function tenantReply(Request $request, int $ticket): JsonResponse
    {
        if ($denied = $this->denyDriver()) {
            return $denied;
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $row = $this->tickets->findForCompany($ticket, (int) $this->tenant->companyId());

        return $this->retryContention(fn () => $this->idempotency->handle($request, $request->user(), fn (): JsonResponse => ApiResponse::success(
            ['ticket' => $this->tickets->detail($this->tickets->reply($row, $request->user(), $data['body'], true))],
        )));
    }

    private function denyDriver(): ?JsonResponse
    {
        if ($this->tenant->role() === TenantRole::Driver->value) {
            return ApiResponse::error('support_forbidden', 'Drivers cannot use company support tickets.', 403);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', 'in:all,open,pending,resolved'],
            'q' => ['nullable', 'string', 'max:160'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /**
     * @return array{subject: string, body: string, priority: string}
     */
    private function opening(Request $request): array
    {
        return $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'priority' => ['nullable', 'in:low,normal,high'],
        ]);
    }

    private function page(LengthAwarePaginator $page): JsonResponse
    {
        return ApiResponse::success(['tickets' => $page->items()], [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }
}
