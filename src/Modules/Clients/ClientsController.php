<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Clients;

use CoreBusinessApp\Core\RestController;
use CoreBusinessApp\Core\Roles;
use CoreBusinessApp\Modules\Notifications\WhatsAppService;

if (!defined('ABSPATH')) {
    exit;
}

final class ClientsController extends RestController
{
    private const TOKEN_TTL_SECONDS = 259200; // 72 ore

    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $canManageClients = static fn(): bool => current_user_can('cba_manage_clients');

        register_rest_route(self::REST_NAMESPACE, '/auth/quick-client', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleQuickClient'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/auth/send-access', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleSendAccess'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'handleListClients'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients/(?P<id>\d+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'handleGetClientDetail'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients/(?P<id>\d+)/delete', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleDeleteClient'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients/(?P<id>\d+)/past-booking', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleAddPastBooking'],
            'permission_callback' => $canManageClients,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients/(?P<id>\d+)/booking', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleCreateClientBooking'],
            'permission_callback' => static fn(): bool => current_user_can('cba_manage_bookings') || current_user_can('cba_manage_clients'),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/clients/(?P<id>\d+)/send-whatsapp', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleSendClientWhatsApp'],
            'permission_callback' => $canManageClients,
        ]);
    }

    public function handleQuickClient(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $firstName = sanitize_text_field((string) ($params['first_name'] ?? ''));
        $lastName  = sanitize_text_field((string) ($params['last_name'] ?? ''));
        $phoneRaw  = sanitize_text_field((string) ($params['phone'] ?? ''));
        $emailRaw  = sanitize_email((string) ($params['email'] ?? ''));

        if ($firstName === '' || $phoneRaw === '') {
            return $this->error('cba_missing_fields', 'Nome e numero di telefono sono obbligatori.', 400);
        }

        $phone = $this->normalizePhone($phoneRaw);
        if (strlen($phone) < 8) {
            return $this->error('cba_invalid_phone', 'Numero di telefono non valido.', 400);
        }
        if ($this->findUserByPhone($phone) instanceof \WP_User) {
            return $this->error('cba_phone_exists', 'Esiste già una cliente con questo numero di telefono.', 409);
        }

        $hasRealEmail = false;
        if ($emailRaw !== '') {
            if (!is_email($emailRaw)) {
                return $this->error('cba_invalid_email', 'Indirizzo email non valido.', 400);
            }
            if (email_exists($emailRaw)) {
                return $this->error('cba_email_exists', 'Questa email è già registrata.', 409);
            }
            $email        = $emailRaw;
            $hasRealEmail = true;
        } else {
            $email = 'cliente.' . time() . '.' . wp_rand(1000, 9999) . '@local.invalid';
        }

        $userId = wp_insert_user([
            'user_login'   => $this->generateUniqueUsername($firstName . '.' . $lastName),
            'user_pass'    => wp_generate_password(24, true, true),
            'user_email'   => $email,
            'first_name'   => $firstName,
            'last_name'    => $lastName,
            'display_name' => trim($firstName . ' ' . $lastName),
            'role'         => Roles::ROLE_CLIENT,
        ]);

        if (is_wp_error($userId)) {
            return $this->error('cba_create_client_failed', $userId->get_error_message(), 400);
        }

        $clientCode = sprintf('CLI-%04d', $userId);
        update_user_meta($userId, 'cba_phone', $phone);
        if (array_key_exists('marketing_consent', $params)) {
            update_user_meta($userId, 'cba_marketing_consent', !empty($params['marketing_consent']) ? '1' : '0');
        }
        update_user_meta($userId, 'cba_has_real_email', $hasRealEmail ? '1' : '0');
        update_user_meta($userId, 'cba_client_code', $clientCode);
        update_user_meta($userId, 'cba_account_status', 'invited');
        update_user_meta($userId, 'cba_created_by_staff', get_current_user_id());

        return $this->success([
            'client' => [
                'id'           => $userId,
                'client_code'  => $clientCode,
                'first_name'   => $firstName,
                'last_name'    => $lastName,
                'display_name' => trim($firstName . ' ' . $lastName),
                'phone'        => $phone,
                'email'        => $hasRealEmail ? $email : '',
                'status'       => 'invited',
            ],
        ], 201);
    }

    public function handleSendAccess(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $user = $this->requireClientUser(absint($params['client_id'] ?? 0));
        if (is_wp_error($user)) {
            return $user;
        }

        $phone = (string) get_user_meta($user->ID, 'cba_phone', true);
        if ($phone === '') {
            return $this->error('cba_missing_phone', 'La cliente non ha un numero di telefono salvato.', 400);
        }

        $otp4 = (string) wp_rand(1000, 9999);
        update_user_meta($user->ID, 'cba_first_access_otp_hash', hash('sha256', $otp4));
        update_user_meta($user->ID, 'cba_first_access_otp_expires', time() + self::TOKEN_TTL_SECONDS);
        update_user_meta($user->ID, 'cba_account_status', 'invited');

        $sent = WhatsAppService::sendInviteOtpMessage(
            $phone,
            (string) ($user->first_name ?: $user->display_name ?: 'Cliente'),
            $otp4
        );

        if (!$sent) {
            return $this->error('cba_whatsapp_send_failed', 'Invio WhatsApp non riuscito. Verifica le impostazioni WhatsApp in Gestione Negozio.', 502);
        }

        return $this->success([
            'sent'    => true,
            'message' => 'Accesso inviato su WhatsApp con codice OTP a 4 cifre!',
        ]);
    }

    public function handleListClients(\WP_REST_Request $request): \WP_REST_Response
    {
        $search = sanitize_text_field((string) $request->get_param('q'));
        $args   = [
            'role'    => Roles::ROLE_CLIENT,
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'number'  => 50,
        ];

        if ($search !== '') {
            $args['search']         = '*' . $search . '*';
            $args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        $usersMap = [];
        foreach (get_users($args) as $u) {
            $usersMap[$u->ID] = $u;
        }

        if ($search !== '') {
            $usersByMeta = get_users([
                'role'       => Roles::ROLE_CLIENT,
                'number'     => 30,
                'meta_query' => [
                    'relation' => 'OR',
                    ['key' => 'cba_phone', 'value' => preg_replace('/\s+/', '', $search) ?? '', 'compare' => 'LIKE'],
                    ['key' => 'cba_client_code', 'value' => strtoupper(trim($search)), 'compare' => 'LIKE'],
                ],
            ]);
            foreach ($usersByMeta as $u) {
                $usersMap[$u->ID] = $u;
            }
        }

        global $wpdb;
        $bookingsTbl = $wpdb->prefix . 'cba_bookings';
        $lastVisits  = [];
        $today       = current_time('Y-m-d');
        if ($this->tableExists($bookingsTbl)) {
            $visitRows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT client_id, MAX(booking_date) AS last_date
                     FROM {$bookingsTbl}
                     WHERE status IN ('confirmed', 'completed') AND booking_date <= %s
                     GROUP BY client_id",
                    $today
                ),
                ARRAY_A
            ) ?: [];
            foreach ($visitRows as $vr) {
                $lastVisits[(int) $vr['client_id']] = (string) $vr['last_date'];
            }
        }
        $todayTs = strtotime($today) ?: time();

        $clients = [];
        foreach ($usersMap as $u) {
            $lastDate  = $lastVisits[$u->ID] ?? '';
            $daysSince = null;
            if ($lastDate !== '' && ($lastTs = strtotime($lastDate)) !== false) {
                $daysSince = max(0, (int) floor(($todayTs - $lastTs) / 86400));
            }

            $clients[] = [
                'id'                    => $u->ID,
                'client_code'           => self::formatClientCode(get_user_meta($u->ID, 'cba_client_code', true), $u->ID),
                'first_name'            => (string) $u->first_name,
                'last_name'             => (string) $u->last_name,
                'display_name'          => (string) $u->display_name,
                'phone'                 => (string) get_user_meta($u->ID, 'cba_phone', true),
                'email'                 => self::hasRealEmail($u) ? (string) $u->user_email : '',
                'status'                => (string) (get_user_meta($u->ID, 'cba_account_status', true) ?: 'active'),
                'last_visit_date'       => $lastDate !== '' ? $lastDate : null,
                'days_since_last_visit' => $daysSince,
            ];
        }

        return $this->success($clients);
    }

    public function handleGetClientDetail(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $clientId = absint($request->get_param('id'));
        $user     = $this->requireClientUser($clientId);
        if (is_wp_error($user)) {
            return $user;
        }

        $phone   = (string) get_user_meta($user->ID, 'cba_phone', true);
        $waPhone = $this->formatForWhatsApp($phone);

        $clientInfo = [
            'id'            => $user->ID,
            'client_code'   => self::formatClientCode(get_user_meta($user->ID, 'cba_client_code', true), $user->ID),
            'first_name'    => (string) $user->first_name,
            'last_name'     => (string) $user->last_name,
            'display_name'  => (string) $user->display_name,
            'phone'         => $phone,
            'whatsapp_url'  => $waPhone !== '' ? 'https://wa.me/' . $waPhone : '',
            'email'         => self::hasRealEmail($user) ? (string) $user->user_email : '',
            'status'        => (string) (get_user_meta($user->ID, 'cba_account_status', true) ?: 'active'),
            'registered_at' => substr((string) $user->user_registered, 0, 10),
        ];

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $servicesTbl = $p . 'cba_services';
        $upcoming    = [];
        $history     = [];

        if ($this->tableExists($bookingsTbl)) {
            $today   = current_time('Y-m-d');
            $nowTime = current_time('H:i:s');

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT b.id, b.booking_code, b.staff_id, b.service_id, b.booking_date, b.start_time, b.end_time, b.status, b.client_note, b.staff_note,
                            s.name AS service_name, s.price AS service_price, s.price_max AS service_price_max, s.price_per_gram AS service_price_per_gram,
                            u_staff.display_name AS staff_name
                     FROM {$bookingsTbl} b
                     LEFT JOIN {$servicesTbl} s ON s.id = b.service_id
                     LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                     WHERE b.client_id = %d
                     ORDER BY b.booking_date DESC, b.start_time DESC
                     LIMIT 150",
                    $clientId
                ),
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $bookingId    = (int) ($row['id'] ?? 0);
                $price        = isset($row['service_price']) ? (float) $row['service_price'] : null;
                $priceMax     = isset($row['service_price_max']) && $row['service_price_max'] !== null ? (float) $row['service_price_max'] : null;
                $pricePerGram = isset($row['service_price_per_gram']) && $row['service_price_per_gram'] !== null && (float) $row['service_price_per_gram'] > 0
                    ? (float) $row['service_price_per_gram']
                    : null;

                $item = [
                    'id'                     => $bookingId,
                    'booking_code'           => self::formatBookingCode($row['booking_code'] ?? '', $bookingId),
                    'staff_id'               => (int) ($row['staff_id'] ?? 0),
                    'service_id'             => (int) ($row['service_id'] ?? 0),
                    'booking_date'           => (string) ($row['booking_date'] ?? ''),
                    'start_time'             => substr((string) ($row['start_time'] ?? ''), 0, 5),
                    'end_time'               => substr((string) ($row['end_time'] ?? ''), 0, 5),
                    'status'                 => (string) ($row['status'] ?? 'confirmed'),
                    'service_name'           => (string) ($row['service_name'] ?: 'Trattamento'),
                    'service_price'          => $price,
                    'service_price_max'      => ($price !== null && $priceMax !== null && $priceMax > $price) ? $priceMax : null,
                    'service_price_per_gram' => $pricePerGram,
                    'staff_name'             => (string) ($row['staff_name'] ?: 'Prima disponibile'),
                    'client_note'            => (string) ($row['client_note'] ?? ''),
                    'staff_note'             => (string) ($row['staff_note'] ?? ''),
                ];

                $isUpcoming = in_array($item['status'], ['pending', 'confirmed'], true)
                    && ($item['booking_date'] > $today || ($item['booking_date'] === $today && ($row['start_time'] ?? '') >= $nowTime));

                if ($isUpcoming) {
                    array_unshift($upcoming, $item);
                } else {
                    $history[] = $item;
                }
            }
        }

        return $this->success([
            'client'   => $clientInfo,
            'upcoming' => $upcoming,
            'history'  => $history,
        ]);
    }

    public function handleDeleteClient(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $clientId = absint($request->get_param('id'));
        $user     = $this->requireClientUser($clientId);
        if (is_wp_error($user)) {
            return $user;
        }

        if ($clientId === get_current_user_id()) {
            return $this->error('cba_cannot_delete_self', 'Non puoi eliminare il tuo stesso profilo.', 400);
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $notesTbl    = $p . 'cba_client_notes';

        if ($this->tableExists($notesTbl)) {
            $wpdb->delete($notesTbl, ['client_id' => $clientId], ['%d']);
        }
        if ($this->tableExists($bookingsTbl)) {
            $wpdb->delete($bookingsTbl, ['client_id' => $clientId], ['%d']);
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';
        if (!wp_delete_user($clientId)) {
            return $this->error('cba_delete_client_failed', 'Impossibile eliminare la cliente selezionata.', 500);
        }

        return $this->success(['deleted' => $clientId]);
    }

    public function handleAddPastBooking(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->createClientBookingFromRequest($request, 'completed', false, 'cba_past_booking_failed');
    }

    public function handleCreateClientBooking(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->createClientBookingFromRequest($request, 'confirmed', true, 'cba_booking_create_failed');
    }

    public function handleSendClientWhatsApp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $clientId = absint($request->get_param('id'));
        $user     = get_userdata($clientId);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_client_not_found', 'Cliente non trovata.', 404);
        }

        $message = trim(sanitize_textarea_field((string) ($params['message'] ?? '')));
        if ($message === '') {
            return $this->error('cba_empty_message', 'Scrivi un messaggio da inviare.', 400);
        }

        $phone = (string) get_user_meta($clientId, 'cba_phone', true);
        if ($phone === '') {
            return $this->error('cba_missing_phone', 'La cliente non ha un numero di telefono registrato.', 400);
        }

        $config = WhatsAppService::getConfig();
        if (empty($config['enabled'])) {
            return $this->error('cba_whatsapp_disabled', 'Le notifiche WhatsApp non sono abilitate nelle impostazioni del negozio.', 400);
        }

        $recipient = WhatsAppService::normalizePhone($phone, (string) $config['provider']);
        if ($recipient === '') {
            return $this->error('cba_invalid_phone', 'Numero di telefono non valido.', 400);
        }

        if (!WhatsAppService::sendMessage($config, $recipient, $message, 'client_direct')) {
            return $this->error('cba_whatsapp_send_failed', 'Invio su WhatsApp non riuscito. Verifica la connessione in Evolution Manager.', 502);
        }

        return $this->success(['sent' => true, 'message' => 'Messaggio WhatsApp inviato!']);
    }

    private function createClientBookingFromRequest(
        \WP_REST_Request $request,
        string $status,
        bool $allowNotification,
        string $insertErrorCode
    ): \WP_REST_Response|\WP_Error {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $clientId = absint($request->get_param('id'));
        $user     = $this->requireClientUser($clientId);
        if (is_wp_error($user)) {
            return $user;
        }

        $serviceId   = absint($params['service_id'] ?? 0);
        $staffId     = absint($params['staff_id'] ?? 0);
        $bookingDate = sanitize_text_field((string) ($params['booking_date'] ?? ''));
        $startTime   = sanitize_text_field((string) ($params['start_time'] ?? '10:00'));
        $staffNote   = sanitize_textarea_field((string) ($params['staff_note'] ?? ''));

        if ($serviceId <= 0) {
            return $this->error('cba_missing_service', 'Seleziona un trattamento.', 400);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            return $this->error('cba_invalid_date', 'Inserisci una data valida.', 400);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime)) {
            return $this->error('cba_invalid_time', 'Inserisci un orario valido.', 400);
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $servicesTbl = $p . 'cba_services';
        $bookingsTbl = $p . 'cba_bookings';

        $service = $wpdb->get_row(
            $wpdb->prepare("SELECT id, name, duration_min, buffer_min FROM {$servicesTbl} WHERE id = %d LIMIT 1", $serviceId),
            ARRAY_A
        );
        if (!is_array($service)) {
            return $this->error('cba_service_not_found', 'Trattamento non trovato.', 404);
        }

        $startFormatted = strlen($startTime) === 5 ? ($startTime . ':00') : $startTime;
        $startTs        = strtotime($bookingDate . ' ' . $startFormatted);
        if ($startTs === false) {
            return $this->error('cba_invalid_datetime', 'Data o orario non validi.', 400);
        }

        $durationMin  = max(5, (int) ($service['duration_min'] ?? 30));
        $bufferMin    = max(0, (int) ($service['buffer_min'] ?? 0));
        $endFormatted = date('H:i:s', $startTs + (($durationMin + $bufferMin) * 60));

        if ($staffId > 0 && !get_userdata($staffId) instanceof \WP_User) {
            $staffId = 0;
        }
        if ($allowNotification && $staffId <= 0) {
            $bookable = get_users([
                'role__in'   => [Roles::ROLE_OWNER, Roles::ROLE_STAFF],
                'meta_key'   => 'cba_bookable',
                'meta_value' => '1',
                'number'     => 1,
            ]);
            if (!empty($bookable[0]) && $bookable[0] instanceof \WP_User) {
                $staffId = (int) $bookable[0]->ID;
            }
        }

        $inserted = $wpdb->insert(
            $bookingsTbl,
            [
                'client_id'    => $clientId,
                'staff_id'     => $staffId,
                'service_id'   => $serviceId,
                'booking_date' => $bookingDate,
                'start_time'   => $startFormatted,
                'end_time'     => $endFormatted,
                'status'       => $status,
                'staff_note'   => $staffNote !== '' ? $staffNote : null,
                'created_by'   => get_current_user_id(),
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d']
        );

        if ($inserted === false) {
            return $this->error($insertErrorCode, 'Impossibile salvare l\'appuntamento.', 500);
        }

        $bookingId   = (int) $wpdb->insert_id;
        $bookingCode = sprintf('APP-%04d', $bookingId);
        $wpdb->update($bookingsTbl, ['booking_code' => $bookingCode], ['id' => $bookingId], ['%s'], ['%d']);

        $notifyClient = $allowNotification && (!array_key_exists('notify_client', $params) || !empty($params['notify_client']));
        if ($notifyClient) {
            $staffUser = $staffId > 0 ? get_userdata($staffId) : null;
            do_action('cba_booking_status_changed', [
                'id'           => $bookingId,
                'booking_code' => $bookingCode,
                'client_id'    => $clientId,
                'client_name'  => (string) ($user->display_name ?: $user->first_name),
                'client_phone' => (string) get_user_meta($clientId, 'cba_phone', true),
                'service_name' => (string) ($service['name'] ?? 'Trattamento'),
                'staff_name'   => $staffUser instanceof \WP_User ? (string) $staffUser->display_name : 'Staff',
                'booking_date' => $bookingDate,
                'start_time'   => substr($startFormatted, 0, 5),
                'end_time'     => substr($endFormatted, 0, 5),
            ], 'pending', 'confirmed');
        }

        $response = [
            'id'           => $bookingId,
            'booking_code' => $bookingCode,
        ];
        if ($allowNotification) {
            $response['message'] = 'Appuntamento fissato!';
        }

        return $this->success($response, 201);
    }

    private function requireClientUser(int $clientId): \WP_User|\WP_Error
    {
        $user = get_user_by('id', $clientId);
        if (!$user instanceof \WP_User || !in_array(Roles::ROLE_CLIENT, (array) $user->roles, true)) {
            return $this->error('cba_client_not_found', 'Cliente non trovata.', 404);
        }
        return $user;
    }
}
