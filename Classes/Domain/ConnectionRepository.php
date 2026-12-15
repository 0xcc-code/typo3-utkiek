<?php

declare(strict_types=1);

namespace Utkiek\Utkiek\Domain;

use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads and writes the table tx_utkiek_connection.
 */
class ConnectionRepository
{
    private const TABLE = 'tx_utkiek_connection';

    /** @var array<string, Connection|null> */
    private array $loaded = [];

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    /**
     * The stored connection of a website, or null.
     */
    public function findBySite(string $siteIdentifier): ?Connection
    {
        if (array_key_exists($siteIdentifier, $this->loaded)) {
            return $this->loaded[$siteIdentifier];
        }
        $connection = null;
        try {
            $row = $this->connectionPool->getConnectionForTable(self::TABLE)
                ->select(['*'], self::TABLE, ['site_identifier' => $siteIdentifier], [], [], 1)
                ->fetchAssociative();
            if (is_array($row)) {
                $connection = Connection::fromRow($row);
            }
        } catch (\Throwable) {
            // Table not there yet (database not updated after the installation).
            return null;
        }
        return $this->loaded[$siteIdentifier] = $connection;
    }

    public function save(Connection $connection): void
    {
        $database = $this->connectionPool->getConnectionForTable(self::TABLE);
        $row = $connection->toRow();
        $row['tstamp'] = time();
        if ($connection->uid === 0) {
            $existing = $database->select(['uid'], self::TABLE, ['site_identifier' => $connection->siteIdentifier], [], [], 1)->fetchOne();
            $connection->uid = (int)$existing;
        }
        if ($connection->uid > 0) {
            $database->update(self::TABLE, $row, ['uid' => $connection->uid]);
        } else {
            $row['crdate'] = $row['tstamp'];
            $database->insert(self::TABLE, $row);
            $connection->uid = (int)$database->lastInsertId();
        }
        $this->loaded[$connection->siteIdentifier] = $connection;
    }

    public function delete(string $siteIdentifier): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->delete(self::TABLE, ['site_identifier' => $siteIdentifier]);
        unset($this->loaded[$siteIdentifier]);
    }
}
