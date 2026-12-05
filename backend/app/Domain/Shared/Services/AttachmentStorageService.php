<?php

namespace App\Domain\Shared\Services;

use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AttachmentStorageService
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @param  array{purpose?: string|null, attachable_type?: string|null, attachable_id?: int|null}  $meta
     */
    public function store(
        UploadedFile $file,
        string $category,
        ?User $uploader = null,
        ?int $companyId = null,
        array $meta = [],
    ): Attachment {
        $companyId ??= $this->tenantContext->companyId();

        if ($companyId === null) {
            throw new InvalidArgumentException('Company context required for attachments.');
        }

        $allowed = config('transport.uploads.allowed_mimes', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');

        if (! in_array($extension, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported file type.');
        }

        $uuid = (string) Str::uuid();
        $safeName = $uuid.'.'.$extension;
        $directory = 'companies/'.$companyId.'/'.$category;
        $path = $file->storeAs($directory, $safeName, 'local');

        return Attachment::query()->create([
            'company_id' => $companyId,
            'uuid' => $uuid,
            'disk' => 'local',
            'path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'extension' => $extension,
            'size_bytes' => $file->getSize() ?: 0,
            'checksum' => hash_file('sha256', $file->getRealPath()) ?: null,
            'uploaded_by' => $uploader?->id,
            'purpose' => $meta['purpose'] ?? null,
            'attachable_type' => $meta['attachable_type'] ?? null,
            'attachable_id' => $meta['attachable_id'] ?? null,
        ]);
    }

    /** Soft delete: the file is kept until an approved retention rule exists. */
    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
    }

    public function stream(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);

        if (! $disk->exists($attachment->path)) {
            abort(404, 'Attachment file missing.');
        }

        return $disk->response(
            $attachment->path,
            $attachment->original_filename,
            ['Content-Type' => $attachment->mime_type],
        );
    }
}
