<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
final readonly class DirectoryPage
{
    /** @param list<PublicProfileData> $items */
    public function __construct(public array $items,public int $page,public int $perPage,public bool $hasMore) {}
}
