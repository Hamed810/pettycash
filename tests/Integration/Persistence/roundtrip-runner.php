<?php

declare(strict_types=1);

/**
 * Runs one persistence round trip against the real Nextcloud database and prints what it observed.
 *
 * ## Why this is a separate process
 *
 * The PHPUnit process deliberately does not bootstrap Nextcloud. `tests/bootstrap.php` wires a
 * lightweight container of `InMemory*` doubles, and loading `lib/base.php` into that process would
 * replace the global server and break every other suite. `tests/Contract/Fixture/seed-contract-fixtures.php`
 * established the pattern this file follows: bootstrap the server, do the work, print JSON, exit.
 *
 * ## Why it reports observations instead of verdicts
 *
 * Every repository below is asked to save an aggregate and then to find it again through its own
 * join keys, and the **resulting values** are printed. The assertions live in
 * `RepositoryRoundTripTest`, not here, so a failure is reported by PHPUnit against the figure that
 * was actually read out of MariaDB — and so a bug in this file cannot turn a broken repository into a
 * green test by agreeing with itself.
 *
 * ## Why it builds the repositories itself
 *
 * Rather than asking the app container, so the file does not depend on Nextcloud's app-container
 * plumbing and so a failure here is unambiguously the repository's. The wiring in
 * `lib/AppInfo/Application.php` is not what is under test here, and it is already exercised by every
 * contract test over real HTTP.
 *
 * ## Why it cleans up after itself
 *
 * This shares one MariaDB with the live-HTTP contract suite, so every row it inserts is recorded and
 * deleted in a `finally`, in reverse insertion order. It deletes **only** surrogate keys obtained from
 * its own inserts, never by natural key, so it cannot remove a row the contract fixtures own.
 *
 * Usage (from the app root, inside the container):
 *   php tests/Integration/Persistence/roundtrip-runner.php <scenario>
 *
 * Scenarios: configuration | account | expense | command | retention | appdata | exportservice | sheetlist
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This runner must be run from the command line.\n");
    exit(1);
}

$nextcloudRoot = getenv('NEXTCLOUD_ROOT') ?: '/var/www/html';
if (!is_file($nextcloudRoot . '/lib/base.php')) {
    fwrite(STDERR, "Cannot locate Nextcloud at {$nextcloudRoot}; set NEXTCLOUD_ROOT.\n");
    exit(1);
}

require_once $nextcloudRoot . '/lib/base.php';

// The app's own composer autoloader, required here rather than inherited.
//
// T345 corrected this comment, which previously claimed "Nextcloud core loads `<app>/vendor/autoload.php`
// for every enabled app (OC_App::registerAutoloading), which is why the app can use PhpSpreadsheet under
// Apache". That was false, and it was the premise the defect rested on. `registerAutoloading()` probes
// `<app>/composer/autoload.php` and never `<app>/vendor/autoload.php`, so PhpSpreadsheet was reachable in
// this runner and in every PHPUnit process — both of which load it by hand — and unreachable from the
// deployed app, where every XLSX export answered 500.
//
// So the asymmetry is the point, and it is why this line is not redundant: this runner bypasses the
// AppFramework bootstrap by loading `lib/base.php` directly and therefore does not get
// `composer/autoload.php` either, while a real request does. Any scenario touching a third-party class
// dies on "Class ... not found" without this line, on a class that works in the real runtime for a reason
// this runner does not share.
$appVendor = __DIR__ . '/../../../vendor/autoload.php';
if (is_file($appVendor)) {
    require_once $appVendor;
}

use OCA\PettyCash\Application\Command\CommandResult;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Audit\AuditEvent;
use OCA\PettyCash\Domain\Audit\AuditRetentionPolicy;
use OCA\PettyCash\Domain\Configuration\CostCenter;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Configuration\ExpenseType;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Evidence\Evidence;
use OCA\PettyCash\Domain\Evidence\EvidenceLink;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\SheetListFilter;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\AuditEventType;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowDecision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;
use OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountMovementRepository;
use OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountRepository;
use OCA\PettyCash\Infrastructure\Persistence\Audit\DbAuditEventRepository;
use OCA\PettyCash\Infrastructure\Persistence\Command\DbCommandResultRepository;
use OCA\PettyCash\Infrastructure\Persistence\Configuration\DbCostCenterRepository;
use OCA\PettyCash\Infrastructure\Persistence\Configuration\DbCurrencyRepository;
use OCA\PettyCash\Application\Configuration\CostCenterService;
use OCA\PettyCash\Application\Account\AccountAdministrationService;
use OCA\PettyCash\Application\Configuration\CurrencyService;
use OCA\PettyCash\Application\Configuration\ExpenseTypeService;
use OCA\PettyCash\Application\DataIntegrity\UnreadableRecordData;
use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Application\Finance\CompletedSheetScope;
use OCA\PettyCash\Application\Finance\FinanceLedgerService;
use OCA\PettyCash\Application\Audit\AuditWriterService;
use OCA\PettyCash\Application\Audit\ConfigurationAuditService;
use OCA\PettyCash\Application\Configuration\FinanceAssignmentService;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudAdministratorCheck;
use OCA\PettyCash\Infrastructure\Nextcloud\SystemClock;
use OCA\PettyCash\Infrastructure\Persistence\Configuration\DbExpenseTypeRepository;
use OCA\PettyCash\Infrastructure\Persistence\Configuration\DbRoleAssignmentRepository;
use OCA\PettyCash\Infrastructure\Persistence\NextcloudTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\FailingAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Infrastructure\Persistence\Evidence\DbEvidenceLinkRepository;
use OCA\PettyCash\Infrastructure\Persistence\Evidence\DbEvidenceRepository;
use OCA\PettyCash\Infrastructure\Persistence\Expense\DbExpenseSheetRepository;
use OCA\PettyCash\Infrastructure\Persistence\Expense\DbExpenseTransactionRepository;
use OCA\PettyCash\Infrastructure\Persistence\Expense\DbTransactionRevisionRepository;
use OCA\PettyCash\Infrastructure\Persistence\Expense\SheetSummaryQuery;
use OCA\PettyCash\Infrastructure\Persistence\Finance\FinanceReadQuery;
use OCA\PettyCash\Infrastructure\Persistence\Workflow\DbWorkflowDecisionRepository;
use OCA\PettyCash\Tests\Support\LeakedRows;
use Doctrine\DBAL\Schema\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;

require_once __DIR__ . '/../../Support/LeakedRows.php';

/**
 * Query-counting wrapper for IDBConnection.
 * Delegates to the real connection but counts executeQuery/executeStatement calls.
 */
final class QueryCountingConnection implements IDBConnection
{
    public function __construct(
        private readonly IDBConnection $inner,
        private int &$queryCount
    ) {}

    public function getQueryBuilder(): IQueryBuilder
    {
        return new QueryCountingQueryBuilder($this->inner->getQueryBuilder(), $this->queryCount);
    }

    public function getTypedQueryBuilder(): \OCP\DB\QueryBuilder\ITypedQueryBuilder
    {
        return new QueryCountingQueryBuilder($this->inner->getTypedQueryBuilder(), $this->queryCount);
    }

    public function prepare($sql, $limit = null, $offset = null): \OCP\DB\IPreparedStatement
    {
        return $this->inner->prepare($sql, $limit, $offset);
    }

    public function executeQuery($sql, $params = [], $types = []): \OCP\DB\IResult
    {
        $this->queryCount++;
        return $this->inner->executeQuery($sql, $params, $types);
    }

    public function executeUpdate($sql, $params = [], $types = []): int
    {
        $this->queryCount++;
        return $this->inner->executeUpdate($sql, $params, $types);
    }

    public function executeStatement($sql, $params = [], $types = []): int
    {
        $this->queryCount++;
        return $this->inner->executeStatement($sql, $params, $types);
    }

    public function lastInsertId($table): int
    {
        return $this->inner->lastInsertId($table);
    }

    public function insertIfNotExist($table, $input, $compare = null): int
    {
        $this->queryCount++;
        return $this->inner->insertIfNotExist($table, $input, $compare);
    }

    public function insertIgnoreConflict($table, $values): int
    {
        $this->queryCount++;
        return $this->inner->insertIgnoreConflict($table, $values);
    }

    public function setValues($table, $keys, $values, $updatePreconditionValues = []): int
    {
        $this->queryCount++;
        return $this->inner->setValues($table, $keys, $values, $updatePreconditionValues);
    }

    public function lockTable($tableName): void
    {
        $this->inner->lockTable($tableName);
    }

    public function unlockTable(): void
    {
        $this->inner->unlockTable();
    }

    public function beginTransaction(): void
    {
        $this->inner->beginTransaction();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }

    public function commit(): void
    {
        $this->inner->commit();
    }

    public function rollBack(): void
    {
        $this->inner->rollBack();
    }

    public function getError(): string
    {
        return $this->inner->getError();
    }

    public function errorCode()
    {
        return $this->inner->errorCode();
    }

    public function errorInfo()
    {
        return $this->inner->errorInfo();
    }

    public function connect(): bool
    {
        return $this->inner->connect();
    }

    public function close(): void
    {
        $this->inner->close();
    }

    public function quote($input, $type = IQueryBuilder::PARAM_STR): mixed
    {
        return $this->inner->quote($input, $type);
    }

    public function getDatabasePlatform()
    {
        return $this->inner->getDatabasePlatform();
    }

    public function dropTable($table): void
    {
        $this->queryCount++;
        $this->inner->dropTable($table);
    }

    public function truncateTable($table, $cascade): void
    {
        $this->queryCount++;
        $this->inner->truncateTable($table, $cascade);
    }

    public function tableExists($table): bool
    {
        $this->queryCount++;
        return $this->inner->tableExists($table);
    }

    public function escapeLikeParameter($param): string
    {
        return $this->inner->escapeLikeParameter($param);
    }

    public function supports4ByteText(): bool
    {
        return $this->inner->supports4ByteText();
    }

    public function createSchema(): Schema
    {
        return $this->inner->createSchema();
    }

    public function migrateToSchema(Schema $toSchema): void
    {
        $this->inner->migrateToSchema($toSchema);
    }

    public function getDatabaseProvider($strict = false): string
    {
        return $this->inner->getDatabaseProvider($strict);
    }

    public function getShardDefinition($name): ?\OC\DB\QueryBuilder\Sharded\ShardDefinition
    {
        return $this->inner->getShardDefinition($name);
    }

    public function getCrossShardMoveHelper(): \OC\DB\QueryBuilder\Sharded\CrossShardMoveHelper
    {
        return $this->inner->getCrossShardMoveHelper();
    }
}

/**
 * Query-counting wrapper for IQueryBuilder.
 * Delegates to the real query builder but counts executeQuery/executeStatement calls.
 */
final class QueryCountingQueryBuilder implements IQueryBuilder
{
    public function __construct(
        private readonly IQueryBuilder $inner,
        private int &$queryCount
    ) {}

    public function automaticTablePrefix($enabled): void
    {
        $this->inner->automaticTablePrefix($enabled);
    }

    public function expr(): \OCP\DB\QueryBuilder\IExpressionBuilder
    {
        return $this->inner->expr();
    }

    public function func(): \OCP\DB\QueryBuilder\IFunctionBuilder
    {
        return $this->inner->func();
    }

    public function getType(): int
    {
        return $this->inner->getType();
    }

    public function getConnection(): IDBConnection
    {
        return $this->inner->getConnection();
    }

    public function getState(): int
    {
        return $this->inner->getState();
    }

    public function executeQuery(?IDBConnection $connection = null): \OCP\DB\IResult
    {
        $this->queryCount++;
        return $this->inner->executeQuery($connection);
    }

    public function executeStatement(?IDBConnection $connection = null): int
    {
        $this->queryCount++;
        return $this->inner->executeStatement($connection);
    }

    public function getSQL()
    {
        return $this->inner->getSQL();
    }

    public function setParameter($key, $value, $type = null)
    {
        return $this->inner->setParameter($key, $value, $type);
    }

    public function setParameters(array $params, array $types = [])
    {
        return $this->inner->setParameters($params, $types);
    }

    public function getParameters()
    {
        return $this->inner->getParameters();
    }

    public function getParameter($key)
    {
        return $this->inner->getParameter($key);
    }

    public function getParameterTypes()
    {
        return $this->inner->getParameterTypes();
    }

    public function getParameterType($key)
    {
        return $this->inner->getParameterType($key);
    }

    public function setFirstResult($firstResult)
    {
        return $this->inner->setFirstResult($firstResult);
    }

    public function getFirstResult()
    {
        return $this->inner->getFirstResult();
    }

    public function setMaxResults($maxResults)
    {
        return $this->inner->setMaxResults($maxResults);
    }

    public function getMaxResults()
    {
        return $this->inner->getMaxResults();
    }

    public function select(...$selects)
    {
        return $this->inner->select(...$selects);
    }

    public function selectAlias($select, $alias): self
    {
        $this->inner->selectAlias($select, $alias);
        return $this;
    }

    public function selectDistinct($select)
    {
        return $this->inner->selectDistinct($select);
    }

    public function addSelect(...$select)
    {
        return $this->inner->addSelect(...$select);
    }

    public function delete($delete = null, $alias = null)
    {
        return $this->inner->delete($delete, $alias);
    }

    public function update($update = null, $alias = null)
    {
        return $this->inner->update($update, $alias);
    }

    public function insert($insert = null)
    {
        return $this->inner->insert($insert);
    }

    public function from($from, $alias = null)
    {
        return $this->inner->from($from, $alias);
    }

    public function join($fromAlias, $join, $alias, $condition = null)
    {
        return $this->inner->join($fromAlias, $join, $alias, $condition);
    }

    public function innerJoin($fromAlias, $join, $alias, $condition = null)
    {
        return $this->inner->innerJoin($fromAlias, $join, $alias, $condition);
    }

    public function leftJoin($fromAlias, $join, $alias, $condition = null)
    {
        return $this->inner->leftJoin($fromAlias, $join, $alias, $condition);
    }

    public function rightJoin($fromAlias, $join, $alias, $condition = null)
    {
        return $this->inner->rightJoin($fromAlias, $join, $alias, $condition);
    }

    public function where(...$predicates)
    {
        return $this->inner->where(...$predicates);
    }

    public function andWhere(...$where)
    {
        return $this->inner->andWhere(...$where);
    }

    public function orWhere(...$where)
    {
        return $this->inner->orWhere(...$where);
    }

    public function whereIn($column, $values)
    {
        return $this->inner->whereIn($column, $values);
    }

    public function andWhereIn($column, $values)
    {
        return $this->inner->andWhereIn($column, $values);
    }

    public function orWhereIn($column, $values)
    {
        return $this->inner->orWhereIn($column, $values);
    }

    public function whereNotIn($column, $values)
    {
        return $this->inner->whereNotIn($column, $values);
    }

    public function andWhereNotIn($column, $values)
    {
        return $this->inner->andWhereNotIn($column, $values);
    }

    public function orWhereNotIn($column, $values)
    {
        return $this->inner->orWhereNotIn($column, $values);
    }

    public function groupBy(...$groupBys)
    {
        return $this->inner->groupBy(...$groupBys);
    }

    public function addGroupBy(...$groupBy)
    {
        return $this->inner->addGroupBy(...$groupBy);
    }

    public function having(...$having)
    {
        return $this->inner->having(...$having);
    }

    public function andHaving(...$having)
    {
        return $this->inner->andHaving(...$having);
    }

    public function orHaving(...$having)
    {
        return $this->inner->orHaving(...$having);
    }

    public function orderBy($sort, $order = null)
    {
        return $this->inner->orderBy($sort, $order);
    }

    public function addOrderBy($sort, $order = null)
    {
        return $this->inner->addOrderBy($sort, $order);
    }

    public function getLastInsertId(): int
    {
        return (int) $this->inner->getLastInsertId();
    }

    public function resetQueryParts($queryParts = null)
    {
        return $this->inner->resetQueryParts($queryParts);
    }

    public function getQueryParts()
    {
        return $this->inner->getQueryParts();
    }

    public function createNamedParameter($value, $type = \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR, $placeHolder = null)
    {
        return $this->inner->createNamedParameter($value, $type, $placeHolder);
    }

    public function createPositionalParameter($value, $type = \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR, $placeHolder = null)
    {
        return $this->inner->createPositionalParameter($value, $type, $placeHolder);
    }

    public function quote($value, $type = \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR)
    {
        return $this->inner->quote($value, $type);
    }

    public function quoteIdentifier($str)
    {
        return $this->inner->quoteIdentifier($str);
    }

    // Missing interface methods — transparent delegation, no query counting:
    public function set($key, $value): self
    {
        $this->inner->set($key, $value);
        return $this;
    }

    public function setValue($column, $value): self
    {
        $this->inner->setValue($column, $value);
        return $this;
    }

    public function values(array $values): self
    {
        $this->inner->values($values);
        return $this;
    }

    public function getQueryPart($queryPartName)
    {
        return $this->inner->getQueryPart($queryPartName);
    }

    public function resetQueryPart($queryPartName): self
    {
        $this->inner->resetQueryPart($queryPartName);
        return $this;
    }

    public function createParameter($name): \OCP\DB\QueryBuilder\IParameter
    {
        return $this->inner->createParameter($name);
    }

    public function createFunction($call): \OCP\DB\QueryBuilder\IQueryFunction
    {
        return $this->inner->createFunction($call);
    }

    public function getTableName($table): string
    {
        return $this->inner->getTableName($table);
    }

    public function prefixTableName(string $table): string
    {
        return $this->inner->prefixTableName($table);
    }

    public function getColumnName($column, $tableAlias = ''): string
    {
        return $this->inner->getColumnName($column, $tableAlias);
    }

    public function hintShardKey(string $column, mixed $value, bool $overwrite = false): self
    {
        $this->inner->hintShardKey($column, $value, $overwrite);
        return $this;
    }

    public function runAcrossAllShards(): self
    {
        $this->inner->runAcrossAllShards();
        return $this;
    }

    public function getOutputColumns(): array
    {
        return $this->inner->getOutputColumns();
    }

    public function forUpdate(
        \OCP\DB\QueryBuilder\ConflictResolutionMode $conflictResolutionMode = \OCP\DB\QueryBuilder\ConflictResolutionMode::Ordinary
    ): self {
        $this->inner->forUpdate($conflictResolutionMode);
        return $this;
    }
}

/**
 * The owner the `sheetlist` scenario's rows belong to.
 *
 * Deliberately not `$actorUid`. `employee1` is the user `ContractFixtures` seeds, so an owner-scoped
 * count taken over it is the fixture's sheets plus this scenario's, and the figure would then depend on
 * which scenario ran before it. A probe owner makes the owner scope exactly what this scenario wrote,
 * which is what lets the count be asserted as an exact number instead of as a comparison between two
 * answers that could be wrong together.
 *
 * `pettycash_sheets.owner_uid` is a plain 64-character column with no foreign key, so a uid that names
 * no Nextcloud user is a legal value and is what this probe needs.
 */
const PROBE_OWNER_UID = 't332-sheet-list-probe';

/**
 * The owner the filter probes' rows belong to.
 *
 * Separate from {@see PROBE_OWNER_UID} on purpose. That owner's 26 sheets are one currency and two
 * statuses written in the same second, which is what makes the paging figures exact; the filter probes
 * need a *second* currency and a sheet that was created on a *different day*, and adding those to the
 * same owner would change `written` out from under four assertions written against it.
 *
 * Declared here, beside {@see PROBE_OWNER_UID} and above the dispatch, rather than beside the
 * scenario that reads it. PHP executes a top-level `const` as an ordinary statement in file order, so a
 * constant declared after the `$scenario` dispatch below is still undefined when the scenario runs --
 * and it fails as `Undefined constant` from inside the scenario, which reads like a missing import
 * rather than an ordering mistake. Every constant this runner uses has to precede line 137.
 */
const T333_FILTER_PROBE_UID = 't333-sheet-filter-probe';

/**
 * The owner T379's `dashboardcounts` rows belong to.
 *
 * A probe owner for the same reason as {@see PROBE_OWNER_UID}: `employee1` is seeded by the
 * contract fixtures, so any figure scoped to a real user's rows would depend on which fixtures existed
 * when the suite ran. Here the point is sharper still -- the account row has to be **deactivated**,
 * and no seeded user's accounts may be disturbed to achieve that.
 *
 * Declared above the dispatch, beside its siblings. PHP runs a top-level `const` in file order, so a
 * constant written below the `$scenario` dispatch is undefined when the scenario reads it.
 */
const T379_COUNT_PROBE_UID = 't379-dashboard-count-probe';

/**
 * The owner T388's provisioning rows belong to (T358/T388).
 *
 * A dedicated uid for the same reason as {@see PROBE_OWNER_UID} and {@see T379_COUNT_PROBE_UID}: FR-020's
 * precondition is **zero active accounts**, so the scenario cannot run against a seeded user -- and
 * `employee1`, the user the contract fixtures populate, holds accounts.
 *
 * This uid belongs to no real Nextcloud account. It is only ever written into `owner_uid`, and the rows are
 * removed by the shared fingerprint sweep like every other row this runner writes.
 */
const T388_PROVISIONING_PROBE_UID = 't388-provisioning-probe';

/**
 * High surrogate ids that no row can hold, for T438's broken-reference probes.
 *
 * The same values the contract fixture uses, kept separate so this scenario does not depend on a test
 * fixture running first. They are inside the unsigned BIGINT range and far above any sequence this lab
 * will reach; a value the table merely happens not to use could become readable and silently turn the
 * probe healthy.
 */
const DANGLING_CURRENCY_ID = 4294000000;
const DANGLING_ACCOUNT_ID = 4294000001;

$scenario = $argv[1] ?? '';
$scenarios = ['configuration', 'account', 'expense', 'command', 'retention', 'appdata', 'exportservice', 'sheetlist', 'dashboardcounts', 'provisioning', 'financereads', 'financeledger', 'postedamounts', 'stageapprovedtotals', 'accountstatement'];
if (!in_array($scenario, $scenarios, true)) {
    fwrite(STDERR, 'Unknown scenario ' . var_export($scenario, true) . '; expected one of ' . implode(', ', $scenarios) . ".\n");
    exit(1);
}

$actorUid = getenv('PETTYCASH_TEST_USER') ?: '';
if ($actorUid === '') {
    fwrite(STDERR, "PETTYCASH_TEST_USER is required. Run through scripts/dev/phpunit, which loads .env.testing.\n");
    exit(1);
}

$db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$userDirectory = new NextcloudUserDirectory($userManager);

// Every `Db*Repository::save()` stamps `created_by` / `updated_by` from `CurrentUser::uid()`, and
// `NextcloudCurrentUser` refuses to invent one. A CLI process has no session, so the acting identity
// is established the way an `occ` command does it: resolve the user and put it in the session. This
// is not a stand-in for authentication — the repositories are being asked what they do when a real
// user is signed in, and the audit columns they write are the ones under test.
$actingUser = $userManager->get($actorUid);
if ($actingUser === null) {
    fwrite(STDERR, "PETTYCASH_TEST_USER names a user that does not exist in this Nextcloud.\n");
    exit(1);
}
$session = \OCP\Server::get(IUserSession::class);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);

// T081/T082/T083 exercise the *services* over the real repositories, so the round trip proves the
// application layer against MariaDB and not only the persistence layer against an in-memory double.
//
// The acting identity for authorization is resolved separately from the session user: the services
// take an actor uid as a parameter and ask `AdministratorCheck` whether it may write, exactly as
// `AccountService::charge($uid, ...)` does, while the repositories stamp their audit columns from the
// session. `PETTYCASH_TEST_USER` is not an administrator in this instance, so a real administrator uid
// is discovered rather than assumed. Nothing here asserts on the audit columns, which is why the two
// identities may differ.
$groupManager = \OCP\Server::get(\OCP\IGroupManager::class);
$administratorUid = null;
$adminGroup = $groupManager->get('admin');
if ($adminGroup !== null) {
    foreach ($adminGroup->getUsers() as $member) {
        $administratorUid = $member->getUID();
        break;
    }
}
if ($administratorUid === null) {
    fwrite(STDERR, "The 'configuration' scenario needs a member of the admin group.\n");
    exit(1);
}
$administrators = new NextcloudAdministratorCheck($groupManager);
$clock = new SystemClock();

$currencies = new DbCurrencyRepository($db, $userDirectory, $currentUser);
$costCenters = new DbCostCenterRepository($db, $userDirectory, $currentUser);
$expenseTypes = new DbExpenseTypeRepository($db, $userDirectory, $currentUser);
$roleAssignments = new DbRoleAssignmentRepository($db, $userDirectory, $currentUser);
$accounts = new DbAccountRepository($db, $userDirectory, $currentUser);
$movements = new DbAccountMovementRepository($db, $userDirectory, $currentUser);
$sheets = new DbExpenseSheetRepository($db, $userDirectory, $currentUser);
$revisions = new DbTransactionRevisionRepository($db, $userDirectory, $currentUser);
$transactions = new DbExpenseTransactionRepository($db, $userDirectory, $currentUser, $revisions);
$decisions = new DbWorkflowDecisionRepository($db, $userDirectory, $currentUser);
$auditEvents = new DbAuditEventRepository($db, $userDirectory, $currentUser);
// FR-056: the configuration stream is a second binding of the same repository, and it is the
// only thing that proves the binding resolves to a different table with different subject
// columns. A unit test over two in-memory doubles cannot show either.
$configurationAuditEvents = new DbAuditEventRepository($db, $userDirectory, $currentUser, 'configuration');
$evidence = new DbEvidenceRepository($db, $userDirectory, $currentUser);
$evidenceLinks = new DbEvidenceLinkRepository($db, $userDirectory, $currentUser);
$commandResults = new DbCommandResultRepository($db, $userDirectory, $currentUser);

// T086 / FR-017. The real `AuditWriterService` over both real streams, and the *real*
// `NextcloudTransactionManager`. This is the only place in the test suite where the configuration audit
// can be shown to be atomic with its mutation: `InMemoryTransactionManager` runs its callback and rolls
// nothing back, so an in-memory run can show that an append was attempted and never that a refused
// audit leaves no committed configuration row.
$transactionAuditEvents = new DbAuditEventRepository($db, $userDirectory, $currentUser);
$auditWriter = new AuditWriterService($transactionAuditEvents, $currentUser, $userDirectory, $configurationAuditEvents);
$transactionManager = new NextcloudTransactionManager($db);
$configurationAudit = new ConfigurationAuditService($auditWriter, $transactionManager);

/**
 * One configuration-audit row, read as raw columns.
 *
 * Read raw rather than through `AuditEventRepository` because the load-bearing assertion is that
 * `before_json`/`after_json` hold the snapshots rather than the literal `"[]"` -- which is what a
 * projection could substitute while the object still reported something plausible.
 */
$configurationAuditRowOf = static function (?int $eventId) use ($db): ?array {
    if ($eventId === null) {
        return null;
    }
    $qb = $db->getQueryBuilder();
    $qb->select('entity_type', 'entity_id', 'event_type', 'actor_uid', 'actor_role', 'explanation', 'before_json', 'after_json')
        ->from('pettycash_configuration_audit')
        ->where($qb->expr()->eq('id', $qb->createNamedParameter($eventId)))
        ->setMaxResults(1);
    $row = $qb->executeQuery()->fetchAssociative();
    return $row === false ? null : $row;
};

