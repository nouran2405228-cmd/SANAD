<?php
declare(strict_types=1);
namespace Sanad\Models;

/**
 * The time slots offered by the patient booking forms (value object).
 * Keeping them here means the form options and the server-side check cannot drift apart.
 */
final class BookingSlots
{
    public const APPOINTMENT = ['09:00', '10:30', '12:00', '14:00', '16:30'];
    public const SERVICE = ['08:30', '10:00', '11:30', '13:00', '15:00'];
}
