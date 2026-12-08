<?php declare(strict_types=1);

namespace YukiTFreeShippingNotice\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Migration\MigrationCollectionLoader;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\Snippet\SnippetCollection;
use Shopware\Core\System\Snippet\SnippetEntity;
use YukiTFreeShippingNotice\YukiTFreeShippingNotice;

/**
 * Runs the plugin's uninstall() against the real DAL: the snippet overrides
 * stored in the database are removed unless the user data is kept.
 */
class UninstallTest extends TestCase
{
    use IntegrationTestBehaviour;

    private const SNIPPET_KEY = 'yukiTFreeShippingNotice.remainingUntilFreeDelivery';

    public function testUninstallRemovesSnippetOverrides(): void
    {
        $snippetId = $this->createSnippetOverride();

        $this->getPlugin()->uninstall($this->createUninstallContext(keepUserData: false));

        static::assertNull($this->findSnippet($snippetId));
    }

    public function testUninstallKeepsSnippetOverridesWhenUserDataIsKept(): void
    {
        $snippetId = $this->createSnippetOverride();

        $this->getPlugin()->uninstall($this->createUninstallContext(keepUserData: true));

        static::assertNotNull($this->findSnippet($snippetId));
    }

    private function getPlugin(): YukiTFreeShippingNotice
    {
        $plugin = static::getKernel()
            ->getPluginLoader()
            ->getPluginInstances()
            ->get(YukiTFreeShippingNotice::class);

        static::assertInstanceOf(YukiTFreeShippingNotice::class, $plugin);

        return $plugin;
    }

    private function createUninstallContext(bool $keepUserData): UninstallContext
    {
        /** @var MigrationCollectionLoader $migrationLoader */
        $migrationLoader = static::getContainer()->get(MigrationCollectionLoader::class);

        /** @var string $shopwareVersion */
        $shopwareVersion = static::getContainer()->getParameter('kernel.shopware_version');

        return new UninstallContext(
            $this->getPlugin(),
            Context::createDefaultContext(),
            $shopwareVersion,
            '1.0.0',
            $migrationLoader->collect('core'),
            $keepUserData,
        );
    }

    private function createSnippetOverride(): string
    {
        $snippetSetId = $this->getSnippetSetIdForLocale('en-GB');
        static::assertNotNull($snippetSetId);

        $id = Uuid::randomHex();

        $this->getSnippetRepository()->create([[
            'id' => $id,
            'setId' => $snippetSetId,
            'translationKey' => self::SNIPPET_KEY,
            'value' => 'Custom text %freeShipping%',
            'author' => 'phpunit',
        ]], Context::createDefaultContext());

        return $id;
    }

    private function findSnippet(string $id): ?SnippetEntity
    {
        return $this->getSnippetRepository()
            ->search(new Criteria([$id]), Context::createDefaultContext())
            ->getEntities()
            ->first();
    }

    /**
     * @return EntityRepository<SnippetCollection>
     */
    private function getSnippetRepository(): EntityRepository
    {
        /** @var EntityRepository<SnippetCollection> $repository */
        $repository = static::getContainer()->get('snippet.repository');

        return $repository;
    }
}
