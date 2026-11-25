<?php

namespace Tests\Unit\Users;

use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\Users\Application\Actions\CreateUserAttachmentAction;
use App\Modules\Users\Application\Actions\DeleteUserAttachmentAction;
use App\Modules\Users\Application\Actions\FindUserAttachmentAction;
use App\Modules\Users\Application\Actions\ServeUserAttachmentAction;
use App\Modules\Users\Application\Actions\UpdateUserAttachmentAction;
use App\Modules\Users\Application\DTOs\CreateUserAttachmentDTO;
use App\Modules\Users\Application\DTOs\UpdateUserAttachmentDTO;
use App\Modules\Users\Domain\Exceptions\UserAttachmentNotFoundException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Illuminate\Http\UploadedFile;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UserAttachmentActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_create_attachment_throws_404_when_user_not_found(): void
    {
        $userRepo = Mockery::mock(UserRepositoryInterface::class);
        $attachmentRepo = Mockery::mock(UserAttachmentRepositoryInterface::class);
        $storage = Mockery::mock(FileStorageInterface::class);

        $userRepo->shouldReceive('findById')->once()->with(999)->andReturn(null);
        $storage->shouldNotReceive('store');

        $action = new CreateUserAttachmentAction($userRepo, $attachmentRepo, $storage);

        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(new CreateUserAttachmentDTO(
            userId: 999,
            name: 'السيرة الذاتية',
            file: UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
            uploadedBy: 1,
        ));
    }

    public function test_create_attachment_cleans_up_stored_file_when_repository_fails(): void
    {
        $userRepo = Mockery::mock(UserRepositoryInterface::class);
        $attachmentRepo = Mockery::mock(UserAttachmentRepositoryInterface::class);
        $storage = Mockery::mock(FileStorageInterface::class);

        $user = new User;
        $user->id = 5;
        $file = UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf');

        $userRepo->shouldReceive('findById')->once()->with(5)->andReturn($user);
        $storage->shouldReceive('store')->once()->with($file, 'users/5/attachments')->andReturn('users/5/attachments/uuid.pdf');
        $attachmentRepo->shouldReceive('create')->once()->andThrow(new RuntimeException('DB error'));
        $storage->shouldReceive('delete')->once()->with('users/5/attachments/uuid.pdf')->andReturn(true);

        $action = new CreateUserAttachmentAction($userRepo, $attachmentRepo, $storage);

        $this->expectException(RuntimeException::class);

        $action->execute(new CreateUserAttachmentDTO(
            userId: 5,
            name: 'السيرة الذاتية',
            file: $file,
            uploadedBy: 1,
        ));
    }

    public function test_update_attachment_replaces_file_and_deletes_old_file(): void
    {
        $userRepo = Mockery::mock(UserRepositoryInterface::class);
        $attachmentRepo = Mockery::mock(UserAttachmentRepositoryInterface::class);
        $storage = Mockery::mock(FileStorageInterface::class);

        $user = new User;
        $user->id = 5;

        $attachment = new UserAttachment;
        $attachment->id = 10;
        $attachment->user_id = 5;
        $attachment->name = 'السيرة الذاتية';
        $attachment->file_path = 'users/5/attachments/old.pdf';

        $updatedAttachment = new UserAttachment;
        $updatedAttachment->id = 10;
        $updatedAttachment->user_id = 5;
        $updatedAttachment->name = 'السيرة الذاتية المحدثة';
        $updatedAttachment->file_path = 'users/5/attachments/new.pdf';

        $newFile = UploadedFile::fake()->create('new-cv.pdf', 120, 'application/pdf');

        $userRepo->shouldReceive('findById')->once()->with(5)->andReturn($user);
        $attachmentRepo->shouldReceive('findForUser')->once()->with(5, 10)->andReturn($attachment);
        $storage->shouldReceive('store')->once()->with($newFile, 'users/5/attachments')->andReturn('users/5/attachments/new.pdf');
        $attachmentRepo->shouldReceive('update')->once()->with($attachment, [
            'name' => 'السيرة الذاتية المحدثة',
            'file_path' => 'users/5/attachments/new.pdf',
        ])->andReturn($updatedAttachment);
        $storage->shouldReceive('delete')->once()->with('users/5/attachments/old.pdf')->andReturn(true);

        $findAction = new FindUserAttachmentAction($userRepo, $attachmentRepo);
        $action = new UpdateUserAttachmentAction($findAction, $attachmentRepo, $storage);

        $result = $action->execute(5, 10, new UpdateUserAttachmentDTO(
            name: 'السيرة الذاتية المحدثة',
            file: $newFile,
        ));

        $this->assertSame('users/5/attachments/new.pdf', $result->file_path);
    }

    public function test_delete_attachment_removes_record_and_file(): void
    {
        $userRepo = Mockery::mock(UserRepositoryInterface::class);
        $attachmentRepo = Mockery::mock(UserAttachmentRepositoryInterface::class);
        $storage = Mockery::mock(FileStorageInterface::class);

        $user = new User;
        $user->id = 5;

        $attachment = new UserAttachment;
        $attachment->id = 10;
        $attachment->user_id = 5;
        $attachment->file_path = 'users/5/attachments/cv.pdf';

        $userRepo->shouldReceive('findById')->once()->with(5)->andReturn($user);
        $attachmentRepo->shouldReceive('findForUser')->once()->with(5, 10)->andReturn($attachment);
        $attachmentRepo->shouldReceive('delete')->once()->with($attachment);
        $storage->shouldReceive('delete')->once()->with('users/5/attachments/cv.pdf')->andReturn(true);

        $findAction = new FindUserAttachmentAction($userRepo, $attachmentRepo);
        $action = new DeleteUserAttachmentAction($findAction, $attachmentRepo, $storage);

        $action->execute(5, 10);
    }

    public function test_serve_attachment_throws_404_when_file_missing_in_storage(): void
    {
        $userRepo = Mockery::mock(UserRepositoryInterface::class);
        $attachmentRepo = Mockery::mock(UserAttachmentRepositoryInterface::class);
        $storage = Mockery::mock(FileStorageInterface::class);

        $user = new User;
        $user->id = 5;

        $attachment = new UserAttachment;
        $attachment->id = 10;
        $attachment->user_id = 5;
        $attachment->name = 'السيرة الذاتية';
        $attachment->file_path = 'users/5/attachments/missing.pdf';

        $userRepo->shouldReceive('findById')->once()->with(5)->andReturn($user);
        $attachmentRepo->shouldReceive('findForUser')->once()->with(5, 10)->andReturn($attachment);
        $storage->shouldReceive('exists')->once()->with('users/5/attachments/missing.pdf')->andReturn(false);

        $findAction = new FindUserAttachmentAction($userRepo, $attachmentRepo);
        $action = new ServeUserAttachmentAction($findAction, $storage);

        $this->expectException(UserAttachmentNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(5, 10);
    }
}
