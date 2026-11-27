<?php

/**
 * One-shot generator: YAML for implemented /api/v1 operations missing from docs/openapi.yaml.
 * Run from backend/: php scripts/generate_openapi_gap.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$openapiPath = dirname(__DIR__, 2).'/docs/openapi.yaml';
$openapi = file_get_contents($openapiPath);
$documented = [];
$existingIds = [];
$inPaths = false;
$currentPath = null;
foreach (preg_split("/\r\n|\n|\r/", $openapi) as $line) {
    if (preg_match('/^paths:\s*$/', $line)) {
        $inPaths = true;

        continue;
    }
    if ($inPaths && preg_match('/^[a-z]/', $line)) {
        break;
    }
    if (preg_match('/^  (\/[^:]+):\s*$/', $line, $m)) {
        $currentPath = $m[1];
    } elseif ($currentPath && preg_match('/^    (get|post|put|patch|delete):\s*$/', $line, $m)) {
        $documented[strtoupper($m[1]).' '.$currentPath] = true;
    }
    if (preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $line, $m)) {
        $existingIds[$m[1]] = true;
    }
}

$enumCases = [];
foreach (['DriverCompensationType', 'AdvancePaymentMode', 'AdvanceKind', 'FuelMileageMethod', 'MileageCalculationStatus', 'FeatureAvailability'] as $short) {
    foreach (glob(__DIR__.'/../app/**/'.$short.'.php') ?: [] as $file) {
        // glob ** may not recurse on Windows PHP; fallback below.
    }
}
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../app'));
foreach ($iterator as $file) {
    if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
        continue;
    }
    $text = file_get_contents($file->getPathname());
    if (! preg_match('/enum\s+(\w+)/', $text, $m)) {
        continue;
    }
    preg_match_all("/case\s+\w+\s*=\s*'([^']+)'/", $text, $cases);
    if ($cases[1] !== []) {
        $enumCases[$m[1]] = $cases[1];
    }
}

$decimalNames = '/(amount|price|balance|cost|rate|freight|principal|interest|gross|adjustment|credit_limit|outstanding)/i';
$quantityNames = '/(litres|liters|km|odometer|quantity|distance)/i';

$yaml = [];
$missing = [];

foreach (Route::getRoutes() as $route) {
    $uri = $route->uri();
    if (! str_starts_with($uri, 'api/v1')) {
        continue;
    }
    $path = '/'.ltrim(substr($uri, strlen('api/v1')), '/');
    if ($path === '/') {
        $path = '/';
    }
    $path = $path === '' ? '/' : $path;
    foreach ($route->methods() as $method) {
        if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
            continue;
        }
        $key = $method.' '.$path;
        if (isset($documented[$key])) {
            continue;
        }
        $missing[$path][$method] = $route;
    }
}

ksort($missing);

