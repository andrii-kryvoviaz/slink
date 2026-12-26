<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\Filter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Media\Domain\Enum\Sort;

final class ImageListFilterTest extends TestCase {
    #[Test]
    public function itCreatesWithCustomValues(): void {
        $filter = new ImageListFilter(
            limit: 20,
            orderBy: Sort::Name,
            order: 'asc',
            userId: 'user-123',
            uuids: ['uuid1', 'uuid2'],
            searchTerm: 'sunset',
            searchBy: 'description',
            cursor: 'cursor-token'
        );

        $this->assertEquals(20, $filter->getLimit());
        $this->assertEquals(Sort::Name, $filter->getOrderBy());
        $this->assertEquals('asc', $filter->getOrder());
        $this->assertEquals('user-123', $filter->getUserId());
        $this->assertEquals(['uuid1', 'uuid2'], $filter->getUuids());
        $this->assertEquals('sunset', $filter->getSearchTerm());
        $this->assertEquals('description', $filter->getSearchBy());
        $this->assertEquals('cursor-token', $filter->getCursor());
    }
}
