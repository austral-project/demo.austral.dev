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

namespace App\Form;

use App\Booking\BookingRequest;
use App\Entity\WorkshopSession;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Booking Request Type.
 *
 * The booking form of a workshop, on the site: one of its sessions, a number of seats, a first name. A full session is shown but
 * cannot be chosen. Protected against the robots by form-bundle; the submissions are limited by the limiter "booking", not by it.
 *
 * @extends AbstractType<BookingRequest>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BookingRequestType extends AbstractType
{
  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $builder->add('session', ChoiceType::class, [
      'choices' => $options['sessions'],
      'choice_value' => 'id',
      'choice_label' => false,
      'choice_attr' => static fn (WorkshopSession $session): array => ['disabled' => $session->isFull()],
      'expanded' => true,
      'invalid_message' => 'website.booking.errors.session',
    ])
      ->add('seats', IntegerType::class, ['invalid_message' => 'website.booking.errors.seats'])
      ->add('firstname', TextType::class);
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'data_class' => BookingRequest::class,
      'translation_domain' => 'austral',
      'antispam' => ['level' => 'medium', 'display' => 'checkbox', 'rate_limit' => false],
    ])
      ->setRequired('sessions')
      ->setAllowedTypes('sessions', WorkshopSession::class.'[]');
  }
}
