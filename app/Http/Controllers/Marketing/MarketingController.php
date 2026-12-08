<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Marketing\MarketingContentService;
use Inertia\Inertia;
use Inertia\Response;

abstract class MarketingController extends Controller
{
    public function __construct(protected readonly MarketingContentService $content) {}

    /**
     * @param  array<string, mixed>  $seo
     * @param  array<string, mixed>  $props
     */
    protected function page(string $component, array $seo, array $props = []): Response
    {
        return Inertia::render($component, [
            'marketing' => $this->content->shared(),
            'seo' => $this->content->seo($seo),
            ...$props,
        ]);
    }
}
