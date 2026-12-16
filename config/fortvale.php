<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database connections per data group
    |--------------------------------------------------------------------------
    |
    | Fort Vale uses more than one database at the same time. People, personal
    | actions and the framework tables (sessions, cache, jobs) live on the
    | default connection (DB_CONNECTION, MySQL by default). Tickets and their
    | activity timeline live on the connection named here (Oracle by default).
    | Point a group at any connection defined in config/database.php.
    |
    */

    'connections' => [
        // Always the default connection. Kept here as well because Laravel
        // switches the default while it runs each migration.
        'people' => env('DB_CONNECTION', 'sqlite'),

        'tickets' => env('TICKETS_DB_CONNECTION', 'oracle'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tickets
    |--------------------------------------------------------------------------
    |
    | Resolved tickets close by themselves after this many days without being
    | reopened (the daily tickets:housekeeping run). 0 turns it off.
    |
    */

    'tickets' => [
        'auto_close_days' => (int) env('TICKETS_AUTO_CLOSE_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | The symbol shown before amounts on purchase orders. Amounts are stored
    | in cents (or pence), so this changes only how they are shown.
    |
    */

    'currency' => env('FORTVALE_CURRENCY', '£'),

    /*
    |--------------------------------------------------------------------------
    | Actions (YAML, GitHub Actions style)
    |--------------------------------------------------------------------------
    |
    | Shared actions are the .yml files in `path`. `${{ secrets.NAME }}` in a
    | shared action reads FORTVALE_SECRET_NAME from the environment; personal
    | actions can't read secrets. Web requests from actions may only reach
    | public internet addresses unless allow_private_hosts is true.
    |
    */

    'actions' => [
        'path' => base_path('actions'),

        'allow_private_hosts' => (bool) env('FORTVALE_ACTIONS_ALLOW_PRIVATE_HOSTS', false),

        'secrets' => collect(array_merge($_SERVER, $_ENV))
            ->filter(fn (mixed $value, mixed $name): bool => is_string($name) && is_string($value) && str_starts_with($name, 'FORTVALE_SECRET_'))
            ->mapWithKeys(fn (string $value, string $name): array => [substr($name, strlen('FORTVALE_SECRET_')) => $value])
            ->all(),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI work on the server
    |--------------------------------------------------------------------------
    |
    | The `ai/report` action step has Fort Vale's server talk to a person's AI
    | in the background. It may call public internet addresses, plus these
    | host:port pairs on this machine or network (comma-separated in .env).
    | The defaults are Ollama and LM Studio on this computer.
    |
    */

    'ai' => [
        'server_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'FORTVALE_AI_SERVER_HOSTS',
            'localhost:11434,127.0.0.1:11434,localhost:1234,127.0.0.1:1234',
        ))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Carbon conversion factors
    |--------------------------------------------------------------------------
    |
    | Kilograms of CO2 equivalent per unit, used by the carbon report. These
    | follow the UK government's greenhouse gas conversion factors; update
    | them each year when the new set is published.
    |
    */

    'carbon' => [
        'factors_year' => 2024,
        'factors' => [
            'electricity_kwh' => 0.20705,
            'gas_kwh' => 0.18290,
            'gas_m3' => 2.04542,
            'diesel_litre' => 2.51279,
            'petrol_litre' => 2.08440,
            'water_m3' => 0.421,
            'waste_landfill_tonne' => 467.0,
            'waste_recycled_tonne' => 21.3,
            'car_mile' => 0.27108,
            'motorcycle_mile' => 0.18,
        ],
    ],

    // Web search for AI skills (web.search): duckduckgo (default, no key),
    // brave, tavily or searxng (your own instance).
    'web_search' => [
        'provider' => env('WEB_SEARCH_PROVIDER', 'duckduckgo'),
        'brave_key' => env('BRAVE_SEARCH_API_KEY'),
        'tavily_key' => env('TAVILY_API_KEY'),
        'searxng_url' => env('SEARXNG_URL'),
    ],

];
