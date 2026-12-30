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
use App\Entity\Traits\SortedTranslateTrait;
use App\Repository\CategoryRepository;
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
 * Category Entity.
 *
 * A category of recipes. Its recipes stay without category when it is deleted.
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_category')]
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: CategoryTranslate::class)]
class Category extends Entity implements TranslateMasterInterface, SortedInterface, TrashableInterface
{
  use SortedTranslateTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: CategoryTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Category constructor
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
   * @return class-string<CategoryTranslate>
   */
  public function getTranslateClassname(): string
  {
    return CategoryTranslate::class;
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

    return $translate instanceof CategoryTranslate ? $translate->getName() : null;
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
    \assert($translate instanceof CategoryTranslate);
    $translate->setName($name);

    return $this;
  }
}
