<?php

namespace WP_Statistics\Tests\Service\Database;

use WP_STATISTICS\DB;
use WP_Statistics\Service\Admin\Optimization\OptimizationActions;
use WP_Statistics\Service\Database\DatabaseFactory;
use WP_Statistics\Service\Database\Managers\SchemaMaintainer;
use WP_Statistics\Service\Database\Managers\TableHealth;
use WP_UnitTestCase;

/**
 * A wpdb that behaves like MySQL/MariaDB with one MyISAM table "marked as crashed".
 *
 * Every query that touches the crashed table fails with the real crash message,
 * until REPAIR TABLE "fixes" it (when $repairWorks is true). All other queries
 * go to the real test database connection.
 */
class Crashed_Table_Wpdb extends \wpdb
{
    /** @var \wpdb */
    public $real;

    /** @var string Full name of the crashed table. */
    public $crashedTable;

    /** @var bool */
    public $crashed = true;

    /** @var bool Whether REPAIR TABLE succeeds. */
    public $repairWorks = true;

    /** @var string Storage engine reported for the crashed table. */
    public $engine = 'MyISAM';

    /** @var string[] Statements seen, for assertions. */
    public $seen = [];

    public function __construct(\wpdb $real, $crashedTable)
    {
        parent::__construct(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

        $this->real         = $real;
        $this->crashedTable = $crashedTable;
        $this->set_prefix($real->prefix);
    }

    public function crashMessage()
    {
        return sprintf("Table '%s' is marked as crashed and last (automatic?) repair failed", $this->crashedTable);
    }

    public function query($query)
    {
        $this->flush();
        $this->last_query = $query;

        // Only queries that use the table as a table, not ones that merely mention its
        // name in a value (such as the saved repair message in wp_options).
        $name         = preg_quote($this->crashedTable, '/');
        $touchesTable = (bool)preg_match('/(`' . $name . '`|\b(FROM|TABLE|JOIN|INTO|UPDATE)\s+' . $name . '\b)/i', $query);

        if (stripos($query, 'information_schema.TABLES') !== false && strpos($query, "'" . $this->crashedTable . "'") !== false) {
            $this->last_result = [(object)['ENGINE' => $this->engine]];
            $this->num_rows    = 1;
            return 1;
        }

        if ($touchesTable && preg_match('/^\s*(REPAIR|CHECK) TABLE/i', $query, $m)) {
            $op           = strtolower($m[1]);
            $this->seen[] = strtoupper($m[1]) . ' TABLE';

            if ($op === 'repair' && $this->repairWorks) {
                $this->crashed = false;
            }

            if ($this->crashed) {
                $rows = [
                    ['Msg_type' => 'error', 'Msg_text' => "Can't create new tempfile: '" . $this->crashedTable . ".TMD'"],
                    ['Msg_type' => 'status', 'Msg_text' => 'Operation failed'],
                ];
            } else {
                $rows = [['Msg_type' => 'status', 'Msg_text' => 'OK']];
            }

            $this->last_result = [];
            foreach ($rows as $row) {
                $this->last_result[] = (object)array_merge(['Table' => DB_NAME . '.' . $this->crashedTable, 'Op' => $op], $row);
            }
            $this->num_rows = count($this->last_result);
            return $this->num_rows;
        }

        if ($touchesTable && $this->crashed && stripos($query, 'SHOW TABLES') === false) {
            $this->last_error = $this->crashMessage();
            return false;
        }

        $result = $this->real->query($query);

        $this->last_result   = $this->real->last_result;
        $this->last_error    = $this->real->last_error;
        $this->num_rows      = $this->real->num_rows;
        $this->rows_affected = $this->real->rows_affected;
        $this->insert_id     = $this->real->insert_id;

        return $result;
    }
}

/**
 * Issue #1276: a crashed visitor_relationships table was reported as four
 * missing columns and "Repair Schema Issues" could never fix it.
 */
class Test_CrashedTableRepair extends WP_UnitTestCase
{
    /** @var \wpdb */
    private $originalWpdb;

    /** @var Crashed_Table_Wpdb|null */
    private $crashedWpdb;

    public function setUp(): void
    {
        parent::setUp();

        global $wpdb;
        $this->originalWpdb = $wpdb;

        $this->resetCaches();
    }

    public function tearDown(): void
    {
        if ($this->crashedWpdb) {
            $GLOBALS['wpdb'] = $this->originalWpdb;
            $this->crashedWpdb->close();
            $this->crashedWpdb = null;
        }

        $this->resetCaches();

        parent::tearDown();
    }

    private function resetCaches()
    {
        delete_transient('wp_statistics_schema_check_success');

        // Operation instances are kept per request and some keep the $wpdb they were built
        // with; drop them so no test keeps the fake connection of another test.
        $instances = new \ReflectionProperty(DatabaseFactory::class, 'operationInstance');
        $instances->setAccessible(true);
        $instances->setValue(null, []);
    }

    private function crashTable()
    {
        $this->crashedWpdb = new Crashed_Table_Wpdb($this->originalWpdb, DB::table('visitor_relationships'));
        $GLOBALS['wpdb']   = $this->crashedWpdb;

        return $this->crashedWpdb;
    }

