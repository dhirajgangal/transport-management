<?php

namespace Tests\Feature\Masters;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\Support\TransferTestHelpers;
use Tests\TestCase;

class UploadIdempotencyTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;
    use TransferTestHelpers;

    public function test_a_retried_upload_stores_one_file_and_a_changed_file_conflicts(): void
    {
        Storage::fake((string) config('filesystems.default'));
        Storage::fake('local');
        $ctx = $this->seedTransferFleet('UPI');
        $token = $ctx['owner']->createToken('upload', ['access'])->plainTextToken;
        $send = fn (string $uri, array $body, string $key) => $this->post($uri, $body, [
            'Authorization' => "Bearer $token", 'X-Company-Id' => (string) $ctx['company']->id,
            'Idempotency-Key' => $key, 'Accept' => 'application/json',
        ]);
        $file = fn (string $content) => UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4\n$content");

        foreach ([
            ['/api/v1/attachments', ['purpose' => 'diesel_receipt'], 'attachments', 'data.attachment.id'],
            ["/api/v1/vehicles/{$ctx['vehicle']->id}/documents", ['document_type' => 'rc'], 'vehicle_documents', 'data.document.id'],
            ["/api/v1/drivers/{$ctx['driver']->id}/documents", ['document_type' => 'licence'], 'driver_documents', 'data.document.id'],
        ] as $i => [$uri, $fields, $table, $path]) {
            $first = $send($uri, $fields + ['file' => $file('one')], "key-$i")->assertCreated()->json($path);
            $this->assertSame($first, $send($uri, $fields + ['file' => $file('one')], "key-$i")->assertCreated()->json($path));
            $this->assertSame(1, $this->app['db']->table($table)->count());
            $send($uri, $fields + ['file' => $file('two')], "key-$i")->assertStatus(409);
            if ($table === 'attachments') {
                $this->app['db']->table($table)->delete();
            }
        }
    }
}
