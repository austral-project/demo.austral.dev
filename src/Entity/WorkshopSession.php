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

use App\Enum\SessionStatus;
use App\Repository\WorkshopSessionRepository;
use App\Validator\BookingRules;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityBundle\Entity\Traits\EntityTimestampableTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Workshop Session Entity.
 *
 * A date of a workshop and its seats. It is not deleted while it has bookings, even cancelled ones.
 *
 * @extends Entity<WorkshopSession>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_workshop_session')]
#[ORM\Entity(repositoryClass: WorkshopSessionRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[BookingRules]
class WorkshopSession extends Entity implements TrashableInterface
{
  use EntityTimestampableTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var Workshop|null
   */
  #[ORM\ManyToOne(targetEntity: Workshop::class, inversedBy: 'sessions')]
  #[ORM\JoinColumn(name: 'workshop_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?Workshop $workshop = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'start_at', type: 'datetime_immutable', nullable: false)]
  protected ?\DateTimeImmutable $startAt = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'end_at', type: 'datetime_immutable', nullable: false)]
  protected ?\DateTimeImmutable $endAt = null;

  /**
   * @var int
   */
  #[ORM\Column(name: 'capacity', type: 'integer', nullable: false)]
  protected int $capacity = 10;

  /**
   * @var SessionStatus
   */
  #[ORM\Column(name: 'status', type: 'string', length: 16, enumType: SessionStatus::class, nullable: false)]
  protected SessionStatus $status = SessionStatus::Open;

  /**
   * @var Collection<int, Booking>
   */
  #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'session')]
  protected Collection $bookings;

  /**
   * WorkshopSession constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->bookings = new ArrayCollection();
  }

  /**
   * __toString
   *
   * @return string
   */
  public function __toString(): string
  {
    return trim("{$this->workshop} - {$this->startAt?->format('d/m/Y H:i')}", ' -');
  }

  /**
   * getWorkshop
   *
   * @return Workshop|null
   */
  public function getWorkshop(): ?Workshop
  {
    return $this->workshop;
  }

  /**
   * setWorkshop
   *
   * @param Workshop|null $workshop
   *
   * @return $this
   */
  public function setWorkshop(?Workshop $workshop): static
  {
    $this->workshop = $workshop;

    return $this;
  }

  /**
   * getStartAt
   *
   * @return \DateTimeImmutable|null
   */
  public function getStartAt(): ?\DateTimeImmutable
  {
    return $this->startAt;
  }

  /**
   * setStartAt
   *
   * @param \DateTimeImmutable|null $startAt
   *
   * @return $this
   */
  public function setStartAt(?\DateTimeImmutable $startAt): static
  {
    $this->startAt = $startAt;

    return $this;
  }

  /**
   * getEndAt
   *
   * @return \DateTimeImmutable|null
   */
  public function getEndAt(): ?\DateTimeImmutable
  {
    return $this->endAt;
  }

  /**
   * setEndAt
   *
   * @param \DateTimeImmutable|null $endAt
   *
   * @return $this
   */
  public function setEndAt(?\DateTimeImmutable $endAt): static
  {
    $this->endAt = $endAt;

    return $this;
  }

  /**
   * getCapacity
   *
   * @return int
   */
  public function getCapacity(): int
  {
    return $this->capacity;
  }

  /**
   * setCapacity
   *
   * @param int $capacity
   *
   * @return $this
   */
  public function setCapacity(int $capacity): static
  {
    $this->capacity = $capacity;

    return $this;
  }

  /**
   * getStatus
   *
   * @return SessionStatus
   */
  public function getStatus(): SessionStatus
  {
    return $this->status;
  }

  /**
   * setStatus
   *
   * @param SessionStatus $status
   *
   * @return $this
   */
  public function setStatus(SessionStatus $status): static
  {
    $this->status = $status;

    return $this;
  }

  /**
   * getBookings
   *
   * @return Collection<int, Booking>
   */
  public function getBookings(): Collection
  {
    return $this->bookings;
  }

  /**
   * getSeatsTaken
   * The seats of the bookings pending or confirmed. To be shown: BookingManager counts them in the database.
   *
   * @return int
   */
  public function getSeatsTaken(): int
  {
    return array_sum($this->bookings->map(static fn (Booking $booking): int => $booking->getStatus()->takesSeats() ? $booking->getSeats() : 0)->toArray());
  }

  /**
   * getSeatsLeft
   *
   * @return int
   */
  public function getSeatsLeft(): int
  {
    return max(0, $this->capacity - $this->getSeatsTaken());
  }

  /**
   * isFull
   *
   * @return bool
   */
  public function isFull(): bool
  {
    return $this->getSeatsTaken() >= $this->capacity;
  }

  /**
   * isPast
   *
   * @param \DateTimeInterface $now
   *
   * @return bool true once the session has started
   */
  public function isPast(\DateTimeInterface $now): bool
  {
    return null !== $this->startAt && $this->startAt <= $now;
  }
}