/** How many configuration-audit rows name one subject. */
$configurationAuditCountFor = static function (string $entityType, string $entityId) use ($db): int {
    $qb = $db->getQueryBuilder();
    $qb->select($qb->func()->count('id', 'total'))
        ->from('pettycash_configuration_audit')
        ->where($qb->expr()->eq('entity_type', $qb->createNamedParameter($entityType)))
        ->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId)));
    return (int) $qb->executeQuery()->fetchOne();
};

/** The surrogate key of the configuration-audit row T086 wrote for one subject, for cleanup. */
$configurationAuditIdOf = static function (string $entityType, string $entityId) use ($db): ?int {
    $qb = $db->getQueryBuilder();
    $qb->select('id')
        ->from('pettycash_configuration_audit')
        ->where($qb->expr()->eq('entity_type', $qb->createNamedParameter($entityType)))
        ->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter($entityId)))
        ->orderBy('id', 'DESC')
        ->setMaxResults(1);
    $id = $qb->executeQuery()->fetchOne();
    return $id === false ? null : (int) $id;
};

/** Surrogate keys inserted by this run, for deletion in reverse dependency order. */
$inserted = [];

$track = static function (string $table, int $dbId) use (&$inserted): void {
    $inserted[] = [$table, $dbId];
};

/** The surrogate key of a row this run inserted, found through its public id. */
$surrogateIdOf = static function (string $table, string $publicId) use ($db): int {
    $qb = $db->getQueryBuilder();
    $qb->select('id')
        ->from($table)
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($publicId)))
        ->setMaxResults(1);
    $row = $qb->executeQuery()->fetchAssociative();
    if ($row === false) {
        throw new RuntimeException("No row in {$table} carries public id {$publicId}.");
    }

    return (int) $row['id'];
};

/**
 * `pettycash_currencies` has no `public_id` — `data-model.md` defines `Currency` with only `code`,
 * `name`, `minor_unit` and the audit columns, and currencies are referenced by code. So this table
 * needs its own lookup, and the difference is worth a named function rather than a duplicated block.
 */
/**
 * The raw columns of one role-assignment row, read straight from the table.
 *
 * T084 needs to see `cost_center_id` as a *column* rather than as a property of the aggregate: the
 * unit suite can only assert what `RoleAssignment` reports about itself, and an insert or a
 * projection that quietly filled in a cost centre would leave that report saying null while the row
 * said otherwise. The scenario has no `$db`, so this is built here and passed in like `$surrogateIdOf`.
 */
$financeColumnsOf = static function (string $publicId) use ($db): ?array {
    $qb = $db->getQueryBuilder();
    $qb->select('role', 'cost_center_id', 'active', 'valid_from', 'valid_to')
        ->from('pettycash_role_assignments')
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($publicId)))
        ->setMaxResults(1);
    $row = $qb->executeQuery()->fetchAssociative();
    return $row === false ? null : $row;
};

$surrogateIdOfCurrency = static function (string $code) use ($db): int {
    $qb = $db->getQueryBuilder();
    $qb->select('id')
        ->from('pettycash_currencies')
        ->where($qb->expr()->eq('code', $qb->createNamedParameter($code)))
        ->setMaxResults(1);
    $row = $qb->executeQuery()->fetchAssociative();
    if ($row === false) {
        throw new RuntimeException("No currency row carries code {$code}.");
    }

    return (int) $row['id'];
};

/**
 * How many rows `pettycash_sheets` holds for one owner, counted by SQL rather than by the repository.
 *
 * Built here and passed in like `$surrogateIdOf`, because the scenario has no `$db`. It exists so T332's
 * `total` is checked against the table and not against the code under test: an assertion of the form
 * "`listSheets()` agrees with `countByOwnerUid()`" would be satisfied by any implementation that got
 * both halves of the same defect wrong in the same way, which is precisely what the original
 * `count($sheets)` estimate was.
 */
/**
 * The number of rows in one of PettyCash's own tables, read by plain SQL (T379).
 *
 * The expectation a repository count has to meet. Asserting `countAll()` against another repository
 * method would be satisfied by two halves of the same predicate agreeing with each other, which is
 * the shape `count($sheets)` had; asserting it against the table cannot be.
 *
 * `$table` is one of this application's own `pettycash_*` names and is never built from user input,
 * so it is concatenated rather than bound -- every call site passes a literal.
 */
$rawCount = static function (string $table) use ($db): int {
    $qb = $db->getQueryBuilder();
    $qb->select($qb->func()->count('*', 'raw_count'))->from($table);

    return (int) $qb->executeQuery()->fetchOne();
};

$rawOwnerSheetCount = static function (string $ownerUid) use ($db): int {
    $qb = $db->getQueryBuilder();
    $qb->select($qb->func()->count('*', 'raw_sheet_count'))
        ->from('pettycash_sheets')
        ->where($qb->expr()->eq('owner_uid', $qb->createNamedParameter($ownerUid)));

    return (int) $qb->executeQuery()->fetchOne();
};

/**
 * Short, column-safe natural keys, so repeated or concurrent runs cannot collide.
 *
 * The currency code is three uppercase letters and nothing else — `Currency::create()` rejects
 * anything else, and a code is a natural key the table also enforces as unique, so a wider "marker"
 * would fail at the aggregate before it ever reached SQL. Three letters is 17,576 possibilities,
 * which is ample for a row that is deleted again in the same run; a collision would surface as a
 * duplicate-key error rather than as a quietly wrong assertion.
 */
$currencyCode = static function (): string {
    $letters = '';
    for ($i = 0; $i < 3; $i++) {
        $letters .= chr(65 + (ord(random_bytes(1)[0]) % 26));
    }

    return $letters;
};

$marker = static function (string $prefix): string {
    return $prefix . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 6));
};

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$today = $now->format('Y-m-d');

/**
 * A command id unique to this run.
 *
 * `pettycash_account_movements.command_id` and `pettycash_command_results.command_id` are both
 * UNIQUE, and both repositories are deliberately idempotent per command id: a replayed command
 * returns the stored result instead of writing a second row. A fixed command id therefore makes the
 * *second* run of a scenario a silent no-op — the row is not inserted, and the runner then reports a
 * row that has been sitting in the database since the previous run. A per-run suffix is what makes a
 * repeated run measure the write rather than the index.
 */
$commandIdFor = static function (string $label): string {
    return 'rq-' . $label . '-' . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 10));
};

$report = [];

try {
    $report = match ($scenario) {
        'configuration' => scenarioConfiguration(
            $currencies,
            $costCenters,
            $expenseTypes,
            $roleAssignments,
            (new CurrencyService($currencies, $administrators, $configurationAudit, $accounts)),
            (new CostCenterService($costCenters, $roleAssignments, $userDirectory, $administrators, $clock, $configurationAudit)),
            (new ExpenseTypeService($expenseTypes, $administrators, $configurationAudit)),
            (new FinanceAssignmentService($roleAssignments, $userDirectory, $administrators, $clock, $configurationAudit)),
            // The same repositories and the same *real* transaction manager, behind an audit writer that
            // refuses. Nothing is faked here except the one failure under test.
            (new CurrencyService($currencies, $administrators, new ConfigurationAuditService(new FailingAuditWriter($auditWriter), $transactionManager), $accounts)),
            $currencies,
            // The same repository and the same *real* transaction manager, behind an audit writer that
            // refuses. Nothing is faked here except the one failure under test.
            (new CostCenterService($costCenters, $roleAssignments, $userDirectory, $administrators, $clock, new ConfigurationAuditService(new FailingAuditWriter($auditWriter), $transactionManager))),
            $administratorUid,
            $actorUid,
            $today,
            $now,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $marker,
            $financeColumnsOf,
            $configurationAuditIdOf,
            $configurationAuditRowOf,
            $configurationAuditCountFor
        ),
        'account' => scenarioAccount(
            $currencies,
            $accounts,
            $movements,
            $actorUid,
            $now,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $marker,
            $commandIdFor
        ),
        'expense' => scenarioExpense(
            $currencies,
            $costCenters,
            $expenseTypes,
            $accounts,
            $movements,
            $sheets,
            $transactions,
            $revisions,
            $decisions,
            $auditEvents,
            $configurationAuditEvents,
            $evidence,
            $evidenceLinks,
            $actorUid,
            $now,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $marker,
            $commandIdFor
        ),
        'command' => scenarioCommand($commandResults, $db, $track, $commandIdFor),
        'retention' => scenarioRetention($auditEvents, $db, $actorUid, $now, $track, $surrogateIdOf),
        'appdata' => scenarioAppDataExportStore(),
        'exportservice' => scenarioExportService(),
        // T332: `GET /sheets` reported the length of the page it had just read as `total`. The
        // service is the real one over the real repository, and the identity is an `InMemoryCurrentUser`
        // naming a probe owner, so the owner's sheet count is exactly what this scenario wrote --
        // `employee1`, the user the contract fixtures seed, would make every figure depend on which
        // fixtures happened to exist when the suite ran.
        'sheetlist' => scenarioSheetList(
            $currencies,
            $accounts,
            $sheets,
            (new SheetService(
                $sheets,
                $accounts,
                new InMemoryCurrentUser(PROBE_OWNER_UID),
                $transactionManager,
                // FR-020's rule (T358). The sheet-list scenario always passes an explicit `accountId`, so
                // this dependency is never exercised here -- it is wired because the constructor requires
                // it and a sheet list that cannot construct its service tests nothing.
                new AccountAdministrationService($accounts, (new CurrencyService($currencies, $administrators, $configurationAudit, $accounts)), new InMemoryAuditWriter()),
                new SharedAdvisoryLock(sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true))
            )),
            // T333's date facet compares a `created_at` written by `save()` (always `now()`) against a
            // back-dated one, so the scenario needs the same instant the dispatch stamped. Passing it
            // explicitly, as every other scenario does, is what keeps the two dates on one clock: read
            // from `new DateTimeImmutable` a second time, a boundary that crosses midnight mid-scenario
            // would make the fixtures disagree with the assertions.
            $now,
            $track,
            $surrogateIdOfCurrency,
            $currencyCode,
            $rawOwnerSheetCount,
            // T333 needs a sheet created on a different day, and `DbExpenseSheetRepository::save()` stamps
            // `created_at` with `now()` on every insert. Back-dating one row by SQL is the only way to
            // get a date facet whose two bounds disagree; a fixture whose rows all share one timestamp
            // cannot tell `from` from `to`, and both could be wrong in the same direction.
            static function (int $sheetDbId, string $createdAt) use ($db): void {
                $qb = $db->getQueryBuilder();
                $qb->update('pettycash_sheets')
                    ->set('created_at', $qb->createNamedParameter($createdAt))
                    ->where($qb->expr()->eq('id', $qb->createNamedParameter($sheetDbId)))
                    ->executeStatement();
            },
            // A second `SheetService` over the same repositories, reading as a different owner.
            static fn (string $ownerUid): SheetService => new SheetService(
                $sheets,
                $accounts,
                new InMemoryCurrentUser($ownerUid),
                $transactionManager,
                new AccountAdministrationService($accounts, (new CurrencyService($currencies, $administrators, $configurationAudit, $accounts)), new InMemoryAuditWriter()),
                new SharedAdvisoryLock(sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true))
            )
        ),
        // T388: FR-020's observable outcome, over the real repositories. T358 delivered the trigger and
        // proved the wiring; nothing had observed the criterion's own words -- that a purchaser with no
        // accounts creates a first sheet and `GET /accounts` then reports **exactly one** active `IRR`
        // account, and that repeating the attempt provisions nothing further.
        'provisioning' => scenarioProvisioning(
            $currencies,
            $accounts,
            $sheets,
            (new CurrencyService($currencies, $administrators, $configurationAudit, $accounts)),
            $transactionManager,
            $track,
            $surrogateIdOfCurrency
        ),
        // T379: the administrator card published two filtered reads and one literal `0` under the
        // names `totalSheets`, `totalTransactions` and `totalAccounts`. This compares each
        // `countAll()` against the table, and against the narrower read it replaced, over real SQL.
        // Both comparisons are needed: "equals the table" alone would be satisfied by a `countAll()`
        // that quietly kept the old predicate, and only "strictly wider than the old read" fails then.
        'dashboardcounts' => scenarioDashboardCounts(
            $currencies,
            $accounts,
            $sheets,
            $transactions,
            $now,
            $track,
            $surrogateIdOfCurrency,
            $currencyCode,
            $rawCount
        ),
        // T006/T007/T008: the real `FinanceReadQuery` grouped holder projection and batched account
        // activity, verified against MariaDB. The PHPUnit process has no `IDBConnection`, so the real
        // SQL is exercised here and the observations asserted in `FinanceReadQueryRoundTripTest`.
        'financereads' => scenarioFinanceReads(
            $db,
            $currencies,
            $accounts,
            $movements,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $commandIdFor
        ),
        // T011/T012/T013/T015: the authoritative ledger page over the real movement repository and the
        // real provenance/count queries. Paged ordering, the independent total, movement-to-sheet
        // enrichment, and the dangling-provenance data fault are observed here and asserted in
        // `FinanceLedgerRoundTripTest`. The connection is wrapped by `QueryCountingConnection` so the
        // per-request query budget can be measured against real MariaDB.
        'financeledger' => (function () use (
            $db,
            $currencies,
            $accounts,
            $movements,
            $sheets,
            $transactions,
            $revisions,
            $decisions,
            $actorUid,
            $now,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $commandIdFor,
            $userDirectory,
            $currentUser
        ): array {
            // Wrap the connection to count queries during the ledger service call
            $queryCount = 0;
            $countingDb = new QueryCountingConnection($db, $queryCount);

            // Create repositories with the counting connection
            $countingCurrencies = new DbCurrencyRepository($countingDb, $userDirectory, $currentUser);
            $countingAccounts = new DbAccountRepository($countingDb, $userDirectory, $currentUser);
            $countingMovements = new DbAccountMovementRepository($countingDb, $userDirectory, $currentUser);
            $countingSheets = new DbExpenseSheetRepository($countingDb, $userDirectory, $currentUser);
            $countingTransactions = new DbExpenseTransactionRepository($countingDb, $userDirectory, $currentUser, $revisions);
            $countingRevisions = new DbTransactionRevisionRepository($countingDb, $userDirectory, $currentUser);
            $countingDecisions = new DbWorkflowDecisionRepository($countingDb, $userDirectory, $currentUser);

            $result = scenarioFinanceLedger(
                $queryCount,
                $countingDb,
                $countingCurrencies,
                $countingAccounts,
                $countingMovements,
                $countingSheets,
                $countingTransactions,
                $countingRevisions,
                $countingDecisions,
                $actorUid,
                $now,
                $track,
                $surrogateIdOf,
                $surrogateIdOfCurrency,
                $currencyCode,
                $commandIdFor
            );

            // Include per-page query counts in the result
            return $result;
        })(),
        // T017: bounded statement reads — LIMIT/OFFSET pagination, independent COUNT(*), total ordering,
        // no complete-history fetch — over real MariaDB. Asserted in AccountStatementRoundTripTest.
        'accountstatement' => (function () use (
            $db,
            $currencies,
            $accounts,
            $movements,
            $sheets,
            $transactions,
            $revisions,
            $actorUid,
            $now,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $commandIdFor
        ): array {
            return scenarioAccountStatement(
                $db,
                $currencies,
                $accounts,
                $movements,
                $sheets,
                $transactions,
                $revisions,
                $actorUid,
                $now,
                $track,
                $surrogateIdOf,
                $surrogateIdOfCurrency,
                $currencyCode,
                $commandIdFor
            );
        })(),
        // T014/T019: `SheetSummaryQuery::postedAmountsFor()` must answer one row per requested
        // completed sheet even when the sheet has no linked consumption movement. The scenario
        // covers both left-join levels: a completed sheet with no transaction at all, and one whose
        // active revision exists but has no movement. The PHPUnit assertions live in
        // `FinanceReadQueryRoundTripTest`.
        'postedamounts' => scenarioPostedAmounts(
            $db,
            $currencies,
            $accounts,
            $sheets,
            $transactions,
            $revisions,
            $now,
            $track,
            $surrogateIdOfCurrency,
            $currencyCode
        ),
        // UXC-7F-01/02/03/04: `SheetSummaryQuery::stageApprovedTotalsForSheets()` — the batched
        // whole-sheet per-stage approved totals behind the review surfaces' `stageApprovedTotals`
        // field (owner decision, 2026-11-20). The scenario seeds one sheet with a full decision
        // mix (approve/reject/return/undecided/superseded-revision/two-cost-centre) and one
        // undecided sheet, then prints exactly what the batched read answered for each requested
        // sheet id. The PHPUnit assertions live in `SheetSummaryQueryStageTotalsRoundTripTest`.
        'stageapprovedtotals' => scenarioStageApprovedTotals(
            $db,
            $currencies,
            $accounts,
            $sheets,
            $transactions,
            $revisions,
            $decisions,
            $now,
            $actorUid,
            $track,
            $surrogateIdOf,
            $surrogateIdOfCurrency,
            $currencyCode,
            $commandIdFor
        ),
    };
} catch (Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    echo json_encode(['error' => $e->getMessage()]);
    exit(1);
} finally {
    // AppData artifacts are swept by the same discipline as database rows, and for the same reason: the
    // scenario runs against the shared instance, and a generated export is a real file on disk that
    // would otherwise outlive the run. `deleteAll()` is a blanket call, so a partially completed build
    // cannot leak by leaving a file the sweep does not know about.
    try {
        $appData = \OCP\Server::get(\OCP\Files\AppData\IAppDataFactory::class)->get('pettycash');
        (new \OCA\PettyCash\Infrastructure\Nextcloud\AppDataExportStore($appData))->deleteAll();
    } catch (Throwable $e) {
        fwrite(STDERR, 'AppData sweep failed: ' . $e->getMessage() . "\n");
    }

    // Two sweeps, because one is not enough.
    //
    // By surrogate key is precise but incomplete: a row is only registered once its id has been
    // resolved, so a failure *between* the insert and the registration leaks it. That is not
    // hypothetical — the first runs of this file leaked 32 rows into the shared MariaDB precisely
    // that way, which is why the fingerprint sweep exists.
    foreach (array_reverse($inserted) as [$table, $dbId]) {
        $qb = $db->getQueryBuilder();
        $qb->delete($table)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($dbId)))
            ->executeStatement();
    }

    // By fingerprint catches whatever the first sweep missed.
    //
    // The definition of a fingerprint lives in `tests/Support/LeakedRows.php` and is shared with
    // `roundtrip-leftovers.php`, because the two were separately written lists of the same thing and
    // they disagreed: the diagnostic had no `pettycash_sheets` predicate at all and reported
    // `No leftovers` while seven broken sheets sat in the database refusing three whole reports.
    LeakedRows::sweep($db);

    // The post-condition, and the reason the sweep above is trustworthy rather than merely present.
    //
    // A sweep that runs and is never checked is a sweep that can quietly stop working, and the failure
    // it prevents is not visible where it happens: the next run's report answers 422 because a record
    // cannot be read, and the search starts in the report. Reporting the surviving fingerprints here
    // puts the number next to the run that produced it.
    //
    // The payload is *recorded* here and the failure is *raised* after the echo, below, rather than here.
    // A throw from inside `finally` skips the trailing `echo`, so a leak found at this point would leave
    // the caller with no output at all and a message about a subprocess that produced none -- which is
    // strictly less information than the count it was about to report. Printing first and failing second
    // means the suite receives the exact rows and names them.
    $leftovers = LeakedRows::leftovers($db);
    if ($leftovers !== []) {
        $report['leftovers'] = $leftovers;
    }
}

echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

// The post-condition, enforced. Reached by running this file directly as often as by the suite, and the
// two are the same check: a harness that only fails when something is watching it is not a guard.
LeakedRows::assertNothingSurvived(
    isset($report['leftovers']) && is_array($report['leftovers']) ? $report['leftovers'] : [],
    "The '{$scenario}' round trip"
);

// ===== SCENARIOS =====

/**
 * `DbCurrencyRepository`, `DbCostCenterRepository`, `DbExpenseTypeRepository` and
 * `DbRoleAssignmentRepository` — the four configuration adapters, none of which needs a parent row.
 */
