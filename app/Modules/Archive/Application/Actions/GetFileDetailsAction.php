<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;

class GetFileDetailsAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
    ) {}

    /**
     * @throws FileNotFoundException
     */
    public function execute(int $fileId): File
    {
        $file = $this->fileRepository->findById($fileId);

        if ($file === null) {
            throw new FileNotFoundException;
        }

        return $file;
    }
}
