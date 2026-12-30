<?php

declare(strict_types=1);

namespace App\Modules\Recipes\Infrastructure\Persistence;

use App\Modules\Identity\Application\AuthorSelection;
use App\Modules\Identity\Application\InactiveSession;
use App\Modules\Identity\Application\PublicAuthorReader;
use App\Modules\Identity\Application\SessionActor;
use App\Modules\Recipes\Application\RecipeData;
use App\Modules\Recipes\Application\RecipeMetadataMutation;
use App\Modules\Recipes\Application\RecipePatch;
use Illuminate\Support\Facades\DB;

final readonly class MysqlRecipeMetadataMutation implements RecipeMetadataMutation
{
    public function __construct(private OwnedRecipeLock $owners, private PublicAuthorReader $authors) {}

    public function patch(SessionActor $actor, int $id, RecipePatch $patch): RecipeData
    {
        return DB::transaction(function () use ($actor, $id, $patch): RecipeData {
            $recipe = $this->owners->acquire($actor, $id);
            $authors = $this->authors->byIds(new AuthorSelection([$actor->actorId]));
            if ($authors === []) { throw new InactiveSession(); }
            $content = $patch->apply(RecipeProjection::data($recipe, $authors[0]));
            $recipe->forceFill(RecipeProjection::attributes($content))->save();

            return RecipeProjection::data($recipe, $authors[0]);
        });
    }
}
