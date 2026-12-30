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

use App\Repository\CategoryTranslateRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Category Translate Entity.
 *
 * The name of a category in a language.
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_category_translate')]
#[ORM\UniqueConstraint(name: 'app_category_translate_language', columns: ['master_id', 'language'])]
#[ORM\Entity(repositoryClass: CategoryTranslateRepository::class)]
class CategoryTranslate extends Entity implements TranslateChildInterface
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
  #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * CategoryTranslate constructor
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
    return (string) $this->name;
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
}
