<?php
declare(strict_types=1);
namespace App\Modules\Identity\Http;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
final class StrictReadQuery
{
    /** @param list<string> $allowed */
    public static function validate(Request $request,array $allowed,int $maximumLength = 2048): array
    {
        $raw = (string)$request->server->get('QUERY_STRING','');
        $body = $request->getContent();
        if (strlen($raw)>$maximumLength || preg_match('/%(?![0-9a-f]{2})/i',$raw) === 1 || !in_array($body,['','[]','{}'],true)) {
            throw ValidationException::withMessages(['query'=>'Invalid read query.']);
        }
        $seen = [];
        $values = [];
        foreach (explode('&',$raw) as $part) {
            if ($part === '') { continue; }
            [$encodedKey,$encodedValue] = array_pad(explode('=',$part,2),2,'');
            $key = urldecode($encodedKey);
            if (!in_array($key,$allowed,true) || isset($seen[$key])) {
                throw ValidationException::withMessages(['query'=>'Invalid read query.']);
            }
            $seen[$key] = true;
            $values[$key] = urldecode($encodedValue);
        }
        return $values;
    }
}
