<?php
/**
 * Julkisen API:n (/api/v1) OpenAPI 3.1 -kuvaus. Yksi lähde: api_v1.php tarjoaa sen
 * osoitteessa /api/v1/openapi.json ja dokumentaatiosivu /api piirtää siitä päätepisteet.
 *
 * @return array<string, mixed>
 */
function api_spec(): array
{
    $problem = ['$ref' => '#/components/responses/Problem'];
    $iso = ['type' => 'string', 'format' => 'date-time'];
    return [
        'openapi' => '3.1.0',
        'info' => [
            'title' => 'manalasdungeon.lv public API',
            'version' => '1.0.0',
            'summary' => 'Read-only JSON: site status, quality, Core Web Vitals, weather on the Vidzeme coast and news.',
            'description' => 'No key, no cookies, CORS open. Responses carry ETag and Cache-Control; '
                . 'the data is refreshed by cron jobs (status every 5 minutes, weather hourly). Errors follow RFC 9457 (application/problem+json).',
            'contact' => ['name' => 'Marko Nakari', 'url' => 'https://manalasdungeon.lv/api'],
            'license' => ['name' => 'MIT (code)', 'identifier' => 'MIT'],
        ],
        'servers' => [['url' => 'https://manalasdungeon.lv/api/v1']],
        'paths' => [
            '/status' => ['get' => [
                'operationId' => 'getStatus', 'tags' => ['site'],
                'summary' => 'Live status of the site and the hosting account',
                'description' => 'Overall state, response time, the account’s own CPU and memory share, background jobs and security checks. Updated every 5 minutes.',
                'responses' => ['200' => ['description' => 'Status', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Status']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '503' => $problem],
            ]],
            '/quality' => ['get' => [
                'operationId' => 'getQuality', 'tags' => ['site'],
                'summary' => 'Tests, Lighthouse, Observatory and uptime',
                'responses' => ['200' => ['description' => 'Quality', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Quality']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '503' => $problem],
            ]],
            '/vitals' => ['get' => [
                'operationId' => 'getVitals', 'tags' => ['site'],
                'summary' => 'Core Web Vitals from real visitors',
                'description' => 'LCP, INP, CLS and TTFB measured in visitors’ browsers (no cookies): 75th percentile over the last 28 days, '
                    . 'good / needs-improvement / poor shares, phone and desktop separately, and the most visited pages.',
                'responses' => ['200' => ['description' => 'Web Vitals', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Vitals']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '503' => $problem],
            ]],
            '/weather/vitrupe' => ['get' => [
                'operationId' => 'getWeatherVitrupe', 'tags' => ['weather'],
                'summary' => 'Weather, sea and beach-day index at Vitrupe beach',
                'description' => 'Open-Meteo forecast and waves, sea temperature from the LVĢMC Salacgrīva station (model as fallback; sea.water_source), nearest LVĢMC observation, beach-day index, northern-lights watch and sunrise/sunset.',
                'responses' => ['200' => ['description' => 'Vitrupe', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Vitrupe']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '503' => $problem],
            ]],
            '/weather/vidzeme' => ['get' => [
                'operationId' => 'getWeatherVidzeme', 'tags' => ['weather'],
                'summary' => 'Four Vidzeme towns and river water levels',
                'responses' => ['200' => ['description' => 'Vidzeme', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Vidzeme']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '503' => $problem],
            ]],
            '/news' => ['get' => [
                'operationId' => 'listNews', 'tags' => ['content'],
                'summary' => 'Latest published news posts',
                'parameters' => [
                    ['name' => 'limit', 'in' => 'query', 'description' => 'How many posts (1–20).', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 5]],
                    ['name' => 'lang', 'in' => 'query', 'description' => 'Language of the excerpt and URL.', 'schema' => ['type' => 'string', 'enum' => ['lv', 'en', 'fi'], 'default' => 'lv']],
                ],
                'responses' => ['200' => ['description' => 'News', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/News']]]],
                                '304' => ['description' => 'Not modified (ETag)'], '400' => $problem, '503' => $problem],
            ]],
        ],
        'components' => [
            'responses' => ['Problem' => ['description' => 'Error (RFC 9457)', 'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]]]],
            'schemas' => [
                'Problem' => ['type' => 'object', 'required' => ['title', 'status'], 'properties' => [
                    'type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'status' => ['type' => 'integer'], 'detail' => ['type' => 'string']]],
                'Status' => ['type' => 'object', 'required' => ['state', 'updated'], 'properties' => [
                    'state' => ['type' => 'string', 'enum' => ['ok', 'warn', 'crit', 'none']],
                    'updated' => $iso,
                    'response_ms' => ['type' => ['integer', 'null'], 'description' => 'Time to first byte of the home page, measured on the server.'],
                    'account' => ['type' => 'object', 'description' => 'Share of the hosting account’s own limits, percent.', 'properties' => [
                        'cpu_pct' => ['type' => ['number', 'null']], 'mem_pct' => ['type' => ['number', 'null']], 'disk_pct' => ['type' => ['number', 'null']]]],
                    'jobs' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'string'], 'every_min' => ['type' => ['integer', 'null']], 'last' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                        'state' => ['type' => 'string', 'enum' => ['ok', 'late', 'missing']],
                        'on_time_pct' => ['type' => ['number', 'null'], 'description' => 'Share of the 5-minute checks in the last 30 days in which the job was on time (null for jobs not measured).'],
                        'on_time_days' => ['type' => ['integer', 'null'], 'description' => 'Days of history behind on_time_pct (at most 30).'],
                        'stale' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Present when the job runs on time but its data is out of date: the stale sources.'],
                        'data' => ['type' => ['string', 'null'], 'format' => 'date-time', 'description' => 'Time of the oldest stale data (with stale).']]]],
                    'backup' => ['type' => 'object', 'description' => 'Weekly database backup and its restore test.', 'properties' => [
                        'last' => ['type' => ['string', 'null'], 'format' => 'date-time'], 'copies' => ['type' => ['integer', 'null']],
                        'restore' => ['type' => ['object', 'null'], 'description' => 'Latest restore test: the newest backup is restored into a separate test database and its tables and row counts are compared.',
                            'properties' => ['time' => ['type' => ['string', 'null'], 'format' => 'date-time'], 'ok' => ['type' => 'boolean'],
                                             'tables' => ['type' => 'integer'], 'rows' => ['type' => 'integer']]]]],
                    'security' => ['type' => 'object', 'properties' => [
                        'cert_days' => ['type' => ['integer', 'null']], 'headers' => ['type' => 'object', 'additionalProperties' => ['type' => 'boolean']],
                        'securitytxt_days' => ['type' => ['integer', 'null']]]],
                ]],
                'Quality' => ['type' => 'object', 'properties' => [
                    'uptime_30d_pct' => ['type' => ['number', 'null']],
                    'tests' => ['type' => ['object', 'null'], 'properties' => ['passing' => ['type' => 'integer'], 'total' => ['type' => 'integer'],
                        'conclusion' => ['type' => 'string'], 'time' => $iso, 'zap' => ['type' => ['string', 'null']], 'codeql' => ['type' => ['string', 'null']]]],
                    'lighthouse' => ['type' => ['object', 'null'], 'description' => 'Mobile, home page.', 'properties' => [
                        'performance' => ['type' => 'integer'], 'accessibility' => ['type' => 'integer'], 'best-practices' => ['type' => 'integer'], 'seo' => ['type' => 'integer']]],
                    'observatory' => ['type' => ['string', 'null'], 'description' => 'MDN HTTP Observatory grade.'],
                ]],
                'Metric' => ['type' => 'object', 'properties' => [
                    'unit' => ['type' => 'string', 'enum' => ['ms', 'score']],
                    'p75' => ['type' => ['number', 'null'], 'description' => '75th percentile.'],
                    'rating' => ['type' => ['string', 'null'], 'enum' => ['good', 'needs-improvement', 'poor', null]],
                    'samples' => ['type' => 'integer'],
                    'distribution_pct' => ['type' => 'object', 'properties' => [
                        'good' => ['type' => 'integer'], 'needs_improvement' => ['type' => 'integer'], 'poor' => ['type' => 'integer']]],
                    'p75_by_device' => ['type' => 'object', 'properties' => ['mobile' => ['type' => ['number', 'null']], 'desktop' => ['type' => ['number', 'null']]]],
                    'thresholds' => ['type' => 'object', 'description' => 'Google’s limits: good at most, poor above.', 'properties' => [
                        'good' => ['type' => 'number'], 'poor' => ['type' => 'number']]]]],
                'Vitals' => ['type' => 'object', 'required' => ['window_days', 'samples', 'metrics'], 'properties' => [
                    'window_days' => ['type' => 'integer'], 'updated' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'samples' => ['type' => 'integer'],
                    'metrics' => ['type' => 'object', 'properties' => [
                        'lcp' => ['$ref' => '#/components/schemas/Metric'], 'inp' => ['$ref' => '#/components/schemas/Metric'],
                        'cls' => ['$ref' => '#/components/schemas/Metric'], 'ttfb' => ['$ref' => '#/components/schemas/Metric']]],
                    'lcp_by_visit' => ['type' => 'object', 'description' => 'LCP p75 (ms) for first visits (styles and fonts downloaded) and returning visits (served from the browser cache).',
                        'properties' => ['first' => ['type' => 'object', 'properties' => ['p75' => ['type' => ['integer', 'null']], 'samples' => ['type' => 'integer']]],
                                         'returning' => ['type' => 'object', 'properties' => ['p75' => ['type' => ['integer', 'null']], 'samples' => ['type' => 'integer']]]]],
                    'pages' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'path' => ['type' => 'string'], 'samples' => ['type' => 'integer'], 'lcp_ms' => ['type' => ['integer', 'null']],
                        'inp_ms' => ['type' => ['integer', 'null']], 'cls' => ['type' => ['number', 'null']]]]]]],
                'Vitrupe' => ['type' => 'object', 'properties' => [
                    'updated' => $iso, 'location' => ['type' => 'object'], 'current' => ['type' => ['object', 'null']], 'forecast' => ['type' => 'array'],
                    'sea' => ['type' => ['object', 'null']], 'beach' => ['type' => ['object', 'null']], 'aurora' => ['type' => ['object', 'null']],
                    'sun' => ['type' => ['object', 'null'], 'properties' => ['sunrise' => $iso, 'sunset' => $iso]]]],
                'Vidzeme' => ['type' => 'object', 'properties' => [
                    'updated' => $iso, 'towns' => ['type' => 'array'], 'rivers' => ['type' => 'array']]],
                'News' => ['type' => 'object', 'properties' => [
                    'lang' => ['type' => 'string'], 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'integer'], 'title' => ['type' => 'string'], 'url' => ['type' => 'string', 'format' => 'uri'],
                        'published' => $iso, 'excerpt' => ['type' => 'string']]]]]],
            ],
        ],
    ];
}
