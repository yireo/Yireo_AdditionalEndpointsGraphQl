<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model\Resolver;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\ProductDataProvider;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\ProductBySku;

class ProductBySkuTest extends TestCase
{
    private ProductRepositoryInterface&MockObject $productRepository;
    private ProductDataProvider&MockObject $productDataProvider;

    protected function setUp(): void
    {
        $this->productRepository = $this->createMock(ProductRepositoryInterface::class);
        $this->productDataProvider = $this->createMock(ProductDataProvider::class);
        $this->productDataProvider->method('getStoreId')->willReturn(2);
    }

    public function testResolveTrimsSku(): void
    {
        $product = $this->createMock(ProductInterface::class);
        $this->productRepository->expects($this->once())->method('get')
            ->with('foo', false, 2)->willReturn($product);
        $this->productDataProvider->expects($this->once())->method('getData')
            ->with($product)->willReturn(['sku' => 'foo']);

        $this->assertSame(['sku' => 'foo'], $this->resolve(['sku' => " foo\n"]));
    }

    /**
     * @dataProvider getInvalidArguments
     */
    public function testResolveWithEmptySku(array $args): void
    {
        $this->productRepository->expects($this->never())->method('get');

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Please supply a product SKU');
        $this->resolve($args);
    }

    public static function getInvalidArguments(): array
    {
        return [
            'missing' => [[]],
            'empty' => [['sku' => '']],
            'whitespace' => [['sku' => " \t\n"]],
        ];
    }

    public function testResolveWithUnknownProduct(): void
    {
        $this->productRepository->method('get')->willThrowException(new NoSuchEntityException(__('Foo bar')));

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('The requested product was not found');
        $this->resolve(['sku' => 'bar']);
    }

    private function resolve(array $args): array
    {
        $resolver = new ProductBySku($this->productRepository, $this->productDataProvider);

        return $resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }
}
