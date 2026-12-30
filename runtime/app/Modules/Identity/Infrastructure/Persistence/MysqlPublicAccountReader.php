<?php
declare(strict_types=1);
namespace App\Modules\Identity\Infrastructure\Persistence;
use App\Modules\Identity\Application\DirectoryPage;
use App\Modules\Identity\Application\SessionActor;
use Illuminate\Support\Facades\DB;
use App\Modules\Identity\Application\PublicAccountReader;
use App\Modules\Identity\Application\PublicProfileData;
use App\Modules\Identity\Domain\DirectoryWindow;
use App\Modules\Identity\Domain\DirectorySearch;
use App\Modules\Identity\Domain\Username;
final class MysqlPublicAccountReader implements PublicAccountReader
{
    public function profile(Username $username): ?PublicProfileData
    {
        $row = User::query()->where('username',$username->value)->first(['id','name','username']);
        return $row === null ? null : new PublicProfileData((int)$row->id,$row->name,$row->username);
    }
    public function page(DirectoryWindow $window, DirectorySearch $search,SessionActor $actor): DirectoryPage
    {
        return DB::transaction(static function () use ($window,$search,$actor): DirectoryPage {
            SessionOwnerLock::acquire($actor);
            $query = User::query();
            if ($search->value !== '') {
                $pattern = '%'.str_replace(['!','%','_'],['!!','!%','!_'],$search->value).'%';
                $query->where(static function ($query) use ($pattern): void {
                    $query->whereRaw("name LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw("username LIKE ? ESCAPE '!'",[$pattern]);
                });
            }
            $rows = $query->orderBy($window->column,$window->direction)->orderBy('id',$window->direction)
                ->offset($window->offset())->limit($window->perPage + 1)->get(['id','name','username']);
            $items = $rows->take($window->perPage)->map(static fn (User $row): PublicProfileData => new PublicProfileData((int)$row->id,$row->name,$row->username))->all();
            return new DirectoryPage($items,$window->page,$window->perPage,$rows->count()>$window->perPage);
        });
    }
}
