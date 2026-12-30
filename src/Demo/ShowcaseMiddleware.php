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

namespace App\Demo;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Showcase Middleware.
 *
 * The pages of the showcase only read the database: MariaDB refuses the writes of their connections. The commands (migrations,
 * app:install) still write.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsMiddleware]
final readonly class ShowcaseMiddleware implements Middleware
{
  /**
   * ShowcaseMiddleware constructor
   *
   * @param DemoCopy $copy
   */
  public function __construct(private DemoCopy $copy)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function wrap(Driver $driver): Driver
  {
    if (!$this->copy->isShowcase() || 'cli' === \PHP_SAPI)
    {
      return $driver;
    }

    return new class($driver) extends AbstractDriverMiddleware {
      /**
       * {@inheritDoc}
       */
      public function connect(#[\SensitiveParameter] array $params): Connection
      {
        $connection = parent::connect($params);
        if (str_contains((string) ($params['driver'] ?? ''), 'mysql'))
        {
          $connection->exec('SET SESSION TRANSACTION READ ONLY');
        }

        return $connection;
      }
    };
  }
}
