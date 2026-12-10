<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class RestoreFoldersDTO
{
    public const CONFLICT_FAIL = 'fail';

    public const CONFLICT_RENAME = 'rename';

    /**
     * @param  list<int>  $folderIds
     */
    public function __construct(
        public array $folderIds,
        public bool $includeContents = true,
        public string $onConflict = self::CONFLICT_FAIL,
    ) {}
}
