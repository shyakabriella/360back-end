<?php

use App\Models\ApartmentCategory;
use App\Models\ApartmentUnit;
use App\Models\User;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$app->make(ConsoleKernel::class)->bootstrap();

if (! $app->environment('local', 'testing')) {
    throw new RuntimeException(
        'Only local and testing environments are allowed.'
    );
}

$database = DB::connection()->selectOne(
    'SELECT DATABASE() AS db_name',
    [],
    false
)->db_name;

if ($database !== '360_view_apartment') {
    throw new RuntimeException('Incorrect database.');
}

$hotel = app(ApartmentUnitService::class)->property();

if (
    $hotel->code !== '360-KABEZA'
    || $hotel->public_id !== '01ma2ew079v5ehzkvw7dn97pz2'
) {
    throw new RuntimeException('Incorrect property.');
}

$admin = User::where('email', 'admin@360view.test')
    ->where('status', 'active')
    ->firstOrFail();

$category = ApartmentCategory::query()
    ->where('hotel_id', $hotel->id)
    ->where('organization_id', $hotel->organization_id)
    ->firstOrFail();

$kernel = $app->make(HttpKernel::class);

$passed = 0;

$base = '/api/v1/hotels/'
    .$hotel->public_id
    .'/availability';

$tables = [
    'apartment_units',
    'apartment_availability_blocks',
    'apartment_availability_histories',
    'personal_access_tokens',
];

$before = [];

foreach ($tables as $table) {
    $before[$table] = DB::table($table)->count();
}

echo 'Database: '.$database.PHP_EOL;
echo 'Property: '.$hotel->name.PHP_EOL;
echo 'Administrator: '.$admin->name.PHP_EOL;
echo PHP_EOL;

DB::beginTransaction();

