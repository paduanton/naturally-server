<?php
declare(strict_types=1);
namespace App\Modules\Identity\Domain;
final readonly class DirectoryWindow
{
    private function __construct(public int $page, public int $perPage, public string $column, public string $direction) {}
    public static function fromValues(int $page = 1, int $perPage = 20, string $sort = 'username'): self
    {
        if ($page < 1 || $page > 10000 || $perPage < 1 || $perPage > 100 || !in_array($sort, ['username','name','-username','-name'], true)) {
            throw new \InvalidArgumentException('Invalid directory selection.');
        }
        return new self($page,$perPage,ltrim($sort,'-'),str_starts_with($sort,'-')?'desc':'asc');
    }
    public function offset(): int { return ($this->page - 1) * $this->perPage; }
}
