<?php

namespace App\Presenter;

use App\Entity\Category;
use App\Repository\CategoryRepository;

/**
 * Builds the JSON shape of categories, including the number of published posts
 * in each (batched), the parent (for subcategories) and direct children.
 */
class CategoryPresenter
{
    public function __construct(
        private readonly CategoryRepository $categories,
    ) {
    }

    /**
     * @param list<Category> $categories
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $categories): array
    {
        $counts = $this->categories->publishedPostCounts();

        return array_map(
            fn (Category $c): array => $this->item($c, $counts),
            $categories,
        );
    }

    /**
     * A single category with its subcategories (each with post counts).
     *
     * @return array<string, mixed>
     */
    public function one(Category $category): array
    {
        $counts = $this->categories->publishedPostCounts();
        $data = $this->item($category, $counts);
        $data['children'] = array_map(
            fn (Category $c): array => $this->item($c, $counts),
            $category->getChildren()->toArray(),
        );

        return $data;
    }

    /**
     * @param array<int, int> $counts category id => post count
     *
     * @return array<string, mixed>
     */
    private function item(Category $category, array $counts): array
    {
        $parent = $category->getParent();

        return [
            'id' => $category->getId(),
            'name' => $category->getName(),
            'slug' => $category->getSlug(),
            'description' => $category->getDescription(),
            'postCount' => $counts[(int) $category->getId()] ?? 0,
            'parentId' => $parent?->getId(),
            'parent' => null === $parent ? null : [
                'id' => $parent->getId(),
                'name' => $parent->getName(),
                'slug' => $parent->getSlug(),
            ],
        ];
    }
}
