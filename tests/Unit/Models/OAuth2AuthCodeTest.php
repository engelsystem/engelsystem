<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Models;

use Engelsystem\Models\OAuth2AuthCode;
use Engelsystem\Models\OAuth2Client;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(OAuth2AuthCode::class, 'client')]
class OAuth2AuthCodeTest extends ModelTestCase
{
    public function testClient(): void
    {
        /** @var OAuth2Client $client */
        $client = OAuth2Client::factory()->create();
        /** @var OAuth2AuthCode $code */
        $code = OAuth2AuthCode::factory()->create(['oauth2_client_id' => $client->id]);

        $this->assertEquals($client->id, $code->client->id);
    }
}
