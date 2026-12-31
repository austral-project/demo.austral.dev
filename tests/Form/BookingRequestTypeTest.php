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

namespace App\Tests\Form;

use App\Form\BookingRequestType;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The antispam protection of the booking form. It is off in the tests (config/packages/austral_form.yaml): only its settings and its
 * route are checked here, the protection itself is tested by form-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(BookingRequestType::class)]
final class BookingRequestTypeTest extends WebTestCase
{
  /**
   * testTheProtection
   *
   * @return void
   */
  public function testTheProtection(): void
  {
    $resolver = new OptionsResolver();
    new BookingRequestType()->configureOptions($resolver);
    $options = $resolver->resolve(['sessions' => []]);
    // The visitor ticks a box; the limiter "booking" limits the submissions
    self::assertSame(['level' => 'medium', 'display' => 'checkbox', 'rate_limit' => false], $options['antispam']);
    // form-bundle accepts these settings
    self::getContainer()->get(FormFactoryInterface::class)->create(BookingRequestType::class, null, ['sessions' => []]);
  }

  /**
   * testTheChallengeIsPublic
   * The route is not taken by the pages of the site nor by the login: without token, the challenge is refused.
   *
   * @return void
   */
  public function testTheChallengeIsPublic(): void
  {
    $client = self::createClient();
    $client->request('GET', '/_austral/form/antispam/challenge');
    self::assertResponseStatusCodeSame(400);
    self::assertResponseHeaderSame('Content-Type', 'application/json');
  }
}
