<?php

namespace Tests\Unit\Support;

use App\Support\QueueWorkerConfiguration;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class QueueWorkerConfigurationTest extends TestCase
{
    public function test_auto_uses_all_available_cpu_cores(): void
    {
        Config::set('performance.queue_workers', 'auto');

        $configuration = new QueueWorkerConfiguration(8);

        $this->assertSame('auto', $configuration->configured_workers('default'));
        $this->assertSame(8, $configuration->worker_count('default'));
    }

    public function test_explicit_worker_count_can_reserve_cpu_capacity(): void
    {
        Config::set('performance.queue_workers', '3');

        $this->assertSame(3, (new QueueWorkerConfiguration(8))->worker_count('default'));
    }

    public function test_zero_is_an_alias_for_auto(): void
    {
        Config::set('performance.queue_workers', '0');

        $this->assertSame(8, (new QueueWorkerConfiguration(8))->worker_count('default'));
    }

    public function test_matomo_has_an_independent_worker_setting(): void
    {
        Config::set('performance.queue_workers', '8');
        Config::set('performance.matomo_queue_workers', '2');

        $configuration = new QueueWorkerConfiguration(8);

        $this->assertSame(8, $configuration->worker_count('default'));
        $this->assertSame(2, $configuration->worker_count('matomo'));
    }
}
