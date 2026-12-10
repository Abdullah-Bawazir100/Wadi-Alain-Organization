<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class RestoreFilesDTO
{
    public const CONFLICT_FAIL = 'fail';

    public const CONFLICT_RENAME = 'rename';

    /**
     * @param  list<int>  $fileIds
     */
    public function __construct(
        public array $fileIds,
        public string $onConflict = self::CONFLICT_FAIL,
    ) {}
}
