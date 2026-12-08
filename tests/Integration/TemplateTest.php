<?php declare(strict_types=1);

namespace YukiTFreeShippingNotice\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Twig\TemplateFinder;
use Shopware\Core\Framework\Test\TestCaseBase\KernelTestBehaviour;
use Twig\Environment;

/**
 * Compiles the plugin templates with the installed Shopware Twig environment
 * (sw_extends, sw_include, trans, currency, sw_sanitize) and checks that the
 * storefront templates resolve to the plugin's overrides.
 *
 * Whether the overridden blocks still exist in core is checked statically by
 * bin/check-storefront-compat.php, because Twig silently ignores unknown blocks.
 */
class TemplateTest extends TestCase
{
    use KernelTestBehaviour;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pluginTemplateProvider(): iterable
    {
        yield 'notice' => ['@YukiTFreeShippingNotice/storefront/component/checkout/free-shipping-notice.html.twig'];
        yield 'offcanvas' => ['@YukiTFreeShippingNotice/storefront/component/checkout/offcanvas-cart.html.twig'];
        yield 'cart' => ['@YukiTFreeShippingNotice/storefront/page/checkout/cart/index.html.twig'];
        yield 'confirm' => ['@YukiTFreeShippingNotice/storefront/page/checkout/confirm/index.html.twig'];
    }

    #[DataProvider('pluginTemplateProvider')]
    public function testPluginTemplateCompiles(string $template): void
    {
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        $twig->load($template);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function overriddenTemplateProvider(): iterable
    {
        yield 'offcanvas' => ['storefront/component/checkout/offcanvas-cart.html.twig'];
        yield 'cart' => ['storefront/page/checkout/cart/index.html.twig'];
        yield 'confirm' => ['storefront/page/checkout/confirm/index.html.twig'];
    }

    #[DataProvider('overriddenTemplateProvider')]
    public function testStorefrontTemplateResolvesToPluginOverride(string $template): void
    {
        /** @var TemplateFinder $finder */
        $finder = static::getContainer()->get(TemplateFinder::class);

        static::assertSame(
            '@YukiTFreeShippingNotice/' . $template,
            $finder->find('@Storefront/' . $template),
        );
    }
}
