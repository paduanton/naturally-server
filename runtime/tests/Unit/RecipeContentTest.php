<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Recipes\Domain\RecipeContent;
use App\Modules\Recipes\Domain\RecipeText;
use App\Modules\Recipes\Domain\YoutubeUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeContent::class)]
#[CoversClass(RecipeText::class)]
#[CoversClass(YoutubeUrl::class)]
final class RecipeContentTest extends TestCase
{
    private function content(array $changes = []): RecipeContent
    {
        return new RecipeContent(...array_replace([
            'title' => ' Synthetic recipe ', 'description' => ' Synthetic description ',
            'cookingTimeSeconds' => 600, 'category' => 'healthy', 'mealType' => 'lunch',
            'yields' => '2', 'cost' => 1, 'complexity' => 2, 'youtubeVideoUrl' => null, 'notes' => null,
        ], $changes));
    }

    public function testMetadataMatchesTheSchemaAndNormalizesDecimalYieldsWithoutFloatingPoint(): void
    {
        $recipe = $this->content(['yields' => '2.5', 'cookingTimeSeconds' => 90000, 'notes' => "  Two steps.\nServe warm.  "]);
        self::assertSame('Synthetic recipe', $recipe->title);
        self::assertSame('Synthetic description', $recipe->description);
        self::assertSame('2.50', $recipe->yields);
        self::assertSame(90000, $recipe->cookingTimeSeconds);
        self::assertSame('healthy', $recipe->category->value);
        self::assertSame('lunch', $recipe->mealType->value);
        self::assertSame("Two steps.\nServe warm.", $recipe->notes);
        self::assertNull($this->content(['notes' => ' '])->notes);
        self::assertSame('0.01', $this->content(['yields' => '0.01', 'cookingTimeSeconds' => 0])->yields);
        self::assertSame('999999.99', $this->content(['yields' => '999999.99', 'cost' => 5, 'complexity' => 5])->yields);
    }

    #[DataProvider('invalidContent')]
    public function testInvalidMetadataCannotBecomeARecipe(array $changes): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->content($changes);
    }

    public static function invalidContent(): array
    {
        return [
            'blank title' => [['title' => ' ']], 'long title' => [['title' => str_repeat('a', 256)]],
            'blank description' => [['description' => ' ']], 'invalid utf8' => [['title' => "\xFF"]],
            'text storage bound' => [['description' => str_repeat('a', 65536)]],
            'null byte in notes' => [['notes' => "mix\0gently"]],
            'negative duration' => [['cookingTimeSeconds' => -1]], 'duration overflow' => [['cookingTimeSeconds' => 4294967296]],
            'unknown category' => [['category' => 'unrecognized']], 'unknown meal' => [['mealType' => 'unrecognized']],
            'zero yield' => [['yields' => '0.00']], 'yield overflow' => [['yields' => '1000000']],
            'yield precision' => [['yields' => '1.001']], 'yield exponent' => [['yields' => '1e2']],
            'yield leading zero' => [['yields' => '01']], 'low cost' => [['cost' => 0]],
            'high cost' => [['cost' => 6]], 'low complexity' => [['complexity' => 0]],
            'high complexity' => [['complexity' => 6]], 'invalid URL host' => [['youtubeVideoUrl' => 'https://youtube.com.attacker.test/watch']],
            'insecure URL' => [['youtubeVideoUrl' => 'http://youtube.com/watch']],
            'URL control byte' => [['youtubeVideoUrl' => "https://youtube.com/watch\n"]],
            'URL credentials' => [['youtubeVideoUrl' => 'https://user:pass@youtube.com/watch']],
            'URL bound' => [['youtubeVideoUrl' => 'https://youtube.com/'.str_repeat('a', 2048)]],
            'nonstandard video port' => [['youtubeVideoUrl' => 'https://youtube.com:8443/watch']],
        ];
    }

    public function testSelectedYoutubeHostsAreMetadataAndDoNotRequireNetworkResolution(): void
    {
        foreach (['https://www.youtube.com/watch?v=synthetic', 'https://youtu.be:443/synthetic', 'https://m.youtube.com/watch?v=synthetic'] as $url) {
            self::assertSame($url, $this->content(['youtubeVideoUrl' => $url])->youtubeVideoUrl);
        }
    }

    public function testVideoMetadataRequiresAnAbsoluteParseableHttpsUrl(): void
    {
        self::assertFalse(YoutubeUrl::isValid('https:/watch'));
        self::assertFalse(YoutubeUrl::isValid('https://youtu.be:65536/watch'));
    }
}
