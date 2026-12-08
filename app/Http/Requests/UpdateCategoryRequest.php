<?php

namespace App\Http\Requests;

use App\Models\Category;

class UpdateCategoryRequest extends StoreCategoryRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $categoryId = $category instanceof Category ? $category->id : (is_numeric($category) ? (int) $category : null);

        return $this->buildCategoryRules($categoryId);
    }
}
