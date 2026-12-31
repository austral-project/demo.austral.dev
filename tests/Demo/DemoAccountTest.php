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

use App\Command\InstallCommand;
use App\Demo\DemoAccount;
use App\Demo\DemoAccountInstaller;
use App\Entity\Austral\ActivityBundle\Activity;
use App\Entity\Austral\EmailBundle\EmailTemplate;
use App\Entity\Austral\EmailBundle\EmailTemplateTranslate;
use App\Entity\Austral\SecurityBundle\Group;
use App\Entity\Austral\SecurityBundle\User;
use App\Entity\Austral\SeoBundle\UrlParameter;
use App\Entity\Recipe;
use App\EventListener\DemoAccountListener;
use App\EventListener\DemoHomepageListener;
use App\Tests\Website\WebsiteTestCase;
use App\Twig\DemoExtension;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Austral\SecurityBundle\EntityManager\RoleEntityManager;
use Austral\SecurityBundle\Event\LoginLinkRequestedEvent;
use Austral\SecurityBundle\Event\PasswordResetRequestedEvent;
use Austral\SecurityBundle\Event\SecurityEvents;
use Austral\SeoBundle\Enum\UrlAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The account that every visitor shares: what it opens, and what nobody can do with it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(DemoAccount::class)]
#[CoversClass(DemoAccountInstaller::class)]
#[CoversClass(DemoAccountListener::class)]
#[CoversClass(DemoHomepageListener::class)]
#[CoversClass(DemoExtension::class)]
final class DemoAccountTest extends WebsiteTestCase
{
  use ClockSensitiveTrait;

  private const string LOGIN = 'demo';
  private const string PASSWORD = 'austral-demo';

  /**
   * testTheInstallationGivesTheRightsBack
   *
   * @return void
   */
  public function testTheInstallationGivesTheRightsBack(): void
  {
    $user = $this->demo();
    self::assertSame(UserInterface::USER_TYPE_ADMIN, $user->getTypeUser());
    $roles = $user->getRoles();
    $hash = $user->getPassword();
    $user->setFirstname('Alex');
    $this->persist($user);

    $this->install();
    self::assertSame($hash, $this->demo()->getPassword(), 'The visitors stay logged in.');
    self::assertSame('Alex', $this->demo()->getFirstname());

    $user = $this->demo();
    $role = self::getContainer()->get(RoleEntityManager::class)->selectRoles()['ROLE_SECURITY_ADMIN_USERS'];
    $group = $user->getGroups()->first() ?: self::fail('The demo account has no group.');
    $group->addRole($role);
    $group->removeRole($group->getRoles()->first() ?: self::fail('The group has no role.'));
    $other = new Group()->setName('Other')->setKeyname('other');
    $user->addSecurityRole($role)->addGroup($other)->setIsActive(false)->setTypeUser(UserInterface::USER_TYPE_ROOT);
    $user->setTypeUser(UserInterface::USER_TYPE_USER)->setPlainPassword('changed');
    self::getContainer()->get(UserEntityManagerInterface::class)->updateUser($user);

    $this->install();
    $user = $this->demo();
    self::assertEqualsCanonicalizing($roles, $user->getRoles());
    self::assertTrue($user->getIsActive());
    self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
    self::assertSame(1, $this->entityManager()->getRepository(User::class)->count([]));
  }

  /**
   * testTheAccountOfSomeoneElseIsNeverTaken
   *
   * @return void
   */
  public function testTheAccountOfSomeoneElseIsNeverTaken(): void
  {
    $user = $this->demo();
    $this->persist($user->setTypeUser(UserInterface::USER_TYPE_ROOT));

    $tester = new CommandTester(self::getContainer()->get(InstallCommand::class));
    self::assertSame(Command::FAILURE, $tester->execute([]));
    self::assertStringContainsString('app.demo_account', $tester->getDisplay());
    // The transaction is over, with its entity manager
    $this->startClient();
    self::assertSame(UserInterface::USER_TYPE_ROOT, $this->demo()->getTypeUser());
  }

