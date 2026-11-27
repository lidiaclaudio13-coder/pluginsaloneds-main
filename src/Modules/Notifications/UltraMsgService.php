<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Notifications;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Proxy retro-compatibile verso WhatsAppService.
 */
final class UltraMsgService
{
    public static function init(): void
    {
        WhatsAppService::init();
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyTeamNewBooking(array $booking): void
    {
        WhatsAppService::notifyTeamNewBooking($booking);
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyClientStatusChanged(array $booking, string $oldStatus, string $newStatus): void
    {
        WhatsAppService::notifyClientStatusChanged($booking, $oldStatus, $newStatus);
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $changes
     */
    public static function notifyClientBookingUpdated(array $booking, array $changes = []): void
    {
        WhatsAppService::notifyClientBookingUpdated($booking, $changes);
    }
}
