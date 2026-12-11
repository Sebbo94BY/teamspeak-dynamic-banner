<?php

namespace App\Console\Commands;

use App\Support\QueueWorkerConfiguration;
use Illuminate\Console\Command;

class QueueWorkerCount extends Command
{
    protected $signature = 'queue:worker-count {queue=default}';

    protected $description = 'Prints the configured number of parallel workers for a queue.';

    public function handle(QueueWorkerConfiguration $configuration): int
    {
        $this->line((string) $configuration->worker_count($this->argument('queue')));

        return self::SUCCESS;
    }
}
