<?php
declare(strict_types=1);
namespace App\Modules\Identity\Http;
use App\Modules\Identity\Application\BrowseAccounts;
use Illuminate\Http\JsonResponse;
final readonly class DirectoryController
{
    public function __construct(private BrowseAccounts $accounts) {}
    public function __invoke(DirectoryRequest $request): JsonResponse
    {
        try { $page = $this->accounts->handle($request->inputData(),new \App\Modules\Identity\Application\SessionActor((int)$request->user()->getAuthIdentifier(),$request->session()->getId())); }
        catch (\App\Modules\Identity\Application\InactiveSession) { throw new \Illuminate\Auth\AuthenticationException(); }
        catch (\InvalidArgumentException) { throw \Illuminate\Validation\ValidationException::withMessages(['query'=>'Invalid read query.']); }
        return new JsonResponse(['data'=>array_map(PublicProfileResource::data(...),$page->items),
            'meta'=>['page'=>$page->page,'per_page'=>$page->perPage,'has_more'=>$page->hasMore]]);
    }
}