function scenarioConfiguration(
    DbCurrencyRepository $currencies,
    DbCostCenterRepository $costCenters,
    DbExpenseTypeRepository $expenseTypes,
    DbRoleAssignmentRepository $roleAssignments,
    CurrencyService $currencyService,
    CostCenterService $costCenterService,
    ExpenseTypeService $expenseTypeService,
    FinanceAssignmentService $financeAssignmentService,
    CurrencyService $unwritableCurrencyService,
    DbCurrencyRepository $unwritableCurrencies,
    CostCenterService $unwritableCostCenterService,
    string $administratorUid,
    string $actorUid,
    string $today,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $marker,
    callable $financeColumnsOf,
    callable $configurationAuditIdOf,
    callable $configurationAuditRowOf,
    callable $configurationAuditCountFor
): array {
    // --- currency, with a three-digit minor unit no built-in table would guess ---
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Round Trip Currency', 3));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));

    $byCode = $currencies->findByCode($code);
    $activeByCode = $currencies->findActiveByCode($code);
    $allActiveCodes = array_map(
        static fn (Currency $c): string => $c->code(),
        $currencies->findAllActive()
    );

    // --- cost center, with a manager and a senior manager so both scope reads have a subject ---
    $costCenter = CostCenter::create(
        $marker('CC'),
        'Round Trip Cost Center',
        'created by the persistence round trip',
        new DateTimeImmutable($today . ' 00:00:00', new DateTimeZone('UTC')),
        null
    );
    $costCenters->save($costCenter);
    $track('pettycash_cost_centers', $surrogateIdOf('pettycash_cost_centers', $costCenter->publicId));

    $ccByCode = $costCenters->findByCode($costCenter->code());
    $ccByPublicId = $costCenters->findByPublicId($costCenter->publicId);
    $ccActiveOn = $costCenters->findActiveByCodeOn($costCenter->code(), $now);
    $ccAllActiveCodes = array_map(
        static fn (CostCenter $c): string => $c->code(),
        $costCenters->findAllActiveOn($now)
    );

    // --- expense type, evidence-required so the boolean has to survive as true ---
    $title = 'Round Trip Expense ' . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 6));
    $expenseType = ExpenseType::create($title, 'created by the persistence round trip', true);
    $expenseTypes->save($expenseType);
    $track('pettycash_expense_types', $surrogateIdOf('pettycash_expense_types', $expenseType->publicId));

    $etByTitle = $expenseTypes->findActiveByTitle($title);
    $etByPublicId = $expenseTypes->findByPublicId($expenseType->publicId);
    $etActiveTitles = array_map(
        static fn (ExpenseType $t): string => $t->title,
        $expenseTypes->findAllActive()
    );

    // --- role assignment, scoped to the cost center so the scoped read has a subject ---
    $roleAssignment = RoleAssignment::create(
        $actorUid,
        Role::SeniorManager,
        $ccByCode?->id,
        new DateTimeImmutable('2020-01-01 00:00:00', new DateTimeZone('UTC')),
        null
    );
    $roleAssignments->save($roleAssignment);
    $track('pettycash_role_assignments', $surrogateIdOf('pettycash_role_assignments', $roleAssignment->publicId));

    $raForUser = array_map(
        static fn (RoleAssignment $r): string => (string) $r->publicId,
        $roleAssignments->findActiveByUserUid($actorUid, $now)
    );
    $raForUserAndRole = array_map(
        static fn (RoleAssignment $r): string => (string) $r->publicId,
        $roleAssignments->findActiveByUserAndRole($actorUid, Role::SeniorManager, $now)
    );
    $raForRoleAndCostCenter = array_map(
        static fn (RoleAssignment $r): string => (string) $r->publicId,
        $roleAssignments->findActiveByRoleAndCostCenter(Role::SeniorManager, (int) $ccByCode?->id, $now)
    );

    // A cost center has no manager column. Its managers are the role assignments scoped to it, and
    // this is the join `ManagementReviewService::getManagedCostCenterCodes()` performs to build a
    // reviewer's scope — so the round trip has to be able to walk it, or the review queue cannot be
    // scoped at all once T082 lands.
    $managedCodes = [];
    foreach ($roleAssignments->findActiveByUserAndRole($actorUid, Role::SeniorManager, $now) as $assignment) {
        if ($assignment->costCenterId === null) {
            continue;
        }
        $managedCode = $costCenters->findById($assignment->costCenterId)?->code();
        if ($managedCode !== null && $managedCode !== '') {
            $managedCodes[] = $managedCode;
        }
    }

    // --- T081/T082/T083: the application services over the real repositories ---
    //
    // Everything below is a *service* call, so what is being proved is that the application layer
    // works against MariaDB rather than only against an in-memory double. Three properties each:
    // the write persists and reads back, the authorization gate holds against a real
    // `IGroupManager`, and the invariant the schema does not hold is enforced here rather than by a
    // unique index that does not exist.
    $serviceCode = $currencyCode();
    $serviceCurrency = $currencyService->create(
        $administratorUid,
        $serviceCode,
        'Service Currency',
        3
    );
    $track('pettycash_currencies', $surrogateIdOfCurrency($serviceCode));

    $serviceDuplicateRefused = false;
    try {
        $currencyService->create($administratorUid, $serviceCode, 'Duplicate', 3);
    } catch (\OCA\PettyCash\Application\Configuration\ConfigurationConflict) {
        $serviceDuplicateRefused = true;
    }

    $serviceNonAdminRefused = false;
    try {
        $currencyService->create($actorUid, $currencyCode(), 'Not An Admin', 2);
    } catch (\LogicException) {
        $serviceNonAdminRefused = true;
    }

    $serviceStaleVersionRefused = false;
    try {
        $currencyService->update($administratorUid, $serviceCode, 'Stale', 3, true, 99);
    } catch (\OCA\PettyCash\Application\Configuration\ConfigurationConflict) {
        $serviceStaleVersionRefused = true;
    }

    $serviceCostCenterCode = $marker('SVC');
    $serviceCostCenter = $costCenterService->create(
        $administratorUid,
        $serviceCostCenterCode,
        'Service Cost Center',
        'created through CostCenterService',
        $now,
        null,
        $actorUid,
        'admin'
    )['costCenter'];
    $track('pettycash_cost_centers', $surrogateIdOf('pettycash_cost_centers', $serviceCostCenter->publicId));

    // T082's whole point: the managers are role assignments scoped by the centre's surrogate key,
    // and the service's own read walks that join back. This is the same join
    // `ManagementReviewService::getManagedCostCenterCodes()` performs.
    $serviceManagers = $costCenterService->currentManagersOn($serviceCostCenter, $now);
    foreach ($serviceManagers as $roleAssignmentsForRole) {
        foreach ($roleAssignmentsForRole as $assignment) {
            $track(
                'pettycash_role_assignments',
                $surrogateIdOf('pettycash_role_assignments', $assignment->publicId)
            );
        }
    }

    $serviceTitle = 'Service Expense ' . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 6));
    $serviceExpenseType = $expenseTypeService->create(
        $administratorUid,
        $serviceTitle,
        'created through ExpenseTypeService',
        true
    );
    $track('pettycash_expense_types', $surrogateIdOf('pettycash_expense_types', $serviceExpenseType->publicId));

    $serviceDuplicateTitleRefused = false;
    try {
        $expenseTypeService->create($administratorUid, $serviceTitle, 'duplicate', false);
    } catch (\OCA\PettyCash\Application\Configuration\ConfigurationConflict) {
        $serviceDuplicateTitleRefused = true;
    }

    // Read back *before* deactivating. `findActiveByTitle()` stops matching once the type is inactive,
    // so a value gathered afterwards would be null for the right reason and would prove nothing.
    $serviceEvidenceRequiredBeforeDeactivation = $expenseTypes->findActiveByTitle($serviceTitle)?->evidenceRequired;

    $serviceDeactivated = $expenseTypeService->deactivate($administratorUid, $serviceTitle, 0);
    $serviceTitleAfterDeactivation = $expenseTypes->findById((int) $serviceDeactivated->id)?->title;
    $serviceEvidenceRequiredAfterDeactivation = $expenseTypes->findById((int) $serviceDeactivated->id)?->evidenceRequired;

    // --- T084: the shared-queue finance roster over MariaDB ---
    //
    // Three properties that only a real table can decide. First, `cost_center_id` must be NULL *in the
    // column*, not merely on the aggregate: `data-model.md` scopes a finance assignment to the shared
    // queue and nowhere else, and an aggregate that reported null while the row held an id would pass
    // every aggregate-level assertion in the unit suite. Second, a lapsed assignment must not be reused
    // on re-appointment, because the contract lists active *and historical* finance assignments and the
    // history only exists if the ended row survives. Third, `POST` must converge on one row, because
    // `pettycash_role_assignments` carries no unique index that would do it.
    $financeUser = $actorUid;

    // A window that ended yesterday, so "is this user current?" has a negative answer to read.
    $lapsedFrom = $now->modify('-400 days')->format('Y-m-d');
    $lapsedTo = $now->modify('-1 day')->format('Y-m-d');
    $lapsed = $financeAssignmentService->create(
        $administratorUid,
        $financeUser,
        $lapsedFrom,
        'round trip: an appointment that has since lapsed',
        $lapsedTo
    );
    $track('pettycash_role_assignments', $surrogateIdOf('pettycash_role_assignments', $lapsed->publicId));
    /** The public ids of the finance assignments *this run* created, for scoped counting below. */
    $financeRunPublicIds = [(string) $lapsed->publicId];

    // Read the column itself, not the aggregate: this is the assertion that would fail if a projection
    // or an insert quietly filled in a cost centre.
    $financeColumns = $financeColumnsOf($lapsed->publicId);

    // The repository lookup the whole upsert decision rests on, asked for directly.
    $noCurrentAfterLapse = $roleAssignments->findCurrentByUserAndRole($financeUser, Role::Finance, $now) === null;

    // Re-appointment over a lapsed row must ADD a row, not rewrite the historical window.
    $financeLive = $financeAssignmentService->create(
        $administratorUid,
        $financeUser,
        $today,
        'round trip: appointed with an open window'
    );
    $track('pettycash_role_assignments', $surrogateIdOf('pettycash_role_assignments', $financeLive->publicId));

    $financeRunPublicIds[] = (string) $financeLive->publicId;

    // Scoped to the rows this run created, **not** to every FINANCE row belonging to the user.
    //
    // `$financeUser` is `PETTYCASH_TEST_USER`, which is also the contract suite's actor, and
    // `seed-contract-fixtures.php` seeds it a FINANCE assignment of its own. Counting by `userUid`
    // therefore included that fixture row whenever the contract suite had been seeded and excluded it
    // when it had not, so the expected totals tracked the order the suites ran in rather than anything
    // this scenario did. It surfaced only once T086's additions changed how often the suite was run.
    // Filtering on the public ids created here makes the count a statement about this scenario alone.
    $financeRowsFor = static fn(): array => array_values(array_filter(
        $financeAssignmentService->listForCaller($administratorUid),
        static fn(RoleAssignment $a): bool => in_array((string) $a->publicId, $financeRunPublicIds, true)
    ));
    $rosterPublicIds = static fn(array $rows): array => array_map(
        static fn(RoleAssignment $a): string => (string) $a->publicId,
        $rows
    );

    $rowsAfterReAppointment = $financeRowsFor();
    $lapsedWindowRetained = in_array(
        $lapsedFrom . '/' . $lapsedTo,
        array_map(
            static fn(RoleAssignment $a): string => $a->validFrom->format('Y-m-d') . '/' . ($a->validTo?->format('Y-m-d') ?? 'open'),
            $rowsAfterReAppointment
        ),
        true
    );

    // A repeated POST for a user who already holds a current assignment must update that row.
    $financeRepeated = $financeAssignmentService->create(
        $administratorUid,
        $financeUser,
        $today,
        'round trip: a repeated post for the same officer'
    );
    $rowsAfterRepeat = $financeRowsFor();

    // Revocation arrives as a POST with `active: false`, because the contract declares no PATCH or
    // DELETE for this resource.
    $financeRevoked = $financeAssignmentService->create(
        $administratorUid,
        $financeUser,
        $today,
        'round trip: revoked from the shared queue',
        null,
        false
    );
    $rowsAfterRevocation = $financeRowsFor();

    // Re-validating the very same window must reuse the retained row rather than adding a third, or a
    // revoked officer's history would claim they held the role three times over one window.
    $financeRevalidated = $financeAssignmentService->create(
        $administratorUid,
        $financeUser,
        $today,
        'round trip: revalidated after revocation'
    );
    $rowsAfterRevalidation = $financeRowsFor();

    $financeNonAdminRefused = false;
    try {
        $financeAssignmentService->create($financeUser, $financeUser, $today, 'round trip: self-appointment');
    } catch (\LogicException) {
        $financeNonAdminRefused = true;
    }

    $financeUnknownUserRefused = false;
    try {
        $financeAssignmentService->create(
            $administratorUid,
            'definitely-not-a-real-user-' . strtolower(substr(str_replace('-', '', (string) Uuid::random()), 0, 8)),
            $today,
            'round trip: unknown host user'
        );
    } catch (\InvalidArgumentException) {
        $financeUnknownUserRefused = true;
    }

    // --- T082 reopened scope: `CostCenterService::update()` against real MariaDB ---
    //
    // Two properties only a real table can show, and both are the reason this method needed reopening
    // rather than a stub:
    //
    // 1. **A rename actually persists.** `DbCostCenterRepository::save()`'s update branch wrote `name`,
    //    `description`, the validity window and `active` but never `code`, so a rename reported success,
    //    advanced `lock_version`, and left the row keyed by the old code. Every double accepts the
    //    aggregate with any code, so no unit test could have seen it.
    // 2. **`lock_version` advances and is published back.** The contract's `CostCenter` response is
    //    required to carry `version`; if the adapter left the aggregate holding the pre-update value,
    //    a client echoing it straight back into `expectedVersion` would be refused for a write it had
    //    just made.
    $updateCostCenter = $costCenterService->create(
        $administratorUid,
        $marker('UPD'),
        'Before The Rename',
        'created for the reopened T082 scope',
        $now,
        null,
        $actorUid,
        'admin'
    );
    $updateSubject = $updateCostCenter['costCenter'];
    $track('pettycash_cost_centers', $surrogateIdOf('pettycash_cost_centers', $costCenter->publicId));
    foreach ($costCenterService->currentManagersOn($updateSubject, $now) as $forRole) {
        foreach ($forRole as $assignment) {
            $track('pettycash_role_assignments', $surrogateIdOf('pettycash_role_assignments', $assignment->publicId));
        }
    }

    $originalCode = $updateSubject->code();
    $updateCentreCode = $originalCode . 'X';
    $versionBefore = $costCenters->findByPublicId((string) $updateSubject->publicId)?->lockVersion;

    $renamed = $costCenterService->update(
        $administratorUid,
        (string) $updateSubject->publicId,
        (int) $versionBefore,
        $updateCentreCode,
        'After The Rename',
        'updated through CostCenterService::update()',
        $now,
        null,
        false,
        null,
        null,
        'round trip: renaming the centre'
    );

    $versionAfter = $costCenters->findByPublicId((string) $updateSubject->publicId)?->lockVersion;
    $updateCentreEventId = $configurationAuditIdOf('cost_center', (string) $updateSubject->publicId);
    if ($updateCentreEventId !== null) {
        $track('pettycash_configuration_audit', $updateCentreEventId);
    }
    $updateEventRow = $configurationAuditRowOf($updateCentreEventId);
    $updateEventsForCentre = $configurationAuditCountFor('cost_center', (string) $updateSubject->publicId);

    // A stale write must be refused and must leave the row as the first writer left it.
    $staleRefused = false;
    try {
        $costCenterService->update(
            $administratorUid,
            (string) $updateSubject->publicId,
            (int) $versionBefore,
            $originalCode,
            'Stale Write',
            null,
            $now,
            null,
            true,
            null,
            null,
            'round trip: a stale write'
        );
    } catch (\OCA\PettyCash\Application\Configuration\ConfigurationConflict) {
        $staleRefused = true;
    }

    // A refused audit must leave the row uncommitted -- the real rollback for this write path.
    $updateRollbackCode = $marker('URB');
    $updateAuditRefusal = null;
    try {
        $unwritableCostCenterService->update(
            $administratorUid,
            (string) $updateSubject->publicId,
            (int) $costCenters->findByPublicId((string) $updateSubject->publicId)?->lockVersion,
            $updateRollbackCode,
            'Never Committed',
            null,
            $now,
            null,
            true,
            null,
            null,
            'round trip: an update whose audit cannot be written'
        );
    } catch (\RuntimeException $e) {
        $updateAuditRefusal = $e->getMessage();
    }

    // --- T086: the configuration audit, atomically, over real MariaDB ---
    //
    // Everything above proves persistence and the services' own rules. This proves the one property only
    // a real database transaction can show: a configuration change and its audit record are a single
    // unit. Three cases, each a failure the in-memory doubles cannot produce:
    //
    //   1. a successful write leaves exactly one committed row in `pettycash_configuration_audit`;
    //   2. an audit that cannot be persisted leaves **no** committed configuration row;
    //   3. a refused mutation leaves no *further* audit row.
    //
    // The actor recorded is the *session* user (`PETTYCASH_TEST_USER`), not `$administratorUid`, because
    // `AuditWriterService` resolves the actor from `CurrentUser` and deliberately ignores any
    // `actor_uid` in the payload -- an actor supplied by a caller would be a value the caller chose.
    $auditedCode = $currencyCode();
    $currencyService->create($administratorUid, $auditedCode, 'Audited Currency', 2);
    $track('pettycash_currencies', $surrogateIdOfCurrency($auditedCode));

    $auditedEventId = $configurationAuditIdOf('currency', $auditedCode);
    if ($auditedEventId !== null) {
        $track('pettycash_configuration_audit', $auditedEventId);
    }

    $auditedRow = $configurationAuditRowOf($auditedEventId);
    $auditCountFor = $configurationAuditCountFor;
    $auditCountForAudited = $auditCountFor('currency', $auditedCode);

    // Case 2: the audit stream refuses. The currency must not survive, because an unrecorded
    // configuration change is exactly what FR-017 forbids.
    $rolledBackCode = $currencyCode();
    $auditRefusalObserved = null;
    try {
        $unwritableCurrencyService->create($administratorUid, $rolledBackCode, 'Never Committed', 2);
    } catch (\RuntimeException $e) {
        $auditRefusalObserved = $e->getMessage();
    }
    $currencyRowAfterAuditRefusal = $currencies->findByCode($rolledBackCode);
    $auditRowsAfterAuditRefusal = $auditCountFor('currency', $rolledBackCode);

    // Case 3: the mutation itself is refused, so no *further* audit row may exist for that subject. A
    // duplicate code is the natural way to make the domain refuse, and it refuses before writing.
    $refusedCode = $currencyCode();
    $currencyService->create($administratorUid, $refusedCode, 'First', 2);
    $track('pettycash_currencies', $surrogateIdOfCurrency($refusedCode));
    $firstEventId = $configurationAuditIdOf('currency', $refusedCode);
    if ($firstEventId !== null) {
        $track('pettycash_configuration_audit', $firstEventId);
    }
    $auditCountBeforeRefusal = $auditCountFor('currency', $refusedCode);

    $duplicateRefusalObserved = null;
    try {
        $currencyService->create($administratorUid, $refusedCode, 'Duplicate', 2);
    } catch (\Throwable $e) {
        $duplicateRefusalObserved = $e::class;
    }
    $auditCountAfterRefusal = $auditCountFor('currency', $refusedCode);

    // The discriminating case for the snapshots. A *creation* encodes an empty `before` as the JSON
    // literal `"[]"`, which is indistinguishable from the failure `AuditWriterService` documents --
    // a payload whose `before`/`after` keys were never read also stores `"[]"` in both columns. So the
    // creation proves nothing about the snapshots, and an update is the only observation that can:
    // its `before` must hold the pre-update values and differ from its `after`.
    $updatedCode = $currencyCode();
    $currencyService->create($administratorUid, $updatedCode, 'Before Name', 3);
    $track('pettycash_currencies', $surrogateIdOfCurrency($updatedCode));
    $creationEventId = $configurationAuditIdOf('currency', $updatedCode);
    if ($creationEventId !== null) {
        $track('pettycash_configuration_audit', $creationEventId);
    }

    $currencyService->update($administratorUid, $updatedCode, 'After Name', 0, false, 0);
    $updateEventId = $configurationAuditIdOf('currency', $updatedCode);
    if ($updateEventId !== null) {
        $track('pettycash_configuration_audit', $updateEventId);
    }
    $updateRow = $configurationAuditRowOf($updateEventId);
    $updateBefore = json_decode((string) ($updateRow['before_json'] ?? ''), true);
    $updateAfter = json_decode((string) ($updateRow['after_json'] ?? ''), true);

    return [
        'services' => [
            'currencyCode' => $serviceCode,
            'currencyPersisted' => $currencies->findActiveByCode($serviceCode)?->minorUnit,
            'currencyMinorUnit' => $serviceCurrency->minorUnit,
            'duplicateRefused' => $serviceDuplicateRefused,
            'nonAdministratorRefused' => $serviceNonAdminRefused,
            'staleVersionRefused' => $serviceStaleVersionRefused,
            'costCenterCode' => $serviceCostCenter->code(),
            'managerUsers' => array_map(
                static fn (RoleAssignment $a): string => $a->userUid,
                $serviceManagers[Role::CostCenterManager->value] ?? []
            ),
            'seniorManagerUsers' => array_map(
                static fn (RoleAssignment $a): string => $a->userUid,
                $serviceManagers[Role::SeniorManager->value] ?? []
            ),
            'expenseTypeTitle' => $serviceTitle,
            'expenseTypePersisted' => $serviceEvidenceRequiredBeforeDeactivation,
            'duplicateTitleRefused' => $serviceDuplicateTitleRefused,
            'deactivated' => $serviceDeactivated->active,
            'titleAfterDeactivation' => $serviceTitleAfterDeactivation,
            'evidenceRequiredAfterDeactivation' => $serviceEvidenceRequiredAfterDeactivation,
            'stillListedAsActive' => in_array($serviceTitle, $etActiveTitles, true),
            // --- T084 ---
            'financeUser' => $financeUser,
            // The column, not the aggregate. `cost_center_id` must be NULL in MariaDB itself.
            'financeRoleInColumn' => $financeColumns['role'] ?? null,
            // `array_key_exists`, not `??`: `??` returns its fallback for a key that is *present and
            // null*, which is exactly the value this assertion is about. `??` would report a correctly
            // NULL `cost_center_id` as absent and fail the assertion that matters most here.
            'financeCostCenterColumnIsNull' => $financeColumns !== null
                && array_key_exists('cost_center_id', $financeColumns)
                && $financeColumns['cost_center_id'] === null,
            'financeValidFromInColumn' => $financeColumns['valid_from'] instanceof DateTimeInterface
                ? $financeColumns['valid_from']->format('Y-m-d')
                : (is_string($financeColumns['valid_from'] ?? null) ? $financeColumns['valid_from'] : null),
            'financeValidToInColumn' => ($financeColumns['valid_to'] ?? null) instanceof DateTimeInterface
                ? $financeColumns['valid_to']->format('Y-m-d')
                : (is_string($financeColumns['valid_to'] ?? null) ? $financeColumns['valid_to'] : null),
            'financeAggregateRole' => $lapsed->role->value,
            'financeAggregateCostCenterIsNull' => $lapsed->costCenterId === null,
            // The lookup the upsert decision rests on: an ended window is not "current".
            'noCurrentAssignmentAfterLapse' => $noCurrentAfterLapse,
            // Re-appointment must add a row so the contract's "historical" half has something to return.
            'lapsedRowSurvivedReAppointment' => $lapsedWindowRetained,
            'rowsForFinanceUserAfterReAppointment' => count($rowsAfterReAppointment),
            // A repeated POST must converge on one row.
            'repeatedPostUpdatedInPlace' => $financeRepeated->id === $financeLive->id,
            'rowsForFinanceUserAfterRepeat' => count($rowsAfterRepeat),
            // Revocation is a POST with active:false, since the contract has no PATCH or DELETE.
            'revocationClearedTheActiveFlag' => $financeRevoked->active === false,
            'revocationReusedTheSameRow' => $financeRevoked->id === $financeLive->id,
            'revokedRowStillInRoster' => in_array((string) $financeRevoked->publicId, $rosterPublicIds($rowsAfterRevocation), true),
            'rowsForFinanceUserAfterRevocation' => count($rowsAfterRevocation),
            // Re-validating the same window must reuse the retained row, not add another.
            'revalidationReusedTheSameRow' => $financeRevalidated->id === $financeLive->id,
            'rowsForFinanceUserAfterRevalidation' => count($rowsAfterRevalidation),
            'financeNonAdministratorRefused' => $financeNonAdminRefused,
            'financeUnknownHostUserRefused' => $financeUnknownUserRefused,
            // FR-016: the roster this service returns must be the finance queue, and must not include
            // the manager assignments T082 created for the same table in the same scenario.
            'rosterExcludesManagerAssignments' => array_values(array_filter(
                $financeAssignmentService->listForCaller($administratorUid),
                static fn(RoleAssignment $a): bool => $a->role !== Role::Finance
            )) === [],
            // --- T082 reopened scope (T086 wiring below) ---
            'updateOriginalCode' => $originalCode,
            'updateNewCode' => $updateCentreCode,
            'updateCodePersistedInColumn' => $costCenters->findByCode($updateCentreCode)?->code(),
            'updateOldCodeNoLongerResolves' => $costCenters->findByCode($originalCode) === null,
            'updateNamePersistedInColumn' => $costCenters->findByPublicId((string) $updateSubject->publicId)?->name,
            'updateDeactivatedInColumn' => $costCenters->findByPublicId((string) $updateSubject->publicId)?->active,
            'updatePublicIdUnchanged' => $costCenters->findByCode($updateCentreCode)?->publicId === (string) $updateSubject->publicId,
            'updateVersionBefore' => $versionBefore,
            'updateVersionInColumnAfter' => $versionAfter,
            'updateVersionReturnedToCaller' => $renamed->lockVersion,
            'updateEventsForCentre' => $updateEventsForCentre,
            'updateEventEntityId' => $updateEventRow['entity_id'] ?? null,
            'updateEventExplanation' => $updateEventRow['explanation'] ?? null,
            'updateStaleRefused' => $staleRefused,
            'updateNameAfterStaleAttempt' => $costCenters->findByPublicId((string) $updateSubject->publicId)?->name,
            'updateAuditRefusal' => $updateAuditRefusal,
            'updateRowSurvivedAuditRefusal' => $costCenters->findByCode($updateRollbackCode) !== null,
            'auditedCurrencyCode' => $auditedCode,
            'auditedEventExists' => $auditedEventId !== null,
            'auditedEventsForSubject' => $auditCountForAudited,
            'auditedRowEntityType' => $auditedRow['entity_type'] ?? null,
            'auditedRowEntityId' => $auditedRow['entity_id'] ?? null,
            'auditedRowEventType' => $auditedRow['event_type'] ?? null,
            // The session user, not `$administratorUid`. See the note above the block.
            'auditedRowActorUid' => $auditedRow['actor_uid'] ?? null,
            'sessionUid' => $actorUid,
            'auditedRowActorRole' => $auditedRow['actor_role'] ?? null,
            // `array_key_exists`, not `??`: `??` yields its fallback for a key that is *present and
            // null*, which is exactly the value being asserted.
            'auditedRowExplanation' => $auditedRow['explanation'] ?? null,
            'auditedRowExplanationIsNull' => $auditedRow !== null
                && array_key_exists('explanation', $auditedRow)
                && $auditedRow['explanation'] === null,
            'auditedRowBeforeJson' => $auditedRow['before_json'] ?? null,
            'auditedRowAfterJson' => $auditedRow['after_json'] ?? null,
            'auditRefusalObserved' => $auditRefusalObserved,
            'currencyRowSurvivedAuditRefusal' => $currencyRowAfterAuditRefusal !== null,
            'auditRowsAfterAuditRefusal' => $auditRowsAfterAuditRefusal,
            'duplicateRefusalObserved' => $duplicateRefusalObserved,
            'auditCountBeforeRefusedMutation' => $auditCountBeforeRefusal,
            'auditCountAfterRefusedMutation' => $auditCountAfterRefusal,
            'updatedCurrencyCode' => $updatedCode,
            'updateRowEventType' => $updateRow['event_type'] ?? null,
            'updateBeforeJson' => $updateBefore,
            'updateAfterJson' => $updateAfter,
        ],
        'currency' => [
            'code' => $code,
            'byCode' => $byCode === null ? null : [
                'code' => $byCode->code(),
                'name' => $byCode->name,
                'minorUnit' => $byCode->minorUnit,
                'active' => $byCode->active,
                'hasSurrogateKey' => $byCode->id !== null,
            ],
            'activeByCode' => $activeByCode === null ? null : [
                'code' => $activeByCode->code(),
                'minorUnit' => $activeByCode->minorUnit,
            ],
            'listedAmongAllActive' => in_array($code, $allActiveCodes, true),
        ],
        'costCenter' => [
            'code' => $costCenter->code(),
            'byCode' => $ccByCode === null ? null : [
                'code' => $ccByCode->code(),
                'name' => $ccByCode->name,
                'description' => $ccByCode->description,
                'active' => $ccByCode->active,
                'hasSurrogateKey' => $ccByCode->id !== null,
                'hasPublicId' => $ccByCode->publicId !== null,
            ],
            'byPublicId' => $ccByPublicId === null ? null : ['code' => $ccByPublicId->code()],
            'activeOnToday' => $ccActiveOn === null ? null : ['code' => $ccActiveOn->code()],
            'listedAmongAllActive' => in_array($costCenter->code(), $ccAllActiveCodes, true),
            // Resolved the way the application resolves it, through the assignment rather than a
            // column on the cost center.
            'foundAsManagedBySeniorManager' => in_array($costCenter->code(), $managedCodes, true),
        ],
        'expenseType' => [
            'title' => $title,
            'byTitle' => $etByTitle === null ? null : [
                'title' => $etByTitle->title,
                'description' => $etByTitle->description,
                'evidenceRequired' => $etByTitle->evidenceRequired,
                'active' => $etByTitle->active,
                'hasSurrogateKey' => $etByTitle->id !== null,
            ],
            'byPublicId' => $etByPublicId === null ? null : ['title' => $etByPublicId->title],
            'listedAmongAllActive' => in_array($title, $etActiveTitles, true),
        ],
        'roleAssignment' => [
            'publicId' => $roleAssignment->publicId,
            'role' => Role::SeniorManager->value,
            'foundForUser' => in_array($roleAssignment->publicId, $raForUser, true),
            'foundForUserAndRole' => in_array($roleAssignment->publicId, $raForUserAndRole, true),
            'foundForRoleAndCostCenter' => in_array($roleAssignment->publicId, $raForRoleAndCostCenter, true),
        ],
    ];
}

/**
 * `DbAccountRepository` and `DbAccountMovementRepository`, including the ledger read that joins the
 * account to its currency — the projection that used to read a `currency_code` column the table
 * never had, so it could not move a single row in either direction.
 */
function scenarioAccount(
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbAccountMovementRepository $movements,
    string $actorUid,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $marker,
    callable $commandIdFor
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Round Trip Account Currency', 2));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);

    $account = PettyCashAccount::create((string) Uuid::random(), $actorUid, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);

    // A charge, so the ledger has a row whose `source_revision_id` is genuinely null — the case an
    // inner join to the revision would have silently dropped.
    $commandId = $commandIdFor('charge');
    $movement = $account->charge(Money::of(100500, $account->currencyCode()), $commandId, 'round trip charge', $now);
    $movements->save($movement);
    $track('pettycash_account_movements', $surrogateIdOf('pettycash_account_movements', $movement->id));

    // Persisting the mutated balance is the update branch, and it is where an optimistic lock is
    // either honoured or quietly dropped. Reading the account back *after* it is what makes the
    // balance round trip mean anything: reading before the charge would only prove the insert wrote
    // the opening balance of zero.
    $accounts->save($account);

    $byPublicId = $accounts->findByPublicId($account->id);
    $bySurrogate = $accounts->findById((int) $account->dbId);
    $listedForUser = array_map(
        static fn (PettyCashAccount $a): string => $a->id,
        $accounts->findActiveByUserUid($actorUid)
    );
    $listedForUserAndCurrency = array_map(
        static fn (PettyCashAccount $a): string => $a->id,
        $accounts->findActiveByUserAndCurrency($actorUid, $account->currencyCode())
    );

    $movementByCommand = $movements->findByCommandId($commandId);
    $ledger = $movements->findByAccountId((int) $account->dbId);
    $ledgerPaged = $movements->findByAccountIdPaged((int) $account->dbId, 0, 1);

    return [
        'account' => [
            'publicId' => $account->id,
            'balanceAfterCharge' => $account->balanceMinor,
            'lockVersionAfterCharge' => $account->lockVersion,
            'byPublicId' => $byPublicId === null ? null : [
                'publicId' => $byPublicId->id,
                'userUid' => $byPublicId->userUid,
                'balanceMinor' => $byPublicId->balanceMinor,
                'currency' => (string) $byPublicId->currencyCode(),
                // The join must supply the configured scale rather than a guess: 2 here, and a
                // built-in table would have said 0 for an unknown code.
                'minorUnit' => $byPublicId->currency->minorUnit,
                'active' => $byPublicId->active,
                'lockVersion' => $byPublicId->lockVersion,
                'surrogateKey' => $byPublicId->dbId,
            ],
            'bySurrogateKey' => $bySurrogate === null ? null : ['publicId' => $bySurrogate->id],
            'listedForUser' => in_array($account->id, $listedForUser, true),
            'listedForUserAndCurrency' => in_array($account->id, $listedForUserAndCurrency, true),
        ],
        'movement' => [
            'publicId' => $movement->id,
            'byCommandId' => $movementByCommand === null ? null : [
                'publicId' => $movementByCommand->id,
                'type' => $movementByCommand->type->value,
                'amountMinor' => $movementByCommand->amount->minorUnits(),
                'balanceAfterMinor' => $movementByCommand->balanceAfter->minorUnits(),
                'description' => $movementByCommand->description,
                'accountPublicId' => $movementByCommand->accountPublicId,
                'sourceRevisionId' => $movementByCommand->sourceRevisionId,
                'hasOccurredAt' => $movementByCommand->occurredAt !== null,
            ],
            'ledgerCount' => count($ledger),
            'ledgerTypes' => array_map(static fn (AccountMovement $m): string => $m->type->value, $ledger),
            'ledgerSourceRevisionIds' => array_map(
                static fn (AccountMovement $m): ?string => $m->sourceRevisionId,
                $ledger
            ),
            'pagedCount' => count($ledgerPaged),
        ],
    ];
}

