<?php
declare(strict_types=1);
namespace App\Modules\Recipes\Domain;
final class YoutubeUrl
{
    public static function isValid(string $url): bool
    {
        $parts=parse_url($url);
        if ($parts===false || ($parts['scheme'] ?? '')!=='https' || !isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port']!==443)) {
            return false;
        }
        $host=strtolower($parts['host']);
        return $host==='youtu.be' || $host==='youtube.com' || str_ends_with($host,'.youtube.com');
    }
}
