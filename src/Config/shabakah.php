<?php

return [
    'providers' => [
        'openalex' => [
            'enabled' => true,
            'mailto'  => env('OPENALEX_MAILTO'),
        ],
        'semantic_scholar' => [
            'enabled' => (bool) env('S2_ENABLED', false),
            'api_key' => env('SEMANTIC_SCHOLAR_API_KEY'),
        ],
        'crossref' => [
            'enabled' => true,
            'mailto'  => env('CROSSREF_MAILTO'),
        ],
    ],
    'llm' => [
        'driver' => env('SHABAKAH_LLM_DRIVER', 'null'), // null|openai|ollama
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model'   => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'timeout' => 25,
        ],
        'ollama' => [
            'host'    => env('OLLAMA_HOST', 'http://localhost:11434'),
            'model'   => env('OLLAMA_MODEL', 'llama3'),
            'timeout' => 25,
        ],
    ],
    'queues' => [
        'default' => env('SHABAKAH_QUEUE', 'default'),
    ],
    'exports' => [
        'disk' => env('SHABAKAH_DISK', 'local')
    ],
    'feature_flags' => [
        'clusters'        => true,
        'trend_detection' => true,
        'collaboration'   => true,
    ],
];
