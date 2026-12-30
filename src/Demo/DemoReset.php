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

namespace App\Demo;

use App\Website\CatalogInstaller;
use Austral\HttpBundle\Maintenance\SiteClosure;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Demo Reset.
 *
 * Copies the showcase over the workshop: the tables, on the same MariaDB server, and the files, from the folders of the showcase
 * mounted in the container. Nothing of the workshop is kept but the root accounts (RootAccountKeeper), so a reset that failed is
 * repaired by the next one.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DemoReset
{
  /**
   * Folders replaced: name in the reference folder => folder of the project.
   */
  private const array FOLDERS = [
    'uploads' => 'public/uploads',
    'thumbnail' => 'public/thumbnail',
    'storage' => 'storage',
  ];

  /**
   * DemoReset constructor
   *
   * @param DemoCopy               $copy
   * @param EntityManagerInterface $entityManager
   * @param RootAccountKeeper      $rootAccounts
   * @param CatalogInstaller       $catalogInstaller
   * @param SiteClosure            $siteClosure
   * @param Filesystem             $filesystem
   * @param string                 $projectDir
   * @param string                 $shareDir
   * @param string|null            $referenceDatabase
   * @param string|null            $referenceDir
   */
  public function __construct(
    private DemoCopy $copy,
    private EntityManagerInterface $entityManager,
    private RootAccountKeeper $rootAccounts,
    private CatalogInstaller $catalogInstaller,
    #[Autowire(service: 'austral.http.site_closure')] private SiteClosure $siteClosure,
    private Filesystem $filesystem,
    #[Autowire('%kernel.project_dir%')] private string $projectDir,
    #[Autowire('%kernel.share_dir%')] private string $shareDir,
    #[Autowire('%env(default::APP_DEMO_REFERENCE_DATABASE)%')] private ?string $referenceDatabase,
    #[Autowire('%env(default::APP_DEMO_REFERENCE_DIR)%')] private ?string $referenceDir,
  ) {
  }

  /**
   * check
   *
   * @return void
   *
   * @throws \LogicException when this copy must not be replaced, or when the reference is not there
   */
  public function check(): void
  {
    if (!$this->copy->isWorkshop())
    {
      throw new \LogicException('Only the copy of the visitors is reset: APP_DEMO_COPY must be "workshop".');
    }
    if (1 !== preg_match('/^\w+$/D', (string) $this->referenceDatabase) || $this->referenceDatabase === $this->connection()->getDatabase())
    {
      throw new \LogicException('APP_DEMO_REFERENCE_DATABASE must be the database of the showcase, on the same server.');
    }
    foreach (array_keys(self::FOLDERS) as $name)
    {
      if ('' === (string) $this->referenceDir || !is_dir("{$this->referenceDir}/{$name}"))
      {
        throw new \LogicException(\sprintf('APP_DEMO_REFERENCE_DIR must hold the folder "%s" of the showcase.', $name));
      }
    }
  }

  /**
   * isReferenceClosed
   * The showcase is closed during a deployment: its tables may be changing.
   *
   * @return bool
   */
  public function isReferenceClosed(): bool
  {
    return is_file("{$this->referenceDir}/share/".basename($this->shareDir).'/'.basename($this->siteClosure->getFile()));
  }

  /**
   * reset
   * The site must be closed.
   *
   * @return int Number of tables
   *
   * @throws \LogicException          when the reference has no table
   * @throws \Doctrine\DBAL\Exception when a table cannot be copied
   * @throws \Exception               when the dates cannot be moved
   */
  public function reset(): int
  {
    $this->rootAccounts->save();
    $tables = $this->copyTables();
    $this->rootAccounts->restore();
    foreach (self::FOLDERS as $name => $folder)
    {
      $this->filesystem->mkdir("{$this->projectDir}/{$folder}");
      $this->filesystem->mirror("{$this->referenceDir}/{$name}", "{$this->projectDir}/{$folder}", null, ['override' => true, 'delete' => true]);
    }
    $this->removeSessions();
    $this->entityManager->clear();
    $this->catalogInstaller->resetDates();

    return $tables;
  }

  /**
   * copyTables
   *
   * @return int
   *
   * @throws \LogicException          when the reference has no table
   * @throws \Doctrine\DBAL\Exception
   */
  private function copyTables(): int
  {
    $connection = $this->connection();
    $names = 'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = \'BASE TABLE\'';
    $tables = $connection->fetchFirstColumn($names, [$this->referenceDatabase]);
    if ([] === $tables)
    {
      throw new \LogicException(\sprintf('The database "%s" of the showcase is empty.', $this->referenceDatabase));
    }
    // The tables come in any order, with their foreign keys (which CREATE TABLE LIKE would forget)
    $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    try
    {
      foreach ($connection->fetchFirstColumn($names, [$connection->getDatabase()]) as $table)
      {
        if ($this->rootAccounts->isKept($table))
        {
          continue;
        }
        $connection->executeStatement("DROP TABLE `{$table}`");
      }
      foreach ($tables as $table)
      {
        $create = $connection->fetchNumeric("SHOW CREATE TABLE `{$this->referenceDatabase}`.`{$table}`");
        $connection->executeStatement((string) ($create[1] ?? ''));
        $connection->executeStatement("INSERT INTO `{$table}` SELECT * FROM `{$this->referenceDatabase}`.`{$table}`");
      }
    }
    finally
    {
      $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    return \count($tables);
  }

  /**
   * removeSessions
   * Only when the sessions have their own folder in the project.
   *
   * @return void
   */
  private function removeSessions(): void
  {
    $folder = (string) \ini_get('session.save_path');
    if (str_starts_with($folder, "{$this->projectDir}/") && is_dir($folder))
    {
      $this->filesystem->remove(Finder::create()->files()->in($folder)->depth(0)->name('sess_*'));
    }
  }

  /**
   * connection
   *
   * @return Connection
   */
  private function connection(): Connection
  {
    return $this->entityManager->getConnection();
  }
}
