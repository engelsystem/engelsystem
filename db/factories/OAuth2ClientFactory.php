<?php

declare(strict_types=1);

namespace Database\Factories\Engelsystem\Models;

use Engelsystem\Models\OAuth2Client;
use Illuminate\Database\Eloquent\Factories\Factory;

class OAuth2ClientFactory extends Factory
{
    /** @var class-string */
    protected $model = OAuth2Client::class; // phpcs:ignore

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identifier'    => $this->faker->unique()->regexify('[A-Za-z0-9]{40}'),
            'name'          => $this->faker->unique()->company(),
            // Hash of "secret" with a low cost to keep tests fast
            'secret'        => '$2y$04$RqKj4.UwUpDCOWVHrt5YqekxXvkLco535j6cOGStm3f/2.l1keVum',
            'redirect_uris' => [$this->faker->url()],
            'grants'        => ['authorization_code', 'refresh_token'],
            'scopes'        => ['profile', 'email', 'angeltypes', 'groups'],
            'confidential'  => true,
            'active'        => true,
        ];
    }
}
