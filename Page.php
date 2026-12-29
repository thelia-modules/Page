<?php

namespace Page;

use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use SplFileInfo;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\Finder\Finder;
use Thelia\Core\Template\TemplateDefinition;
use Thelia\Core\Install\Database;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Lang;
use Thelia\Module\BaseModule;

class Page extends BaseModule
{
    /** @var string */
    const DOMAIN_NAME = 'page';

    public const PAGE_DOCUMENT = 'page_document';
    public const PAGE_DOCUMENT_PREVIEW = 'page_document_preview';

    public function getHooks(): array
    {
        return [
            [
                'type' => TemplateDefinition::BACK_OFFICE,
                'code' => 'page.tab-content',
                'title' => 'Hook page tab content',
                'description' => 'Hook page tab content',
                'active' => true,
            ],
        ];
    }

    public function postActivation(?ConnectionInterface $con = null): void
    {
        if (!$this->getConfigValue('extension_black_listed', null)) {
            $this->setConfigValue('extension_black_listed',
                implode(',',
                    [
                        'php',
                        'php3',
                        'php4',
                        'php5',
                        'php6',
                        'asp',
                        'aspx'
                    ]
                )
            );
        }

        // The install script starts with DROP TABLE, so it only runs when the tables are missing.
        // The database is asked rather than an "is_initialized" flag in the module configuration:
        // a shop whose tables were created another way, or whose configuration was lost, would
        // otherwise have every page wiped by a mere reactivation.
        $con ??= Propel::getWriteConnection('TheliaMain');

        if (!$this->hasTable($con, 'page')) {
            (new Database($con))->insertSql(null, [__DIR__.'/Config/TheliaMain.sql']);
        }
    }

    /**
     * @return string
     */
    public static function getDocumentsUploadDir(): string
    {
        if (!$uploadDir = ConfigQuery::read('documents_library_path')) {
            $uploadDir = THELIA_LOCAL_DIR . 'media' . DS . 'documents';
        }

        return THELIA_ROOT . $uploadDir . DS . self::DOMAIN_NAME;
    }

    public static function getImagesUploadDir(): string
    {
        if (!$uploadDir = ConfigQuery::read('images_library_path')) {
            $uploadDir = THELIA_LOCAL_DIR . 'media' . DS . 'images';
        }

        return THELIA_ROOT . $uploadDir . DS . self::DOMAIN_NAME;
    }

    /**
     * Defines how services are loaded in your modules
     *
     * @param ServicesConfigurator $servicesConfigurator
     */
    public static function configureServices(ServicesConfigurator $servicesConfigurator): void
    {
        $servicesConfigurator->load(self::getModuleCode() . '\\', __DIR__)
            ->exclude([__DIR__ . '/I18n/*', __DIR__ . '/Config/**/*.php', __DIR__ . '/Page.php', __DIR__ . '/Tests/*'])
            ->autowire()
            ->autoconfigure();
    }

    /**
     * Execute sql files in Config/update/ folder named with module version (ex: 1.0.1.sql).
     *
     * @param $currentVersion
     * @param $newVersion
     * @param ConnectionInterface|null $con
     */
    public function update($currentVersion, $newVersion, ?ConnectionInterface $con = null): void
    {
        $con ??= Propel::getWriteConnection('TheliaMain');

        // Never activated: the activation installs the tables of the current version.
        if (!$this->hasTable($con, 'page')) {
            return;
        }

        $finder = Finder::create()
            ->name('*.sql')
            ->depth(0)
            ->sortByName()
            ->in(__DIR__ . DS . 'Config' . DS . 'update');

        $database = new Database($con);

        /** @var SplFileInfo $file */
        foreach ($finder as $file) {
            if (version_compare($currentVersion, $file->getBasename('.sql'), '<')) {
                $database->insertSql(null, [$file->getPathname()]);
            }
        }

        $this->buildTree($con);
    }

    /**
     * Turns the flat page list of the versions before 1.1.2 into a tree. It looks at the tables
     * rather than at the version: an update that skipped 1.1.2 has recorded a later version
     * without the conversion. Only the pages outside the tree are placed, under the root, so
     * an existing tree is left as it is.
     */
    private function buildTree(ConnectionInterface $con): void
    {
        foreach (['tree_left', 'tree_right', 'tree_level'] as $column) {
            if (!$this->hasColumn($con, 'page', $column)) {
                $con->exec('ALTER TABLE `page` ADD `'.$column.'` INTEGER NULL');
            }
        }

        $hasPosition = $this->hasColumn($con, 'page', 'position');

        $statement = $con->prepare('SELECT `id` FROM `page` WHERE `tree_left` IS NULL ORDER BY '.($hasPosition ? '`position`, `id`' : '`id`'));
        $statement->execute();

        if ([] !== $pageIds = $statement->fetchAll(\PDO::FETCH_COLUMN)) {
            $this->appendToRoot($con, $pageIds);
        }

        if ($hasPosition) {
            $con->exec('ALTER TABLE `page` DROP COLUMN `position`');
        }
    }

    /**
     * @param list<int|string> $pageIds
     */
    private function appendToRoot(ConnectionInterface $con, array $pageIds): void
    {
        $findRoot = $con->prepare('SELECT `id`, `tree_right` FROM `page` WHERE `tree_left` = 1');
        $findRoot->execute();

        if (false === $root = $findRoot->fetch(\PDO::FETCH_ASSOC)) {
            $pageRoot = new \Page\Model\Page();
            $pageRoot->setCode('root');
            $pageRoot->safeMakeRoot(Lang::getDefaultLanguage()->getLocale());
            $pageRoot->save($con);

            $findRoot->execute();
            $root = $findRoot->fetch(\PDO::FETCH_ASSOC);
        }

        // The page and the new right bound of the root move in one statement,
        // so the tree stays valid if the update stops halfway.
        $append = $con->prepare(
            'UPDATE `page` SET `tree_left` = IF(`id` = ?, 1, ?), `tree_right` = IF(`id` = ?, ?, ?), `tree_level` = IF(`id` = ?, 0, 1) WHERE `id` IN (?, ?)'
        );

        $left = (int) $root['tree_right'];
        foreach ($pageIds as $pageId) {
            $append->execute([$root['id'], $left, $root['id'], $left + 2, $left + 1, $root['id'], $root['id'], $pageId]);
            $left += 2;
        }
    }

    private function hasTable(ConnectionInterface $con, string $table): bool
    {
        $statement = $con->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
        $statement->execute(['table' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function hasColumn(ConnectionInterface $con, string $table, string $column): bool
    {
        $statement = $con->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column');
        $statement->execute(['table' => $table, 'column' => $column]);

        return (int) $statement->fetchColumn() > 0;
    }
}
