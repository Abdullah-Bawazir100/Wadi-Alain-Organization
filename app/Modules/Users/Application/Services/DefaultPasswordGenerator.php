<?php

namespace App\Modules\Users\Application\Services;

class DefaultPasswordGenerator
{
    private const LOWERCASE = 'abcdefghijklmnopqrstuvwxyz';

    private const DIGITS = '0123456789';

    public function generate(int $length = 6): string
    {
        $length = max(2, $length);
        $pool = self::LOWERCASE.self::DIGITS;
        $poolMaxIndex = strlen($pool) - 1;

        $characters = [
            self::LOWERCASE[random_int(0, strlen(self::LOWERCASE) - 1)],
            self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
        ];

        for ($i = 2; $i < $length; $i++) {
            $characters[] = $pool[random_int(0, $poolMaxIndex)];
        }

        for ($i = count($characters) - 1; $i > 0; $i--) {
            $swapIndex = random_int(0, $i);
            [$characters[$i], $characters[$swapIndex]] = [$characters[$swapIndex], $characters[$i]];
        }

        return implode('', $characters);
    }
}
