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

namespace App\Tests\Admin;

use App\Tests\Support\DatabaseTrait;
use Austral\AdminBundle\Twig\BuildExtension;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Austral\SecurityBundle\TwoFactor\TwoFactorManager;
use Austral\SecurityBundle\TwoFactor\TwoFactorStorage;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A browser logged in the administration, without the build of npm: the pages get the entries of a temporary file.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class AdminTestCase extends WebTestCase
{
  use DatabaseTrait;

  /**
   * @var KernelBrowser
   */
  protected KernelBrowser $client;

  /**
   * @var string
   */
  private string $entrypoints;

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    $this->entrypoints = (string) tempnam(sys_get_temp_dir(), 'entrypoints');
    file_put_contents($this->entrypoints, json_encode(['entrypoints' => [BuildExtension::ENTRY => ['js' => ['/build/admin.js'], 'css' => ['/build/admin.css']], 'website' => ['js' => ['/build/website.js'], 'css' => ['/build/website.css']]]], \JSON_THROW_ON_ERROR));
    $this->startClient();
    $this->createDatabase();
  }

  /**
   * startClient
   * A new kernel, as another process.
   *
   * @return void
   */
  protected function startClient(): void
  {
    self::ensureKernelShutdown();
    $this->client = self::createClient();
    // The same kernel for each request: it keeps the extension set below
    $this->client->disableReboot();
    self::getContainer()->set(BuildExtension::class, new BuildExtension($this->entrypoints));
  }

  /**
   * {@inheritDoc}
   */
  protected function tearDown(): void
  {
    unlink($this->entrypoints);
    parent::tearDown();
  }

  /**
   * login
   * A root account, with the two-factor authentication that it needs.
   *
   * @param string $language
   * @param bool   $isProtected false for its first login, before it is enabled
   *
   * @return void
   */
  protected function login(string $language = 'fr', bool $isProtected = true): void
  {
    $users = self::getContainer()->get(UserEntityManagerInterface::class);
    $user = $users->create();
    $user->setEmail('root@example.com');
    $user->setUsername('root');
    $user->setTypeUser(UserInterface::USER_TYPE_ROOT);
    $user->setPlainPassword('test');
    $user->setLanguage($language);
    $user->setIsActive(true);
    $users->updateUser($user);
    if ($isProtected)
    {
      self::getContainer()->get(TwoFactorStorage::class)->enable($user, TwoFactorManager::METHOD_TOTP, 'not used', [], new \DateTimeImmutable());
    }
    $this->client->loginUser($user, 'austral_admin');
  }

  /**
   * post
   * An action of the lists, with the CSRF token of the page, as the scripts of the administration send it.
   *
   * @param string               $page
   * @param string               $url
   * @param array<string, mixed> $parameters
   *
   * @return array<string, mixed> the JSON of the response
   */
  protected function post(string $page, string $url, array $parameters = []): array
  {
    $token = $this->client->request('GET', $page)->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    $this->client->request('POST', $url, ['_token' => $token] + $parameters, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']);

    return json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
  }

  /**
   * assertNoRawTranslation
   * No text nor attribute read by the user is a translation key.
   *
   * @param Crawler $page
   *
   * @return void
   */
  protected static function assertNoRawTranslation(Crawler $page): void
  {
    $texts = $page->filterXPath('//head/title/text() | //body//text()[not(ancestor::script or ancestor::style)] | //body//@title | //body//@placeholder | //body//@aria-label | //body//@alt | //body//@*[starts-with(name(), "data-") and (contains(name(), "confirm") or contains(name(), "label"))]')
      ->each(static fn (Crawler $node): string => trim($node->getNode(0)->nodeValue ?? ''));
    self::assertNotEmpty($texts);
    $keys = preg_grep('/^[a-z][A-Za-z0-9_-]*(\.[A-Za-z0-9_-]+)+$|\b(actions|bookings|choices|confirm|fields|fieldset|flash|list|pages|sessions|website)\.[a-z]/', $texts) ?: [];
    self::assertSame([], array_values(array_unique($keys)), 'Translation keys are shown');
  }
}
