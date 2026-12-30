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

namespace App\Seo;

use App\Entity\Workshop;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;
use Austral\SeoBundle\JsonLd\Provider\MappedJsonLdProvider;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * Workshop Json Ld Provider.
 *
 * The structured data of the pages, without the event of a workshop that has no session to come: an event needs a date.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsDecorator(MappedJsonLdProvider::class)]
final readonly class WorkshopJsonLdProvider implements JsonLdProviderInterface
{
  /**
   * WorkshopJsonLdProvider constructor
   *
   * @param JsonLdProviderInterface $provider
   */
  public function __construct(private JsonLdProviderInterface $provider)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function nodes(JsonLdContext $context): iterable
  {
    foreach ($this->provider->nodes($context) as $node)
    {
      if ('FoodEvent' !== ($node['@type'] ?? null) || isset($node['startDate']) || !$context->getObject() instanceof Workshop)
      {
        yield $node;
      }
    }
  }
}
