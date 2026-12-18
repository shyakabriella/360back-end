<?php

use App\Models\ApartmentCategory;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$kernel->bootstrap();

$database = DB::connection()->getDatabaseName();

if (
    $database !== '360_view_apartment'
    || ! $app->environment('local')
) {
    throw new RuntimeException(
        'This test must run on the local 360 database.'
    );
}

$admin = User::where(
    'email',
    'admin@360view.test'
)->where('status', 'active')->firstOrFail();

$hotel = Hotel::where(
    'code',
    '360-KABEZA'
)->where(
    'public_id',
    config('apartment_units.property_public_id')
)->firstOrFail();

$category = ApartmentCategory::where(
    'hotel_id',
    $hotel->id
)->where(
    'is_active',
    true
)->orderBy('id')->firstOrFail();

$base = '/api/v1/hotels/'
    .$hotel->public_id
    .'/apartment-units';

$before = DB::table('apartment_units')->count();

$beforeHistory = DB::table(
    'apartment_unit_histories'
)->count();

DB::beginTransaction();

$failed = false;

try {
    echo "========================================\n";
    echo "MODULE 08 AUTHENTICATED API TEST\n";
    echo "========================================\n";

    echo 'Database: '.$database.PHP_EOL;
    echo 'Property: '.$hotel->name.PHP_EOL;
    echo 'Category: '.$category->name.PHP_EOL;

    $token = $admin->createToken(
        'Module 08 temporary test',
        ['*'],
        now()->addMinutes(5)
    )->plainTextToken;

    $call = function (
        string $method,
        string $path,
        array $data = [],
        array $expected = [200]
    ) use ($kernel, $token) {
        Auth::forgetGuards();

        $request = Request::create(
            $path,
            $method,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            ],
            json_encode($data, JSON_THROW_ON_ERROR)
        );

        $response = $kernel->handle($request);

        $status = $response->getStatusCode();

        $json = json_decode(
            $response->getContent(),
            true
        );

        echo PHP_EOL;
        echo $method.' '.$path.PHP_EOL;
        echo 'HTTP STATUS: '.$status.PHP_EOL;

        if (! in_array($status, $expected, true)) {
            echo 'FAILED'.PHP_EOL;

            echo json_encode([
                'message' => $json['message'] ?? 'Request failed',
                'errors' => $json['errors'] ?? null,
            ], JSON_PRETTY_PRINT).PHP_EOL;

            throw new RuntimeException(
                'Unexpected HTTP response.'
            );
        }

        echo 'PASSED'.PHP_EOL;

        return $json;
    };

    echo "\n========== TEST 1: SELECT PROPERTY ==========\n";

    $call(
        'POST',
        '/api/v1/auth/hotels/'
        .$hotel->public_id
        .'/select'
    );

    echo "\n========== TEST 2: UNIT LIST ==========\n";

    $call('GET', $base);

    echo "\n========== TEST 3: STATISTICS ==========\n";

    $statistics = $call(
        'GET',
        $base.'/statistics'
    );

    print_r($statistics['data'] ?? []);

    echo "\n========== TEST 4: REGISTER UNIT ==========\n";

    $number = 'TEST-'.strtoupper(bin2hex(random_bytes(4)));

    $payload = [
        'category_public_id' => $category->public_id,
        'unit_number' => $number,
        'name' => 'Temporary Test Apartment',
        'building' => 'Test Block',
        'floor' => 'Ground Floor',
        'max_guests' => 2,
        'size_sqm' => '75.00',
        'furnishing' => 'furnished',
        'description' => 'Temporary verification record.',
    ];

    $created = $call(
        'POST',
        $base,
        $payload,
        [201]
    );

    $unit = $created['data']['public_id'] ?? null;

    if (! $unit) {
        throw new RuntimeException(
            'Missing unit public ID.'
        );
    }

    echo 'Generated code: '
        .$created['data']['unit_code']
        .PHP_EOL;

    echo "\n========== TEST 5: DUPLICATE PREVENTION ==========\n";

    $call(
        'POST',
        $base,
        $payload,
        [422]
    );

    echo "\n========== TEST 6: VIEW UNIT ==========\n";

    $call('GET', $base.'/'.$unit);

    echo "\n========== TEST 7: UPDATE UNIT ==========\n";

    $updated = $call(
        'PATCH',
        $base.'/'.$unit,
        [
            'name' => 'Updated Test Apartment',
            'max_guests' => 3,
        ]
    );

    if (($updated['data']['max_guests'] ?? null) != 3) {
        throw new RuntimeException(
            'Unit update was not persisted.'
        );
    }

    echo "\n========== TEST 8: MAINTENANCE ==========\n";

    $call(
        'PATCH',
        $base.'/'.$unit.'/maintenance',
        [
            'operational_status' => 'maintenance',
            'reason' => 'Temporary maintenance test.',
        ]
    );

    echo "\n========== TEST 9: ACTIVATE ==========\n";

    $call(
        'PATCH',
        $base.'/'.$unit.'/activate'
    );

    echo "\n========== TEST 10: DEACTIVATE ==========\n";

    $call(
        'PATCH',
        $base.'/'.$unit.'/deactivate',
        [
            'reason' => 'Temporary deactivation test.',
        ]
    );

    echo "\n========== TEST 11: DISPLAY ORDER ==========\n";

    $call(
        'PATCH',
        $base.'/'.$unit.'/reorder',
        [
            'display_order' => 10,
        ]
    );

    echo "\n========== TEST 12: ARCHIVE ==========\n";

    $call(
        'DELETE',
        $base.'/'.$unit,
        [
            'reason' => 'Temporary archive test.',
        ]
    );

    echo "\n========== TEST 13: RESTORE ==========\n";

    $call(
        'PATCH',
        $base.'/'.$unit.'/restore'
    );

    echo "\n========== TEST 14: HISTORY ==========\n";

    $history = $call(
        'GET',
        $base.'/'.$unit.'/history'
    );

    echo 'History records: '
        .($history['total'] ?? 0)
        .PHP_EOL;

    if (($history['total'] ?? 0) < 1) {
        throw new RuntimeException(
            'History records were not created.'
        );
    }

    echo "\n========== ALL API TESTS PASSED ==========\n";

} catch (Throwable $e) {

    $failed = true;

    echo "\n========== TEST FAILED ==========\n";
    echo $e->getMessage().PHP_EOL;

} finally {

    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    echo "\n========== DATABASE CLEANUP ==========\n";

    $after = DB::table('apartment_units')->count();

    $afterHistory = DB::table(
        'apartment_unit_histories'
    )->count();

    echo 'Units before test: '.$before.PHP_EOL;
    echo 'Units after test: '.$after.PHP_EOL;

    echo 'History before test: '.$beforeHistory.PHP_EOL;
    echo 'History after test: '.$afterHistory.PHP_EOL;

    if (
        $before === $after &&
        $beforeHistory === $afterHistory
    ) {
        echo "TEST RECORD COUNTS RESTORED SUCCESSFULLY\n";
    } else {
        $failed = true;
        echo "WARNING: CHECK DATABASE RECORDS\n";
    }
}

exit($failed ? 1 : 0);
