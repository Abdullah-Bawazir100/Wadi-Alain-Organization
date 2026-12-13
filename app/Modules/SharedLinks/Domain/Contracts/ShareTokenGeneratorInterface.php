<?php

namespace App\Modules\SharedLinks\Domain\Contracts;

interface ShareTokenGeneratorInterface
{
    public function generatePlainToken(): string;

    public function hashToken(string $plainToken): string;

    public function buildPublicUrl(string $plainToken): string;
}
