<?php

declare(strict_types=1);

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

return [
    /*
     * Which routes to document. String or array form; use Scramble::routes() for custom selection.
     *
     * 'api_path' => [
     *     'include' => 'api',
     *     'exclude' => ['api/internal'],
     * ],
     *
     * Without *, patterns match path segments (api matches api and api/users, not apiary).
     * With *, Str::is is used (e.g. api/v*).
     *
     * One static include → default server is /{include} and paths are stripped (/users).
     * Multiple includes or wildcards → server defaults to / and paths stay full (/api/users).
     * Override with `servers`, or use Scramble::registerApi() for separate bases.
     */
    'api_path' => [
        'include' => 'api/v1',
        // Clients reach these through the URLs other endpoints return, and only when files live on a local disk.
        'exclude' => ['api/v1/transfers/*/files/*/content', 'api/v1/transfers/*/files/*/parts/*'],
    ],

    /*
     * Your API domain. By default, app domain is used. This is also a part of the default API routes
     * matcher, so when implementing your own, make sure you use this config if needed.
     */
    'api_domain' => null,

    /*
     * The path where your OpenAPI specification will be exported.
     */
    'export_path' => 'api.json',

    /*
     * Cache configuration for the generated OpenAPI document.
     *
     * Use `scramble:cache` to warm the cache and `scramble:clear` to invalidate it.
     */
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    /*
     * OpenAPI version of the resulting document.
     */
    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        /*
         * API version.
         */
        'version' => env('API_VERSION', '1.0.0'),

        /*
         * Description rendered on the home page of the API documentation (`/docs/api`).
         */
        'description' => <<<'MARKDOWN'
        Send and receive files from scripts and tools: everything the web app's **Transfers**, **Received**, **Drops** and **Secrets** pages do.

        ## Authentication

        Create a token in **Settings › API tokens** and send it as a bearer token:

        ```
        Authorization: Bearer fmx_…
        ```

        Each token works in **one organization**, chosen when you create it: it only sees and creates transfers, Drops and Secrets there. A **Read only** token can list and download; anything that changes something needs **Full access**. A token stops working when it expires, when you revoke it, or when you leave its organization.

        A command-line tool can instead have the user sign in in their browser: see **Swap a sign-in code for tokens**.

        ## Sending files

        1. **Create a transfer** with each file's name and size. The response lists each file's `id` and `part_size`.
        2. **Sign parts** of a file, up to 100 at a time. Part `n` is the bytes from `(n - 1) × part_size` up to `n × part_size`, or to the end of the file.
        3. **PUT** each part's bytes to its `url`, with its `headers`. Skip parts marked `completed`: that's how an interrupted upload resumes.
        4. **Complete** each file once all its parts are up. If that call fails or times out, retry it before signing again: storage may already have the whole file.
        5. **Finalize** the transfer. Its `url` is the link to share.

        Upload and download URLs usually point at the storage service. Send your token only to this API's host, never to a storage URL.

        ## Errors and limits

        Errors are JSON with a `message`, plus `errors` by field for a `422`. Records outside the token's organization look missing (`404`).

        You can make 600 requests a minute. Past that you get a `429`: wait for the seconds in `Retry-After`. Retry a `503` after a short wait.
        MARKDOWN,
    ],

    'ui' => [
        'title' => 'Filemax API',
    ],

    /*
     * Load Scramble's development tools on documentation pages. An explicit
     * SCRAMBLE_DEV_TOOLS value takes precedence over APP_DEBUG.
     */
    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'scalar',

    'renderers' => [
        /*
         * Stoplight Elements config options: https://docs.stoplight.io/docs/elements/b074dc47b2826-elements-configuration-options
         */
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        /*
         * Scalar API reference config options: https://scalar.com/products/api-references/configuration
         */
        'scalar' => [
            'view' => 'scramble::scalar',
            // Pinned: this script runs on our own domain.
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.86.2',
            'theme' => 'default',
            // Overrides Scramble's default proxy, which would route "Try it" requests, bearer token included, through Scalar's servers.
            'proxyUrl' => '',
            'defaultHttpClient' => ['targetKey' => 'shell', 'clientKey' => 'curl'],
            'documentDownloadType' => 'json',
            'showDeveloperTools' => 'never',
            'telemetry' => false,
            'agent' => ['disabled' => true],
            // The API authenticates by bearer token only, so "Try it" needn't send the session cookie.
            'credentials' => 'omit',
            'favicon' => '/favicon.svg',
            // Brand accent, and the Filemax mark before the title like the app's header.
            'customCss' => <<<'CSS'
                .light-mode, .dark-mode { --scalar-color-accent: #2140e0; }
                .introduction-section .section-header-label::before { content: ''; display: inline-block; width: 1em; height: 1em; margin-right: 0.35em; vertical-align: -0.15em; background: url(/favicon.svg) center / contain no-repeat; }
                CSS,
        ],
        'fabric' => [
            'view' => 'scramble::fabric',
        ],
    ],

    /*
     * The list of servers of the API. By default, when `null`, server URL will be created from
     * `scramble.api_path` and `scramble.api_domain` config variables. When providing an array, you
     * will need to specify the local server URL manually (if needed).
     *
     * Example of non-default config (final URLs are generated using Laravel `url` helper):
     *
     * ```php
     * 'servers' => [
     *     'Live' => 'api',
     *     'Prod' => 'https://scramble.dedoc.co/api',
     * ],
     * ```
     */
    'servers' => null,

    /**
     * Determines how Scramble stores the descriptions of enum cases.
     * Available options:
     * - 'description' – Case descriptions are stored as the enum schema's description using table formatting.
     * - 'extension' – Case descriptions are stored in the `x-enumDescriptions` enum schema extension.
     *
     *    @see https://redocly.com/docs-legacy/api-reference-docs/specification-extensions/x-enum-descriptions
     * - false - Case descriptions are ignored.
     */
    'enum_cases_description_strategy' => 'description',

    /**
     * Determines how Scramble stores the names of enum cases.
     * Available options:
     * - 'names' – Case names are stored in the `x-enumNames` enum schema extension.
     * - 'varnames' - Case names are stored in the `x-enum-varnames` enum schema extension.
     * - false - Case names are not stored.
     */
    'enum_cases_names_strategy' => false,

    /**
     * Whether to generate descriptions for enum cases that have no PHPDoc comment from name.
     * Available options:
     * - 'title' - Case names are converted to Title Case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending Review".
     * - 'sentence' - Case names are converted to sentence case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending review".
     * - 'as_is' - Cases names are documented as description as is.
     * - false - Case names are not stored as description.
     *
     * Where the descriptions are stored is controlled by `enum_cases_description_strategy`.
     */
    'enum_cases_auto_description_strategy' => false,

    /**
     * When Scramble encounters deep objects in query parameters, it flattens the parameters so the generated
     * OpenAPI document correctly describes the API. Flattening deep query parameters is relevant until
     * OpenAPI 3.2 is released and query string structure can be described properly.
     *
     * For example, this nested validation rule describes the object with `bar` property:
     * `['foo.bar' => ['required', 'int']]`.
     *
     * When `flatten_deep_query_parameters` is `true`, Scramble will document the parameter like so:
     * `{"name":"foo[bar]", "schema":{"type":"int"}, "required":true}`.
     *
     * When `flatten_deep_query_parameters` is `false`, Scramble will document the parameter like so:
     *  `{"name":"foo", "schema": {"type":"object", "properties":{"bar":{"type": "int"}}, "required": ["bar"]}, "required":true}`.
     */
    'flatten_deep_query_parameters' => true,

    'middleware' => [
        'web',
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    /*
     * Automatically document API security (OpenAPI `security` / `securitySchemes`) based on route
     * middleware.
     *
     * Disabled by default. Uncomment the line below to enable `MiddlewareAuthSecurityStrategy`.
     * When at least one documented route uses middleware matching the configured patterns (by default
     * `auth` and `auth:*`), bearer auth is applied globally. Routes without matching middleware are
     * marked as public (`security: []`).
     *
     * Set to `null` explicitly to disable. If you already configure security manually via
     * `afterOpenApiGenerated` / `extendOpenApi`, keep this disabled to avoid duplicate schemes.
     *
     * Customize with a class-string or [class, options]:
     *
     * 'security_strategy' => [
     *     \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
     *     [
     *         'middleware' => ['auth', 'auth:*'],
     *         'scheme' => \Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'),
     *     ],
     * ],
     */
    'security_strategy' => MiddlewareAuthSecurityStrategy::class,
];
