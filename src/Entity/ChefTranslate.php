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

use App\Repository\ChefTranslateRepository;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Chef Translate Entity.
 *
 * The biography of a chef in a language.
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_chef_translate')]
#[ORM\UniqueConstraint(name: 'app_chef_translate_language', columns: ['master_id', 'language'])]
#[ORM\Entity(repositoryClass: ChefTranslateRepository::class)]
class ChefTranslate extends Entity implements TranslateChildInterface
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
  #[ORM\ManyToOne(targetEntity: Chef::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected TranslateMasterInterface $master;

  /**
   * @var string|null the chef in a sentence
   */
  #[ORM\Column(name: 'short', type: 'string', length: 255, nullable: true)]
  protected ?string $short = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'biography', type: 'text', nullable: true)]
  protected ?string $biography = null;

  /**
   * ChefTranslate constructor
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
    return $this->id;
  }

  /**
   * getShort
   *
   * @return string|null
   */
  public function getShort(): ?string
  {
    return $this->short;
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
    $this->short = $short;

    return $this;
  }

  /**
   * getBiography
   *
   * @return string|null
   */
  public function getBiography(): ?string
  {
    return $this->biography;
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
    $this->biography = $biography;

    return $this;
  }
}
