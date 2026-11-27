<?php

$root = dirname(__DIR__, 2);
$gap = file_get_contents($root.'/docs/openapi.gap.yaml');
$openapi = file_get_contents($root.'/docs/openapi.yaml');
$openapi = preg_replace('/version: 0\.18\.0/', 'version: 0.19.0', $openapi, 1);

$schemas = <<<'YAML'
    DecimalString:
      type: string
      description: Exact decimal serialized as a string for BCMath. Not a JSON number. Null means unknown and must not be sent or displayed as zero.
      pattern: '^-?\d+(\.\d+)?$'
      example: "100.00"
    NullableDecimalString:
      oneOf:
        - $ref: '#/components/schemas/DecimalString'
        - type: 'null'
    ApiSuccess:
      type: object
      required: [success, data]
      properties:
        success:
          type: boolean
          const: true
        data:
          type: object
          additionalProperties: true
        meta:
          type: object
          description: Present when the endpoint paginates.
          properties:
            page: { type: integer }
            per_page: { type: integer }
            total: { type: integer }

YAML;

if (! str_contains($openapi, 'DecimalString:')) {
    $openapi = str_replace("  securitySchemes:\n", $schemas."  securitySchemes:\n", $openapi);
}
if (! str_contains($openapi, 'operationId: getAccountingCashCreditFacilitiesByCashCreditFacility')) {
    $openapi = str_replace("\ncomponents:\n", "\n".rtrim($gap)."\ncomponents:\n", $openapi);
}
file_put_contents($root.'/docs/openapi.yaml', $openapi);
echo 'bytes='.strlen($openapi).PHP_EOL;
