<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Catalog;

use CoreBusinessApp\Core\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class CatalogController extends RestController
{
    private const SETTINGS_OPTION = 'cba_shop_settings';

    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $canServices = static fn(): bool => current_user_can('cba_manage_services');
        $canBusiness = static fn(): bool => current_user_can('cba_manage_business');

        register_rest_route(self::REST_NAMESPACE, '/services', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listServices'],
                'permission_callback' => static fn(): bool => is_user_logged_in(),
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createService'],
                'permission_callback' => $canServices,
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/services/(?P<id>\d+)', [
            [
                'methods'             => 'PUT,PATCH,POST',
                'callback'            => [$this, 'updateService'],
                'permission_callback' => $canServices,
            ],
            [
                'methods'             => \WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'deleteService'],
                'permission_callback' => $canServices,
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/services/upload-image', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'uploadServiceImage'],
            'permission_callback' => $canServices,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/closures', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listClosures'],
                'permission_callback' => $canBusiness,
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createClosure'],
                'permission_callback' => $canBusiness,
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/closures/(?P<id>\d+)', [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'deleteClosure'],
            'permission_callback' => $canBusiness,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/settings', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'getShopSettings'],
                'permission_callback' => $canBusiness,
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'saveShopSettings'],
                'permission_callback' => $canBusiness,
            ],
        ]);
    }

    public function uploadServiceImage(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->handleImageUpload($request);
    }

    public function listServices(\WP_REST_Request $request): \WP_REST_Response
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cba_services';

        $onlyActive = !current_user_can('cba_manage_services') || $request->get_param('active') === '1';
        $where      = $onlyActive ? 'WHERE is_active = 1' : '';

        $rows = $wpdb->get_results(
            "SELECT id, category, tier, name, description, image_url, duration_min, buffer_min, price, price_max, price_per_gram, is_featured, is_active, sort_order
             FROM {$table} {$where} ORDER BY sort_order ASC, id ASC",
            ARRAY_A
        ) ?: [];

        $items = array_map(static function (array $row): array {
            $price        = (float) $row['price'];
            $priceMax     = isset($row['price_max']) && $row['price_max'] !== null ? (float) $row['price_max'] : null;
            $pricePerGram = isset($row['price_per_gram']) && $row['price_per_gram'] !== null ? (float) $row['price_per_gram'] : null;

            return [
                'id'             => (int) $row['id'],
                'category'       => (string) $row['category'],
                'tier'           => (string) $row['tier'],
                'name'           => (string) $row['name'],
                'description'    => (string) ($row['description'] ?? ''),
                'image_url'      => esc_url_raw((string) ($row['image_url'] ?? '')),
                'duration_min'   => (int) $row['duration_min'],
                'buffer_min'     => (int) $row['buffer_min'],
                'price'          => $price,
                'price_max'      => ($priceMax !== null && $priceMax > $price) ? $priceMax : null,
                'price_per_gram' => $pricePerGram,
                'is_featured'    => (int) ($row['is_featured'] ?? 0) === 1,
                'is_active'      => (int) $row['is_active'] === 1,
                'sort_order'     => (int) $row['sort_order'],
            ];
        }, $rows);

        return $this->success($items);
    }

    public function createService(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $name = sanitize_text_field((string) ($params['name'] ?? ''));
        if ($name === '') {
            return $this->error('cba_missing_service_name', 'Inserisci il nome del servizio.', 400);
        }

        global $wpdb;
        $table      = $wpdb->prefix . 'cba_services';
        $isFeatured = !empty($params['is_featured']) ? 1 : 0;

        if ($isFeatured === 1 && $this->checkFeaturedLimit($table) !== null) {
            return $this->checkFeaturedLimit($table);
        }

        $price        = max(0.0, (float) ($params['price'] ?? 0));
        $priceMax     = $this->parseOptionalPrice($params['price_max'] ?? null, $price);
        $pricePerGram = $this->parseOptionalPrice($params['price_per_gram'] ?? null, 0.0);
        $imageUrl     = mb_substr(esc_url_raw((string) ($params['image_url'] ?? '')), 0, 500);

        $inserted = $wpdb->insert(
            $table,
            [
                'category'       => sanitize_text_field((string) ($params['category'] ?? '')) ?: 'Generale',
                'tier'           => sanitize_text_field((string) ($params['tier'] ?? '')),
                'name'           => $name,
                'description'    => sanitize_textarea_field((string) ($params['description'] ?? '')),
                'image_url'      => $imageUrl !== '' ? $imageUrl : null,
                'duration_min'   => max(5, absint($params['duration_min'] ?? 30)),
                'buffer_min'     => max(0, absint($params['buffer_min'] ?? 0)),
                'price'          => number_format($price, 2, '.', ''),
                'price_max'      => $priceMax,
                'price_per_gram' => $pricePerGram,
                'is_featured'    => $isFeatured,
                'is_active'      => isset($params['is_active']) ? ((bool) $params['is_active'] ? 1 : 0) : 1,
                'sort_order'     => 0,
            ],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d']
        );

        if ($inserted === false) {
            return $this->error('cba_service_create_failed', 'Errore nel salvataggio del servizio.', 500);
        }

        return $this->success([
            'id'          => (int) $wpdb->insert_id,
            'image_url'   => $imageUrl,
            'is_featured' => $isFeatured === 1,
        ], 201);
    }

    public function updateService(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_service_id', 'ID servizio non valido.', 400);
        }

        global $wpdb;
        $table    = $wpdb->prefix . 'cba_services';
        $existing = $wpdb->get_row($wpdb->prepare("SELECT id, price FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!is_array($existing)) {
            return $this->error('cba_service_not_found', 'Servizio non trovato.', 404);
        }

        $fields  = [];
        $formats = [];

        if (array_key_exists('name', $params)) {
            $name = sanitize_text_field((string) $params['name']);
            if ($name === '') {
                return $this->error('cba_missing_service_name', 'Il nome del servizio è obbligatorio.', 400);
            }
            $fields['name'] = $name;
            $formats[]      = '%s';
        }
        if (array_key_exists('category', $params)) {
            $fields['category'] = sanitize_text_field((string) $params['category']) ?: 'Generale';
            $formats[]          = '%s';
        }
        if (array_key_exists('tier', $params)) {
            $fields['tier'] = sanitize_text_field((string) $params['tier']);
            $formats[]      = '%s';
        }
        if (array_key_exists('description', $params)) {
            $fields['description'] = sanitize_textarea_field((string) $params['description']);
            $formats[]             = '%s';
        }
        if (array_key_exists('image_url', $params)) {
            $cleanUrl            = mb_substr(esc_url_raw((string) $params['image_url']), 0, 500);
            $fields['image_url'] = $cleanUrl !== '' ? $cleanUrl : null;
            $formats[]           = '%s';
        }
        if (array_key_exists('duration_min', $params)) {
            $fields['duration_min'] = max(5, absint($params['duration_min']));
            $formats[]              = '%d';
        }
        if (array_key_exists('buffer_min', $params)) {
            $fields['buffer_min'] = max(0, absint($params['buffer_min']));
            $formats[]            = '%d';
        }
        if (array_key_exists('price', $params)) {
            $fields['price'] = number_format(max(0.0, (float) $params['price']), 2, '.', '');
            $formats[]       = '%s';
        }
        if (array_key_exists('price_max', $params)) {
            $basePrice           = array_key_exists('price', $fields) ? (float) $fields['price'] : (float) ($existing['price'] ?? 0);
            $fields['price_max'] = $this->parseOptionalPrice($params['price_max'], $basePrice);
            $formats[]           = '%s';
        }
        if (array_key_exists('price_per_gram', $params)) {
            $fields['price_per_gram'] = $this->parseOptionalPrice($params['price_per_gram'], 0.0);
            $formats[]                = '%s';
        }
        if (array_key_exists('is_featured', $params)) {
            $nextFeatured = (bool) $params['is_featured'] ? 1 : 0;
            if ($nextFeatured === 1 && ($err = $this->checkFeaturedLimit($table, $id)) !== null) {
                return $err;
            }
            $fields['is_featured'] = $nextFeatured;
            $formats[]             = '%d';
        }
        if (array_key_exists('is_active', $params)) {
            $fields['is_active'] = (bool) $params['is_active'] ? 1 : 0;
            $formats[]           = '%d';
        }

        if ($fields !== []) {
            $wpdb->update($table, $fields, ['id' => $id], $formats, ['%d']);
        }

        return $this->success(['id' => $id]);
    }

    public function deleteService(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_service_id', 'ID non valido.', 400);
        }

        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'cba_services', ['id' => $id], ['%d']);

        return $this->success(['deleted' => $id]);
    }

    public function listClosures(): \WP_REST_Response
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT id, date_from, date_to, type, note
             FROM {$wpdb->prefix}cba_staff_exceptions
             WHERE staff_user_id = 0
             ORDER BY date_from ASC",
            ARRAY_A
        ) ?: [];

        $items = array_map(static fn(array $row): array => [
            'id'        => (int) $row['id'],
            'date_from' => substr((string) $row['date_from'], 0, 10),
            'date_to'   => substr((string) $row['date_to'], 0, 10),
            'type'      => (string) $row['type'],
            'note'      => (string) ($row['note'] ?? ''),
        ], $rows);

        return $this->success($items);
    }

    public function createClosure(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $dateFrom = sanitize_text_field((string) ($params['date_from'] ?? ''));
        $dateTo   = sanitize_text_field((string) ($params['date_to'] ?? $dateFrom));
        $note     = sanitize_text_field((string) ($params['note'] ?? 'Chiusura salone'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            return $this->error('cba_invalid_closure_date', 'Seleziona una data di inizio valida.', 400);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) || $dateTo < $dateFrom) {
            $dateTo = $dateFrom;
        }

        global $wpdb;
        $inserted = $wpdb->insert(
            $wpdb->prefix . 'cba_staff_exceptions',
            [
                'staff_user_id' => 0,
                'date_from'     => $dateFrom . ' 00:00:00',
                'date_to'       => $dateTo . ' 23:59:59',
                'type'          => 'shop_closure',
                'note'          => $note !== '' ? $note : 'Chiusura salone',
            ],
            ['%d', '%s', '%s', '%s', '%s']
        );

        if ($inserted === false) {
            return $this->error('cba_closure_create_failed', 'Impossibile salvare la chiusura.', 500);
        }

        return $this->success(['id' => (int) $wpdb->insert_id], 201);
    }

    public function deleteClosure(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_closure_id', 'ID chiusura non valido.', 400);
        }

        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'cba_staff_exceptions', ['id' => $id, 'staff_user_id' => 0], ['%d', '%d']);

        return $this->success(['deleted' => $id]);
    }

    public function getShopSettings(): \WP_REST_Response
    {
        $defaults = [
            'require_approval'        => true,
            'min_notice_hours'        => 2,
            'cancel_limit_hours'      => 24,
            'slot_step_min'           => 15,
            'whatsapp_enabled'        => false,
            'whatsapp_provider'       => 'evolution',
            'whatsapp_team_recipient' => '',
            'evolution_server_url'    => '',
            'evolution_instance_name' => '',
            'evolution_api_key'       => '',
            'greenapi_instance_id'    => '',
            'greenapi_api_token'      => '',
            'meta_pixel_id'           => '',
            'meta_capi_token'         => '',
            'meta_test_event_code'    => '',
            'marketing_city'          => 'Corato',
            'ultramsg_enabled'        => false,
            'ultramsg_instance_id'    => '',
            'ultramsg_token'          => '',
            'ultramsg_team_recipient' => '',
        ];

        $saved = get_option(self::SETTINGS_OPTION, []);
        $data  = is_array($saved) ? array_merge($defaults, $saved) : $defaults;

        if (empty($data['whatsapp_team_recipient']) && !empty($data['ultramsg_team_recipient'])) {
            $data['whatsapp_team_recipient'] = $data['ultramsg_team_recipient'];
        }
        if (empty($data['whatsapp_enabled']) && !empty($data['ultramsg_enabled'])) {
            $data['whatsapp_enabled']  = true;
            $data['whatsapp_provider'] = 'ultramsg';
        }

        return $this->success($data);
    }

    public function saveShopSettings(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $provider = sanitize_key((string) ($params['whatsapp_provider'] ?? 'evolution'));
        if (!in_array($provider, ['evolution', 'greenapi', 'ultramsg'], true)) {
            $provider = 'evolution';
        }

        $whatsappEnabled = !empty($params['whatsapp_enabled']) || !empty($params['ultramsg_enabled']);
        $teamRecipient   = sanitize_text_field((string) ($params['whatsapp_team_recipient'] ?? ($params['ultramsg_team_recipient'] ?? '')));

        $settings = [
            'require_approval'        => !empty($params['require_approval']),
            'min_notice_hours'        => max(0, absint($params['min_notice_hours'] ?? 2)),
            'cancel_limit_hours'      => max(0, absint($params['cancel_limit_hours'] ?? 24)),
            'slot_step_min'           => in_array(absint($params['slot_step_min'] ?? 15), [10, 15, 30], true) ? absint($params['slot_step_min']) : 15,
            'whatsapp_enabled'        => $whatsappEnabled,
            'whatsapp_provider'       => $provider,
            'whatsapp_team_recipient' => $teamRecipient,
            'evolution_server_url'    => esc_url_raw((string) ($params['evolution_server_url'] ?? '')),
            'evolution_instance_name' => sanitize_text_field((string) ($params['evolution_instance_name'] ?? '')),
            'evolution_api_key'       => sanitize_text_field((string) ($params['evolution_api_key'] ?? '')),
            'greenapi_instance_id'    => sanitize_text_field((string) ($params['greenapi_instance_id'] ?? '')),
            'greenapi_api_token'      => sanitize_text_field((string) ($params['greenapi_api_token'] ?? '')),
            'meta_capi_token'         => sanitize_text_field((string) ($params['meta_capi_token'] ?? '')),
            'meta_test_event_code'    => sanitize_text_field((string) ($params['meta_test_event_code'] ?? '')),
            'marketing_city'          => sanitize_text_field((string) ($params['marketing_city'] ?? 'Corato')) ?: 'Corato',
            'meta_pixel_id'           => preg_replace('/\D+/', '', (string) ($params['meta_pixel_id'] ?? '')),
            'ultramsg_enabled'        => $whatsappEnabled && $provider === 'ultramsg',
            'ultramsg_instance_id'    => sanitize_text_field((string) ($params['ultramsg_instance_id'] ?? '')),
            'ultramsg_token'          => sanitize_text_field((string) ($params['ultramsg_token'] ?? '')),
            'ultramsg_team_recipient' => $teamRecipient,
        ];

        update_option(self::SETTINGS_OPTION, $settings, true);

        return $this->success($settings);
    }

    private function parseOptionalPrice(mixed $raw, float $minThreshold): ?string
    {
        if ($raw === null || $raw === '' || (float) $raw <= $minThreshold) {
            return null;
        }
        return number_format((float) $raw, 2, '.', '');
    }

    private function checkFeaturedLimit(string $table, int $excludeId = 0): ?\WP_Error
    {
        global $wpdb;
        $count = $excludeId > 0
            ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE is_featured = 1 AND id <> %d", $excludeId))
            : (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE is_featured = 1");

        if ($count >= 3) {
            return $this->error(
                'cba_max_featured_reached',
                'Puoi selezionare al massimo 3 servizi in evidenza per le card della home.',
                400
            );
        }
        return null;
    }
}
