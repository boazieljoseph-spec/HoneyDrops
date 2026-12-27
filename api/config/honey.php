<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin account (seeded by DatabaseSeeder)
    |--------------------------------------------------------------------------
    */
    'admin' => [
        'name' => env('HONEY_ADMIN_NAME', 'Honey Drops Admin'),
        'email' => env('HONEY_ADMIN_EMAIL', 'admin@honeydrops.test'),
        'password' => env('HONEY_ADMIN_PASSWORD', 'change-me-now'),
    ],

    /*
    |--------------------------------------------------------------------------
    | JWT (HS256, stateless)
    |--------------------------------------------------------------------------
    | The token carries the admin id (sub) and token_version (tv). Logout
    | increments token_version, so old tokens stop working without Redis.
    */
    'jwt' => [
        'secret' => env('HONEY_JWT_SECRET') ?: env('APP_KEY'),
        'issuer' => env('HONEY_JWT_ISSUER', env('APP_URL', 'http://127.0.0.1:8000')),
        'ttl' => (int) env('HONEY_JWT_TTL', 60), // minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage (hosting disk now, cloud disk later)
    |--------------------------------------------------------------------------
    | Uploads are private files. They are read through this API only.
    | To move to S3 later: set HONEY_UPLOADS_DISK=s3 and add the s3 disk.
    */
    'uploads' => [
        'disk' => env('HONEY_UPLOADS_DISK', env('FILESYSTEM_DISK', 'local')),
        'archive_disk' => env('HONEY_ARCHIVE_DISK', env('FILESYSTEM_DISK', 'local')),
        'archive_prefix' => 'archival',
        'max_kb' => (int) env('HONEY_MAX_UPLOAD_KB', 20480),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content cache
    |--------------------------------------------------------------------------
    | Uses the default cache store (CACHE_STORE=file now, redis later).
    | Every cache key includes a data version that is bumped on every write.
    */
    'cache' => [
        'ttl' => (int) env('HONEY_CACHE_TTL', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Languages seeded on install
    |--------------------------------------------------------------------------
    */
    'languages' => [
        ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'sort_order' => 1],
        ['code' => 'ta', 'name' => 'Tamil', 'native_name' => 'தமிழ்', 'direction' => 'ltr', 'sort_order' => 2],
        ['code' => 'te', 'name' => 'Telugu', 'native_name' => 'తెలుగు', 'direction' => 'ltr', 'sort_order' => 3],
        ['code' => 'hi', 'name' => 'Hindi', 'native_name' => 'हिन्दी', 'direction' => 'ltr', 'sort_order' => 4],
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF text extraction
    |--------------------------------------------------------------------------
    | When the Poppler "pdftotext" command is on the machine, it is used first.
    | It reads Tamil, Telugu and Hindi text better than the PHP parser.
    | Set HONEY_PDFTOTEXT_BIN to the full path when it is not on the PATH.
    */
    'pdf' => [
        'pdftotext_bin' => env('HONEY_PDFTOTEXT_BIN', 'pdftotext'),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI text fix for PDF uploads (English, Tamil, Telugu, Hindi)
    |--------------------------------------------------------------------------
    | Some PDFs use custom fonts, so extracted text has letters, vowel signs
    | and spaces in the wrong place. When enabled, the extracted text is sent
    | to an OpenAI-compatible chat API and the corrected text is parsed.
    | Default provider: Google Gemini. Groq can be selected with
    | HONEY_AI_PROVIDER=groq and GROQ_API_KEY. Without a key, uploads work as before.
    */
    'ai' => [
        'enabled' => (bool) env('HONEY_AI_FIX', false),
        'provider' => strtolower((string) env('HONEY_AI_PROVIDER', 'gemini')),
        'base_url' => strtolower((string) env('HONEY_AI_PROVIDER', 'gemini')) === 'groq'
            ? env('HONEY_GROQ_BASE_URL', 'https://api.groq.com/openai/v1')
            : env('HONEY_AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
        'api_key' => strtolower((string) env('HONEY_AI_PROVIDER', 'gemini')) === 'groq'
            ? env('GROQ_API_KEY', '')
            : env('HONEY_AI_API_KEY', env('GEMINI_API_KEY', env('ARK_API_KEY', ''))),
        'model' => strtolower((string) env('HONEY_AI_PROVIDER', 'gemini')) === 'groq'
            ? env('HONEY_GROQ_MODEL', 'qwen/qwen3.8-27b')
            : env('HONEY_AI_MODEL', 'gemini-helium'),
        'timeout' => (int) env('HONEY_AI_TIMEOUT', 120),
        'max_chars' => (int) env('HONEY_AI_MAX_CHARS', 6000),
        'pause_ms' => (int) env('HONEY_AI_PAUSE_MS', 4000),
        'retry_wait' => (int) env('HONEY_AI_RETRY_WAIT', 2),
        'max_retry_wait' => (int) env('HONEY_AI_MAX_RETRY_WAIT', 60),
        'languages' => ['en', 'ta', 'te', 'hi'],
    ],

    /* No-key hosted translation used by the admin's review-before-save flow and
       the monthly book. MyMemory is tried first. When it fails or is over its
       daily limit, Bhasini (AI4Bharat IndicTrans2) translates instead. Bhasini
       needs no key for its free daily allowance; HONEY_BHASINI_API_KEY is optional. */
    'translator' => [
        'email' => (string) env('HONEY_TRANSLATOR_EMAIL', ''),
        'timeout' => (int) env('HONEY_TRANSLATOR_TIMEOUT', 30),
        'bhasini' => [
            'endpoint' => (string) env('HONEY_BHASINI_ENDPOINT', 'https://mcp.bhasini.com/v1/translate'),
            'api_key' => (string) env('HONEY_BHASINI_API_KEY', ''),
            'timeout' => (int) env('HONEY_BHASINI_TIMEOUT', 45),
        ],
        'groq' => [
            'endpoint' => rtrim((string) env('HONEY_GROQ_BASE_URL', 'https://api.groq.com/openai/v1'), '/'),
            'api_key' => (string) env('GROQ_API_KEY', ''),
            'model' => (string) env('HONEY_GROQ_MODEL', 'qwen/qwen3.8-27b'),
            'timeout' => (int) env('HONEY_GROQ_TRANSLATOR_TIMEOUT', 45),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Monthly PDF book generator
    |--------------------------------------------------------------------------
    | Builds the monthly book (cover, Editor's desk, all devotions, last page)
    | for one language with headless Chrome or Edge. Set HONEY_BROWSER_BIN when
    | the browser is not in a usual place. On Linux, install chromium or chrome.
    */
    'books' => [
        'browser_bin' => env('HONEY_BROWSER_BIN', ''),
        'prefix' => 'books',
        'website' => env('HONEY_BOOK_WEBSITE', 'https://www.honeydropsonline.com'),
        'email' => env('HONEY_BOOK_EMAIL', 'honeydrops.dailydevotion@gmail.com'),
        'phone' => env('HONEY_BOOK_PHONE', '9444456177'),
        'legal' => env('HONEY_BOOK_LEGAL', 'Published by : W. Samuel Premraj on behalf of ELIM TRUST (El-Shaddai Literature Ministries Trust) Published from : "Ebenezer Enclave", 7 Aarthi Nagar, East Tambaram, Chennai-600059. Kanchipuram Dist. Printed by Mr. Paul Aravamuthan at BAPUJI PRINTERS, 5 Kurban Ali Street, Woods Road, Anna Salai, Chennai - 600 002. Editor : W. Samuel Premraj'),
    ],

    /*
    |--------------------------------------------------------------------------
    | File name hints for uploads (EN-DEC-2026.pdf)
    |--------------------------------------------------------------------------
    */
    'filename_languages' => [
        'EN' => 'en', 'ENG' => 'en', 'ENGLISH' => 'en',
        'TA' => 'ta', 'TAM' => 'ta', 'TAMIL' => 'ta',
        'TE' => 'te', 'TEL' => 'te', 'TELUGU' => 'te',
        'HI' => 'hi', 'HIN' => 'hi', 'HINDI' => 'hi',
    ],
];
