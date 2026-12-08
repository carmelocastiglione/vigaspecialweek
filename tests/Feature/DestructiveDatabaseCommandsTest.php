<?php

use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('prohibits destructive commands only in production', function (string $environment, bool $isProhibited) {
    config(['database.connections.guard_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]]);
    $schema = Schema::connection('guard_test');
    $schema->create('migrations', function (Blueprint $table) {
        $table->id();
        $table->string('migration');
        $table->integer('batch');
    });
    $schema->create('guard_test_record', fn (Blueprint $table) => $table->id());
    $originalEnvironment = $this->app['env'];
    $this->app['env'] = $environment;
    (new AppServiceProvider($this->app))->boot();

    try {
        $command = $this->artisan('migrate:fresh', ['--database' => 'guard_test', '--force' => true]);
        if ($isProhibited) {
            $command->assertFailed()->run();
        } else {
            $command->assertSuccessful()->run();
        }

        expect($schema->hasTable('guard_test_record'))->toBe($isProhibited);
    } finally {
        $this->app['env'] = $originalEnvironment;
        DB::prohibitDestructiveCommands(false);
        DB::purge('guard_test');
    }
})->with([
    'production' => ['production', true],
    'staging' => ['staging', false],
]);
