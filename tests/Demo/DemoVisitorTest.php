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

use App\Entity\Recipe;
use App\EventListener\DemoVisitorListener;
use App\Tests\Website\WebsiteTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The visitors on the same form: one account, but one user by session for the others.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(DemoVisitorListener::class)]
final class DemoVisitorTest extends WebsiteTestCase
{
  /**
   * testEachSessionIsAVisitor
   *
   * @return void
   */
  public function testEachSessionIsAVisitor(): void
  {
    $this->loginVisitor();
    $first = $this->visitor();
    self::assertSame($first, $this->visitor(), 'The same visitor on every page.');
    self::assertMatchesRegularExpression('/^Visiteur \d{1,2}$/D', (string) $first['name']);
    self::assertSame("Visiteur {$first['initial']}", $first['name']);
    foreach ($this->client->getCookieJar()->all() as $cookie)
    {
      self::assertStringNotContainsString($first['id'], $cookie->getName().$cookie->getRawValue(), 'The id says nothing of the session.');
    }

    $this->client->getCookieJar()->clear();
    $this->loginVisitor();
    self::assertNotSame($first['id'], $this->visitor()['id']);
  }

  /**
   * testTheOtherAccountsKeepTheirName
   *
   * @return void
   */
  public function testTheOtherAccountsKeepTheirName(): void
  {
    $this->login();
    $user = $this->visitor();
    self::assertStringNotContainsString('Visiteur', (string) $user['name']);
  }

  /**
   * loginVisitor
   *
   * @return void
   */
  private function loginVisitor(): void
  {
    $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
    $page = $this->client->request('GET', '/austral-admin/login');
    $this->client->submit($page->filter('[type="hidden"][name="_password"]')->closest('form')?->form() ?? self::fail('No form.'));
    self::assertResponseRedirects();
  }

  /**
   * visitor
   * The user that the form of a recipe gives to the hub.
   *
   * @return array{id: string, name: string|null, initial: string|null, color: string|null}
   */
  private function visitor(): array
  {
    $recipe = $this->entityManager()->getRepository(Recipe::class)->findOneBy([]) ?? self::fail('No recipe.');
    $page = $this->client->request('GET', "/austral-admin/cooking/recipes/{$recipe->getId()}/edit");
    self::assertResponseIsSuccessful();
    $mercure = json_decode((string) $page->filter('body')->attr('data-mercure'), true, flags: \JSON_THROW_ON_ERROR);
    self::assertSame([], $mercure['presence']['subscriptions']);
    self::assertStringContainsString('data-notify-multi-user', $mercure['presenceTemplate']);

    $token = null;
    foreach ($this->client->getResponse()->headers->getCookies() as $cookie)
    {
      $token = '__Secure-mercure_access_token' === $cookie->getName() ? $cookie->getValue() : $token;
    }
    $claims = base64_decode(strtr(explode('.', (string) $token)[1] ?? '', '-_', '+/'), true);
    $user = $this->user(json_decode((string) $claims, true, flags: \JSON_THROW_ON_ERROR)) ?? self::fail('No user for the hub.');
    self::assertSame($user['id'], $mercure['user']);

    return $user;
  }

  /**
   * user
   * The payload of the subscriber, wherever the protocol puts it in the claims.
   *
   * @param array<mixed> $claims
   *
   * @return array{id: string, name: string|null, initial: string|null, color: string|null}|null
   */
  private function user(array $claims): ?array
  {
    if (\is_array($claims['user'] ?? null))
    {
      return $claims['user'];
    }
    foreach ($claims as $claim)
    {
      if (\is_array($claim) && null !== $user = $this->user($claim))
      {
        return $user;
      }
    }

    return null;
  }
}
