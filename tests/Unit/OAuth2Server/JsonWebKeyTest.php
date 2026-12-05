<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\OAuth2Server;

use Engelsystem\OAuth2Server\JsonWebKey;
use Engelsystem\Test\Unit\TestCase;
use Lcobucci\JWT\Encoding\JoseEncoder;
use League\OAuth2\Server\CryptKey;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(JsonWebKey::class, '__construct')]
#[CoversMethod(JsonWebKey::class, 'getKeyId')]
#[CoversMethod(JsonWebKey::class, 'toArray')]
#[CoversMethod(JsonWebKey::class, 'requiredMembers')]
#[CoversMethod(JsonWebKey::class, 'encode')]
class JsonWebKeyTest extends TestCase
{
    use UsesOAuth2Server;

    public function testToArray(): void
    {
        $publicKey = new CryptKey($this->oauth2KeyPath('public.key'));
        $rsa = openssl_pkey_get_details(openssl_pkey_get_public($publicKey->getKeyContents()))['rsa'];
        $jsonWebKey = new JsonWebKey($publicKey);
        $encoder = new JoseEncoder();

        $data = $jsonWebKey->toArray();

        $this->assertEquals(['e', 'kty', 'n', 'kid', 'use', 'alg'], array_keys($data));
        $this->assertEquals('RSA', $data['kty']);
        $this->assertEquals($rsa['n'], $encoder->base64UrlDecode($data['n']));
        $this->assertEquals($rsa['e'], $encoder->base64UrlDecode($data['e']));
        $this->assertEquals($jsonWebKey->getKeyId(), $data['kid']);
        $this->assertEquals('sig', $data['use']);
        $this->assertEquals('RS256', $data['alg']);
    }

    public function testGetKeyId(): void
    {
        // Example key of RFC 7638 section 3.1
        $jsonWebKey = new JsonWebKey(new CryptKey(
            "-----BEGIN PUBLIC KEY-----\n"
            . "MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA0vx7agoebGcQSuuPiLJX\n"
            . "ZptN9nndrQmbXEps2aiAFbWhM78LhWx4cbbfAAtVT86zwu1RK7aPFFxuhDR1L6tS\n"
            . "oc/BJECPebWKRXjBZCiFV4n3oknjhMstn64tZ/2W+5JsGY4Hc5n9yBXArwl93lqt\n"
            . "7/RN5w6Cf0h4QyQ5v+65YGjQR0/FDW2QvzqY368QQMicAtaSqzs8KJZgnYb9c7d0\n"
            . "zgdAZHzu6qMQvRL5hajrn1n91CbOpbISD08qNLyrdkt+bFTWhAI4vMQFh6WeZu0f\n"
            . "M4lFd2NcRwr3XPksINHaQ+G/xBniIqbw0Ls1jF44+csFCur+kEgU8awapJzKnqDK\n"
            . "gwIDAQAB\n"
            . "-----END PUBLIC KEY-----\n"
        ));

        $this->assertEquals('NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs', $jsonWebKey->getKeyId());
    }
}
