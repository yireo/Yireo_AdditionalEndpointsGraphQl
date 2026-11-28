<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Widget\Model\ResourceModel\Widget\Instance as WidgetInstanceResourceModel;
use Magento\Widget\Model\Widget;
use Magento\Widget\Model\Widget\Instance as WidgetInstanceModel;
use Magento\Widget\Model\Widget\InstanceFactory as WidgetInstanceModelFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsWidget;

class CmsWidgetTest extends TestCase
{
    private const WIDGET_TYPE = 'Magento\Cms\Block\Widget\Block';

    private WidgetInstanceModel&MockObject $widgetInstance;
    private LayoutInterface&MockObject $layout;
    private DesignInterface&MockObject $design;
    private ThemeProviderInterface&MockObject $themeProvider;

    protected function setUp(): void
    {
        $this->widgetInstance = $this->getWidgetInstance(5, self::WIDGET_TYPE, [0], 4, [
            'block_id' => 12,
            'title' => 'Foo',
            'secret' => 'bar',
            'conditions' => ['foo' => 'bar'],
        ]);
        $this->layout = $this->createMock(LayoutInterface::class);
        $this->design = $this->createMock(DesignInterface::class);
        $this->design->method('getConfigurationDesignTheme')->with('frontend', ['store' => 1])->willReturn('4');
        $this->themeProvider = $this->createMock(ThemeProviderInterface::class);
    }

    public function testResolveReturnsHtmlAndAllowedParameters(): void
    {
        $this->layout->expects($this->once())->method('createBlock')
            ->with(self::WIDGET_TYPE, '', ['data' => $this->widgetInstance->getWidgetParameters()])
            ->willReturn($this->getBlock('<p>Hello</p>', null));

        $result = $this->resolve(['id' => 5]);

        $this->assertSame([
            'id' => 5,
            'title' => 'Test widget',
            'html' => '<p>Hello</p>',
            'parameters' => [
                ['name' => 'block_id', 'value' => '12'],
                ['name' => 'title', 'value' => 'Foo'],
            ],
        ], $result);
    }

    public function testResolvePrefersTextOfBlock(): void
    {
        $this->layout->method('createBlock')->willReturn($this->getBlock('<p>Html</p>', 'Text'));

        $this->assertSame('Text', $this->resolve(['id' => 5])['html']);
    }

    public function testResolveWithCustomAllowedParameters(): void
    {
        $this->layout->method('createBlock')->willReturn($this->getBlock('', null));

        $result = $this->resolve(['id' => 5], ['secret', 'conditions']);
        $this->assertSame([['name' => 'secret', 'value' => 'bar']], $result['parameters']);
    }

    public function testResolveWithThemePath(): void
    {
        $this->design = $this->createMock(DesignInterface::class);
        $this->design->method('getConfigurationDesignTheme')->willReturn('Magento/luma');
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getId')->willReturn('4');
        $this->themeProvider->expects($this->once())->method('getThemeByFullPath')
            ->with('frontend/Magento/luma')->willReturn($theme);
        $this->layout->method('createBlock')->willReturn($this->getBlock('Hello', null));

        $this->assertSame('Hello', $this->resolve(['id' => 5])['html']);
    }

    public function testResolveWithWidgetOfCurrentStore(): void
    {
        $this->widgetInstance = $this->getWidgetInstance(5, self::WIDGET_TYPE, ['2', '1'], 4, []);
        $this->layout->method('createBlock')->willReturn($this->getBlock('Hello', null));

        $this->assertSame('Hello', $this->resolve(['id' => 5])['html']);
    }

    /**
     * @dataProvider getInvalidArguments
     */
    public function testResolveWithInvalidId(array $args): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Please supply a valid CMS Widget ID');
        $this->resolve($args);
    }

    public static function getInvalidArguments(): array
    {
        return [
            'missing' => [[]],
            'zero' => [['id' => 0]],
            'negative' => [['id' => -1]],
        ];
    }

    /**
     * @dataProvider getUnavailableWidgets
     */
    public function testResolveWithUnavailableWidget(?int $id, string $type, array $storeIds, int $themeId): void
    {
        $this->widgetInstance = $this->getWidgetInstance($id, $type, $storeIds, $themeId, []);
        $this->layout->expects($this->never())->method('createBlock');

        $this->expectNotFound();
        $this->resolve(['id' => 5]);
    }

    public static function getUnavailableWidgets(): array
    {
        return [
            'unknown' => [null, self::WIDGET_TYPE, [0], 4],
            'undeclared type' => [5, 'Magento\Framework\DataObject', [0], 4],
            'other store' => [5, self::WIDGET_TYPE, [2], 4],
            'no store' => [5, self::WIDGET_TYPE, [], 4],
            'other theme' => [5, self::WIDGET_TYPE, [0], 3],
        ];
    }

    public function testResolveWithoutBlock(): void
    {
        $this->layout->method('createBlock')->willReturn(false);

        $this->expectNotFound();
        $this->resolve(['id' => 5]);
    }

    private function expectNotFound(): void
    {
        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('The requested CMS widget was not found');
    }

    private function getWidgetInstance(
        ?int $id,
        string $type,
        array $storeIds,
        int $themeId,
        array $parameters
    ): WidgetInstanceModel&MockObject {
        $widgetInstance = $this->getMockBuilder(WidgetInstanceModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getType', 'getStoreIds', 'getWidgetParameters'])
            ->getMock();
        $widgetInstance->method('getId')->willReturn($id);
        $widgetInstance->method('getType')->willReturn($type);
        $widgetInstance->method('getStoreIds')->willReturn($storeIds);
        $widgetInstance->method('getWidgetParameters')->willReturn($parameters);
        $widgetInstance->setData(['theme_id' => (string)$themeId, 'title' => 'Test widget']);

        return $widgetInstance;
    }

    private function getBlock(string $html, ?string $text): BlockInterface
    {
        $block = $this->createMock(AbstractBlock::class);
        $block->method('toHtml')->willReturn($html);
        $block->method('getData')->with('text')->willReturn($text);

        return $block;
    }

    private function resolve(array $args, ?array $allowedParameters = null): array
    {
        $widgetInstanceResourceModel = $this->createMock(WidgetInstanceResourceModel::class);
        $widgetInstanceResourceModel->method('load')->with($this->widgetInstance, $args['id'] ?? 0);

        $widgetInstanceModelFactory = $this->createMock(WidgetInstanceModelFactory::class);
        $widgetInstanceModelFactory->method('create')->willReturn($this->widgetInstance);

        $widget = $this->createMock(Widget::class);
        $widget->method('getWidgets')->willReturn([
            'cms_static_block' => ['@' => ['type' => self::WIDGET_TYPE]],
            'invalid' => ['@' => []],
        ]);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn('1');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $arguments = [
            $widgetInstanceResourceModel,
            $widgetInstanceModelFactory,
            $widget,
            $this->layout,
            $storeManager,
            $this->design,
            $this->themeProvider,
        ];

        if ($allowedParameters !== null) {
            $arguments[] = $allowedParameters;
        }

        $resolver = new CmsWidget(...$arguments);

        return $resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }
}
