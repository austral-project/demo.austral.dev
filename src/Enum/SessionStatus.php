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

namespace App\Enum;

/**
 * Session Status.
 *
 * The status of a session of a workshop. Full and past are not statuses: they are computed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum SessionStatus: string
{
  case Open = 'open';
  case Cancelled = 'cancelled';

  /**
   * label
   *
   * @return string translation key, domain austral
   */
  public function label(): string
  {
    return "choices.session_status.{$this->value}";
  }
}
