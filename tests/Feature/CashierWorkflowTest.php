<?php

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Cashier\Services\RegisterJournal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(config('database.connections.sqlite.url'))->toBeEmpty();

    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});

test('cashier journal records the register and actor together with the action', function (): void {
    [$registerId, $actor] = cashierJournalRegister();
    $subject = (string) Str::ulid();
    $journal = app(RegisterJournal::class);

    $journal->lock($registerId, function (stdClass $register) use ($journal, $actor, $subject): void {
        $journal->record($register, $actor->id, 'register.opened', $subject, ['currency' => 'RWF']);
    });

    $history = DB::table('cashier_register_history')->sole();
    expect($history->register_id)->toBe($registerId)
        ->and($history->actor_id)->toBe($actor->id)
        ->and($history->action)->toBe('register.opened')
        ->and($history->subject)->toBe($subject)
        ->and(json_decode($history->details, true))->toBe(['currency' => 'RWF']);
});

test('cashier journal rolls back history if the register operation fails', function (): void {
    [$registerId, $actor] = cashierJournalRegister();
    $journal = app(RegisterJournal::class);

    expect(fn () => $journal->lock($registerId, function (stdClass $register) use ($journal, $actor): void {
        $journal->record($register, $actor->id, 'register.opened', (string) Str::ulid());

        throw new RuntimeException('Register operation failed.');
    }))->toThrow(RuntimeException::class, 'Register operation failed.');

    $this->assertDatabaseEmpty('cashier_register_history');
});

/** @return array{int, User} */
function cashierJournalRegister(): array
{
    $hotel = Hotel::factory()->create();
    $actor = User::factory()->create();
    $outlet = Outlet::query()->forceCreate([
        'hotel_id' => $hotel->id,
        'name' => 'Dining',
        'code' => 'DIN',
        'slug' => 'dining',
        'type' => 'restaurant',
    ]);
    $registerId = DB::table('cash_registers')->insertGetId([
        'public_id' => (string) Str::ulid(),
        'hotel_id' => $hotel->id,
        'outlet_id' => $outlet->id,
        'name' => 'Main register',
        'code' => 'MAIN',
        'currency' => 'RWF',
        'precision' => 0,
        'timezone' => 'Africa/Kigali',
    ]);

    return [$registerId, $actor];
}
