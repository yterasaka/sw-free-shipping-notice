<?php declare(strict_types=1);

namespace YukiTFreeShippingNotice\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Offcanvas\OffcanvasCartPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use YukiTFreeShippingNotice\Service\FreeShippingProgressResolver;
use YukiTFreeShippingNotice\Subscriber\FreeShippingNoticeSubscriber;
use YukiTFreeShippingNotice\YukiTFreeShippingNotice;

/**
 * Detects compile-time breakage: removed/renamed core service ids,
 * constructor signature changes and event subscriber registration problems.
 */
class ServiceWiringTest extends TestCase
{
    use IntegrationTestBehaviour;

    public function testPluginIsActive(): void
    {
        /** @var array<string, mixed> $activePlugins */
        $activePlugins = static::getContainer()->getParameter('kernel.active_plugins');

        static::assertArrayHasKey(YukiTFreeShippingNotice::class, $activePlugins);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function pluginServiceProvider(): iterable
    {
        yield 'FreeShippingProgressResolver' => [FreeShippingProgressResolver::class];
        yield 'FreeShippingNoticeSubscriber' => [FreeShippingNoticeSubscriber::class];
    }

    /**
     * @param class-string $serviceId
     */
    #[DataProvider('pluginServiceProvider')]
    public function testPluginServiceCanBeInstantiated(string $serviceId): void
    {
        static::assertInstanceOf($serviceId, static::getContainer()->get($serviceId));
    }

    /**
     * Core services referenced by id in src/Resources/config/services.xml
     * and in the plugin bootstrap class.
     *
     * @return iterable<string, array{string, class-string}>
     */
    public static function coreServiceProvider(): iterable
    {
        yield 'SystemConfigService' => [SystemConfigService::class, SystemConfigService::class];
        yield 'snippet.repository' => ['snippet.repository', EntityRepository::class];
    }

    /**
     * @param class-string $expectedClass
     */
    #[DataProvider('coreServiceProvider')]
    public function testCoreServiceUsedByPluginExists(string $serviceId, string $expectedClass): void
    {
        $container = static::getContainer();

        static::assertTrue($container->has($serviceId), sprintf('Core service "%s" no longer exists', $serviceId));
        static::assertInstanceOf($expectedClass, $container->get($serviceId));
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function eventProvider(): iterable
    {
        yield 'offcanvas' => [OffcanvasCartPageLoadedEvent::class, 'onOffcanvasLoaded'];
        yield 'cart' => [CheckoutCartPageLoadedEvent::class, 'onCartLoaded'];
        yield 'confirm' => [CheckoutConfirmPageLoadedEvent::class, 'onConfirmLoaded'];
    }

    /**
     * @param class-string $eventClass
     */
    #[DataProvider('eventProvider')]
    public function testSubscriberIsRegisteredForEvent(string $eventClass, string $method): void
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');

        $registered = false;
        foreach ($dispatcher->getListeners($eventClass) as $listener) {
            if (\is_array($listener)
                && $listener[0] instanceof FreeShippingNoticeSubscriber
                && $listener[1] === $method
            ) {
                $registered = true;
                break;
            }
        }

        static::assertTrue($registered, sprintf('%s::%s is not registered for %s', FreeShippingNoticeSubscriber::class, $method, $eventClass));
    }
}
