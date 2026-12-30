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

namespace App\Command;

use App\Demo\DemoReset;
use Austral\HttpBundle\Maintenance\SiteClosure;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Demo Reset Command.
 *
 * Every hour: closes the copy of the visitors, replaces it by the showcase and opens it again. When something fails, the copy
 * stays closed; the next run starts again from the beginning.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsCommand('app:demo:reset', 'Replaces the copy of the visitors by the showcase')]
final class DemoResetCommand extends Command
{
  /**
   * Seconds announced to the visitors by the maintenance page.
   */
  private const int RETRY_AFTER = 30;

  /**
   * Seconds left to the requests already started.
   */
  private const int GRACE = 3;

  /**
   * Commands run after the copy: the caches of the contents know the former ones.
   */
  private const array CACHE_COMMANDS = [
    ['command' => 'austral:cache:rebuild'],
    ['command' => 'cache:pool:clear', 'pools' => ['cache.app']],
  ];

  /**
   * DemoResetCommand constructor
   *
   * @param DemoReset       $demoReset
   * @param SiteClosure     $siteClosure
   * @param LockFactory     $lockFactory
   * @param LoggerInterface $logger
   * @param string          $siteUrl
   * @param string|null     $checkUrl
   * @param string          $adminPath
   */
  public function __construct(
    private readonly DemoReset $demoReset,
    #[Autowire(service: 'austral.http.site_closure')] private readonly SiteClosure $siteClosure,
    private readonly LockFactory $lockFactory,
    private readonly LoggerInterface $logger,
    #[Autowire('%env(DEFAULT_URI)%')] private readonly string $siteUrl,
    #[Autowire('%env(default::APP_DEMO_CHECK_URL)%')] private readonly ?string $checkUrl,
    #[Autowire('%austral_admin.path%')] private readonly string $adminPath,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);
    $lock = $this->lockFactory->createLock('app.demo.reset', 3600);
    if (!$lock->acquire())
    {
      $io->warning('Another reset is running.');

      return Command::SUCCESS;
    }
    try
    {
      $this->demoReset->check();
      if ($this->demoReset->isReferenceClosed())
      {
        $io->warning('The showcase is closed: a deployment is running, it ends with a reset.');

        return Command::SUCCESS;
      }
      $start = microtime(true);
      $this->siteClosure->close(self::RETRY_AFTER);
      sleep(self::GRACE);
      $tables = $this->demoReset->reset();
      foreach (self::CACHE_COMMANDS as $command)
      {
        $this->runCommand($command, $output);
      }
      $this->siteClosure->open();
      $this->checkPages();
      $io->success(\sprintf('The copy of the visitors is reset: %d tables, %.1f seconds.', $tables, microtime(true) - $start));

      return Command::SUCCESS;
    }
    catch (\Throwable $exception)
    {
      $io->error($exception->getMessage());
      $this->logger->critical('The reset of the demo failed: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);

      return Command::FAILURE;
    }
    finally
    {
      $lock->release();
    }
  }

  /**
   * runCommand
   *
   * @param array<string, mixed> $command
   * @param OutputInterface      $output
   *
   * @return void
   *
   * @throws RuntimeException when the command fails
   * @throws \Throwable
   */
  private function runCommand(array $command, OutputInterface $output): void
  {
    $input = new ArrayInput($command);
    $input->setInteractive(false);
    if (Command::SUCCESS !== $this->getApplication()?->doRun($input, $output))
    {
      throw new RuntimeException(\sprintf('The command "%s" failed.', $command['command']));
    }
  }

  /**
   * checkPages
   * The homepage and the login page, asked to the web server of this copy: closed again when one of them fails.
   *
   * @return void
   *
   * @throws RuntimeException
   * @throws \Exception       when the file of the closure cannot be written
   */
  private function checkPages(): void
  {
    if ('' === (string) $this->checkUrl)
    {
      return;
    }
    // Without http-client, which the project does not require
    $context = stream_context_create(['http' => ['header' => 'Host: '.parse_url($this->siteUrl, \PHP_URL_HOST), 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 30]]);
    foreach (['/', "{$this->adminPath}/login"] as $path)
    {
      $stream = @fopen($this->checkUrl.$path, 'r', false, $context);
      $status = false !== $stream && 1 === preg_match('/ (\d{3})/', (string) (stream_get_meta_data($stream)['wrapper_data'][0] ?? ''), $matches) ? (int) $matches[1] : 0;
      if ($status < 200 || $status >= 400)
      {
        $this->siteClosure->close();

        throw new RuntimeException(\sprintf('The page "%s" answers %d.', $path, $status));
      }
    }
  }
}
