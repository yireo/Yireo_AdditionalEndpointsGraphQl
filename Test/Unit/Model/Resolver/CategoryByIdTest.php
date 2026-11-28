<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model\Resolver;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Framework\Api\AttributeInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CategoryById;

class CategoryByIdTest extends TestCase
{
    private CategoryRepositoryInterface&MockObject $categoryRepository;

    protected function setUp(): void
    {
        $this->categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
    }

    public function testResolve(): void
    {
        $category = $this->getCategory(true, '1/2/42');
        $category->method('getId')->willReturn('42');
        $category->method('getData')->willReturn(['name' => 'Foo', 'description' => 'Bar']);
        $category->method('getCustomAttributes')->willReturn([
            $this->getAttribute('description', 'Other'),
            $this->getAttribute('custom', 'Custom'),
        ]);
        $this->categoryRepository->expects($this->once())->method('get')->with(42, 3)->willReturn($category);

        $data = $this->resolve(['id' => 42]);

        $this->assertSame('42', $data['id']);
        $this->assertSame('Foo', $data['name']);
        $this->assertSame('Bar', $data['description']);
        $this->assertSame('Custom', $data['custom']);
        $this->assertSame($category, $data['model']);
    }

    /**
     * @dataProvider getInvalidArguments
     */
    public function testResolveWithInvalidId(array $args): void
    {
        $this->categoryRepository->expects($this->never())->method('get');

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Please supply a valid category ID');
        $this->resolve($args);
    }

    public static function getInvalidArguments(): array
    {
        return [
            'missing' => [[]],
            'zero' => [['id' => 0]],
            'negative' => [['id' => -5]],
        ];
    }

    public function testResolveWithUnknownCategory(): void
    {
        $this->categoryRepository->method('get')->willThrowException(new NoSuchEntityException(__('Foo')));

        $this->expectNotFound();
        $this->resolve(['id' => 42]);
    }

    /**
     * @dataProvider getUnavailableCategories
     */
    public function testResolveWithUnavailableCategory(bool $active, string $path): void
    {
        $this->categoryRepository->method('get')->willReturn($this->getCategory($active, $path));

        $this->expectNotFound();
        $this->resolve(['id' => 42]);
    }

    public static function getUnavailableCategories(): array
    {
        return [
            'inactive' => [false, '1/2/42'],
            'other root' => [true, '1/3/42'],
            'root id as substring' => [true, '1/20/42'],
            'tree root' => [true, '1'],
        ];
    }

    private function expectNotFound(): void
    {
        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('The requested category was not found');
    }

    private function getCategory(bool $active, string $path): Category&MockObject
    {
        $category = $this->createMock(Category::class);
        $category->method('getIsActive')->willReturn($active);
        $category->method('getPath')->willReturn($path);

        return $category;
    }

    private function getAttribute(string $code, string $value): AttributeInterface
    {
        $attribute = $this->createMock(AttributeInterface::class);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getValue')->willReturn($value);

        return $attribute;
    }

    private function resolve(array $args): array
    {
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn('3');
        $store->method('getRootCategoryId')->willReturn(2);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $resolver = new CategoryById($this->categoryRepository, $storeManager);

        return $resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }
}
