# laravel-money

Money as an exact decimal: check it, cast it, add it up, print it. For sites whose balances carry up to nine decimals,
where a float turns `0.00007` into `7.0E-5` and a cent-based library cannot hold the amount at all.

An amount is an immutable `ExactMoney\Money`, from the column to the page, and `+` on one fails instead of quietly making
a float.

## Install

Needs PHP 8.4+, `ext-bcmath`, `ext-intl`, Laravel 13.10+ and a database with a real `DECIMAL`, such as MariaDB or MySQL.
SQLite, Laravel's default, has none: it stores a float and reads back a float or an int, and `Money` refuses a float.

```bash
composer require ismailnakkar/laravel-money
```

From 1.0, a minor release only adds: anything that breaks your code waits for a major, with its steps under
[Upgrading](#upgrading).

The namespace is `ExactMoney\`, because `moneyphp/money` already owns `Money\Money`.

## Quick start

```php
use App\Models\User;
use ExactMoney\Money;

// In the migration.
$table->decimal('balance', 18, 9)->default(0);

// In the User model.
protected function casts(): array
{
    return ['balance' => Money::class];
}

// Anywhere.
$credit = Money::of('0.001345500')->percent('7.5'); // 0.000100912
User::whereKey($id)->increment('balance', $credit->value);

$user = User::find($id);
$user->balance->isPositive();                       // true
Money::balance($user->balance);                     // '$0.0001'
```

## The rules

- Cast every money column to `Money::class`. A float then fails on the way in and on the way out, and a `null` stays
  `null`.
- Do the sums on the object. `$a->add($b)` takes the longer scale, so there is no scale to forget, and `+` or a
  collection's `sum()` throws.
- Ask an amount about itself: `isZero()`, never `if ($amount)`. An object is always truthy, so `Money::of('0')` passes an
  `if`, and PHP gives no warning.
- Wrap what a query hands back. `SUM()` skips the cast, so `Money::of($query->sum('balance'))`.
- Cut once, at the end of a calculation.
- Write with a query, not a model, when two requests can race: `whereKey($id)->increment('balance', $amount->value)`. A
  query's `increment()` needs the digits: it refuses an object. Every other query, `update()` and `where()` included,
  takes the object as it is.
- A model's `increment()` or `decrement()` on a cast column that is `null` throws a `LogicException`: SQL leaves `null`
  plus an amount `null`, so give the column a value first. On a column the model doesn't hold, such as one it didn't
  select, they count from zero: the row gets the right sum, the model doesn't. `refresh()` the model before reading the
  column, or put `#[Refreshes('balance')]` on the model (Laravel 13.33+) to have Eloquent read it back after each write.
- A method that takes an amount also takes a string or an int, so a value from a form or another package needs no
  wrapping. It refuses a float or a bool.
- Comparisons see every digit. To compare at the column's decimals, as `bccomp($a, $b, 5)` did, cut first:
  `$amount->cut(5)->isPositive()`.
- Store `->value` in the cache and in log context. Where `cache.serializable_classes` is a list or `false`, a `Money`
  comes back as an incomplete class. A model is safe: its attributes stay strings. Monolog writes a `Money` as
  `{"ExactMoney\\Money":"1.5"}`.
- An `Attribute` accessor that returns a `Money` needs `->withoutObjectCaching()`, or it goes stale when a column changes.
- A `Money` isn't scalar, so pass `->value` to code that checks `is_scalar()`, such as a form field component. It can't be
  a parameter's default either: make the parameter required or nullable.
- A cast column is `null` on a model that hasn't been read back, if the column's default came from the database.

## Checking

`Money::of()` gives back a `Money` when the amount is an exact decimal, or throws `ExactMoney\InvalidAmount`, an
`InvalidArgumentException`. Every method checks the same way.

```php
use ExactMoney\Money;

Money::of('0.000100912')->value; // '0.000100912'
Money::of(5)->value;             // '5'

Money::of('1.0E-5');             // throws, and so do '+5', '.5', '5.', '1,000' and ''
```

A float or a bool always throws, with or without `strict_types`. `null` is a `TypeError`, so deal with an empty column
first.

## Calculating

Every method hands back a new amount. `->value` is the digits, and `(string)` and JSON give the same.

```php
$a = Money::of('0.10000');

$a->add('0.2')->value;      // '0.30000'
$a->subtract('0.2')->value; // '-0.10000'
$a->multiply(3)->value;     // '0.30000'
$a->divide(3)->value;       // '0.033333333': truncated at nine decimals
$a->divide(3, 2)->value;    // '0.03'

Money::sum(['0.1', 2, Money::of('0.5')])->value; // '2.6'
Money::zero()->value;                            // '0'
```

Compare with `equals()`, `isGreaterThan()`, `isLessThan()`, `isAtLeast()` and `isAtMost()`, or `compare()` for a sort, and
ask `isZero()` and `isPositive()`. They see every digit, where a float would not.

## Cutting

`cut()` truncates, so a printed or paid figure is never larger in size than the stored one. It pads to the decimals you
ask for.

```php
Money::of('1234.56789')->cut(2)->value;                                  // '1234.56'
Money::of('1234.56789')->cut(2, \RoundingMode::HalfAwayFromZero)->value; // '1234.57'
Money::of('5')->cut(6)->value;                                           // '5.000000'
```

`percent()` takes a share at nine decimals, truncated. Pass decimals and a mode to change that. It keeps every digit of
the product and cuts once, so a tie cannot round twice.

```php
Money::of('0.001345500')->percent('7.5')->value;                                // '0.000100912'
Money::of('0.00002')->percent('75', 5, \RoundingMode::HalfAwayFromZero)->value; // '0.00002'
```

## Printing

```php
Money::balance('12345.678912345'); // '$12,345.6789'
Money::price('4.999');             // '$4.99'
Money::compact('5150');            // '$5.1K'
```

Each takes a `Money`, a string or an int. `balance()` is for what a member holds or earned, `price()` for a price, a fee
or a payment, always at two decimals, and `compact()` for a headline figure: `K`, `M` or `B` with at most one decimal, or
whole units below 1,000. Every format truncates, and the sign goes before the symbol: `-$1,234.56`. The output is the
same in every language: it does not use Laravel's `Number` or ICU, whose symbol changes by locale (`$US` in French).

`balance()` takes its decimals from the config, or from the call:

```php
Money::balance('12345.67', 0); // '$12,345'
```

`decimal()` prints an amount with no symbol, such as a percentage, in a language's digits, grouping and decimal sign.
It shows every decimal and drops trailing zeros, or truncates and pads to the decimals you give:

```php
Money::decimal('12.50');                // '12.5'
Money::decimal('12.5', locale: 'fr');   // '12,5'
Money::decimal('1234.5', locale: 'de'); // '1.234,5'
Money::decimal('12.5', 2);              // '12.50'
```

The language is the one Laravel's `Number` formats in (`en` until `Number::useLocale()` sets another), unless the call
names one. A locale keeps the numbering system it names: under `ar@numbers=latn`, Arabic prints Latin digits. ICU does
the formatting but takes only an int or a float, so the package hands it the whole part as an int and writes the
decimals itself: no float ever holds the amount. A whole part past `PHP_INT_MAX` throws an `InvalidArgumentException`.

In Blade, import the class: there is no facade.

```blade
@use('ExactMoney\Money')

{{ Money::balance($user->balance) }}
```

## Validating

`ExactMoney\Rules\Amount` is for a typed amount. It refuses what `numeric` lets through (`1e3`, `+5`, `.5`), and a
negative or a float. Give it the decimals and the top of the column it fills, or the database rounds or refuses the
rest:

```php
use ExactMoney\Rules\Amount;

$request->validate([
    'rate'    => ['required', new Amount(decimals: 6, max: '999999')],
    'balance' => ['required', new Amount(decimals: 5, max: '9999999.99999')],
]);
```

The defaults are `decimals: 9` and `max: '999999999'`. It adds no messages of its own: it uses Laravel's
`validation.decimal`, `validation.min.numeric` and `validation.max.numeric`.

## Configuration

Optional: publish only to change a default.

```bash
php artisan vendor:publish --tag=money-config
```

| Key                | Default | Meaning                                |
|--------------------|---------|----------------------------------------|
| `symbol`           | `$`     | Printed before every amount.           |
| `balance_decimals` | `4`     | The decimals `Money::balance()` shows. |

## API

| Call                                                                                    | Gives                                                         |
|-----------------------------------------------------------------------------------------|---------------------------------------------------------------|
| `Money::of($amount)`, `Money::zero()`, `Money::sum($amounts)`                           | A `Money`.                                                    |
| `add()`, `subtract()`, `multiply()`, `divide($divisor, $decimals = 9)`                  | A new `Money`.                                                |
| `cut($decimals, $mode = TowardsZero)`                                                   | A new `Money`, padded or cut to `$decimals`.                  |
| `percent($percent, $decimals = 9, $mode = TowardsZero)`                                 | A new `Money`, cut once.                                      |
| `compare()`, `equals()`, `isGreaterThan()`, `isLessThan()`, `isAtLeast()`, `isAtMost()` | An `int` for `compare()`, a `bool` for the rest.              |
| `isZero()`, `isPositive()`                                                              | A `bool`.                                                     |
| `Money::balance($amount, $decimals = null)`, `Money::price()`, `Money::compact()`       | A printed string, such as `$1,234.5678`.                      |
| `Money::decimal($amount, $decimals = null, $locale = null)`                             | A printed number in a language, such as `12,5`.               |
| `->value`, `(string)`, `json_encode()`                                                  | The digits, such as `'1234.567800000'`.                       |
| `'balance' => Money::class` in `casts()`                                                | The cast.                                                     |
| `new ExactMoney\Rules\Amount(decimals: 9, max: '999999999')`                            | The validation rule.                                          |
| `Money::SCALE`                                                                          | `9`: the decimals `divide()` and `percent()` keep by default. |

An amount argument is a `Money`, a string or an int; a float, a bool or an inexact string throws `InvalidAmount`. `$mode`
is PHP's `RoundingMode`.

## Testing

Run your suite on the same database as the app, not SQLite: in `phpunit.xml`, change `DB_CONNECTION` and point
`DB_DATABASE` at a test database of its own, in place of `:memory:`. A factory or seeder gives a cast column a string or
an int, never a float.

## What it leaves out

Rounding rules, fees, minimums, CPM and payout scales are your site's policy, so they stay at your call sites. There is
no currency object and no conversion: one site, one currency. For several currencies, use `moneyphp/money`.

## Upgrading

### From 1.1

Nothing to change in code. 1.2 requires Laravel 13.10 or newer.

### From 1.0

Nothing to change. New in 1.1: `Money::decimal()` prints an amount with no symbol, such as a percentage, in a language's
digits, grouping and decimal sign ([Printing](#printing)). 1.1 needs PHP's `intl` extension.

Since 1.0.2, a model's `increment()` or `decrement()` on a money column that is `null` throws a `LogicException`,
where 1.0.0 threw a `TypeError` and 1.0.1 counted it as zero while SQL left the row `null`. On a column the model doesn't
hold, they count from zero, where 1.0.0 threw ([the rules](#the-rules)). A query's `increment()` is unchanged.

Require `"ismailnakkar/laravel-money": "^1.1.0"` to call `Money::decimal()`, else `"^1.0.2"`.

### From 0.3

Nothing changes.

### From 0.2

`isNegative()` is gone: `$money->isNegative()` becomes `$money->isLessThan(0)`.

### From 0.1

An amount is now an object, so this is a break. Change the app and the package in one deploy.

1. Cast each money column to `Money::class`, and delete any other cast on it.
2. `Money::of()` returns a `Money`. Where you need the digits, read `->value`.
3. `Money::cut($amount, 2)` is now `Money::of($amount)->cut(2)`, and `Money::percent($amount, $percent)` is
   `Money::of($amount)->percent($percent)`. Both return a `Money`.
4. Replace `bcadd`, `bcsub`, `bcmul`, `bcdiv` and `bccomp` on amounts with `add()`, `subtract()`, `multiply()`, `divide()` and the
   comparisons. They still work in a file without `strict_types`, where PHP turns a `Money` into a string.
5. Find every truth test on an amount: `if ($amount)`, `empty($amount)`, `$amount ?: …` and `! $amount`. An object is
   always true, so each one becomes `isZero()` or `isPositive()`. Comparing with `>` or `==` throws or misreads too.
6. Pass `$amount->value` to a query's `increment()`, `decrement()` and `incrementEach()`.
7. `+`, `array_sum()` and a collection's `sum()` throw on a `Money`: use `add()` and `Money::sum()`.
8. Wrap a query's `sum()` in `Money::of()`, if you want a `Money`.
9. A factory or seeder that sets a cast column to a float now throws: give it a string.
10. `Money::of()` refuses what `bccomp()` let through, such as `.5` and `+5`. Check amounts you stored as text, such as
    settings, before you deploy.
11. Work through [the rules](#the-rules): comparing at a scale, the cache and logs, accessors and `is_scalar()` each need a
    change at the call site, and the suite won't always say so.

`Money::balance()`, `price()`, `compact()` and the `Amount` rule are unchanged.

## Licence

MIT.
