<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Shared\Infrastructure\RuntimeApplicationFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
final class RecipeContractTest extends TestCase
{
    public function createApplication(): Application
    {
        $application = RuntimeApplicationFactory::fromEnvironment(dirname(__DIR__, 2));
        $application->make(Kernel::class)->bootstrap();

        return $application;
    }

    public function testOpenApiDescribesThePublishedRoutesAndUsesOnlyValidLocalReferences(): void
    {
        $file = $this->app->resourcePath('contracts/recipes.openapi.json');
        self::assertFileExists($file);
        $spec = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('3.1.0', $spec['openapi']);
        $routes = [];
        foreach ($this->app->make('router')->getRoutes() as $route) {
            if (!str_starts_with($route->getName() ?? '', 'recipes.')) { continue; }
            foreach ($route->methods() as $method) {
                if ($method !== 'HEAD') { $routes[] = strtolower($method).' /'.$route->uri(); }
            }
        }
        $documented = [];
        $operationIds = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $documented[] = $method.' '.$path;
                $operationIds[] = $operation['operationId'];
                self::assertSame($method === 'get' ? [] : [['sessionCookie' => [], 'csrfToken' => []]], $operation['security']);
            }
        }
        sort($routes);
        sort($documented);
        self::assertSame($routes, $documented);
        self::assertCount(count($operationIds), array_unique($operationIds));
        self::assertSame(['id', 'name', 'username'], array_keys($spec['components']['schemas']['Author']['properties']));
        self::assertArrayNotHasKey('user_id', $spec['components']['schemas']['RecipeCreate']['properties']);
        self::assertArrayNotHasKey('content', $spec['paths']['/api/v1/recipes/{recipe}']['delete']['responses'][204]);
        array_walk_recursive($spec, static function ($value, $key) use ($spec): void {
            if ($key !== '$ref') { return; }
            self::assertStringStartsWith('#/', $value);
            $node = $spec;
            foreach (explode('/', substr($value, 2)) as $part) {
                self::assertArrayHasKey($part, $node);
                $node = $node[$part];
            }
        });
    }
}
