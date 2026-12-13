<?php

namespace App\Services;

class IdHasher
{
    private const MAGIC_1 = 0x56494F4C; // 'VIOL'
    private const MAGIC_2 = 0x415F4944; // 'A_ID'

    /**
     * Get 16-byte cryptographic key derived from APP_KEY.
     */
    private static function getKey(): string
    {
        $appKey = (string) config('app.key', 'base64:VIOLA_DEFAULT_DEV_KEY_64BYTES_STATIC');
        return substr(hash('sha256', $appKey, true), 0, 16);
    }

    /**
     * Encodes an integer ID into a tamper-proof URL-safe obfuscated string.
     */
    public static function encode(?int $id): ?string
    {
        if ($id === null || $id < 0) {
            return null;
        }

        $key = self::getKey();
        $crc = (int) (crc32('viola_' . $id) & 0xFFFFFFFF);

        // 16-byte fixed block: [id (4 bytes), crc (4 bytes), magic1 (4 bytes), magic2 (4 bytes)]
        $block = pack('NNNN', (int) $id, $crc, self::MAGIC_1, self::MAGIC_2);

        $encrypted = openssl_encrypt(
            $block,
            'AES-128-ECB',
            $key,
            OPENSSL_RAW_DATA | OPENSSL_NO_PADDING
        );

        if (! $encrypted || strlen($encrypted) !== 16) {
            return null;
        }

        return rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
    }

    /**
     * Decodes an obfuscated URL string back into the original integer ID.
     * Returns null if the hash is invalid, tampered with, or does not match the secret key.
     */
    public static function decode(?string $hash): ?int
    {
        if ($hash === null || $hash === '') {
            return null;
        }

        // Restore base64 padding
        $remainder = strlen($hash) % 4;
        if ($remainder) {
            $hash .= str_repeat('=', 4 - $remainder);
        }

        $binary = base64_decode(strtr($hash, '-_', '+/'), true);
        if ($binary === false || strlen($binary) !== 16) {
            return null;
        }

        $key = self::getKey();
        $decrypted = openssl_decrypt(
            $binary,
            'AES-128-ECB',
            $key,
            OPENSSL_RAW_DATA | OPENSSL_NO_PADDING
        );

        if (! $decrypted || strlen($decrypted) !== 16) {
            return null;
        }

        $unpacked = unpack('Nid/Ncrc/Nmagic1/Nmagic2', $decrypted);
        if (! $unpacked) {
            return null;
        }

        if ($unpacked['magic1'] !== self::MAGIC_1 || $unpacked['magic2'] !== self::MAGIC_2) {
            return null;
        }

        $expectedCrc = (int) (crc32('viola_' . $unpacked['id']) & 0xFFFFFFFF);
        if ($unpacked['crc'] !== $expectedCrc) {
            return null;
        }

        return (int) $unpacked['id'];
    }
}
