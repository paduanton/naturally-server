<?php
declare(strict_types=1);
namespace Tests\Integration;
use App\Modules\Identity\Infrastructure\Persistence\User;
use Illuminate\Cache\RateLimiter;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use Tests\Support\BrowserTestCase;
#[CoversDirectoryRecursively(__DIR__.'/../../app/Modules/Identity')]
#[UsesDirectoryRecursively(__DIR__.'/../../app')]
#[UsesDirectoryRecursively(__DIR__.'/../../config')]
#[UsesDirectoryRecursively(__DIR__.'/../../bootstrap')]
#[UsesDirectoryRecursively(__DIR__.'/../../routes')]
final class PublicReadBudgetsTest extends BrowserTestCase
{
    public function testPublicBudgetDoesNotResetWhenTheUsernameChanges(): void
    {
        $this->browser('GET','/api/v1/users/missing.user')->assertNotFound();
        $this->consumeRateLimit('identity-public-profile', 119);
        $this->browser('GET','/api/v1/users/another.user')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code','rate_limited');
    }
    public function testDirectoryBudgetFollowsTheActorAcrossClientAddresses(): void
    {
        $password = bin2hex(random_bytes(24)); $user = User::factory()->create(['password'=>$password]);
        $this->bootstrapBrowser(); $this->browser('POST','/api/v1/auth/login',['email'=>$user->email,'password'=>$password])->assertNoContent();
        $this->browser('GET','/api/v1/users')->assertOk();
        $this->consumeRateLimit('identity-directory', 59);
        $this->browserIp = '2001:db8:'.bin2hex(random_bytes(2)).'::1';
        $this->browser('GET','/api/v1/users')->assertStatus(429)->assertHeader('Retry-After');
    }
    public function testARealRedisOutageDoesNotBypassThePublicReadBudget(): void
    {
        $config = $this->app->make('config');
        $config->set('database.redis.outage',array_replace($config->get('database.redis.cache'),['host'=>'redis','port'=>1,'timeout'=>0.1,'read_timeout'=>0.1,'retry_interval'=>0,'max_retries'=>0]));
        $config->set('cache.stores.outage',['driver'=>'redis','connection'=>'outage']);
        $original = $this->app->make(RateLimiter::class);
        $outage = new RateLimiter($this->app->make('cache')->store('outage'));
        $outage->for('identity-public-profile',$original->limiter('identity-public-profile')??static fn () => \Illuminate\Cache\RateLimiting\Limit::perMinute(120));
        $this->app->instance(RateLimiter::class,$outage);
        $this->browser('GET','/api/v1/users/missing.user')->assertStatus(503)->assertJsonPath('code','service_unavailable');
    }
}
