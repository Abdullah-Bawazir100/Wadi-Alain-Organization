<?php

namespace App\Modules\Backups\Domain\Contracts;

use App\Modules\Backups\Domain\Exceptions\BackupFailedException;

interface DatabaseRestorerInterface
{
    /**
     * Stream-restore a SQL dump file into the active database connection.
     *
     * @throws BackupFailedException
     */
    public function restore(string $sqlFilePath): void;
}
