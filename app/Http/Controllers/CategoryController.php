<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = $this->safeQueryString($request, 'search');
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $categories = Category::query()
            ->withCount('products')
            ->when($search !== '', function ($query) use ($escapedSearch): void {
                $query->where('name', 'ilike', "%{$escapedSearch}%");
            })
            ->orderBy('name')
            ->paginate(15)
            ->appends(array_filter([
                'search' => $search !== '' ? $search : null,
            ], fn ($value): bool => $value !== null));

        return view('categories.index', [
            'categories' => $categories,
            'search' => $search,
            'totalCategories' => Category::query()->count(),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        try {
            $category = DB::transaction(function () use ($request): Category {
                $created = Category::create($request->validated());

                ActivityLogger::log(
                    $request->user(),
                    'category_created',
                    "Menambahkan kategori produk {$created->name}."
                );

                return $created;
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if ($exception instanceof UniqueConstraintViolationException || $sqlState === '23505') {
                throw ValidationException::withMessages([
                    'name' => 'Nama kategori sudah digunakan.',
                ]);
            }

            throw $exception;
        }

        return redirect()
            ->route('categories.index')
            ->with('success', "Kategori \"{$category->name}\" berhasil ditambahkan.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        try {
            $updatedName = DB::transaction(function () use ($request, $category): string {
                $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
                $locked->update($request->validated());

                ActivityLogger::log(
                    $request->user(),
                    'category_updated',
                    "Memperbarui kategori produk {$locked->name}."
                );

                return $locked->name;
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if ($exception instanceof UniqueConstraintViolationException || $sqlState === '23505') {
                throw ValidationException::withMessages([
                    'name' => 'Nama kategori sudah digunakan.',
                ]);
            }

            throw $exception;
        }

        return redirect()
            ->route('categories.index')
            ->with('success', "Kategori \"{$updatedName}\" berhasil diperbarui.");
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $categoryName = $category->name;

        try {
            $deleted = DB::transaction(function () use ($request, $category, &$categoryName): bool {
                $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
                $categoryName = $locked->name;

                if ($locked->products()->exists()) {
                    return false;
                }

                $locked->delete();

                ActivityLogger::log(
                    $request->user(),
                    'category_deleted',
                    "Menghapus kategori produk {$categoryName}."
                );

                return true;
            });
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if ($sqlState === '23503') {
                return redirect()
                    ->route('categories.index')
                    ->with('error', "Kategori \"{$categoryName}\" tidak dapat dihapus karena masih memiliki produk.");
            }

            throw $exception;
        }

        if (! $deleted) {
            return redirect()
                ->route('categories.index')
                ->with('error', "Kategori \"{$categoryName}\" tidak dapat dihapus karena masih memiliki produk.");
        }

        return redirect()
            ->route('categories.index')
            ->with('success', "Kategori \"{$categoryName}\" berhasil dihapus.");
    }

    private function safeQueryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }
}
