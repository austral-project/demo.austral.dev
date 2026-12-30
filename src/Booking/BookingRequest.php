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

namespace App\Booking;

use App\Entity\WorkshopSession;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Booking Request.
 *
 * What a visitor writes in the booking form of a workshop. The rules of the bookings are those of BookingManager.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingRequest
{
  public const int FIRSTNAME_MAX_LENGTH = 40;

  /**
   * Seats proposed at first, when they are left.
   */
  private const int SEATS = 2;

  /**
   * @var WorkshopSession|null
   */
  #[Assert\NotNull(message: 'website.booking.errors.session')]
  public ?WorkshopSession $session = null;

  /**
   * @var int|null
   */
  #[Assert\NotNull(message: 'website.booking.errors.seats')]
  #[Assert\Positive(message: 'bookings.refused.seats')]
  public ?int $seats = null;

  /**
   * @var string|null
   */
  #[Assert\NotBlank(message: 'website.booking.errors.firstname')]
  #[Assert\Length(max: self::FIRSTNAME_MAX_LENGTH, maxMessage: 'website.booking.errors.firstname_length')]
  public ?string $firstname = null;

  /**
   * BookingRequest constructor
   * On the first session that has seats left.
   *
   * @param list<WorkshopSession> $sessions
   */
  public function __construct(array $sessions)
  {
    $this->session = array_find($sessions, static fn (WorkshopSession $session): bool => !$session->isFull());
    $this->seats = max(1, min(self::SEATS, $this->session?->getSeatsLeft() ?? 1));
  }
}
