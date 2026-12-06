<?php

namespace App\Http\Controllers\Api\V1\Masters;

use App\Domain\Fleet\Enums\DriverDocumentType;
use App\Domain\Fleet\Enums\VehicleDocumentType;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverDocument;
use App\Domain\Fleet\Models\DriverVehicleAssignment;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleDocument;
use App\Domain\Shared\Models\Attachment;
use App\Domain\Shared\Services\AttachmentStorageService;
use App\Domain\Shared\Services\IdempotencyService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\MasterAccess;
use App\Http\Controllers\Controller;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(
        private readonly MasterAccess $masterAccess,
        private readonly AuditLogger $auditLogger,
        private readonly AttachmentStorageService $attachments,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function uploadVehicleDocument(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $maxKb = (int) config('transport.uploads.max_kb', 5120);
        $mimes = implode(',', config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']));

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimes:'.$mimes],
            'document_type' => ['required', Rule::enum(VehicleDocumentType::class)],
            'title' => ['nullable', 'string', 'max:160'],
            'document_number' => ['nullable', 'string', 'max:64'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'replaces_document_id' => ['nullable', 'integer'],
        ]);

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $vehicleModel): JsonResponse {
            $document = DB::transaction(function () use ($request, $data, $vehicleModel) {
                $attachment = $this->attachments->store(
                    $data['file'],
                    'vehicles/'.$vehicleModel->id.'/documents',
                    $request->user(),
                );

                $replacesId = $data['replaces_document_id'] ?? null;
                if ($replacesId) {
                    VehicleDocument::query()
                        ->where('id', $replacesId)
                        ->where('vehicle_id', $vehicleModel->id)
                        ->update(['is_current' => false]);
                } else {
                    VehicleDocument::query()
                        ->where('vehicle_id', $vehicleModel->id)
                        ->where('document_type', $data['document_type'])
                        ->where('is_current', true)
                        ->update(['is_current' => false]);
                }

                return VehicleDocument::query()->create([
                    'company_id' => $vehicleModel->company_id,
                    'vehicle_id' => $vehicleModel->id,
                    'document_type' => $data['document_type'],
                    'title' => $data['title'] ?? null,
                    'document_number' => $data['document_number'] ?? null,
                    'issued_on' => $data['issued_on'] ?? null,
                    'expires_on' => $data['expires_on'] ?? null,
                    'attachment_id' => $attachment->id,
                    'replaces_document_id' => $replacesId,
                    'is_current' => true,
                    'uploaded_by' => $request->user()->id,
                    'notes' => $data['notes'] ?? null,
                ]);
            });

            $this->auditLogger->log('vehicle.document_uploaded', $request->user(), $vehicleModel->company_id, $document);

            return ApiResponse::success([
                'document' => $this->serializeVehicleDocument($document),
            ], status: 201);
        }, null, IdempotencyService::uploadFingerprint($data));
    }

    public function listVehicleDocuments(Request $request, int $vehicle): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $vehicleModel = Vehicle::query()->findOrFail($vehicle);

        if ($this->masterAccess->isDriver($request->user()) && ! $this->driverAssignedToVehicle($request, $vehicleModel->id)) {
            return ApiResponse::error('forbidden', 'Not assigned to this vehicle.', 403);
        }

        $docs = VehicleDocument::query()
            ->where('vehicle_id', $vehicleModel->id)
            ->orderByDesc('is_current')
            ->orderByDesc('id')
            ->get()
            ->map(fn (VehicleDocument $d) => $this->serializeVehicleDocument($d));

        return ApiResponse::success(['documents' => $docs]);
    }

    public function uploadDriverDocument(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $maxKb = (int) config('transport.uploads.max_kb', 5120);
        $mimes = implode(',', config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']));

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimes:'.$mimes],
            'document_type' => ['required', Rule::enum(DriverDocumentType::class)],
            'title' => ['nullable', 'string', 'max:160'],
            'document_number' => ['nullable', 'string', 'max:64'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'replaces_document_id' => ['nullable', 'integer'],
        ]);

        $driverModel = Driver::query()->findOrFail($driver);

        return $this->idempotency->handle($request, $request->user(), function () use ($request, $data, $driverModel): JsonResponse {
            $document = DB::transaction(function () use ($request, $data, $driverModel) {
                $attachment = $this->attachments->store(
                    $data['file'],
                    'drivers/'.$driverModel->id.'/documents',
                    $request->user(),
                );

                $replacesId = $data['replaces_document_id'] ?? null;
                if ($replacesId) {
                    DriverDocument::query()
                        ->where('id', $replacesId)
                        ->where('driver_id', $driverModel->id)
                        ->update(['is_current' => false]);
                } else {
                    DriverDocument::query()
                        ->where('driver_id', $driverModel->id)
                        ->where('document_type', $data['document_type'])
                        ->where('is_current', true)
                        ->update(['is_current' => false]);
                }

                return DriverDocument::query()->create([
                    'company_id' => $driverModel->company_id,
                    'driver_id' => $driverModel->id,
                    'document_type' => $data['document_type'],
                    'title' => $data['title'] ?? null,
                    'document_number' => $data['document_number'] ?? null,
                    'issued_on' => $data['issued_on'] ?? null,
                    'expires_on' => $data['expires_on'] ?? null,
                    'attachment_id' => $attachment->id,
                    'replaces_document_id' => $replacesId,
                    'is_current' => true,
                    'uploaded_by' => $request->user()->id,
                    'notes' => $data['notes'] ?? null,
                ]);
            });

            $this->auditLogger->log('driver.document_uploaded', $request->user(), $driverModel->company_id, $document);

            return ApiResponse::success([
                'document' => $this->serializeDriverDocument($document),
            ], status: 201);
        }, null, IdempotencyService::uploadFingerprint($data));
    }

    public function listDriverDocuments(Request $request, int $driver): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $driverModel = Driver::query()->findOrFail($driver);

        if ($this->masterAccess->isDriver($request->user()) && $driverModel->user_id !== $request->user()->id) {
            return ApiResponse::error('forbidden', 'Not your documents.', 403);
        }

        $docs = DriverDocument::query()
            ->where('driver_id', $driverModel->id)
            ->orderByDesc('is_current')
            ->orderByDesc('id')
            ->get()
            ->map(fn (DriverDocument $d) => $this->serializeDriverDocument($d));

        return ApiResponse::success(['documents' => $docs]);
    }

    public function downloadAttachment(Request $request, int $attachment): StreamedResponse|JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $model = Attachment::query()->findOrFail($attachment);

        if ($this->masterAccess->isDriver($request->user())) {
            $allowed = DriverDocument::query()
                ->where('attachment_id', $model->id)
                ->whereHas('driver', fn ($q) => $q->where('user_id', $request->user()->id))
                ->exists()
                || VehicleDocument::query()
                    ->where('attachment_id', $model->id)
                    ->whereIn('vehicle_id', $this->assignedVehicleIds($request))
                    ->exists();

            if (! $allowed) {
                return ApiResponse::error('forbidden', 'Attachment not accessible.', 403);
            }
        }

        return $this->attachments->stream($model);
    }

    public function expirations(Request $request): JsonResponse
    {
        if (! $this->masterAccess->canRead($request->user()) || $this->masterAccess->isDriver($request->user())) {
            // Drivers may see own assigned vehicle/driver docs only.
            if (! $this->masterAccess->isDriver($request->user())) {
                return ApiResponse::error('forbidden', 'Not allowed.', 403);
            }
        }

        $days = (int) $request->integer('days', (int) config('transport.document_expiry_warning_days', 30));
        $until = BusinessDate::now()->addDays($days)->toDateString();
        $today = BusinessDate::today();

        $vehicleQuery = VehicleDocument::query()
            ->with('vehicle:id,registration_number')
            ->where('is_current', true)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $until);

        $driverQuery = DriverDocument::query()
            ->with('driver:id,name,mobile')
            ->where('is_current', true)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $until);

        if ($this->masterAccess->isDriver($request->user())) {
            $vehicleQuery->whereIn('vehicle_id', $this->assignedVehicleIds($request));
            $driverQuery->whereHas('driver', fn ($q) => $q->where('user_id', $request->user()->id));
        }

        $vehicleDocs = $vehicleQuery->orderBy('expires_on')->get()->map(fn (VehicleDocument $d) => [
            'scope' => 'vehicle',
            'id' => $d->id,
            'document_type' => EnumValue::toString($d->document_type),
            'expires_on' => DateValue::toDateString($d->expires_on),
            'is_expired' => DateValue::toDateString($d->expires_on) < $today,
            'vehicle' => $d->vehicle ? [
                'id' => $d->vehicle->id,
                'registration_number' => $d->vehicle->registration_number,
            ] : null,
        ]);

        $driverDocs = $driverQuery->orderBy('expires_on')->get()->map(fn (DriverDocument $d) => [
            'scope' => 'driver',
            'id' => $d->id,
            'document_type' => EnumValue::toString($d->document_type),
            'expires_on' => DateValue::toDateString($d->expires_on),
            'is_expired' => DateValue::toDateString($d->expires_on) < $today,
            'driver' => $d->driver ? [
                'id' => $d->driver->id,
                'name' => $d->driver->name,
                'mobile' => $d->driver->mobile,
            ] : null,
        ]);

        return ApiResponse::success([
            'warning_days' => $days,
            'documents' => $vehicleDocs->concat($driverDocs)->values()->all(),
        ]);
    }

    private function driverAssignedToVehicle(Request $request, int $vehicleId): bool
    {
        return $this->assignedVehicleIds($request)->contains($vehicleId);
    }

    /**
     * @return Collection<int, int>
     */
    private function assignedVehicleIds(Request $request)
    {
        $driverIds = Driver::query()->where('user_id', $request->user()->id)->pluck('id');

        return DriverVehicleAssignment::query()
            ->whereIn('driver_id', $driverIds)
            ->whereNull('assigned_to')
            ->pluck('vehicle_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVehicleDocument(VehicleDocument $document): array
    {
        return [
            'id' => $document->id,
            'vehicle_id' => $document->vehicle_id,
            'document_type' => EnumValue::toString($document->document_type),
            'title' => $document->title,
            'document_number' => $document->document_number,
            'issued_on' => DateValue::toDateString($document->issued_on),
            'expires_on' => DateValue::toDateString($document->expires_on),
            'attachment_id' => $document->attachment_id,
            'replaces_document_id' => $document->replaces_document_id,
            'is_current' => $document->is_current,
            'notes' => $document->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDriverDocument(DriverDocument $document): array
    {
        return [
            'id' => $document->id,
            'driver_id' => $document->driver_id,
            'document_type' => EnumValue::toString($document->document_type),
            'title' => $document->title,
            'document_number' => $document->document_number,
            'issued_on' => DateValue::toDateString($document->issued_on),
            'expires_on' => DateValue::toDateString($document->expires_on),
            'attachment_id' => $document->attachment_id,
            'replaces_document_id' => $document->replaces_document_id,
            'is_current' => $document->is_current,
            'notes' => $document->notes,
        ];
    }
}
