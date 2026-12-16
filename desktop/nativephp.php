<?php

// Only the packaged SQLite app uses this worker. The queue reservation is 1860 seconds.
return [
    'queue_workers' => [
        'default' => [
            'queues' => ['default'],
            'memory_limit' => 512,
            'timeout' => 1800,
            'sleep' => 1,
        ],
    ],
];
