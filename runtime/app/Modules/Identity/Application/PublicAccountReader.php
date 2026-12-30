<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\DirectoryWindow;
use App\Modules\Identity\Domain\DirectorySearch;
use App\Modules\Identity\Domain\Username;
interface PublicAccountReader
{
    public function profile(Username $username): ?PublicProfileData;
    public function page(DirectoryWindow $window, DirectorySearch $search,SessionActor $actor): DirectoryPage;
}
