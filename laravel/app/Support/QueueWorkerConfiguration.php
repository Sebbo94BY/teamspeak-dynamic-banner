<?php

namespace App\Support;

class QueueWorkerConfiguration
{
    public const AUTO = 'auto';

    public function __construct(private readonly ?int $cpu_cores = null)
    {
    }

    /**
     * Return the number of CPU cores available to this PHP process.
     */
    public function available_cpu_cores(): int
    {
        if (! is_null($this->cpu_cores)) {
            return max(1, $this->cpu_cores);
        }

        if (function_exists('shell_exec') && ! $this->function_is_disabled('shell_exec')) {
            foreach (['nproc', 'getconf _NPROCESSORS_ONLN'] as $command) {
                $output = @shell_exec($command.' 2>/dev/null');
                $cpu_cores = filter_var(trim((string) $output), FILTER_VALIDATE_INT);

                if (is_int($cpu_cores) && $cpu_cores > 0) {
                    return $cpu_cores;
                }
            }
        }

        $cpu_info = @file_get_contents('/proc/cpuinfo');
        $cpu_cores = is_string($cpu_info) ? preg_match_all('/^processor\s*:/m', $cpu_info) : false;

        return is_int($cpu_cores) && $cpu_cores > 0 ? $cpu_cores : 1;
    }

    /**
     * Return the raw worker setting for a queue.
     */
    public function configured_workers(string $queue): string
    {
        $configuration_key = $queue === 'matomo'
            ? 'performance.matomo_queue_workers'
            : 'performance.queue_workers';

        return trim((string) config($configuration_key, self::AUTO));
    }

    /**
     * Resolve `auto` to the available CPU count and normalize explicit values.
     */
    public function worker_count(string $queue): int
    {
        $configured_workers = strtolower($this->configured_workers($queue));

        if ($configured_workers === self::AUTO || $configured_workers === '0') {
            return $this->available_cpu_cores();
        }

        return ctype_digit($configured_workers) && (int) $configured_workers > 0
            ? (int) $configured_workers
            : $this->available_cpu_cores();
    }

    private function function_is_disabled(string $function): bool
    {
        $disabled_functions = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return in_array($function, $disabled_functions, true);
    }
}
