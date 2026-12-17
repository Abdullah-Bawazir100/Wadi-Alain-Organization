<?php

namespace App\Shared\Support;

final class ByteFormatter
{
    public static function format(int $bytes): string
    {
        $bytes = max(0, $bytes);

        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 2).' KB';
        }

        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 2).' MB';
        }

        return round($bytes / 1073741824, 2).' GB';
    }
}
