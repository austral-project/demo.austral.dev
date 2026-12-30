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

use App\Entity\Interfaces\PublishedInterface;
use App\Entity\Interfaces\SortedInterface;
use App\Entity\Traits\ColorTrait;
use App\Entity\Traits\ImageTrait;
use App\Entity\Traits\PublishedChefTrait;
use App\Entity\Traits\SortedTranslateTrait;
use App\Entity\Traits\WebsitePageTrait;
use App\Enum\SessionStatus;
use App\Repository\WorkshopRepository;
use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\WebsiteBundle\Entity\Interfaces\WebsitePageParentInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Clock\Clock;

/**
 * Workshop Entity.
 *
 * A cooking workshop: its dates are its sessions, deleted with it.
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 * @implements CropperInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_workshop')]
#[ORM\Entity(repositoryClass: WorkshopRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: WorkshopTranslate::class)]
#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
#[ContentBlockTarget(label: 'pages.names.workshopsWorkshops.singular', orderBy: 'position', enabledProperty: 'isPublished')]
#[JsonLd('FoodEvent', [
  'startDate' => '%object.nextSession.startAt%',
  'endDate' => '%object.nextSession.endAt%',
  'description' => '%object.summary%',
  'image' => '%object.image%',
  'eventStatus' => 'https://schema.org/EventScheduled',
  'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
  'location.name' => '%site.name%',
  'offers.price' => '%object.price%',
  'offers.priceCurrency' => 'EUR',
  'offers.url' => '%page.url%',
  'organizer' => '%site.name%',
  'performer' => '%object.publishedChef.name%',
])]
#[JsonLd('breadcrumb_list')]
class Workshop extends Entity implements PublishedInterface, FileInterface, CropperInterface, SortedInterface, TrashableInterface, UrlParameterAwareInterface, WebsitePageParentInterface
{
  use SortedTranslateTrait;

  use ImageTrait;

  use ColorTrait;

  use PublishedChefTrait;

  use WebsitePageTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var Chef|null
   */
  #[ORM\ManyToOne(targetEntity: Chef::class)]
  #[ORM\JoinColumn(name: 'chef_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Chef $chef = null;

  /**
   * @var Collection<int, Recipe> cooked in the workshop
   */
  #[ORM\ManyToMany(targetEntity: Recipe::class)]
  #[ORM\JoinTable(name: 'app_workshop_recipe')]
  #[ORM\JoinColumn(name: 'workshop_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  #[ORM\InverseJoinColumn(name: 'recipe_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  protected Collection $recipes;

  /**
   * @var Collection<int, WorkshopSession>
   */
  #[ORM\OneToMany(targetEntity: WorkshopSession::class, mappedBy: 'workshop')]
  #[ORM\OrderBy(['startAt' => 'ASC'])]
  protected Collection $sessions;

  /**
   * @var string by seat
   */
  #[ORM\Column(name: 'price', type: 'decimal', precision: 8, scale: 2, nullable: false)]
  protected string $price = '0.00';

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_published', type: 'boolean', nullable: false)]
  protected bool $isPublished = false;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: WorkshopTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Workshop constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->recipes = new ArrayCollection();
    $this->sessions = new ArrayCollection();
    $this->translates = new ArrayCollection();
  }

  /**
   * __toString
   *
   * @return string
   */
  public function __toString(): string
  {
    return (string) $this->getTitle();
  }

  /**
   * getTemplate
   *
   * @return string name of the template of its page (austral_website.templates)
   */
  public function getTemplate(): string
  {
    return 'workshop';
  }

  /**
   * getTranslateClassname
   *
   * @return class-string<WorkshopTranslate>
   */
  public function getTranslateClassname(): string
  {
    return WorkshopTranslate::class;
  }

  /**
   * getTitle
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getTitle(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof WorkshopTranslate ? $translate->getTitle() : null;
  }

  /**
   * setTitle
   *
   * @param string|null $title
   *
   * @return $this
   */
  public function setTitle(?string $title): static
  {
    $translate = $this->getTranslateForWrite('title');
    \assert($translate instanceof WorkshopTranslate);
    $translate->setTitle($title);

    return $this;
  }

  /**
   * getSummary
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getSummary(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof WorkshopTranslate ? $translate->getSummary() : null;
  }

  /**
   * setSummary
   *
   * @param string|null $summary
   *
   * @return $this
   */
  public function setSummary(?string $summary): static
  {
    $translate = $this->getTranslateForWrite('summary');
    \assert($translate instanceof WorkshopTranslate);
    $translate->setSummary($summary);

    return $this;
  }

  /**
   * getContent
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getContent(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof WorkshopTranslate ? $translate->getContent() : null;
  }

  /**
   * setContent
   *
   * @param string|null $content
   *
   * @return $this
   */
  public function setContent(?string $content): static
  {
    $translate = $this->getTranslateForWrite('content');
    \assert($translate instanceof WorkshopTranslate);
    $translate->setContent($content);

    return $this;
  }

  /**
   * getImageAlt
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getImageAlt(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof WorkshopTranslate ? $translate->getImageAlt() : null;
  }

  /**
   * setImageAlt
   *
   * @param string|null $imageAlt
   *
   * @return $this
   */
  public function setImageAlt(?string $imageAlt): static
  {
    $translate = $this->getTranslateForWrite('imageAlt');
    \assert($translate instanceof WorkshopTranslate);
    $translate->setImageAlt($imageAlt);

    return $this;
  }

  /**
   * getChef
   *
   * @return Chef|null
   */
  public function getChef(): ?Chef
  {
    return $this->chef;
  }

  /**
   * setChef
   *
   * @param Chef|null $chef
   *
   * @return $this
   */
  public function setChef(?Chef $chef): static
  {
    $this->chef = $chef;

    return $this;
  }

  /**
   * getRecipes
   *
   * @return Collection<int, Recipe>
   */
  public function getRecipes(): Collection
  {
    return $this->recipes;
  }

  /**
   * addRecipe
   *
   * @param Recipe $recipe
   *
   * @return $this
   */
  public function addRecipe(Recipe $recipe): static
  {
    if (!$this->recipes->contains($recipe))
    {
      $this->recipes->add($recipe);
    }

    return $this;
  }

  /**
   * removeRecipe
   *
   * @param Recipe $recipe
   *
   * @return $this
   */
  public function removeRecipe(Recipe $recipe): static
  {
    $this->recipes->removeElement($recipe);

    return $this;
  }

  /**
   * getSessions
   *
   * @return Collection<int, WorkshopSession>
   */
  public function getSessions(): Collection
  {
    return $this->sessions;
  }

  /**
   * getUpcomingSessions
   *
   * @return list<WorkshopSession> open and not started, the full ones too, by date
   */
  public function getUpcomingSessions(): array
  {
    $now = Clock::get()->now();

    return array_values($this->sessions->filter(static fn (WorkshopSession $session): bool => SessionStatus::Open === $session->getStatus() && !$session->isPast($now))->toArray());
  }

  /**
   * getNextSession
   *
   * @return WorkshopSession|null
   */
  public function getNextSession(): ?WorkshopSession
  {
    return $this->getUpcomingSessions()[0] ?? null;
  }

  /**
   * getPrice
   *
   * @return string
   */
  public function getPrice(): string
  {
    return $this->price;
  }

  /**
   * setPrice
   *
   * @param string $price
   *
   * @return $this
   */
  public function setPrice(string $price): static
  {
    $this->price = $price;

    return $this;
  }

  /**
   * getIsPublished
   *
   * @return bool
   */
  public function getIsPublished(): bool
  {
    return $this->isPublished;
  }

  /**
   * setIsPublished
   *
   * @param bool $isPublished
   *
   * @return $this
   */
  public function setIsPublished(bool $isPublished): static
  {
    $this->isPublished = $isPublished;

    return $this;
  }
}
