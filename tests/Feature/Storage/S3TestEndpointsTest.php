<?php

namespace Tests\Feature\Storage;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class S3TestEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_s3_endpoints_require_authenticated_user(): void
    {
        Storage::fake('s3');

        $this->postJson('/api/v1/s3-test/upload', [])
            ->assertUnauthorized();

        $this->getJson('/api/v1/s3-test/files')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_upload_file_to_s3_and_list_uploaded_files(): void
    {
        Storage::fake('s3');

        $user = User::factory()->create([
            'name' => 'أحمد الموظف',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        Sanctum::actingAs($user, ['*']);

        // 1. Validation error when no file is provided
        $this->postJson('/api/v1/s3-test/upload', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        // 2. Upload file to default s3-test folder
        $uploadOne = $this->post('/api/v1/s3-test/upload', [
            'file' => UploadedFile::fake()->create('wadi-report.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $uploadOne->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.disk', 's3')
            ->assertJsonPath('data.original_name', 'wadi-report.pdf')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.uploaded_by.id', $user->id)
            ->assertJsonPath('data.uploaded_by.name', 'أحمد الموظف');

        $pathOne = $uploadOne->json('data.path');
        $this->assertIsString($pathOne);
        $this->assertStringStartsWith('s3-test/', $pathOne);
        Storage::disk('s3')->assertExists($pathOne);

        // 3. Upload file to custom subfolder with path traversal sanitization
        $uploadTwo = $this->post('/api/v1/s3-test/upload', [
            'file' => UploadedFile::fake()->image('logo.png', 200, 200),
            'folder' => '../custom-folder/images/',
        ], ['Accept' => 'application/json'])->assertCreated();

        $pathTwo = $uploadTwo->json('data.path');
        $this->assertStringStartsWith('custom-folder/images/', $pathTwo);
        Storage::disk('s3')->assertExists($pathTwo);

        // 4. List default folder (s3-test) -> returns 1 file
        $this->getJson('/api/v1/s3-test/files')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.disk', 's3')
            ->assertJsonPath('data.folder', 's3-test')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.files.0.path', $pathOne);

        // 5. List all files across bucket (?all=1) -> returns both files
        $this->getJson('/api/v1/s3-test/files?all=1')
            ->assertOk()
            ->assertJsonPath('data.folder', '/')
            ->assertJsonPath('data.count', 2);
    }
}
