<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Page\Tests\Integration;

use Page\Page;
use PHPUnit\Framework\Attributes\Test;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Thelia\Core\Install\Database;
use Thelia\Test\IntegrationTestCase;

/**
 * Updating the module turns the flat page list of the old versions into a tree, whatever
 * version the shop starts from, and leaves an existing tree as it is.
 *
 * The update scripts change the schema, which commits implicitly: no test transaction,
 * the tables are rebuilt from the install script after each test.
 */
final class TreeUpdateTest extends IntegrationTestCase
{
    private const INSTALL_SCRIPT = __DIR__.'/../../Config/TheliaMain.sql';
    private const OLD_SCHEMA = __DIR__.'/../Fixtures/schema-1.1.0.sql';

    protected bool $useTransaction = false;

    private ConnectionInterface $con;

    protected function setUp(): void
    {
        parent::setUp();

        $this->con = Propel::getWriteConnection('TheliaMain');
    }

    protected function tearDown(): void
    {
        $this->con->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->con->exec('DROP TABLE IF EXISTS `page_tag_combination`, `page_tag`');
        (new Database($this->con))->insertSql(null, [self::INSTALL_SCRIPT]);

        parent::tearDown();
    }

    #[Test]
    public function updatingFromAFlatVersionBuildsTheTreeInPositionOrder(): void
    {
        $this->installOldSchema();
        $this->con->exec("INSERT INTO `page` (`id`, `visible`, `position`, `tag`) VALUES (1, 1, 2, 'news'), (2, 1, 1, 'news'), (3, 0, 3, NULL)");

        (new Page())->update('1.1.0', '2.2.4', $this->con);

        $this->assertFlatTree([2, 1, 3]);
        self::assertSame(['news'], $this->column('SELECT `tag` FROM `page_tag`'));
        self::assertSame([1, 2], array_map('intval', $this->column('SELECT `page_id` FROM `page_tag_combination` ORDER BY `page_id`')));
    }

    #[Test]
    public function aShopThatAlreadySkippedTheConversionIsRepairedByTheNextUpdate(): void
    {
        $this->skippedConversion();

        (new Page())->update('2.2.3', '2.2.4', $this->con);

        $this->assertFlatTree([2, 1]);
    }

    #[Test]
    public function anExistingTreeIsLeftUntouched(): void
    {
        $this->skippedConversion();
        (new Page())->update('2.2.3', '2.2.4', $this->con);

        // Nest the second child under the first one, as an administrator would.
        $this->con->exec('UPDATE `page` SET `tree_right` = 5 WHERE `id` = 2');
        $this->con->exec('UPDATE `page` SET `tree_left` = 3, `tree_right` = 4, `tree_level` = 2 WHERE `id` = 1');
        $before = $this->tree();

        (new Page())->update('2.2.4', '2.2.5', $this->con);

        self::assertSame($before, $this->tree());
    }

    #[Test]
    public function aPageLeftOutOfTheTreeIsAppendedToTheRoot(): void
    {
        $this->skippedConversion();
        (new Page())->update('2.2.3', '2.2.4', $this->con);
        $this->con->exec('INSERT INTO `page` (`id`, `visible`) VALUES (50, 1)');

        (new Page())->update('2.2.4', '2.2.5', $this->con);

        $this->assertFlatTree([2, 1, 50]);
    }

    /**
     * The module ships inactive: a shop that never used it has none of its tables, and refreshing
     * the modules must not fail on it.
     */
    #[Test]
    public function updatingAModuleThatWasNeverActivatedDoesNothing(): void
    {
        $this->con->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->pageTables() as $table) {
            $this->con->exec('DROP TABLE `'.$table.'`');
        }

        (new Page())->update('1.1.0', '2.2.8', $this->con);

        self::assertSame([], $this->pageTables());
    }

    /**
     * @return list<string>
     */
    private function pageTables(): array
    {
        return $this->column("SELECT `TABLE_NAME` FROM information_schema.TABLES WHERE `TABLE_SCHEMA` = DATABASE() AND (`TABLE_NAME` = 'page' OR `TABLE_NAME` LIKE 'page\\_%')");
    }

    private function installOldSchema(): void
    {
        $this->con->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->con->exec('DROP TABLE IF EXISTS `page_tag_combination`, `page_tag`');
        (new Database($this->con))->insertSql(null, [self::OLD_SCHEMA]);
    }

    /**
     * The tables of a shop updated from 1.1.0 to a later version without the conversion:
     * every other script ran, the tree columns are missing and "position" is still there.
     */
    private function skippedConversion(): void
    {
        $this->installOldSchema();

        $database = new Database($this->con);
        foreach (['1.1.1', '1.2.0', '1.2.3'] as $version) {
            $database->insertSql(null, [__DIR__.'/../../Config/update/'.$version.'.sql']);
        }

        $this->con->exec('INSERT INTO `page` (`id`, `visible`, `position`) VALUES (1, 1, 2), (2, 1, 1)');
    }

    /**
     * @param list<int> $expectedChildren ids of the pages under the root, in order
     */
    private function assertFlatTree(array $expectedChildren): void
    {
        $tree = $this->tree();
        $root = array_shift($tree);

        self::assertSame([1, 2 * \count($expectedChildren) + 2, 0], [$root['left'], $root['right'], $root['level']]);
        self::assertNotContains($root['id'], $expectedChildren);

        $expected = [];
        foreach ($expectedChildren as $index => $id) {
            $expected[] = ['id' => $id, 'left' => 2 * $index + 2, 'right' => 2 * $index + 3, 'level' => 1];
        }

        self::assertSame($expected, $tree);
        self::assertSame([], $this->column("SHOW COLUMNS FROM `page` LIKE 'position'"));
    }

    /**
     * @return list<array{id: int, left: int, right: int, level: int}>
     */
    private function tree(): array
    {
        $rows = $this->con->query('SELECT `id`, `tree_left` AS `left`, `tree_right` AS `right`, `tree_level` AS `level` FROM `page` ORDER BY `tree_left`')->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static fn (array $row): array => array_map('intval', $row), $rows);
    }

    /**
     * @return list<mixed>
     */
    private function column(string $query): array
    {
        return $this->con->query($query)->fetchAll(\PDO::FETCH_COLUMN);
    }
}
