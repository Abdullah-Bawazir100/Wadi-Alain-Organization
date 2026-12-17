<?php

namespace App\Modules\RecycleBin\Application\DTOs;

use App\Shared\Support\ByteFormatter;

final readonly class RecycleBinFileTypesStatsDTO
{
    public function __construct(
        public int $pdfCount = 0,
        public int $pdfSizeBytes = 0,
        public int $wordCount = 0,
        public int $wordSizeBytes = 0,
        public int $excelCount = 0,
        public int $excelSizeBytes = 0,
        public int $imagesAndOthersCount = 0,
        public int $imagesAndOthersSizeBytes = 0,
    ) {}

    /**
     * @return array{
     *     pdf: array{label: string, count: int, size_bytes: int, size_human: string},
     *     word: array{label: string, count: int, size_bytes: int, size_human: string},
     *     excel: array{label: string, count: int, size_bytes: int, size_human: string},
     *     images_and_others: array{label: string, count: int, size_bytes: int, size_human: string}
     * }
     */
    public function toArray(): array
    {
        return [
            'pdf' => $this->bucket('ملفات PDF', $this->pdfCount, $this->pdfSizeBytes),
            'word' => $this->bucket('مستندات Word', $this->wordCount, $this->wordSizeBytes),
            'excel' => $this->bucket('ملفات Excel', $this->excelCount, $this->excelSizeBytes),
            'images_and_others' => $this->bucket('صور وملفات أخرى', $this->imagesAndOthersCount, $this->imagesAndOthersSizeBytes),
        ];
    }

    /**
     * @return array{label: string, count: int, size_bytes: int, size_human: string}
     */
    private function bucket(string $label, int $count, int $sizeBytes): array
    {
        return [
            'label' => $label,
            'count' => $count,
            'size_bytes' => $sizeBytes,
            'size_human' => ByteFormatter::format($sizeBytes),
        ];
    }
}
