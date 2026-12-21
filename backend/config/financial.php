<?php

return [
    // Folder holding reports.json, metrics.json and pages/*.json (output of the Python step).
    'data_path' => env('FINANCIAL_DATA_PATH', base_path('../data')),

    // Folder holding the original annual report PDFs.
    'reports_path' => env('FINANCIAL_REPORTS_PATH', base_path('../reports')),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-3.1-flash-lite,gemini-2.5-flash-lite'),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
        'embedding_dimensions' => (int) env('GEMINI_EMBEDDING_DIMENSIONS', 768),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'timeout' => 60,
    ],

    'rag' => [
        'top_k' => 8,          // report passages sent to the model per question
    ],
];
