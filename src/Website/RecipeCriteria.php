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

namespace App\Website;

use App\Entity\Category;
use App\Enum\RecipeLevel;
use Austral\ToolsBundle\AustralTools;
use Symfony\Component\HttpFoundation\Request;

/**
 * Recipe Criteria.
 *
 * The filters of the list of the recipes, read in the address of the page. A category is written as its name in the language of the
 * page; an unknown value is no filter.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RecipeCriteria
{
  /**
   * Longest text searched.
   */
  private const int SEARCH_MAX_LENGTH = 100;

  /**
   * Recipes by page.
   */
  private const int PER_PAGE = 12;

  /**
   * Last page: beyond, the number of recipes would not be an integer.
   */
  private const int PAGE_MAX = 1000;

  /**
   * RecipeCriteria constructor
   *
   * @param string           $search
   * @param Category|null    $category
   * @param RecipeLevel|null $level
   * @param int              $page     the list shows the recipes of the pages before too
   */
  public function __construct(
    public string $search = '',
    public ?Category $category = null,
    public ?RecipeLevel $level = null,
    public int $page = 1,
  ) {
  }

  /**
   * fromRequest
   *
   * @param Request|null   $request
   * @param list<Category> $categories
   *
   * @return self
   */
  public static function fromRequest(?Request $request, array $categories): self
  {
    $query = $request?->query->all() ?? [];
    $text = static fn (string $name): string => \is_string($query[$name] ?? null) ? trim($query[$name]) : '';

    return new self(
      mb_substr($text('search'), 0, self::SEARCH_MAX_LENGTH),
      array_find($categories, static fn (Category $category): bool => self::slug($category) === $text('category')),
      RecipeLevel::tryFrom($text('level')),
      ctype_digit($text('page')) ? max(1, min(self::PAGE_MAX, (int) $text('page'))) : 1,
    );
  }

  /**
   * slug
   *
   * @param Category $category
   *
   * @return string
   */
  public static function slug(Category $category): string
  {
    return AustralTools::slugger((string) $category, true, true);
  }

  /**
   * getLimit
   *
   * @return int number of recipes shown
   */
  public function getLimit(): int
  {
    return self::PER_PAGE * $this->page;
  }

  /**
   * parameters
   * The parameters of the address of the list, with other filters: they start again from the first page.
   *
   * @param array{category?: Category|null, level?: RecipeLevel|null, page?: int} $changes
   *
   * @return array<string, string>
   */
  public function parameters(array $changes = []): array
  {
    $category = \array_key_exists('category', $changes) ? $changes['category'] : $this->category;
    $level = \array_key_exists('level', $changes) ? $changes['level'] : $this->level;

    return array_filter([
      'search' => $this->search,
      'category' => null !== $category ? self::slug($category) : '',
      'level' => $level->value ?? '',
      'page' => (string) ($changes['page'] ?? ''),
    ], static fn (string $value): bool => '' !== $value);
  }
}
