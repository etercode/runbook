<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts secrets at rest with sodium_secretbox, keyed from APP_SECRET.
 */
class SecretBox
{
    public function __construct(
        #[Autowire('%env(APP_SECRET)%')]
        private readonly string $appSecret,
    ) {
    }

    public function encrypt(?string $plain): ?string
    {
        if (null === $plain) {
            return null;
        }
        $plain = trim($plain);
        if ('' === $plain) {
            return null;
        }

        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plain, $nonce, $this->key());

        return base64_encode($nonce.$cipher);
    }

    public function decrypt(?string $stored): ?string
    {
        if (null === $stored || '' === $stored) {
            return null;
        }

        $raw = base64_decode($stored, true);
        if (false === $raw || \strlen($raw) < \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Stored secret is corrupted.');
        }

        $nonce = substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key());
        if (false === $plain) {
            throw new \RuntimeException('Could not decrypt secret (wrong APP_SECRET?).');
        }

        return $plain;
    }

    private function key(): string
    {
        if ('' === trim($this->appSecret)) {
            throw new \RuntimeException('APP_SECRET is empty; cannot encrypt AI API keys.');
        }

        return hash('sha256', $this->appSecret, true);
    }
}
