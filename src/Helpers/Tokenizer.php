<?php

namespace Laracroft\Helpers;

class Tokenizer
{
    private const string PREFIX = '[APP]';
    private const string VERSION = 'v2:';
    private const int MAC_LENGTH = 32;

    /**
     * @inheritdoc
     */
    private static function resolveSalt() : string
    {
        $salt = config('app.salt');
        if ( empty($salt) ) {
            throw new \Exception('APP SALT is not configured');
        }

        if ( str_starts_with(strtolower((string)$salt), 'base64:') ) {
            $salt = substr((string)$salt, 7);
            $decoded = base64_decode($salt, true);
            if ( $decoded === false || strlen($decoded) !== 32 ) {
                throw new \Exception('APP SALT must decode to a valid 32-byte key');
            }
            return $decoded;
        }

        if ( strlen((string)$salt) !== 32 ) {
            throw new \Exception('APP SALT must be exactly 32 characters long');
        }

        return (string)$salt;
    }

    /**
     * @inheritdoc
     */
    public static function encrypt(string $data, bool $prefix = true, string $cipher = 'aes-256-cbc') : string
    {
        if ( empty($data) ) {
            return '';
        }

        // Check if already encrypted (only when prefix is expected)
        if ( $prefix && self::isEncrypted($data) ) {
            return $data;
        }

        $salt = self::resolveSalt();
        $iv = random_bytes(openssl_cipher_iv_length($cipher));
        $encrypted = openssl_encrypt($data, $cipher, $salt, OPENSSL_RAW_DATA, $iv);

        if ( $encrypted === false ) {
            throw new \Exception('Unable to encrypt data');
        }

        // Encrypt-then-MAC payload; legacy payloads without the version marker remain readable
        $mac = self::mac($cipher, $iv . $encrypted, $salt);
        $result = self::VERSION . base64_encode($iv . $encrypted . $mac);

        return $prefix ? self::PREFIX . $result : $result;
    }

    /**
     * @inheritdoc
     */
    public static function decrypt(string $data, bool $prefix = true, string $cipher = 'aes-256-cbc') : string
    {
        if ( empty($data) ) {
            return '';
        }

        // Check if data is encrypted (only when prefix is expected)
        if ( $prefix && !self::isEncrypted($data) ) {
            return $data;
        }

        $salt = self::resolveSalt();

        if ( $prefix ) {
            $data = substr($data, strlen(self::PREFIX));
        }

        $ivLength = openssl_cipher_iv_length($cipher);

        if ( str_starts_with($data, self::VERSION) ) {
            $decoded = base64_decode(substr($data, strlen(self::VERSION)), true);
            if ( $decoded === false || strlen($decoded) <= $ivLength + self::MAC_LENGTH ) {
                return '';
            }

            $mac = substr($decoded, -self::MAC_LENGTH);
            $payload = substr($decoded, 0, -self::MAC_LENGTH);

            if ( !hash_equals(self::mac($cipher, $payload, $salt), $mac) ) {
                return '';
            }

            $decrypted = openssl_decrypt(substr($payload, $ivLength), $cipher, $salt, OPENSSL_RAW_DATA, substr($payload, 0, $ivLength));

            return $decrypted !== false ? $decrypted : '';
        }

        // Legacy unauthenticated payload
        $decoded = base64_decode($data);
        $iv = substr($decoded, 0, $ivLength);
        $encrypted = substr($decoded, $ivLength);
        $decrypted = openssl_decrypt($encrypted, $cipher, $salt, 0, $iv);

        return $decrypted !== false ? $decrypted : '';
    }

    /**
     * @inheritdoc
     */
    public static function isEncrypted(string $data) : bool
    {
        return str_starts_with($data, self::PREFIX);
    }

    /**
     * @inheritdoc
     */
    private static function mac(string $cipher, string $payload, string $salt) : string
    {
        $key = hash_hmac('sha256', 'laracroft-tokenizer-mac', $salt, true);

        return hash_hmac('sha256', strtolower($cipher) . '|' . $payload, $key, true);
    }
}
