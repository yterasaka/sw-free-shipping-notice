<?php declare(strict_types=1);

namespace YukiTFreeShippingNotice\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\TestDefaults;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoader;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPage;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Offcanvas\OffcanvasCartPageLoader;
use Shopware\Storefront\Page\Page;
use Symfony\Component\HttpFoundation\Request;
use YukiTFreeShippingNotice\Struct\FreeShippingProgressStruct;

/**
 * Loads the real storefront checkout pages with a real cart (DAL, cart
 * calculation, deliveries, shipping costs) and checks the page extension
 * added by the plugin's subscriber.
 */
class FreeShippingNoticeSubscriberTest extends TestCase
{
    use IntegrationTestBehaviour;

    private const CONFIG_PREFIX = 'YukiTFreeShippingNotice.config.';

    private const PRODUCT_PRICE = 30.0;

    private const SHIPPING_COSTS = 5.0;

    private SalesChannelContext $salesChannelContext;

    private string $shippingMethodId;

    protected function setUp(): void
    {
        $this->shippingMethodId = $this->createShippingMethod();
        $this->salesChannelContext = $this->createSalesChannelContext();
        $this->addProductToCart($this->createProduct());

        $this->setConfig([
            'freeShippingThreshold' => 100.0,
            'showInOffcanvas' => false,
            'showInCart' => false,
            'showInCheckout' => false,
            'excludedShippingMethodIds' => null,
            'excludedCustomerGroupIds' => null,
            'excludedCurrencyIds' => null,
        ]);
    }

    public function testCartPageShowsRemainingAmount(): void
    {
        $this->setConfig(['showInCart' => true]);

        $page = static::getContainer()->get(CheckoutCartPageLoader::class)
            ->load(new Request(), $this->salesChannelContext);

        static::assertEqualsWithDelta(
            self::SHIPPING_COSTS,
            $page->getCart()->getDeliveries()->getShippingCosts()->getTotalPriceAmount(),
            0.00001,
            'Test setup: the cart should have shipping costs',
        );

        $progress = $this->getProgress($page);
        static::assertNotNull($progress);
        static::assertEqualsWithDelta(100.0, $progress->getThreshold(), 0.00001);
        static::assertEqualsWithDelta(self::PRODUCT_PRICE, $progress->getCurrentValue(), 0.00001);
        static::assertEqualsWithDelta(100.0 - self::PRODUCT_PRICE, $progress->getRemaining(), 0.00001);
    }

    public function testCartPageHidesNoticeWhenDisabled(): void
    {
        $page = static::getContainer()->get(CheckoutCartPageLoader::class)
            ->load(new Request(), $this->salesChannelContext);

        static::assertNull($this->getProgress($page));
    }

    public function testCartPageHidesNoticeWhenThresholdIsReached(): void
    {
        $this->setConfig([
            'showInCart' => true,
            'freeShippingThreshold' => self::PRODUCT_PRICE,
        ]);

        $page = static::getContainer()->get(CheckoutCartPageLoader::class)
            ->load(new Request(), $this->salesChannelContext);

        static::assertNull($this->getProgress($page));
    }

    public function testCartPageHidesNoticeForExcludedShippingMethod(): void
    {
        $this->setConfig([
            'showInCart' => true,
            'excludedShippingMethodIds' => [$this->shippingMethodId],
        ]);

        $page = static::getContainer()->get(CheckoutCartPageLoader::class)
            ->load(new Request(), $this->salesChannelContext);

        static::assertNull($this->getProgress($page));
    }

    public function testOffcanvasCartShowsNoticeOnlyWhenEnabled(): void
    {
        $loader = static::getContainer()->get(OffcanvasCartPageLoader::class);

        static::assertNull($this->getProgress($loader->load(new Request(), $this->salesChannelContext)));

        $this->setConfig(['showInOffcanvas' => true]);

        static::assertNotNull($this->getProgress($loader->load(new Request(), $this->salesChannelContext)));
    }

