<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
final readonly class PublicProfileData
{
    public function __construct(public int $id,public string $name,public string $username) {}
}
