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

namespace App\Tests\Website;

use App\Enum\RecipeLevel;
use App\Enum\TileColor;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The real contents of the site (content/): complete in the two languages, and what they name exists.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversNothing]
final class ContentTest extends TestCase
{
  /**
   * testTheReferences
   *
   * @return void
   */
  public function testTheReferences(): void
  {
    $files = array_map($this->read(...), ['chefs' => 'chefs', 'recipes' => 'recipes', 'workshops' => 'workshops', 'articles' => 'articles']);
    foreach ($files as $name => $objects)
    {
      foreach ($objects as $key => $values)
      {
        self::assertFileExists(\dirname(__DIR__, 2)."/assets/content/{$values['image']}", "{$name}.{$key}");
        self::assertNotNull(TileColor::tryFrom($values['color']), "{$name}.{$key}");
        self::assertSame(array_keys($values['fr']), array_keys($values['en']), "{$name}.{$key}");
        self::assertArrayHasKey($values['chef'] ?? 'paul', $files['chefs'], "{$name}.{$key}");
        self::assertSame([], array_diff($values['recipes'] ?? [], array_keys($files['recipes'])), "{$name}.{$key}");
      }
    }
    foreach ($files['recipes'] as $key => $recipe)
    {
      self::assertNotNull(RecipeLevel::tryFrom($recipe['level']), $key);
      self::assertArrayHasKey($recipe['category'], $this->read('categories'), $key);
      self::assertSame([], array_diff($recipe['tags'] ?? [], array_keys($this->read('tags'))), $key);
      self::assertSameSize($recipe['fr']['ingredients'], $recipe['en']['ingredients'], $key);
    }
  }

  /**
   * testTheRecipesAreComplete
   * The site announces 42 recipes. The quantities do not depend on the language, nor the number of steps (the lines of the text).
   *
   * @return void
   */
  public function testTheRecipesAreComplete(): void
  {
    $recipes = $this->read('recipes');
    self::assertCount(42, $recipes);
    $this->assertComplete($recipes, ['title', 'summary', 'alt', 'content']);
    $categories = $this->read('categories');
    foreach ($recipes as $key => $recipe)
    {
      self::assertArrayHasKey($recipe['category'], $categories, $key);
      self::assertIsBool($recipe['published'], $key);
      self::assertGreaterThan(0, $recipe['servings'], $key);
      self::assertGreaterThan(0, $recipe['duration'], $key);
      self::assertNotEmpty($recipe['fr']['ingredients'], $key);
      self::assertSame(array_column($recipe['fr']['ingredients'], 0), array_column($recipe['en']['ingredients'], 0), $key);
      foreach ([...$recipe['fr']['ingredients'], ...$recipe['en']['ingredients']] as $ingredient)
      {
        self::assertCount(3, $ingredient, $key);
        self::assertNotSame('', trim((string) $ingredient[2]), $key);
      }
    }
  }

  /**
   * testTheWorkshopsAreComplete
   *
   * @return void
   */
  public function testTheWorkshopsAreComplete(): void
  {
    $workshops = $this->read('workshops');
    self::assertNotEmpty($workshops);
    $this->assertComplete($workshops, ['title', 'summary', 'alt', 'content']);
    foreach ($workshops as $key => $workshop)
    {
      self::assertGreaterThan(0, $workshop['price'], $key);
      self::assertNotEmpty($workshop['sessions'], $key);
      foreach ($workshop['sessions'] as $session)
      {
        self::assertGreaterThan(0, $session['day'], $key);
        self::assertGreaterThan(0, $session['hours'], $key);
        self::assertGreaterThan(0, $session['capacity'], $key);
        self::assertLessThanOrEqual($session['capacity'], $session['taken'], $key);
      }
    }
  }

  /**
   * testTheArticlesAreComplete
   *
   * @return void
   */
  public function testTheArticlesAreComplete(): void
  {
    $articles = $this->read('articles');
    self::assertNotEmpty($articles);
    $this->assertComplete($articles, ['title', 'summary', 'alt']);
    foreach ($articles as $key => $article)
    {
      self::assertGreaterThanOrEqual(0, $article['days_ago'], $key);
      self::assertNotEmpty($article['fr']['blocks'], $key);
    }
  }

