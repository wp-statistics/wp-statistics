<?php

namespace WP_Statistics\Service\Database\Operations;

/**
 * Handles inspection of database table structure.
 *
 * This class provides functionality to inspect column and index definitions
 * from database tables.
 */
class InspectColumns extends AbstractTableOperation
{
    /**
     * Execute the structure inspection operation.
     *
     * @return self
     * @throws \RuntimeException
     */
    public function execute()
    {
        try {
            $this->ensureConnection();
            $this->validateTableName();
            $this->setFullTableName();
            $this->inspectStructure();

            return $this;
        } catch (TableUnreadableException $e) {
            // Keep the type so callers can report a damaged table instead of missing columns.
            throw $e;
        } catch (\Exception $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal exception, message is not rendered to HTML
            throw new \RuntimeException(
                sprintf("Failed to inspect table `%s`: %s", $this->tableName, $e->getMessage())
            );
        }
    }

    /**
     * Structure inspection operation.
     *
     * @return array Array of column information
     * @throws \RuntimeException
     */
    public function inspectStructure()
    {
        if (isset($this->result[$this->fullName])) {
            return $this->result[$this->fullName];
        }

        $columns = $this->wpdb->get_results(
            sprintf('SHOW COLUMNS FROM `%s`', $this->fullName),
            'ARRAY_A'
        );

        // On a failed query wpdb::get_results() returns an empty array, not null, so an
        // unreadable table (for example one "marked as crashed") used to look like a
        // table with no columns. Check the DB error first and never cache a failed read.
        if (!empty($this->wpdb->last_error)) {
            throw new TableUnreadableException($this->tableName, $this->wpdb->last_error);
        }

        if (!is_array($columns) || empty($columns)) {
            // A real table always has at least one column.
            throw new TableUnreadableException($this->tableName, 'SHOW COLUMNS returned no columns.');
        }

        $this->result[$this->fullName] = $columns;

        return $this->result[$this->fullName];
    }

    /**
     * Get the operation result.
     *
     * @return array|null Array of column information or null if not executed
     */
    public function getResult()
    {
        return isset($this->result[$this->fullName]) ? $this->result[$this->fullName] : null;
    }
} 