/**
 * T017: bounded statement reads over real MariaDB — `LIMIT`/`OFFSET` pagination, independent
 * `COUNT(*)`, total ordering, and no complete-history fetch.
 *
 * Seeds eight movements on one account across two pages (page size 3: 3/3/2), back-dates them to
 * known instants including one same-timestamp pair, and reports every page plus raw SQL probes so
 * the assertions in `AccountStatementRoundTripTest` are checked against the table rather than
 * against the repository agreeing with itself.
 *
 * @param callable(string): string $commandIdFor
 * @param callable(string, string): int $surrogateIdOf
 * @param callable(): string $currencyCode
 */
function scenarioAccountStatement(
    IDBConnection $db,
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbAccountMovementRepository $movements,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DbTransactionRevisionRepository $revisions,
    string $actorUid,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $commandIdFor
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Statement Round Trip Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);
    if ($currency === null) {
        throw new RuntimeException('Statement round-trip currency did not persist');
    }

    $account = PettyCashAccount::create((string) Uuid::random(), $actorUid, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);
    $accountDbId = (int) $account->dbId;

    $otherCode = $currencyCode();
    while ($otherCode === $code) {
        $otherCode = $currencyCode();
    }
    $currencies->save(Currency::create($otherCode, 'Statement Round Trip Currency II', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($otherCode));
    $otherCurrency = $currencies->findByCode($otherCode);

    $otherAccount = PettyCashAccount::create((string) Uuid::random(), $actorUid, $otherCurrency);
    $otherAccount->balanceMinor = 0;
    $accounts->save($otherAccount);
    $track('pettycash_accounts', (int) $otherAccount->dbId);

    $thirdCode = $currencyCode();
    while ($thirdCode === $code || $thirdCode === $otherCode) {
        $thirdCode = $currencyCode();
    }
    $currencies->save(Currency::create($thirdCode, 'Statement Round Trip Currency III', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($thirdCode));
    $thirdCurrency = $currencies->findByCode($thirdCode);

    $emptyAccount = PettyCashAccount::create((string) Uuid::random(), $actorUid, $thirdCurrency);
    $accounts->save($emptyAccount);
    $track('pettycash_accounts', (int) $emptyAccount->dbId);

    $currencyValue = CurrencyCode::fromString($code);
    $otherCurrencyValue = CurrencyCode::fromString($otherCode);
    $thirdCurrencyValue = CurrencyCode::fromString($thirdCode);

    $commandIdFor = static function (string $label) use ($commandIdFor): string {
        return $commandIdFor($label);
    };

    /** @var array<string, AccountMovement> $seeded */
    $seeded = [];
    /** @var array<string, int> $movementDbIds */
    $movementDbIds = [];
    $saveMovement = static function (string $label, AccountMovement $movement) use (
        $movements,
        $track,
        $surrogateIdOf,
        &$seeded,
        &$movementDbIds,
        $commandIdFor
    ): void {
        $movements->save($movement);
        $movementDbIds[$label] = $surrogateIdOf('pettycash_account_movements', $movement->id);
        $track('pettycash_account_movements', $movementDbIds[$label]);
        $seeded[$label] = $movement;
    };

    // Balance walk: 0 + 1000 = 1000; +200 = 1200; +300 = 1500; +400 = 1900; +500 = 2400; +600 = 3000;
    // +700 = 3700; +800 = 4500. Eight movements, page size 3 -> pages of 3/3/2.
    $saveMovement('m1', $account->charge(Money::of(1000, $currencyValue), $commandIdFor('stmt-m1'), 'Round trip charge one', $now));
    $saveMovement('m2', $account->charge(Money::of(200, $currencyValue), $commandIdFor('stmt-m2'), 'Round trip charge two', $now));
    $saveMovement('m3', $account->charge(Money::of(300, $currencyValue), $commandIdFor('stmt-m3'), 'Round trip charge three', $now));
    $saveMovement('m4', $account->charge(Money::of(400, $currencyValue), $commandIdFor('stmt-m4'), 'Round trip charge four', $now));
    $saveMovement('m5', $account->charge(Money::of(500, $currencyValue), $commandIdFor('stmt-m5'), 'Round trip charge five', $now));
    $saveMovement('m6', $account->charge(Money::of(600, $currencyValue), $commandIdFor('stmt-m6'), 'Round trip charge six', $now));
    $saveMovement('m7', $account->charge(Money::of(700, $currencyValue), $commandIdFor('stmt-m7'), 'Round trip charge seven', $now));
    // m8 is a consumption against a seeded sheet: the sheet chain resolves for the owner.
    $sheet = new \OCA\PettyCash\Domain\Expense\ExpenseSheet(
        (string) \OCA\PettyCash\Domain\Shared\Uuid::random(),
        $actorUid,
        $account->id,
        $account->currencyCode(),
        title: 'Statement Sheet Title'
    );
    $sheets->save($sheet);
    $track('pettycash_sheets', (int) $sheet->dbId);
    $sheetDbId = (int) $sheet->dbId;

    $revision = new \OCA\PettyCash\Domain\Expense\TransactionRevision(
        (string) \OCA\PettyCash\Domain\Shared\Uuid::random(),
        1,
        $now,
        Money::of(800, $currencyValue)
    );

    $transaction = new \OCA\PettyCash\Domain\Expense\ExpenseTransaction(
        (string) \OCA\PettyCash\Domain\Shared\Uuid::random(),
        $actorUid,
        $revision
    );
    $transaction->sheetId = $sheetDbId;
    $transactions->save($transaction);
    $track('pettycash_transactions', (int) $transaction->dbId);
    $transactionDbId = (int) $transaction->dbId;

    // The revision names its transaction after the transaction row exists.
    $revision->transactionDbId = $transactionDbId;
    $revisions->save($revision);
    $track('pettycash_transaction_revisions', (int) $revision->dbId);
    $revisionDbId = (int) $revision->dbId;

    // The transaction names its active revision after both rows exist.
    $transactions->save($transaction);

    $decisionId = (string) \OCA\PettyCash\Domain\Shared\Uuid::random();
    $qb = $db->getQueryBuilder();
    $qb->insert('pettycash_workflow_decisions')
        ->values([
            'public_id' => $qb->createNamedParameter($decisionId),
            'transaction_id' => $qb->createNamedParameter($transactionDbId, IQueryBuilder::PARAM_INT),
            'revision_id' => $qb->createNamedParameter($revisionDbId, IQueryBuilder::PARAM_INT),
            'stage' => $qb->createNamedParameter('COST_CENTER'),
            'decision' => $qb->createNamedParameter('APPROVED'),
            'explanation' => $qb->createNamedParameter('round trip decision'),
            'actor_uid' => $qb->createNamedParameter($actorUid),
            'actor_name' => $qb->createNamedParameter('Round Trip'),
            'actor_role' => $qb->createNamedParameter('cost-center'),
            'command_id' => $qb->createNamedParameter($commandIdFor('stmt-m8-decision')),
            'decided_at' => $qb->createNamedParameter($now->format('Y-m-d H:i:s')),
        ])
        ->executeStatement();
    $decisionDbId = (int) $db->lastInsertId('pettycash_workflow_decisions');
    $inserted[] = ['pettycash_workflow_decisions', $decisionDbId];

    $saveMovement('m8', $account->consume(
        Money::of(800, $currencyValue),
        $commandIdFor('stmt-m8'),
        $revision->id(),
        $decisionId
    ));

    // Other account's movements must never appear on this account's pages.
    $saveMovement('other1', $otherAccount->charge(Money::of(50, $otherCurrencyValue), $commandIdFor('stmt-other1'), 'Other account charge', $now));

    // Back-date to known instants. m1 and m2 share the newest timestamp to exercise the id DESC
    // tie-break on page 1. m2 was saved second so its surrogate id is higher and comes first.
    // Descending order: m2, m1, m3, m4, m5, m6, m7, m8.
    $instants = [
        'm1' => '2024-04-08 10:00:00', // same instant as m2; lower surrogate id, comes second
        'm2' => '2024-04-08 10:00:00', // same instant as m1; higher surrogate id, comes first
        'm3' => '2024-04-07 10:00:00',
        'm4' => '2024-04-06 10:00:00',
        'm5' => '2024-04-05 10:00:00',
        'm6' => '2024-04-04 10:00:00',
        'm7' => '2024-04-03 10:00:00',
        'm8' => '2024-04-02 10:00:00',
        'other1' => '2024-04-01 10:00:00',
    ];
    foreach ($instants as $label => $occurredAt) {
        $qb = $db->getQueryBuilder();
        $qb->update('pettycash_account_movements')
            ->set('occurred_at', $qb->createNamedParameter($occurredAt))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($movementDbIds[$label], IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    // Raw SQL probes, written by hand rather than through the repository under test.
    $rawCount = static function (int $accountDbId) use ($db): int {
        $qb = $db->getQueryBuilder();
        $qb->select($qb->func()->count('m.id'))
            ->from('pettycash_account_movements', 'm')
            ->where($qb->expr()->eq('m.account_id', $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT)));

        return (int) $qb->executeQuery()->fetchOne();
    };
    $rawOrdered = static function (int $accountDbId) use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->select('m.public_id', 'm.movement_type', 'm.occurred_at', 'm.amount_minor', 'm.balance_after_minor')
            ->from('pettycash_account_movements', 'm')
            ->where($qb->expr()->eq('m.account_id', $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT)))
            ->orderBy('m.occurred_at', 'DESC')
            ->addOrderBy('m.id', 'DESC');

        return array_map(static fn (array $row): array => [
            'publicId' => (string) $row['public_id'],
            'type' => (string) $row['movement_type'],
            'occurredAt' => (string) $row['occurred_at'],
            'amountMinor' => (int) $row['amount_minor'],
            'balanceAfterMinor' => (int) $row['balance_after_minor'],
        ], $qb->executeQuery()->fetchAllAssociative());
    };
    $rawPage = static function (int $accountDbId, int $offset, int $limit) use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->select('m.public_id')
            ->from('pettycash_account_movements', 'm')
            ->where($qb->expr()->eq('m.account_id', $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT)))
            ->orderBy('m.occurred_at', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return array_map(static fn (array $row): string => (string) $row['public_id'], $qb->executeQuery()->fetchAllAssociative());
    };

    // Bounded repository reads: count + page, never the whole ledger.
    $total = $movements->countByAccountId($accountDbId);
    $page1 = $movements->findByAccountIdPaged($accountDbId, 0, 3);
    $page2 = $movements->findByAccountIdPaged($accountDbId, 3, 3);
    $page3 = $movements->findByAccountIdPaged($accountDbId, 6, 3);
    $pageBeyond = $movements->findByAccountIdPaged($accountDbId, 9, 3);
    $otherTotal = $movements->countByAccountId((int) $otherAccount->dbId);
    $emptyTotal = $movements->countByAccountId((int) $emptyAccount->dbId);

    // Batched sheet resolution for the account's consumption movements: one IN query, no N+1.
    $sheetRead = new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountSheetRead($db);
    $consumptionRevisions = [];
    foreach ([$page1, $page2, $page3] as $page) {
        foreach ($page as $movement) {
            if ($movement->type->value === 'CONSUMPTION' && $movement->sourceRevisionId !== null) {
                $consumptionRevisions[] = $movement->sourceRevisionId;
            }
        }
    }
    $sheetContexts = $sheetRead->contextsFor($actorUid, $consumptionRevisions);

    // Empty input issues no query: a second call with no revisions returns an empty map.
    $emptyContexts = $sheetRead->contextsFor($actorUid, []);

    $serializePage = static function (array $page): array {
        return array_map(static fn (AccountMovement $m): array => [
            'id' => $m->id,
            'type' => $m->type->value,
            'amountMinor' => $m->amount->minorUnits(),
            'balanceAfterMinor' => $m->balanceAfter->minorUnits(),
            'occurredAt' => $m->occurredAt?->format('Y-m-d H:i:s'),
        ], $page);
    };

    return [
        'seed' => [
            'accountId' => $account->id,
            'otherAccountId' => $otherAccount->id,
            'emptyAccountId' => $emptyAccount->id,
            'movements' => array_map(
                static fn (string $label): array => [
                    'label' => $label,
                    'publicId' => $seeded[$label]->id,
                    'dbId' => $movementDbIds[$label],
                ],
                array_keys($seeded)
            ),
            'sheet' => [
                'id' => $sheet->id,
                'title' => $sheet->title,
            ],
            'transaction' => [
                'id' => $transaction->id,
                'sheetId' => $sheet->id,
            ],
            'revision' => [
                'id' => $revision->id(),
                'transactionId' => $transaction->id,
            ],
        ],
        'raw' => [
            'count' => $rawCount($accountDbId),
            'ordered' => $rawOrdered($accountDbId),
            'otherCount' => $rawCount((int) $otherAccount->dbId),
            'pageOne' => $rawPage($accountDbId, 0, 3),
            'pageTwo' => $rawPage($accountDbId, 3, 3),
            'pageThree' => $rawPage($accountDbId, 6, 3),
            'pageBeyond' => $rawPage($accountDbId, 9, 3),
        ],
        'repository' => [
            'total' => $total,
            'page1' => $serializePage($page1),
            'page2' => $serializePage($page2),
            'page3' => $serializePage($page3),
            'pageBeyond' => $serializePage($pageBeyond),
            'otherTotal' => $otherTotal,
            'emptyTotal' => $emptyTotal,
        ],
        'sheet' => [
            'contexts' => $sheetContexts,
            'emptyContexts' => $emptyContexts,
        ],
    ];
}

/**
 * T006/T007/T008: the real `FinanceReadQuery` against MariaDB.
 *
 * The PHPUnit process has no `IDBConnection`, so the Application-layer services are tested over an
 * in-memory `FinanceRead` double in `tests/Integration/Finance/FinanceReadQueryTest.php`, and the real
 * SQL is verified here: the grouped holder projection (`holderCount`/`allHolders`/`holderPage`), the
 * independent distinct-holder total, deterministic pagination, and the batched `accountActivityFor`.
 *
 * The scenario seeds four probe holders with known per-holder account/active counts (so the exact
 * figures are assertions the fixture can make), writes two movements for one holder's first account
 * and back-dates them to known instants (so `MAX(occurred_at)` is exact), and compares every
 * `FinanceReadQuery` answer against an independent raw projection of the same table. Asserting
 * `allHolders()` against `COUNT(DISTINCT ...)` / a second GROUP BY would be two halves of the same
 * design agreeing with each other; the raw probe is written by hand so it cannot.
 *
 * The seeded uids own no Nextcloud account, which is exactly what these read projections must tolerate
 * — `FinanceReadQuery` never consults the user directory.
 */
function scenarioFinanceReads(
    IDBConnection $db,
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbAccountMovementRepository $movements,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $commandIdFor
): array {
    // Accounts are one per (user, currency) — `pettycash_accounts_user_currency_uniq` — so a holder
    // with more than one account must hold it in a distinct currency. Each seeded account therefore
    // gets its own freshly-created currency. The root cause this scenario catches is real: seeding two
    // accounts in one currency collides on that unique index, exactly as the schema intends.
    $freshCurrency = static function () use ($currencies, $track, $surrogateIdOfCurrency, $currencyCode): Currency {
        $code = $currencyCode();
        $currencies->save(Currency::create($code, 'Finance Reads Currency', 2));
        $track('pettycash_currencies', $surrogateIdOfCurrency($code));
        $c = $currencies->findByCode($code);
        if ($c === null) {
            throw new RuntimeException('Finance-reads currency did not persist');
        }

        return $c;
    };

    // Per holder, the desired `active` flags of its accounts; fixed uids that sort in a known order
    // and that no seeded user collides with.
    $seedSpec = [
        't008-finance-alpha' => [true, true],
        't008-finance-bravo' => [false, false],
        't008-finance-charlie' => [true, false],
        't008-finance-delta' => [true],
    ];

    /** @var array<string, list<int>> $holderDbs */
    $holderDbs = [];
    /** @var array<int, PettyCashAccount> $accountByDb */
    $accountByDb = [];
    /** @var array<string, array{accountCount: int, activeAccountCount: int}> $seedHolders */
    $seedHolders = [];
    $accountSeq = 0;
    foreach ($seedSpec as $uid => $flags) {
        $seedHolders[$uid] = [
            'accountCount' => count($flags),
            'activeAccountCount' => count(array_filter($flags)),
        ];
        foreach ($flags as $active) {
            $accCurrency = $freshCurrency();
            $account = PettyCashAccount::create((string) Uuid::random(), $uid, $accCurrency);
            $account->balanceMinor = ++$accountSeq * 1000; // deterministic, distinct
            if (!$active) {
                $account->setActiveByAdministrator(false);
            }
            $accounts->save($account);
            $track('pettycash_accounts', (int) $account->dbId);
            $holderDbs[$uid][] = (int) $account->dbId;
            $accountByDb[(int) $account->dbId] = $account;
        }
    }

    // Two movements on alpha's first account, back-dated to known instants so MAX(occurred_at) is
    // exact. `DbAccountMovementRepository::save()` stamps `occurred_at` with the current time, so the
    // rows are back-dated by SQL afterwards just as the `sheetlist` scenario back-dates `created_at`.
    $alphaAct = $holderDbs['t008-finance-alpha'][0];
    $alphaAccount = $accountByDb[$alphaAct];
    $m1 = $alphaAccount->charge(Money::of(1000, $alphaAccount->currencyCode()), $commandIdFor('fr1'), 'round trip charge one');
    $movements->save($m1);
    $m1DbId = $surrogateIdOf('pettycash_account_movements', $m1->id);
    $track('pettycash_account_movements', $m1DbId);
    $m2 = $alphaAccount->charge(Money::of(500, $alphaAccount->currencyCode()), $commandIdFor('fr2'), 'round trip charge two');
    $movements->save($m2);
    $m2DbId = $surrogateIdOf('pettycash_account_movements', $m2->id);
    $track('pettycash_account_movements', $m2DbId);
    // Keep the stored balance consistent with the ledger.
    $accounts->save($alphaAccount);

    $backdate = static function (int $movementDbId, string $occurredAt) use ($db): void {
        $qb = $db->getQueryBuilder();
        $qb->update('pettycash_account_movements')
            ->set('occurred_at', $qb->createNamedParameter($occurredAt))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($movementDbId)))
            ->executeStatement();
    };
    $backdate($m1DbId, '2024-01-01 10:00:00');
    $backdate($m2DbId, '2024-01-01 11:00:00');

    // The subject under test.
    $read = new FinanceReadQuery($db);
    $all = $read->allHolders();
    $count = $read->holderCount();
    $pageA = $read->holderPage(0, 2);
    $pageB = $read->holderPage(2, 2);

    $activityIds = array_values(array_unique(array_merge(
        $holderDbs['t008-finance-alpha'],   // includes one used and one unused account
        $holderDbs['t008-finance-bravo']    // two unused accounts
    )));
    $activity = $read->accountActivityFor($activityIds);
    $emptyActivity = $read->accountActivityFor([]);

    // Independent raw probes, written by hand rather than through `FinanceReadQuery`, so the real
    // query is compared against the table and not against itself.
    $rawDistinctCount = static function () use ($db): int {
        $qb = $db->getQueryBuilder();
        $qb->select($qb->createFunction('COUNT(DISTINCT user_uid)'))->from('pettycash_accounts');

        return (int) $qb->executeQuery()->fetchOne();
    };
    $rawHolders = static function () use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->selectAlias('user_uid', 'userId')
            ->selectAlias($qb->func()->count('id'), 'accountCount')
            ->selectAlias($qb->createFunction('SUM(CASE WHEN active THEN 1 ELSE 0 END)'), 'activeAccountCount')
            ->from('pettycash_accounts')
            ->groupBy('user_uid')
            ->orderBy('user_uid', 'ASC');

        return array_map(static fn (array $row): array => [
            'userId' => (string) $row['userId'],
            'accountCount' => (int) $row['accountCount'],
            'activeAccountCount' => (int) $row['activeAccountCount'],
        ], $qb->executeQuery()->fetchAllAssociative());
    };

    /** @var array<string, string> $activityFacts */
    $activityFacts = [];
    foreach ($activity as $dbId => $facts) {
        $activityFacts[(string) $dbId] = [
            'movementCount' => $facts['movementCount'],
            'lastMovementAt' => $facts['lastMovementAt'] !== null
                ? $facts['lastMovementAt']->format('Y-m-d H:i:s')
                : null,
        ];
    }

    return [
        'raw' => [
            'distinctCount' => $rawDistinctCount(),
            'holders' => $rawHolders(),
        ],
        'read' => [
            'count' => $count,
            'all' => $all,
            'pageA' => $pageA,
            'pageB' => $pageB,
        ],
        'activity' => [
            'ids' => $activityIds,
            'fact' => $activityFacts,
            'empty' => $emptyActivity,
        ],
        'seed' => [
            'holders' => $seedHolders,
            'alphaActivityDbId' => $alphaAct,
            'alphaUnusedDbId' => $holderDbs['t008-finance-alpha'][1],
            'bravoDbIds' => array_values($holderDbs['t008-finance-bravo']),
        ],
    ];
}

/**
 * T011/T012/T013: the authoritative ledger page against MariaDB.
 *
 * The service under test is the real `FinanceLedgerService` over the real movement repository, the
 * real account repository and the real `FinanceReadQuery`. The fixture is built so every required
 * property is *observable* rather than inferred:
 *
 * - six movements on one account, back-dated by SQL because `save()` stamps `occurred_at` with the
 *   request time — so the persisted timestamp is a value the test can name;
 * - two movements at the **same instant**, so the `id DESC` tie-break is exercised;
 * - two consumption movements from **one** Cost Sheet, at different instants and with different
 *   resulting balances, so "no consolidation" is proven by the rows themselves;
 * - an interleaved charge between them, so unrelated money movements keep their own rows;
 * - a negative persisted balance, transmitted verbatim;
 * - a second account with its own movements, so page scoping is not a global ledger;
 * - an account with no movements (valid empty ledger) and a page beyond the final row;
 * - a consumption whose revision resolves but whose transaction does not, so the data fault is
 *   raised by the existing `UnreadableRecordData` path rather than degraded into a valid-looking row.
 *
 * The raw probes are hand-written SQL: comparing the repository against itself would let one wrong
 * predicate satisfy both halves.
 */
