<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

abstract class RestController
{
    protected const REST_NAMESPACE = 'core-app/v1';

    protected function verifyNonce(\WP_REST_Request $request): bool|\WP_Error
    {
        $nonce = $request->get_header('X-WP-Nonce');
        if (!is_string($nonce) || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new \WP_Error(
                'cba_invalid_nonce',
                'Sessione scaduta o token di sicurezza non valido. Ricarica l\'app.',
                ['status' => 403]
            );
        }
        return true;
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    protected function parseNonceAndParams(\WP_REST_Request $request): array|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }
        $params = $request->get_json_params() ?: $request->get_params();
        return is_array($params) ? $params : [];
    }

    protected function success(mixed $data, int $status = 200): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'ok'   => true,
            'data' => $data,
        ], $status);
    }

    protected function error(string $code, string $message, int $status = 400, array $data = []): \WP_Error
    {
        return new \WP_Error($code, $message, array_merge($data, ['status' => $status]));
    }

    protected function normalizePhone(string $raw, bool $stripItalianPrefix = true): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $raw) ?? '';
        if (str_starts_with($cleaned, '00')) {
            $cleaned = '+' . substr($cleaned, 2);
        }
        if ($stripItalianPrefix) {
            if (str_starts_with($cleaned, '+39')) {
                $cleaned = substr($cleaned, 3);
            } elseif (str_starts_with($cleaned, '39') && strlen($cleaned) >= 12) {
                $cleaned = substr($cleaned, 2);
            }
        }
        return $cleaned;
    }

    public static function toWhatsAppDigits(string $raw): string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0039')) {
            return substr($digits, 2);
        }
        if (strlen($digits) >= 9 && strlen($digits) <= 10 && str_starts_with($digits, '3')) {
            return '39' . $digits;
        }
        return $digits;
    }

    protected function formatForWhatsApp(string $normalizedPhone): string
    {
        if (str_starts_with($normalizedPhone, '+')) {
            return (string) preg_replace('/\D+/', '', $normalizedPhone);
        }
        return self::toWhatsAppDigits($normalizedPhone);
    }

    protected function findUserByPhone(string $normalizedPhone): ?\WP_User
    {
        $candidates = [$normalizedPhone];
        if (str_starts_with($normalizedPhone, '+39')) {
            $candidates[] = substr($normalizedPhone, 3);
        } elseif (str_starts_with($normalizedPhone, '39') && strlen($normalizedPhone) >= 11) {
            $candidates[] = substr($normalizedPhone, 2);
        } elseif (strlen($normalizedPhone) === 10 && str_starts_with($normalizedPhone, '3')) {
            $candidates[] = '39' . $normalizedPhone;
            $candidates[] = '+39' . $normalizedPhone;
        }

        $users = get_users([
            'meta_query' => [[
                'key'     => 'cba_phone',
                'value'   => array_values(array_unique($candidates)),
                'compare' => 'IN',
            ]],
            'number' => 1,
        ]);

        return (!empty($users) && $users[0] instanceof \WP_User) ? $users[0] : null;
    }

    protected function generateUniqueUsername(string $base): string
    {
        $clean = sanitize_user(strtolower($base), true);
        if ($clean === '') {
            $clean = 'utente_' . wp_rand(1000, 9999);
        }
        $candidate = $clean;
        $counter   = 1;
        while (username_exists($candidate)) {
            $candidate = $clean . $counter;
            $counter++;
        }
        return $candidate;
    }

    protected function handleImageUpload(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $files = $request->get_file_params();
        if (empty($files['file']) || !is_array($files['file']) || (int) ($files['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->error('cba_missing_file', 'Seleziona un\'immagine valida da allegare.', 400);
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $attachmentId = media_handle_upload('file', 0);
        if (is_wp_error($attachmentId)) {
            return $this->error('cba_upload_failed', $attachmentId->get_error_message(), 400);
        }

        if (!wp_attachment_is_image($attachmentId)) {
            wp_delete_attachment($attachmentId, true);
            return $this->error('cba_invalid_image', 'Il file caricato non è un\'immagine valida.', 400);
        }

        $url = wp_get_attachment_url($attachmentId);
        if (!is_string($url) || $url === '') {
            return $this->error('cba_image_url_missing', 'Impossibile recuperare l\'URL dell\'immagine caricata.', 500);
        }

        return $this->success([
            'attachment_id' => (int) $attachmentId,
            'image_url'     => esc_url_raw($url),
        ], 201);
    }

    protected function tableExists(string $table): bool
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    protected static function formatBookingCode(mixed $code, int $id): string
    {
        $c = is_string($code) ? trim($code) : '';
        return $c !== '' ? $c : sprintf('APP-%04d', $id);
    }

    protected static function formatClientCode(mixed $code, int $userId): string
    {
        $c = is_string($code) ? trim($code) : '';
        if ($c !== '') {
            return $c;
        }
        $generated = sprintf('CLI-%04d', $userId);
        update_user_meta($userId, 'cba_client_code', $generated);
        return $generated;
    }

    public static function hasRealEmail(\WP_User $user): bool
    {
        $email = (string) $user->user_email;
        return get_user_meta($user->ID, 'cba_has_real_email', true) !== '0'
            && is_email($email)
            && !str_ends_with($email, '@local.invalid')
            && !str_ends_with($email, '@whatsapp.local');
    }
}
