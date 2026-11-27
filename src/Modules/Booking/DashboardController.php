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

final class DashboardController extends RestController
{
    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $canManageBookings = static fn(): bool => current_user_can('cba_manage_bookings');

        register_rest_route(self::REST_NAMESPACE, '/dashboard/today', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getTodayOverview'],
            'permission_callback' => static fn(): bool => current_user_can('cba_view_all_bookings'),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/status', [
            'methods'             => 'POST,PATCH',
            'callback'            => [$this, 'updateBookingStatus'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/staff-note', [
            'methods'             => 'POST,PATCH',
            'callback'            => [$this, 'updateBookingStaffNote'],
            'permission_callback' => static fn(): bool => current_user_can('cba_manage_client_notes') || current_user_can('cba_manage_bookings'),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/reschedule-decision', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleRescheduleDecision'],
            'permission_callback' => $canManageBookings,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/delete', [
            'methods'             => 'POST,DELETE',
            'callback'            => [$this, 'deleteBooking'],
            'permission_callback' => $canManageBookings,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<id>\d+)/reschedule', [
            'methods'             => 'POST,PATCH',
            'callback'            => [$this, 'rescheduleBooking'],
            'permission_callback' => $canManageBookings,
        ]);
    }

    public function getTodayOverview(): \WP_REST_Response
    {
        global $wpdb;
        $p         = $wpdb->prefix;
        $today     = current_time('Y-m-d');
        $dayOfWeek = (int) current_time('w');

        $shopClosure = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT note FROM {$p}cba_staff_exceptions
                 WHERE staff_user_id = 0 AND DATE(date_from) <= %s AND DATE(date_to) >= %s LIMIT 1",
                $today,
                $today
            ),
            ARRAY_A
        );

        $pendingRows = $wpdb->get_results(
            "SELECT b.id, b.booking_code, b.booking_date, b.start_time, b.end_time, b.client_note,
                    s.name AS service_name, u_client.display_name AS client_name, u_staff.display_name AS staff_name
             FROM {$p}cba_bookings b
             LEFT JOIN {$p}cba_services s ON s.id = b.service_id
             LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
             LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
             WHERE b.status = 'pending'
             ORDER BY b.booking_date ASC, b.start_time ASC
             LIMIT 20",
            ARRAY_A
        ) ?: [];

        $todayRows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT b.id, b.booking_code, b.start_time, b.end_time, b.status, b.client_note,
                        s.name AS service_name, u_client.display_name AS client_name, u_staff.display_name AS staff_name
                 FROM {$p}cba_bookings b
                 LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                 LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                 WHERE b.booking_date = %s AND b.status IN ('confirmed', 'completed')
                 ORDER BY b.start_time ASC",
                $today
            ),
            ARRAY_A
        ) ?: [];

        $rescheduleRows = $wpdb->get_results(
            "SELECT b.id, b.booking_code, b.booking_date, b.start_time, b.requested_date, b.requested_time, b.requested_note,
                    s.name AS service_name, u_client.display_name AS client_name, u_staff.display_name AS staff_name
             FROM {$p}cba_bookings b
             LEFT JOIN {$p}cba_services s ON s.id = b.service_id
             LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
             LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
             WHERE b.reschedule_status = 'pending'
             ORDER BY b.requested_date ASC, b.requested_time ASC
             LIMIT 20",
            ARRAY_A
        ) ?: [];

        $staffUsers = get_users([
            'role__in' => [Roles::ROLE_STAFF, Roles::ROLE_OWNER],
            'orderby'  => 'display_name',
            'order'    => 'ASC',
        ]);

        $staffOnDuty = [];
        foreach ($staffUsers as $staff) {
            $shiftsMeta = get_user_meta($staff->ID, 'cba_shifts', true);
            $shiftToday = is_array($shiftsMeta) ? (string) ($shiftsMeta[(string) $dayOfWeek] ?? '') : '';

            $schedule = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT start_time, end_time, is_working FROM {$p}cba_staff_schedules WHERE staff_user_id = %d AND day_of_week = %d LIMIT 1",
                    $staff->ID,
                    $dayOfWeek
                ),
                ARRAY_A
            );

            $exception = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT type, note FROM {$p}cba_staff_exceptions WHERE staff_user_id = %d AND DATE(date_from) <= %s AND DATE(date_to) >= %s LIMIT 1",
                    $staff->ID,
                    $today,
                    $today
                ),
                ARRAY_A
            );

            $statusLabel = 'Riposo';
            $isWorking   = false;

            if ($shopClosure) {
                $statusLabel = 'Salone chiuso';
            } elseif ($exception) {
                $statusLabel = 'Assente (' . ($exception['note'] ?: 'Ferie/Permesso') . ')';
            } elseif ($shiftToday !== '') {
                $isWorking   = true;
                $statusLabel = match ($shiftToday) {
                    'full'      => '09:00 – 19:30',
                    'morning'   => '09:00 – 13:00',
                    'afternoon' => '14:30 – 19:30',
                    default     => 'In turno',
                };
            } elseif ($schedule && (int) $schedule['is_working'] === 1) {
                $isWorking   = true;
                $statusLabel = substr((string) $schedule['start_time'], 0, 5) . ' – ' . substr((string) $schedule['end_time'], 0, 5);
            } elseif ((!$schedule || (int) $schedule['is_working'] !== 0) && ($dayOfWeek === 0 || $dayOfWeek === 1)) {
                $statusLabel = 'Chiuso';
            }

            $staffOnDuty[] = [
                'id'           => $staff->ID,
                'display_name' => (string) $staff->display_name,
                'role'         => Roles::getPrimaryRole($staff) === Roles::ROLE_OWNER ? 'Titolare' : 'Operatrice',
                'is_working'   => $isWorking,
                'shift_label'  => $statusLabel,
            ];
        }

        return $this->success([
            'today'               => $today,
            'shop_closure'        => $shopClosure ? (string) $shopClosure['note'] : null,
            'pending_requests'    => array_map(static fn(array $r): array => [
                'id'           => (int) $r['id'],
                'booking_code' => self::formatBookingCode($r['booking_code'] ?? '', (int) $r['id']),
                'booking_date' => (string) $r['booking_date'],
                'start_time'   => substr((string) $r['start_time'], 0, 5),
                'end_time'     => substr((string) $r['end_time'], 0, 5),
                'client_name'  => (string) ($r['client_name'] ?: 'Cliente'),
                'staff_name'   => (string) ($r['staff_name'] ?: 'Prima disponibile'),
                'service_name' => (string) ($r['service_name'] ?: 'Servizio'),
                'client_note'  => (string) ($r['client_note'] ?? ''),
            ], $pendingRows),
            'reschedule_requests' => array_map(static fn(array $r): array => [
                'id'             => (int) $r['id'],
                'booking_code'   => self::formatBookingCode($r['booking_code'] ?? '', (int) $r['id']),
                'booking_date'   => (string) $r['booking_date'],
                'start_time'     => substr((string) $r['start_time'], 0, 5),
                'requested_date' => (string) ($r['requested_date'] ?? ''),
                'requested_time' => $r['requested_time'] ? substr((string) $r['requested_time'], 0, 5) : '',
                'requested_note' => (string) ($r['requested_note'] ?? ''),
                'client_name'    => (string) ($r['client_name'] ?: 'Cliente'),
                'staff_name'     => (string) ($r['staff_name'] ?: 'Prima disponibile'),
                'service_name'   => (string) ($r['service_name'] ?: 'Servizio'),
            ], $rescheduleRows),
            'today_bookings'      => array_map(static fn(array $r): array => [
                'id'           => (int) $r['id'],
                'booking_code' => self::formatBookingCode($r['booking_code'] ?? '', (int) $r['id']),
                'start_time'   => substr((string) $r['start_time'], 0, 5),
                'end_time'     => substr((string) $r['end_time'], 0, 5),
                'status'       => (string) $r['status'],
                'client_name'  => (string) ($r['client_name'] ?: 'Cliente'),
                'staff_name'   => (string) ($r['staff_name'] ?: 'Operatrice'),
                'service_name' => (string) ($r['service_name'] ?: 'Servizio'),
                'client_note'  => (string) ($r['client_note'] ?? ''),
            ], $todayRows),
            'staff_on_duty'       => $staffOnDuty,
        ]);
    }

    public function updateBookingStatus(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id     = absint($request->get_param('id'));
        $status = sanitize_text_field((string) ($params['status'] ?? ''));

        if ($id <= 0 || !in_array($status, ['confirmed', 'cancelled', 'completed', 'no_show'], true)) {
            return $this->error('cba_invalid_booking_status', 'Stato o ID appuntamento non valido.', 400);
        }

        $existing = $this->fetchBookingRow($id);
        if (!$existing) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        $canManage   = current_user_can('cba_manage_bookings');
        $currentUser = wp_get_current_user();

        if (!$canManage && ((int) $existing['client_id'] !== $currentUser->ID || $status !== 'cancelled')) {
            return $this->error('cba_forbidden', 'Non hai i permessi per modificare questo appuntamento.', 403);
        }

        $oldStatus     = (string) ($existing['status'] ?? '');
        $newStatus     = $status !== '' ? $status : $oldStatus;
        $updateFields  = ['status' => $newStatus];
        $updateFormats = ['%s'];

        $newDate      = (string) $existing['booking_date'];
        $newStartTime = substr((string) $existing['start_time'], 0, 5);
        $newStaffId   = (int) $existing['staff_id'];
        $newStaffName = (string) ($existing['staff_name'] ?: 'Prima disponibile');

        if ($canManage) {
            if (!empty($params['booking_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $params['booking_date'])) {
                $newDate                      = sanitize_text_field((string) $params['booking_date']);
                $updateFields['booking_date'] = $newDate;
                $updateFormats[]              = '%s';
            }
            if (!empty($params['start_time']) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $params['start_time'])) {
                $rawStart                   = sanitize_text_field((string) $params['start_time']);
                $newStartTime               = strlen($rawStart) === 5 ? $rawStart : substr($rawStart, 0, 5);
                $updateFields['start_time'] = $newStartTime . ':00';
                $updateFormats[]            = '%s';
                $updateFields['end_time']   = $this->computeEndTime($newDate, $newStartTime . ':00', $existing);
                $updateFormats[]            = '%s';
            }
            if (isset($params['staff_id'])) {
                $newStaffId               = absint($params['staff_id']);
                $updateFields['staff_id'] = $newStaffId;
                $updateFormats[]          = '%d';
                $staffUser                = $newStaffId > 0 ? get_userdata($newStaffId) : null;
                $newStaffName             = $newStaffId > 0
                    ? ($staffUser instanceof \WP_User ? (string) $staffUser->display_name : 'Staff')
                    : 'Prima disponibile';
            }
        }

        global $wpdb;
        if ($wpdb->update($wpdb->prefix . 'cba_bookings', $updateFields, ['id' => $id], $updateFormats, ['%d']) === false) {
            return $this->error('cba_booking_update_failed', 'Errore durante l\'aggiornamento dello stato.', 500);
        }

        $clientPhone = (string) get_user_meta((int) $existing['client_id'], 'cba_phone', true);
        $isModified  = ($newDate !== $existing['booking_date'])
            || ($newStartTime !== substr((string) $existing['start_time'], 0, 5))
            || ($newStaffId !== (int) $existing['staff_id']);

        if ($isModified) {
            do_action('cba_booking_updated', [
                'id'           => (int) $existing['id'],
                'client_id'    => (int) $existing['client_id'],
                'client_name'  => (string) ($existing['client_name'] ?: 'Cliente'),
                'client_phone' => $clientPhone,
                'service_name' => (string) ($existing['service_name'] ?: 'Servizio'),
                'staff_name'   => $newStaffName,
                'booking_date' => $newDate,
                'start_time'   => $newStartTime,
                'status'       => $newStatus,
            ], [
                'old_date'  => (string) $existing['booking_date'],
                'old_time'  => substr((string) $existing['start_time'], 0, 5),
                'old_staff' => (string) ($existing['staff_name'] ?: 'Prima disponibile'),
            ]);
        } elseif ($newStatus !== $oldStatus) {
            do_action('cba_booking_status_changed', [
                'id'           => (int) $existing['id'],
                'client_id'    => (int) $existing['client_id'],
                'client_name'  => (string) ($existing['client_name'] ?: 'Cliente'),
                'client_phone' => $clientPhone,
                'service_name' => (string) ($existing['service_name'] ?: 'Servizio'),
                'staff_name'   => $newStaffName,
                'booking_date' => $newDate,
                'start_time'   => $newStartTime,
            ], $oldStatus, $newStatus);
        }

        return $this->success(['id' => $id, 'status' => $newStatus]);
    }

    public function updateBookingStaffNote(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_booking_id', 'ID appuntamento non valido.', 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cba_bookings';
        if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id = %d LIMIT 1", $id))) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        $staffNote = sanitize_textarea_field((string) ($params['staff_note'] ?? ''));
        if ($wpdb->update($table, ['staff_note' => $staffNote !== '' ? $staffNote : null], ['id' => $id], ['%s'], ['%d']) === false) {
            return $this->error('cba_note_update_failed', 'Impossibile salvare la nota.', 500);
        }

        return $this->success(['id' => $id, 'staff_note' => $staffNote]);
    }

    public function handleRescheduleDecision(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id       = absint($request->get_param('id'));
        $decision = sanitize_key((string) ($params['decision'] ?? ''));
        if ($id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            return $this->error('cba_invalid_decision', 'Decisione non valida.', 400);
        }

        $existing = $this->fetchBookingRow($id);
        if (!$existing) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        global $wpdb;
        $table       = $wpdb->prefix . 'cba_bookings';
        $clientPhone = (string) get_user_meta((int) $existing['client_id'], 'cba_phone', true);
        $bookingCode = self::formatBookingCode($existing['booking_code'] ?? '', $id);

        if ($decision === 'approve') {
            $newDate    = (string) ($existing['requested_date'] ?: $existing['booking_date']);
            $newTime    = (string) ($existing['requested_time'] ?: $existing['start_time']);
            $newEndTime = $this->computeEndTime($newDate, $newTime, $existing);

            $wpdb->update(
                $table,
                [
                    'booking_date'      => $newDate,
                    'start_time'        => $newTime,
                    'end_time'          => $newEndTime,
                    'status'            => 'confirmed',
                    'reschedule_status' => 'approved',
                    'requested_date'    => null,
                    'requested_time'    => null,
                    'requested_note'    => null,
                ],
                ['id' => $id],
                ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'],
                ['%d']
            );

            WhatsAppService::notifyClientRescheduleApproved([
                'id'           => $id,
                'booking_code' => $bookingCode,
                'client_name'  => (string) ($existing['client_name'] ?: 'Cliente'),
                'client_phone' => $clientPhone,
                'service_name' => (string) ($existing['service_name'] ?: 'Trattamento'),
                'booking_date' => $newDate,
                'start_time'   => $newTime,
            ]);

            WebPushService::sendToUser((int) $existing['client_id'], [
                'title' => "Modifica confermata ({$bookingCode})",
                'body'  => "Nuovo appuntamento: {$newDate} alle " . substr($newTime, 0, 5),
                'url'   => home_url('/app/bookings'),
                'tag'   => 'cba-resched-ok-' . $id,
            ]);

            return $this->success(['id' => $id, 'decision' => 'approve', 'booking_date' => $newDate, 'start_time' => substr($newTime, 0, 5)]);
        }

        $wpdb->update($table, ['reschedule_status' => 'rejected'], ['id' => $id], ['%s'], ['%d']);

        WhatsAppService::notifyClientRescheduleRejected([
            'id'           => $id,
            'booking_code' => $bookingCode,
            'client_name'  => (string) ($existing['client_name'] ?: 'Cliente'),
            'client_phone' => $clientPhone,
            'booking_date' => (string) $existing['booking_date'],
            'start_time'   => (string) $existing['start_time'],
        ]);

        WebPushService::sendToUser((int) $existing['client_id'], [
            'title' => "Modifica non disponibile ({$bookingCode})",
            'body'  => 'Tocca per scegliere se annullare o mantenere l\'appuntamento originale.',
            'url'   => add_query_arg('manage_booking', $bookingCode, home_url('/app/')),
            'tag'   => 'cba-resched-ko-' . $id,
        ]);

        return $this->success(['id' => $id, 'decision' => 'reject']);
    }

    public function deleteBooking(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_booking_id', 'ID appuntamento non valido.', 400);
        }

        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $notesTbl    = $p . 'cba_client_notes';

        if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$bookingsTbl} WHERE id = %d LIMIT 1", $id))) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        if ($this->tableExists($notesTbl)) {
            $wpdb->delete($notesTbl, ['booking_id' => $id], ['%d']);
        }
        if ($wpdb->delete($bookingsTbl, ['id' => $id], ['%d']) === false) {
            return $this->error('cba_booking_delete_failed', 'Impossibile eliminare l\'appuntamento.', 500);
        }

        return $this->success(['deleted' => $id]);
    }

    public function rescheduleBooking(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return $this->error('cba_invalid_booking_id', 'ID appuntamento non valido.', 400);
        }

        $bookingDate  = sanitize_text_field((string) ($params['booking_date'] ?? ''));
        $startTime    = sanitize_text_field((string) ($params['start_time'] ?? ''));
        $staffId      = isset($params['staff_id']) ? absint($params['staff_id']) : null;
        $notifyClient = !array_key_exists('notify_client', $params) || !empty($params['notify_client']);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            return $this->error('cba_invalid_date', 'Inserisci una data valida.', 400);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $startTime)) {
            return $this->error('cba_invalid_time', 'Inserisci un orario valido.', 400);
        }

        $existing = $this->fetchBookingRow($id);
        if (!$existing) {
            return $this->error('cba_booking_not_found', 'Appuntamento non trovato.', 404);
        }

        $startFormatted = strlen($startTime) === 5 ? ($startTime . ':00') : $startTime;
        if (strtotime($bookingDate . ' ' . $startFormatted) === false) {
            return $this->error('cba_invalid_datetime', 'Data o orario non validi.', 400);
        }

        $endFormatted = $this->computeEndTime($bookingDate, $startFormatted, $existing);
        $finalStaffId = ($staffId !== null && $staffId > 0) ? $staffId : (int) ($existing['staff_id'] ?? 0);

        global $wpdb;
        $updated = $wpdb->update(
            $wpdb->prefix . 'cba_bookings',
            [
                'booking_date'      => $bookingDate,
                'start_time'        => $startFormatted,
                'end_time'          => $endFormatted,
                'staff_id'          => $finalStaffId,
                'reschedule_status' => null,
            ],
            ['id' => $id],
            ['%s', '%s', '%s', '%d', '%s'],
            ['%d']
        );

        if ($updated === false) {
            return $this->error('cba_reschedule_failed', 'Impossibile spostare l\'appuntamento.', 500);
        }

        if ($notifyClient) {
            $clientId  = (int) ($existing['client_id'] ?? 0);
            $staffUser = $finalStaffId > 0 ? get_userdata($finalStaffId) : null;
            do_action('cba_booking_updated', [
                'id'           => $id,
                'booking_code' => self::formatBookingCode($existing['booking_code'] ?? '', $id),
                'client_id'    => $clientId,
                'client_name'  => (string) ($existing['client_name'] ?: 'Cliente'),
                'client_phone' => $clientId > 0 ? (string) get_user_meta($clientId, 'cba_phone', true) : '',
                'service_name' => (string) ($existing['service_name'] ?: 'Trattamento'),
                'staff_name'   => $staffUser instanceof \WP_User ? (string) $staffUser->display_name : 'Staff',
                'booking_date' => $bookingDate,
                'start_time'   => substr($startFormatted, 0, 5),
                'end_time'     => substr($endFormatted, 0, 5),
            ], ['booking_date' => $bookingDate, 'start_time' => substr($startFormatted, 0, 5)]);
        }

        return $this->success([
            'id'           => $id,
            'booking_date' => $bookingDate,
            'start_time'   => substr($startFormatted, 0, 5),
            'end_time'     => substr($endFormatted, 0, 5),
            'staff_id'     => $finalStaffId,
            'message'      => 'Appuntamento spostato!',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchBookingRow(int $id): ?array
    {
        global $wpdb;
        $p   = $wpdb->prefix;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT b.id, b.booking_code, b.client_id, b.staff_id, b.service_id, b.booking_date, b.start_time, b.status,
                        b.requested_date, b.requested_time,
                        s.name AS service_name, s.duration_min, s.buffer_min,
                        u_client.display_name AS client_name, u_staff.display_name AS staff_name
                 FROM {$p}cba_bookings b
                 LEFT JOIN {$p}cba_services s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u_client ON u_client.ID = b.client_id
                 LEFT JOIN {$wpdb->users} u_staff ON u_staff.ID = b.staff_id
                 WHERE b.id = %d LIMIT 1",
                $id
            ),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $bookingRow
     */
    private function computeEndTime(string $date, string $startTime, array $bookingRow): string
    {
        $durationMin = max(5, (int) ($bookingRow['duration_min'] ?? 30));
        $bufferMin   = max(0, (int) ($bookingRow['buffer_min'] ?? 0));
        return date('H:i:s', strtotime($date . ' ' . $startTime) + (($durationMin + $bufferMin) * 60));
    }
}
