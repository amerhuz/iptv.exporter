<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'iptv' => [
        'base_url' => env('IPTV_BASE_URL', 'http://cf.hi-ott.me:80'),
        'username' => env('IPTV_USERNAME'),
        'password' => env('IPTV_PASSWORD'),
    ],

    'jdownloader' => [
        'base_url' => env('JDOWNLOADER_BASE_URL', 'http://api.jdownloader.org'),
        'app_key' => env('JDOWNLOADER_APP_KEY', 'MYJDAPI_php'),
        'use_https' => env('JDOWNLOADER_USE_HTTPS', false),
        'email' => env('JDOWNLOADER_EMAIL'),
        'password' => env('JDOWNLOADER_PASSWORD'),
        'device' => env('JDOWNLOADER_DEVICE'),
    ],

    'gopeed' => [
        'base_url' => env('GOPEED_BASE_URL', 'http://casaos.local:9999'),
        'api_key' => env('GOPEED_API_KEY'),
        'default_path' => env('GOPEED_DEFAULT_PATH', '/app/Downloads/'),
    ],

    'aria2' => [
        'base_url' => env('ARIA2_BASE_URL', 'http://casaos.local:6800'),
        'token' => env('ARIA2_TOKEN'),
        'default_path' => env('ARIA2_DEFAULT_PATH', '/Downloads'),
    ],

    // Web UI
    'web' => [
        // Empty = no login page (only do that on a trusted network)
        'password' => env('WEB_PASSWORD'),
        // Preselected downloader in the download panel (one of DownloaderTypeEnum::ALL)
        'default_downloader' => env('DEFAULT_DOWNLOADER', 'Gopeed'),
    ],

    'downloads' => [
        // Extra top-level folders under the downloader's root, comma-separated (e.g. "kids,family").
        // Empty = movies always go to movies/ and series to series/. Parsed by ExportService::folders().
        'folders' => env('DOWNLOAD_FOLDERS', ''),
    ],

    // Optional: English titles, cast photos and backdrops from themoviedb.org
    'tmdb' => [
        // v3 API key or v4 read access token
        'api_key' => env('TMDB_API_KEY'),
    ],

    'jellyfin' => [
        // e.g. http://192.168.1.10:8096; empty = no "Check Jellyfin" buttons
        'base_url' => env('JELLYFIN_BASE_URL'),
        // Dashboard -> API Keys
        'api_key' => env('JELLYFIN_API_KEY'),
    ],
];
