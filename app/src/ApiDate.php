<?php

declare(strict_types=1);
namespace App;

final class ApiDate
{
    public static function format(mixed $value): ?string
    {
        return $value === null ? null : (new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC')))->format(DATE_ATOM);
    }
}
