<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Booking;

use CoreBusinessApp\Core\RestController;
use CoreBusinessApp\Core\Roles;
use CoreBusinessApp\Modules\Notifications\WebPushService;
use CoreBusinessApp\Modules\Notifications\WhatsAppService;

if (!defined('ABSPATH')) {
    exit;
}

final class BookingController extends RestController
{
    public static function init(): void
    {
        $instance = new self();
        if (did_action('rest_api_init') > 0) {
            $instance->registerRoutes();
        } else {
            add_action('rest_api_init', [$instance, 'registerRoutes']);
        }

        if (!wp_next_scheduled('cba_hourly_reminders')) {
            wp_schedule_event(time(), 'hourly', 'cba_hourly_reminders');
        }
        add_action('cba_hourly_reminders', [self::class, 'processTomorrowReminders']);
    }

    public function registerRoutes(): void
    {
        $isLoggedIn = static fn(): bool => is_user_logged_in();

        register_rest_route(self::REST_NAMESPACE, '/bookings', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listBookings'],
                'permission_callback' => $isLoggedIn,
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'createBooking'],
                'permission_callback' => static fn(): bool => is_user_logged_in() && current_user_can('cba_book_appointment'),
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/by-code/(?P<code>[A-Za-z0-9_-]+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getBookingByCode'],
            'permission_callback' => $isLoggedIn,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/request-reschedule', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'requestReschedule'],
            'permission_callback' => $isLoggedIn,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/reschedule-reply', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'replyReschedule'],
            'permission_callback' => $isLoggedIn,
        ]);
    }

    public function listBookings(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $currentUser = wp_get_current_user();
        if (!$currentUser instanceof \WP_User || $currentUser->ID <= 0) {
            return $this->error('cba_unauthenticated', 'Devi effettuare l\'accesso.', 401);
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $servicesTbl = $p . 'cba_services';

        $role       = Roles::getPrimaryRole($currentUser);
        $canViewAll = in_array('administrator', (array) $currentUser->roles, true)
            || in_array(Roles::ROLE_OWNER, (array) $currentUser->roles, true)
            || current_user_can('cba_view_all_bookings');

        $whereClauses = [];
        $params       = [];

        if (!$canViewAll) {
            $whereClauses[] = $role === Roles::ROLE_STAFF ? 'b.staff_id = %d' : 'b.client_id = %d';
            $params[]       = $currentUser->ID;
        } else {
            foreach (['staff_id' => 'b.staff_id', 'client_id' => 'b.client_id'] as $paramKey => $col) {
                $val = absint($request->get_param($paramKey));
                if ($val > 0) {
                    $whereClauses[] = "{$col} = %d";
                    $params[]       = $val;
                }
            }
        }

        $filterDate = sanitize_text_field((string) $request->get_param('date'));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) {
            $whereClauses[] = 'b.booking_date = %s';
            $params[]       = $filterDate;
        }

        $filterStatus = sanitize_text_field((string) $request->get_param('status'));
        if ($filterStatus !== '') {
            $whereClauses[] = 'b.status = %s';
            $params[]       = $filterStatus;
        }

        $scope   = sanitize_text_field((string) $request->get_param('scope'));
        $today   = current_time('Y-m-d');
        $nowTime = current_time('H:i:s');

        if ($scope === 'upcoming') {
            $whereClauses[] = '(b.booking_date > %s OR (b.booking_date = %s AND b.start_time >= %s))';
            array_push($params, $today, $today, $nowTime);
            $whereClauses[] = "b.status IN ('pending', 'confirmed')";
        } elseif ($scope === 'history') {
            $whereClauses[] = "(b.booking_date < %s OR (b.booking_date = %s AND b.start_time < %s) OR b.status IN ('completed', 'cancelled', 'no_show'))";
            array_push($params, $today, $today, $nowTime);
        }

        $limit    = min(100, max(1, absint($request->get_param('limit') ?: 50)));
        $whereSql = $whereClauses !== [] ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';
        $orderDir = $scope === 'upcoming' ? 'ASC' : 'DESC';

        $query = "SELECT b.id, b.booking_code, b.client_id, b.staff_id, b.service_id, b.booking_date, b.start_time, b.end_time, b.status, b.client_note, b.created_at,
                         s.name AS service_name, s.duration_min, s.price AS service_price,
                         u_client.display_name AS client_name,
                         u_staff.display_name AS staff_name
                  FROM {$bookingsTbl} b
                  LEFT JOIN {$servicesTbl} s ON s.id = b.service_id
                  LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                  LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                  {$whereSql}
                  ORDER BY b.booking_date {$orderDir}, b.start_time {$orderDir}
                  LIMIT {$limit}";

        $sql  = $params !== [] ? $wpdb->prepare($query, ...$params) : $query;
        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];

        $items = array_map(static function (array $r): array {
            $id = (int) $r['id'];
            return [
                'id'            => $id,
                'booking_code'  => self::formatBookingCode($r['booking_code'] ?? '', $id),
                'client_id'     => (int) $r['client_id'],
                'staff_id'      => (int) $r['staff_id'],
                'service_id'    => (int) $r['service_id'],
                'booking_date'  => (string) $r['booking_date'],
                'start_time'    => substr((string) $r['start_time'], 0, 5),
                'end_time'      => substr((string) $r['end_time'], 0, 5),
                'status'        => (string) $r['status'],
                'client_name'   => (string) ($r['client_name'] ?: 'Cliente'),
                'staff_name'    => (string) ($r['staff_name'] ?: 'Prima disponibile'),
                'service_name'  => (string) ($r['service_name'] ?: 'Servizio'),
                'service_price' => (float) ($r['service_price'] ?? 0),
                'duration_min'  => (int) ($r['duration_min'] ?? 30),
                'client_note'   => (string) ($r['client_note'] ?? ''),
                'created_at'    => (string) ($r['created_at'] ?? ''),
            ];
        }, $rows);

        return $this->success($items);
    }

    public function createBooking(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $currentUser = wp_get_current_user();
        if (!$currentUser instanceof \WP_User || $currentUser->ID <= 0) {
            return $this->error('cba_unauthenticated', 'Devi effettuare l\'accesso per prenotare.', 401);
        }

        $serviceId   = absint($params['service_id'] ?? 0);
        $staffId     = absint($params['staff_id'] ?? 0);
        $bookingDate = sanitize_text_field((string) ($params['booking_date'] ?? ''));
        $startTime   = sanitize_text_field((string) ($params['start_time'] ?? ''));
        $clientNote  = sanitize_textarea_field((string) ($params['client_note'] ?? ''));

        if ($serviceId <= 0) {
            return $this->error('cba_missing_service', 'Seleziona un servizio valido.', 400);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            return $this->error('cba_invalid_date', 'Seleziona una data valida.', 400);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime)) {
            return $this->error('cba_invalid_time', 'Seleziona un orario valido.', 400);
        }

        $startFormatted = strlen($startTime) === 5 ? ($startTime . ':00') : $startTime;
        $startTimestamp = strtotime($bookingDate . ' ' . $startFormatted);
        if ($startTimestamp === false) {
            return $this->error('cba_invalid_datetime', 'Data o orario non validi.', 400);
        }

        if ($closureErr = $this->checkSalonOpenOnDate($bookingDate, $startTimestamp)) {
            return $closureErr;
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $service     = $wpdb->get_row(
            $wpdb->prepare("SELECT id, name, duration_min, buffer_min, is_active FROM {$p}cba_services WHERE id = %d LIMIT 1", $serviceId),
            ARRAY_A
        );

        if (!is_array($service) || (int) ($service['is_active'] ?? 0) !== 1) {
            return $this->error('cba_service_unavailable', 'Il servizio selezionato non è disponibile.', 404);
        }

        $durationMin  = max(5, (int) ($service['duration_min'] ?? 30));
        $bufferMin    = max(0, (int) ($service['buffer_min'] ?? 0));
        $endFormatted = date('H:i:s', $startTimestamp + (($durationMin + $bufferMin) * 60));
        $slotPeriod   = ($startFormatted < '13:30:00') ? 'morning' : 'afternoon';
        $dayKey       = (string) date('w', $startTimestamp);

        if ($staffId > 0) {
            $staffUser = get_userdata($staffId);
            if (!$staffUser instanceof \WP_User) {
                return $this->error('cba_invalid_staff', 'L\'operatrice selezionata non è valida.', 400);
            }
            $availErr = $this->checkStaffAvailability($staffUser, $serviceId, $bookingDate, $startFormatted, $endFormatted, $dayKey, $slotPeriod);
            if ($availErr !== null) {
                return $availErr;
            }
            $staffName = (string) $staffUser->display_name;
        } else {
            $assignedCandidate = $this->findFirstAvailableStaff($serviceId, $bookingDate, $startFormatted, $endFormatted, $dayKey, $slotPeriod);
            if (!$assignedCandidate instanceof \WP_User) {
                return $this->error('cba_no_staff_available', 'Nessuna operatrice è disponibile o in turno per l\'orario richiesto. Scegli un altro orario o un altro giorno.', 400);
            }
            $staffId   = (int) $assignedCandidate->ID;
            $staffName = (string) $assignedCandidate->display_name;
        }

        $shopSettings    = get_option('cba_shop_settings', []);
        $requireApproval = !is_array($shopSettings) || !array_key_exists('require_approval', $shopSettings) || !empty($shopSettings['require_approval']);
        $status          = $requireApproval ? 'pending' : 'confirmed';

        $inserted = $wpdb->insert(
            $bookingsTbl,
            [
                'client_id'    => $currentUser->ID,
                'staff_id'     => $staffId,
                'service_id'   => $serviceId,
                'booking_date' => $bookingDate,
                'start_time'   => $startFormatted,
                'end_time'     => $endFormatted,
                'status'       => $status,
                'client_note'  => $clientNote,
                'created_by'   => $currentUser->ID,
            ],
            ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d']
        );

        if ($inserted === false) {
            return $this->error('cba_booking_insert_failed', 'Impossibile salvare la prenotazione.', 500);
        }

        $bookingId   = (int) $wpdb->insert_id;
        $bookingCode = sprintf('APP-%04d', $bookingId);
        $wpdb->update($bookingsTbl, ['booking_code' => $bookingCode], ['id' => $bookingId], ['%s'], ['%d']);

        do_action('cba_booking_created', [
            'id'           => $bookingId,
            'booking_code' => $bookingCode,
            'client_id'    => $currentUser->ID,
            'client_name'  => (string) ($currentUser->display_name ?: 'Cliente'),
            'client_phone' => (string) get_user_meta($currentUser->ID, 'cba_phone', true),
            'service_name' => (string) ($service['name'] ?? 'Servizio'),
            'staff_id'     => $staffId,
            'staff_name'   => $staffName,
            'booking_date' => $bookingDate,
            'start_time'   => substr($startFormatted, 0, 5),
            'end_time'     => substr($endFormatted, 0, 5),
            'status'       => $status,
            'client_note'  => $clientNote,
        ]);

        return $this->success([
            'id'           => $bookingId,
            'booking_code' => $bookingCode,
            'booking_date' => $bookingDate,
            'start_time'   => substr($startFormatted, 0, 5),
            'end_time'     => substr($endFormatted, 0, 5),
            'status'       => $status,
        ], 201);
    }

    public function getBookingByCode(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $code        = strtoupper(sanitize_text_field((string) $request->get_param('code')));
        $currentUser = wp_get_current_user();

        if ($code === '' || !$currentUser instanceof \WP_User || $currentUser->ID <= 0) {
            return $this->error('cba_invalid_booking_code', 'Codice appuntamento non valido.', 400);
        }

        global $wpdb;
        $p   = $wpdb->prefix;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT b.id, b.booking_code, b.client_id, b.staff_id, b.service_id, b.booking_date, b.start_time, b.end_time, b.status,
                        b.client_note, b.reschedule_status, b.requested_date, b.requested_time, b.requested_note,
                        s.name AS service_name,
                        u_client.display_name AS client_name,
                        u_staff.display_name AS staff_name
                 FROM {$p}cba_bookings b
                 LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                 LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                 WHERE b.booking_code = %s
                 LIMIT 1",
                $code
            ),
            ARRAY_A
        );

        if (!is_array($row)) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        if (!current_user_can('cba_manage_bookings') && (int) $row['client_id'] !== $currentUser->ID) {
            return $this->error('cba_forbidden', 'Non hai i permessi per visualizzare questo appuntamento.', 403);
        }

        return $this->success([
            'id'                => (int) $row['id'],
            'booking_code'      => (string) $row['booking_code'],
            'booking_date'      => (string) $row['booking_date'],
            'start_time'        => substr((string) $row['start_time'], 0, 5),
            'end_time'          => substr((string) $row['end_time'], 0, 5),
            'status'            => (string) $row['status'],
            'service_name'      => (string) ($row['service_name'] ?: 'Trattamento'),
            'staff_name'        => (string) ($row['staff_name'] ?: 'Prima disponibile'),
            'client_name'       => (string) ($row['client_name'] ?: 'Cliente'),
            'client_note'       => (string) ($row['client_note'] ?? ''),
            'reschedule_status' => (string) ($row['reschedule_status'] ?? ''),
            'requested_date'    => (string) ($row['requested_date'] ?? ''),
            'requested_time'    => $row['requested_time'] ? substr((string) $row['requested_time'], 0, 5) : '',
            'requested_note'    => (string) ($row['requested_note'] ?? ''),
        ]);
    }

    public function requestReschedule(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id          = absint($request->get_param('id'));
        $reqDate     = sanitize_text_field((string) ($params['requested_date'] ?? ''));
        $reqTime     = sanitize_text_field((string) ($params['requested_time'] ?? ''));
        $reqNote     = sanitize_textarea_field((string) ($params['requested_note'] ?? ''));
        $currentUser = wp_get_current_user();

        if ($id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $reqTime)) {
            return $this->error('cba_invalid_reschedule', 'Inserisci una nuova data e un nuovo orario validi.', 400);
        }

        $reqTimeFormatted = strlen($reqTime) === 5 ? ($reqTime . ':00') : $reqTime;
        $ts               = strtotime($reqDate . ' ' . $reqTimeFormatted);
        if ($ts === false) {
            return $this->error('cba_invalid_reschedule', 'Inserisci una nuova data e un nuovo orario validi.', 400);
        }

        if ($closureErr = $this->checkSalonOpenOnDate($reqDate, $ts)) {
            return $closureErr;
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT b.id, b.booking_code, b.client_id, b.booking_date, b.start_time, b.status,
                        s.name AS service_name, u_client.display_name AS client_name
                 FROM {$bookingsTbl} b
                 LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                 WHERE b.id = %d LIMIT 1",
                $id
            ),
            ARRAY_A
        );

        if (!is_array($existing)) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }
        if (!current_user_can('cba_manage_bookings') && (int) $existing['client_id'] !== $currentUser->ID) {
            return $this->error('cba_forbidden', 'Non hai i permessi per modificare questo appuntamento.', 403);
        }
        if (!in_array((string) $existing['status'], ['pending', 'confirmed'], true)) {
            return $this->error('cba_cannot_reschedule', 'Questo appuntamento non può più essere modificato.', 400);
        }

        $wpdb->update(
            $bookingsTbl,
            [
                'reschedule_status' => 'pending',
                'requested_date'    => $reqDate,
                'requested_time'    => $reqTimeFormatted,
                'requested_note'    => $reqNote !== '' ? $reqNote : null,
            ],
            ['id' => $id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );

        $bookingCode = self::formatBookingCode($existing['booking_code'] ?? '', $id);
        WhatsAppService::notifyTeamRescheduleRequested([
            'id'             => $id,
            'booking_code'   => $bookingCode,
            'client_name'    => (string) ($existing['client_name'] ?: 'Cliente'),
            'client_phone'   => (string) get_user_meta((int) $existing['client_id'], 'cba_phone', true),
            'service_name'   => (string) ($existing['service_name'] ?: 'Trattamento'),
            'booking_date'   => (string) $existing['booking_date'],
            'start_time'     => (string) $existing['start_time'],
            'requested_date' => $reqDate,
            'requested_time' => $reqTimeFormatted,
            'requested_note' => $reqNote,
        ]);

        WebPushService::sendToTeam([
            'title' => "Richiesta modifica ({$bookingCode})",
            'body'  => ($existing['client_name'] ?: 'Cliente') . ' chiede di spostare al ' . $reqDate . ' alle ' . substr($reqTimeFormatted, 0, 5),
            'url'   => home_url('/app/home'),
            'tag'   => 'cba-resched-req-' . $id,
        ]);

        return $this->success([
            'id'                => $id,
            'reschedule_status' => 'pending',
            'requested_date'    => $reqDate,
            'requested_time'    => substr($reqTimeFormatted, 0, 5),
            'message'           => 'Richiesta di modifica inviata al salone!',
        ]);
    }

    public function replyReschedule(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id          = absint($request->get_param('id'));
        $choice      = sanitize_key((string) ($params['choice'] ?? ''));
        $currentUser = wp_get_current_user();

        if ($id <= 0 || !in_array($choice, ['keep', 'cancel'], true)) {
            return $this->error('cba_invalid_choice', 'Scelta non valida.', 400);
        }

        global $wpdb;
        $bookingsTbl = $wpdb->prefix . 'cba_bookings';
        $existing    = $wpdb->get_row($wpdb->prepare("SELECT id, client_id FROM {$bookingsTbl} WHERE id = %d LIMIT 1", $id), ARRAY_A);

        if (!is_array($existing)) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }
        if (!current_user_can('cba_manage_bookings') && (int) $existing['client_id'] !== $currentUser->ID) {
            return $this->error('cba_forbidden', 'Non hai i permessi per modificare questo appuntamento.', 403);
        }

        $fields  = ['reschedule_status' => null, 'requested_date' => null, 'requested_time' => null, 'requested_note' => null];
        $formats = ['%s', '%s', '%s', '%s'];
        if ($choice === 'cancel') {
            $fields['status'] = 'cancelled';
            $formats[]        = '%s';
        }

        $wpdb->update($bookingsTbl, $fields, ['id' => $id], $formats, ['%d']);

        return $this->success([
            'id'     => $id,
            'status' => $choice === 'cancel' ? 'cancelled' : 'confirmed',
        ]);
    }

    public static function processTomorrowReminders(): void
    {
        if (current_time('H:i') < '12:25') {
            return;
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $tomorrow    = date('Y-m-d', strtotime(current_time('Y-m-d')) + 86400);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT b.id, b.booking_code, b.client_id, b.booking_date, b.start_time,
                        s.name AS service_name, u_client.display_name AS client_name, u_staff.display_name AS staff_name
                 FROM {$bookingsTbl} b
                 LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                 LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                 WHERE b.booking_date = %s AND b.status = 'confirmed' AND b.reminder_sent_at IS NULL",
                $tomorrow
            ),
            ARRAY_A
        ) ?: [];

        $nowMysql = current_time('mysql');
        foreach ($rows as $row) {
            $id   = (int) $row['id'];
            $sent = WhatsAppService::sendAppointmentReminder([
                'id'           => $id,
                'booking_code' => self::formatBookingCode($row['booking_code'] ?? '', $id),
                'client_name'  => (string) ($row['client_name'] ?: 'Cliente'),
                'client_phone' => (string) get_user_meta((int) $row['client_id'], 'cba_phone', true),
                'service_name' => (string) ($row['service_name'] ?: 'Trattamento'),
                'staff_name'   => (string) ($row['staff_name'] ?: 'Staff'),
                'booking_date' => (string) $row['booking_date'],
                'start_time'   => (string) $row['start_time'],
            ]);

            if ($sent) {
                $wpdb->update($bookingsTbl, ['reminder_sent_at' => $nowMysql], ['id' => $id], ['%s'], ['%d']);
            }
        }
    }

    private function checkSalonOpenOnDate(string $bookingDate, int $timestamp): ?\WP_Error
    {
        if (in_array((int) date('w', $timestamp), [0, 1], true)) {
            return $this->error('cba_salon_closed_day', 'Il salone è chiuso la domenica e il lunedì.', 400);
        }

        global $wpdb;
        $closure = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT note FROM {$wpdb->prefix}cba_staff_exceptions
                 WHERE staff_user_id = 0 AND DATE(date_from) <= %s AND DATE(date_to) >= %s LIMIT 1",
                $bookingDate,
                $bookingDate
            )
        );
        if ($closure) {
            return $this->error('cba_salon_closed', 'Il salone è chiuso in questa data: ' . $closure, 400);
        }

        return null;
    }

    private function checkStaffAvailability(
        \WP_User $staffUser,
        int $serviceId,
        string $bookingDate,
        string $startFormatted,
        string $endFormatted,
        string $dayKey,
        string $slotPeriod
    ): ?\WP_Error {
        if (!Roles::isBookable($staffUser)) {
            return $this->error('cba_staff_not_bookable', 'L\'operatrice selezionata non è al momento prenotabile.', 400);
        }

        $rawStaffServices = get_user_meta($staffUser->ID, 'cba_staff_services', true);
        if (is_array($rawStaffServices) && $rawStaffServices !== [] && !in_array($serviceId, array_map('intval', $rawStaffServices), true)) {
            return $this->error('cba_staff_service_mismatch', 'L\'operatrice selezionata non esegue questo trattamento.', 400);
        }

        $rawShifts  = get_user_meta($staffUser->ID, 'cba_shifts', true);
        $staffShift = is_array($rawShifts) ? (string) ($rawShifts[$dayKey] ?? '') : '';
        if ($staffShift !== 'full' && $staffShift !== $slotPeriod) {
            $periodLabel = $slotPeriod === 'morning' ? 'del mattino (09:00 – 13:00)' : 'pomeridiana (14:30 – 19:30)';
            return $this->error('cba_staff_not_in_shift', "L'operatrice selezionata non è in turno nella fascia {$periodLabel} di questo giorno.", 400);
        }

        global $wpdb;
        $p = $wpdb->prefix;

        $staffException = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT note FROM {$p}cba_staff_exceptions
                 WHERE staff_user_id = %d AND DATE(date_from) <= %s AND DATE(date_to) >= %s LIMIT 1",
                $staffUser->ID,
                $bookingDate,
                $bookingDate
            )
        );
        if ($staffException) {
            return $this->error('cba_staff_absent', 'L\'operatrice selezionata non è disponibile in questa data: ' . ($staffException ?: 'Assente'), 400);
        }

        $overlap = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$p}cba_bookings
                 WHERE staff_id = %d AND booking_date = %s AND status IN ('confirmed', 'pending')
                   AND start_time < %s AND end_time > %s LIMIT 1",
                $staffUser->ID,
                $bookingDate,
                $endFormatted,
                $startFormatted
            )
        );
        if ($overlap) {
            return $this->error('cba_slot_busy', 'L\'operatrice selezionata è già occupata in questa fascia oraria. Scegli un altro orario o un\'altra operatrice.', 409);
        }

        return null;
    }

    private function findFirstAvailableStaff(
        int $serviceId,
        string $bookingDate,
        string $startFormatted,
        string $endFormatted,
        string $dayKey,
        string $slotPeriod
    ): ?\WP_User {
        $teamUsers = get_users([
            'role__in' => ['administrator', Roles::ROLE_OWNER, Roles::ROLE_STAFF],
            'orderby'  => 'ID',
            'order'    => 'ASC',
        ]);

        foreach ($teamUsers as $candidate) {
            if ($this->checkStaffAvailability($candidate, $serviceId, $bookingDate, $startFormatted, $endFormatted, $dayKey, $slotPeriod) === null) {
                return $candidate;
            }
        }
        return null;
    }
}