foreach ($missing as $path => $methods) {
    $yaml[] = '  '.$path.':';
    foreach ($methods as $method => $route) {
        $action = $route->getActionName();
        $rules = [];
        $permissions = [];
        $summary = $method.' '.$path;
        $multipart = false;
        $paginated = false;
        $download = false;
        if (str_contains($action, '@')) {
            [$class, $fn] = explode('@', $action, 2);
            if (class_exists($class) && method_exists($class, $fn)) {
                $body = methodBody($class, $fn);
                $rules = extractRules($body, $enumCases);
                if ($rules === []) {
                    if (preg_match_all('/\$this->([a-zA-Z0-9_]+)\(/', $body, $calls)) {
                        foreach ($calls[1] as $call) {
                            if (method_exists($class, $call)) {
                                $rules = extractRules(methodBody($class, $call), $enumCases);
                                if ($rules !== []) {
                                    break;
                                }
                            }
                        }
                    }
                }
                $scan = $body;
                foreach (['deny', 'denyRead', 'denyManage', 'denyReconcile'] as $helper) {
                    if (str_contains($body, '$this->'.$helper) && method_exists($class, $helper)) {
                        $scan .= methodBody($class, $helper);
                    }
                }
                foreach (preg_split("/\r\n|\n/", $scan) as $sourceLine) {
                    if (! preg_match('/->deny\(|->can\(|canRead|canManage|denyDriver/', $sourceLine)) {
                        continue;
                    }
                    if (preg_match_all("/'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)'/", $sourceLine, $perms)) {
                        foreach ($perms[1] as $perm) {
                            $permissions[$perm] = true;
                        }
                    }
                }
                $permissions = array_keys($permissions);
                $summary = preg_replace('/(?<!^)[A-Z]/', ' $0', $fn) ?? $fn;
                $summary = ucfirst(strtolower($summary));
                $paginated = str_contains($body, 'paginate(');
                $download = str_contains($body, 'download(') || str_contains(strtolower($fn), 'download');
                foreach ($rules as $rule) {
                    if (in_array('file', $rule['rules'], true)) {
                        $multipart = true;
                    }
                }
            }
        }

        $operationId = operationId($method, $path);
        $suffix = 2;
        while (isset($existingIds[$operationId])) {
            $operationId = operationId($method, $path).$suffix;
            $suffix++;
        }
        $existingIds[$operationId] = true;

        $mw = $route->gatherMiddleware();
        $security = 'sanctumBearer';
        $authNote = 'Authenticated. ';
        if (in_array('platform.mfa', $mw, true) || in_array('platform', $mw, true)) {
            $security = 'sanctumCookie';
            $authNote = 'Platform session (cookie + CSRF) and platform middleware. ';
        }
        $public = ! array_filter($mw, fn ($m) => str_starts_with($m, 'auth'));
        if ($public) {
            $authNote = 'Public. ';
        }

        $yaml[] = '    '.strtolower($method).':';
        $yaml[] = '      tags: ['.tagFor($path).']';
        $yaml[] = '      operationId: '.$operationId;
        $desc = $authNote.$summary.'.';
        if ($permissions !== []) {
            $desc .= ' Controller permission strings: '.implode(', ', $permissions).'.';
        }
        $hasIdem = false;
        foreach ($rules as $rule) {
            if (in_array($rule['name'], ['client_uuid', 'idempotency_key'], true)) {
                $hasIdem = true;
            }
        }
        if ($hasIdem) {
            $desc .= ' Send client_uuid or idempotency_key to make retries safe.';
        }
        $yaml[] = '      summary: '.yamlQuote($summary);
        $yaml[] = '      description: '.yamlQuote($desc);
        if (! $public) {
            $yaml[] = '      security: [{ '.$security.': [] }]';
        }
        $params = [];
        if (! $public && $security === 'sanctumBearer' && ! str_starts_with($path, '/platform') && ! str_starts_with($path, '/auth')) {
            $params[] = "        - { \$ref: '#/components/parameters/XCompanyId' }";
        }
        if (preg_match_all('/\{([^}]+)\}/', $path, $pm)) {
            foreach ($pm[1] as $name) {
                $schema = $name === 'uuid' ? '{ type: string, format: uuid }' : '{ type: integer }';
                $params[] = '        - { name: '.$name.', in: path, required: true, schema: '.$schema.' }';
            }
        }
        $queryRules = strtolower($method) === 'get' ? $rules : [];
        foreach ($queryRules as $rule) {
            if (str_contains($rule['name'], '.') || str_contains($rule['name'], '*')) {
                continue;
            }
            $params[] = '        - name: '.$rule['name'];
            $params[] = '          in: query';
            $params[] = '          required: '.($rule['required'] ? 'true' : 'false');
            $params[] = '          schema:';
            foreach (schemaLines($rule, $decimalNames, $quantityNames, 12) as $line) {
                $params[] = $line;
            }
        }
        if ($params !== []) {
            $yaml[] = '      parameters:';
            foreach ($params as $line) {
                $yaml[] = $line;
            }
        }
        $bodyRules = in_array(strtolower($method), ['post', 'put', 'patch', 'delete'], true) ? $rules : [];
        if ($bodyRules !== []) {
            $yaml[] = '      requestBody:';
            $yaml[] = '        required: '.(array_filter($bodyRules, fn ($r) => $r['required']) !== [] ? 'true' : 'false');
            $yaml[] = '        content:';
            if ($multipart) {
                $yaml[] = '          multipart/form-data:';
            } else {
                $yaml[] = '          application/json:';
            }
            $yaml[] = '            schema:';
            $yaml[] = '              type: object';
            $required = array_values(array_filter(array_map(
                fn ($r) => (str_contains($r['name'], '.') || str_contains($r['name'], '*')) ? null : ($r['required'] ? $r['name'] : null),
                $bodyRules,
            )));
            if ($required !== []) {
                $yaml[] = '              required: ['.implode(', ', $required).']';
            }
            $yaml[] = '              properties:';
            $example = [];
            foreach ($bodyRules as $rule) {
                if (str_contains($rule['name'], '*')) {
                    continue;
                }
                $key = str_contains($rule['name'], '.') ? str_replace('.', '_', $rule['name']) : $rule['name'];
                if (str_contains($rule['name'], '.')) {
                    continue;
                }
                $yaml[] = '                '.$rule['name'].':';
                foreach (schemaLines($rule, $decimalNames, $quantityNames, 18) as $line) {
                    $yaml[] = $line;
                }
                $example[$rule['name']] = exampleFor($rule, $decimalNames, $quantityNames);
            }
            if ($example !== [] && ! $multipart) {
                $yaml[] = '            example:';
                foreach ($example as $k => $v) {
                    $yaml[] = '              '.$k.': '.yamlExample($v);
                }
            }
        }
        $yaml[] = '      responses:';
        if ($download) {
            $yaml[] = "        '200':";
            $yaml[] = '          description: File download';
            $yaml[] = '          content:';
            $yaml[] = '            application/octet-stream:';
            $yaml[] = '              schema: { type: string, format: binary }';
        } else {
            $code = preg_match('/status:\s*201|, 201\)/', $body ?? '') ? '201' : '200';
            $yaml[] = "        '".$code."':";
            $yaml[] = '          description: '.yamlQuote($paginated ? 'Paginated success envelope (data + meta.page/per_page/total)' : 'Success envelope { success, data }');
            $yaml[] = '          content:';
            $yaml[] = '            application/json:';
            $yaml[] = '              schema:';
            $yaml[] = "                \$ref: '#/components/schemas/ApiSuccess'";
        }
        $yaml[] = "        '401': { description: Unauthenticated, content: { application/json: { schema: { \$ref: '#/components/schemas/ApiError' } } } }";
        $yaml[] = "        '403': { description: \"Permission, entitlement or tenant context denied\", content: { application/json: { schema: { \$ref: '#/components/schemas/ApiError' } } } }";
        $yaml[] = "        '422': { description: \"Validation, conflict or blocked business rule\", content: { application/json: { schema: { \$ref: '#/components/schemas/ApiError' } } } }";
    }
}

