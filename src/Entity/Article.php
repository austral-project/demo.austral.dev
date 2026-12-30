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
use App\Entity\Traits\ColorTrait;
use App\Entity\Traits\ImageTrait;
use App\Entity\Traits\PublishedChefTrait;
use App\Entity\Traits\TranslateTrait;
use App\Entity\Traits\WebsitePageTrait;
use App\Repository\ArticleRepository;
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

/**
 * Article Entity.
 *
 * An article of the magazine: its content is made of blocks, in its translations.
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 * @implements CropperInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_article')]
#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: ArticleTranslate::class)]
#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
#[ContentBlockTarget(label: 'pages.names.magazineArticles.singular', orderBy: 'publishedAt', orderType: 'DESC', enabledProperty: 'isPublished')]
#[JsonLd('Article', [
  'description' => '%object.summary%',
  'image' => '%object.image%',
  'datePublished' => '%object.publishedAt%',
  'dateModified' => '%object.updated%',
  'author' => '%object.publishedChef.name%',
])]
#[JsonLd('breadcrumb_list')]
class Article extends Entity implements PublishedInterface, FileInterface, CropperInterface, TrashableInterface, UrlParameterAwareInterface, WebsitePageParentInterface
{
  use TranslateTrait;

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
   * @var Chef|null the author
   */
  #[ORM\ManyToOne(targetEntity: Chef::class)]
  #[ORM\JoinColumn(name: 'chef_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Chef $chef = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_published', type: 'boolean', nullable: false)]
  protected bool $isPublished = false;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'published_at', type: 'datetime_immutable', nullable: true)]
  protected ?\DateTimeImmutable $publishedAt = null;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: ArticleTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Article constructor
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
    return (string) $this->getTitle();
  }

  /**
   * getTemplate
   *
   * @return string name of the template of its page (austral_website.templates)
   */
  public function getTemplate(): string
  {
    return 'article';
  }

  /**
   * getTranslateClassname
   *
   * @return class-string<ArticleTranslate>
   */
  public function getTranslateClassname(): string
  {
    return ArticleTranslate::class;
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

    return $translate instanceof ArticleTranslate ? $translate->getTitle() : null;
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
    \assert($translate instanceof ArticleTranslate);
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

    return $translate instanceof ArticleTranslate ? $translate->getSummary() : null;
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
    \assert($translate instanceof ArticleTranslate);
    $translate->setSummary($summary);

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

    return $translate instanceof ArticleTranslate ? $translate->getImageAlt() : null;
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
    \assert($translate instanceof ArticleTranslate);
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

  /**
   * getPublishedAt
   *
   * @return \DateTimeImmutable|null
   */
  public function getPublishedAt(): ?\DateTimeImmutable
  {
    return $this->publishedAt;
  }

  /**
   * setPublishedAt
   *
   * @param \DateTimeImmutable|null $publishedAt
   *
   * @return $this
   */
  public function setPublishedAt(?\DateTimeImmutable $publishedAt): static
  {
    $this->publishedAt = $publishedAt;

    return $this;
  }
}
