<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'mysql' || DB::connection()->getDatabaseName() !== 'reservation_concurrency_test' || ! str_starts_with(config('database.connections.mysql.unix_socket'), '/tmp/360-mysql-')) {
    exit(2);
}
[$hotel,$token,$payload,$start] = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
config(['apartment_units.property_public_id' => $hotel]);
$request = Request::create('/api/v1/hotels/'.$hotel.'/front-desk/arrivals/'.$payload['booking'], 'POST', $payload + ['submission_id' => (string) Str::uuid()], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json']);
usleep(max(0, (int) (($start - microtime(true)) * 1000000)));
$response = $kernel->handle($request);
echo $response->getStatusCode();
$kernel->terminate($request, $response);
