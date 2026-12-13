<?php

declare(strict_types=1);

namespace ExactMoney;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Reads a column as a Money and refuses a float on the way in. increment() and decrement() are what Eloquent calls in
 * place of `+`, which would throw on the object. They count an unselected column as zero and refuse a null one, which
 * SQL would leave null.
 *
 * @implements CastsAttributes<Money|null, Money|string|int|null>
 *
 * @internal
 */
final class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        return $value === null ? null : Money::of($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Money::of($value)->value;
    }

    /** @param  array<string, mixed>  $attributes */
    public function increment(Model $model, string $key, mixed $value, array $attributes): Money
    {
        return self::current($key, $attributes)->add($value);
    }

    /** @param  array<string, mixed>  $attributes */
    public function decrement(Model $model, string $key, mixed $value, array $attributes): Money
    {
        return self::current($key, $attributes)->subtract($value);
    }

    /** @param  array<string, mixed>  $attributes */
    private static function current(string $key, array $attributes): Money
    {
        if (array_key_exists($key, $attributes) && $attributes[$key] === null) {
            throw new LogicException("[{$key}] is null, and SQL leaves null plus an amount null: give it a value first.");
        }

        return Money::of($attributes[$key] ?? 0);
    }
}
