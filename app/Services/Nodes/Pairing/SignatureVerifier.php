<?php

namespace Pterodactyl\Services\Nodes\Pairing;

use Carbon\CarbonImmutable;

/**
 * Checks Ed25519 signatures made by a node's identity key. The node signs
 * "vamanager2-<kind>-v1\n<subject>\n<unix timestamp>".
 */
class SignatureVerifier
{
    public static function message(string $kind, string $subject, int $timestamp): string
    {
        return "vamanager2-{$kind}-v1\n{$subject}\n{$timestamp}";
    }

    /**
     * Decode a base64 Ed25519 public key; null if it is not one.
     */
    public static function decodeKey(string $publicKey): ?string
    {
        $raw = base64_decode($publicKey, true);

        return ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) ? $raw : null;
    }

    public function verify(string $publicKey, string $kind, string $subject, int $timestamp, string $signature): bool
    {
        $window = (int) config('vamanager.pairing.signature_window', 300);
        if (abs(CarbonImmutable::now()->getTimestamp() - $timestamp) > $window) {
            return false;
        }

        $key = self::decodeKey($publicKey);
        $sig = base64_decode($signature, true);
        if (is_null($key) || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($sig, self::message($kind, $subject, $timestamp), $key);
        } catch (\SodiumException) {
            return false;
        }
    }
}
