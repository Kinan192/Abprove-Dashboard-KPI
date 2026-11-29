<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Response convention of the JSON API (docs/architecture/ROUTES.md): response keys are camelCase, a page of rows
 * is `{data: [...], meta: {currentPage, lastPage, perPage, total}}`. Request fields stay snake_case (form field
 * names, FormRequest rules).
 *
 * Only snake_case field names are converted. Values are never touched, and so are keys that carry data rather
 * than a field name: enum codes (CODES, e.g. the `not_started` status count), numeric or hyphenated keys (ids,
 * months, `staff-12`), upper-case codes, and everything below a key listed in `$verbatim` (stored snapshots such
 * as audit before/after documents).
 */
final class ApiJson
{
    /** Enum values used as map keys (status groups, assessment kinds, roles): data, so they keep their code. */
    public const CODES = ['not_started', 'not_assessed', 'unit_head', 'kepala_unit', 'kepala_divisi', 'super_hc'];

    /** Stored documents whose inner keys are history, not API fields. */
    public const SNAPSHOTS = ['before', 'after', 'actor_snapshot', 'actorSnapshot', 'metadata', 'payload', 'details'];

    public static function response(mixed $data, int $status = 200, array $headers = [], array $verbatim = self::SNAPSHOTS): JsonResponse
    {
        return response()->json(self::camel($data, $verbatim), $status, $headers);
    }

    /** One page of a paginator; `$row` maps each item before conversion. */
    public static function page(LengthAwarePaginator $page, ?callable $row = null, array $verbatim = self::SNAPSHOTS): JsonResponse
    {
        $items = collect($page->items())->map(fn ($item) => $row ? $row($item) : $item)->values()->all();

        return response()->json([
            'data' => self::camel($items, $verbatim),
            'meta' => ['currentPage' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'perPage' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Converted name per key seen in this request; responses repeat the same few field names many times. */
    private static array $names = [];

    /**
     * Converts field names of response data, as json_encode would see it: JsonSerializable and Arrayable are
     * expanded, other objects by their public properties, so the encoded result matches the unconverted one
     * except for the names. An object (stdClass) stays an object so `{}` never turns into `[]`.
     */
    public static function camel(mixed $value, array $verbatim = self::SNAPSHOTS): mixed
    {
        if (is_array($value)) {
            return self::keys($value, array_flip($verbatim));
        }

        return is_object($value) ? self::convert($value, array_flip($verbatim)) : $value;
    }

    private static function convert(mixed $value, array $verbatim): mixed
    {
        if (is_array($value)) {
            return self::keys($value, $verbatim);
        }
        if (! is_object($value)) {
            return $value;
        }
        if ($value instanceof \JsonSerializable) {
            return self::convert($value->jsonSerialize(), $verbatim);
        }
        if ($value instanceof Arrayable) {
            return self::keys($value->toArray(), $verbatim);
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        return (object) self::keys(get_object_vars($value), $verbatim);
    }

    private static function keys(array $value, array $verbatim): array
    {
        $out = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                $out[$key] = self::convert($item, $verbatim);

                continue;
            }
            $name = self::$names[$key] ??= ! in_array($key, self::CODES, true) && preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)+$/', $key) ? Str::camel($key) : $key;
            $out[$name] = isset($verbatim[$key]) ? $item : self::convert($item, $verbatim);
        }

        return $out;
    }
}
