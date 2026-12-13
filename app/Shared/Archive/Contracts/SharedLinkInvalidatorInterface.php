<?php

namespace App\Shared\Archive\Contracts;

interface SharedLinkInvalidatorInterface
{
    /**
     * Revoke active shared links targeting any of the given folders or files inside them.
     *
     * @param  list<int>  $folderIds
     */
    public function revokeForFolders(array $folderIds, ?int $revokedBy = null): void;

    /**
     * Revoke active shared links targeting any of the given files.
     *
     * @param  list<int>  $fileIds
     */
    public function revokeForFiles(array $fileIds, ?int $revokedBy = null): void;

    /**
     * Permanently purge shared links targeting any of the given folders or files inside them.
     *
     * @param  list<int>  $folderIds
     */
    public function purgeForFolders(array $folderIds): void;

    /**
     * Permanently purge shared links targeting any of the given files.
     *
     * @param  list<int>  $fileIds
     */
    public function purgeForFiles(array $fileIds): void;
}
