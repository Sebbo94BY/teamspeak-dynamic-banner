<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Queue worker parallelism
    |--------------------------------------------------------------------------
    |
    | `auto` starts one worker per CPU core available to the application. An
    | explicit positive integer can be used when the host should retain CPU
    | capacity for other services.
    |
    */

    'queue_workers' => env('QUEUE_WORKERS', 'auto'),

    /* Matomo has its own queue and defaults to one worker to avoid oversubscription. */
    'matomo_queue_workers' => env('MATOMO_QUEUE_WORKERS', 1),

];
