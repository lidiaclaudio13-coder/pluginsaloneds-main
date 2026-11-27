<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Notifications;

use CoreBusinessApp\Core\Pwa;
use CoreBusinessApp\Core\Roles;

if (!defined('ABSPATH')) {
    exit;
}

final class WebPushService
{
    private const VAPID_OPTION = 'cba_vapid_keys';

    public static function init(): void
    {
        add_action('cba_booking_created', [self::class, 'onBookingCreated'], 10, 1);
        add_action('cba_booking_status_changed', [self::class, 'onBookingStatusChanged'], 10, 3);
        add_action('cba_booking_updated', [self::class, 'onBookingUpdated'], 10, 2);
    }

    public static function onBookingCreated(array $booking): void
    {
        $code    = (string) ($booking['booking_code'] ?? '');
        $client  = (string) ($booking['client_name'] ?? 'Cliente');
        $service = (string) ($booking['service_name'] ?? 'Trattamento');
        $date    = (string) ($booking['booking_date'] ?? '');
        $time    = (string) ($booking['start_time'] ?? '');

        self::sendToTeam([
            'title' => 'Nuova prenotazione' . ($code !== '' ? " ({$code})" : ''),
            'body'  => "{$client} — {$service} il {$date} alle {$time}",
            'url'   => home_url('/app/home'),
            'tag'   => 'cba-new-booking-' . ($booking['id'] ?? '0'),
        ]);
    }

    public static function onBookingStatusChanged(array $booking, string $oldStatus, string $newStatus): void
    {
        $clientId = (int) ($booking['client_id'] ?? 0);
        if ($clientId <= 0 || $oldStatus === $newStatus) {
            return;
        }

        $service = (string) ($booking['service_name'] ?? 'Trattamento');
        $date    = (string) ($booking['booking_date'] ?? '');
        $time    = (string) ($booking['start_time'] ?? '');

        if ($newStatus === 'confirmed') {
            self::sendToUser($clientId, [
                'title' => 'Appuntamento confermato!',
                'body'  => "{$service} il {$date} alle {$time} è confermato.",
                'url'   => home_url('/app/bookings'),
                'tag'   => 'cba-status-' . ($booking['id'] ?? '0'),
            ]);
        } elseif ($newStatus === 'cancelled') {
            self::sendToUser($clientId, [
                'title' => 'Appuntamento annullato',
                'body'  => "{$service} del {$date} alle {$time} è stato annullato.",
                'url'   => home_url('/app/bookings'),
                'tag'   => 'cba-status-' . ($booking['id'] ?? '0'),
            ]);
        }
    }

    public static function onBookingUpdated(array $booking, array $changes = []): void
    {
        $clientId = (int) ($booking['client_id'] ?? 0);
        if ($clientId <= 0) {
            return;
        }

        $service = (string) ($booking['service_name'] ?? 'Trattamento');
        $date    = (string) ($booking['booking_date'] ?? '');
        $time    = (string) ($booking['start_time'] ?? '');

        self::sendToUser($clientId, [
            'title' => 'Appuntamento aggiornato',
            'body'  => "{$service}: nuovo orario {$date} alle {$time}.",
            'url'   => home_url('/app/bookings'),
            'tag'   => 'cba-updated-' . ($booking['id'] ?? '0'),
        ]);
    }

