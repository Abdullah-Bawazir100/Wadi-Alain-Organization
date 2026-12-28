<?php

namespace App\Modules\Backups\Domain\Contracts;

use App\Modules\Backups\Domain\Exceptions\BackupFailedException;

interface BackupRunnerInterface
{
    /**
     * Execute a full backup into the specified filesystem disk.
     *
     * @throws BackupFailedException
     */
    public function run(string $disk): void;
}
