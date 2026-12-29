<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Http;

use App\Modules\Recipes\Application\BrowseRecipes;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final readonly class RecipeDirectory
{
    public function __construct(private BrowseRecipes $recipes) {}

    public function __invoke(RecipeQueryRequest $request): JsonResponse
    {
        try {
            $page = $this->recipes->handle($request->inputData());
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['query' => ['Invalid recipe selection.']]);
        }

        return new JsonResponse([
            'data' => array_map(RecipeResource::data(...), $page->items),
            'meta' => ['page' => $page->page, 'per_page' => $page->perPage, 'has_more' => $page->hasMore],
        ]);
    }
}
