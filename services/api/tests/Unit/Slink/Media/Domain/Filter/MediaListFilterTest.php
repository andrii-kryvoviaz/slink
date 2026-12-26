<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Filter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\Sort;
use Slink\Media\Domain\Filter\MediaListFilter;

final class MediaListFilterTest extends TestCase {
    #[Test]
    public function itCreatesWithCustomValues(): void {
        $filter = new MediaListFilter(
            limit: 20,
            orderBy: Sort::Name,
            order: 'asc',
            userId: 'user-123',
            searchTerm: 'sunset',
            searchBy: 'description',
            cursor: 'cursor-token'
        );

        $this->assertEquals(20, $filter->getLimit());
        $this->assertEquals(Sort::Name, $filter->getOrderBy());
        $this->assertEquals('asc', $filter->getOrder());
        $this->assertEquals('user-123', $filter->getUserId());
        $this->assertEquals('sunset', $filter->getSearchTerm());
        $this->assertEquals('description', $filter->getSearchBy());
        $this->assertEquals('cursor-token', $filter->getCursor());
    }
}
