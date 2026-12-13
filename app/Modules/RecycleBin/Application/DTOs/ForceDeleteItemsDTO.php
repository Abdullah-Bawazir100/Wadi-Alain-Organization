<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class ForceDeleteItemsDTO
{
    /**
     * @param  list<int>  $ids
     */
    public function __construct(
        public array $ids,
    ) {}
}
