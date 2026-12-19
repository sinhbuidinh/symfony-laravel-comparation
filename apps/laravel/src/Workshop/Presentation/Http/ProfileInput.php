<?php

namespace App\Workshop\Presentation\Http;

use App\Shared\Application\Pagination;
use InvalidArgumentException;

final class ProfileInput
{
    public static function body(string $content): array
    {
        $body = json_decode($content);
        if (! is_object($body)) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }

        return (array) $body;
    }

    public static function pagination(array $query): array
    {
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Pagination::MAX_PAGE]]);
        $size = filter_var($query['per_page'] ?? Pagination::DEFAULT_SIZE, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Pagination::MAX_SIZE]]);
        $q = $query['q'] ?? '';
        if (! $page || ! $size || ! is_string($q) || str_contains($q, "\0") || ! mb_check_encoding($q, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid query parameters.');
        }

        return [trim($q), $page, $size];
    }
}
