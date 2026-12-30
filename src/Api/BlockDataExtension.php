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

namespace App\Api;

use App\Website\RecipeCriteria;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Block Data Extension.
 * The contents that the data providers give to the blocks (App\ContentBlock) are entities: in JSON, their short data.
 *
 * After the extension of content-block-bundle, which adds the blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsTaggedItem(priority: -100)]
final readonly class BlockDataExtension implements ApiNormalizerExtensionInterface
{
  /**
   * BlockDataExtension constructor
   *
   * @param ContentNormalizer $contents
   */
  public function __construct(private ContentNormalizer $contents)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object, ApiContext $context): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception when an image cannot be read
   */
  public function extend(object $object, array $data, ApiContext $context): array
  {
    if (\is_array($data['blocks'] ?? null))
    {
      $data['blocks'] = $this->convert($data['blocks']);
    }

    return $data;
  }

  /**
   * convert
   *
   * @param array<mixed> $values
   *
   * @return array<mixed>
   *
   * @throws \Exception when an image cannot be read
   */
  private function convert(array $values): array
  {
    foreach ($values as $key => $value)
    {
      $values[$key] = match (true)
      {
        \is_array($value) => $this->convert($value),
        $value instanceof RecipeCriteria => ['search' => $value->search, 'category' => $value->category?->getId(), 'level' => $value->level?->value, 'page' => $value->page],
        \is_object($value) => $this->contents->normalize($value) ?? $value,
        default => $value,
      };
    }

    return $values;
  }
}
