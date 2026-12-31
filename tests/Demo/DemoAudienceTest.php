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

namespace App\Tests\Demo;

use App\Entity\Austral\SecurityBundle\User;
use App\Tests\Website\WebsiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The visits are counted by Plausible only with the key of its script: the repository is public.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversNothing]
final class DemoAudienceTest extends WebsiteTestCase
{
  /**
   * {@inheritDoc}
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    // The value of .env, for the next tests
    $_ENV['PLAUSIBLE_KEY'] = $_SERVER['PLAUSIBLE_KEY'] = '';
  }

  /**
   * testTheVisitsAreCountedOnlyWithTheKey
   * The pages of the site, then the back office opened with the demo account.
   *
   * @param string $key
   * @param int    $scripts
   *
   * @return void
   */
  #[TestWith(['', 0])]
  #[TestWith(['pa-test', 1])]
  public function testTheVisitsAreCountedOnlyWithTheKey(string $key, int $scripts): void
  {
    $_ENV['PLAUSIBLE_KEY'] = $_SERVER['PLAUSIBLE_KEY'] = $key;
    $script = 'script[src="https://plausible.io/js/pa-test.js"][nonce]';

    self::assertCount($scripts, $this->client->request('GET', '/fr')->filter($script));
    self::assertResponseIsSuccessful();
    self::assertSame(1 === $scripts, str_contains((string) $this->client->getResponse()->getContent(), 'plausible.init'));
    self::assertStringContainsString("connect-src 'self' https://plausible.io", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

    $user = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => 'demo']) ?? self::fail('The demo account does not exist.');
    $this->client->loginUser($user, 'austral_admin');
    self::assertCount($scripts, $this->client->request('GET', '/austral-admin/')->filter($script));
    self::assertResponseIsSuccessful();
    self::assertSame(1 === $scripts, str_contains((string) $this->client->getResponse()->getContent(), 'Administration ouverte'));
  }

  /**
   * testTheRootAccountIsNotCounted
   *
   * @return void
   */
  public function testTheRootAccountIsNotCounted(): void
  {
    $_ENV['PLAUSIBLE_KEY'] = $_SERVER['PLAUSIBLE_KEY'] = 'pa-test';
    $this->login();
    $this->client->request('GET', '/austral-admin/');

    self::assertResponseIsSuccessful();
    self::assertStringNotContainsString('plausible.init', (string) $this->client->getResponse()->getContent());
  }
}
