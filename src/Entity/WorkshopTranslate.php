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

use App\Repository\WorkshopTranslateRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Workshop Translate Entity.
 *
 * The texts of a workshop in a language.
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_workshop_translate')]
#[ORM\UniqueConstraint(name: 'app_workshop_translate_language', columns: ['master_id', 'language'])]
#[ORM\Entity(repositoryClass: WorkshopTranslateRepository::class)]
class WorkshopTranslate extends Entity implements TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<object> */
  use EntityTranslateChildTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: Workshop::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'title', type: 'string', length: 255, nullable: false)]
  protected ?string $title = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'summary', type: 'text', nullable: true)]
  protected ?string $summary = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'content', type: 'text', nullable: true)]
  protected ?string $content = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'image_alt', type: 'string', length: 255, nullable: true)]
  protected ?string $imageAlt = null;

  /**
   * WorkshopTranslate constructor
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
    return (string) $this->title;
  }

  /**
   * getTitle
   *
   * @return string|null
   */
  public function getTitle(): ?string
  {
    return $this->title;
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
    $this->title = $title;

    return $this;
  }

  /**
   * getSummary
   *
   * @return string|null
   */
  public function getSummary(): ?string
  {
    return $this->summary;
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
    $this->summary = $summary;

    return $this;
  }

  /**
   * getContent
   *
   * @return string|null
   */
  public function getContent(): ?string
  {
    return $this->content;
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
    $this->content = $content;

    return $this;
  }

  /**
   * getImageAlt
   *
   * @return string|null
   */
  public function getImageAlt(): ?string
  {
    return $this->imageAlt;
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
    $this->imageAlt = $imageAlt;

    return $this;
  }
}
