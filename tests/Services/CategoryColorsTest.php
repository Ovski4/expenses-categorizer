<?php

namespace App\Tests\Services;

use App\Repository\TopCategoryRepository;
use App\Services\CategoryColors;
use PHPUnit\Framework\TestCase;

class CategoryColorsTest extends TestCase
{
    private CategoryColors $categoryColors;

    protected function setUp(): void
    {
        $this->categoryColors = new CategoryColors($this->createStub(TopCategoryRepository::class));
    }

    public function testColorsAreUniqueWhileThereAreEnoughOfThem(): void
    {
        $ids = array_map(fn (int $i) => 'category-'.$i, range(1, CategoryColors::COLOR_COUNT));

        $this->assertCount(CategoryColors::COLOR_COUNT, array_unique($this->categoryColors->assignColors($ids)));
    }

    public function testColorsAreReusedWhenThereAreTooManyCategories(): void
    {
        $ids = array_map(fn (int $i) => 'category-'.$i, range(1, 2 * CategoryColors::COLOR_COUNT));
        $usages = array_count_values($this->categoryColors->assignColors($ids));

        $this->assertSame([2], array_values(array_unique($usages)));
    }

    public function testColorsDoNotDependOnTheOrder(): void
    {
        $this->assertSame(
            $this->categoryColors->assignColors(['a', 'b', 'c']),
            $this->categoryColors->assignColors(['c', 'a', 'b'])
        );
    }
}
