<?php

namespace WP_Statistics\Service\Database\Operations;

/**
 * Thrown when the database cannot read a table's structure.
 *
 * A table that cannot be read (for example a MyISAM or Aria table that is
 * "marked as crashed") must never be treated as a table with missing columns.
 * This exception carries the raw database error so callers can tell the user
 * what really happened.
 */
class TableUnreadableException extends \RuntimeException
{
    /**
     * Short table name (without prefix), e.g. "visitor_relationships".
     *
     * @var string
     */
    private $table;

    /**
     * The raw database error message.
     *
     * @var string
     */
    private $dbError;

    /**
     * @param string $table Short table name.
     * @param string $dbError Raw database error message.
     */
    public function __construct($table, $dbError)
    {
        $this->table   = (string)$table;
        $this->dbError = (string)$dbError;

        parent::__construct(sprintf('Could not read table `%s`: %s', $this->table, $this->dbError));
    }

    /**
     * @return string
     */
    public function getTable()
    {
        return $this->table;
    }

    /**
     * @return string
     */
    public function getDbError()
    {
        return $this->dbError;
    }
}