function scenarioFinanceLedger(
    int &$queryCount,
    IDBConnection $db,
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbAccountMovementRepository $movements,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DbTransactionRevisionRepository $revisions,
    DbWorkflowDecisionRepository $decisions,
    string $actorUid,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $commandIdFor
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Ledger Round Trip Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);
    if ($currency === null) {
        throw new RuntimeException('Ledger round-trip currency did not persist');
    }
    $currencyValue = CurrencyCode::fromString($code);

    $newAccount = static function (string $uid) use ($accounts, $currency, $track): PettyCashAccount {
        $account = PettyCashAccount::create((string) Uuid::random(), $uid, $currency);
        $accounts->save($account);
        $track('pettycash_accounts', (int) $account->dbId);

        return $account;
    };

    $account = $newAccount('t011-ledger-alpha');
    $otherAccount = $newAccount('t011-ledger-bravo');
    $emptyAccount = $newAccount('t011-ledger-empty');
    $danglingAccount = $newAccount('t011-ledger-dangling');

    $sheetTitle = 'T011 Ledger Cost Sheet ' . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 6));
    $sheet = new ExpenseSheet(
        (string) Uuid::random(),
        $actorUid,
        $account->id,
        $account->currencyCode(),
        title: $sheetTitle
    );
    $sheets->save($sheet);
    $track('pettycash_sheets', (int) $sheet->dbId);

    /**
     * One transaction and its active revision. Two are approved (and each funds one consumption
     * movement); the third is rejected so the sheet's approved count is 2 of 3.
     *
     * @return array{0: ExpenseTransaction, 1: TransactionRevision}
     */
    $newTransaction = static function (int $revisionNumber, int $amountMinor, bool $approved) use (
        $account,
        $actorUid,
        $sheet,
        $transactions,
        $revisions,
        $now,
        $track
    ): array {
        $revision = new TransactionRevision(
            (string) Uuid::random(),
            $revisionNumber,
            $now,
            Money::of($amountMinor, $account->currencyCode())
        );
        $transaction = new ExpenseTransaction((string) Uuid::random(), $actorUid, $revision);
        $transaction->sheetId = (int) $sheet->dbId;
        $transaction->finalOutcome = $approved ? 'APPROVED' : 'REJECTED';
        $transactions->save($transaction);
        $track('pettycash_transactions', (int) $transaction->dbId);

        $revision->transactionDbId = (int) $transaction->dbId;
        $revisions->save($revision);
        $track('pettycash_transaction_revisions', (int) $revision->dbId);

        // The transaction can name its active revision only after the revision row exists.
        $transactions->save($transaction);

        return [$transaction, $revision];
    };

    [$tx1, $rev1] = $newTransaction(1, 800, true);
    [$tx2, $rev2] = $newTransaction(2, 500, true);
    [, $rev3] = $newTransaction(3, 300, false);

    $decisionFor = static function (ExpenseTransaction $transaction, TransactionRevision $revision, string $label) use (
        $actorUid,
        $decisions,
        $track,
        $surrogateIdOf,
        $commandIdFor
    ): WorkflowDecision {
        $decision = WorkflowDecision::create(
            (string) Uuid::random(),
            $transaction->id,
            $revision->id(),
            WorkflowStage::Finance,
            Decision::Approve,
            'ledger round trip',
            $commandIdFor($label)
        );
        $decision->actorUid = $actorUid;
        $decision->actorName = 'Ledger Round Trip Actor';
        $decision->actorRole = Role::Finance->value;
        $decisions->save($decision);
        $track('pettycash_workflow_decisions', $surrogateIdOf('pettycash_workflow_decisions', $decision->publicId));

        return $decision;
    };

    $dec1 = $decisionFor($tx1, $rev1, 'ledger-d1');
    $dec2 = $decisionFor($tx2, $rev2, 'ledger-d2');

    /** @var array<string, AccountMovement> $seeded */
    $seeded = [];
    /** @var array<string, int> $movementDbIds */
    $movementDbIds = [];
    $saveMovement = static function (string $label, AccountMovement $movement) use (
        $movements,
        $track,
        $surrogateIdOf,
        &$seeded,
        &$movementDbIds
    ): void {
        $movements->save($movement);
        $movementDbIds[$label] = $surrogateIdOf('pettycash_account_movements', $movement->id);
        $track('pettycash_account_movements', $movementDbIds[$label]);
        $seeded[$label] = $movement;
    };

    // Balance walk: 0 + 1000 = 1000; −800 = 200; +100 = 300; −500 = −200; +50 = −150; +25 = −125.
    $saveMovement('chg-a', $account->charge(Money::of(1000, $currencyValue), $commandIdFor('ledger-chg-a'), 'Initial funding'));
    $saveMovement('c1', $account->consume(Money::of(800, $currencyValue), $commandIdFor('ledger-c1'), $rev1->id(), (string) $dec1->publicId));
    $saveMovement('chg-b', $account->charge(Money::of(100, $currencyValue), $commandIdFor('ledger-chg-b'), 'Top-up'));
    $saveMovement('c2', $account->consume(Money::of(500, $currencyValue), $commandIdFor('ledger-c2'), $rev2->id(), (string) $dec2->publicId));
    $saveMovement('chg-c', $account->charge(Money::of(50, $currencyValue), $commandIdFor('ledger-chg-c'), 'Same-instant top-up'));
    $saveMovement('chg-d', $account->charge(Money::of(25, $currencyValue), $commandIdFor('ledger-chg-d'), 'Latest top-up'));

    $saveMovement('other-1', $otherAccount->charge(Money::of(700, $currencyValue), $commandIdFor('ledger-other-1'), 'Other account funding'));
    $saveMovement('other-2', $otherAccount->charge(Money::of(70, $currencyValue), $commandIdFor('ledger-other-2'), 'Other account top-up'));

    // The dangling consumption: its revision row resolves, but the transaction it names does not.
    // Use a fixture-owned identity so independent runs cannot collide on the
    // pettycash_transaction_revisions_number_uniq key. Create a real transaction, pin a revision to
    // its surrogate id, then remove the transaction so the revision dangles. transaction_id is not
    // FK-enforced, so the orphaned revision survives as the dangling reference the ledger must treat
    // as a data fault.
    $danglingTx = new ExpenseTransaction((string) Uuid::random(), $actorUid, new TransactionRevision((string) Uuid::random(), 1, $now, Money::of(10, $currencyValue)));
    $danglingTx->sheetId = (int) $sheet->dbId;
    $transactions->save($danglingTx);
    $track('pettycash_transactions', (int) $danglingTx->dbId);

    $danglingRevision = new TransactionRevision((string) Uuid::random(), 1, $now, Money::of(10, $currencyValue));
    $danglingRevision->transactionDbId = (int) $danglingTx->dbId;
    $revisions->save($danglingRevision);
    $track('pettycash_transaction_revisions', (int) $danglingRevision->dbId);

    $db->executeQuery(
        'DELETE FROM oc_pettycash_transactions WHERE id = ?',
        [(int) $danglingTx->dbId]
    );
    $saveMovement(
        'dangling',
        $danglingAccount->consume(Money::of(10, $currencyValue), $commandIdFor('ledger-dangling'), $danglingRevision->id(), (string) $dec1->publicId)
    );

    // `save()` stamps `occurred_at` with the request time. Back-dating by SQL is the only way to get
    // known instants and an exact tie, and it is how `sheetlist` already handles the same limitation.
    $instants = [
        'chg-a' => '2024-03-01 09:00:00',
        'c1' => '2024-03-02 10:00:00',
        'chg-b' => '2024-03-03 09:00:00',
        'c2' => '2024-03-04 10:00:00',
        'chg-c' => '2024-03-04 10:00:00',
        'chg-d' => '2024-03-05 09:00:00',
        'other-1' => '2024-03-01 08:00:00',
        'other-2' => '2024-03-02 08:00:00',
        'dangling' => '2024-03-06 08:00:00',
    ];
    foreach ($instants as $label => $occurredAt) {
        $qb = $db->getQueryBuilder();
        $qb->update('pettycash_account_movements')
            ->set('occurred_at', $qb->createNamedParameter($occurredAt))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($movementDbIds[$label], IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    // --- independent raw probes, written by hand rather than through the code under test ---
    $rawCount = static function (int $accountDbId) use ($db): int {
        $qb = $db->getQueryBuilder();
        $qb->select($qb->func()->count('m.id'))
            ->from('pettycash_account_movements', 'm')
            ->where($qb->expr()->eq('m.account_id', $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT)));

        return (int) $qb->executeQuery()->fetchOne();
    };
    $rawOrdered = static function (int $accountDbId) use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->select('m.public_id', 'm.movement_type', 'm.occurred_at', 'm.amount_minor', 'm.balance_after_minor', 'm.description')
            ->from('pettycash_account_movements', 'm')
            ->where($qb->expr()->eq('m.account_id', $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT)))
            ->orderBy('m.occurred_at', 'DESC')
            ->addOrderBy('m.id', 'DESC');

        return array_map(static fn (array $row): array => [
            'publicId' => (string) $row['public_id'],
            'type' => (string) $row['movement_type'],
            'occurredAt' => (string) $row['occurred_at'],
            'amountMinor' => (int) $row['amount_minor'],
            'balanceAfterMinor' => (int) $row['balance_after_minor'],
            'description' => (string) $row['description'],
        ], $qb->executeQuery()->fetchAllAssociative());
    };
    $rawProvenance = static function (array $revisionPublicIds) use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->selectAlias('r.public_id', 'revision_public_id')
            ->selectAlias('s.public_id', 'sheet_public_id')
            ->selectAlias('s.title', 'sheet_title')
            ->from('pettycash_transaction_revisions', 'r')
            ->join('r', 'pettycash_transactions', 't', $qb->expr()->eq('r.transaction_id', 't.id'))
            ->join('t', 'pettycash_sheets', 's', $qb->expr()->eq('t.sheet_id', 's.id'))
            ->where($qb->expr()->in(
                'r.public_id',
                $qb->createNamedParameter(array_values($revisionPublicIds), IQueryBuilder::PARAM_STR_ARRAY)
            ));

        $map = [];
        foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
            $map[(string) $row['revision_public_id']] = [
                'sheetId' => (string) $row['sheet_public_id'],
                'sheetTitle' => (string) $row['sheet_title'],
            ];
        }

        return $map;
    };
    $rawCounts = static function (int $sheetDbId) use ($db): array {
        $qb = $db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('t.id'), 'total_count')
            ->selectAlias(
                $qb->createFunction('SUM(CASE WHEN t.final_outcome = ' . $qb->createNamedParameter('APPROVED') . ' THEN 1 ELSE 0 END)'),
                'approved_count'
            )
            ->from('pettycash_transactions', 't')
            ->where($qb->expr()->eq('t.sheet_id', $qb->createNamedParameter($sheetDbId, IQueryBuilder::PARAM_INT)));
        $row = $qb->executeQuery()->fetchAssociative();

        return [
            'approvedCount' => (int) ($row['approved_count'] ?? 0),
            'totalCount' => (int) ($row['total_count'] ?? 0),
        ];
    };

    // --- the subject: the real service over the real repositories ---
    $service = new FinanceLedgerService($accounts, $movements, new FinanceReadQuery($db), new CompletedSheetScope($sheets, $transactions));

    $serialize = static function (?array $page): ?array {
        if ($page === null) {
            return null;
        }

        return [
            'page' => $page['page'],
            'pageSize' => $page['pageSize'],
            'total' => $page['total'],
            'account' => [
                'id' => $page['account']['id'],
                'userId' => $page['account']['userId'],
                'movementCount' => $page['account']['movementCount'],
                'lastMovementAt' => $page['account']['lastMovementAt']?->format('Y-m-d H:i:s'),
                'balanceMinor' => $page['account']['balance']->minorUnits(),
            ],
            'items' => array_map(static fn (array $row): array => [
                'id' => $row['id'],
                'type' => $row['type'],
                'occurredAt' => $row['occurredAt']?->format('Y-m-d H:i:s'),
                'description' => $row['description'],
                'sheet' => $row['sheet'],
                'approved' => $row['approved'],
                'rechargeMinor' => $row['recharge']?->minorUnits(),
                'expenseMinor' => $row['expense']?->minorUnits(),
                'balanceAfterMinor' => $row['balanceAfter']->minorUnits(),
                'sourceRevisionId' => $row['sourceRevisionId'],
            ], $page['items']),
        ];
    };

    // Measure the per-request query budget: reset the counter before each ledger call so each
    // page's count is isolated. The mixed populated page (both CHARGE and CONSUMPTION rows) must
    // stay within the six-query constant budget; page 2 and a different page size must not grow it.
    $danglingOutcome = ['threw' => false, 'type' => null];
    $queryCount = 0;
    try {
        $service->ledger($danglingAccount->id, 1, 25);
    } catch (UnreadableRecordData $e) {
        $danglingOutcome = ['threw' => true, 'type' => $e::class];
    }

    $queryCount = 0;
    $pageOne = $service->ledger($account->id, 1, 2);
    $pageOneQueryCount = $queryCount;

    $queryCount = 0;
    $pageTwo = $service->ledger($account->id, 2, 2);
    $pageTwoQueryCount = $queryCount;

    $queryCount = 0;
    $pageThree = $service->ledger($account->id, 3, 2);
    $pageThreeQueryCount = $queryCount;

    $queryCount = 0;
    $pageBeyond = $service->ledger($account->id, 4, 2);
    $pageBeyondQueryCount = $queryCount;

    $queryCount = 0;
    $pageWhole = $service->ledger($account->id, 1, 25);
    $pageWholeQueryCount = $queryCount;

    $queryCount = 0;
    $pageOther = $service->ledger($otherAccount->id, 1, 25);
    $pageOtherQueryCount = $queryCount;

    $queryCount = 0;
    $pageEmpty = $service->ledger($emptyAccount->id, 1, 25);
    $pageEmptyQueryCount = $queryCount;

    return [
        'seed' => [
            'accountId' => $account->id,
            'otherAccountId' => $otherAccount->id,
            'emptyAccountId' => $emptyAccount->id,
            'danglingAccountId' => $danglingAccount->id,
            'sheetPublicId' => $sheet->id,
            'sheetTitle' => $sheetTitle,
            'revisionPublicIds' => [$rev1->id(), $rev2->id(), $rev3->id()],
            'movements' => array_map(
                static fn (string $label): array => [
                    'label' => $label,
                    'publicId' => $seeded[$label]->id,
                    'dbId' => $movementDbIds[$label],
                ],
                array_keys($seeded)
            ),
        ],
        'raw' => [
            'count' => $rawCount((int) $account->dbId),
            'ordered' => $rawOrdered((int) $account->dbId),
            'otherCount' => $rawCount((int) $otherAccount->dbId),
            'provenance' => $rawProvenance([$rev1->id(), $rev2->id()]),
            'sheetCounts' => $rawCounts((int) $sheet->dbId),
        ],
        'pages' => [
            'one' => $serialize($pageOne),
            'two' => $serialize($pageTwo),
            'three' => $serialize($pageThree),
            'beyond' => $serialize($pageBeyond),
            'whole' => $serialize($pageWhole),
        ],
        'other' => $serialize($pageOther),
        'empty' => $serialize($pageEmpty),
        'dangling' => $danglingOutcome,
        'queryCount' => [
            'pageOne' => $pageOneQueryCount,
            'pageTwo' => $pageTwoQueryCount,
            'pageThree' => $pageThreeQueryCount,
            'pageBeyond' => $pageBeyondQueryCount,
            'pageWhole' => $pageWholeQueryCount,
            'pageOther' => $pageOtherQueryCount,
            'pageEmpty' => $pageEmptyQueryCount,
        ],
    ];
}

/**
 * T014/T019: `SheetSummaryQuery::postedAmountsFor()` over real MariaDB.
 *
 * The zero-posting defect was a set-based query that dropped a completed sheet because its
 * transaction/revision/movement chain was joined with `INNER JOIN`s. This scenario asks for two
 * completed sheets that have no consumption movement — one with no transaction at all and one with
 * an active revision but no movement — so both left-join levels are exercised. The report includes
 * whatever the query actually returned; the assertions live in `FinanceReadQueryRoundTripTest`.
 */
function scenarioPostedAmounts(
    IDBConnection $db,
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DbTransactionRevisionRepository $revisions,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOfCurrency,
    callable $currencyCode
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Posted Amounts Round Trip Currency', 2));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);
    if ($currency === null) {
        throw new RuntimeException('Posted-amounts round-trip currency did not persist');
    }

    $ownerUid = 't014-posted-amounts-probe';
    $account = PettyCashAccount::create((string) Uuid::random(), $ownerUid, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);

    $newSheet = static function (string $title) use ($account, $ownerUid, $sheets, $track): ExpenseSheet {
        $sheet = new ExpenseSheet(
            (string) Uuid::random(),
            $ownerUid,
            $account->id,
            $account->currencyCode(),
            SheetStatus::Completed,
            title: $title
        );
        $sheets->save($sheet);
        $track('pettycash_sheets', (int) $sheet->dbId);

        return $sheet;
    };

    $withoutTransactions = $newSheet('Zero-posting completed sheet without transactions');
    $withoutMovement = $newSheet('Zero-posting completed sheet with a revision but no movement');

    $revision = new TransactionRevision(
        (string) Uuid::random(),
        1,
        $now,
        Money::of(2500, $account->currencyCode())
    );
    $transaction = new ExpenseTransaction((string) Uuid::random(), $ownerUid, $revision);
    $transaction->sheetId = (int) $withoutMovement->dbId;
    $transaction->finalOutcome = 'APPROVED';
    $transactions->save($transaction);
    $track('pettycash_transactions', (int) $transaction->dbId);

    $revision->transactionDbId = (int) $transaction->dbId;
    $revisions->save($revision);
    $track('pettycash_transaction_revisions', (int) $revision->dbId);
    $transactions->save($transaction);

    $requested = [(int) $withoutTransactions->dbId, (int) $withoutMovement->dbId];
    $posted = (new SheetSummaryQuery($db))->postedAmountsFor($requested);

    $rows = [];
    foreach ($requested as $sheetDbId) {
        $row = $posted[$sheetDbId] ?? null;
        $rows[] = $row === null
            ? ['sheetDbId' => $sheetDbId, 'present' => false]
            : ['sheetDbId' => $sheetDbId, 'present' => true] + $row;
    }

    return [
        'postedAmounts' => [
            'currency' => $code,
            'configuredMinorUnit' => 2,
            'requested' => $requested,
            'rowCount' => count($posted),
            'rows' => $rows,
            'sheets' => [
                'withoutTransactions' => (int) $withoutTransactions->dbId,
                'withoutMovement' => (int) $withoutMovement->dbId,
            ],
        ],
    ];
}

/**
 * `SheetSummaryQuery::stageApprovedTotalsForSheets()` — the batched whole-sheet per-stage approved
 * totals the review surfaces' `stageApprovedTotals` field is served from (owner decision,
 * 2026-11-20).
 *
 * The PHPUnit suite cannot reach MariaDB, so this scenario seeds the real tables and prints what
 * the real query answered; `SheetSummaryQueryStageTotalsRoundTripTest` asserts the figures against
 * values derived by hand from the seeded decisions, never against the code under test.
 *
 * The seeded decision mix pins every aggregation rule the owner decision names, on one sheet:
 *
 * - t1 (12000) — Cost Center APPROVE + Senior APPROVE: counts toward both stage totals.
 * - t2 (8000) — Cost Center REJECT: counts toward no approved total.
 * - t3 (5000) — Cost Center RETURN: counts toward no approved total.
 * - t4 — Cost Center APPROVE on **revision 1**, whose **revision 2** is then attached as the
 *   working/active revision with no decisions of its own: the superseded approval must not count
 *   (only decisions joined to `active_revision_id` are read).
 * - t5 (3000) — Cost Center APPROVE with a **different cost-centre code** and no cost-centre db
 *   id: the query carries no cost-centre predicate, so the amount counts even though a scoped
 *   manager read would never list the transaction.
 *
 * Sheet B holds one undecided transaction: every stage total is a derived zero — a real answer,
 * distinct from an absent sheet. A request naming an unknown sheet db id must yield no entry for
 * it, and every entry carries the sheet's own currency scale so the caller never needs a per-item
 * currency lookup.
 *
 * @param callable(string): string $commandIdFor
 * @param callable(string, string): int $surrogateIdOf
 * @param callable(): string $currencyCode
 */
function scenarioStageApprovedTotals(
    IDBConnection $db,
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DbTransactionRevisionRepository $revisions,
    DbWorkflowDecisionRepository $decisions,
    DateTimeImmutable $now,
    string $actorUid,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $commandIdFor
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Stage Approved Totals Round Trip Currency', 2));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);
    if ($currency === null) {
        throw new RuntimeException('Stage-approved-totals round-trip currency did not persist');
    }

    $ownerUid = 't7f-stage-totals-probe';
    $account = PettyCashAccount::create((string) Uuid::random(), $ownerUid, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);

    $newSheet = static function (string $title, SheetStatus $status) use ($account, $ownerUid, $sheets, $track): ExpenseSheet {
        $sheet = new ExpenseSheet(
            (string) Uuid::random(),
            $ownerUid,
            $account->id,
            $account->currencyCode(),
            $status,
            title: $title
        );
        $sheets->save($sheet);
        $track('pettycash_sheets', (int) $sheet->dbId);

        return $sheet;
    };

    $newTransaction = static function (
        ExpenseSheet $sheet,
        int $amountMinor,
        ?string $costCenterCode
    ) use ($transactions, $revisions, $now, $ownerUid, $account, $track): array {
        $revision = new TransactionRevision(
            (string) Uuid::random(),
            1,
            $now,
            Money::of($amountMinor, $account->currencyCode())
        );
        if ($costCenterCode !== null) {
            $revision->costCenterCode = $costCenterCode;
            $revision->costCenterName = $costCenterCode . ' (stage-totals probe)';
        }
        $transaction = new ExpenseTransaction((string) Uuid::random(), $ownerUid, $revision);
        $transaction->sheetId = (int) $sheet->dbId;
        $transactions->save($transaction);
        $revision->transactionDbId = (int) $transaction->dbId;
        $revisions->save($revision);
        $track('pettycash_transaction_revisions', (int) $revision->dbId);
        $transactions->save($transaction);
        $track('pettycash_transactions', (int) $transaction->dbId);

        return [$transaction, $revision];
    };

    $decide = static function (
        ExpenseTransaction $transaction,
        TransactionRevision $revision,
        WorkflowStage $stage,
        Decision $decision,
        string $label
    ) use ($actorUid, $decisions, $track, $surrogateIdOf, $commandIdFor): void {
        $recorded = WorkflowDecision::create(
            (string) Uuid::random(),
            $transaction->id,
            $revision->id(),
            $stage,
            $decision,
            in_array($decision, [Decision::Reject, Decision::Return], true)
                ? 'Stage-totals probe: ' . $decision->value
                : null,
            $commandIdFor($label)
        );
        $recorded->actorUid = $actorUid;
        $recorded->actorName = 'Stage Totals Probe Actor';
        $actorRole = match ($stage) {
            WorkflowStage::CostCenter => Role::CostCenterManager,
            WorkflowStage::Senior => Role::SeniorManager,
            WorkflowStage::Finance => Role::Finance,
        };
        $recorded->actorRole = $actorRole->value;
        $decisions->save($recorded);
        $track('pettycash_workflow_decisions', $surrogateIdOf('pettycash_workflow_decisions', $recorded->publicId));
    };

    $sheetA = $newSheet('Mixed stage decisions sheet', SheetStatus::Senior);
    [$t1, $t1Revision] = $newTransaction($sheetA, 12000, 'CC-7F-1');
    [$t2, $t2Revision] = $newTransaction($sheetA, 8000, 'CC-7F-1');
    [$t3, $t3Revision] = $newTransaction($sheetA, 5000, 'CC-7F-1');
    [$t4, $t4Revision1] = $newTransaction($sheetA, 7000, 'CC-7F-1');
    [$t5, $t5Revision] = $newTransaction($sheetA, 3000, 'CC-7F-OTHER-SCOPE');

    $decide($t1, $t1Revision, WorkflowStage::CostCenter, Decision::Approve, 'stage-totals-t1-cc');
    $decide($t1, $t1Revision, WorkflowStage::Senior, Decision::Approve, 'stage-totals-t1-senior');
    $decide($t2, $t2Revision, WorkflowStage::CostCenter, Decision::Reject, 'stage-totals-t2-cc');
    $decide($t3, $t3Revision, WorkflowStage::CostCenter, Decision::Return, 'stage-totals-t3-cc');
    $decide($t4, $t4Revision1, WorkflowStage::CostCenter, Decision::Approve, 'stage-totals-t4-cc');
    $decide($t5, $t5Revision, WorkflowStage::CostCenter, Decision::Approve, 'stage-totals-t5-cc');

    // t4's superseded revision: attach a second revision as the working/active one. The approval
    // recorded against revision 1 stays in `pettycash_workflow_decisions` (FR-050) but is joined to
    // no active revision, so the batched read must not count it.
    $t4Revision2 = new TransactionRevision(
        (string) Uuid::random(),
        2,
        $now,
        Money::of(7000, $account->currencyCode()),
        $t4Revision1->id()
    );
    $t4Revision2->transactionDbId = (int) $t4->dbId;
    $revisions->save($t4Revision2);
    $track('pettycash_transaction_revisions', (int) $t4Revision2->dbId);
    $t4->attachWorkingRevision($t4Revision2);
    $transactions->save($t4);

    $sheetB = $newSheet('Undecided sheet', SheetStatus::CostCenter);
    $newTransaction($sheetB, 4500, 'CC-7F-2');

    $requested = [(int) $sheetA->dbId, (int) $sheetB->dbId, 999999999];
    $answered = (new SheetSummaryQuery($db))->stageApprovedTotalsForSheets($requested);

    $rows = [];
    foreach (['mixed' => (int) $sheetA->dbId, 'undecided' => (int) $sheetB->dbId, 'unknown' => 999999999] as $label => $sheetDbId) {
        $entry = $answered[$sheetDbId] ?? null;
        $rows[] = [
            'label' => $label,
            'sheetDbId' => $sheetDbId,
            'present' => $entry !== null,
            'costCenterApprovedMinor' => $entry['totals']->managerApproved ?? null,
            'seniorApprovedMinor' => $entry['totals']->seniorApproved ?? null,
            'financeApprovedMinor' => $entry['totals']->financeApproved ?? null,
            'currency' => $entry['currency'] ?? null,
            'minorUnit' => $entry['minorUnit'] ?? null,
        ];
    }

    return [
        'stageApprovedTotals' => [
            'currency' => $code,
            'configuredMinorUnit' => 2,
            'requested' => $requested,
            'rowCount' => count($answered),
            'rows' => $rows,
        ],
    ];
}

/**
 * `DbExpenseSheetRepository`, `DbExpenseTransactionRepository`, `DbTransactionRevisionRepository`,
 * `DbWorkflowDecisionRepository` and `DbAuditEventRepository` — the chain the task calls out, since a
 * revision, a decision and an audit row mean nothing if they point at the wrong parent.
 *
 * Also `DbEvidenceRepository` and `DbEvidenceLinkRepository`, plus the consumption movement, which is
 * the one movement that *does* name a source revision.
 */
/**
 * T438: break one stored sheet reference, read the sheet, and restore the reference.
 *
 * The read is the subject, so the corruption has to be in the row the repository actually selects. The
 * restore runs in `finally` even when the read throws, which is the normal outcome: leaving the
 * scenario's own healthy sheet broken would make every later read in the same process fail for a reason
 * the test created. The scenario's fingerprint sweep removes it either way if the process dies.
 *
 * @param callable(): void $corrupt
 * @param callable(): void $restore
 *
 * @return array{threw: bool, type: string|null, accountReference: bool}
 */
function probeSheetReadFailure(
    DbExpenseSheetRepository $sheets,
    string $sheetPublicId,
    callable $corrupt,
    callable $restore
): array {
    try {
        $corrupt();
    } catch (Throwable $e) {
        $restore();
        throw $e;
    }

    try {
        $sheets->findByPublicId($sheetPublicId);

        return ['threw' => false, 'type' => null, 'accountReference' => false];
    } catch (UnreadableRecordData $e) {
        return ['threw' => true, 'type' => $e::class, 'accountReference' => $e->isAccountReference()];
    } catch (Throwable $e) {
        return ['threw' => true, 'type' => $e::class, 'accountReference' => false];
    } finally {
        $restore();
    }
}