  /**
   * languageProvider
   *
   * @return iterable<string, array{string, string, string}> language of the browser, time of the reset, warning
   */
  public static function languageProvider(): iterable
  {
    yield 'fr' => ['fr', "15\u{a0}h", 'ne saisissez rien de personnel'];
    yield 'en' => ['en', '15:00', 'do not enter anything personal'];
  }

  /**
   * testTheLoginPageGivesTheAccount
   *
   * @param string $language
   * @param string $time
   * @param string $warning
   *
   * @return void
   */
  #[DataProvider('languageProvider')]
  public function testTheLoginPageGivesTheAccount(string $language, string $time, string $warning): void
  {
    $this->login();
    $this->client->getCookieJar()->clear();
    self::mockTime(new \DateTimeImmutable('2027-01-14 13:59:59', new \DateTimeZone('UTC')));
    $page = $this->client->request('GET', '/austral-admin/login', [], [], ['HTTP_ACCEPT_LANGUAGE' => $language]);
    self::assertResponseIsSuccessful();
    $text = $page->filter('main')->text();
    foreach ([self::LOGIN, self::PASSWORD, $time, $warning] as $expected)
    {
      self::assertStringContainsString($expected, $text);
    }
    self::assertStringNotContainsString('root', $page->html());
    self::assertNoRawTranslation($page);

    $this->client->submit($page->filter('[type="hidden"][name="_password"]')->closest('form')?->form() ?? self::fail('No form.'));
    self::assertResponseRedirects();
    $page = $this->client->request('GET', '/austral-admin/', [], [], ['HTTP_ACCEPT_LANGUAGE' => $language]);
    self::assertResponseIsSuccessful();
    self::assertStringContainsString($time, $page->filter('main [role="note"]')->text());
    self::assertStringContainsString($warning, $page->filter('main [role="note"]')->text());
    self::assertNoRawTranslation($page);
  }

  /**
   * testMyAccount
   * The names, the language and the theme, and nothing else.
   *
   * @return void
   */
  public function testMyAccount(): void
  {
    $this->loginDemo();
    $page = $this->client->request('GET', '/austral-admin/me');
    self::assertResponseIsSuccessful();
    self::assertSame(['form[_token]', 'form[firstname]', 'form[interfaceTheme]', 'form[language]', 'form[lastname]'], $this->names($page->filter('form [name^="form["]')->extract(['name'])));
    self::assertStringNotContainsString('Mot de passe', $page->filter('main')->text());
    self::assertSame('fr', $page->filter('[name="form[language]"] option[selected]')->attr('value'));

    $this->submitAccount(['firstname' => 'Alex', 'lastname' => 'Dupont', 'language' => 'en', 'interfaceTheme' => UserInterface::USER_INTERFACE_DARK]);
    self::assertResponseRedirects('/austral-admin/me');
    $user = $this->demo();
    self::assertSame(['Alex', 'Dupont', 'en', UserInterface::USER_INTERFACE_DARK], [$user->getFirstname(), $user->getLastname(), $user->getLanguage(), $user->getInterfaceTheme()]);
    self::assertSame('en', $this->client->request('GET', '/austral-admin/me')->filter('html')->attr('lang'));
    self::assertResponseIsSuccessful('The visitor is still logged in.');
  }

  /**
   * forgedFieldProvider
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function forgedFieldProvider(): iterable
  {
    yield 'email' => [['email' => 'thief@example.com', 'currentPassword' => self::PASSWORD]];
    yield 'username' => [['username' => 'thief']];
    yield 'password' => [['plainPassword' => ['first' => 'Thief-12345!', 'second' => 'Thief-12345!'], 'currentPassword' => self::PASSWORD]];
    yield 'type' => [['typeUser' => UserInterface::USER_TYPE_ROOT]];
    yield 'groups' => [['groups' => []]];
    yield 'roles' => [['securityRoles' => ['ROLE_ROOT']]];
    yield 'trusted devices' => [['forgetTrustedDevices' => '1']];
    yield 'color of the avatar' => [['avatarColor' => '#ff0000']];
    yield 'image of the avatar deleted' => [['avatarDeleteFile' => '1']];
  }

  /**
   * testAForgedFieldOfMyAccountIsRefused
   *
   * @param array<string, mixed> $values
   *
   * @return void
   */
  #[DataProvider('forgedFieldProvider')]
  public function testAForgedFieldOfMyAccountIsRefused(array $values): void
  {
    $this->loginDemo();
    $before = $this->demo()->__serialize();
    $this->submitAccount($values + ['firstname' => 'Alex', 'language' => 'fr', 'interfaceTheme' => UserInterface::USER_INTERFACE_AUTO]);
    self::assertResponseStatusCodeSame(422);
    self::assertSame($before, $this->demo()->__serialize());
    self::assertSame('Camille', $this->demo()->getFirstname());
  }

