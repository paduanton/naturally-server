<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Identity\Infrastructure\Persistence\User;
use App\Modules\Recipes\Infrastructure\Persistence\Recipe;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Process;
use Tests\Support\DatabaseTestCase;

#[CoversNothing]
final class RecipeConcurrencyTest extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Recipes';

    public function testOverlappingReplacementsLeaveOneCompleteOrderedCollection(): void
    {
        $user = User::factory()->create();
        $recipe = Recipe::factory()->forAuthor($user->id)->create();
        $this->app->make('auth')->guard('web')->login($user);
        $session = $this->app->make('session')->driver();
        $session->save();
        $db = $this->database->connection();
        $inputs = [
            [['measure' => '1 cup', 'description' => 'Rice'], ['measure' => '2 cups', 'description' => 'Water']],
            [['measure' => '1 tsp', 'description' => 'Cumin'], ['measure' => '2 tsp', 'description' => 'Salt'],
                ['measure' => '3 tsp', 'description' => 'Oil']],
        ];
        $common = ['prefix' => $db->getTablePrefix(), 'actor' => $user->id, 'session' => $session->getId(), 'recipe' => $recipe->id];
        $directory = '/run/runtime/recipe-race-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $files = [];
        $workers = [];
        try {
            $db->beginTransaction();
            $db->table('users')->where('id', $user->id)->lockForUpdate()->first();
            foreach ($inputs as $index => $ingredients) {
                $file = $directory.'/'.$index.'.json';
                $files[] = $file;
                self::assertTrue(touch($file));
                self::assertTrue(chmod($file, 0600));
                file_put_contents($file, json_encode($common + ['ingredients' => $ingredients], JSON_THROW_ON_ERROR));
                $worker = new Process([PHP_BINARY, dirname(__DIR__).'/Support/recipe-worker.php', $file], dirname(__DIR__, 2), timeout: 20);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                while (!str_contains($worker->getOutput(), 'WAITING') && $worker->isRunning()) {
                    $worker->checkTimeout();
                    usleep(10000);
                }
                self::assertSame("WAITING\n", $worker->getOutput());
            }
            $db->commit();
            foreach ($workers as $worker) {
                self::assertSame(0, $worker->wait());
                self::assertSame("WAITING\nACCEPTED\n", $worker->getOutput());
            }
            $rows = $db->table('ingredients')->where('recipe_id', $recipe->id)->orderBy('position')
                ->get(['position', 'measure', 'description']);
            self::assertSame(range(1, $rows->count()), $rows->pluck('position')->all());
            $stored = $rows->map(static fn (object $row): array => ['measure' => $row->measure, 'description' => $row->description])->all();
            self::assertTrue(in_array($stored, $inputs, true), 'The final ingredients must match a complete replacement.');
        } finally {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            foreach ($workers as $worker) {
                $worker->stop();
            }
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}