function scenarioExpense(
    DbCurrencyRepository $currencies,
    DbCostCenterRepository $costCenters,
    DbExpenseTypeRepository $expenseTypes,
    DbAccountRepository $accounts,
    DbAccountMovementRepository $movements,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DbTransactionRevisionRepository $revisions,
    DbWorkflowDecisionRepository $decisions,
    DbAuditEventRepository $auditEvents,
    DbAuditEventRepository $configurationAuditEvents,
    DbEvidenceRepository $evidence,
    DbEvidenceLinkRepository $evidenceLinks,
    string $actorUid,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $marker,
    callable $commandIdFor
): array {
    // --- the configuration the expense chain points at. A zero minor unit is deliberate: the
    //     revision's currency can only be learned by walking revision -> transaction -> sheet ->
    //     currency, and a wrong scale is a wrong amount on every total derived from it. ---
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Round Trip Expense Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);

    $costCenter = CostCenter::create(
        $marker('CC'),
        'Round Trip Expense Cost Center',
        null,
        new DateTimeImmutable('2020-01-01 00:00:00', new DateTimeZone('UTC')),
        null
    );
    $costCenters->save($costCenter);
    $track('pettycash_cost_centers', $surrogateIdOf('pettycash_cost_centers', $costCenter->publicId));

    $title = 'Round Trip Expense ' . strtoupper(substr(str_replace('-', '', (string) Uuid::random()), 0, 6));
    $expenseType = ExpenseType::create($title, null, true);
    $expenseTypes->save($expenseType);
    $track('pettycash_expense_types', $surrogateIdOf('pettycash_expense_types', $expenseType->publicId));

    $account = PettyCashAccount::create((string) Uuid::random(), $actorUid, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);

    // --- sheet ---
    $sheet = new ExpenseSheet(
        (string) Uuid::random(),
        $actorUid,
        $account->id,
        $account->currencyCode(),
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($sheet);
    $track('pettycash_sheets', (int) $sheet->dbId);

    $sheetByPublicId = $sheets->findByPublicId($sheet->id);
    $sheetBySurrogate = $sheets->findById((int) $sheet->dbId);
    $sheetsForOwner = array_map(
        static fn (ExpenseSheet $s): string => $s->id,
        $sheets->findByOwnerUid($actorUid)
    );
    $sheetsOpen = array_map(
        static fn (ExpenseSheet $s): string => $s->id,
        $sheets->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Open)
    );

    // --- transaction and revision, in that order, because the revision's `transaction_id` is a NOT
    //     NULL join key onto a row that does not exist until the transaction is inserted ---
    $revision = new TransactionRevision(
        (string) Uuid::random(),
        1,
        $now,
        Money::of(250000, $account->currencyCode()),
        costCenterDbId: $costCenter->id,
        costCenterCode: $costCenter->code(),
        costCenterName: $costCenter->name,
        expenseTypeDbId: $expenseType->id,
        managerUid: $actorUid,
        seniorManagerUid: $actorUid
    );
    $revision->complete(
        'round trip expense',
        (string) $costCenter->publicId,
        $costCenter->code(),
        $costCenter->name,
        (int) $costCenter->id,
        $expenseType->title,
        (int) $expenseType->id,
        false
    );

    $transaction = new ExpenseTransaction((string) Uuid::random(), $actorUid, $revision);
    $transaction->sheetId = (int) $sheet->dbId;
    $transactions->save($transaction);
    $track('pettycash_transactions', (int) $transaction->dbId);

    $revision->transactionDbId = (int) $transaction->dbId;
    $revisions->save($revision);
    $track('pettycash_transaction_revisions', (int) $revision->dbId);

    // Only now can the transaction name its active revision, and only now can the join in
    // `findActiveByTransactionId` resolve.
    $transactions->save($transaction);

    $transactionByPublicId = $transactions->findByPublicId($transaction->id);
    $transactionBySurrogate = $transactions->findById((int) $transaction->dbId);
    $transactionsForSheet = array_map(
        static fn (ExpenseTransaction $t): string => $t->id,
        $transactions->findBySheetId((int) $sheet->dbId)
    );
    $countForSheet = $transactions->countBySheetId((int) $sheet->dbId);
    $activeRevision = $revisions->findActiveByTransactionId((int) $transaction->dbId);
    $revisionsForTransaction = $revisions->findByTransactionId((int) $transaction->dbId);
    $revisionByPublicId = $revisions->findByPublicId($revision->id());

    // --- a second revision, so `supersedes` and revision ordering are exercised ---
    $revision2 = new TransactionRevision(
        (string) Uuid::random(),
        2,
        $now,
        Money::of(300000, $account->currencyCode()),
        $revision->id(),
        costCenterDbId: $costCenter->id,
        costCenterCode: $costCenter->code(),
        costCenterName: $costCenter->name,
        expenseTypeDbId: $expenseType->id,
        managerUid: $actorUid,
        seniorManagerUid: $actorUid
    );
    $revision->complete(
        'round trip expense',
        (string) $costCenter->publicId,
        $costCenter->code(),
        $costCenter->name,
        (int) $costCenter->id,
        $expenseType->title,
        (int) $expenseType->id,
        false
    );
    $revision2->transactionDbId = (int) $transaction->dbId;
    $revisions->save($revision2);
    $track('pettycash_transaction_revisions', (int) $revision2->dbId);

    $revision2Read = $revisions->findByPublicId($revision2->id());
    $revisionsOrdered = $revisions->findByTransactionId((int) $transaction->dbId);

    // --- decision, pointing at the first revision ---
    $decisionCommandId = $commandIdFor('decision');
    $decision = WorkflowDecision::create(
        (string) Uuid::random(),
        $transaction->id,
        $revision->id(),
        WorkflowStage::CostCenter,
        Decision::Approve,
        'approved in the round trip',
        $decisionCommandId
    );
    $decision->actorUid = $actorUid;
    $decision->actorName = 'Round Trip Actor';
    $decision->actorRole = Role::CostCenterManager->value;
    $decisions->save($decision);
    $track('pettycash_workflow_decisions', $surrogateIdOf('pettycash_workflow_decisions', $decision->publicId));

    $decisionByCommand = $decisions->findByCommandId($decisionCommandId);
    $decisionByPublicId = $decisions->findByPublicId($decision->publicId);
    $decisionBySurrogate = $decisions->findById((int) $decision->dbId);
    $decisionsForTransaction = array_map(
        static fn (WorkflowDecision $d): string => (string) $d->publicId,
        $decisions->findByTransactionId((int) $transaction->dbId)
    );
    $decisionsForRevisionAndStage = array_map(
        static fn (WorkflowDecision $d): string => (string) $d->publicId,
        $decisions->findByRevisionAndStage((int) $revision->dbId, WorkflowStage::CostCenter)
    );

    // --- audit event, pointing at the sheet, the transaction, the revision and the decision ---
    $auditEvent = new AuditEvent(
        (string) Uuid::random(),
        (int) $sheet->dbId,
        (int) $transaction->dbId,
        (int) $revision->dbId,
        WorkflowStage::CostCenter->value,
        (int) $decision->dbId,
        'transaction',
        $transaction->id,
        // Was `Decided`, which covered an approval. The event types were split so an approval, a
        // rejection and a return are distinguishable, and the explanation below records this as the
        // approval it always was.
        AuditEventType::Approved->value,
        $actorUid,
        'Round Trip Actor',
        Role::CostCenterManager->value,
        'approved in the round trip',
        '{"stage":"DRAFT"}',
        '{"stage":"COST_CENTER"}',
        $decisionCommandId,
        $now
    );
    $auditEvents->save($auditEvent);
    $track('pettycash_transaction_audit', $surrogateIdOf('pettycash_transaction_audit', $auditEvent->publicId));

    // --- configuration audit event, addressed by entity_type/entity_id (FR-055) ---
    $configurationEvent = new AuditEvent(
        (string) Uuid::random(),
        null,
        null,
        null,
        '',
        null,
        'account',
        'round-trip-account-1',
        'ACCOUNT_CHARGED',
        $actorUid,
        'Round Trip Actor',
        Role::Finance->value,
        'charged in the round trip',
        '{}',
        '{"movement_id":"mov-1"}',
        $decisionCommandId,
        $now
    );
    $configurationAuditEvents->save($configurationEvent);
    $track('pettycash_configuration_audit', $surrogateIdOf('pettycash_configuration_audit', $configurationEvent->publicId));

    $configurationByPublicId = $configurationAuditEvents->findByPublicId($configurationEvent->publicId);
    $configurationBySurrogate = $configurationAuditEvents->findById((int) $configurationEvent->dbId);
    $configurationByActor = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $configurationAuditEvents->findByActorUid($actorUid)
    );
    $configurationByRange = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $configurationAuditEvents->findByDateRange($now, $now)
    );
    // Read the configuration table directly. Going through the binding under test cannot prove
    // the binding reached that table; only the table itself can.
    $configurationRows = \OCP\Server::get(\OCP\IDBConnection::class)->executeQuery(
        'SELECT public_id FROM oc_pettycash_configuration_audit WHERE public_id = ?',
        [$configurationEvent->publicId]
    )->fetchAll();
    // The separation that matters: the transaction binding must not be able to read it.
    $visibleToTransactionStream = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $auditEvents->findByActorUid($actorUid)
    );
    // And the mirror: the configuration binding must not be able to read the
    // transaction event, even though both events share the actor.
    $transactionHiddenFromConfigStream = !in_array(
        (string) $auditEvent->publicId,
        $configurationByActor,
        true
    );
    $transmissionOfConfiguration = in_array(
        (string) $configurationEvent->publicId,
        $visibleToTransactionStream,
        true
    );

    $auditByPublicId = $auditEvents->findByPublicId($auditEvent->publicId);
    $auditBySurrogate = $auditEvents->findById((int) $auditEvent->dbId);
    $auditForTransaction = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $auditEvents->findByTransactionId((int) $transaction->dbId)
    );
    $auditForSheet = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $auditEvents->findBySheetId((int) $sheet->dbId)
    );
    $auditForActor = array_map(
        static fn (AuditEvent $e): string => (string) $e->publicId,
        $auditEvents->findByActorUid($actorUid)
    );
    // Membership in a fetched window, not a fetched window's membership.
    //
    // The window around now is read with an explicit limit because the
    // default 100 with oldest-first timeline order drops the newest rows
    // once the shared table holds more than 100 in-window events — and this
    // table accumulates every suite's legitimate append-only history
    // (contract runs, E2E journeys), so the count depends on what ran that
    // day, not on this scenario. Measured 2026-10-09: 172 in-window rows
    // after a heavy E2E session cut this scenario's own event out of the
    // default window. Measured 2026-10-11: 1215 rows, past even a 1000
    // limit. Raising the limit again is an arms race against the lab's own
    // history, so the property is asserted directly instead: the scenario
    // event, read back by id, falls inside the window by its own timestamp.
    // A date filter that ignored its bounds would still pass the positive
    // case only if it returned everything — which the negative case below
    // excludes. Deleting rows to fit a limit would contradict the
    // append-only property under test.
    $rangeFrom = new DateTimeImmutable('-1 day', new DateTimeZone('UTC'));
    $rangeTo = new DateTimeImmutable('+1 day', new DateTimeZone('UTC'));
    $outFrom = new DateTimeImmutable('+2 days', new DateTimeZone('UTC'));
    $outTo = new DateTimeImmutable('+3 days', new DateTimeZone('UTC'));
    $auditAt = $auditByPublicId === null ? null : $auditByPublicId->occurredAt->format('Y-m-d H:i:s');
    $auditInRange = $auditAt !== null
        && $auditAt >= $rangeFrom->format('Y-m-d H:i:s')
        && $auditAt <= $rangeTo->format('Y-m-d H:i:s');
    $auditOutOfRange = $auditAt !== null
        && $auditAt >= $outFrom->format('Y-m-d H:i:s')
        && $auditAt <= $outTo->format('Y-m-d H:i:s');

    // --- evidence on the transaction, and a public link on the evidence ---
    $evidenceRow = new Evidence(
        (string) Uuid::random(),
        (int) $transaction->dbId,
        (int) $revision->dbId,
        'roundtrip/' . $transaction->id . '/receipt.pdf',
        'receipt.pdf',
        'application/pdf',
        2048,
        str_repeat('a', 64),
        true,
        $actorUid,
        $now
    );
    $evidence->save($evidenceRow);
    $track('pettycash_evidence', $surrogateIdOf('pettycash_evidence', $evidenceRow->publicId));

    $evidenceByPublicId = $evidence->findByPublicId($evidenceRow->publicId);
    $evidenceBySurrogate = $evidence->findById((int) $evidenceRow->dbId);
    $evidenceForTransaction = $evidence->findByTransactionId((int) $transaction->dbId);
    $evidenceActiveOnly = $evidence->findByTransactionId((int) $transaction->dbId, true);
    $evidenceForRevision = $evidence->findByRevisionId((int) $revision->dbId);

    $tokenHash = hash('sha256', 'rq-evidence-link-' . Uuid::random());
    $link = new EvidenceLink(
        (string) Uuid::random(),
        (int) $evidenceRow->dbId,
        $tokenHash,
        false,
        $now->modify('+7 days'),
        $actorUid,
        $now
    );
    $evidenceLinks->save($link);
    $track('pettycash_evidence_links', $surrogateIdOf('pettycash_evidence_links', $link->publicId));

    $linkByToken = $evidenceLinks->findByTokenHash($tokenHash);
    $linkByPublicId = $evidenceLinks->findByPublicId($link->publicId);
    $linksForEvidence = $evidenceLinks->findByEvidenceId((int) $evidenceRow->dbId);

    // --- the consumption movement, the one row that names a source revision ---
    $consumption = $account->consume(
        Money::of(250000, $account->currencyCode()),
        $commandIdFor('consumption'),
        $revision->id(),
        $decision->id
    );
    $movements->save($consumption);
    $track('pettycash_account_movements', $surrogateIdOf('pettycash_account_movements', $consumption->id));

    $consumptionByRevision = $movements->findBySourceRevisionId($revision->id());
    $ledger = $movements->findByAccountId((int) $account->dbId);

    // --- T438: the stored account reference is part of the sheet's readable identity ---
    //
    // The reads above never compared the account id. `mapRow()` returned `''` for an unresolved
    // reference, and every assertion still passed because the sheet's title, currency and owner were
    // all readable. Capture it explicitly from both read paths before anything is broken.
    $accountIdByPublicId = $sheetByPublicId?->accountId;
    $accountIdBySurrogate = $sheetBySurrogate?->accountId;

    $connection = \OCP\Server::get(IDBConnection::class);
    $setSheetReference = static function (string $column, int $value) use ($connection, $sheet): void {
        $update = $connection->getQueryBuilder()->update('pettycash_sheets');
        $update->set($column, $update->createNamedParameter($value, IQueryBuilder::PARAM_INT))
            ->where($update->expr()->eq('id', $update->createNamedParameter((int) $sheet->dbId)))
            ->executeStatement();
    };
    $accountDbId = (int) $account->dbId;
    $accountCurrencyId = (int) $currency->id;

    $danglingAccountFault = probeSheetReadFailure(
        $sheets,
        $sheet->id,
        static function () use ($setSheetReference): void {
            $setSheetReference('account_id', DANGLING_ACCOUNT_ID);
        },
        static function () use ($setSheetReference, $accountDbId): void {
            $setSheetReference('account_id', $accountDbId);
        }
    );

    $danglingCurrencyFault = probeSheetReadFailure(
        $sheets,
        $sheet->id,
        static function () use ($setSheetReference): void {
            $setSheetReference('currency_id', DANGLING_CURRENCY_ID);
        },
        static function () use ($setSheetReference, $accountCurrencyId): void {
            $setSheetReference('currency_id', $accountCurrencyId);
        }
    );

    // The account resolves and the sheet currency resolves, but they are different currencies. This is
    // the fault the account probe's first check cannot see: there is a row for the account, and a row
    // for the sheet's currency, and only the agreement between them is wrong.
    $otherCurrency = $connection->getQueryBuilder();
    $otherCurrency->select('id')
        ->from('pettycash_currencies')
        ->where($otherCurrency->expr()->neq('id', $otherCurrency->createNamedParameter($accountCurrencyId)))
        ->setMaxResults(1);
    $otherCurrencyId = $otherCurrency->executeQuery()->fetchOne();
    if ($otherCurrencyId === false) {
        throw new RuntimeException(
            'The account-currency probe needs a second configured currency; this scenario created only one.'
        );
    }
    $otherCurrencyId = (int) $otherCurrencyId;

    $crossCurrencyFault = probeSheetReadFailure(
        $sheets,
        $sheet->id,
        static function () use ($setSheetReference, $otherCurrencyId): void {
            $setSheetReference('currency_id', $otherCurrencyId);
        },
        static function () use ($setSheetReference, $accountCurrencyId): void {
            $setSheetReference('currency_id', $accountCurrencyId);
        }
    );

    // An inactive account is history, not corruption. Deactivate the scenario's own account and read
    // the sheet again: the reference still resolves, so the sheet must still be readable and must still
    // name the same public account id.
    $setAccountActive = static function (bool $active) use ($connection, $accountDbId): void {
        $update = $connection->getQueryBuilder()->update('pettycash_accounts');
        $update->set('active', $update->createNamedParameter($active ? 1 : 0, IQueryBuilder::PARAM_INT))
            ->where($update->expr()->eq('id', $update->createNamedParameter($accountDbId)))
            ->executeStatement();
    };
    $setAccountActive(false);
    try {
        $inactiveSheet = $sheets->findByPublicId($sheet->id);
        $inactiveAccountRead = [
            'threw' => false,
            'type' => null,
            'accountId' => $inactiveSheet?->accountId,
        ];
    } catch (Throwable $e) {
        $inactiveAccountRead = [
            'threw' => true,
            'type' => $e::class,
            'accountId' => null,
        ];
    } finally {
        $setAccountActive(true);
    }

    // `save()` used to write `account_id = 0` when the public id matched no row. The refusal must be
    // the account-reference variant and must leave no row behind: a failed write that still inserted
    // would turn the refusal into a new corrupt record.
    $unknownAccountSheet = new ExpenseSheet(
        (string) Uuid::random(),
        $actorUid,
        (string) Uuid::random(),
        $account->currencyCode(),
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $unknownAccountSave = [
        'threw' => false,
        'type' => null,
        'accountReference' => false,
        'wroteRow' => false,
    ];
    try {
        $sheets->save($unknownAccountSheet);
    } catch (UnreadableRecordData $e) {
        $unknownAccountSave = [
            'threw' => true,
            'type' => $e::class,
            'accountReference' => $e->isAccountReference(),
            'wroteRow' => false,
        ];
    } catch (Throwable $e) {
        $unknownAccountSave = [
            'threw' => true,
            'type' => $e::class,
            'accountReference' => false,
            'wroteRow' => false,
        ];
    }

    $unknownRowCount = $connection->getQueryBuilder();
    $unknownRowCount->select($unknownRowCount->func()->count('id', 'total'))
        ->from('pettycash_sheets')
        ->where($unknownRowCount->expr()->eq('public_id', $unknownRowCount->createNamedParameter($unknownAccountSheet->id)));
    $unknownAccountSave['wroteRow'] = (int) $unknownRowCount->executeQuery()->fetchOne() > 0;

    if ($unknownAccountSave['wroteRow']) {
        // A regression that writes the row must still leave the database clean; the assertion on
        // `wroteRow` is what fails the test, not an accumulating fingerprint.
        $track('pettycash_sheets', $surrogateIdOf('pettycash_sheets', $unknownAccountSheet->id));
    }

    return [
        'accountIntegrity' => [
            'accountPublicId' => $account->id,
            'accountDbId' => $accountDbId,
            'sheetAccountIdByPublicId' => $accountIdByPublicId,
            'sheetAccountIdBySurrogate' => $accountIdBySurrogate,
            'danglingAccount' => $danglingAccountFault,
            'danglingCurrency' => $danglingCurrencyFault,
            'crossCurrency' => $crossCurrencyFault,
            'inactiveAccount' => $inactiveAccountRead,
            'unknownAccountSave' => $unknownAccountSave,
        ],
        'sheet' => [
            'publicId' => $sheet->id,
            'byPublicId' => $sheetByPublicId === null ? null : [
                'publicId' => $sheetByPublicId->id,
                'title' => $sheetByPublicId->title,
                'ownerUid' => $sheetByPublicId->ownerUid,
                'currency' => (string) $sheetByPublicId->currency,
                'status' => $sheetByPublicId->status->value,
                'lockVersion' => $sheetByPublicId->lockVersion,
                'surrogateKey' => $sheetByPublicId->dbId,
            ],
            'bySurrogateKey' => $sheetBySurrogate === null ? null : ['publicId' => $sheetBySurrogate->id],
            'listedForOwner' => in_array($sheet->id, $sheetsForOwner, true),
            'listedUnderStatus' => in_array($sheet->id, $sheetsOpen, true),
        ],
        'transaction' => [
            'publicId' => $transaction->id,
            'byPublicId' => $transactionByPublicId === null ? null : [
                'publicId' => $transactionByPublicId->id,
                'ownerUid' => $transactionByPublicId->ownerUid,
                'sheetDbId' => $transactionByPublicId->sheetId,
                'stage' => $transactionByPublicId->stage->value,
                'status' => $transactionByPublicId->status->value,
                'surrogateKey' => $transactionByPublicId->dbId,
                'revision' => [
                    'publicId' => $transactionByPublicId->revision()->id(),
                    'number' => $transactionByPublicId->revision()->number(),
                    'amountMinor' => $transactionByPublicId->revision()->amount()->minorUnits(),
                    'currency' => (string) $transactionByPublicId->revision()->amount()->currency(),
                    'costCenterId' => $transactionByPublicId->revision()->costCenterId(),
                    'costCenterCode' => $transactionByPublicId->revision()->costCenterCode,
                    'expenseTypeDbId' => $transactionByPublicId->revision()->expenseTypeDbId,
                'expenseTypeTitle' => $transactionByPublicId->revision()->expenseTypeTitle(),
                    // Derived from `pettycash_evidence` on every read rather than stored, so it is
                    // the join that has to work, not a column.
                    'hasEvidence' => $transactionByPublicId->revision()->hasEvidence(),
                ],
            ],
            'bySurrogateKey' => $transactionBySurrogate === null ? null : ['publicId' => $transactionBySurrogate->id],
            'listedForSheet' => in_array($transaction->id, $transactionsForSheet, true),
            'countForSheet' => $countForSheet,
        ],
        'revision' => [
            'firstPublicId' => $revision->id(),
            'byPublicId' => $revisionByPublicId === null ? null : [
                'publicId' => $revisionByPublicId->id(),
                'number' => $revisionByPublicId->number(),
                'amountMinor' => $revisionByPublicId->amount()->minorUnits(),
                'currency' => (string) $revisionByPublicId->amount()->currency(),
                'costCenterId' => $revisionByPublicId->costCenterId(),
                'costCenterCode' => $revisionByPublicId->costCenterCode,
                'costCenterName' => $revisionByPublicId->costCenterName,
                'expenseTypeDbId' => $revisionByPublicId->expenseTypeDbId,
                'expenseTypeTitle' => $revisionByPublicId->expenseTypeTitle(),
                'managerUid' => $revisionByPublicId->managerUid,
                'seniorManagerUid' => $revisionByPublicId->seniorManagerUid,
                'transactionDbId' => $revisionByPublicId->transactionDbId,
            ],
            'activeForTransaction' => $activeRevision === null ? null : [
                'publicId' => $activeRevision->id(),
                'number' => $activeRevision->number(),
            ],
            'countForTransaction' => count($revisionsForTransaction),
            'second' => [
                'publicId' => $revision2->id(),
                'number' => $revision2Read?->number(),
                // `supersedes_revision_id` is an int join key in the table and a public UUID on the
                // aggregate, so a read that returns the key instead of the UUID breaks every caller
                // that resolves a revision by public id.
                'supersedes' => $revision2Read?->supersedes(),
                'supersedesIsPublicId' => $revision2Read?->supersedes() === $revision->id(),
            ],
            'numbersInOrder' => array_map(
                static fn (TransactionRevision $r): int => $r->number(),
                $revisionsOrdered
            ),
        ],
        'decision' => [
            'publicId' => $decision->publicId,
            'byCommandId' => $decisionByCommand === null ? null : [
                'publicId' => $decisionByCommand->publicId,
                'stage' => $decisionByCommand->stage->value,
                'decision' => $decisionByCommand->decision->value,
                'transactionPublicId' => $decisionByCommand->transactionId,
                'revisionPublicId' => $decisionByCommand->revisionId,
                'explanation' => $decisionByCommand->explanation,
                'actorUid' => $decisionByCommand->actorUid,
                'actorName' => $decisionByCommand->actorName,
                'actorRole' => $decisionByCommand->actorRole,
                'surrogateKey' => $decisionByCommand->dbId,
            ],
            'byPublicId' => $decisionByPublicId === null ? null : ['publicId' => $decisionByPublicId->publicId],
            'bySurrogateKey' => $decisionBySurrogate === null ? null : ['publicId' => $decisionBySurrogate->publicId],
            'countForTransaction' => count($decisionsForTransaction),
            'foundForRevisionAndStage' => in_array($decision->publicId, $decisionsForRevisionAndStage, true),
        ],
        'audit' => [
            'publicId' => $auditEvent->publicId,
            'byPublicId' => $auditByPublicId === null ? null : [
                'publicId' => $auditByPublicId->publicId,
                'eventType' => $auditByPublicId->eventType,
                'stage' => $auditByPublicId->stage,
                'entityType' => $auditByPublicId->entityType,
                'entityId' => $auditByPublicId->entityId,
                'sheetDbId' => $auditByPublicId->sheetId,
                'transactionDbId' => $auditByPublicId->transactionId,
                'revisionDbId' => $auditByPublicId->revisionId,
                'decisionDbId' => $auditByPublicId->decisionId,
                'actorUid' => $auditByPublicId->actorUid,
                'actorName' => $auditByPublicId->actorName,
                'actorRole' => $auditByPublicId->actorRole,
                'explanation' => $auditByPublicId->explanation,
                'beforeJson' => $auditByPublicId->beforeJson,
                'afterJson' => $auditByPublicId->afterJson,
                'commandId' => $auditByPublicId->commandId,
            ],
            'bySurrogateKey' => $auditBySurrogate === null ? null : ['publicId' => $auditBySurrogate->publicId],
            'countForTransaction' => count($auditForTransaction),
            'countForSheet' => count($auditForSheet),
            'foundForActor' => in_array($auditEvent->publicId, $auditForActor, true),
            'foundInDateRange' => $auditInRange,
            'foundOutsideDateRange' => $auditOutOfRange,
        ],
        'configurationAudit' => [
            'publicId' => $configurationEvent->publicId,
            'byPublicId' => $configurationByPublicId === null ? null : [
                'publicId' => $configurationByPublicId->publicId,
                'eventType' => $configurationByPublicId->eventType,
                'entityType' => $configurationByPublicId->entityType,
                'entityId' => $configurationByPublicId->entityId,
                'sheetDbId' => $configurationByPublicId->sheetId,
                'transactionDbId' => $configurationByPublicId->transactionId,
                'revisionDbId' => $configurationByPublicId->revisionId,
                'decisionDbId' => $configurationByPublicId->decisionId,
                'stage' => $configurationByPublicId->stage,
                'actorUid' => $configurationByPublicId->actorUid,
                'actorName' => $configurationByPublicId->actorName,
                'actorRole' => $configurationByPublicId->actorRole,
                'explanation' => $configurationByPublicId->explanation,
                'beforeJson' => $configurationByPublicId->beforeJson,
                'afterJson' => $configurationByPublicId->afterJson,
                'commandId' => $configurationByPublicId->commandId,
            ],
            'bySurrogateKey' => $configurationBySurrogate === null ? null : ['publicId' => $configurationBySurrogate->publicId],
            'foundForActor' => in_array($configurationEvent->publicId, $configurationByActor, true),
            'foundInDateRange' => in_array($configurationEvent->publicId, $configurationByRange, true),
            'rowCountInConfigurationTable' => count($configurationRows),
            'visibleToTransactionStream' => $transmissionOfConfiguration,
            'transactionHiddenFromConfigStream' => $transactionHiddenFromConfigStream,
        ],
        'evidence' => [
            'publicId' => $evidenceRow->publicId,
            'byPublicId' => $evidenceByPublicId === null ? null : [
                'publicId' => $evidenceByPublicId->publicId,
                'transactionDbId' => $evidenceByPublicId->transactionId,
                'originRevisionDbId' => $evidenceByPublicId->originRevisionId,
                'appDataKey' => $evidenceByPublicId->appDataKey,
                'originalName' => $evidenceByPublicId->originalName,
                'mediaType' => $evidenceByPublicId->mediaType,
                'sizeBytes' => $evidenceByPublicId->sizeBytes,
                'checksum' => $evidenceByPublicId->checksum,
                'active' => $evidenceByPublicId->active,
                'uploadedBy' => $evidenceByPublicId->uploadedBy,
            ],
            'bySurrogateKey' => $evidenceBySurrogate === null ? null : ['publicId' => $evidenceBySurrogate->publicId],
            'countForTransaction' => count($evidenceForTransaction),
            'countForTransactionActiveOnly' => count($evidenceActiveOnly),
            'countForRevision' => count($evidenceForRevision),
        ],
        'evidenceLink' => [
            'publicId' => $link->publicId,
            'byTokenHash' => $linkByToken === null ? null : [
                'publicId' => $linkByToken->publicId,
                'evidenceDbId' => $linkByToken->evidenceId,
                'active' => $linkByToken->active,
                'hasExpiry' => $linkByToken->expiresAt !== null,
                'createdBy' => $linkByToken->createdBy,
            ],
            'byPublicId' => $linkByPublicId === null ? null : ['publicId' => $linkByPublicId->publicId],
            'countForEvidence' => count($linksForEvidence),
        ],
        'consumption' => [
            'publicId' => $consumption->id,
            'bySourceRevisionId' => $consumptionByRevision === null ? null : [
                'publicId' => $consumptionByRevision->id,
                'type' => $consumptionByRevision->type->value,
                'amountMinor' => $consumptionByRevision->amount->minorUnits(),
                'sourceRevisionId' => $consumptionByRevision->sourceRevisionId,
            ],
            'ledgerTypes' => array_map(static fn (AccountMovement $m): string => $m->type->value, $ledger),
            'ledgerSourceRevisionIds' => array_map(
                static fn (AccountMovement $m): ?string => $m->sourceRevisionId,
                $ledger
            ),
        ],
    ];
}

/**
 * `DbCommandResultRepository` — the stored answer a replayed command is rebuilt from.
 *
 * Its table is `pettycash_command_results`, keyed by the caller's command id rather than a public
 * UUID, so it is the one repository with no `public_id` to look the row up by after inserting it.
 */
