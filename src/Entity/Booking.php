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

namespace App\Entity;

use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use App\Validator\BookingRules;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Booking Entity.
 *
 * The seats booked by a visitor in a session, saved by BookingManager. No personal data but a first name.
 *
 * @extends Entity<Booking>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_booking')]
#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[BookingRules]
class Booking extends Entity
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var WorkshopSession|null
   */
  #[ORM\ManyToOne(targetEntity: WorkshopSession::class, inversedBy: 'bookings')]
  #[ORM\JoinColumn(name: 'session_id', referencedColumnName: 'id', nullable: false)]
  protected ?WorkshopSession $session = null;

  /**
   * @var string|null given by BookingManager when the booking is saved
   */
  #[ORM\Column(name: 'reference', type: 'string', length: 16, unique: true, nullable: false)]
  protected ?string $reference = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'firstname', type: 'string', length: 100, nullable: false)]
  protected ?string $firstname = null;

  /**
   * @var int
   */
  #[ORM\Column(name: 'seats', type: 'integer', nullable: false)]
  protected int $seats = 1;

  /**
   * @var BookingStatus
   */
  #[ORM\Column(name: 'status', type: 'string', length: 16, enumType: BookingStatus::class, nullable: false)]
  protected BookingStatus $status = BookingStatus::Pending;

  /**
   * Booking constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * __toString
   *
   * @return string
   */
  public function __toString(): string
  {
    return trim("{$this->reference} {$this->firstname}");
  }

  /**
   * getSession
   *
   * @return WorkshopSession|null
   */
  public function getSession(): ?WorkshopSession
  {
    return $this->session;
  }

  /**
   * setSession
   *
   * @param WorkshopSession|null $session
   *
   * @return $this
   */
  public function setSession(?WorkshopSession $session): static
  {
    $this->session = $session;

    return $this;
  }

  /**
   * getReference
   *
   * @return string|null
   */
  public function getReference(): ?string
  {
    return $this->reference;
  }

  /**
   * setReference
   *
   * @param string|null $reference
   *
   * @return $this
   */
  public function setReference(?string $reference): static
  {
    $this->reference = $reference;

    return $this;
  }

  /**
   * getFirstname
   *
   * @return string|null
   */
  public function getFirstname(): ?string
  {
    return $this->firstname;
  }

  /**
   * setFirstname
   *
   * @param string|null $firstname
   *
   * @return $this
   */
  public function setFirstname(?string $firstname): static
  {
    $this->firstname = $firstname;

    return $this;
  }

  /**
   * getSeats
   *
   * @return int
   */
  public function getSeats(): int
  {
    return $this->seats;
  }

  /**
   * setSeats
   *
   * @param int $seats
   *
   * @return $this
   */
  public function setSeats(int $seats): static
  {
    $this->seats = $seats;

    return $this;
  }

  /**
   * getStatus
   *
   * @return BookingStatus
   */
  public function getStatus(): BookingStatus
  {
    return $this->status;
  }

  /**
   * setStatus
   *
   * @param BookingStatus $status
   *
   * @return $this
   */
  public function setStatus(BookingStatus $status): static
  {
    $this->status = $status;

    return $this;
  }
}
