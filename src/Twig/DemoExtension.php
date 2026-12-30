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

namespace App\Twig;

use App\Demo\DemoAccount;
use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Demo Extension.
 *
 * The demo account and the next reset of the site, in the back office.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoExtension
{
  /**
   * DemoExtension constructor
   *
   * @param DemoAccount    $account
   * @param ClockInterface $clock
   */
  public function __construct(private DemoAccount $account, private ClockInterface $clock)
  {
  }

  /**
   * account
   *
   * @return DemoAccount
   */
  #[AsTwigFunction('demo_account')]
  public function account(): DemoAccount
  {
    return $this->account;
  }

  /**
   * resetAt
   * The site is reset at the start of each hour.
   *
   * @return \DateTimeImmutable in the time zone of the site
   */
  #[AsTwigFunction('demo_reset_at')]
  public function resetAt(): \DateTimeImmutable
  {
    $next = $this->clock->now()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->modify('+1 hour');

    return $next->modify("-{$next->format('i')} minutes")->modify("-{$next->format('s')} seconds");
  }
}
