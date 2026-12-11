<?php

namespace Tests\Unit\Jobs;

use App\Jobs\CheckInstanceHealth;
use App\Jobs\DrawGridSystemOnTemplate;
use App\Jobs\RestartTeamSpeakBot;
use App\Models\Template;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Tests\TestCase;

class QueueConcurrencyTest extends TestCase
{
    public function test_grid_rendering_has_a_long_lived_lock_and_timeout(): void
    {
        $template = new Template;
        $template->id = 42;

        $job = new DrawGridSystemOnTemplate($template);
        $middleware = $job->middleware();

        $this->assertSame(300, $job->uniqueFor);
        $this->assertSame(120, $job->timeout);
        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('template:42:grid', $middleware[0]->key);
        $this->assertSame(180, $middleware[0]->expiresAfter);
    }

    public function test_health_and_restart_operations_share_the_instance_lock(): void
    {
        $health_middleware = (new CheckInstanceHealth(42))->middleware()[0];
        $restart_middleware = (new RestartTeamSpeakBot(42, 123))->middleware()[0];

        $this->assertSame('instance:42', $health_middleware->key);
        $this->assertSame($health_middleware->key, $restart_middleware->key);
        $this->assertTrue($health_middleware->shareKey);
        $this->assertTrue($restart_middleware->shareKey);
        $this->assertSame(120, $health_middleware->expiresAfter);
        $this->assertSame(120, $restart_middleware->expiresAfter);
    }
}