  /**
   * testTheBlocks
   * The two languages have the same blocks, whose components and fields exist.
   *
   * @return void
   */
  public function testTheBlocks(): void
  {
    $components = Yaml::parseFile(\dirname(__DIR__, 2).'/config/website/components.yaml');
    foreach (['pages', 'navigations', 'articles'] as $name)
    {
      foreach ($this->read($name) as $key => $values)
      {
        self::assertSame(array_column($values['fr']['blocks'] ?? [], 'component'), array_column($values['en']['blocks'] ?? [], 'component'), "{$name}.{$key}");
        foreach ([...$values['fr']['blocks'] ?? [], ...$values['en']['blocks'] ?? []] as $block)
        {
          self::assertArrayHasKey($block['component'], $components, "{$name}.{$key}");
          self::assertSame([], array_diff_key($block['values'], $components[$block['component']]['fields']), "{$name}.{$key}");
        }
      }
    }
  }

  /**
   * testTheSeo
   * Every page has its own texts in each language, of the length that the search engines and the social networks show, and an image of
   * the size of the social networks.
   *
   * @return void
   */
  public function testTheSeo(): void
  {
    $seo = $this->read('seo');
    self::assertSame(['pages', 'recipes', 'workshops', 'articles'], array_keys($seo));
    $texts = [];
    foreach ($seo as $group => $objects)
    {
      self::assertEqualsCanonicalizing(array_values(array_diff(array_keys($this->read($group)), ['error-404'])), array_keys($objects), $group);
      foreach ($objects as $key => $values)
      {
        $size = getimagesize(\dirname(__DIR__, 2)."/assets/content/{$values['image']}") ?: [];
        self::assertSame([1200, 630, \IMAGETYPE_JPEG], \array_slice($size, 0, 3), "{$group}.{$key}");
        foreach (['fr', 'en'] as $language)
        {
          self::assertSame(['title', 'description', 'social_title', 'social_description'], array_keys($values[$language]), "{$group}.{$key}.{$language}");
          foreach (['title' => [10, 39], 'description' => [100, 160], 'social_title' => [10, 60], 'social_description' => [20, 160]] as $field => [$min, $max])
          {
            $text = $values[$language][$field];
            self::assertGreaterThanOrEqual($min, mb_strlen($text), "{$group}.{$key}.{$language}.{$field}");
            self::assertLessThanOrEqual($max, mb_strlen($text), "{$group}.{$key}.{$language}.{$field}");
            self::assertNotContains($text, $texts["{$language}.{$field}"] ?? [], "{$group}.{$key}.{$language}.{$field}");
            $texts["{$language}.{$field}"][] = $text;
          }
        }
      }
    }
  }

  /**
   * assertComplete
   * Each object has a chef that exists, a WebP image, and its texts in the two languages. Two objects do not have the same title: it
   * gives their address.
   *
   * @param array<string, array<string, mixed>> $objects
   * @param list<string>                        $texts
   *
   * @return void
   */
  private function assertComplete(array $objects, array $texts): void
  {
    $chefs = $this->read('chefs');
    foreach ($objects as $key => $values)
    {
      self::assertArrayHasKey($values['chef'] ?? '', $chefs, $key);
      self::assertSame(\IMAGETYPE_WEBP, getimagesize(\dirname(__DIR__, 2)."/assets/content/{$values['image']}")[2] ?? null, $key);
      foreach (['fr', 'en'] as $language)
      {
        foreach ($texts as $text)
        {
          self::assertNotSame('', trim((string) ($values[$language][$text] ?? '')), "{$key}.{$language}.{$text}");
        }
      }
      if (\in_array('content', $texts, true))
      {
        self::assertSame(substr_count(trim($values['fr']['content']), "\n"), substr_count(trim($values['en']['content']), "\n"), $key);
      }
    }
    foreach (['fr', 'en'] as $language)
    {
      self::assertCount(\count($objects), array_unique(array_map(static fn (array $values): string => mb_strtolower($values[$language]['title']), $objects)), $language);
    }
  }

  /**
   * read
   *
   * @param string $name
   *
   * @return array<string, mixed>
   */
  private function read(string $name): array
  {
    return Yaml::parseFile(\dirname(__DIR__, 2)."/content/{$name}.yaml");
  }
}
