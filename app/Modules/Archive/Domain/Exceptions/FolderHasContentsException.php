<?php

namespace App\Modules\Archive\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class FolderHasContentsException extends DomainException
{
    public function __construct(
        public readonly int $foldersCount,
        public readonly int $subfoldersCount,
        public readonly int $filesCount,
        ?string $folderName = null,
    ) {
        $details = [];

        if ($subfoldersCount > 0) {
            $details[] = "{$subfoldersCount} مجلد فرعي";
        }

        if ($filesCount > 0) {
            $details[] = "{$filesCount} ملف";
        }

        $detailsText = implode(' و', $details);

        $message = ($foldersCount === 1 && $folderName !== null)
            ? "المجلد ({$folderName}) غير فارغ ويحتوي على {$detailsText}. يرجى تأكيد الحذف لنقل المجلد وكامل محتوياته إلى سلة المحذوفات."
            : "المجلدات المحددة غير فارغة وتحتوي على {$detailsText}. يرجى تأكيد الحذف لنقلها وكامل محتوياتها إلى سلة المحذوفات.";

        parent::__construct(
            message: $message,
            code: 409,
        );
    }

    /**
     * @return array{
     *     code: string,
     *     requires_confirmation: bool,
     *     folders_count: int,
     *     subfolders_count: int,
     *     files_count: int
     * }
     */
    public function errors(): array
    {
        return [
            'code' => 'FOLDER_HAS_CONTENTS',
            'requires_confirmation' => true,
            'folders_count' => $this->foldersCount,
            'subfolders_count' => $this->subfoldersCount,
            'files_count' => $this->filesCount,
        ];
    }
}
