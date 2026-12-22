<?php

namespace App\Services;

use App\Entity\TopCategory;
use App\Repository\TopCategoryRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Gives each top category one of the category-color-* classes of main.css.
 *
 * The color comes from the id, so it stays the same when a category is renamed.
 * Two categories only share a color once every color is taken.
 */
class CategoryColors implements ResetInterface
{
    public const COLOR_COUNT = 12;

    /**
     * @var array<string, int>|null
     */
    private ?array $colors = null;

    public function __construct(private readonly TopCategoryRepository $topCategoryRepository)
    {
    }

    public function getColor(TopCategory $topCategory): int
    {
        $this->colors ??= $this->assignColors(array_map(
            fn (TopCategory $topCategory) => (string) $topCategory->getId(),
            $this->topCategoryRepository->findAll()
        ));

        return $this->colors[(string) $topCategory->getId()] ?? 0;
    }

    /**
     * @param string[] $ids
     *
     * @return array<string, int>
     */
    public function assignColors(array $ids): array
    {
        sort($ids);
        $colors = [];
        $free = range(0, self::COLOR_COUNT - 1);

        foreach ($ids as $id) {
            $color = crc32($id) % self::COLOR_COUNT;

            while (!in_array($color, $free, true)) {
                $color = ($color + 1) % self::COLOR_COUNT;
            }

            $colors[$id] = $color;
            $free = array_diff($free, [$color]) ?: range(0, self::COLOR_COUNT - 1);
        }

        return $colors;
    }

    public function reset(): void
    {
        $this->colors = null;
    }
}
