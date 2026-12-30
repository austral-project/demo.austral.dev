<?php

/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace App\Enum;

/**
 * Booking Status.
 *
 * The status of a booking.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum BookingStatus: string
{
  case Pending = 'pending';
  case Confirmed = 'confirmed';
  case Cancelled = 'cancelled';

  /**
   * label
   *
   * @return string translation key, domain austral
   */
  public function label(): string
  {
    return "choices.booking_status.{$this->value}";
  }

  /**
   * takesSeats
   *
   * @return bool false: the seats are given back to the session
   */
  public function takesSeats(): bool
  {
    return self::Cancelled !== $this;
  }
}
