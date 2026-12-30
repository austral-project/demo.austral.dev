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

use App\Booking\BookingManager;
use App\Entity\Booking;
use App\Entity\WorkshopSession;
use App\Exception\BookingRefusedException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Booking Rules Validator.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingRulesValidator extends ConstraintValidator
{
  /**
   * BookingRulesValidator constructor
   *
   * @param BookingManager $manager
   */
  public function __construct(private readonly BookingManager $manager)
  {
  }

  /**
   * {@inheritDoc}
   *
   * @throws UnexpectedTypeException  when the constraint is not BookingRules
   * @throws UnexpectedValueException when the value is neither a booking nor a session
   */
  public function validate(mixed $value, Constraint $constraint): void
  {
    if (!$constraint instanceof BookingRules)
    {
      throw new UnexpectedTypeException($constraint, BookingRules::class);
    }
    try
    {
      match (true)
      {
        $value instanceof Booking => $this->manager->check($value),
        $value instanceof WorkshopSession => $this->manager->checkSession($value),
        default => throw new UnexpectedValueException($value, Booking::class.'|'.WorkshopSession::class),
      };
    }
    catch (BookingRefusedException $exception)
    {
      $this->context->buildViolation($exception->getReason(), $exception->getParameters())
        ->setTranslationDomain('austral')
        ->atPath($value instanceof Booking ? 'seats' : 'capacity')
        ->addViolation();
    }
  }
}
