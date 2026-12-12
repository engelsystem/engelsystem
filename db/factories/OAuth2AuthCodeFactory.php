<?php

declare(strict_types=1);

namespace Database\Factories\Engelsystem\Models;

use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\Models\User\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OAuth2AuthCodeFactory extends Factory
{
    /** @var class-string */
    protected $model = OAuth2AuthCode::class; // phpcs:ignore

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
            'expires_at'       => $this->faker->dateTimeInInterval('+1 minute', '+10 minutes'),
            'redirect_uri'     => $this->faker->url(),
        ];
    }
}
