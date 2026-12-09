<?php

declare(strict_types=1);

/*
 *
 * This file is part of the "ai_suite" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 *
 */

namespace AutoDudes\AiSuite\Service;

class ByomKeyCipher
{
    private const PREFIX = 'aisuite:v1:';
    private const SODIUM = 's';
    private const OPENSSL = 'o';
    private const OPENSSL_METHOD = 'aes-256-gcm';
    private const OPENSSL_IV_BYTES = 12;
    private const OPENSSL_TAG_BYTES = 16;
    private const SODIUM_NONCE_BYTES = 24;
    private const SODIUM_MAC_BYTES = 16;
    private const KEY_CONTEXT = 'ai_suite own model api key';

    private readonly bool $sodium;

    public function __construct(?bool $sodium = null)
    {
        $this->sodium = $sodium ?? \function_exists('sodium_crypto_secretbox');
    }

    public static function isEncrypted(string $value): bool
    {
        $raw = self::payload($value, $method);

        return match ($method) {
            self::SODIUM => \strlen($raw) > self::SODIUM_NONCE_BYTES + self::SODIUM_MAC_BYTES,
            self::OPENSSL => \strlen($raw) > self::OPENSSL_IV_BYTES + self::OPENSSL_TAG_BYTES,
            default => false,
        };
    }

    /**
     * @throws \RuntimeException
     */
    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $key = $this->key();
        if ($this->sodium) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

            return self::PREFIX.self::SODIUM.':'.base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $key));
        }
        if (!\function_exists('openssl_encrypt') || !\in_array(self::OPENSSL_METHOD, openssl_get_cipher_methods(), true)) {
            throw new \RuntimeException('Neither sodium nor OpenSSL with AES-256-GCM is available to encrypt the key of an own model', 1796124601);
        }
        $iv = random_bytes(self::OPENSSL_IV_BYTES);
        $tag = '';
        $cipherText = openssl_encrypt($plain, self::OPENSSL_METHOD, $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::OPENSSL_TAG_BYTES);
        if (false === $cipherText) {
            throw new \RuntimeException('OpenSSL could not encrypt the key of an own model', 1796124602);
        }

        return self::PREFIX.self::OPENSSL.':'.base64_encode($iv.$tag.$cipherText);
    }

    public function decrypt(string $stored): ?string
    {
        if (!self::isEncrypted($stored)) {
            return null;
        }
        $raw = self::payload($stored, $method);

        try {
            $key = $this->key();
        } catch (\RuntimeException) {
            return null;
        }

        $plain = match ($method) {
            self::SODIUM => $this->openWithSodium($raw, $key),
            self::OPENSSL => $this->openWithOpenSsl($raw, $key),
            default => null,
        };

        return null === $plain || '' === $plain ? null : $plain;
    }

    private static function payload(string $value, ?string &$method): string
    {
        $method = null;
        if (!str_starts_with($value, self::PREFIX)) {
            return '';
        }
        [$candidate, $payload] = explode(':', substr($value, \strlen(self::PREFIX)), 2) + ['', ''];
        $raw = base64_decode($payload, true);
        if (false === $raw) {
            return '';
        }
        $method = $candidate;

        return $raw;
    }

    private function openWithSodium(string $raw, #[\SensitiveParameter] string $key): ?string
    {
        if (!\function_exists('sodium_crypto_secretbox_open') || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);

        return false === $plain ? null : $plain;
    }

    private function openWithOpenSsl(string $raw, #[\SensitiveParameter] string $key): ?string
    {
        if (!\function_exists('openssl_decrypt') || \strlen($raw) <= self::OPENSSL_IV_BYTES + self::OPENSSL_TAG_BYTES) {
            return null;
        }
        $plain = openssl_decrypt(
            substr($raw, self::OPENSSL_IV_BYTES + self::OPENSSL_TAG_BYTES),
            self::OPENSSL_METHOD,
            $key,
            OPENSSL_RAW_DATA,
            substr($raw, 0, self::OPENSSL_IV_BYTES),
            substr($raw, self::OPENSSL_IV_BYTES, self::OPENSSL_TAG_BYTES),
        );

        return false === $plain ? null : $plain;
    }

    /**
     * @throws \RuntimeException
     */
    private function key(): string
    {
        $encryptionKey = (string) ($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '');
        if ('' === $encryptionKey) {
            throw new \RuntimeException('The key of an own model cannot be encrypted without the TYPO3 encryptionKey', 1796124603);
        }

        return hash_hkdf('sha256', $encryptionKey, 32, self::KEY_CONTEXT);
    }
}
