<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

class PassportClientSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Ensure that personal access tokens can be issued after a fresh seed.
     */
    public function run(): void
    {
        $hasPersonalAccessClient = Passport::client()->get()->contains(
            fn ($client): bool => in_array('personal_access', (array) $client->grant_types, true),
        );

        if (! $hasPersonalAccessClient) {
            app(ClientRepository::class)->createPersonalAccessGrantClient(
                config('app.name'),
                'users',
            );
        }
    }
}
