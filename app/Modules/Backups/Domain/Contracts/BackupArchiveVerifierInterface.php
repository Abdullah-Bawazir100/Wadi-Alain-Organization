<?php

namespace App\Modules\Backups\Domain\Contracts;

use App\Modules\Backups\Domain\Exceptions\BackupCorruptedException;

interface BackupArchiveVerifierInterface
{
    /**
     * Verify that the ZIP backup archive exists, is structurally sound,
     * and contains a non-empty SQL database dump.
     *
     * @throws BackupCorruptedException
     */
    public function verify(string $disk, string $path): void;
}
