<?php

namespace App\Domain\Shared\Support;

/**
 * Reads a number the way people type it: "23,100", "1,23,456.50", "₹ 23100" or in Gujarati or Hindi
 * digits. Only unmistakable forms are rewritten; anything else is left for validation to refuse.
 */
final class TypedNumber
{
    private const DIGITS = [
        '૦' => '0', '૧' => '1', '૨' => '2', '૩' => '3', '૪' => '4', '૫' => '5', '૬' => '6', '૭' => '7', '૮' => '8', '૯' => '9',
        '०' => '0', '१' => '1', '२' => '2', '३' => '3', '४' => '4', '५' => '5', '६' => '6', '७' => '7', '८' => '8', '९' => '9',
    ];

    public static function clean(string $typed): string
    {
        $value = (string) preg_replace('/[\s₹]+/u', '', strtr($typed, self::DIGITS));
        // Grouping commas only, Indian or western: "12,5" is not one and stays refused.
        if (preg_match('/^(\d{1,2}(,\d{2})*,\d{3}|\d{1,3}(,\d{3})+)(\.\d*)?$/', $value)) {
            $value = str_replace(',', '', $value);
        }
        $value = rtrim($value, '.');

        return preg_match('/^-?\d+(\.\d+)?$/', $value) ? $value : $typed;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $keys
     * @return array<array-key, mixed>
     */
    public static function cleanFields(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                $data[$key] = self::clean($data[$key]);
            }
        }

        return $data;
    }
}
