<?php

namespace Database\Factories;

use App\Domain\Shared\Models\Attachment;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'company_id' => Company::factory(),
            'uuid' => $uuid,
            'disk' => 'local',
            'path' => 'companies/1/attachments/'.$uuid.'.pdf',
            'original_filename' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'checksum' => null,
            'uploaded_by' => null,
        ];
    }
}
