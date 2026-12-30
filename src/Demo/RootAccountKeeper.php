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

use App\Entity\Austral\SecurityBundle\Passkey;
use App\Entity\Austral\SecurityBundle\User;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Root Account Keeper.
 *
 * The root accounts log in to the workshop, which is replaced every hour: without this, their password, their two-factor
 * authentication and their passkeys would come back to those of the showcase, less protected.
 *
 * They are put aside in two tables before the reset and given back after it. These tables outlive a reset that failed: the next one
 * uses them again. Only an account that is root in the showcase too is kept: a root account made in the workshop disappears.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RootAccountKeeper
{
  private const string PREFIX = 'app_demo_kept_';

  /**
   * Columns of an account that always come from the showcase. The file of the avatar is not kept.
   */
  private const array SHOWCASE_COLUMNS = ['id', 'type_user', 'is_active', 'avatar', 'cropper_data', 'created'];

  /**
   * RootAccountKeeper constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private EntityManagerInterface $entityManager)
  {
  }

  /**
   * isKept
   *
   * @param string $table
   *
   * @return bool true for a table of this service, that the reset must not remove
   */
  public function isKept(string $table): bool
  {
    return str_starts_with($table, self::PREFIX);
  }

  /**
   * save
   * Before the reset. Nothing changes when the accounts of a reset that failed are still there: the tables may be gone since.
   *
   * @return void
   *
   * @throws \Doctrine\DBAL\Exception
   */
  public function save(): void
  {
    $connection = $this->entityManager->getConnection();
    [$users, $passkeys] = $this->tables();
    if ([] !== $this->columns(self::PREFIX.$users) || [] === $this->columns($users) || [] === $this->columns($passkeys))
    {
      return;
    }
    $renames = [];
    foreach ([$users => 'type_user = ?', $passkeys => "user_id IN (SELECT id FROM `{$users}` WHERE type_user = ?)"] as $table => $where)
    {
      $kept = self::PREFIX.$table;
      $connection->executeStatement("DROP TABLE IF EXISTS `{$kept}_new`");
      $connection->executeStatement("CREATE TABLE `{$kept}_new` AS SELECT * FROM `{$table}` WHERE {$where}", [UserInterface::USER_TYPE_ROOT]);
      $renames[] = "`{$kept}_new` TO `{$kept}`";
    }
    // Together, once both are complete
    $connection->executeStatement('RENAME TABLE '.implode(', ', $renames));
  }

  /**
   * restore
   * After the reset.
   *
   * @return void
   *
   * @throws \Doctrine\DBAL\Exception
   * @throws \Throwable
   */
  public function restore(): void
  {
    $connection = $this->entityManager->getConnection();
    [$users, $passkeys] = $this->tables();
    $keptUsers = self::PREFIX.$users;
    $keptPasskeys = self::PREFIX.$passkeys;
    if ([] === $this->columns($keptUsers))
    {
      return;
    }
    // The columns of both: a deployment may have changed the tables of the showcase
    $changes = implode(', ', array_map(
      static fn (string $column): string => "account.`{$column}` = kept.`{$column}`",
      array_diff(array_intersect($this->columns($users), $this->columns($keptUsers)), self::SHOWCASE_COLUMNS),
    ));
    $columns = '`'.implode('`, `', array_intersect($this->columns($passkeys), $this->columns($keptPasskeys))).'`';
    $accounts = "SELECT account.id FROM `{$users}` account INNER JOIN `{$keptUsers}` kept ON kept.id = account.id WHERE account.type_user = ?";
    $connection->transactional(static function (Connection $connection) use ($users, $keptUsers, $passkeys, $keptPasskeys, $changes, $columns, $accounts): void {
      $root = [UserInterface::USER_TYPE_ROOT];
      $connection->executeStatement("UPDATE `{$users}` account INNER JOIN `{$keptUsers}` kept ON kept.id = account.id SET {$changes} WHERE account.type_user = ?", $root);
      $connection->executeStatement("DELETE FROM `{$passkeys}` WHERE user_id IN ({$accounts})", $root);
      $connection->executeStatement("INSERT INTO `{$passkeys}` ({$columns}) SELECT {$columns} FROM `{$keptPasskeys}` WHERE user_id IN ({$accounts})", $root);
    });
    $connection->executeStatement("DROP TABLE `{$keptUsers}`, `{$keptPasskeys}`");
  }

  /**
   * tables
   *
   * @return array{string, string} of the accounts and of the passkeys
   */
  private function tables(): array
  {
    return [
      $this->entityManager->getClassMetadata(User::class)->getTableName(),
      $this->entityManager->getClassMetadata(Passkey::class)->getTableName(),
    ];
  }

  /**
   * columns
   *
   * @param string $table
   *
   * @return list<string> empty when the table does not exist
   *
   * @throws \Doctrine\DBAL\Exception
   */
  private function columns(string $table): array
  {
    /** @var list<string> $columns */
    $columns = $this->entityManager->getConnection()->fetchFirstColumn('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position', [$table]);

    return $columns;
  }
}