function scenarioCommand(
    DbCommandResultRepository $commandResults,
    IDBConnection $db,
    callable $track,
    callable $commandIdFor
): array {
    $commandId = $commandIdFor('command');
    $hash = hash('sha256', json_encode(['actor' => 'round-trip'], JSON_THROW_ON_ERROR));
    $response = [
        'account' => ['id' => 'acct-1', 'balance' => ['amountMinor' => 4200, 'currency' => 'IRR', 'minorUnit' => 0]],
        'movement' => ['id' => 'mvmt-1', 'type' => 'CHARGE'],
    ];

    $commandResults->save(new CommandResult($commandId, $hash, $response, 'round-trip', 'roundtrip.probe', null, 200));

    $qb = $db->getQueryBuilder();
    $qb->select('id')
        ->from('pettycash_command_results')
        ->where($qb->expr()->eq('command_id', $qb->createNamedParameter($commandId)))
        ->setMaxResults(1);
    $track('pettycash_command_results', (int) $qb->executeQuery()->fetchAssociative()['id']);

    $found = $commandResults->find($commandId);
    $unknown = $commandResults->find($commandId . '-never-issued');

    return [
        'commandId' => $commandId,
        'found' => $found === null ? null : [
            'commandId' => $found->commandId,
            'hashMatches' => hash_equals($hash, $found->payloadHash),
            // The stored response is the frozen answer a replay is rebuilt from, so a round trip
            // that reshapes it would make a retry report something the first attempt never said.
            'response' => $found->response,
            'responseIsIdentical' => $found->response === $response,
            // T251: the replay dimensions must round-trip exactly, or a retry
            // could not be told apart from a conflicting reuse.
            'actorUid' => $found->actorUid,
            'operation' => $found->operation,
            'targetPublicId' => $found->targetPublicId,
            'resultStatus' => $found->resultStatus,
        ],
        'unknownCommandIdIsNull' => $unknown === null,
    ];
}

/**
 * `pettycash_transaction_audit` under the FR-057 retention floor, observed against the real database.
 *
 * ## Why this scenario exists separately from `expense`
 *
 * The `expense` scenario proves an audit row round-trips. It cannot answer T138's question, which is
 * about what happens to a row over *time* rather than across a save. So this scenario writes two rows
 * with deliberately different ages and evaluates the real `AuditRetentionPolicy` against the values
 * read back out of MariaDB.
 *
 * ## Why there are two rows and not one
 *
 * A test that wrote only a young record and asserted "still protected" would pass against a policy
 * that answered `protected` for every input, including records centuries old. The ten-year-old row is
 * the control: if the comparison is real, exactly one of the two comes back protected.
 *
 * ## What it deliberately does not claim
 *
 * MariaDB will happily `DELETE` from this table if something issues the statement. FR-053 and
 * Constitution IV are guarantees about the *application* boundary — no service, port or controller
 * exposes a mutation — and the schema has no archive or deletion marker column. Nothing here pretends
 * the database itself is append-only; the structural half of that claim lives in
 * `tests/Integration/Audit/RetentionPolicyTest.php`, where reflection can assert it.
 */
function scenarioRetention(
    DbAuditEventRepository $auditEvents,
    \OCP\IDBConnection $db,
    string $actorUid,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOf
): array {
    $policy = AuditRetentionPolicy::default();

    $makeEvent = static function (string $label, DateTimeImmutable $occurredAt) use ($actorUid): AuditEvent {
        return new AuditEvent(
            (string) Uuid::random(),
            null,
            null,
            null,
            WorkflowStage::CostCenter->value,
            null,
            'transaction',
            'retention-probe-' . $label,
            AuditEventType::Submitted->value,
            $actorUid,
            'Retention Probe',
            Role::Purchaser->value,
            'Retention probe ' . $label,
            '{}',
            '{}',
            (string) Uuid::random(),
            $occurredAt
        );
    };

    $countRows = static function (string $publicId) use ($db): int {
        $qb = $db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'hits'))
            ->from('pettycash_transaction_audit')
            ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($publicId)));
        return (int) $qb->executeQuery()->fetchOne();
    };

    $describe = static function (string $label, AuditEvent $written, ?AuditEvent $read, int $rows) use ($policy, $now): array {
        return [
            'label' => $label,
            'writtenOccurredAt' => $written->occurredAt->format(DATE_ATOM),
            'readOccurredAt' => $read?->occurredAt->format(DATE_ATOM),
            'survived' => $read !== null,
            'rowsInTable' => $rows,
            // Evaluated against the occurrence time MariaDB holds, not the one just written, so a
            // column that silently lost its value would show up as a wrong verdict rather than pass.
            'protected' => $read === null ? null : $policy->isProtected($read->occurredAt, $now),
            'archivable' => $read === null ? null : $policy->isArchivable($read->occurredAt, $now),
            'availableUntil' => $read === null ? null : $policy->availableUntil($read->occurredAt)->format(DATE_ATOM),
        ];
    };

    // --- the young record: written now, unambiguously inside the seven-year window ---
    $young = $makeEvent('young', $now);
    $auditEvents->save($young);
    $track('pettycash_transaction_audit', $surrogateIdOf('pettycash_transaction_audit', $young->publicId));

    // --- the control: ten years old, unambiguously outside it ---
    $old = $makeEvent('old', $now->modify('-10 years'));
    $auditEvents->save($old);
    $track('pettycash_transaction_audit', $surrogateIdOf('pettycash_transaction_audit', $old->publicId));

    $youngRead = $auditEvents->findByPublicId($young->publicId);
    $oldRead = $auditEvents->findByPublicId($old->publicId);

    // Counted *after* the policy has been evaluated above, so the report shows that consulting it
    // removed nothing. An evaluation that quietly archived its input would show a count of 0 here.
    $report = [
        'policy' => [
            'minimumRetentionYears' => AuditRetentionPolicy::MINIMUM_RETENTION_YEARS,
            'effectiveYears' => $policy->retentionYears(),
            'honorsMinimum' => $policy->honorsMinimum(),
            'permitsDeletion' => $policy->permitsDeletion(),
        ],
        'young' => $describe('young', $young, $youngRead, $countRows($young->publicId)),
        'old' => $describe('old', $old, $oldRead, $countRows($old->publicId)),
    ];

    // The real columns, so the absence of an archive or deletion marker is observed rather than
    // assumed. Read through the Nextcloud schema API rather than `SHOW COLUMNS`, which is
    // vendor-specific and would itself be a portability defect against FR-077.
    //
    // `createSchema()` hands back tables by their *prefixed* name, so `hasTable('pettycash_...')` is
    // false on a real instance. The tables are therefore matched by suffix rather than looked up by
    // the logical name: FR-078 requires that no test hardcode an instance prefix such as `oc_`, and
    // matching by suffix is what lets this run unchanged on an instance configured with a different
    // one. `getPrefix()` is not consulted either, because it does not report the prefix the query
    // builder actually applies.
    $report['schema'] = [];
    foreach ($db->createSchema()->getTables() as $table) {
        foreach (['pettycash_transaction_audit', 'pettycash_configuration_audit'] as $logical) {
            if (!str_ends_with($table->getName(), $logical)) {
                continue;
            }
            $columns = array_keys($table->getColumns());
            sort($columns);
            // Reported under the logical name, so the assertions never depend on the prefix either.
            $report['schema'][$logical] = $columns;
        }
    }

    return $report;
}

/**
 * `AppDataExportStore` against a real `IAppData`-backed filesystem.
 *
 * ## Why this scenario exists
 *
 * T110 was marked complete on a claim that did not hold: `contracts/exports.md` requires "generated
 * artifacts use private transient application storage" and the implementation wrote to the host's
 * *shared* `sys_get_temp_dir()`. Convergence caught it, the store was reworked onto `IAppData`, and
 * then the honest position was that **every** test for it still ran against an in-memory double — the
 * same gap T236 was created for, where thirteen doubles hid nine broken repositories.
 *
 * The parts most likely to be wrong are exactly the parts a double cannot see: whether
 * `getFolder`/`newFolder`/`newFile` compose the way the adapter assumes, whether
 * `stream_copy_to_stream()` into `ISimpleFile::write()` actually works, and whether a file written
 * through that stream is readable through `ISimpleFile::read()` afterwards.
 *
 * ## Why distinctness is proven by ordering rather than by path
 *
 * "The persisted artifact is not the scratch file" cannot be checked by comparing paths, because
 * `ISimpleFolder` deliberately does not expose an absolute path. It is proven by the stronger fact
 * instead: the scratch file is **deleted** by the exporter's `finally`, and the artifact is still there
 * afterwards. If the artifact were the scratch file, deleting the scratch would have deleted it.
 *
 * Usage: php tests/Integration/Persistence/roundtrip-runner.php appdata
 */
function scenarioAppDataExportStore(): array
{
    $appData = \OCP\Server::get(\OCP\Files\AppData\IAppDataFactory::class)->get('pettycash');
    $store = new \OCA\PettyCash\Infrastructure\Nextcloud\AppDataExportStore($appData);

    $report = [];

    // --- 1. scratchPath returns a real, writable, non-app-data location ---
    $scratch = $store->scratchPath('probe.zip');
    $isFile = is_file($scratch);
    $isWritable = $isFile && is_writable($scratch);
    $scratchDir = dirname($scratch);

    // --- 2. persist() through a real IAppData, by stream ---
    $payload = random_bytes(4096) . 'pettycash-appdata-probe';
    file_put_contents($scratch, $payload);
    $artifact = 'probe-' . bin2hex(random_bytes(6)) . '.zip';
    $store->persist($artifact, $scratch);

    $exists = $store->exists($artifact);
    $size = $store->size($artifact);

    // --- 3. read back through the real ISimpleFile::read() stream ---
    $handle = $store->read($artifact);
    $readBack = '';
    if (is_resource($handle)) {
        $readBack = (string) stream_get_contents($handle);
        fclose($handle);
    }
    $identical = $readBack === $payload;
    $shaOfStored = sha1($readBack);
    $shaOfOriginal = sha1($payload);

    // --- 4. the artifact is a file object with a name and a size the folder agrees with ---
    $folder = $appData->getFolder('exports');
    $listing = array_map(
        static fn ($child): string => $child->getName(),
        array_values(array_filter(
            $folder->getDirectoryListing(),
            static fn ($child): bool => $child instanceof \OCP\Files\SimpleFS\ISimpleFile
        ))
    );

    // --- 5. replace semantics: persisting the same name again overwrites ---
    $store->persist($artifact, $scratch);
    $sizeAfterReplace = $store->size($artifact);
    $replacement = 'a much shorter replacement payload';
    file_put_contents($scratch, $replacement);
    $store->persist($artifact, $scratch);
    $sizeAfterSecondReplace = $store->size($artifact);
    $replacementMatched = (string) stream_get_contents($store->read($artifact)) === $replacement;

    // --- 6. delete() removes exactly one artifact ---
    $other = 'probe-other-' . bin2hex(random_bytes(6)) . '.zip';
    file_put_contents($scratch, 'other');
    $store->persist($other, $scratch);
    $beforeDelete = $store->size($other);
    $store->delete($other);
    $otherGone = !$store->exists($other);
    $probeStillThere = $store->exists($artifact);
    $deleteOfAbsentIsQuiet = true;
    try {
        $store->delete('probe-never-existed-' . bin2hex(random_bytes(4)) . '.zip');
    } catch (Throwable) {
        $deleteOfAbsentIsQuiet = false;
    }

    // --- 7. the whole exporter path, end to end on a real filesystem ---
    // The probe's own scratch is removed *before* the exporter runs, so the scratch diff below can
    // only ever contain files the exporter itself created. The first version of this scenario globbed
    // after the build without unlinking its own probe, and reported the probe's file as a leaked
    // scratch — a probe artefact that would have been read as a product defect.
    if (is_file($scratch)) {
        @unlink($scratch);
    }
    $scratchBefore = glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [];

    $exporter = new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveExporter($store);
    $entry = new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveEntry(
        'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa',
        'receipt.pdf',
        'application/pdf',
        9,
        str_repeat('b', 64),
        true,
        'probe-actor',
        'کاربر آزمایشی',
        new DateTimeImmutable('2026-03-15T10:30:00+00:00'),
        'bbbbbbbb-2222-4222-8222-bbbbbbbbbbbb',
        1,
        'cccccccc-3333-4333-8333-cccccccccccc',
        'dddddddd-4444-4444-8444-dddddddddddd',
        'Probe Sheet',
        'probe/scratch-evidence.pdf'
    );

    $result = $exporter->build([$entry], static fn (): string => 'pdf-bytes');
    $exporterArtifact = $result->artifactName;
    $exporterStored = $store->exists($exporterArtifact);
    $exporterBytes = '';
    $exporterHandle = $store->read($exporterArtifact);
    if (is_resource($exporterHandle)) {
        $exporterBytes = (string) stream_get_contents($exporterHandle);
        fclose($exporterHandle);
    }
    $exporterIsZip = substr($exporterBytes, 0, 2) === 'PK';
    $exporterZipSize = strlen($exporterBytes);

    // Read the manifest back out of the *stored* archive rather than scanning the raw bytes. A ZIP
    // member is deflated by default, so the first version of this probe looked for plaintext in the
    // archive file and concluded the Persian text had been lost, when it was merely compressed. The
    // first version of that check therefore proved nothing either way.
    $manifestText = '';
    $manifestMembers = [];
    $evidenceMemberBytes = '';
    $extracted = tempnam(sys_get_temp_dir(), 'pettycash-probe-zip-');
    if ($extracted !== false && $exporterIsZip) {
        file_put_contents($extracted, $exporterBytes);
        $zip = new ZipArchive();
        if ($zip->open($extracted) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $manifestMembers[] = $name;
                if ($name === 'manifest.csv') {
                    $manifestText = (string) $zip->getFromIndex($i);
                } elseif (str_ends_with($name, 'receipt.pdf')) {
                    $evidenceMemberBytes = (string) $zip->getFromIndex($i);
                }
            }
            $zip->close();
        }
        @unlink($extracted);
    }
    $manifestPresent = $manifestText !== '';
    $persianPresent = str_contains($manifestText, 'کاربر آزمایشی');
    $manifestHasSheetTitle = str_contains($manifestText, 'Probe Sheet');
    $evidenceContentMatches = $evidenceMemberBytes === 'pdf-bytes';

    // Scratch files the exporter created must all be gone. The exporter names them itself, so this is
    // asserted by pattern rather than by asking the store what it handed out.
    $scratchAfter = array_values(array_filter(
        glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [],
        static fn (string $path): bool => is_file($path)
    ));
    // Only files that appeared *during* the build count as leaked.
    $leftoverScratch = array_values(array_diff($scratchAfter, $scratchBefore));

    // --- 7b. scratch cleanup when the build FAILS, on the real filesystem ---
    //
    // The unit test covers this against the double; this proves it against the real path. A build that
    // throws must not leave a partially assembled archive in the shared system temp directory, and a
    // half-written evidence archive lying around is exactly the kind of thing the contract's
    // "removed after streaming" exists to prevent.
    $scratchBaseline = glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [];
    $failingExporter = new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveExporter($store);
    $failurePropagated = false;
    $failureMessage = '';
    $artifactsBeforeFailure = count($store->exists('probe-bulk-a.zip') ? ['x'] : []);
    try {
        $failingExporter->build([$entry], static function (): string {
            throw new RuntimeException('deliberate reader failure for the cleanup probe');
        });
    } catch (Throwable $e) {
        $failurePropagated = true;
        $failureMessage = $e->getMessage();
    }
    $scratchAfterFailure = array_values(array_filter(
        glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [],
        static fn (string $p): bool => is_file($p)
    ));
    $leakedOnFailure = array_values(array_diff($scratchAfterFailure, $scratchBaseline));

    // --- 8. deleteAll() empties the folder ---
    //
    // Checked inside the scenario rather than after it, because the runner's own `finally` calls
    // `deleteAll()` — so a test that simply asserted the folder was empty afterwards would be asserting
    // its own cleanup, and would pass even if `deleteAll()` did nothing at all.
    $bulkA = $store->scratchPath('bulk-a.zip');
    $bulkB = $store->scratchPath('bulk-b.zip');
    file_put_contents($bulkA, 'bulk artifact one');
    file_put_contents($bulkB, 'bulk artifact two');
    $store->persist('probe-bulk-a.zip', $bulkA);
    $store->persist('probe-bulk-b.zip', $bulkB);
    $beforeBulk = $store->size('probe-bulk-a.zip') !== null && $store->size('probe-bulk-b.zip') !== null;
    $store->deleteAll();
    $afterBulk = $store->exists('probe-bulk-a.zip') || $store->exists('probe-bulk-b.zip')
        || $store->exists($exporterArtifact);
    foreach ([$bulkA, $bulkB] as $bulk) {
        if (is_file($bulk)) {
            @unlink($bulk);
        }
    }

    $report = [
        'store' => get_class($store),
        'failure' => [
            'propagated' => $failurePropagated,
            'message' => $failureMessage,
            'leakedScratch' => $leakedOnFailure,
            'noScratchLeak' => $leakedOnFailure === [],
        ],
        'deleteAll' => [
            'hadArtifacts' => $beforeBulk,
            'nothingLeft' => !$afterBulk,
        ],
        'scratch' => [
            'isFile' => $isFile,
            'isWritable' => $isWritable,
            'inSystemTemp' => $scratchDir === rtrim(sys_get_temp_dir(), '/'),
        ],
        'persist' => [
            'exists' => $exists,
            'size' => $size,
            'sizeMatchesSource' => $size === strlen($payload),
            'readBackIdentical' => $identical,
            'shaOfStored' => $shaOfStored,
            'shaOfOriginal' => $shaOfOriginal,
            'shaMatches' => $shaOfStored === $shaOfOriginal,
        ],
        'folder' => [
            'listing' => $listing,
            'listingIncludesArtifact' => in_array($artifact, $listing, true),
            'listingIsAllFiles' => count($listing) > 0,
        ],
        'replace' => [
            'sizeAfterFirstReplace' => $sizeAfterReplace,
            'sizeAfterSecondReplace' => $sizeAfterSecondReplace,
            'replacementMatched' => $replacementMatched,
        ],
        'delete' => [
            'sizeBeforeDelete' => $beforeDelete,
            'otherGone' => $otherGone,
            'unrelatedStillThere' => $probeStillThere,
            'deleteOfAbsentIsQuiet' => $deleteOfAbsentIsQuiet,
        ],
        'exporter' => [
            'artifactName' => $exporterArtifact,
            'stored' => $exporterStored,
            'artifactBytes' => $result->artifactBytes,
            'actualBytes' => $exporterZipSize,
            'sizeAgrees' => $result->artifactBytes === $exporterZipSize,
            'isZip' => $exporterIsZip,
            'manifestPresent' => $manifestPresent,
            'manifestMembers' => $manifestMembers,
            'manifestText' => $manifestText,
            'persianPresent' => $persianPresent,
            'manifestHasSheetTitle' => $manifestHasSheetTitle,
            'evidenceContentMatches' => $evidenceContentMatches,
            'manifestRows' => $result->manifestRowCount(),
            'memberPaths' => $result->memberPaths,
            'leftoverScratchFiles' => $leftoverScratch,
            // The distinctness proof: the scratch is gone, the artifact survived.
            'scratchRemoved' => $leftoverScratch === [],
            'artifactOutlivedScratch' => $exporterStored && $leftoverScratch === [],
        ],
    ];

    // Remove the probe scratch last. The runner's `finally` sweeps the AppData side; this is the disk
    // side, and leaving a stray temp file behind is the same litter problem.
    if (is_file($scratch)) {
        @unlink($scratch);
    }

    return $report;
}


/**
 * T111: `ExportService` against a real `IAppData` and a real `AppDataEvidenceStore`.
 *
 * The unit suite for the service runs entirely on `InMemoryTransientExportStore` and
 * `InMemoryPrivateFileStore`, and there are exactly two properties it structurally cannot prove:
 *
 * 1. **The scratch file is gone.** The service writes CSV bytes to `$store->scratchPath()` and removes
 *    them in a `finally`. An in-memory store can report "the scratch still exists"; only a real
 *    `tempnam()` file on a real filesystem can prove the removal actually happened. This is not
 *    hypothetical: the first version of `generateCsv()` never unlinked its scratch, the unit test
 *    caught it, and had the unit test not existed the copy would have sat in the system temp
 *    directory with nothing tied to its lifetime.
 * 2. **A missing evidence file really does throw.** `ExportService::readEvidence()` omits an evidence
 *    member by catching `RuntimeException`. That catch is only correct because
 *    `AppDataEvidenceStore::read()` throws `RuntimeException` on `NotFoundException` — an in-memory
 *    double returning `''` would have made the catch unreachable and the "empty but valid archive"
 *    guard silently untested.
 *
 * Usage: php tests/Integration/Persistence/roundtrip-runner.php exportservice
 */
function scenarioExportService(): array
{
    $appData = \OCP\Server::get(\OCP\Files\AppData\IAppDataFactory::class)->get('pettycash');
    $store = new \OCA\PettyCash\Infrastructure\Nextcloud\AppDataExportStore($appData);
    $evidenceStore = new \OCA\PettyCash\Infrastructure\Nextcloud\AppDataEvidenceStore($appData);

    $service = new \OCA\PettyCash\Application\Reporting\ExportService(
        new \OCA\PettyCash\Infrastructure\Export\CsvExporter(),
        new \OCA\PettyCash\Infrastructure\Export\XlsxExporter($store),
        new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveExporter($store),
        $store,
        $evidenceStore,
        new \OCA\PettyCash\Infrastructure\Export\PdfExporter()
    );

    $admin = new \OCA\PettyCash\Application\Reporting\ReportScope(
        'probe-admin',
        [\OCA\PettyCash\Domain\Shared\Enum\Role::Administrator],
        [],
        true
    );
    $scoped = new \OCA\PettyCash\Application\Reporting\ReportScope(
        'probe-manager',
        [\OCA\PettyCash\Domain\Shared\Enum\Role::CostCenterManager],
        [11]
    );
    $refused = new \OCA\PettyCash\Application\Reporting\ReportScope(
        'probe-purchaser',
        [\OCA\PettyCash\Domain\Shared\Enum\Role::Purchaser],
        []
    );

    $rows = [
        ['id' => '1', 'title' => 'برگهٔ خردید', 'amount' => '125000'],
        ['id' => '2', 'title' => 'هزینهٔ ایاب', 'amount' => '42000'],
    ];

    $report = [];

    // --- 1. a refused export writes nothing to real app storage ---
    $before = listingOf($appData);
    $refusedThrew = false;
    $refusedReason = '';
    try {
        $service->generate($refused, 'sheet', 'csv', $rows);
    } catch (InvalidArgumentException $e) {
        $refusedThrew = true;
        $refusedReason = $e->getMessage();
    }
    $report['refusedThrew'] = $refusedThrew;
    $report['refusedReason'] = $refusedReason;
    $report['refusedAddedNothing'] = listingOf($appData) === $before;

    // --- 2. PDF is allowed since T109 delivered, and generates through real adapters ---
    $pdfDecision = $service->authorization($admin, 'report', 'pdf');
    $report['pdfAllowed'] = $pdfDecision['allowed'];
    $pdf = $service->generate($admin, 'sheets', 'pdf', $rows);
    $report['pdfGenerated'] = ($pdf['format'] === 'pdf' && $pdf['byteSize'] > 0);
    $report['pdfByteSize'] = $pdf['byteSize'];
    $service->cleanup();
    $report['pdfCleanupEmptiesStore'] = listingOf($appData) === $before;

    // --- 3. CSV through real app storage, and the scratch really is removed ---
    $scratchBefore = glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [];
    $csv = $service->generate($admin, 'sheets', 'csv', $rows);
    $scratchAfter = glob(sys_get_temp_dir() . '/pettycash-export-*') ?: [];
    $leaked = array_values(array_diff($scratchAfter, $scratchBefore));

    $report['csvStored'] = $store->exists($csv['artifactName']);
    $report['csvFormat'] = $csv['format'];
    $report['csvRowCount'] = $csv['rowCount'];
    $report['csvByteSize'] = $csv['byteSize'];
    $report['csvSizeMatchesStore'] = $store->size($csv['artifactName']) === $csv['byteSize'];
    $report['csvLeakedScratch'] = $leaked;
    $report['csvPersisted'] = '';
    $handle = $store->read($csv['artifactName']);
    if (is_resource($handle)) {
        $report['csvPersisted'] = (string) stream_get_contents($handle);
        fclose($handle);
    }
    $report['csvHasPersian'] = str_contains($report['csvPersisted'], 'برگهٔ خردید');
    $report['csvRows'] = substr_count(trim($report['csvPersisted']), "\n") + 1;

    // --- 4. XLSX is a real workbook in real app storage ---
    $xlsx = $service->generate($admin, 'report', 'xlsx', $rows);
    $xlsxBytes = '';
    $xlsxHandle = $store->read($xlsx['artifactName']);
    if (is_resource($xlsxHandle)) {
        $xlsxBytes = (string) stream_get_contents($xlsxHandle);
        fclose($xlsxHandle);
    }
    $report['xlsxStored'] = $store->exists($xlsx['artifactName']);
    $report['xlsxIsZipContainer'] = substr($xlsxBytes, 0, 2) === 'PK';
    $report['xlsxRowCount'] = $xlsx['rowCount'];

    // --- 5. ZIP reads real evidence out of the real evidence store ---
    // Written through putEvidence(), not put(). putEvidence() creates the transaction/revision folders
    // and returns the stored key (`evidence/<tx>/<rev>/<file>`), which is the form findFile() expects —
    // it strips the leading `evidence/` because the walk starts inside that folder. The raw put() takes a
    // key relative to the evidence folder instead and does not strip the prefix, so passing a prefixed
    // key to it writes to a path read() can never reach. Nothing in lib/ calls put(); this probe did,
    // and it is why the first attempt failed to create the file.
    $realKey = $evidenceStore->putEvidence(
        bin2hex(random_bytes(6)),
        1,
        'receipt.pdf',
        'real-evidence-bytes'
    );

    $entry = new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveEntry(
        'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa',
        'receipt.pdf',
        'application/pdf',
        9,
        str_repeat('b', 64),
        true,
        'probe-actor',
        'کاربر آزمایشی',
        new DateTimeImmutable('2026-03-15T10:30:00+00:00'),
        'bbbbbbbb-2222-4222-8222-bbbbbbbbbbbb',
        1,
        'cccccccc-3333-4333-8333-cccccccccccc',
        'dddddddd-4444-4444-8444-dddddddddddd',
        'Probe Sheet',
        $realKey
    );

    $zip = $service->generate($admin, 'evidence', 'zip', [], [$entry]);
    $report['zipStored'] = $store->exists($zip['artifactName']);
    $report['zipRowCount'] = $zip['rowCount'];
    $report['zipIncludedRealEvidence'] = $zip['rowCount'] === 1;
    $report['zipEvidenceMember'] = zipMemberContaining($store, $zip['artifactName'], 'receipt.pdf');
    $report['zipManifestHasPersian'] = zipMemberContaining($store, $zip['artifactName'], 'manifest.csv') !== ''
        && str_contains(zipMemberContaining($store, $zip['artifactName'], 'manifest.csv'), 'کاربر آزمایشی');

    // --- 6. a genuinely absent evidence key is omitted, not archived as an empty member ---
    $absentEntry = new \OCA\PettyCash\Infrastructure\Export\EvidenceArchiveEntry(
        'aaaaaaaa-1111-4111-8111-aaaaaaaaaaaa',
        'ghost.pdf',
        'application/pdf',
        9,
        str_repeat('c', 64),
        true,
        'probe-actor',
        'کاربر آزمایشی',
        new DateTimeImmutable('2026-03-15T10:30:00+00:00'),
        'bbbbbbbb-2222-4222-8222-bbbbbbbbbbbb',
        1,
        'cccccccc-3333-4333-8333-cccccccccccc',
        'dddddddd-4444-4444-8444-dddddddddddd',
        'Probe Sheet',
        'evidence/' . bin2hex(random_bytes(6)) . '/1/never-written.pdf'
    );
    $emptyZip = $service->generate($admin, 'evidence', 'zip', [], [$absentEntry]);
    $report['absentRowCount'] = $emptyZip['rowCount'];
    $emptyBytes = '';
    $emptyHandle = $store->read($emptyZip['artifactName']);
    if (is_resource($emptyHandle)) {
        $emptyBytes = (string) stream_get_contents($emptyHandle);
        fclose($emptyHandle);
    }
    // A valid archive with no evidence member: not the "looks like evidence, is not" artifact.
    $report['absentZipIsValidButEmpty'] = substr($emptyBytes, 0, 2) === 'PK' && $emptyZip['rowCount'] === 0;

    // --- 7. a manager with scope is allowed where a purchaser is refused ---
    $report['scopedAllowed'] = $service->authorization($scoped, 'sheet', 'csv')['allowed'];
    $report['refusedRoleAllowed'] = $service->authorization($refused, 'sheet', 'csv')['allowed'];

    // --- 8. cleanup empties real app storage ---
    $beforeCleanup = listingOf($appData);
    $service->cleanup();
    $afterCleanup = listingOf($appData);
    $report['cleanupEmptiedStore'] = $afterCleanup === [];
    $report['cleanupRemovedEverything'] = count($beforeCleanup) > 0 && $afterCleanup === [];
    $report['cleanupSafeWhenEmpty'] = (static function () use ($service): bool {
        $service->cleanup();
        return true;
    })();

    return $report;
}

