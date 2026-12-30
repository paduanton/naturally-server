<?php
declare(strict_types=1);
namespace App\Modules\Identity\Application;
use App\Modules\Identity\Domain\DirectoryWindow;
use App\Modules\Identity\Domain\DirectorySearch;
final readonly class BrowseAccounts
{
    public function __construct(private PublicAccountReader $accounts) {}
    public function handle(DirectoryInput $input,SessionActor $actor): DirectoryPage
    {
        return $this->accounts->page(DirectoryWindow::fromValues($input->page,$input->perPage,$input->sort), DirectorySearch::fromString($input->query),$actor);
    }
}
