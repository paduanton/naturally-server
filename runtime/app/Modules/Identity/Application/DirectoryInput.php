<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
final readonly class DirectoryInput
{
    public function __construct(public int $page=1,public int $perPage=20,public string $sort='username',public string $query='') {}
}
