<?php
declare(strict_types=1);
namespace App\Modules\Identity\Domain;
final readonly class DirectorySearch
{
    private function __construct(public string $value) {}
    public static function fromString(string $value): self
    {
        if (!mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8') > 100 || preg_match('/\p{Cc}/u',$value) === 1) {
            throw new \InvalidArgumentException('Invalid directory search.');
        }
        $value = trim(preg_replace('/\s+/u',' ',$value));
        return new self(mb_strtolower($value,'UTF-8'));
    }
}
