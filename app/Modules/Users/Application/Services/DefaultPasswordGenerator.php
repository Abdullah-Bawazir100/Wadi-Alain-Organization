<?php

namespace App\Modules\Users\Application\Services;

use Illuminate\Support\Str;

class DefaultPasswordGenerator
{
    public function generate(int $length = 10): string
    {
        return Str::password(
            length: $length,
            letters: true,
            numbers: true,
            symbols: false,
            spaces: false,
        );
    }
}
