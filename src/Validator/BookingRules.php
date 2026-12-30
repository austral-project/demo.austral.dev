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

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Booking Rules.
 *
 * The rules of BookingManager, on a booking or on a session: their refusal is an error of the form.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BookingRules extends Constraint
{
  /**
   * {@inheritDoc}
   */
  public function getTargets(): string
  {
    return self::CLASS_CONSTRAINT;
  }
}