  /**
   * testAForgedAvatarIsRefused
   * An image sent without the field: nothing is saved, neither the account nor the file.
   *
   * @return void
   */
  public function testAForgedAvatarIsRefused(): void
  {
    $this->loginDemo();
    $before = $this->demo()->__serialize();
    $form = $this->client->request('GET', '/austral-admin/me')->filter('form[name="form"]')->form();
    $path = (string) tempnam(sys_get_temp_dir(), 'demo-avatar');
    copy(\dirname(__DIR__).'/Fixtures/images/tile.webp', $path);
    $this->client->request('POST', '/austral-admin/me', $form->getPhpValues() + ['_save' => 'stay'], ['form' => ['avatar' => new UploadedFile($path, 'avatar.webp', 'image/webp', test: true)]], ['HTTP_ORIGIN' => 'http://demo.austral.dev']);
    self::assertResponseStatusCodeSame(422);
    self::assertSame($before, $this->demo()->__serialize());
    self::assertNull($this->demo()->getAvatar());
  }

  /**
   * testTheOtherWaysToLogInAreClosed
   * The forms of the two-factor authentication and of the passkeys, and the pages that a bundle adds under "My account".
   *
   * @return void
   */
  public function testTheOtherWaysToLogInAreClosed(): void
  {
    $this->loginDemo();
    foreach (['two_factor_choose', 'two_factor_confirm', 'passkey_choose', 'passkey_confirm', 'passkey_remove_1', 'other'] as $form)
    {
      $this->client->request('POST', '/austral-admin/me', [$form => ['operation' => 'totp', 'currentPassword' => self::PASSWORD]]);
      self::assertResponseStatusCodeSame(403, $form);
    }
    $this->client->request('POST', '/austral-admin/me/passkey/options');
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', '/austral-admin/me/theme', ['_token' => 'forged', 'interfaceTheme' => 'dark']);
    self::assertResponseStatusCodeSame(403, 'The CSRF token is still checked.');
  }

  /**
   * testTheOtherAccountsKeepEverything
   *
   * @return void
   */
  public function testTheOtherAccountsKeepEverything(): void
  {
    $this->login();
    $page = $this->client->request('GET', '/austral-admin/me');
    self::assertSame(['form[_token]', 'form[avatarColor]', 'form[avatarDeleteFile]', 'form[avatar]', 'form[cropperData]', 'form[currentPassword]', 'form[email]', 'form[firstname]', 'form[forgetTrustedDevices]', 'form[generateCropperByKey]', 'form[interfaceTheme]', 'form[language]', 'form[lastname]', 'form[plainPassword][first]', 'form[plainPassword][second]', 'form[username]'], $this->names($page->filter('form [name^="form["]')->extract(['name'])));
    self::assertCount(0, $page->filter('main [role="note"]'));
    $this->client->request('POST', '/austral-admin/me/passkey/options');
    self::assertResponseStatusCodeSame(403, 'The passkeys are open: only the CSRF token is missing.');
    self::assertCount(1, $page->filter('#austral-two-factor'));
    self::assertGreaterThan(0, $page->filter('form[name^="passkey"]')->count());
  }

  /**
   * testOnlyTheRootAccountsMustProtectTheirLogin
   * Two-factor authentication or passkey: asked to a root account at its first login, never shown to the visitors.
   *
   * @return void
   */
  public function testOnlyTheRootAccountsMustProtectTheirLogin(): void
  {
    $this->loginDemo();
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseIsSuccessful();
    $page = $this->client->request('GET', '/austral-admin/me');
    self::assertCount(0, $page->filter('#austral-two-factor, form[name^="two_factor"], form[name^="passkey"]'));

    $this->client->getCookieJar()->clear();
    $this->login(isProtected: false);
    $this->client->request('GET', '/austral-admin/');
    self::assertResponseRedirects('/austral-admin/me#austral-two-factor');
  }

