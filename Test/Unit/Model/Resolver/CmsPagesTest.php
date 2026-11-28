<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model\Resolver;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\Data\PageSearchResultsInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Widget\Model\Template\FilterEmulate;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsPages;

class CmsPagesTest extends TestCase
{
    public function testResolve(): void
    {
        $filters = [];
        $searchCriteria = $this->createMock(SearchCriteria::class);
        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilter')->willReturnCallback(
            function (string $field, mixed $value, string $condition = 'eq') use (&$filters, $searchCriteriaBuilder) {
                $filters[$field] = [$value, $condition];
                return $searchCriteriaBuilder;
            }
        );
        $searchCriteriaBuilder->expects($this->once())->method('setCurrentPage')->with(1)->willReturnSelf();
        $searchCriteriaBuilder->expects($this->once())->method('setPageSize')->with(20)->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($searchCriteria);

        $searchCriteriaBuilderFactory = $this->createMock(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        $searchResults = $this->createMock(PageSearchResultsInterface::class);
        $searchResults->method('getItems')->willReturn([$this->getPage()]);

        $pageRepository = $this->createMock(PageRepositoryInterface::class);
        $pageRepository->expects($this->once())->method('getList')->with($searchCriteria)->willReturn($searchResults);

        $widgetFilter = $this->createMock(FilterEmulate::class);
        $widgetFilter->expects($this->once())->method('filter')->with('Hello {{store url=""}}')
            ->willReturn('Hello http://example.com/');

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn('3');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $resolver = new CmsPages($pageRepository, $searchCriteriaBuilderFactory, $storeManager, $widgetFilter);
        $result = $resolver->resolve($this->createMock(Field::class), null, $this->createMock(ResolveInfo::class));

        $this->assertSame([
            'is_active' => [1, 'eq'],
            'store_id' => [[3, 0], 'in'],
        ], $filters);

        $this->assertSame([
            'items' => [
                [
                    'url_key' => 'about-us',
                    'title' => 'About us',
                    'content' => 'Hello http://example.com/',
                    'content_heading' => 'About',
                    'page_layout' => '1column',
                    'meta_title' => 'Meta title',
                    'meta_description' => 'Meta description',
                    'meta_keywords' => 'Meta keywords',
                    'page_id' => 7,
                    'identifier' => 'about-us',
                ],
            ],
        ], $result);
    }

    private function getPage(): PageInterface
    {
        $page = $this->createMock(PageInterface::class);
        $page->method('getId')->willReturn(7);
        $page->method('getIdentifier')->willReturn('about-us');
        $page->method('getTitle')->willReturn('About us');
        $page->method('getContent')->willReturn('Hello {{store url=""}}');
        $page->method('getContentHeading')->willReturn('About');
        $page->method('getPageLayout')->willReturn('1column');
        $page->method('getMetaTitle')->willReturn('Meta title');
        $page->method('getMetaDescription')->willReturn('Meta description');
        $page->method('getMetaKeywords')->willReturn('Meta keywords');

        return $page;
    }
}
