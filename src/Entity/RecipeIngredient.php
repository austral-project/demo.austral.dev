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

use App\Repository\RecipeIngredientRepository;
use Austral\EntityBundle\Entity\Entity;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Recipe Ingredient Entity.
 *
 * An ingredient of a recipe in a language.
 *
 * @extends Entity<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_recipe_ingredient')]
#[ORM\Entity(repositoryClass: RecipeIngredientRepository::class)]
class RecipeIngredient extends Entity
{
  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var RecipeTranslate|null
   */
  #[ORM\ManyToOne(targetEntity: RecipeTranslate::class, inversedBy: 'ingredients')]
  #[ORM\JoinColumn(name: 'recipe_translate_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected ?RecipeTranslate $translate = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'name', type: 'string', length: 255, nullable: false)]
  protected ?string $name = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'quantity', type: 'decimal', precision: 8, scale: 2, nullable: true)]
  protected ?string $quantity = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'unit', type: 'string', length: 50, nullable: true)]
  protected ?string $unit = null;

  /**
   * @var int
   */
  #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
  protected int $position = 0;

  /**
   * RecipeIngredient constructor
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
    return (string) $this->getName();
  }

  /**
   * __clone
   * A copy is another ingredient.
   */
  public function __clone()
  {
    $this->id = Uuid::uuid4()->toString();
  }

  /**
   * getTranslate
   *
   * @return RecipeTranslate|null
   */
  public function getTranslate(): ?RecipeTranslate
  {
    return $this->translate;
  }

  /**
   * setTranslate
   *
   * @param RecipeTranslate|null $translate
   *
   * @return $this
   */
  public function setTranslate(?RecipeTranslate $translate): static
  {
    $this->translate = $translate;

    return $this;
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
   * getQuantity
   *
   * @return string|null
   */
  public function getQuantity(): ?string
  {
    return $this->quantity;
  }

  /**
   * setQuantity
   *
   * @param string|null $quantity
   *
   * @return $this
   */
  public function setQuantity(?string $quantity): static
  {
    $this->quantity = $quantity;

    return $this;
  }

  /**
   * getUnit
   *
   * @return string|null
   */
  public function getUnit(): ?string
  {
    return $this->unit;
  }

  /**
   * setUnit
   *
   * @param string|null $unit
   *
   * @return $this
   */
  public function setUnit(?string $unit): static
  {
    $this->unit = $unit;

    return $this;
  }

  /**
   * getAmount
   * The quantity without the zeros at the end of the decimals, with the decimal point.
   *
   * @return float|null
   */
  public function getAmount(): ?float
  {
    return null !== $this->quantity ? (float) $this->quantity : null;
  }

  /**
   * getLine
   *
   * @return string quantity, unit and name
   */
  public function getLine(): string
  {
    return implode(' ', array_filter([(string) $this->getAmount(), $this->unit, $this->name], static fn (?string $part): bool => null !== $part && '' !== $part));
  }

  /**
   * getPosition
   *
   * @return int
   */
  public function getPosition(): int
  {
    return $this->position;
  }

  /**
   * setPosition
   *
   * @param int $position
   *
   * @return $this
   */
  public function setPosition(int $position): static
  {
    $this->position = $position;

    return $this;
  }
}
