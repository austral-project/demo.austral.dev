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

namespace App\Tests\Website;

use App\Command\InstallCommand;
use App\Entity\Article;
use App\Entity\Austral\ContentBlockBundle\Component;
use App\Entity\Austral\SeoBundle\UrlParameter;
use App\Entity\Chef;
use App\Entity\Recipe;
use App\Entity\Workshop;
use App\Tests\Admin\AdminTestCase;
use App\Website\ContentId;
use Austral\Contracts\Entity\EntityInterface;
use Austral\TrashBundle\Filter\FilterScope;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A browser on the site installed with the contents of tests/Fixtures.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class WebsiteTestCase extends AdminTestCase
{
  /**
   * {@inheritDoc}
   */
  protected function setUp(): void
  {
    parent::setUp();
    self::getContainer()->get('cache.rate_limiter')->clear();
    $this->install();
  }

  /**
   * {@inheritDoc}
   */
  protected function tearDown(): void
  {
    $this->uninstall();
    parent::tearDown();
  }

  /**
   * {@inheritDoc}
   */
  protected function startClient(): void
  {
    parent::startClient();
    $this->client->setServerParameter('HTTP_HOST', 'demo.austral.dev');
  }

  /**
   * uninstall
   * The images uploaded are deleted with their objects, those in the trash too.
   *
   * @return void
   */
  protected function uninstall(): void
  {
    $this->entityManager()->clear();
    foreach ([UrlParameter::class, Component::class, Article::class, Workshop::class, Recipe::class, Chef::class] as $class)
    {
      foreach (self::getContainer()->get(FilterScope::class)->withTrash(fn (): array => $this->entityManager()->getRepository($class)->findAll()) as $object)
      {
        $this->entityManager()->remove($object);
      }
    }
    $this->entityManager()->getConnection()->executeStatement('DELETE FROM app_booking');
    $this->entityManager()->flush();
  }

  /**
   * install
   *
   * @param array<string, bool|string> $options
   *
   * @return string what the command says
   */
  protected function install(array $options = []): string
  {
    $tester = new CommandTester(self::getContainer()->get(InstallCommand::class));
    $tester->execute($options);
    $tester->assertCommandIsSuccessful($tester->getDisplay());
    // The objects are read again by the requests, in their language
    $this->entityManager()->clear();

    return $tester->getDisplay();
  }

  /**
   * content
   * An object of the fixtures, as it is in the database.
   *
   * @template T of EntityInterface
   *
   * @param class-string<T> $class
   * @param string          $key
   *
   * @return T
   */
  protected function content(string $class, string $key): object
  {
    $this->entityManager()->clear();

    return $this->entityManager()->find($class, ContentId::of(substr((string) strrchr($class, '\\'), 1), $key)) ?? self::fail("The object {$key} does not exist.");
  }

  /**
   * assertStatus
   *
   * @param int    $status
   * @param string $url
   *
   * @return void
   */
  protected function assertStatus(int $status, string $url): void
  {
    $this->client->request('GET', $url);
    self::assertResponseStatusCodeSame($status, $url);
  }
}
