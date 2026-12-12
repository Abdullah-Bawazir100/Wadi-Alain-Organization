<?php

namespace App\Shared\Mail\Renderers;

use Illuminate\Contracts\View\Factory as ViewFactory;

class BladeEmailViewRenderer
{
    public function __construct(
        private readonly ViewFactory $viewFactory,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data = []): string
    {
        return $this->viewFactory->make($view, $data)->render();
    }
}
