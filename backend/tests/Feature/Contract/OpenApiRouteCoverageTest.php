<?php

namespace Tests\Feature\Contract;

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Fails when an implemented /api/v1 operation is missing from docs/openapi.yaml.
 * HEAD and OPTIONS are the only exemptions (see docs/openapi.exemptions.json).
 */
class OpenApiRouteCoverageTest extends TestCase
{
    public function test_every_supported_api_operation_is_documented(): void
    {
        $root = dirname(__DIR__, 4);
        $exemptions = json_decode((string) file_get_contents($root.'/docs/openapi.exemptions.json'), true);
        $this->assertIsArray($exemptions['exemptions'] ?? null);
        $allowed = [];
        foreach ($exemptions['exemptions'] as $row) {
            $this->assertContains($row['method'], ['HEAD', 'OPTIONS'], $row['method'].' is not an allowed exemption');
            $this->assertNotSame('', trim((string) $row['reason']));
            $allowed[$row['method']] = true;
        }

        $documented = $this->documentedOperations($root.'/docs/openapi.yaml');
        $missing = [];
        $implemented = [];
        $collection = Route::getRoutes();
        $this->assertInstanceOf(RouteCollection::class, $collection);
        foreach ($collection->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1')) {
                continue;
            }
            $path = '/'.ltrim(substr($uri, strlen('api/v1')), '/');
            foreach ($route->methods() as $method) {
                if (isset($allowed[$method])) {
                    continue;
                }
                $implemented[$method.' '.$path] = true;
                if (! isset($documented[$method.' '.$path])) {
                    $missing[] = $method.' '.$path;
                }
            }
        }

        $stale = array_values(array_diff(array_keys($documented), array_keys($implemented)));
        sort($missing);
        sort($stale);

        $this->assertSame([], $missing, "Undocumented API operations:\n".implode("\n", $missing));
        $this->assertSame([], $stale, "OpenAPI operations with no route:\n".implode("\n", $stale));
    }

    public function test_operation_ids_are_unique_and_path_parameters_are_declared(): void
    {
        $lines = file(dirname(__DIR__, 4).'/docs/openapi.yaml');
        $this->assertNotFalse($lines);
        $inPaths = false;
        $path = null;
        $method = null;
        $block = '';
        $ids = [];
        $missingParams = [];
        $missingIds = [];

        foreach ($lines as $line) {
            $trim = rtrim($line, "\r\n");
            if (preg_match('/^paths:\s*$/', $trim)) {
                $inPaths = true;

                continue;
            }
            if ($inPaths && preg_match('/^components:\s*$/', $trim)) {
                break;
            }
            if (! $inPaths) {
                continue;
            }
            if (preg_match('/^  (\/[^:]+):\s*$/', $trim, $m)) {
                [$ids, $idErrors, $paramErrors] = $this->inspectOperation($path, $method, $block, $ids);
                array_push($missingIds, ...$idErrors);
                array_push($missingParams, ...$paramErrors);
                $path = $m[1];
                $method = null;
                $block = '';

                continue;
            }
            if (preg_match('/^    (get|post|put|patch|delete):\s*$/', $trim, $m)) {
                [$ids, $idErrors, $paramErrors] = $this->inspectOperation($path, $method, $block, $ids);
                array_push($missingIds, ...$idErrors);
                array_push($missingParams, ...$paramErrors);
                $method = strtoupper($m[1]);
                $block = '';

                continue;
            }
            $block .= $trim."\n";
        }
        [$ids, $idErrors, $paramErrors] = $this->inspectOperation($path, $method, $block, $ids);
        array_push($missingIds, ...$idErrors);
        array_push($missingParams, ...$paramErrors);

        $this->assertSame([], $missingIds, implode("\n", $missingIds));
        $this->assertSame([], $missingParams, implode("\n", $missingParams));
    }

    /**
     * @param  array<string, true>  $ids
     * @return array{0: array<string, true>, 1: list<string>, 2: list<string>}
     */
    private function inspectOperation(?string $path, ?string $method, string $block, array $ids): array
    {
        $missingIds = [];
        $missingParams = [];
        if ($path === null || $method === null) {
            return [$ids, $missingIds, $missingParams];
        }
        if (! preg_match('/operationId:\s*([A-Za-z0-9_]+)/', $block, $id)) {
            $missingIds[] = $method.' '.$path;
        } elseif (isset($ids[$id[1]])) {
            $missingIds[] = 'duplicate '.$id[1];
        } else {
            $ids[$id[1]] = true;
        }
        preg_match_all('/\{([^}]+)\}/', $path, $names);
        foreach ($names[1] as $name) {
            if (! preg_match('/name:\s*'.preg_quote($name, '/').'\b/', $block)) {
                $missingParams[] = $method.' '.$path.' missing '.$name;
            }
        }

        return [$ids, $missingIds, $missingParams];
    }

    /**
     * @return array<string, true>
     */
    private function documentedOperations(string $file): array
    {
        $ops = [];
        $inPaths = false;
        $path = null;
        foreach (file($file) ?: [] as $line) {
            $trim = rtrim($line, "\r\n");
            if (preg_match('/^paths:\s*$/', $trim)) {
                $inPaths = true;

                continue;
            }
            if ($inPaths && preg_match('/^[a-z]/', $trim)) {
                break;
            }
            if (preg_match('/^  (\/[^:]+):\s*$/', $trim, $m)) {
                $path = $m[1];
            } elseif ($path && preg_match('/^    (get|post|put|patch|delete):\s*$/', $trim, $m)) {
                $ops[strtoupper($m[1]).' '.$path] = true;
            }
        }

        return $ops;
    }
}
