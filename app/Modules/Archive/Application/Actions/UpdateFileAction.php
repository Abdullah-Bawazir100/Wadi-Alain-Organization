<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\UpdateFileDTO;
use App\Modules\Archive\Domain\Exceptions\DuplicateFileNameException;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Exceptions\FileOperationConflictException;
use App\Modules\Archive\Domain\Exceptions\InvalidFileExtensionChangeException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Archive\Presentation\API\Requests\ArchiveFileUploadValidation;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class UpdateFileAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @throws FileNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws FileOperationConflictException
     * @throws InvalidFileExtensionChangeException
     * @throws DuplicateFileNameException
     */
    public function execute(UpdateFileDTO $dto, ?User $actor = null): File
    {
        $file = $this->fileRepository->findById($dto->fileId);

        if ($file === null) {
            throw new FileNotFoundException;
        }

        $this->accessGuard->assertCanUpdateFile($actor, $file);

        if (in_array($file->status, [File::STATUS_PENDING, File::STATUS_UPLOADING], true)) {
            throw FileOperationConflictException::inFlightUpload((string) $file->original_name);
        }

        $oldName = (string) $file->original_name;
        $resolvedName = $this->resolvePreservedFileName($dto->originalName, $file);

        if ($resolvedName === $oldName) {
            return $file;
        }

        if ($this->fileRepository->existsWithNameInFolder($resolvedName, (int) $file->folder_id, (int) $file->id)) {
            throw new DuplicateFileNameException($resolvedName);
        }

        $updatedFile = $this->fileRepository->updateOriginalName($file, $resolvedName);

        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::UPDATED->value,
            description: "تم تحديث اسم ملف الأرشيف من ({$oldName}) إلى ({$updatedFile->original_name}).",
            subject: $updatedFile,
            causer: $actor,
            properties: [
                'file_id' => $updatedFile->id,
                'folder_id' => $updatedFile->folder_id,
                'old_name' => $oldName,
                'new_name' => $updatedFile->original_name,
            ],
        ));

        return $updatedFile;
    }

    /**
     * Preserve the existing file extension when omitted and prevent changing to a different or blocked extension.
     */
    private function resolvePreservedFileName(string $requestedName, File $file): string
    {
        $trimmed = trim($requestedName);
        $existingExtension = strtolower(trim((string) ($file->extension ?: pathinfo((string) $file->original_name, PATHINFO_EXTENSION))));
        $requestedExtension = strtolower((string) pathinfo($trimmed, PATHINFO_EXTENSION));

        if ($existingExtension === '') {
            if ($requestedExtension !== '' && ArchiveFileUploadValidation::isBlockedExtension($requestedExtension)) {
                throw InvalidFileExtensionChangeException::blockedExtension();
            }

            return $trimmed;
        }

        if ($requestedExtension === '') {
            return rtrim($trimmed, '.').'.'.$existingExtension;
        }

        if (ArchiveFileUploadValidation::isBlockedExtension($requestedExtension)) {
            throw InvalidFileExtensionChangeException::blockedExtension();
        }

        if ($requestedExtension !== $existingExtension) {
            throw InvalidFileExtensionChangeException::cannotChangeExtension($existingExtension);
        }

        $stem = substr($trimmed, 0, -strlen('.'.$requestedExtension));

        return $stem.'.'.$existingExtension;
    }
}
