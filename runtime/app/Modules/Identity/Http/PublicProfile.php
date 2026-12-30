<?php
declare(strict_types=1);
namespace App\Modules\Identity\Http;
use App\Modules\Identity\Application\ReadPublicProfile;
use Illuminate\Http\JsonResponse;
final readonly class PublicProfile
{
    public function __construct(private ReadPublicProfile $profiles) {}
    public function __invoke(\Illuminate\Http\Request $request,string $username): JsonResponse
    {
        StrictReadQuery::validate($request,[]);
        $profile = $this->profiles->handle($username);
        abort_if($profile === null,404);
        return new JsonResponse(['data'=>PublicProfileResource::data($profile)]);
    }
}
