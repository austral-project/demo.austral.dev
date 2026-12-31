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

use App\Demo\DemoAccountInstaller;
use App\Website\CatalogInstaller;
use App\Website\ComponentInstaller;
use App\Website\ContentFiles;
use App\Website\Exception\WebsiteException;
use App\Website\SeoInstaller;
use App\Website\SiteInstaller;
use Austral\SeoBundle\Index\UrlIndex;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Install Command.
 *
 * Creates the site: its domain, the components of its blocks, its pages, its recipes, its workshops, its articles and its
 * navigations. Everything is created in a transaction, once the files are checked: after an error nothing is left, and the command
 * can be run again. On an environment that is not the production (AUSTRAL_HTTP_ENV), --host is the host of the site there. Run it again
 * at any time: what exists is not changed, except the host of the option, and the rights and the password of the demo account.
 *
 * With --reset-dates, only the sessions and their bookings are changed: their dates start again from the current day.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[AsCommand(name: 'app:install', description: 'Creates the site demo.austral.dev and its contents')]
final class InstallCommand extends Command
{
  /**
   * InstallCommand constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param ComponentInstaller     $componentInstaller
   * @param SiteInstaller          $siteInstaller
   * @param CatalogInstaller       $catalogInstaller
   * @param SeoInstaller           $seoInstaller
   * @param DemoAccountInstaller   $demoAccountInstaller
   * @param ContentFiles           $files
   * @param UrlIndex<object>       $urlIndex
   * @param string                 $environment          environment of the site (AUSTRAL_HTTP_ENV)
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ComponentInstaller $componentInstaller,
    private readonly SiteInstaller $siteInstaller,
    private readonly CatalogInstaller $catalogInstaller,
    private readonly SeoInstaller $seoInstaller,
    private readonly DemoAccountInstaller $demoAccountInstaller,
    private readonly ContentFiles $files,
    private readonly UrlIndex $urlIndex,
    #[Autowire('%env(AUSTRAL_HTTP_ENV)%')] private readonly string $environment,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this->addOption('host', null, InputOption::VALUE_REQUIRED, 'Host of the site on this environment (e.g. demo.austral.localhost)')
      ->addOption('reset-dates', null, InputOption::VALUE_NONE, 'Only moves the sessions and their bookings to the current day');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);
    $host = $this->host($input);
    try
    {
      if ($input->getOption('reset-dates'))
      {
        $io->success(\sprintf('%d sessions moved.', $this->catalogInstaller->resetDates()));

        return Command::SUCCESS;
      }
      $this->files->check();
      // The images already copied are removed at the end of the command when it fails (PendingFileRegistry of entity-file-bundle)
      $created = $this->entityManager->wrapInTransaction(fn (): array => $this->create($host));
      // A visitor may have put the former URLs in the cache before the end of the transaction
      $this->urlIndex->invalidate();
    }
    catch (WebsiteException $exception)
    {
      $io->error($exception->getMessage());

      return Command::FAILURE;
    }
    foreach ($created as $name => $count)
    {
      $io->writeln(\sprintf('%s: <info>%d</info> created.', ucfirst($name), $count));
    }
    $io->success('The site is installed.');

    return Command::SUCCESS;
  }

  /**
   * create
   *
   * @param string|null $host
   *
   * @return array<string, int> number of objects created, by name
   *
   * @throws WebsiteException when a content is not valid
   */
  private function create(?string $host): array
  {
    // The domain first: the URL of an object needs it, and the domains are read once by process
    $site = $this->siteInstaller->installDomain($host);
    $created = ['components' => \count($this->componentInstaller->install())];
    $pages = $this->siteInstaller->installPages($site);
    $created += ['pages' => \count($pages)] + $this->catalogInstaller->install();
    $this->siteInstaller->installPageBlocks($site, $pages);
    $created['SEO of the URLs'] = $this->seoInstaller->install($site);
    $created['navigations'] = $this->siteInstaller->installNavigations($site);
    $created['demo accounts'] = $this->demoAccountInstaller->install();

    return $created;
  }

  /**
   * host
   * The host of the option, null without it.
   *
   * @param InputInterface $input
   *
   * @return string|null
   *
   * @throws InvalidOptionException when the environment is the production, or when the value is not a host
   */
  private function host(InputInterface $input): ?string
  {
    $host = $input->getOption('host');
    if (null === $host)
    {
      return null;
    }
    if ('prod' === $this->environment)
    {
      throw new InvalidOptionException('The option "--host" is for another environment than the production: set AUSTRAL_HTTP_ENV (preprod, local).');
    }
    $host = \is_string($host) ? strtolower(trim($host)) : '';
    if (false === filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME))
    {
      throw new InvalidOptionException('The option "--host" must be a host, without scheme, port nor path.');
    }

    return $host;
  }
}
