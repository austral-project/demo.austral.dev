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

use App\Entity\Traits\TranslateTrait;
use App\Repository\TagRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Tag Entity.
 *
 * A tag of recipes, with its color.
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_tag')]
#[ORM\Entity(repositoryClass: TagRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: TagTranslate::class)]
class Tag extends Entity implements TranslateMasterInterface, TrashableInterface
{
  use TranslateTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var string|null #RRGGBB
   */
  #[ORM\Column(name: 'color', type: 'string', length: 7, nullable: true)]
  protected ?string $color = null;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: TagTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Tag constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->translates = new ArrayCollection();
  }

  /**
   * __toString
   *
   * @return string
   */
  public function __toString(): string
  {
    return (string) $this->getName();
  }

  /**
   * getTranslateClassname
   *
   * @return class-string<TagTranslate>
   */
  public function getTranslateClassname(): string
  {
    return TagTranslate::class;
  }

  /**
   * getName
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getName(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof TagTranslate ? $translate->getName() : null;
  }

  /**
   * setName
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): static
  {
    $translate = $this->getTranslateForWrite('name');
    \assert($translate instanceof TagTranslate);
    $translate->setName($name);

    return $this;
  }

  /**
   * getColor
   *
   * @return string|null
   */
  public function getColor(): ?string
  {
    return $this->color;
  }

  /**
   * setColor
   *
   * @param string|null $color
   *
   * @return $this
   */
  public function setColor(?string $color): static
  {
    $this->color = $color;

    return $this;
  }
}