  /**
   * testTheLoginPageOffersThePasskeys
   *
   * @return void
   */
  public function testTheLoginPageOffersThePasskeys(): void
  {
    $this->client->request('GET', '/austral-admin/login');
    self::assertResponseIsSuccessful();
    self::assertSelectorExists('input[name="_username"]');
    $this->client->request('GET', '/austral-admin/login/phone');
    self::assertResponseIsSuccessful();
  }

  /**
   * openProvider
   *
   * @return iterable<string, array{string}>
   */
  public static function openProvider(): iterable
  {
    foreach (['cooking/recipes', 'cooking/categories', 'cooking/tags', 'cooking/chefs', 'workshops/workshops', 'workshops/sessions', 'workshops/bookings', 'workshops/bookings/export.csv', 'magazine/articles', 'pages-manage', 'navigation', 'content-block/library', 'seo/url', 'seo/seo', 'seo/redirection', 'seo/json-ld', 'email/template', 'trash', 'log/activity', 'api', 'api/explorer', 'api/explorer/description'] as $path)
    {
      yield $path => [$path];
    }
  }

  /**
   * testTheModulesOpen
   *
   * @param string $path
   *
   * @return void
   */
  #[DataProvider('openProvider')]
  public function testTheModulesOpen(string $path): void
  {
    $this->loginDemo();
    $this->client->followRedirects();
    $this->client->request('GET', "/austral-admin/{$path}");
    self::assertResponseIsSuccessful();
  }

  /**
   * closedProvider
   *
   * @return iterable<string, array{string, string}> method, path; {root}, {group} and {email} are ids
   */
  public static function closedProvider(): iterable
  {
    foreach ([
      'GET' => [
        'security', 'security/admin-users', 'security/admin-users/{root}/edit', 'security/admin-users/new', 'security/admin-users/export.csv', 'security/users', 'security/users/{root}/edit',
        'security/groups', 'security/groups/{group}/edit', 'security/roles', 'security/roles/new', 'account', 'account/{root}/edit',
        'domain', 'domain/unattached', 'api/tokens', 'config', 'config/config', 'config/social-network', 'config/graphic-item', 'status-configuration',
        'log/errors', 'email/history', 'email/template/{email}/send-email', 'content-block/editor', 'content-block/editor/new', 'seo/password-list', 'seo/password-list/new',
      ],
      'POST' => [
        'security/admin-users/new', 'security/admin-users/{root}/edit', 'security/admin-users/{root}/delete', 'security/admin-users/{root}/toggle/isActive', 'security/groups/{group}/edit', 'security/roles/new',
        'api/tokens/generate', 'api/explorer/preview', 'email/template/{email}/send-email', 'content-block/editor/new', 'content-block/cache', 'seo/password-list/new',
        'trash/delete-all', 'log/activity/delete-all', 'seo/redirection/delete-all',
      ],
    ] as $method => $paths)
    {
      foreach ($paths as $path)
      {
        yield "{$method} {$path}" => [$method, $path];
      }
    }
  }

