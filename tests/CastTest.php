<?php

declare(strict_types=1);

namespace ExactMoney\Tests;

use ExactMoney\InvalidAmount;
use ExactMoney\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;

/** On text columns: SQLite has no DECIMAL, and would read back the float Money refuses. */
final class CastTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('wallets', static function (Blueprint $table): void {
            $table->id();
            $table->text('balance')->nullable();
        });
    }

    public function test_a_stored_amount_reads_as_a_money(): void
    {
        $wallet = Wallet::query()->create(['balance' => '0.10000']);

        $this->assertInstanceOf(Money::class, $wallet->fresh()?->balance);
        $this->assertSame('0.10000', $wallet->fresh()?->balance->value);
    }

    public function test_an_empty_column_stays_null(): void
    {
        $this->assertNull(Wallet::query()->create(['balance' => null])->fresh()?->balance);
    }

    public function test_a_money_a_string_and_an_int_all_store_their_digits(): void
    {
        foreach ([[Money::of('1.50'), '1.50'], ['2.50', '2.50'], [3, '3']] as [$amount, $stored]) {
            $wallet = Wallet::query()->create(['balance' => $amount]);

            $this->assertSame($stored, $wallet->getAttributes()['balance']);
        }
    }

    public function test_a_float_never_reaches_the_column(): void
    {
        $this->expectException(InvalidAmount::class);

        new Wallet(['balance' => 0.1]);
    }

    public function test_a_float_already_on_the_row_is_refused_on_reading(): void
    {
        $wallet = (new Wallet)->setRawAttributes(['balance' => 0.1]);

        $this->expectException(InvalidAmount::class);

        $wallet->balance;
    }

    public function test_a_model_can_increment_and_decrement_its_amount(): void
    {
        $wallet = Wallet::query()->create(['balance' => '1.50000']);

        $wallet->increment('balance', Money::of('0.25'));
        $this->assertSame('1.75000', $wallet->balance?->value);

        $wallet->decrement('balance', '0.5');
        $this->assertSame('1.25000', $wallet->balance?->value);
    }

    public function test_a_model_selected_without_its_amount_still_increments_and_decrements_it(): void
    {
        $id = Wallet::query()->create(['balance' => '1.50000'])->getKey();
        $wallet = Wallet::query()->select('id')->findOrFail($id);

        $wallet->increment('balance', Money::of('0.25'));
        $wallet->decrement('balance', '0.5');

        $this->assertSame('1.25', DB::table('wallets')->value('balance'));
        $this->assertSame('-0.25', $wallet->balance?->value);
    }

    public function test_an_empty_amount_refuses_to_increment(): void
    {
        $wallet = Wallet::query()->create(['balance' => null]);

        $this->expectException(LogicException::class);

        $wallet->increment('balance', '0.25');
    }

    public function test_a_query_takes_a_money_but_its_increment_needs_the_digits(): void
    {
        DB::table('wallets')->insert(['balance' => '1.5']);

        $this->assertSame(1, DB::table('wallets')->where('balance', Money::of('1.5'))->count());

        DB::table('wallets')->update(['balance' => Money::of('2.5')]);
        $this->assertSame('2.5', DB::table('wallets')->value('balance'));

        $this->expectException(InvalidArgumentException::class);

        DB::table('wallets')->increment('balance', Money::of('1'));
    }

    public function test_an_equal_amount_leaves_the_model_clean(): void
    {
        $wallet = Wallet::query()->create(['balance' => '1.50000'])->fresh();

        $wallet?->fill(['balance' => Money::of('1.50000')]);

        $this->assertFalse($wallet?->isDirty());
    }

    public function test_a_model_encodes_its_amount_as_digits(): void
    {
        $this->assertSame('{"balance":"0.10000"}', (new Wallet(['balance' => '0.10000']))->toJson());
    }
}

/** @property Money|null $balance */
final class Wallet extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['balance' => Money::class];
    }
}