$out = dirname(__DIR__, 2).'/docs/openapi.gap.yaml';
file_put_contents($out, implode("\n", $yaml)."\n");
fwrite(STDOUT, 'missing_paths='.count($missing).' missing_ops='.array_sum(array_map('count', $missing)).' bytes='.strlen(implode("\n", $yaml)).PHP_EOL);

function methodBody(string $class, string $fn): string
{
    $ref = new ReflectionMethod($class, $fn);
    $file = file($ref->getFileName());
    $slice = array_slice($file, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1);

    return implode('', $slice);
}

function extractRules(string $body, array $enumCases): array
{
    $rules = [];
    if (! preg_match_all("/'([A-Za-z0-9_\.\*]+)'\s*=>\s*\[([^\]]*)\]/", $body, $matches, PREG_SET_ORDER)) {
        return [];
    }
    foreach ($matches as $m) {
        $raw = $m[2];
        if (! preg_match("/'required'|'nullable'|'sometimes'|'string'|'integer'|'numeric'|'boolean'|'date'|'uuid'|'array'|'file'|'in:|Rule::/", $raw)) {
            continue;
        }
        $parts = array_map('trim', explode(',', $raw));
        $flat = [];
        foreach ($parts as $part) {
            $part = trim($part, " \t\n\r'\"");
            if ($part !== '') {
                $flat[] = $part;
            }
        }
        $enum = null;
        if (preg_match("/(?:'|\")in:([^'\"]+)/", $raw, $in) || preg_match('/(?<![A-Za-z])in:([^\'\]]+)/', $raw, $in)) {
            if (! str_contains($in[0], 'min:') && ! str_contains($in[0], 'max:')) {
                $enum = explode(',', $in[1]);
            }
        }
        if (preg_match('/Rule::enum\((\w+)::class\)/', $raw, $en) && isset($enumCases[$en[1]])) {
            $enum = $enumCases[$en[1]];
        }
        $rules[] = [
            'name' => $m[1],
            'required' => str_contains($raw, "'required'") && ! str_contains($raw, "'sometimes'"),
            'nullable' => str_contains($raw, "'nullable'") || str_contains($raw, "'sometimes'"),
            'rules' => $flat,
            'enum' => $enum,
        ];
    }

    return $rules;
}