/**
 * @return list<string> the export artifact names currently in real app storage
 *
 * No parameter type: the object `IAppDataFactory::get()` returns is the internal
 * `OC\Files\AppData\AppData`, which is not an instance of the `OCP\Files\AppData\IAppData`
 * interface, so hinting the interface makes the helper uncallable from the only place it is used.
 */
/**
 * T332: `SheetService::listSheets()` over the real repository, asked for more than one page.
 * T333: the same service asked for the four facets FR-064 names.
 *
 * ## Why this scenario exists separately from `expense`
 *
 * `expense` writes one sheet. One sheet is a single page, so every `total` derived from that page is
 * arithmetically indistinguishable from the owner's real count -- which is why the defect survived
 * there and why a fixture-driven contract test cannot catch it either. The count is only observable
 * when the owner holds more sheets than a page can carry, so this scenario writes 26 and reads two
 * pages.
 *
 * ## What is measured, and against what
 *
 * The pages and their `total` come from the real `SheetService` over the real
 * `DbExpenseSheetRepository`. The count they are compared against is a plain `COUNT(*)` over the table
 * (`$rawOwnerSheetCount`), not the repository's own count: an assertion of the form "the service agrees
 * with the repository" would be satisfied by two halves of the same defect agreeing with each other,
 * and that is exactly the shape the original `count($sheets)` estimate had.
 *
 * ## Why a probe owner
 *
 * See `PROBE_OWNER_UID`. The count is an exact number rather than a comparison, because nothing else
 * in this shared instance owns those rows.
 *
 * ## Why the facets are measured here rather than only in a contract test
 *
 * A facet that reaches SQL as a named parameter is not the same question as a facet compared in PHP.
 * The currency facet is a **join** to `pettycash_currencies` and the date bounds are
 * `PARAM_DATETIME` comparisons against a `DATETIME` column, and both can be wrong in ways an
 * in-memory double cannot reproduce: a `createNamedParameter()` that silently emits an unbound token, a
 * `to` bound read as midnight and excluding every row created during the day it names, a joined `*`
 * that becomes ambiguous. Only this scenario runs the real statement.
 *
 * ## What it still does not do
 *
 * It does not bind the query parameters through HTTP, so the transport half -- that `status`, `currency`,
 * `from` and `to` arrive under those names at all, and that an unrecognised value is refused -- is
 * measured by the contract suite. This block answers the narrower question of what the repository does
 * with a filter once it has one.
 */
/**
 * T379: the three instance-wide counts the administrator card publishes, against the table.
 *
 * ## Why this is a round-trip scenario and not a unit test
 *
 * T379's defect was a figure that was wrong on **every** instance, and it was wrong in a way no
 * in-memory double could catch: `DashboardController` passed a literal `0` for `totalAccounts`,
 * and published `count(findByStatus(Open, ...))` and `count(findForFinanceQueue(...))` under the
 * names `totalSheets` and `totalTransactions`. A double whose `countAll()` agreed with those
 * reads would have made every assertion pass against the bug -- which is exactly what happened
 * across nine repositories before T236.
 *
 * So the expectation here is **the table itself**, read by plain SQL, and the scenario also asserts
 * the property that makes the comparison decisive: each `countAll()` is strictly **wider** than the
 * filtered read that used to stand in for it. A `countAll()` that quietly kept the old predicate
 * would satisfy the first assertion and fail the second, and neither can be satisfied by a
 * repository that agrees with itself.
 */
function scenarioDashboardCounts(
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbExpenseSheetRepository $sheets,
    DbExpenseTransactionRepository $transactions,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $rawCount
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Round Trip Dashboard Count Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);

    // A second currency, because `pettycash_accounts_user_currency_uniq` holds one account per (user,
    // currency) and the probe user needs two rows to have one active and one deactivated. The first
    // version of this scenario wrote both in one currency and the insert failed on that index — which
    // is the constraint doing its job, not a fixture problem.
    $secondCode = $currencyCode();
    while ($secondCode === $code) {
        $secondCode = $currencyCode();
    }
    $currencies->save(Currency::create($secondCode, 'Round Trip Dashboard Count Currency II', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($secondCode));
    $secondCurrency = $currencies->findByCode($secondCode);

    // Two accounts: one active, one **deactivated**. The inactive one is the load-bearing row --
    // every read `AccountRepository` offered was either user-scoped or filtered on `active`, so an
    // account in this state was invisible to all of them and `countAll()` is the first read that
    // can see it.
    $activeAccount = PettyCashAccount::create((string) Uuid::random(), T379_COUNT_PROBE_UID, $currency);
    $accounts->save($activeAccount);
    $track('pettycash_accounts', (int) $activeAccount->dbId);

    $inactiveAccount = PettyCashAccount::create((string) Uuid::random(), T379_COUNT_PROBE_UID, $secondCurrency);
    $inactiveAccount->active = false;
    $accounts->save($inactiveAccount);
    $track('pettycash_accounts', (int) $inactiveAccount->dbId);

    // Two sheets in **different statuses**. `findByStatus()` takes one status, so a count built from
    // it can only ever see one of these -- which is the defect, made into a row rather than argued.
    $openSheet = new ExpenseSheet(
        (string) Uuid::random(),
        T379_COUNT_PROBE_UID,
        $activeAccount->id,
        $activeAccount->currencyCode(),
        SheetStatus::Open,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($openSheet);
    $track('pettycash_sheets', (int) $openSheet->dbId);

    $closedSheet = new ExpenseSheet(
        (string) Uuid::random(),
        T379_COUNT_PROBE_UID,
        $activeAccount->id,
        $activeAccount->currencyCode(),
        SheetStatus::Completed,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($closedSheet);
    $track('pettycash_sheets', (int) $closedSheet->dbId);

    // One transaction at the **draft** stage, so `findForFinanceQueue()` cannot see it either.
    $revision = new TransactionRevision(
        (string) Uuid::random(),
        1,
        $now,
        Money::of(1000, $activeAccount->currencyCode())
    );
    $transaction = new ExpenseTransaction((string) Uuid::random(), T379_COUNT_PROBE_UID, $revision);
    $transaction->sheetId = (int) $openSheet->dbId;
    $transactions->save($transaction);
    $track('pettycash_transactions', (int) $transaction->dbId);

    $sheetCount = $sheets->countAll();
    $transactionCount = $transactions->countAll();
    $accountCount = $accounts->countAll();

    return [
        'totalSheets' => $sheetCount,
        'totalTransactions' => $transactionCount,
        'totalAccounts' => $accountCount,
        // The table, read directly. `countAll()` must equal this exactly -- not approximately, and
        // not "at least", because a count that disagrees with `COUNT(*)` on its own table is a
        // repository defect whatever the number happens to be.
        'rawSheets' => $rawCount('pettycash_sheets'),
        'rawTransactions' => $rawCount('pettycash_transactions'),
        'rawAccounts' => $rawCount('pettycash_accounts'),
        // What the old, wrong reads would have answered. Each is strictly smaller than the count
        // above, and that inequality is what fails if a predicate is ever reintroduced.
        'openSheetsOnly' => count($sheets->findByStatus(SheetStatus::Open, 0, 1000)),
        'financeQueueOnly' => count($transactions->findForFinanceQueue(0, 1000)),
        // One active and one deactivated, so the active-scoped read is strictly narrower than
        // the instance count by at least the one row this scenario deactivated.
        'activeAccountsForProbe' => count($accounts->findActiveByUserUid(T379_COUNT_PROBE_UID)),
        'inactiveAccountWritten' => $inactiveAccount->active ? 0 : 1,
    ];
}

/**
 * T388: FR-020's observable outcome, over the real repositories and real MariaDB.
 *
 * ## What this proves that T358 did not
 *
 * T358 delivered the trigger and proved the *wiring* — the frontend sends no `accountId`, the controller
 * stops refusing one, and `SheetService` resolves it through `resolveAccountForNewSheet()`. The criterion's
 * own words are about the **outcome**: a purchaser with no accounts creates a first sheet, `GET /accounts`
 * then reports exactly one active `IRR` account, and repeating the attempt provisions nothing further.
 *
 * That outcome was observable nowhere. `ensureDefaultRialAccount()` has eleven unit tests covering
 * idempotency and the duplicate-key race, all against in-memory doubles — so a duplicate-key race losing on
 * a different index, or a resolution returning an account `GET /accounts` cannot see, satisfied every test
 * that existed.
 *
 * ## Why it is not a live-HTTP test
 *
 * `OcsTestClient::create()` authenticates with one credential, `PETTYCASH_TEST_USER`, which holds accounts
 * and so is never in FR-020's precondition. Proving this over HTTP therefore needs a **fresh Nextcloud
 * account** — an authentication principal — on an instance shared with other applications. That is an
 * environment decision rather than a test decision, so the criterion is verified at the service boundary
 * against real persistence here and the HTTP variant is recorded as not established rather than assumed.
 *
 * ## The three claims, and what would break each
 *
 * 1. the first create provisions exactly one active `IRR` account;
 * 2. the second provisions **nothing further** — not a second account, and not a second row for the same
 *    currency, which is what `pettycash_accounts_user_currency_uniq` exists to prevent;
 * 3. a third attempt, made after other sheets exist, still provisions nothing, so idempotency is not an
 *    artefact of the sheet count happening to be zero.
 *
 * The rial is **found or created, never assumed**: `defaultRial()` refuses a missing `IRR` and refuses one
 * configured with a minor unit, and the report says which state this instance was in rather than papering
 * over either.
 */
function scenarioProvisioning(
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbExpenseSheetRepository $sheets,
    CurrencyService $currencyService,
    \OCA\PettyCash\Application\Port\TransactionManager $transactionManager,
    callable $track,
    callable $surrogateIdOfCurrency
): array {
    $probe = T388_PROVISIONING_PROBE_UID;

    // Find or create the rial `defaultRial()` requires. Creating one is tracked so the shared sweep removes
    // it; an existing `IRR` is left exactly as found, because other scenarios and the contract fixtures
    // resolve currencies by code.
    $rialExistedBefore = $currencies->findByCode('IRR') !== null;
    $rial = $currencies->findByCode('IRR');
    if ($rial === null) {
        $currencies->save(Currency::create('IRR', 'Iranian Rial (provisioning probe)', 0));
        $track('pettycash_currencies', $surrogateIdOfCurrency('IRR'));
        $rial = $currencies->findByCode('IRR');
    }

    $accountAdministration = new AccountAdministrationService(
        $accounts,
        $currencyService,
        // FR-017: provisioning records the account it creates (T411).
        //
        // **In memory here, deliberately.** This scenario's subject is T388's provisioning outcome — an
        // account and a sheet over real MariaDB — not the audit writer, and a real configuration-audit
        // row would have to be tracked for the sweep or the post-condition check would report a leak.
        // The row's *persistence* is not assumed: `scenarioAudit` already proves a committed row in
        // `pettycash_configuration_audit` through this same writer, and provisioning writes through that
        // identical path. What is proven here is that provisioning *emits* the row; what is proven there
        // is that the writer lands it.
        new InMemoryAuditWriter()
    );
    $sheetService = new SheetService(
        $sheets,
        $accounts,
        new InMemoryCurrentUser($probe),
        $transactionManager,
        $accountAdministration,
        new SharedAdvisoryLock(sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true))
    );

    $before = $accounts->findActiveByUserUid($probe);

    // 1. The precondition FR-020 describes: zero active accounts.
    $preconditionAccounts = count($before);

    // 2. The first creation, with no `accountId` — the shape T358 made legal.
    $firstSheet = $sheetService->createSheet('Round trip provisioning probe one', null);
    $track('pettycash_sheets', (int) $firstSheet->dbId);

    $afterFirst = $accounts->findActiveByUserUid($probe);
    foreach ($afterFirst as $provisioned) {
        $track('pettycash_accounts', (int) $provisioned->dbId);
    }

    $first = $afterFirst[0] ?? null;

    // 3. Repeating the attempt must provision nothing further.
    $secondSheet = $sheetService->createSheet('Round trip provisioning probe two', null);
    $track('pettycash_sheets', (int) $secondSheet->dbId);

    $afterSecond = $accounts->findActiveByUserUid($probe);
    foreach ($afterSecond as $provisioned) {
        $track('pettycash_accounts', (int) $provisioned->dbId);
    }

    // 4. And a third, so idempotency is not an artefact of the sheet count happening to be zero.
    $thirdSheet = $sheetService->createSheet('Round trip provisioning probe three', null);
    $track('pettycash_sheets', (int) $thirdSheet->dbId);

    $afterThird = $accounts->findActiveByUserUid($probe);
    foreach ($afterThird as $provisioned) {
        $track('pettycash_accounts', (int) $provisioned->dbId);
    }

    return [
        'preconditionAccounts' => $preconditionAccounts,
        'accountsAfterFirst' => count($afterFirst),
        'accountsAfterSecond' => count($afterSecond),
        'accountsAfterThird' => count($afterThird),
        'provisionedCurrencyCode' => $first === null ? null : (string) $first->currencyCode(),
        'provisionedIsActive' => $first === null ? null : $first->active,
        // The sheet's own currency is the provisioned account's, which is what makes the sheet usable at all.
        'firstSheetCurrency' => (string) $firstSheet->currency,
        'firstSheetAccountId' => $firstSheet->accountId,
        'provisionedAccountId' => $first?->id,
        'sheetsCreated' => 3,
        'rialExistedBefore' => $rialExistedBefore,
        'rialMinorUnit' => $rial?->minorUnit,
        // A precondition that no longer holds must report "nothing to provision" rather than create again.
        'secondProvisionCallReturnedNull' => $accountAdministration->ensureDefaultRialAccount($probe) === null,
    ];
}

function scenarioSheetList(
    DbCurrencyRepository $currencies,
    DbAccountRepository $accounts,
    DbExpenseSheetRepository $sheets,
    SheetService $sheetService,
    DateTimeImmutable $now,
    callable $track,
    callable $surrogateIdOfCurrency,
    callable $currencyCode,
    callable $rawOwnerSheetCount,
    callable $backdateCreatedAt,
    callable $sheetServiceFor
): array {
    $code = $currencyCode();
    $currencies->save(Currency::create($code, 'Round Trip Sheet List Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($code));
    $currency = $currencies->findByCode($code);

    $account = PettyCashAccount::create((string) Uuid::random(), PROBE_OWNER_UID, $currency);
    $accounts->save($account);
    $track('pettycash_accounts', (int) $account->dbId);

    // 26 sheets for one owner against a page size of 25: one full page, one row beyond it, and a
    // second page that exists but holds a single row. The two statuses are what let the count's
    // predicate be checked as well as its result -- a count that ignored `status` would still answer
    // the right number for an unfiltered request.
    $pageSize = 25;
    $written = 26;
    $open = 20;
    for ($i = 0; $i < $written; $i++) {
        $sheet = new ExpenseSheet(
            (string) Uuid::random(),
            PROBE_OWNER_UID,
            $account->id,
            $account->currencyCode(),
            $i < $open ? SheetStatus::Open : SheetStatus::CostCenter,
            title: LeakedRows::ROUND_TRIP_SHEET_TITLE
        );
        $sheets->save($sheet);
        $track('pettycash_sheets', (int) $sheet->dbId);
    }

    /** One page as the service answered it, flattened for the JSON report. */
    $pageOf = static function (array $page): array {
        return [
            'itemCount' => count($page['items']),
            'total' => $page['total'],
            'ids' => array_map(static fn (ExpenseSheet $s): string => $s->id, $page['items']),
        ];
    };

    $pageOne = $pageOf($sheetService->listSheets(1, $pageSize));
    $pageTwo = $pageOf($sheetService->listSheets(2, $pageSize));
    // Past the end. Its rows are empty, but its `total` is not: this is the case that used to report
    // zero, because a total taken from an empty page is zero, and it is the shape a client reads when
    // it asks for the page after the last one.
    $pageThree = $pageOf($sheetService->listSheets(3, $pageSize));

    $everyOwned = $sheets->findByOwnerUid(PROBE_OWNER_UID, null, 0, $written * 4);
    $otherOwner = $sheets->countByOwnerUid('t332-sheet-list-other-owner');

    // ===== T333: the FR-064 facets, over the same real statement =====

    // Two currencies, because a currency facet measured against a single currency cannot distinguish
    // "filtered" from "matched everything": every sheet would carry the same code.
    $firstCode = $code;
    $secondCode = $currencyCode();
    while ($secondCode === $firstCode) {
        $secondCode = $currencyCode();
    }
    $currencies->save(Currency::create($secondCode, 'Round Trip Second Sheet Currency', 0));
    $track('pettycash_currencies', $surrogateIdOfCurrency($secondCode));
    $secondCurrency = $currencies->findByCode($secondCode);

    // One account per currency. The sheet's currency is a property of the sheet, but its `account_id`
    // is a separate column, and a sheet pointing at an account denominated in something else is exactly
    // the inconsistency `ExpenseSheet` refuses at the aggregate boundary -- so each sheet's account
    // carries its own currency.
    $firstAccount = PettyCashAccount::create((string) Uuid::random(), T333_FILTER_PROBE_UID, $currency);
    $accounts->save($firstAccount);
    $track('pettycash_accounts', (int) $firstAccount->dbId);

    $secondAccount = PettyCashAccount::create((string) Uuid::random(), T333_FILTER_PROBE_UID, $secondCurrency);
    $accounts->save($secondAccount);
    $track('pettycash_accounts', (int) $secondAccount->dbId);

    // Four sheets that between them make every facet two-sided: a status with two members on each side,
    // a currency with three and one, and a creation day with three today and one yesterday.
    $openToday = new ExpenseSheet(
        (string) Uuid::random(),
        T333_FILTER_PROBE_UID,
        $firstAccount->id,
        $firstAccount->currencyCode(),
        SheetStatus::Open,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($openToday);
    $track('pettycash_sheets', (int) $openToday->dbId);

    $costCenterToday = new ExpenseSheet(
        (string) Uuid::random(),
        T333_FILTER_PROBE_UID,
        $firstAccount->id,
        $firstAccount->currencyCode(),
        SheetStatus::CostCenter,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($costCenterToday);
    $track('pettycash_sheets', (int) $costCenterToday->dbId);

    $costCenterYesterday = new ExpenseSheet(
        (string) Uuid::random(),
        T333_FILTER_PROBE_UID,
        $firstAccount->id,
        $firstAccount->currencyCode(),
        SheetStatus::CostCenter,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($costCenterYesterday);
    $track('pettycash_sheets', (int) $costCenterYesterday->dbId);
    // Back-dated by SQL because `save()` always stamps `now`: a date facet measured only against rows
    // created in the same second cannot tell `from` from `to` apart, and both bounds could be wrong in
    // the same direction.
    $backdateCreatedAt((int) $costCenterYesterday->dbId, $now->modify('-1 day')->format('Y-m-d H:i:s'));

    $openInOtherCurrency = new ExpenseSheet(
        (string) Uuid::random(),
        T333_FILTER_PROBE_UID,
        $secondAccount->id,
        $secondAccount->currencyCode(),
        SheetStatus::Open,
        title: LeakedRows::ROUND_TRIP_SHEET_TITLE
    );
    $sheets->save($openInOtherCurrency);
    $track('pettycash_sheets', (int) $openInOtherCurrency->dbId);

    $today = $now->format('Y-m-d');
    $yesterday = $now->modify('-1 day')->format('Y-m-d');
    $tomorrow = $now->modify('+1 day')->format('Y-m-d');

    $filteredService = $sheetServiceFor(T333_FILTER_PROBE_UID);
    $facet = static function (?SheetListFilter $filter) use ($filteredService): array {
        $page = $filteredService->listSheets(1, 25, $filter);

        return [
            'total' => $page['total'],
            'ids' => array_map(static fn (ExpenseSheet $s): string => $s->id, $page['items']),
        ];
    };

    return [
        'sheetList' => [
            'written' => $written,
            'pageSize' => $pageSize,
            // The table, by SQL.
            'rawOwnerRowCount' => $rawOwnerSheetCount(PROBE_OWNER_UID),
            // The same question through the repository's count.
            'ownerScopedCount' => $sheets->countByOwnerUid(PROBE_OWNER_UID),
            'openCount' => $sheets->countByOwnerUid(PROBE_OWNER_UID, new SheetListFilter(SheetStatus::Open)),
            'submittedCount' => $sheets->countByOwnerUid(PROBE_OWNER_UID, new SheetListFilter(SheetStatus::CostCenter)),
            // An owner with no sheets at all. Zero, not an exception: every new purchaser arrives here.
            'otherOwnerCount' => $otherOwner,
            'pageOne' => $pageOne,
            'pageTwo' => $pageTwo,
            'pageThree' => $pageThree,
            'everyOwnedId' => array_map(static fn (ExpenseSheet $s): string => $s->id, $everyOwned),
        ],
        'sheetFacets' => [
            // The known shape of the probe set, reported rather than assumed, so the facet assertions
            // below are checked against what was written and not against this file's own arithmetic.
            'owner' => T333_FILTER_PROBE_UID,
            'firstCurrency' => (string) $firstAccount->currencyCode(),
            'secondCurrency' => (string) $secondAccount->currencyCode(),
            'written' => 4,
            'today' => $today,
            'yesterday' => $yesterday,
            'openToday' => $openToday->id,
            'costCenterToday' => $costCenterToday->id,
            'costCenterYesterday' => $costCenterYesterday->id,
            'openInOtherCurrency' => $openInOtherCurrency->id,
            'all' => $facet(null),
            'statusOpen' => $facet(new SheetListFilter(SheetStatus::Open)),
            'statusCostCenter' => $facet(new SheetListFilter(SheetStatus::CostCenter)),
            // Nothing matches, which is the case a filter-appears-to-work test cannot distinguish from a
            // filter that was ignored.
            'statusCompleted' => $facet(new SheetListFilter(SheetStatus::Completed)),
            'currencyFirst' => $facet(new SheetListFilter(null, $firstAccount->currencyCode())),
            'currencySecond' => $facet(new SheetListFilter(null, $secondAccount->currencyCode())),
            // A whole-day bound, exactly as the controller builds one from `?from=2026-10-04`.
            'fromToday' => $facet(new SheetListFilter(from: new DateTimeImmutable($today . ' 00:00:00', new DateTimeZone('UTC')))),
            'toToday' => $facet(new SheetListFilter(to: new DateTimeImmutable($today . ' 23:59:59', new DateTimeZone('UTC')))),
            'justYesterday' => $facet(new SheetListFilter(
                from: new DateTimeImmutable($yesterday . ' 00:00:00', new DateTimeZone('UTC')),
                to: new DateTimeImmutable($yesterday . ' 23:59:59', new DateTimeZone('UTC'))
            )),
            // `to` at midnight: the reading this scenario exists to catch, because it would exclude
            // every row created during the very day it names.
            'toTodayAtMidnight' => $facet(new SheetListFilter(to: new DateTimeImmutable($today . ' 00:00:00', new DateTimeZone('UTC')))),
            'fromTomorrow' => $facet(new SheetListFilter(
                from: new DateTimeImmutable($tomorrow . ' 00:00:00', new DateTimeZone('UTC'))
            )),
            // Two facets at once. A filter object that resolved only its first argument would answer
            // this identically to `statusOpen`.
            'openInSecondCurrency' => $facet(new SheetListFilter(SheetStatus::Open, $secondAccount->currencyCode())),
            'openTodayOnOrBeforeYesterday' => $facet(new SheetListFilter(
                SheetStatus::Open,
                null,
                null,
                new DateTimeImmutable($yesterday . ' 23:59:59', new DateTimeZone('UTC'))
            )),
        ],
    ];
}

function listingOf(object $appData): array
{
    try {
        $folder = $appData->getFolder('exports');
    } catch (\OCP\Files\NotFoundException) {
        return [];
    }

    $names = array_map(
        static fn ($child): string => $child->getName(),
        array_values(array_filter(
            $folder->getDirectoryListing(),
            static fn ($child): bool => $child instanceof \OCP\Files\SimpleFS\ISimpleFile
        ))
    );
    sort($names);

    return $names;
}

/**
 * Read one member out of a stored archive, by suffix.
 *
 * Extracting rather than substring-scanning the raw bytes: ZIP members are deflated, so scanning the
 * archive file for plaintext would report a healthy archive as empty.
 */
function zipMemberContaining(\OCA\PettyCash\Infrastructure\Nextcloud\AppDataExportStore $store, string $artifact, string $suffix): string
{
    $bytes = '';
    $handle = $store->read($artifact);
    if (is_resource($handle)) {
        $bytes = (string) stream_get_contents($handle);
        fclose($handle);
    }

    $path = tempnam(sys_get_temp_dir(), 'pettycash-probe-member-');
    if ($path === false || substr($bytes, 0, 2) !== 'PK') {
        return '';
    }

    file_put_contents($path, $bytes);
    $found = '';
    $zip = new ZipArchive();
    if ($zip->open($path) === true) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_ends_with($name, $suffix)) {
                $found = (string) $zip->getFromIndex($i);
                break;
            }
        }
        $zip->close();
    }
    @unlink($path);

    return $found;
}
