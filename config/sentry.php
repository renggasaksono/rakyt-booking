<?php

use App\Operations\SentryScrubber;

/*
| Error tracking (F-009 B1, ADR-0016, ADR-0044). Off unless SENTRY_LARAVEL_DSN is
| set, so tests, local dev and self-hosted installs send nothing by default.
| Only DSN, release, environment and the trace sample rate are tunable; the
| privacy settings below are fixed on purpose.
*/

/**
 * Sentry Laravel SDK configuration file.
 *
 * @see https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/
 */
return [

    // @see https://docs.sentry.io/concepts/key-terms/dsn-explainer/
    // `?: null`: the example env files leave these empty, and "" is not "unset".
    'dsn' => env('SENTRY_LARAVEL_DSN') ?: null,

    // @see https://spotlightjs.com/
    // 'spotlight' => false,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#logger
    // 'logger' => Sentry\Logger\DebugFileLogger::class, // By default this will log to `storage_path('logs/sentry.log')`

    // The release version of your application
    // Example with dynamic git hash: trim(exec('git --git-dir ' . base_path('.git') . ' log --pretty="%h" -n1 HEAD'))
    'release' => env('SENTRY_RELEASE') ?: null,

    // When left empty or `null` the Laravel environment will be used (usually discovered from `APP_ENV` in your `.env`)
    'environment' => env('SENTRY_ENVIRONMENT') ?: null,

    // Override the organization ID used for trace continuation checks.
    'org_id' => null,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#sample_rate
    'sample_rate' => 1.0,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#traces_sample_rate
    'traces_sample_rate' => is_numeric(env('SENTRY_TRACES_SAMPLE_RATE')) ? (float) env('SENTRY_TRACES_SAMPLE_RATE') : null,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#profiles_sample_rate
    'profiles_sample_rate' => null,

    // Only continue incoming traces when the organization IDs are compatible with this SDK instance.
    'strict_trace_continuation' => false,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#enable_logs
    'enable_logs' => false,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#enable_metrics
    'enable_metrics' => true,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#log_flush_threshold
    'log_flush_threshold' => null,

    // The minimum log level that will be sent to Sentry as logs using the `sentry_logs` logging channel
    'logs_channel_level' => 'warning',

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#send_default_pii
    // F-009 B1: never send cookies, request bodies, IPs or user details.
    'send_default_pii' => false,

    // F-009 B1: the same redaction as the logs (A24), on every event.
    'before_send' => [SentryScrubber::class, 'beforeSend'],
    'before_send_transaction' => [SentryScrubber::class, 'beforeSend'],

    // Configures which data is collected automatically, `null` keeps collecting data based on `send_default_pii`
    'data_collection' => null,

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#ignore_exceptions
    // 'ignore_exceptions' => [],

    // @see: https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/#ignore_transactions
    'ignore_transactions' => [
        // Ignore Laravel's default health URL
        '/up',

        // Ignore the Laravel Horizon, Laravel Telescope and Laravel Debugbar routes
        '/^\/(horizon|telescope|_debugbar)(\/|$)/',
    ],

    // Breadcrumb specific configuration
    'breadcrumbs' => [
        // Off (F-009 B1): log breadcrumbs are captured before the log redaction runs.
        'logs' => false,

        // Capture Laravel cache events (hits, writes etc.) as breadcrumbs
        'cache' => true,

        // Capture Livewire components like routes as breadcrumbs
        'livewire' => true,

        // Capture SQL queries as breadcrumbs
        'sql_queries' => true,

        // Capture SQL query bindings (parameters) in SQL query breadcrumbs, ignored when `data_collection` is set
        // This option will be migrated to `data_collection.database_query_data` in the next major version
        'sql_bindings' => false,

        // Capture queue job information as breadcrumbs
        'queue_info' => true,

        // Capture command information as breadcrumbs
        'command_info' => true,

        // Capture HTTP client request information as breadcrumbs
        'http_client_requests' => true,

        // Capture send notifications as breadcrumbs
        'notifications' => true,
    ],

    // Crons monitoring specific configuration
    'crons' => [
        // Monitor every scheduled task as if `->sentryMonitor()` was called on it
        'monitor_scheduled_tasks' => false,

        // Commands, job classes, task names or monitor slugs of tasks that are not monitored automatically, `*` is a wildcard
        'exclude_scheduled_tasks' => [],
    ],

    // Performance monitoring specific configuration
    'tracing' => [
        // Trace queue jobs as their own transactions (this enables tracing for queue jobs)
        'queue_job_transactions' => true,

        // Capture queue jobs as spans when executed on the sync driver
        'queue_jobs' => true,

        // Capture SQL queries as spans
        'sql_queries' => true,

        // Capture SQL query bindings (parameters) in SQL query spans, ignored when `data_collection` is set
        // This option will be migrated to `data_collection.database_query_data` in the next major version
        'sql_bindings' => false,

        // Capture where the SQL query originated from on the SQL query spans
        'sql_origin' => true,

        // Define a threshold in milliseconds for SQL queries to resolve their origin
        'sql_origin_threshold_ms' => 100,

        // Capture views rendered as spans
        'views' => true,

        // Capture Livewire components as spans
        'livewire' => true,

        // Capture HTTP client requests as spans
        'http_client_requests' => true,

        // Capture where the HTTP client request originated from on the HTTP client request spans
        'http_client_requests_origin' => true,

        // Define a threshold in milliseconds for HTTP client requests to resolve their origin
        'http_client_requests_origin_threshold_ms' => 250,

        // Capture Laravel cache events (hits, writes etc.) as spans
        'cache' => true,

        // Capture Redis operations as spans (this enables Redis events in Laravel)
        'redis_commands' => false,

        // Capture where the Redis command originated from on the Redis command spans
        'redis_origin' => true,

        // Capture send notifications as spans
        'notifications' => true,

        // Enable tracing for requests without a matching route (404's)
        'missing_routes' => false,

        // Configures if the performance trace should continue after the response has been sent to the user until the application terminates
        // This is required to capture any spans that are created after the response has been sent like queue jobs dispatched using `dispatch(...)->afterResponse()` for example
        'continue_after_response' => true,

        // Capture AI agent interactions as spans (requires laravel/ai)
        'gen_ai' => true,

        // Capture AI invoke_agent spans
        'gen_ai_invoke_agent' => true,

        // Capture AI chat spans
        'gen_ai_chat' => true,

        // Capture AI execute_tool spans
        'gen_ai_execute_tool' => true,

        // Capture AI embeddings spans
        'gen_ai_embeddings' => true,

        // Capture AI evaluate spans for classifications (requires laravel/ai 1.0+)
        'gen_ai_evaluate' => true,

        // Enable the tracing integrations supplied by Sentry (recommended)
        'default_integrations' => true,
    ],

];
