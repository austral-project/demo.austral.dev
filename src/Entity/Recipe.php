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
use App\Enum\RecipeLevel;
use App\Repository\RecipeRepository;
use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\File\CropperInterface;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityFileBundle\Attribute as AustralFile;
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
 * Recipe Entity.
 *
 * A recipe of the cooking house: its texts and its ingredients are in its translations, one list of ingredients by
 * language.
 *
 * @extends Entity<object>
 *
 * @implements FileInterface<object>
 * @implements CropperInterface<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'app_recipe')]
#[ORM\Entity(repositoryClass: RecipeRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[Translate(relationClass: RecipeTranslate::class)]
#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
#[ContentBlockTarget(label: 'pages.names.cookingRecipes.singular', orderBy: 'position', enabledProperty: 'isPublished')]
#[JsonLd('Recipe', [
  'description' => '%object.summary%',
  'image' => '%object.image%',
  'author' => '%object.publishedChef.name%',
  'datePublished' => '%object.publishedAt%',
  'totalTime' => '%object.isoDuration%',
  'recipeYield' => '%object.servings%',
  'recipeCategory' => '%object.category.name%',
  'recipeIngredient' => '%object.ingredientLines%',
])]
#[JsonLd('breadcrumb_list')]
class Recipe extends Entity implements PublishedInterface, FileInterface, CropperInterface, SortedInterface, TrashableInterface, UrlParameterAwareInterface, WebsitePageParentInterface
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
   * @var Category|null
   */
  #[ORM\ManyToOne(targetEntity: Category::class)]
  #[ORM\JoinColumn(name: 'category_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Category $category = null;

  /**
   * @var Chef|null
   */
  #[ORM\ManyToOne(targetEntity: Chef::class)]
  #[ORM\JoinColumn(name: 'chef_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?Chef $chef = null;

  /**
   * @var Collection<int, Tag>
   */
  #[ORM\ManyToMany(targetEntity: Tag::class)]
  #[ORM\JoinTable(name: 'app_recipe_tag')]
  #[ORM\JoinColumn(name: 'recipe_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  #[ORM\InverseJoinColumn(name: 'tag_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
  protected Collection $tags;

  /**
   * @var int
   */
  #[ORM\Column(name: 'servings', type: 'integer', nullable: false)]
  protected int $servings = 4;

  /**
   * @var RecipeLevel
   */
  #[ORM\Column(name: 'level', type: 'string', length: 16, enumType: RecipeLevel::class, nullable: false)]
  protected RecipeLevel $level = RecipeLevel::Easy;

  /**
   * @var int|null in minutes
   */
  #[ORM\Column(name: 'duration', type: 'integer', nullable: true)]
  protected ?int $duration = null;

  /**
   * @var string|null name of the private PDF file
   */
  #[AustralFile\UploadParameters(configName: 'default_file', mimeTypes: ['application/pdf'], sizeMax: '5M', visibility: 'private')]
  #[ORM\Column(name: 'document', type: 'string', length: 255, nullable: true)]
  protected ?string $document = null;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'is_featured', type: 'boolean', nullable: false)]
  protected bool $isFeatured = false;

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
  #[ORM\OneToMany(targetEntity: RecipeTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * Recipe constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::uuid4()->toString();
    $this->tags = new ArrayCollection();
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
    return 'recipe';
  }

  /**
   * getTranslateClassname
   *
   * @return class-string<RecipeTranslate>
   */
  public function getTranslateClassname(): string
  {
    return RecipeTranslate::class;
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

    return $translate instanceof RecipeTranslate ? $translate->getTitle() : null;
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
    \assert($translate instanceof RecipeTranslate);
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

    return $translate instanceof RecipeTranslate ? $translate->getSummary() : null;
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
    \assert($translate instanceof RecipeTranslate);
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

    return $translate instanceof RecipeTranslate ? $translate->getContent() : null;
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
    \assert($translate instanceof RecipeTranslate);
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

    return $translate instanceof RecipeTranslate ? $translate->getImageAlt() : null;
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
    \assert($translate instanceof RecipeTranslate);
    $translate->setImageAlt($imageAlt);

    return $this;
  }

  /**
   * getIngredients
   * In the current language, in the referent one without translation.
   *
   * @return Collection<int, RecipeIngredient>
   */
  public function getIngredients(): Collection
  {
    $translate = $this->getTranslateCurrent() ?? $this->getTranslateReferent();

    return $translate instanceof RecipeTranslate ? $translate->getIngredients() : new ArrayCollection();
  }

  /**
   * getIngredientLines
   *
   * @return string one ingredient by line, for the structured data of the page
   */
  public function getIngredientLines(): string
  {
    return implode("\n", $this->getIngredients()->map(static fn (RecipeIngredient $ingredient): string => $ingredient->getLine())->toArray());
  }

  /**
   * addIngredient
   *
   * @param RecipeIngredient $ingredient
   *
   * @return $this
   */
  public function addIngredient(RecipeIngredient $ingredient): static
  {
    $translate = $this->getTranslateForWrite('ingredients');
    \assert($translate instanceof RecipeTranslate);
    $translate->addIngredient($ingredient);

    return $this;
  }

  /**
   * removeIngredient
   *
   * @param RecipeIngredient $ingredient
   *
   * @return $this
   */
  public function removeIngredient(RecipeIngredient $ingredient): static
  {
    $translate = $this->getTranslateForWrite('ingredients');
    \assert($translate instanceof RecipeTranslate);
    $translate->removeIngredient($ingredient);

    return $this;
  }

  /**
   * getCategory
   *
   * @return Category|null
   */
  public function getCategory(): ?Category
  {
    return $this->category;
  }

  /**
   * setCategory
   *
   * @param Category|null $category
   *
   * @return $this
   */
  public function setCategory(?Category $category): static
  {
    $this->category = $category;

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
   * getTags
   *
   * @return Collection<int, Tag>
   */
  public function getTags(): Collection
  {
    return $this->tags;
  }

  /**
   * addTag
   *
   * @param Tag $tag
   *
   * @return $this
   */
  public function addTag(Tag $tag): static
  {
    if (!$this->tags->contains($tag))
    {
      $this->tags->add($tag);
    }

    return $this;
  }

  /**
   * removeTag
   *
   * @param Tag $tag
   *
   * @return $this
   */
  public function removeTag(Tag $tag): static
  {
    $this->tags->removeElement($tag);

    return $this;
  }

  /**
   * getServings
   *
   * @return int
   */
  public function getServings(): int
  {
    return $this->servings;
  }

  /**
   * setServings
   *
   * @param int $servings
   *
   * @return $this
   */
  public function setServings(int $servings): static
  {
    $this->servings = $servings;

    return $this;
  }

  /**
   * getLevel
   *
   * @return RecipeLevel
   */
  public function getLevel(): RecipeLevel
  {
    return $this->level;
  }

  /**
   * setLevel
   *
   * @param RecipeLevel $level
   *
   * @return $this
   */
  public function setLevel(RecipeLevel $level): static
  {
    $this->level = $level;

    return $this;
  }

  /**
   * getDuration
   *
   * @return int|null
   */
  public function getDuration(): ?int
  {
    return $this->duration;
  }

  /**
   * setDuration
   *
   * @param int|null $duration
   *
   * @return $this
   */
  public function setDuration(?int $duration): static
  {
    $this->duration = $duration;

    return $this;
  }

  /**
   * getIsoDuration
   *
   * @return string|null duration in ISO 8601, for the structured data of the page
   */
  public function getIsoDuration(): ?string
  {
    return null !== $this->duration ? "PT{$this->duration}M" : null;
  }

  /**
   * getDocument
   *
   * @return string|null
   */
  public function getDocument(): ?string
  {
    return $this->document;
  }

  /**
   * setDocument
   *
   * @param string|null $document
   *
   * @return $this
   */
  public function setDocument(?string $document): static
  {
    $this->document = $document;

    return $this;
  }

  /**
   * getIsFeatured
   *
   * @return bool
   */
  public function getIsFeatured(): bool
  {
    return $this->isFeatured;
  }

  /**
   * setIsFeatured
   *
   * @param bool $isFeatured
   *
   * @return $this
   */
  public function setIsFeatured(bool $isFeatured): static
  {
    $this->isFeatured = $isFeatured;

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
