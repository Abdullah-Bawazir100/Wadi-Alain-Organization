<?php

namespace App\Modules\Backups\Domain\Contracts;

interface BackupFingerprintCalculatorInterface
{
    /**
     * Compute a deterministic SHA-256 fingerprint of all backed-up database tables
     * (excluding dump.exclude_tables) and included local user files.
     */
    public function calculate(): string;
}
