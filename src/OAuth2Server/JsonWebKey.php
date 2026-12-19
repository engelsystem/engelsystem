<?php

declare(strict_types=1);

namespace Engelsystem\OAuth2Server;

use Lcobucci\JWT\Encoding\JoseEncoder;
use League\OAuth2\Server\CryptKey;

/**
 * Public RSA key as JSON Web Key (RFC 7517)
 */
class JsonWebKey
{
    public function __construct(protected CryptKey $publicKey)
    {
    }

    /**
     * Thumbprint of the key (RFC 7638)
     */
    public function getKeyId(): string
    {
        return $this->encode(hash('sha256', json_encode($this->requiredMembers()), true));
    }

    public function toArray(): array
    {
        return $this->requiredMembers() + [
            'kid' => $this->getKeyId(),
            'use' => 'sig',
            'alg' => 'RS256',
        ];
    }

    /**
     * Sorted lexicographically as required for the thumbprint
     */
    protected function requiredMembers(): array
    {
        $rsa = openssl_pkey_get_details(openssl_pkey_get_public($this->publicKey->getKeyContents()))['rsa'];

        return [
            'e'   => $this->encode($rsa['e']),
            'kty' => 'RSA',
            'n'   => $this->encode($rsa['n']),
        ];
    }

    protected function encode(string $data): string
    {
        return (new JoseEncoder())->base64UrlEncode($data);
    }
}
