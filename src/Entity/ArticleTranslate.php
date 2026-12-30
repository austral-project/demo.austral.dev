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

use App\Repository\ArticleTranslateRepository;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Uuid;

/**
 * Article Translate Entity.
 *
 * The texts and the blocks of content of an article in a language.
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_article_translate')]
#[ORM\UniqueConstraint(name: 'app_article_translate_language', columns: ['master_id', 'language'])]
#[ORM\Entity(repositoryClass: ArticleTranslateRepository::class)]
class ArticleTranslate extends Entity implements TranslateChildInterface, ComponentsInterface
{
  /** @use EntityTranslateChildTrait<object> */
  use EntityTranslateChildTrait;

  use EntityComponentsTrait;

  /**
   * @var string
   */
  #[ORM\Id]
  #[ORM\Column(name: 'id', type: 'string', length: 40)]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: Article::class, inversedBy: 'translates')]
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
  #[ORM\Column(name: 'image_alt', type: 'string', length: 255, nullable: true)]
  protected ?string $imageAlt = null;

  /**
   * ArticleTranslate constructor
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
