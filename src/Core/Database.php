<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Database
{
    private const OPTION_KEY = 'cba_db_version';

    public static function maybeMigrate(): void
    {
        $installed = (string) get_option(self::OPTION_KEY, '');
        if ($installed !== CBA_DB_VERSION) {
            self::migrate();
        }
    }

    public static function migrate(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charsetCollate = $wpdb->get_charset_collate();
        $p = $wpdb->prefix;

        $sqlServices = "CREATE TABLE {$p}cba_services (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            category VARCHAR(100) NOT NULL DEFAULT 'Generale',
            tier VARCHAR(60) NOT NULL DEFAULT '',
            name VARCHAR(160) NOT NULL,
            description TEXT NULL,
            image_url VARCHAR(500) NULL,
            duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
            buffer_min SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            price_max DECIMAL(10,2) NULL DEFAULT NULL,
            price_per_gram DECIMAL(10,2) NULL DEFAULT NULL,
            is_featured TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_active_sort (is_active, sort_order),
            KEY idx_featured_sort (is_featured, sort_order),
            KEY idx_category (category)
        ) {$charsetCollate};";

        $sqlSchedules = "CREATE TABLE {$p}cba_staff_schedules (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            staff_user_id BIGINT UNSIGNED NOT NULL,
            day_of_week TINYINT UNSIGNED NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            break_start TIME NULL,
            break_end TIME NULL,
            is_working TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_staff_day (staff_user_id, day_of_week)
        ) {$charsetCollate};";

        $sqlExceptions = "CREATE TABLE {$p}cba_staff_exceptions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            staff_user_id BIGINT UNSIGNED NOT NULL,
            date_from DATETIME NOT NULL,
            date_to DATETIME NOT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'holiday',
            note VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_staff_dates (staff_user_id, date_from, date_to)
        ) {$charsetCollate};";

        $sqlBookings = "CREATE TABLE {$p}cba_bookings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            booking_code VARCHAR(32) NULL,
            client_id BIGINT UNSIGNED NOT NULL,
            staff_id BIGINT UNSIGNED NOT NULL,
            service_id BIGINT UNSIGNED NOT NULL,
            booking_date DATE NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            status VARCHAR(25) NOT NULL DEFAULT 'confirmed',
            client_note TEXT NULL,
            staff_note TEXT NULL,
            reminder_sent_at DATETIME NULL,
            reschedule_status VARCHAR(20) NULL,
            requested_date DATE NULL,
            requested_time TIME NULL,
            requested_note TEXT NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_booking_code (booking_code),
            KEY idx_staff_date_status (staff_id, booking_date, status),
            KEY idx_client_date (client_id, booking_date),
            KEY idx_date_status (booking_date, status)
        ) {$charsetCollate};";

        $sqlNotes = "CREATE TABLE {$p}cba_client_notes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            client_id BIGINT UNSIGNED NOT NULL,
            author_staff_id BIGINT UNSIGNED NOT NULL,
            booking_id BIGINT UNSIGNED NULL,
            tag VARCHAR(50) NOT NULL DEFAULT 'generale',
            content TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_client_created (client_id, created_at)
        ) {$charsetCollate};";

        $sqlPushSubs = "CREATE TABLE {$p}cba_push_subscriptions (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            endpoint TEXT NOT NULL,
            endpoint_hash CHAR(64) NOT NULL,
            p256dh VARCHAR(255) NOT NULL,
            auth VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_endpoint_hash (endpoint_hash),
            KEY idx_user_id (user_id)
        ) {$charsetCollate};";

        dbDelta($sqlServices);
        dbDelta($sqlSchedules);
        dbDelta($sqlExceptions);
        dbDelta($sqlBookings);
        dbDelta($sqlNotes);
        dbDelta($sqlPushSubs);

        // Backfill ID univoci per appuntamenti e clienti esistenti
        $wpdb->query(
            "UPDATE {$p}cba_bookings
             SET booking_code = CONCAT('APP-', LPAD(id, 4, '0'))
             WHERE booking_code IS NULL OR booking_code = ''"
        );

        $clients = get_users(['role' => Roles::ROLE_CLIENT, 'fields' => ['ID']]);
        foreach ($clients as $c) {
            $uid = (int) $c->ID;
            if ((string) get_user_meta($uid, 'cba_client_code', true) === '') {
                update_user_meta($uid, 'cba_client_code', sprintf('CLI-%04d', $uid));
            }
        }

        update_option(self::OPTION_KEY, CBA_DB_VERSION, true);
    }
}
