<?php

namespace Datalogix\GuardianPasskeys\Tests\Fixtures;

use CBOR\ByteStringObject;
use CBOR\MapItem;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use OpenSSLAsymmetricKey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use RuntimeException;

/**
 * A device with one passkey, answering as the browser does: real keys and signatures, so what the tests pass through
 * is the real check.
 */
class VirtualAuthenticator
{
    protected const USER_PRESENT = 0x01;

    protected const USER_VERIFIED = 0x04;

    protected const CREDENTIAL_INCLUDED = 0x40;

    protected readonly OpenSSLAsymmetricKey $key;

    protected readonly string $credentialId;

    protected string $userHandle = '';

    public function __construct(
        public string $origin = 'http://localhost',
        public int $counter = 1,
        public bool $verifiesUser = true,
        public string $aaguid = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0",
    ) {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            ?: throw new RuntimeException('The key could not be made.');
        $this->credentialId = random_bytes(32);
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    public function create(array $options): string
    {
        $this->userHandle = Base64UrlSafe::decodeNoPadding($options['user']['id']);

        $authData = $this->authData($options['rp']['id'], self::CREDENTIAL_INCLUDED)
            .$this->aaguid
            .pack('n', strlen($this->credentialId))
            .$this->credentialId
            .$this->publicKey();

        $attestation = MapObject::create([
            MapItem::create(TextStringObject::create('fmt'), TextStringObject::create('none')),
            MapItem::create(TextStringObject::create('attStmt'), MapObject::create()),
            MapItem::create(TextStringObject::create('authData'), ByteStringObject::create($authData)),
        ]);

        return $this->answer([
            'clientDataJSON' => $this->encode($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => $this->encode((string) $attestation),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    public function get(array $options): string
    {
        $authData = $this->authData($options['rpId']);
        $clientData = $this->clientData('webauthn.get', $options['challenge']);

        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->answer([
            'clientDataJSON' => $this->encode($clientData),
            'authenticatorData' => $this->encode($authData),
            'signature' => $this->encode($signature),
            'userHandle' => $this->encode($this->userHandle),
        ]);
    }

    public function encodedId(): string
    {
        return $this->encode($this->credentialId);
    }

    protected function authData(string $relyingPartyId, int $flags = 0): string
    {
        return hash('sha256', $relyingPartyId, true)
            .chr($flags | self::USER_PRESENT | ($this->verifiesUser ? self::USER_VERIFIED : 0))
            .pack('N', $this->counter++);
    }

    protected function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    protected function publicKey(): string
    {
        $details = openssl_pkey_get_details($this->key) ?: throw new RuntimeException('The key could not be read.');

        // A COSE key: EC2 (1: 2), ES256 (3: -7), on P-256 (-1: 1), with its x (-2) and y (-3).
        return (string) MapObject::create([
            MapItem::create(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2)),
            MapItem::create(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7)),
            MapItem::create(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1)),
            MapItem::create(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT))),
            MapItem::create(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT))),
        ]);
    }

    /**
     * @param  array<string, string>  $response
     */
    protected function answer(array $response): string
    {
        return json_encode([
            'id' => $this->encodedId(),
            'rawId' => $this->encodedId(),
            'type' => 'public-key',
            'response' => $response,
        ], JSON_THROW_ON_ERROR);
    }

    protected function encode(string $bytes): string
    {
        return Base64UrlSafe::encodeUnpadded($bytes);
    }
}
