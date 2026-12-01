<?php

namespace Tests\Feature\Users;

use App\Models\User;
use App\Models\UserAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserAttachmentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config()->set('filesystems.attachments_disk', 'local');

        $this->admin = $this->actingAsSuperAdmin(
            User::withoutEvents(
                fn () => User::factory()->create([
                    'name' => 'مدير النظام',
                    'must_change_password' => false,
                ])
            )
        );
    }

    public function test_admin_and_user_can_upload_document_and_image_attachments(): void
    {
        $employee = User::withoutEvents(
            fn () => User::factory()->create([
                'name' => 'أحمد الموظف',
                'must_change_password' => false,
            ])
        );

        // 1. Admin uploads PDF attachment for employee
        $cvResponse = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'السيرة الذاتية',
            'file' => UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $cvResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user_id', $employee->id)
            ->assertJsonPath('data.name', 'السيرة الذاتية')
            ->assertJsonPath('data.uploaded_by.id', $this->admin->id)
            ->assertJsonPath('data.uploaded_by.name', 'مدير النظام');

        $cvId = $cvResponse->json('data.id');
        $cvFileUrl = (string) $cvResponse->json('data.file_url');
        $this->assertStringContainsString("/api/v1/users/{$employee->id}/attachments/{$cvId}/file", $cvFileUrl);
        $this->assertStringContainsString('signature=', $cvFileUrl);
        $this->assertStringNotContainsString('expires=', $cvFileUrl);

        $cvRecord = UserAttachment::findOrFail($cvId);
        Storage::disk('local')->assertExists($cvRecord->file_path);

        // Activity log recorded automatically with actor & owner names
        $createdActivity = Activity::query()
            ->where('log_name', 'user_attachments')
            ->where('event', 'created')
            ->where('subject_id', $cvId)
            ->first();

        $this->assertNotNull($createdActivity);
        $this->assertSame($this->admin->id, $createdActivity->causer_id);
        $this->assertSame(
            'تم إضافة المرفق (السيرة الذاتية) للمستخدم (أحمد الموظف) بواسطة (مدير النظام).',
            $createdActivity->description
        );

        // 2. Employee with user-attachments.create permission uploads an image attachment for themselves
        $employee->givePermissionTo('user-attachments.create');
        Sanctum::actingAs($employee, ['*']);

        $idImageResponse = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'صورة الهوية',
            'file' => UploadedFile::fake()->image('national-id.png', 600, 400),
        ], ['Accept' => 'application/json']);

        $idImageResponse->assertCreated()
            ->assertJsonPath('data.user_id', $employee->id)
            ->assertJsonPath('data.name', 'صورة الهوية')
            ->assertJsonPath('data.uploaded_by.id', $employee->id)
            ->assertJsonPath('data.uploaded_by.name', 'أحمد الموظف');

        $idImageRecord = UserAttachment::findOrFail($idImageResponse->json('data.id'));
        Storage::disk('local')->assertExists($idImageRecord->file_path);
    }

    public function test_can_list_search_show_and_scope_user_attachments(): void
    {
        $employee = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));
        $otherEmployee = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));

        $firstId = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'السيرة الذاتية',
            'file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'شهادة التخرج',
            'file' => UploadedFile::fake()->image('degree.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        // List all attachments for employee
        $this->getJson("/api/v1/users/{$employee->id}/attachments")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Search by attachment name
        $this->getJson("/api/v1/users/{$employee->id}/attachments?search=".urlencode('السيرة'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'السيرة الذاتية');

        // Show single attachment
        $this->getJson("/api/v1/users/{$employee->id}/attachments/{$firstId}")
            ->assertOk()
            ->assertJsonPath('data.id', $firstId)
            ->assertJsonPath('data.name', 'السيرة الذاتية');

        // Attachment does not belong to otherEmployee -> 404
        $this->getJson("/api/v1/users/{$otherEmployee->id}/attachments/{$firstId}")
            ->assertNotFound()
            ->assertJsonPath('message', 'المرفق غير موجود.');

        // Non-existent user -> 404
        $this->getJson('/api/v1/users/999999/attachments')
            ->assertNotFound()
            ->assertJsonPath('message', 'المستخدم غير موجود.');
    }

    public function test_single_file_url_serves_inline_preview_and_attachment_download(): void
    {
        $employee = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));

        $response = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'السيرة الذاتية',
            'file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $attachmentId = $response->json('data.id');
        $fileUrl = (string) $response->json('data.file_url');

        // Works directly in the browser without Bearer authentication
        auth()->forgetGuards();

        // Inline preview (default)
        $previewResponse = $this->get($fileUrl);
        $previewResponse->assertOk();
        $this->assertStringContainsString('inline', (string) $previewResponse->headers->get('Content-Disposition'));

        // Download via same signed URL with &download=1
        $downloadResponse = $this->get($fileUrl.'&download=1');
        $downloadResponse->assertOk();
        $this->assertStringContainsString('attachment', (string) $downloadResponse->headers->get('Content-Disposition'));

        // Unsigned or tampered URL -> 403
        $this->getJson("/api/v1/users/{$employee->id}/attachments/{$attachmentId}/file")
            ->assertForbidden()
            ->assertJsonPath('message', 'رابط الملف غير صالح أو تم التلاعب به.');
    }

    public function test_can_update_name_replace_file_and_delete_attachment(): void
    {
        $employee = User::withoutEvents(
            fn () => User::factory()->create(['name' => 'أحمد الموظف', 'must_change_password' => false])
        );

        $attachmentId = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'السيرة الذاتية',
            'file' => UploadedFile::fake()->create('old-cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $oldPath = UserAttachment::findOrFail($attachmentId)->file_path;
        Storage::disk('local')->assertExists($oldPath);

        // Update name only
        $this->patchJson("/api/v1/users/{$employee->id}/attachments/{$attachmentId}", [
            'name' => 'السيرة الذاتية 2026',
        ])->assertOk()
            ->assertJsonPath('data.name', 'السيرة الذاتية 2026');

        Storage::disk('local')->assertExists($oldPath);

        $updatedActivity = Activity::query()
            ->where('log_name', 'user_attachments')
            ->where('event', 'updated')
            ->where('subject_id', $attachmentId)
            ->latest('id')
            ->first();

        $this->assertNotNull($updatedActivity);
        $this->assertSame($this->admin->id, $updatedActivity->causer_id);
        $this->assertSame(
            'تم تحديث المرفق (السيرة الذاتية 2026) للمستخدم (أحمد الموظف) بواسطة (مدير النظام).',
            $updatedActivity->description
        );

        // Replace file via multipart POST with _method=PATCH
        $this->post("/api/v1/users/{$employee->id}/attachments/{$attachmentId}", [
            '_method' => 'PATCH',
            'name' => 'السيرة الذاتية النهائية',
            'file' => UploadedFile::fake()->image('final-cv.png'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.name', 'السيرة الذاتية النهائية');

        $newPath = UserAttachment::findOrFail($attachmentId)->file_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);

        // Delete attachment -> removes DB record and file
        $this->deleteJson("/api/v1/users/{$employee->id}/attachments/{$attachmentId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('user_attachments', ['id' => $attachmentId]);
        Storage::disk('local')->assertMissing($newPath);

        $deletedActivity = Activity::query()
            ->where('log_name', 'user_attachments')
            ->where('event', 'deleted')
            ->where('subject_id', $attachmentId)
            ->latest('id')
            ->first();

        $this->assertNotNull($deletedActivity);
        $this->assertSame($this->admin->id, $deletedActivity->causer_id);
        $this->assertSame(
            'تم حذف المرفق (السيرة الذاتية النهائية) للمستخدم (أحمد الموظف) بواسطة (مدير النظام).',
            $deletedActivity->description
        );
    }

    public function test_rejects_invalid_files_and_supports_switching_storage_disk_via_config(): void
    {
        $employee = User::withoutEvents(fn () => User::factory()->create(['must_change_password' => false]));

        // Reject unsupported file type
        $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'ملف غير مسموح',
            'file' => UploadedFile::fake()->create('script.php', 10, 'application/x-httpd-php'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        // Switch storage disk dynamically (e.g., future AWS S3 migration) without changing module code
        Storage::fake('s3');
        config()->set('filesystems.attachments_disk', 's3');

        $s3Response = $this->post("/api/v1/users/{$employee->id}/attachments", [
            'name' => 'عقد العمل',
            'file' => UploadedFile::fake()->create('contract.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $record = UserAttachment::findOrFail($s3Response->json('data.id'));
        Storage::disk('s3')->assertExists($record->file_path);
        Storage::disk('local')->assertMissing($record->file_path);

        // Requires authentication
        auth()->forgetGuards();
        $this->getJson("/api/v1/users/{$employee->id}/attachments")->assertUnauthorized();
    }

    public function test_can_list_all_users_attachments_with_search_and_user_filter(): void
    {
        $firstEmployee = User::withoutEvents(
            fn () => User::factory()->create(['name' => 'خالد العلي', 'must_change_password' => false])
        );
        $secondEmployee = User::withoutEvents(
            fn () => User::factory()->create(['name' => 'نورة السعيد', 'must_change_password' => false])
        );

        $this->post("/api/v1/users/{$firstEmployee->id}/attachments", [
            'name' => 'السيرة الذاتية',
            'file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post("/api/v1/users/{$secondEmployee->id}/attachments", [
            'name' => 'صورة الهوية',
            'file' => UploadedFile::fake()->image('id.png'),
        ], ['Accept' => 'application/json'])->assertCreated();

        // List attachments for all users
        $allResponse = $this->getJson('/api/v1/users/attachments');
        $allResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.user.id', $secondEmployee->id)
            ->assertJsonPath('data.0.user.name', 'نورة السعيد')
            ->assertJsonPath('data.1.user.id', $firstEmployee->id)
            ->assertJsonPath('data.1.user.name', 'خالد العلي');

        // Search by attachment name
        $this->getJson('/api/v1/users/attachments?search='.urlencode('السيرة'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'السيرة الذاتية');

        // Search by owner user name
        $this->getJson('/api/v1/users/attachments?search='.urlencode('نورة'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.user.name', 'نورة السعيد');

        // Filter by user_id
        $this->getJson("/api/v1/users/attachments?user_id={$firstEmployee->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.user_id', $firstEmployee->id);

        // Requires authentication
        auth()->forgetGuards();
        $this->getJson('/api/v1/users/attachments')->assertUnauthorized();
    }
}