function schemaLines(array $rule, string $decimalNames, string $quantityNames, int $indent): array
{
    $pad = str_repeat(' ', $indent);
    $lines = [];
    $name = $rule['name'];
    $raw = implode(' ', $rule['rules']);
    $nullable = $rule['nullable'];
    if ($rule['enum'] !== null) {
        $values = implode(', ', array_map(fn ($v) => yamlQuote(trim($v)), $rule['enum']));
        if ($nullable) {
            $lines[] = $pad.'type: [string, "null"]';
        } else {
            $lines[] = $pad.'type: string';
        }
        $lines[] = $pad.'enum: ['.$values.($nullable ? ', null' : '').']';

        return $lines;
    }
    if (str_contains($raw, 'file')) {
        $lines[] = $pad.'type: string';
        $lines[] = $pad.'format: binary';

        return $lines;
    }
    if (str_contains($raw, 'boolean')) {
        $lines[] = $pad.'type: '.($nullable ? '[boolean, "null"]' : 'boolean');

        return $lines;
    }
    if (str_contains($raw, 'integer') && ! str_contains($raw, 'numeric')) {
        $lines[] = $pad.'type: '.($nullable ? '[integer, "null"]' : 'integer');

        return $lines;
    }
    if (str_contains($raw, 'array')) {
        $lines[] = $pad.'type: '.($nullable ? '[array, "null"]' : 'array');
        $lines[] = $pad.'items: { type: string }';

        return $lines;
    }
    if (str_contains($raw, 'date') && ! str_contains($raw, 'date-time')) {
        $lines[] = $pad.'type: '.($nullable ? '[string, "null"]' : 'string');
        $lines[] = $pad.'format: date';

        return $lines;
    }
    if (str_contains($raw, 'uuid')) {
        $lines[] = $pad.'type: '.($nullable ? '[string, "null"]' : 'string');
        $lines[] = $pad.'format: uuid';

        return $lines;
    }
    $decimalish = preg_match($decimalNames, $name) || preg_match($quantityNames, $name);
    if ($decimalish || str_contains($raw, 'numeric')) {
        $lines[] = $pad."\$ref: '#/components/schemas/".($nullable ? 'NullableDecimalString' : 'DecimalString')."'";

        return $lines;
    }
    $lines[] = $pad.'type: '.($nullable ? '[string, "null"]' : 'string');

    return $lines;
}

function exampleFor(array $rule, string $decimalNames, string $quantityNames): string
{
    if ($rule['enum'] !== null) {
        return (string) $rule['enum'][0];
    }
    $raw = implode(' ', $rule['rules']);
    if (str_contains($raw, 'uuid')) {
        return '00000000-0000-4000-8000-000000000001';
    }
    if (str_contains($raw, 'date')) {
        return '2026-11-01';
    }
    if (str_contains($raw, 'boolean')) {
        return 'false';
    }
    if (str_contains($raw, 'integer')) {
        return '1';
    }
    if (preg_match($decimalNames, $rule['name']) || preg_match($quantityNames, $rule['name']) || str_contains($raw, 'numeric')) {
        return '100.00';
    }

    return 'example';
}

function yamlExample(string $value): string
{
    if ($value === 'false' || $value === 'true' || ctype_digit($value)) {
        return $value;
    }

    return yamlQuote($value);
}

function yamlQuote(string $value): string
{
    return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
}

function operationId(string $method, string $path): string
{
    $id = strtolower($method);
    foreach (explode('/', trim($path, '/')) as $part) {
        if ($part === '') {
            continue;
        }
        if (str_starts_with($part, '{')) {
            $id .= 'By'.ucfirst(trim($part, '{}'));
        } else {
            $id .= str_replace(['-', '_'], '', ucwords($part, '-_'));
        }
    }

    return $id;
}

function tagFor(string $path): string
{
    return match (true) {
        str_starts_with($path, '/platform') => 'PlatformSaaS',
        str_starts_with($path, '/auth') => 'Auth',
        str_starts_with($path, '/sync') => 'Sync',
        str_starts_with($path, '/gps') => 'GPS',
        str_starts_with($path, '/subscription') => 'Subscription',
        str_starts_with($path, '/accounting'), str_starts_with($path, '/reports'), str_starts_with($path, '/monthly'), str_starts_with($path, '/report-exports') => 'Accounting',
        str_starts_with($path, '/import') => 'Imports',
        str_starts_with($path, '/driver') => 'Driver',
        default => 'Operations',
    };
}
