<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\Username;
final readonly class ReadPublicProfile
{
    public function __construct(private PublicAccountReader $accounts) {}
    public function handle(string $username): ?PublicProfileData
    {
        try { $username = Username::fromString($username); }
        catch (\InvalidArgumentException) { return null; }
        return $this->accounts->profile($username);
    }
}
