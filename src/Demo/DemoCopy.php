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

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Demo Copy.
 *
 * Online, the same image runs twice (APP_DEMO_COPY): the showcase, that everyone sees and that nothing changes, and the workshop,
 * for the visitors who entered the back office, copied again from the showcase every hour. The reverse proxy sends to the
 * workshop the back office and the requests with the cookie of DemoCopyListener. Without APP_DEMO_COPY (development, tests),
 * there is one copy, which does everything.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoCopy
{
  public const string SHOWCASE = 'showcase';
  public const string WORKSHOP = 'workshop';

  /**
   * DemoCopy constructor
   *
   * @param string|null $name
   */
  public function __construct(#[Autowire('%env(default::APP_DEMO_COPY)%')] private ?string $name)
  {
  }

  /**
   * isShowcase
   *
   * @return bool
   */
  public function isShowcase(): bool
  {
    return self::SHOWCASE === $this->name;
  }

  /**
   * isWorkshop
   *
   * @return bool
   */
  public function isWorkshop(): bool
  {
    return self::WORKSHOP === $this->name;
  }
}