    private function issuesFor($result, $table)
    {
        return array_values(array_filter($result['issues'], function ($issue) use ($table) {
            return $issue['table'] === $table;
        }));
    }

    /**
     * Failed repairs for one table. Other plugin tables may be missing in CI and get
     * created by the same repair run, so never assume our table is the only entry.
     */
    private function failuresFor($result, $table)
    {
        return array_values(array_filter($result['failed'], function ($failure) use ($table) {
            return ($failure['issue']['table'] ?? '') === $table;
        }));
    }

    public function test_crash_messages_are_recognised()
    {
        $this->assertTrue(TableHealth::isCrashError("Table 'wp_statistics_visitor_relationships' is marked as crashed and last (automatic?) repair failed"));
        $this->assertTrue(TableHealth::isCrashError("Incorrect key file for table 'x'; try to repair it"));
        $this->assertTrue(TableHealth::isCrashError('Got error 145 from storage engine'));
        $this->assertFalse(TableHealth::isCrashError("Table 'x' doesn't exist"));
        $this->assertFalse(TableHealth::isCrashError(''));
    }

    public function test_crashed_table_is_reported_as_damaged_not_missing_columns()
    {
        $db = $this->crashTable();

        $result = SchemaMaintainer::check(true);
        $issues = $this->issuesFor($result, 'visitor_relationships');

        $this->assertSame('warning', $result['status']);
        $this->assertCount(1, $issues, 'One damaged-table issue, no missing-column issues.');
        $this->assertSame('table_crashed', $issues[0]['type']);
        $this->assertSame($db->crashMessage(), $issues[0]['message']);

        foreach ($result['issues'] as $issue) {
            $this->assertNotSame('missing_column', $issue['type']);
        }
    }

    public function test_healthy_table_still_reports_real_missing_columns()
    {
        global $wpdb;

        $table = DB::table('visitor_relationships');
        $wpdb->query("ALTER TABLE `{$table}` DROP COLUMN `date`");

        try {
            $result = SchemaMaintainer::check(true);
            $issues = $this->issuesFor($result, 'visitor_relationships');

            $this->assertCount(1, $issues);
            $this->assertSame('missing_column', $issues[0]['type']);
            $this->assertSame('date', $issues[0]['column']);
        } finally {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `date` datetime NOT NULL");
        }
    }

    public function test_repair_runs_repair_and_check_table_and_fixes_it()
    {
        $db = $this->crashTable();

        $result = SchemaMaintainer::repair(true, true);

        $this->assertSame(['REPAIR TABLE', 'CHECK TABLE'], $db->seen);
        $this->assertSame([], $this->failuresFor($result, 'visitor_relationships'));
        $this->assertSame('table_crashed', $this->issuesFor(['issues' => $result['fixed']], 'visitor_relationships')[0]['type']);

        // Readable again: the next check is clean for this table.
        $this->assertSame([], $this->issuesFor(SchemaMaintainer::check(true), 'visitor_relationships'));
    }

    public function test_failed_repair_reports_the_database_message()
    {
        $db              = $this->crashTable();
        $db->repairWorks = false;

        $result = SchemaMaintainer::repair(true, true);

        $this->assertSame('partial', $result['status']);
        $this->assertSame(['REPAIR TABLE'], $db->seen, 'CHECK TABLE is skipped when REPAIR TABLE fails.');
        $this->assertStringContainsString("Can't create new tempfile", $this->failuresFor($result, 'visitor_relationships')[0]['message']);

        $message = OptimizationActions::getRepairFailureMessage($result);
        $this->assertStringContainsString('Table ' . $db->crashedTable . ' could not be repaired. Database said:', $message);
        $this->assertStringNotContainsString('—', $message);
    }

    public function test_innodb_is_never_sent_to_repair_table()
    {
        $db         = $this->crashTable();
        $db->engine = 'InnoDB';

        $result = TableHealth::repair('visitor_relationships');

        $this->assertFalse($result['success']);
        $this->assertSame([], $db->seen);
        $this->assertStringContainsString('InnoDB', $result['message']);
    }

    public function test_plugin_update_does_not_run_repair_table()
    {
        $db = $this->crashTable();

        $result = SchemaMaintainer::repair(true);

        $this->assertSame([], $db->seen);
        $this->assertSame([], $this->issuesFor(['issues' => $result['fixed']], 'visitor_relationships'));
        $this->assertSame([], $this->failuresFor($result, 'visitor_relationships'));
    }

    public function test_settings_screen_says_the_table_is_damaged()
    {
        $db = $this->crashTable();
        SchemaMaintainer::check(true);

        $html = $this->renderUpdatesTemplate();

        $this->assertStringContainsString('Table ' . $db->crashedTable . ' is damaged (crashed). Click Repair to fix it.', $html);
        $this->assertStringContainsString('Database said: ' . esc_html($db->crashMessage()), $html);
        $this->assertStringNotContainsString('Missing column', $html);
    }

    private function renderUpdatesTemplate()
    {
        ob_start();
        include WP_STATISTICS_DIR . 'includes/admin/templates/optimization/updates.php';

        return ob_get_clean();
    }
}