try {
    $token = $admin->createToken(
        'module09-temporary-test',
        ['*'],
        now()->addMinutes(10)
    )->plainTextToken;

    $api = function (
        string $method,
        string $path,
        array $data,
        int $expected,
        string $label
    ) use (
        $kernel,
        $token,
        &$passed
    ): array {
        Auth::forgetGuards();

        $isGet = $method === 'GET';

        $request = Request::create(
            $path,
            $method,
            $isGet ? $data : [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => '127.0.0.1',
            ],
            $isGet ? null : json_encode(
                $data,
                JSON_THROW_ON_ERROR
            )
        );

        $response = $kernel->handle($request);

        $status = $response->getStatusCode();

        $json = json_decode(
            $response->getContent(),
            true
        );

        if ($status !== $expected) {
            echo PHP_EOL;
            echo 'FAILED: '.$label.PHP_EOL;
            echo 'Expected HTTP: '.$expected.PHP_EOL;
            echo 'Received HTTP: '.$status.PHP_EOL;
            echo 'Message: '.($json['message'] ?? 'Unknown error').PHP_EOL;

            if (! empty($json['errors'])) {
                print_r($json['errors']);
            }

            throw new RuntimeException(
                'Unexpected API response.'
            );
        }

        $passed++;

        echo "PASS {$passed}: {$label} [HTTP {$status}]".PHP_EOL;

        return $json ?? [];
    };

    $check = function (
        bool $condition,
        string $label
    ) use (&$passed): void {
        if (! $condition) {
            throw new RuntimeException(
                'FAILED: '.$label
            );
        }

        $passed++;

        echo "PASS {$passed}: {$label}".PHP_EOL;
    };

    $identifier = strtoupper(Str::random(10));

    $unit = new ApartmentUnit;

    $unit->organization_id = $hotel->organization_id;
    $unit->hotel_id = $hotel->id;
    $unit->apartment_category_id = $category->id;
    $unit->unit_code = 'API-'.$identifier;
    $unit->unit_number = 'API-'.$identifier;
    $unit->name = 'Temporary API Test Apartment';
    $unit->operational_status = 'active';
    $unit->created_by = $admin->id;
    $unit->updated_by = $admin->id;

    $unit->saveOrFail();

    $start = now('Africa/Kigali')
        ->addDays(30)
        ->startOfDay();

    $date = static fn (int $days): string => $start->copy()->addDays($days)->toDateString();

    $period = [
        'start_date' => $date(0),
        'end_date' => $date(7),
    ];

    echo '========== CALENDAR TESTS =========='.PHP_EOL;

    $calendar = $api(
        'GET',
        $base.'/calendar',
        array_merge($period, [
            'unit_public_id' => $unit->public_id,
        ]),
        200,
        'Administrator can open availability calendar'
    );

    $check(
        ($calendar['data'][0]['public_id'] ?? null)
            === $unit->public_id,
        'Calendar returns the correct apartment'
    );

    $statistics = $api(
        'GET',
        $base.'/statistics',
        $period,
        200,
        'Availability statistics accessible'
    );

    $check(
        ($statistics['data']['total_units'] ?? 0) >= 1,
        'Statistics include temporary apartment'
    );

    $search = $api(
        'GET',
        $base.'/search',
        array_merge($period, [
            'unit_public_id' => $unit->public_id,
        ]),
        200,
        'Available apartment search works'
    );

    $check(
        count($search['data'] ?? []) === 1,
        'Temporary apartment is available'
    );

    $api(
        'GET',
        $base.'/calendar',
        [
            'start_date' => $date(7),
            'end_date' => $date(0),
        ],
        422,
        'Invalid calendar dates rejected'
    );

    echo PHP_EOL;
    echo '========== BLOCK CREATION TESTS =========='.PHP_EOL;

    $payload = [
        'unit_public_id' => $unit->public_id,
        'title' => 'Temporary API Maintenance',
        'block_type' => 'maintenance',
        'start_date' => $date(0),
        'end_date' => $date(5),
        'reason' => 'Automated availability API test',
        'internal_notes' => 'Temporary test record',
    ];

    $created = $api(
        'POST',
        $base.'/blocks',
        $payload,
        201,
        'Create availability block'
    );

    $blockId = $created['data']['public_id'] ?? null;

    $check(
        is_string($blockId) && strlen($blockId) === 26,
        'Block receives a public identifier'
    );

    $api(
        'POST',
        $base.'/blocks',
        $payload,
        422,
        'Duplicate availability block rejected'
    );

    $api(
        'POST',
        $base.'/blocks',
        array_merge($payload, [
            'start_date' => $date(3),
            'end_date' => $date(9),
        ]),
        422,
        'Overlapping block rejected'
    );

    $api(
        'POST',
        $base.'/blocks',
        array_merge($payload, [
            'block_type' => 'invalid_type',
        ]),
        422,
        'Invalid block type rejected'
    );

    $api(
        'POST',
        $base.'/blocks',
        array_merge($payload, [
            'hotel_id' => $hotel->id,
        ]),
        422,
        'Client-supplied hotel ID rejected'
    );

    $api(
        'GET',
        $base.'/blocks',
        [],
        200,
        'Availability block listing accessible'
    );

    $details = $api(
        'GET',
        $base.'/blocks/'.$blockId,
        [],
        200,
        'Availability block details accessible'
    );

    $check(
        ($details['data']['status'] ?? null) === 'active',
        'Created block is active'
    );

    $blockedSearch = $api(
        'GET',
        $base.'/search',
        array_merge($period, [
            'unit_public_id' => $unit->public_id,
        ]),
        200,
        'Search after blocking apartment'
    );

    $check(
        count($blockedSearch['data'] ?? []) === 0,
        'Blocked apartment excluded from search'
    );

    $blockedCalendar = $api(
        'GET',
        $base.'/calendar',
        array_merge($period, [
            'unit_public_id' => $unit->public_id,
        ]),
        200,
        'Calendar after creating block'
    );

    $check(
        count($blockedCalendar['data'][0]['blocks'] ?? []) === 1,
        'Calendar displays availability block'
    );

    echo PHP_EOL;
    echo '========== UPDATE TESTS =========='.PHP_EOL;

    $updated = $api(
        'PATCH',
        $base.'/blocks/'.$blockId,
        [
            'title' => 'Updated API Maintenance',
            'end_date' => $date(4),
        ],
        200,
        'Update availability block'
    );

    $check(
        ($updated['data']['title'] ?? null)
            === 'Updated API Maintenance',
        'Updated block title saved'
    );

    $api(
        'PATCH',
        $base.'/blocks/'.$blockId,
        [
            'status' => 'cancelled',
        ],
        422,
        'Direct status manipulation rejected'
    );

    echo PHP_EOL;
    echo '========== CANCELLATION TESTS =========='.PHP_EOL;

    $api(
        'PATCH',
        $base.'/blocks/'.$blockId.'/cancel',
        [],
        422,
        'Cancellation without reason rejected'
    );

    $cancelled = $api(
        'PATCH',
        $base.'/blocks/'.$blockId.'/cancel',
        [
            'reason' => 'Maintenance completed',
        ],
        200,
        'Cancel availability block'
    );

    $check(
        ($cancelled['data']['status'] ?? null)
            === 'cancelled',
        'Cancellation status saved'
    );

    $api(
        'PATCH',
        $base.'/blocks/'.$blockId.'/cancel',
        [
            'reason' => 'Repeated cancellation',
        ],
        422,
        'Repeated cancellation rejected'
    );

    $history = $api(
        'GET',
        $base.'/blocks/'.$blockId.'/history',
        [],
        200,
        'Availability history accessible'
    );

    $check(
        ($history['meta']['total'] ?? 0) === 3,
        'Creation, update and cancellation recorded'
    );

    $released = $api(
        'GET',
        $base.'/search',
        array_merge($period, [
            'unit_public_id' => $unit->public_id,
        ]),
        200,
        'Search after cancellation'
    );

    $check(
        count($released['data'] ?? []) === 1,
        'Apartment available again after cancellation'
    );

    echo PHP_EOL;
    echo "AUTHENTICATED API TESTS PASSED: {$passed}".PHP_EOL;

} finally {
    Auth::forgetGuards();

    DB::rollBack();

    echo PHP_EOL;
    echo 'Database transaction rolled back.'.PHP_EOL;
}

echo PHP_EOL;
echo '========== CLEANUP VERIFICATION =========='.PHP_EOL;

foreach ($tables as $table) {
    $after = DB::table($table)->count();

    if ($after !== $before[$table]) {
        throw new RuntimeException(
            "Unexpected record count in {$table}."
        );
    }

    echo "PASS: {$table} restored.".PHP_EOL;
}

echo PHP_EOL;
echo 'MODULE 09 AUTHENTICATED API TESTS COMPLETE'.PHP_EOL;
