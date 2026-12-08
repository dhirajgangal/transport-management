<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fuel\Models\DieselEntry;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * UAT-016: who did what in this company, from the audit trail that already exists. Owners only.
 * Addresses, devices and anything secret stay out of the answer.
 */
class ActivityController extends Controller
{
    private const SUBJECTS = [
        'trip' => Trip::class,
        'diesel_entry' => DieselEntry::class,
        'trip_expense' => TripExpense::class,
        'vehicle' => Vehicle::class,
        'driver' => Driver::class,
        'party' => Party::class,
        'fuel_pump' => FuelPump::class,
        'member' => CompanyMembership::class,
    ];

    /** Machine traffic and TransportPro's own administration are not company activity. */
    private const HIDDEN = ['sync.', 'auth.platform.', 'platform.', 'gps.retention.', 'membership.selected', 'account.system_seeded'];

    private const DETAILS = ['reason', 'role', 'from', 'to', 'changes', 'before', 'after', 'sessions_revoked'];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly OperationalAccess $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->can($request->user(), 'company.activity.read')) {
            return ApiResponse::error('forbidden', 'Only an owner can see company activity.', 403);
        }
        $data = $request->validate([
            'subject' => ['nullable', 'required_with:subject_id', Rule::in(array_keys(self::SUBJECTS))],
            'subject_id' => ['nullable', 'required_with:subject', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $companyId = (int) $this->tenant->companyId();

        $query = AuditEvent::query()->with('actor:id,name,is_platform_admin')->where('company_id', $companyId);
        foreach (self::HIDDEN as $prefix) {
            $query->where('action', 'not like', $prefix.'%');
        }
        if (! empty($data['subject'])) {
            $query->where('subject_type', self::SUBJECTS[$data['subject']])->where('subject_id', (int) $data['subject_id']);
        }
        $page = $query->orderByDesc('id')->paginate(30);
        $types = array_flip(self::SUBJECTS);
        // Sign-in changes name the person they were made to.
        $targets = User::query()->whereKey(collect($page->items())->map(fn (AuditEvent $e) => $e->meta['user_id'] ?? null)->filter()->all())
            ->where('is_platform_admin', false)->pluck('name', 'id');

        return ApiResponse::success([
            'activity' => collect($page->items())->map(function (AuditEvent $event) use ($types, $targets): array {
                $actor = $event->actor;

                return [
                    'id' => $event->getKey(),
                    'action' => $event->action,
                    'at' => DateValue::toIso8601($event->created_at),
                    'actor' => $actor === null ? null : [
                        'id' => $actor->id,
                        'name' => $actor->is_platform_admin ? 'TransportPro' : $actor->name,
                    ],
                    'subject' => isset($types[$event->getAttribute('subject_type')]) ? [
                        'type' => $types[$event->getAttribute('subject_type')],
                        'id' => (int) $event->getAttribute('subject_id'),
                    ] : null,
                    'details' => (object) (Arr::only($event->meta ?? [], self::DETAILS)
                        + array_filter(['member' => $targets->get($event->meta['user_id'] ?? 0)])),
                ];
            })->values()->all(),
        ], meta: ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]);
    }
}
