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

namespace App\Exception;

/**
 * Booking Refused Exception.
 *
 * A booking, or the capacity of a session, refused by the rules of BookingManager. The reason is a translation key (domain
 * austral) with its parameters, for the user; the message of the exception is for the developer.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingRefusedException extends \RuntimeException
{
  public const string REASON_SEATS = 'bookings.refused.seats';
  public const string REASON_CANCELLED = 'bookings.refused.cancelled';
  public const string REASON_PAST = 'bookings.refused.past';
  public const string REASON_FULL = 'bookings.refused.full';
  public const string REASON_DELETED = 'bookings.refused.deleted';
  public const string REASON_CHANGED = 'bookings.refused.changed';
  public const string REASON_CAPACITY = 'bookings.refused.capacity';

  /**
   * BookingRefusedException constructor
   *
   * @param string             $message
   * @param string             $reason     Translation key, domain austral
   * @param array<string, int> $parameters
   * @param \Throwable|null    $previous
   */
  public function __construct(
    string $message,
    private readonly string $reason,
    private readonly array $parameters = [],
    ?\Throwable $previous = null,
  ) {
    parent::__construct($message, 0, $previous);
  }

  /**
   * getReason
   *
   * @return string
   */
  public function getReason(): string
  {
    return $this->reason;
  }

  /**
   * getParameters
   *
   * @return array<string, int>
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }
}
