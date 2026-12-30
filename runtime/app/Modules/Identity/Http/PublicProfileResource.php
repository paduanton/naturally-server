<?php
declare(strict_types=1);
namespace App\Modules\Identity\Http;
use App\Modules\Identity\Application\PublicProfileData;
final class PublicProfileResource
{
    public static function data(PublicProfileData $profile): array
    {
        return ['id'=>$profile->id,'name'=>$profile->name,'username'=>$profile->username];
    }
}
