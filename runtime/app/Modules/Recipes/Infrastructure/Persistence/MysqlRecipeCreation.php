<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Identity\Application\SessionAuthorization;
use App\Modules\Recipes\Application\RecipeCreation;
use App\Modules\Recipes\Application\RecipeData;
use App\Modules\Recipes\Domain\RecipeContent;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeCreation implements RecipeCreation
{
    public function __construct(private SessionAuthorization $sessions, private PublicAuthorReader $authors) {}

    public function create(SessionActor $actor, RecipeContent $content): RecipeData
    {
        return DB::transaction(function () use ($actor, $content): RecipeData {
            $this->sessions->lock($actor);
            $recipe = new Recipe();
            $recipe->forceFill([
                'user_id' => $actor->actorId, 'title' => $content->title, 'description' => $content->description,
                'cooking_time_seconds' => $content->cookingTimeSeconds, 'category' => $content->category,
                'meal_type' => $content->mealType, 'yields' => $content->yields, 'cost' => $content->cost,
                'complexity' => $content->complexity, 'youtube_video_url' => $content->youtubeVideoUrl, 'notes' => $content->notes,
            ])->save();
            $authors = $this->authors->byIds(new AuthorSelection([$actor->actorId]));
            if (count($authors) !== 1) {
                throw new \LogicException('The locked recipe author is unavailable.');
            }

            return RecipeProjection::data($recipe, $authors[0]);
        });
    }
}
