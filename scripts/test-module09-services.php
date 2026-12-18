<?php

use App\Models\ApartmentAvailabilityBlock;
use App\Models\ApartmentAvailabilityHistory;
use App\Models\ApartmentCategory;
use App\Models\ApartmentUnit;
use App\Models\User;
use App\Modules\ApartmentAvailability\Services\AvailabilityBlockService;
use App\Modules\ApartmentAvailability\Services\AvailabilityCalendarService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local', 'testing')) {
    throw new RuntimeException(
        'This test is only allowed in local or testing environments.'
    );
}

$database = DB::connection()->selectOne(
    'SELECT DATABASE() AS db_name',
    [],
    false
)->db_name;

if ($database !== '360_view_apartment') {
    throw new RuntimeException('Unexpected database.');
}

$calendar = app(AvailabilityCalendarService::class);
$service = app(AvailabilityBlockService::class);

$property = $calendar->property();

if (
    $property->code !== '360-KABEZA'
    || $property->public_id !== '01ma2ew079v5ehzkvw7dn97pz2'
) {
    throw new RuntimeException('Unexpected property.');
}

$user = User::where('email', 'admin@360view.test')
    ->where('status', 'active')
    ->firstOrFail();

$category = ApartmentCategory::query()
    ->where('hotel_id', $property->id)
    ->where('organization_id', $property->organization_id)
    ->firstOrFail();

$passed = 0;

function checkResult(bool $condition, string $message): void
{
    global $passed;

    if (! $condition) {
        throw new RuntimeException('FAILED: '.$message);
    }

    $passed++;

    echo "PASS {$passed}: {$message}".PHP_EOL;
}

function expectValidation(
    callable $callback,
    string $message
): void {
    try {
        $callback();
    } catch (ValidationException $exception) {
        checkResult(true, $message);

        return;
    }

    throw new RuntimeException('FAILED: '.$message);
}

$before = [
    ApartmentUnit::withTrashed()->count(),
    ApartmentAvailabilityBlock::count(),
    ApartmentAvailabilityHistory::count(),
];

echo 'Database: '.$database.PHP_EOL;
echo 'Property: '.$property->name.PHP_EOL;
echo 'Starting rollback-safe service tests.'.PHP_EOL.PHP_EOL;

DB::beginTransaction();

try {
    $identifier = strtoupper(Str::random(10));

    $unit = new ApartmentUnit;

    $unit->organization_id = $property->organization_id;
    $unit->hotel_id = $property->id;
    $unit->apartment_category_id = $category->id;
    $unit->unit_code = 'TEST-'.$identifier;
    $unit->unit_number = 'TEST-'.$identifier;
    $unit->name = 'Temporary availability test';
    $unit->operational_status = 'active';
    $unit->created_by = $user->id;
    $unit->updated_by = $user->id;

    $unit->saveOrFail();

    $start = now('Africa/Kigali')->addDays(30)->startOfDay();

    $date = static fn (int $days): string => $start->copy()->addDays($days)->toDateString();

    checkResult(
        $calendar->isAvailable(
            $unit->public_id,
            $date(0),
            $date(5)
        ),
        'New apartment is available'
    );

    $data = [
        'unit_public_id' => $unit->public_id,
        'title' => 'Temporary maintenance test',
        'block_type' => 'maintenance',
        'start_date' => $date(0),
        'end_date' => $date(5),
        'reason' => 'Automated service verification',
        'internal_notes' => 'Temporary test record',
    ];

    $block = $service->create($data, $user);

    checkResult(
        $block->status === 'active',
        'Availability block created'
    );

    checkResult(
        $service->histories($block->public_id)->count() === 1,
        'Creation history recorded'
    );

    checkResult(
        ! $calendar->isAvailable(
            $unit->public_id,
            $date(1),
            $date(3)
        ),
        'Blocked apartment is unavailable'
    );

    expectValidation(
        fn () => $service->create($data, $user),
        'Duplicate block rejected'
    );

    expectValidation(
        fn () => $service->create(array_merge($data, [
            'start_date' => $date(3),
            'end_date' => $date(8),
        ]), $user),
        'Overlapping dates rejected'
    );

    expectValidation(
        fn () => $service->create(array_merge($data, [
            'start_date' => $date(-2),
            'end_date' => $date(9),
        ]), $user),
        'Enclosing date range rejected'
    );

    checkResult(
        $calendar->isAvailable(
            $unit->public_id,
            $date(5),
            $date(8)
        ),
        'Same-day checkout and arrival allowed'
    );

    $second = $service->create(array_merge($data, [
        'title' => 'Adjacent block',
        'start_date' => $date(5),
        'end_date' => $date(8),
        'block_type' => 'owner_use',
    ]), $user);

    checkResult(
        $second->status === 'active',
        'Adjacent block created successfully'
    );

    expectValidation(
        fn () => $service->update(
            $block->public_id,
            ['end_date' => $date(6)],
            $user
        ),
        'Conflicting update rejected'
    );

    $updated = $service->update(
        $block->public_id,
        [
            'title' => 'Updated maintenance',
            'end_date' => $date(4),
        ],
        $user
    );

    checkResult(
        $updated->title === 'Updated maintenance',
        'Block updated successfully'
    );

    checkResult(
        $service->histories($block->public_id)->count() === 2,
        'Update history recorded'
    );

    expectValidation(
        fn () => $service->cancel(
            $block->public_id,
            '',
            $user
        ),
        'Cancellation without reason rejected'
    );

    $cancelled = $service->cancel(
        $block->public_id,
        'Maintenance completed early',
        $user
    );

    checkResult(
        $cancelled->status === 'cancelled',
        'Block cancelled successfully'
    );

    checkResult(
        $calendar->isAvailable(
            $unit->public_id,
            $date(0),
            $date(5)
        ),
        'Cancelled block releases apartment'
    );

    checkResult(
        $service->histories($block->public_id)->count() === 3,
        'Cancellation history recorded'
    );

    expectValidation(
        fn () => $service->cancel(
            $block->public_id,
            'Second cancellation',
            $user
        ),
        'Repeated cancellation rejected'
    );

    expectValidation(
        fn () => $service->update(
            $block->public_id,
            ['title' => 'Invalid update'],
            $user
        ),
        'Cancelled block cannot be edited'
    );

    expectValidation(
        fn () => $service->create(array_merge($data, [
            'block_type' => 'unknown_type',
        ]), $user),
        'Invalid block type rejected'
    );

    expectValidation(
        fn () => $service->create(array_merge($data, [
            'end_date' => $date(0),
        ]), $user),
        'Zero-length block rejected'
    );

    foreach ([
        'inactive',
        'maintenance',
        'out_of_service',
    ] as $status) {
        $unit->operational_status = $status;
        $unit->saveOrFail();

        checkResult(
            ! $calendar->isAvailable(
                $unit->public_id,
                $date(10),
                $date(12)
            ),
            "Apartment with status {$status} excluded"
        );
    }

    echo PHP_EOL;
    echo "SERVICE TESTS PASSED: {$passed}".PHP_EOL;

} finally {
    DB::rollBack();

    echo 'Test transaction rolled back.'.PHP_EOL;
}

$after = [
    ApartmentUnit::withTrashed()->count(),
    ApartmentAvailabilityBlock::count(),
    ApartmentAvailabilityHistory::count(),
];

checkResult(
    $before === $after,
    'Original database record counts restored'
);

echo PHP_EOL;
echo "TOTAL PASSED: {$passed}".PHP_EOL;
echo 'MODULE 09 SERVICE VERIFICATION COMPLETE'.PHP_EOL;
