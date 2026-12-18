<?php
declare(strict_types=1);
namespace Tests\Unit;
use App\Modules\Identity\Domain\DirectoryWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
#[CoversClass(DirectoryWindow::class)]
final class DirectoryWindowTest extends TestCase
{
    public function testDefaultsAndStableAllowedOrders(): void
    {
        $window = DirectoryWindow::fromValues();
        self::assertSame([1,20,'username','asc',0], [$window->page,$window->perPage,$window->column,$window->direction,$window->offset()]);
        foreach (['username','name','-username','-name'] as $sort) {
            $window = DirectoryWindow::fromValues(3,100,$sort);
            self::assertSame(200,$window->offset());
            self::assertSame(ltrim($sort,'-'),$window->column);
            self::assertSame(str_starts_with($sort,'-')?'desc':'asc',$window->direction);
        }
        self::assertSame(999900,DirectoryWindow::fromValues(10000,100)->offset());
    }
    #[DataProvider('invalidWindows')]
    public function testInvalidWindowsCannotReachPersistence(int $page,int $size,string $sort): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DirectoryWindow::fromValues($page,$size,$sort);
    }
    public static function invalidWindows(): array
    {
        return [[0,20,'username'],[-1,20,'username'],[10001,20,'username'],[1,0,'name'],[1,101,'name'],[1,20,'email'],[1,20,'id desc'],[1,20,'NAME'],[1,20,'--name'],[1,20,'']];
    }
}
