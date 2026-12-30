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

use App\Entity\Interfaces\SortedInterface;
use App\Entity\Traits\ColorTrait;
use App\Entity\Traits\SortedTranslateTrait;
use App\Repository\ChefRepository;
use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Attribute as AustralFile;
use Austral\EntityFileBundle\Entity\Traits\EntityFileTrait;
use Austral\EntityTranslateBundle\Attribute\Translate;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Chef Entity.
 *
 * A chef of the cooking house: the recipes and the workshops stay without chef when he is deleted.
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 * @implements FileInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_chef')]
#[ORM\Entity(repositoryClass: ChefRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: ChefTranslate::class)]
#[ContentBlockTarget(label: 'pages.names.cookingChefs.singular', link: false, orderBy: 'position', enabledProperty: 'isPublished')]
class Chef extends Entity implements TranslateMasterInterface, FileInterface, SortedInterface, TrashableInterface
{
  use SortedTranslateTrait;

  /** @use EntityFileTrait<object> */
  use EntityFileTrait;

  use ColorTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[AustralFile\UploadParameters(configName: 'default_image', sizeMax: '2M')]
  #[ORM\Column(name: 'image', type: 'string', length: 255, nullable: true)]
  protected ?string $image = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_published', type: 'boolean', nullable: false)]
  protected bool $isPublished = false;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: ChefTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Chef constructor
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
   * @return class-string<ChefTranslate>
   */
  public function getTranslateClassname(): string
  {
    return ChefTranslate::class;
  }

  /**
   * getName
   *
   * @return string|null
   */
  public function getName(): ?string
  {
    return $this->name;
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
    $this->name = $name;

    return $this;
  }

  /**
   * getImage
   *
   * @return string|null
   */
  public function getImage(): ?string
  {
    return $this->image;
  }

  /**
   * setImage
   *
   * @param string|null $image
   *
   * @return $this
   */
  public function setImage(?string $image): static
  {
    $this->image = $image;

    return $this;
  }

  /**
   * getShort
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getShort(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof ChefTranslate ? $translate->getShort() : null;
  }

  /**
   * setShort
   *
   * @param string|null $short
   *
   * @return $this
   */
  public function setShort(?string $short): static
  {
    $translate = $this->getTranslateForWrite('short');
    \assert($translate instanceof ChefTranslate);
    $translate->setShort($short);

    return $this;
  }

  /**
   * getBiography
   * In the current language, in the referent one without translation.
   *
   * @return string|null
   */
  public function getBiography(): ?string
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof ChefTranslate ? $translate->getBiography() : null;
  }

  /**
   * setBiography
   *
   * @param string|null $biography
   *
   * @return $this
   */
  public function setBiography(?string $biography): static
  {
    $translate = $this->getTranslateForWrite('biography');
    \assert($translate instanceof ChefTranslate);
    $translate->setBiography($biography);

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
