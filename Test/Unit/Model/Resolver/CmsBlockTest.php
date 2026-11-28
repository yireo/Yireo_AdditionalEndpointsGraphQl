<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model\Resolver;

use Magento\CmsGraphQl\Model\Resolver\DataProvider\Block as BlockDataProvider;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsBlock;

class CmsBlockTest extends TestCase
{
    private BlockDataProvider&MockObject $blockDataProvider;

    protected function setUp(): void
    {
        $this->blockDataProvider = $this->createMock(BlockDataProvider::class);
    }

    public function testResolveTrimsIdentifier(): void
    {
        $this->blockDataProvider->expects($this->once())->method('getBlockByIdentifier')
            ->with('footer', 3)->willReturn(['identifier' => 'footer']);

        $this->assertSame(['identifier' => 'footer'], $this->resolve(['identifier' => " footer\t"]));
    }

    /**
     * @dataProvider getInvalidArguments
     */
    public function testResolveWithEmptyIdentifier(array $args): void
    {
        $this->blockDataProvider->expects($this->never())->method('getBlockByIdentifier');

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Please supply a CMS Block identifier');
        $this->resolve($args);
    }

    public static function getInvalidArguments(): array
    {
        return [
            'missing' => [[]],
            'empty' => [['identifier' => '']],
            'whitespace' => [['identifier' => "  \n"]],
        ];
    }

    public function testResolveWithUnknownBlockDoesNotReflectInput(): void
    {
        $this->blockDataProvider->method('getBlockByIdentifier')
            ->willThrowException(new NoSuchEntityException(__('The CMS block with "<b>foo</b>" ID doesn\'t exist.')));

        try {
            $this->resolve(['identifier' => '<b>foo</b>']);
            $this->fail('Expected exception was not thrown');
        } catch (GraphQlNoSuchEntityException $exception) {
            $this->assertSame('The requested CMS block was not found', $exception->getMessage());
        }
    }

    private function resolve(array $args): array
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn('3');

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $resolver = new CmsBlock($this->blockDataProvider, $storeManager);

        return $resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }
}