  /**
   * testTheModulesClosed
   *
   * @param string $method
   * @param string $path
   *
   * @return void
   */
  #[DataProvider('closedProvider')]
  public function testTheModulesClosed(string $method, string $path): void
  {
    $this->login();
    $email = new EmailTemplate()->setName('Test')->setKeyname('test');
    $translate = $email->setCurrentLanguage('fr')->createNewTranslateByLanguage();
    self::assertInstanceOf(EmailTemplateTranslate::class, $translate);
    $translate->setEmailFrom('no-reply@example.com');
    $this->persist($email);
    $root = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => 'root']) ?? self::fail('No root.');
    $group = $this->entityManager()->getRepository(Group::class)->findOneBy(['keyname' => 'demo']) ?? self::fail('No group.');
    $before = [$root->__serialize(), $this->demo()->getRoles()];
    $this->loginDemo();
    $token = $this->client->request('GET', '/austral-admin/')->filter('meta[name="austral-admin-csrf-token"]')->attr('content');

    $this->client->request($method, '/austral-admin/'.strtr($path, ['{root}' => $root->getId(), '{group}' => $group->getId(), '{email}' => $email->getId()]), 'POST' === $method ? ['_token' => $token] : []);
    self::assertResponseStatusCodeSame(403);
    self::assertSame($before, [$this->reload($root)->__serialize(), $this->demo()->getRoles()]);
  }

  /**
   * testTheExplorerOfTheApi
   * A try gives the published recipes, never the drafts.
   *
   * @return void
   */
  public function testTheExplorerOfTheApi(): void
  {
    $this->loginDemo();
    $page = $this->client->request('GET', '/austral-admin/api/explorer');
    self::assertCount(0, $page->filter('a[href*="api/tokens"]'));
    self::assertCount(0, $page->filter('[formaction*="explorer/preview"], form[action*="explorer/preview"]'));
    $token = $this->client->request('GET', '/austral-admin/')->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    $this->client->request('POST', '/austral-admin/api/explorer/call', ['_token' => $token, 'entry' => '/recipes', 'p' => ['language' => 'fr']]);
    self::assertResponseRedirects();
    $text = $this->client->followRedirect()->filter('body')->text();
    self::assertStringContainsString('Tarte test', $text);
    self::assertStringNotContainsString('Brouillon test', $text);
  }

  /**
   * testNobodyLocksThePagesWithAPassword
   *
   * @return void
   */
  public function testNobodyLocksThePagesWithAPassword(): void
  {
    $url = $this->entityManager()->getRepository(UrlParameter::class)->findOneBy(['objectClass' => Recipe::class, 'language' => 'fr']) ?? self::fail('No URL.');
    $this->loginDemo();
    $page = $this->client->request('GET', "/austral-admin/seo/url/{$url->getId()}/edit");
    self::assertResponseIsSuccessful();
    self::assertCount(0, $page->filter('[name="form[access]"]:not([disabled])'));

    $form = $page->filter('[name="form[seoTitle]"]')->closest('form')?->form() ?? self::fail('No form.');
    $values = $form->getPhpValues();
    $values['form'] = ['access' => UrlAccess::Protected->value, 'seoTitle' => 'Un titre'] + $values['form'];
    $this->client->request('POST', $form->getUri(), $values);
    $url = $this->reload($url);
    self::assertSame('Un titre', $url->getSeoTitle(), 'The rest is saved.');
    self::assertSame(UrlAccess::Public, $url->getAccess());

    $token = $this->client->request('GET', '/austral-admin/')->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    $this->client->request('POST', "/austral-admin/seo/url/{$url->getId()}/toggle/access", ['_token' => $token, 'value' => UrlAccess::Protected->value]);
    self::assertSame(UrlAccess::Public, $this->reload($url)->getAccess());
  }

  /**
   * testTheHomepageStaysPublished
   * From the form of its URL and from the list; the other pages can be unpublished.
   *
   * @return void
   */
  public function testTheHomepageStaysPublished(): void
  {
    $url = $this->entityManager()->getRepository(UrlParameter::class)->findOneBy(['path' => '', 'language' => 'fr']) ?? self::fail('No homepage.');
    // The status of a recipe follows its publication: another page
    $pages = $this->entityManager()->getRepository(UrlParameter::class)->findBy(['objectClass' => $url->getObjectClass(), 'language' => 'fr']);
    $other = array_values(array_filter($pages, static fn (UrlParameter $page): bool => '' !== $page->getPath()))[0] ?? self::fail('No other page.');
    $this->loginDemo();

    $page = $this->client->request('GET', "/austral-admin/seo/url/{$url->getId()}/edit");
    $form = $page->filter('[name="form[seoTitle]"]')->closest('form')?->form() ?? self::fail('No form.');
    $values = $form->getPhpValues();
    $choices = $page->filter('[name="form[status]"]')->each(static fn (Crawler $choice): string => (string) $choice->attr('value'));
    $status = array_values(array_filter($choices, static fn (string $choice): bool => $choice !== $values['form']['status']))[0] ?? self::fail('No other status.');
    $values['form'] = ['status' => $status, 'seoTitle' => 'Un titre'] + $values['form'];
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    self::assertStringContainsString('reste publiée', $this->client->followRedirect()->filter('body')->text());
    $url = $this->reload($url);
    self::assertSame('Un titre', $url->getSeoTitle(), 'The rest is saved.');
    self::assertSame(PublicationStatus::Published, $url->getStatus());

    $token = $this->client->request('GET', '/austral-admin/')->filter('meta[name="austral-admin-csrf-token"]')->attr('content');
    foreach ([$url, $other] as $changed)
    {
      $this->client->request('POST', "/austral-admin/seo/url/{$changed->getId()}/toggle/status", ['_token' => $token, 'value' => PublicationStatus::Unpublished->value]);
      self::assertTrue($this->client->getResponse()->isSuccessful() || $this->client->getResponse()->isRedirection());
    }
    self::assertSame(PublicationStatus::Published, $this->reload($url)->getStatus());
    self::assertSame(PublicationStatus::Unpublished, $this->reload($other)->getStatus());
    $this->client->request('GET', '/fr');
    self::assertResponseIsSuccessful();
  }

  /**
   * testTheTextOfAnEmailIsCleaned
   *
   * @return void
   */
  public function testTheTextOfAnEmailIsCleaned(): void
  {
    $this->loginDemo();
    $form = $this->client->request('GET', '/austral-admin/email/template/new/fr')->filter('[name="form[contentEmail]"]')->closest('form')?->form() ?? self::fail('No form.');
    $values = $form->getPhpValues();
    $values['form'] = [
      'name' => 'Test',
      'emailFrom' => 'no-reply@example.com',
      'entitledEmail' => 'Test',
      'contentEmail' => '<p>Bonjour <strong>%name%</strong></p><img src="x" onerror="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)">Lien</a>',
    ] + $values['form'];
    $this->client->request('POST', $form->getUri(), $values);
    self::assertResponseRedirects();
    $translate = $this->entityManager()->getRepository(EmailTemplateTranslate::class)->findOneBy([]) ?? self::fail('No template.');
    self::assertStringContainsString('<p>Bonjour <strong>%name%</strong></p>', (string) $translate->getContentEmail());
    self::assertDoesNotMatchRegularExpression('/script|onerror/', (string) $translate->getContentEmail());
  }

  /**
   * testTheOtherAccountsAreNotShown
   * Neither in the activity nor in the trash.
   *
   * @return void
   */
  public function testTheOtherAccountsAreNotShown(): void
  {
    $this->login();
    $this->post('/austral-admin/cooking/recipes', "/austral-admin/cooking/recipes/{$this->content(Recipe::class, 'test-tart')->getId()}/delete");
    $root = $this->entityManager()->getRepository(User::class)->findOneBy(['username' => 'root']) ?? self::fail('No root.');
    foreach ([$root->getId() => 'Someone else', $this->demo()->getId() => 'Camille'] as $id => $name)
    {
      $activity = new Activity();
      foreach (['userId' => $id, 'userName' => $name, 'label' => "Action of {$name}", 'module' => 'cooking/recipes'] as $property => $value)
      {
        new \ReflectionProperty(Activity::class, $property)->setValue($activity, $value);
      }
      $this->persist($activity);
    }
    self::assertStringContainsString('root@example.com', $this->client->request('GET', '/austral-admin/trash')->filter('main')->text());

    $this->loginDemo();
    $page = $this->client->request('GET', '/austral-admin/log/activity')->filter('main')->text();
    self::assertStringContainsString('Action of Camille', $page);
    self::assertStringNotContainsString('Someone else', $page);
    self::assertStringNotContainsString('root@example.com', $this->client->request('GET', '/austral-admin/trash')->filter('main')->text());
    $other = $this->entityManager()->getRepository(Activity::class)->findOneBy(['userName' => 'Someone else']) ?? self::fail('No activity.');
    $this->client->request('GET', "/austral-admin/log/activity/{$other->getId()}/show");
    self::assertResponseStatusCodeSame(404);
  }

  /**
   * testNoLinkIsSentToTheDemoAccount
   *
   * @return void
   */
  public function testNoLinkIsSentToTheDemoAccount(): void
  {
    $this->login();
    $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
    $sent = [];
    $listener = static function (PasswordResetRequestedEvent|LoginLinkRequestedEvent $event) use (&$sent): void {
      $sent[] = $event->getUser()->getUsername();
    };
    $dispatcher->addListener(SecurityEvents::PASSWORD_RESET_REQUESTED, $listener);
    $dispatcher->addListener(SecurityEvents::LOGIN_LINK_REQUESTED, $listener);
    $users = self::getContainer()->get(UserEntityManagerInterface::class);
    foreach ([self::LOGIN, 'root'] as $login)
    {
      $user = $users->retrieveByLogin($login) ?? self::fail('No user.');
      $dispatcher->dispatch(new PasswordResetRequestedEvent($user, 'token', 'https://demo.austral.dev', new \DateTimeImmutable()), SecurityEvents::PASSWORD_RESET_REQUESTED);
      $dispatcher->dispatch(new LoginLinkRequestedEvent($user, 'https://demo.austral.dev', new \DateTimeImmutable()), SecurityEvents::LOGIN_LINK_REQUESTED);
    }
    self::assertSame(['root', 'root'], $sent);
  }

  /**
   * testWrongPasswordsOnlyBlockTheirAddress
   * For the demo account; the login of a visitor never gives new attempts on another account.
   *
   * @return void
   */
  public function testWrongPasswordsOnlyBlockTheirAddress(): void
  {
    $this->login();
    $this->client->getCookieJar()->clear();
    for ($attempt = 0; $attempt < 6; ++$attempt)
    {
      self::assertFalse($this->attempt(self::LOGIN, 'wrong', '192.0.2.1'));
    }
    self::assertFalse($this->attempt(self::LOGIN, self::PASSWORD, '192.0.2.1'), 'The address is blocked.');
    self::assertTrue($this->attempt(self::LOGIN, self::PASSWORD, '192.0.2.2'), 'Another visitor logs in.');

    for ($attempt = 0; $attempt < 5; ++$attempt)
    {
      self::assertFalse($this->attempt('root', 'wrong', '192.0.2.3'));
      self::assertTrue($this->attempt(self::LOGIN, self::PASSWORD, '192.0.2.3'));
    }
    self::assertFalse($this->attempt('root', 'test', '192.0.2.3'), 'The root account is still protected.');
  }

  /**
   * attempt
   *
   * @param string $login
   * @param string $password
   * @param string $address
   *
   * @return bool true when the user is logged in
   */
  private function attempt(string $login, string $password, string $address): bool
  {
    $this->client->getCookieJar()->clear();
    $server = ['REMOTE_ADDR' => $address];
    $token = $this->client->request('GET', '/austral-admin/login', [], [], $server)->filter('[name="_csrf_token"]')->first()->attr('value');
    $this->client->request('POST', '/austral-admin/login', ['_username' => $login, '_password' => $password, '_csrf_token' => $token], [], $server + ['HTTP_ORIGIN' => 'http://demo.austral.dev']);
    $this->client->request('GET', '/austral-admin/', [], [], $server);

    return $this->client->getResponse()->isSuccessful();
  }

  /**
   * demo
   *
   * @return User as it is in the database
   */
  private function demo(): User
  {
    $this->entityManager()->clear();

    return $this->entityManager()->getRepository(User::class)->findOneBy(['username' => self::LOGIN]) ?? self::fail('The demo account does not exist.');
  }

  /**
   * loginDemo
   *
   * @return void
   */
  private function loginDemo(): void
  {
    $this->client->loginUser($this->demo(), 'austral_admin');
    $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
  }

  /**
   * submitAccount
   * The values given only, forged ones included, with the token of the page.
   *
   * @param array<string, mixed> $values
   *
   * @return void
   */
  private function submitAccount(array $values): void
  {
    $token = $this->client->request('GET', '/austral-admin/me')->filter('[name="form[_token]"]')->attr('value');
    $this->client->request('POST', '/austral-admin/me', ['form' => ['_token' => $token] + $values, '_save' => 'stay'], [], ['HTTP_ORIGIN' => 'http://demo.austral.dev']);
  }

  /**
   * names
   *
   * @param list<string> $names
   *
   * @return list<string>
   */
  private function names(array $names): array
  {
    $names = array_values(array_unique($names));
    sort($names);

    return $names;
  }
}