    /**
     * @return array{public_key: string, public_pem: string, private_pem: string}|null
     */
    public static function getOrCreateVapidKeys(): ?array
    {
        $saved = get_option(self::VAPID_OPTION, null);
        if (is_array($saved) && !empty($saved['public_key']) && !empty($saved['private_pem'])) {
            return $saved;
        }

        if (!function_exists('openssl_pkey_new')) {
            return null;
        }

        $key = openssl_pkey_new([
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if ($key === false) {
            return null;
        }

        $privatePem = '';
        if (!openssl_pkey_export($key, $privatePem)) {
            return null;
        }

        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || empty($details['ec']['x']) || empty($details['ec']['y'])) {
            return null;
        }

        $x          = str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y          = str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $uncompressed = "\x04" . $x . $y;

        $keys = [
            'public_key'  => self::base64UrlEncode($uncompressed),
            'public_pem'  => (string) ($details['key'] ?? ''),
            'private_pem' => $privatePem,
        ];

        update_option(self::VAPID_OPTION, $keys, false);
        return $keys;
    }

    public static function getPublicKey(): string
    {
        $keys = self::getOrCreateVapidKeys();
        return $keys['public_key'] ?? '';
    }

    /**
     * @param array<string, mixed> $subscription
     */
    public static function saveSubscription(int $userId, array $subscription): bool
    {
        $endpoint = esc_url_raw((string) ($subscription['endpoint'] ?? ''));
        $p256dh   = sanitize_text_field((string) ($subscription['keys']['p256dh'] ?? ''));
        $auth     = sanitize_text_field((string) ($subscription['keys']['auth'] ?? ''));

        if ($userId <= 0 || $endpoint === '' || $p256dh === '' || $auth === '') {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cba_push_subscriptions';
        $hash  = hash('sha256', $endpoint);

        $existingId = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE endpoint_hash = %s LIMIT 1", $hash)
        );

        if ($existingId) {
            $res = $wpdb->update(
                $table,
                [
                    'user_id'  => $userId,
                    'endpoint' => $endpoint,
                    'p256dh'   => $p256dh,
                    'auth'     => $auth,
                ],
                ['id' => (int) $existingId],
                ['%d', '%s', '%s', '%s'],
                ['%d']
            );
            return $res !== false;
        }

        $res = $wpdb->insert(
            $table,
            [
                'user_id'       => $userId,
                'endpoint'      => $endpoint,
                'endpoint_hash' => $hash,
                'p256dh'        => $p256dh,
                'auth'          => $auth,
            ],
            ['%d', '%s', '%s', '%s', '%s']
        );

        return $res !== false;
    }

    public static function deleteSubscription(int $userId, string $endpoint): void
    {
        if ($userId <= 0 || $endpoint === '') {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cba_push_subscriptions';
        $wpdb->delete(
            $table,
            ['user_id' => $userId, 'endpoint_hash' => hash('sha256', $endpoint)],
            ['%d', '%s']
        );
    }

    public static function countUserSubscriptions(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cba_push_subscriptions';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $userId)
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function sendToTeam(array $payload): int
    {
        $teamUsers = get_users([
            'role__in' => ['administrator', Roles::ROLE_OWNER, Roles::ROLE_STAFF],
            'fields'   => ['ID'],
        ]);

        $sent = 0;
        foreach ($teamUsers as $u) {
            $sent += self::sendToUser((int) $u->ID, $payload);
        }
        return $sent;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function sendToUser(int $userId, array $payload): int
    {
        if ($userId <= 0) {
            return 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cba_push_subscriptions';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }

        $subs = $wpdb->get_results(
            $wpdb->prepare("SELECT id, endpoint, p256dh, auth FROM {$table} WHERE user_id = %d", $userId),
            ARRAY_A
        ) ?: [];

        if ($subs === []) {
            return 0;
        }

        $keys = self::getOrCreateVapidKeys();
        if ($keys === null) {
            return 0;
        }

        $brand       = Pwa::getBrandConfig();
        $fullPayload = wp_json_encode([
            'title' => (string) ($payload['title'] ?? ($brand['app_name'] ?? 'Notifica')),
            'body'  => (string) ($payload['body'] ?? ''),
            'url'   => (string) ($payload['url'] ?? home_url('/app')),
            'icon'  => (string) ($brand['icon_192_url'] ?? home_url('/pwa-icon-192.png')),
            'tag'   => (string) ($payload['tag'] ?? 'cba-notification'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!is_string($fullPayload)) {
            return 0;
        }

        $sentCount = 0;
        foreach ($subs as $sub) {
            $status = self::dispatchSinglePush($sub, $fullPayload, $keys);
            if ($status >= 200 && $status < 300) {
                $sentCount++;
            } elseif ($status === 404 || $status === 410) {
                $wpdb->delete($table, ['id' => (int) $sub['id']], ['%d']);
            }
        }

        return $sentCount;
    }

    /**
     * @param array<string, mixed> $sub
     * @param array<string, string> $keys
     */
    private static function dispatchSinglePush(array $sub, string $jsonPayload, array $keys): int
    {
        $endpoint = (string) ($sub['endpoint'] ?? '');
        $uaPublic = self::base64UrlDecode((string) ($sub['p256dh'] ?? ''));
        $uaAuth   = self::base64UrlDecode((string) ($sub['auth'] ?? ''));

        if ($endpoint === '' || strlen($uaPublic) !== 65 || strlen($uaAuth) !== 16) {
            return 0;
        }

        $encrypted = self::encryptPayloadAes128Gcm($jsonPayload, $uaPublic, $uaAuth);
        if ($encrypted === null) {
            return 0;
        }

        $parsed = wp_parse_url($endpoint);
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return 0;
        }
        $aud = $parsed['scheme'] . '://' . $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '');

        $jwt = self::createVapidJwt($aud, $keys['private_pem']);
        if ($jwt === null) {
            return 0;
        }

        $response = wp_remote_post($endpoint, [
            'method'      => 'POST',
            'timeout'     => 10,
            'redirection' => 2,
            'blocking'    => true,
            'headers'     => [
                'Content-Type'     => 'application/octet-stream',
                'Content-Encoding' => 'aes128gcm',
                'TTL'              => '86400',
                'Urgency'          => 'high',
                'Authorization'    => 'vapid t=' . $jwt . ', k=' . $keys['public_key'],
            ],
            'body'        => $encrypted,
        ]);

        if (is_wp_error($response)) {
            error_log('[CBA WebPush] Errore invio: ' . $response->get_error_message());
            return 0;
        }

        return (int) wp_remote_retrieve_response_code($response);
    }

    private static function encryptPayloadAes128Gcm(string $plaintext, string $uaPublic, string $uaAuth): ?string
    {
        $asKey = openssl_pkey_new([
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if ($asKey === false) {
            return null;
        }

        $asDetails = openssl_pkey_get_details($asKey);
        if (!is_array($asDetails) || empty($asDetails['ec']['x']) || empty($asDetails['ec']['y'])) {
            return null;
        }

        $asX      = str_pad((string) $asDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $asY      = str_pad((string) $asDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $asPublic = "\x04" . $asX . $asY;

        $spkiHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $uaPem      = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($spkiHeader . $uaPublic), 64, "\n")
            . "-----END PUBLIC KEY-----\n";

        $sharedSecret = openssl_pkey_derive($uaPem, $asKey, 32);
        if (!is_string($sharedSecret) || strlen($sharedSecret) !== 32) {
            return null;
        }

        $ikm   = hash_hkdf('sha256', $sharedSecret, 32, "WebPush: info\x00" . $uaPublic . $asPublic, $uaAuth);
        $salt  = random_bytes(16);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $tag        = '';
        $ciphertext = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (!is_string($ciphertext)) {
            return null;
        }

        return $salt . pack('N', 4096) . chr(strlen($asPublic)) . $asPublic . $ciphertext . $tag;
    }

    private static function createVapidJwt(string $audience, string $privatePem): ?string
    {
        $host   = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: 'localhost');
        $header = self::base64UrlEncode((string) wp_json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64UrlEncode((string) wp_json_encode([
            'aud' => $audience,
            'exp' => time() + 43200,
            'sub' => 'mailto:noreply@' . $host,
        ], JSON_UNESCAPED_SLASHES));

        $signingInput = $header . '.' . $claims;
        $derSig       = '';
        if (!openssl_sign($signingInput, $derSig, $privatePem, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $rawSig = self::derToRawSignature($derSig);
        if ($rawSig === null) {
            return null;
        }

        return $signingInput . '.' . self::base64UrlEncode($rawSig);
    }

    private static function derToRawSignature(string $der): ?string
    {
        $offset = 0;
        if (strlen($der) < 8 || ord($der[$offset++]) !== 0x30) {
            return null;
        }
        $seqLen = ord($der[$offset++]);
        if ($seqLen & 0x80) {
            $offset += ($seqLen & 0x7F);
        }
        if (ord($der[$offset++]) !== 0x02) {
            return null;
        }
        $rLen = ord($der[$offset++]);
        $r    = substr($der, $offset, $rLen);
        $offset += $rLen;

        if (ord($der[$offset++]) !== 0x02) {
            return null;
        }
        $sLen = ord($der[$offset++]);
        $s    = substr($der, $offset, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return substr($r, -32) . substr($s, -32);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : '';
    }
}
