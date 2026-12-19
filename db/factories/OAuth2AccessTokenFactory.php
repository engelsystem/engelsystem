<?php

declare(strict_types=1);

namespace Database\Factories\Engelsystem\Models;

use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OAuth2AccessTokenFactory extends Factory
{
    /** @var class-string */
    protected $model = OAuth2AccessToken::class; // phpcs:ignore

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id'               => $this->faker->unique()->sha256(),
            'oauth2_client_id' => OAuth2Client::factory(),
            'user_id'          => User::factory(),
            'scopes'           => ['profile'],
            'revoked'          => false,
            'expires_at'       => $this->faker->dateTimeInInterval('+10 minutes', '+1 hour'),
        ];
    }
}
