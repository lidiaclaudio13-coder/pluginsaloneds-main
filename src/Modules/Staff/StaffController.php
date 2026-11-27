<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Staff;

use CoreBusinessApp\Core\RestController;
use CoreBusinessApp\Core\Roles;

if (!defined('ABSPATH')) {
    exit;
}

final class StaffController extends RestController
{
    private const VALID_SHIFTS = ['', 'morning', 'afternoon', 'full'];

    public static function init(): void
    {
        $instance = new self();
        if (did_action('rest_api_init') > 0) {
            $instance->registerRoutes();
        } else {
            add_action('rest_api_init', [$instance, 'registerRoutes']);
        }
    }

    public function registerRoutes(): void
    {
        $canManage = [$this, 'canManageStaff'];

        register_rest_route(self::REST_NAMESPACE, '/staff', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listStaff'],
                'permission_callback' => static fn(): bool => is_user_logged_in(),
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createStaff'],
                'permission_callback' => $canManage,
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/(?P<id>\d+)/update', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'updateStaff'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/(?P<id>\d+)/delete', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'deleteStaff'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/(?P<id>\d+)/toggle-bookable', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'toggleBookable'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/(?P<id>\d+)/shifts', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'updateShifts'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/upload-avatar', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'uploadStaffAvatar'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/staff/(?P<id>\d+)/appointments', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getStaffAppointments'],
            'permission_callback' => $canManage,
        ]);
    }

    public function canManageStaff(): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }
        $user = wp_get_current_user();
        return in_array('administrator', (array) $user->roles, true)
            || in_array(Roles::ROLE_OWNER, (array) $user->roles, true)
            || current_user_can('cba_manage_staff');
    }

    public function listStaff(): \WP_REST_Response
    {
        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function createStaff(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $firstName = sanitize_text_field((string) ($params['first_name'] ?? ''));
        $lastName  = sanitize_text_field((string) ($params['last_name'] ?? ''));
        $email     = sanitize_email((string) ($params['email'] ?? ''));
        $phone     = $this->normalizePhone(sanitize_text_field((string) ($params['phone'] ?? '')), false);
        $password  = (string) ($params['password'] ?? '');
        $role      = sanitize_key((string) ($params['role'] ?? Roles::ROLE_STAFF));
        $bookable  = !isset($params['bookable']) || (bool) $params['bookable'];

        if ($firstName === '') {
            return $this->error('cba_missing_name', 'Inserisci almeno il nome.', 400);
        }
        if ($email === '' && $phone === '') {
            return $this->error('cba_missing_contact', 'Inserisci un indirizzo email oppure un numero di telefono.', 400);
        }
        if ($phone !== '' && strlen($phone) < 8) {
            return $this->error('cba_invalid_phone', 'Il numero di telefono non è valido.', 400);
        }
        if (strlen($password) < 6) {
            return $this->error('cba_weak_password', 'La password deve contenere almeno 6 caratteri.', 400);
        }

        if (!in_array($role, [Roles::ROLE_STAFF, Roles::ROLE_OWNER], true)) {
            $role = Roles::ROLE_STAFF;
        }
        if ($email !== '') {
            if (!is_email($email)) {
                return $this->error('cba_invalid_email', 'Indirizzo email non valido.', 400);
            }
            if (email_exists($email)) {
                return $this->error('cba_email_exists', 'Esiste già un account registrato con questa email.', 409);
            }
        }
        if ($phone !== '' && $this->findUserByPhone($phone) instanceof \WP_User) {
            return $this->error('cba_phone_exists', 'Questo numero di telefono è già associato a un altro account.', 409);
        }

        $digits       = preg_replace('/\D+/', '', $phone) ?: '';
        $hasRealEmail = $email !== '';
        $userEmail    = $hasRealEmail ? $email : ('staff_' . ($digits !== '' ? $digits : wp_rand(10000, 99999)) . '@local.invalid');
        $baseLogin    = $hasRealEmail
            ? (strstr($email, '@', true) ?: $firstName)
            : ('staff_' . ($digits !== '' ? $digits : $firstName));

        $userId = wp_insert_user([
            'user_login'   => $this->generateUniqueUsername($baseLogin),
            'user_pass'    => $password,
            'user_email'   => $userEmail,
            'first_name'   => $firstName,
            'last_name'    => $lastName,
            'display_name' => trim($firstName . ' ' . $lastName),
            'role'         => $role,
        ]);

        if (is_wp_error($userId)) {
            return $this->error('cba_create_failed', $userId->get_error_message(), 500);
        }

        update_user_meta($userId, 'cba_phone', $phone);
        update_user_meta($userId, 'cba_has_real_email', $hasRealEmail ? '1' : '0');
        update_user_meta($userId, 'cba_bookable', $bookable ? '1' : '0');
        update_user_meta($userId, 'cba_shifts', self::defaultShifts());

        $description = sanitize_textarea_field((string) ($params['description'] ?? ''));
        $avatarUrl   = esc_url_raw((string) ($params['avatar_url'] ?? ''));
        if ($description !== '') {
            update_user_meta($userId, 'cba_description', $description);
            wp_update_user(['ID' => $userId, 'description' => $description]);
        }
        if ($avatarUrl !== '') {
            update_user_meta($userId, 'cba_avatar_url', $avatarUrl);
        }

        $serviceIds = (isset($params['services']) && is_array($params['services']))
            ? array_values(array_unique(array_filter(array_map('absint', $params['services']))))
            : [];
        update_user_meta($userId, 'cba_staff_services', $serviceIds);

        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function updateStaff(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $userId = (int) $request->get_param('id');
        $user   = get_userdata($userId);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_not_found', 'Operatrice non trovata.', 404);
        }

        $firstName = sanitize_text_field((string) ($params['first_name'] ?? ''));
        $lastName  = sanitize_text_field((string) ($params['last_name'] ?? ''));
        $email     = sanitize_email((string) ($params['email'] ?? ''));
        $phone     = $this->normalizePhone(sanitize_text_field((string) ($params['phone'] ?? '')), false);
        $password  = (string) ($params['password'] ?? '');
        $role      = sanitize_key((string) ($params['role'] ?? Roles::ROLE_STAFF));

        if ($firstName === '') {
            return $this->error('cba_missing_name', 'Il nome è obbligatorio.', 400);
        }
        if ($email === '' && $phone === '') {
            return $this->error('cba_missing_contact', 'Inserisci almeno un recapito (telefono o email).', 400);
        }
        if ($phone !== '' && strlen($phone) < 8) {
            return $this->error('cba_invalid_phone', 'Il numero di telefono non è valido.', 400);
        }
        if ($password !== '' && strlen($password) < 6) {
            return $this->error('cba_weak_password', 'La nuova password deve contenere almeno 6 caratteri.', 400);
        }

        if ($email !== '') {
            if (!is_email($email)) {
                return $this->error('cba_invalid_email', 'Indirizzo email non valido.', 400);
            }
            $existingEmailOwner = email_exists($email);
            if ($existingEmailOwner && (int) $existingEmailOwner !== $userId) {
                return $this->error('cba_email_exists', 'Questa email è già associata a un altro account.', 409);
            }
        }

        $phoneOwner = $phone !== '' ? $this->findUserByPhone($phone) : null;
        if ($phoneOwner instanceof \WP_User && $phoneOwner->ID !== $userId) {
            return $this->error('cba_phone_exists', 'Questo numero di telefono è già associato a un altro account.', 409);
        }

        $updateData = [
            'ID'           => $userId,
            'first_name'   => $firstName,
            'last_name'    => $lastName,
            'display_name' => trim($firstName . ' ' . $lastName),
        ];

        $hasRealEmail = $email !== '';
        if ($hasRealEmail) {
            $updateData['user_email'] = $email;
        } elseif (!str_ends_with((string) $user->user_email, '@local.invalid')) {
            $digits                   = preg_replace('/\D+/', '', $phone) ?: (string) $userId;
            $updateData['user_email'] = 'staff_' . $digits . '_' . wp_rand(100, 999) . '@local.invalid';
        }

        $result = wp_update_user($updateData);
        if (is_wp_error($result)) {
            return $this->error('cba_update_failed', $result->get_error_message(), 500);
        }

        if (!in_array('administrator', (array) $user->roles, true) && in_array($role, [Roles::ROLE_STAFF, Roles::ROLE_OWNER], true)) {
            $user->set_role($role);
        }

        update_user_meta($userId, 'cba_phone', $phone);
        update_user_meta($userId, 'cba_has_real_email', $hasRealEmail ? '1' : '0');

        if (isset($params['bookable'])) {
            update_user_meta($userId, 'cba_bookable', (bool) $params['bookable'] ? '1' : '0');
        }
        if (isset($params['description'])) {
            $description = sanitize_textarea_field((string) $params['description']);
            update_user_meta($userId, 'cba_description', $description);
            wp_update_user(['ID' => $userId, 'description' => $description]);
        }
        if (isset($params['avatar_url'])) {
            update_user_meta($userId, 'cba_avatar_url', esc_url_raw((string) $params['avatar_url']));
        }
        if (isset($params['services']) && is_array($params['services'])) {
            update_user_meta($userId, 'cba_staff_services', array_values(array_unique(array_filter(array_map('absint', $params['services'])))));
        }

        if ($password !== '') {
            wp_set_password($password, $userId);
            if ($userId === get_current_user_id()) {
                wp_set_current_user($userId);
                wp_set_auth_cookie($userId, true, is_ssl());
            }
        }

        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function deleteStaff(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $userId = (int) $request->get_param('id');
        $user   = get_userdata($userId);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_not_found', 'Operatrice non trovata.', 404);
        }
        if ($userId === get_current_user_id()) {
            return $this->error('cba_cannot_delete_self', 'Non puoi eliminare il profilo con cui sei attualmente connessa.', 400);
        }
        if (in_array('administrator', (array) $user->roles, true)) {
            return $this->error('cba_cannot_delete_admin', 'Il profilo Super Admin non può essere eliminato da questa schermata.', 403);
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';
        if (!wp_delete_user($userId)) {
            return $this->error('cba_delete_failed', 'Impossibile eliminare il profilo selezionato.', 500);
        }

        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function toggleBookable(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $userId = (int) $request->get_param('id');
        $user   = get_userdata($userId);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_not_found', 'Operatrice non trovata.', 404);
        }

        update_user_meta($userId, 'cba_bookable', Roles::isBookable($user) ? '0' : '1');

        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function updateShifts(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $userId = (int) $request->get_param('id');
        if (!get_userdata($userId) instanceof \WP_User) {
            return $this->error('cba_not_found', 'Operatrice non trovata.', 404);
        }

        $incoming = is_array($params['shifts'] ?? null) ? $params['shifts'] : [];
        update_user_meta($userId, 'cba_shifts', self::normalizeShifts($incoming));

        return $this->success(['items' => $this->fetchTeamMembers()]);
    }

    public function uploadStaffAvatar(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return $this->handleImageUpload($request);
    }

    public function getStaffAppointments(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $userId = (int) $request->get_param('id');
        if (!get_userdata($userId) instanceof \WP_User) {
            return $this->error('cba_not_found', 'Operatrice non trovata.', 404);
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $upcoming    = [];
        $history     = [];

        if ($this->tableExists($bookingsTbl)) {
            $today   = current_time('Y-m-d');
            $nowTime = current_time('H:i:s');

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status,
                            u.display_name AS client_name, s.name AS service_name, s.price AS service_price
                     FROM {$bookingsTbl} b
                     LEFT JOIN {$wpdb->users} u ON u.ID = b.client_id
                     LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                     WHERE b.staff_id = %d
                     ORDER BY b.booking_date DESC, b.start_time DESC
                     LIMIT 100",
                    $userId
                ),
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $item = [
                    'id'           => (int) ($row['id'] ?? 0),
                    'date'         => (string) ($row['booking_date'] ?? ''),
                    'start_time'   => substr((string) ($row['start_time'] ?? ''), 0, 5),
                    'end_time'     => substr((string) ($row['end_time'] ?? ''), 0, 5),
                    'client_name'  => (string) ($row['client_name'] ?: 'Cliente'),
                    'service_name' => (string) ($row['service_name'] ?: 'Trattamento'),
                    'status'       => (string) ($row['status'] ?? 'confirmed'),
                    'price'        => isset($row['service_price']) ? (string) $row['service_price'] : '',
                ];

                $isPast = ($item['date'] < $today)
                    || ($item['date'] === $today && ($row['start_time'] ?? '') < $nowTime)
                    || in_array($item['status'], ['completed', 'cancelled', 'no_show'], true);

                if ($isPast) {
                    $history[] = $item;
                } else {
                    array_unshift($upcoming, $item);
                }
            }
        }

        return $this->success(apply_filters('cba_staff_appointments', [
            'upcoming' => $upcoming,
            'history'  => $history,
        ], $userId));
    }

    /**
     * @return array<string, string>
     */
    private static function defaultShifts(): array
    {
        return ['2' => '', '3' => '', '4' => '', '5' => '', '6' => ''];
    }

    /**
     * @return array<string, string>
     */
    private static function normalizeShifts(mixed $raw): array
    {
        $base = self::defaultShifts();
        if (!is_array($raw)) {
            return $base;
        }
        foreach (array_keys($base) as $dayKey) {
            $val           = isset($raw[$dayKey]) ? (string) $raw[$dayKey] : '';
            $base[$dayKey] = in_array($val, self::VALID_SHIFTS, true) ? $val : '';
        }
        return $base;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchTeamMembers(): array
    {
        $canManage = $this->canManageStaff();
        $users     = get_users([
            'role__in' => ['administrator', Roles::ROLE_OWNER, Roles::ROLE_STAFF],
            'orderby'  => 'ID',
            'order'    => 'ASC',
        ]);

        $items = [];
        foreach ($users as $user) {
            $primaryRole = Roles::getPrimaryRole($user);
            $isBookable  = Roles::isBookable($user);

            if (!$canManage && !$isBookable) {
                continue;
            }

            $rawServices = get_user_meta($user->ID, 'cba_staff_services', true);
            $serviceIds  = is_array($rawServices) ? array_values(array_unique(array_filter(array_map('intval', $rawServices)))) : [];
            $description = (string) get_user_meta($user->ID, 'cba_description', true) ?: (string) $user->description;

            $entry = [
                'id'           => $user->ID,
                'first_name'   => (string) $user->first_name,
                'last_name'    => (string) $user->last_name,
                'display_name' => (string) $user->display_name,
                'role'         => $primaryRole,
                'bookable'     => $isBookable,
                'avatar_url'   => (string) get_user_meta($user->ID, 'cba_avatar_url', true),
                'description'  => $description,
                'shifts'       => self::normalizeShifts(get_user_meta($user->ID, 'cba_shifts', true)),
                'services'     => $serviceIds,
            ];

            if ($canManage) {
                $entry['email'] = self::hasRealEmail($user) ? (string) $user->user_email : '';
                $entry['phone'] = (string) get_user_meta($user->ID, 'cba_phone', true);
            }

            $items[] = $entry;
        }

        return $items;
    }
}
