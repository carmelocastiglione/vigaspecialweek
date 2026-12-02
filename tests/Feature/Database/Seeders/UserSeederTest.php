<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\UserSeeder;

it('creates only the admin user', function () {
    $this->seed([
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
    ]);

    $admin = User::query()->where('email', 'admin@issvigano.org')->firstOrFail();

    expect(User::query()->count())->toBe(1)
        ->and($admin->hasRole('admin'))->toBeTrue();
});