    public function testConfirmPageShowsNoticeOnlyWhenEnabled(): void
    {
        // The confirm page loader requires a logged-in customer, so the event is dispatched directly.
        static::assertNull($this->getProgress($this->dispatchConfirmPageLoaded()));

        $this->setConfig(['showInCheckout' => true]);

        static::assertNotNull($this->getProgress($this->dispatchConfirmPageLoaded()));
    }

    private function dispatchConfirmPageLoaded(): CheckoutConfirmPage
    {
        $page = new CheckoutConfirmPage();
        $page->setCart($this->getCart());

        static::getContainer()->get('event_dispatcher')->dispatch(
            new CheckoutConfirmPageLoadedEvent($page, $this->salesChannelContext, new Request()),
        );

        return $page;
    }

    private function getProgress(Page $page): ?FreeShippingProgressStruct
    {
        $extension = $page->getExtension('freeShippingProgress');

        if ($extension === null) {
            return null;
        }

        static::assertInstanceOf(FreeShippingProgressStruct::class, $extension);

        return $extension;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function setConfig(array $values): void
    {
        $systemConfigService = static::getContainer()->get(SystemConfigService::class);

        foreach ($values as $name => $value) {
            $systemConfigService->set(self::CONFIG_PREFIX . $name, $value);
        }
    }

    private function createShippingMethod(): string
    {
        // Reuse availability rule and delivery time of a shipping method that is valid in the test sales channel
        $template = $this->getAvailableShippingMethod(TestDefaults::SALES_CHANNEL);
        $id = Uuid::randomHex();

        $this->getRepository('shipping_method.repository')->create([[
            'id' => $id,
            'name' => 'Free shipping notice test',
            'technicalName' => 'shipping_free_shipping_notice_test_' . $id,
            'active' => true,
            'availabilityRuleId' => $template->getAvailabilityRuleId(),
            'deliveryTimeId' => $template->getDeliveryTimeId(),
            'prices' => [[
                'calculation' => 1,
                'quantityStart' => 1,
                'currencyPrice' => [[
                    'currencyId' => Defaults::CURRENCY,
                    'gross' => self::SHIPPING_COSTS,
                    'net' => self::SHIPPING_COSTS,
                    'linked' => false,
                ]],
            ]],
            'salesChannels' => [['id' => TestDefaults::SALES_CHANNEL]],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function createProduct(): string
    {
        $id = Uuid::randomHex();

        $this->getRepository('product.repository')->create([[
            'id' => $id,
            'productNumber' => 'FSN-' . $id,
            'name' => 'Free shipping notice test product',
            'stock' => 10,
            'active' => true,
            'taxId' => $this->getValidTaxId(),
            'price' => [[
                'currencyId' => Defaults::CURRENCY,
                'gross' => self::PRODUCT_PRICE,
                'net' => self::PRODUCT_PRICE,
                'linked' => false,
            ]],
            'visibilities' => [[
                'salesChannelId' => TestDefaults::SALES_CHANNEL,
                'visibility' => 30,
            ]],
        ]], Context::createDefaultContext());

        return $id;
    }

    private function createSalesChannelContext(): SalesChannelContext
    {
        return static::getContainer()->get(SalesChannelContextFactory::class)->create(
            Uuid::randomHex(),
            TestDefaults::SALES_CHANNEL,
            [SalesChannelContextService::SHIPPING_METHOD_ID => $this->shippingMethodId],
        );
    }

    private function addProductToCart(string $productId): void
    {
        $lineItem = static::getContainer()->get(LineItemFactoryRegistry::class)->create([
            'type' => 'product',
            'referencedId' => $productId,
            'quantity' => 1,
        ], $this->salesChannelContext);

        static::getContainer()->get(CartService::class)
            ->add($this->getCart(), $lineItem, $this->salesChannelContext);
    }

    private function getCart(): Cart
    {
        return static::getContainer()->get(CartService::class)
            ->getCart($this->salesChannelContext->getToken(), $this->salesChannelContext);
    }

    /**
     * @return EntityRepository<\Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<\Shopware\Core\Framework\DataAbstractionLayer\Entity>>
     */
    private function getRepository(string $id): EntityRepository
    {
        $repository = static::getContainer()->get($id);
        static::assertInstanceOf(EntityRepository::class, $repository);

        return $repository;
    }
}
