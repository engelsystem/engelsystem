<?php

declare(strict_types=1);

namespace Database\Factories\Engelsystem\Models;

use Engelsystem\Models\OAuth2AccessToken;
use Engelsystem\Models\OAuth2RefreshToken;
use Illuminate\Database\Eloquent\Factories\Factory;

class OAuth2RefreshTokenFactory extends Factory
{
    /** @var class-string */
    protected $model = OAuth2RefreshToken::class; // phpcs:ignore

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id'              => $this->faker->unique()->sha256(),
            'access_token_id' => OAuth2AccessToken::factory(),
            'revoked'         => false,
            'expires_at'      => $this->faker->dateTimeInInterval('+1 day', '+30 days'),
        ];
    }
}
