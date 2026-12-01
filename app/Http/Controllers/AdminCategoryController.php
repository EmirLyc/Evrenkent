<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use App\Support\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Platform Yönetimi › Kategoriler (12.10.2026 revizesi, Faz I3 — görsel 11.1): 3 seviyeli ağaç, üç
 * sütunlu yönetim (1. Temel → 2. Seviye → 3. Seviye) + seçili kategorinin detay kartı. Seçim URL'de
 * (?l1=&l2=&l3=, Turbo ile JS'siz). Silme yerine Pasife Al; gerçek silme yalnız hiçbir yayına ve alt
 * kategoriye bağlı olmayan kategoride.
 */
class AdminCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Category::class);

        $l1 = $this->pick($request->integer('l1'), 1, null);
        $l2 = $l1 ? $this->pick($request->integer('l2'), 2, $l1->id) : null;
        $l3 = $l2 ? $this->pick($request->integer('l3'), 3, $l2->id) : null;
        $selected = $l3 ?? $l2 ?? $l1;

        $columns = [
            1 => $this->column(Category::roots()),
            2 => $l1 ? $this->column(Category::where('parent_id', $l1->id)) : collect(),
            3 => $l2 ? $this->column(Category::where('parent_id', $l2->id)) : collect(),
        ];

        $detail = null;
        if ($selected) {
            $selected->load(['parent.parent', 'editor']);
            $ids = $selected->subtreeIds();
            $detail = [
                'books' => Book::books()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))->count(),
                'dictionaries' => Book::dictionaries()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))->count(),
                'articles' => \App\Models\Article::whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))->count(),
                'recent' => Book::whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids))->with('author')->latest('updated_at')->take(8)->get(),
                'siblingCount' => Category::where('parent_id', $selected->parent_id)->count(),
            ];
        }

        // Telefonda adım adım: seçili seviyenin bir altındaki sütun (3'te kalır) — geri bağlantısıyla.
        $step = min(3, ($selected?->level ?? 0) + 1);
        if ($l3) {
            $step = 3;
        }

        return view('panel.admin.kategoriler.index', [
            'columns' => $columns,
            'l1' => $l1, 'l2' => $l2, 'l3' => $l3,
            'selected' => $selected,
            'detail' => $detail,
            'step' => $step,
            'tab' => $request->query('sekme') === 'yayinlar' ? 'yayinlar' : 'genel',
            'rootCount' => Category::roots()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Category::class);

        $parent = $request->filled('parent') ? Category::findOrFail($request->integer('parent')) : null;
        abort_if($parent && ! $parent->canHaveChildren(), 404);

        return view('panel.admin.kategoriler.form', ['category' => null, 'parent' => $parent]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Category::class);

        $data = $request->validate($this->validationRules());
        $parent = isset($data['parent_id']) ? Category::findOrFail($data['parent_id']) : null;

        if ($parent && ! $parent->canHaveChildren()) {
            throw ValidationException::withMessages(['parent_id' => '3. seviyenin altına kategori eklenemez.']);
        }

        $category = Category::create([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Category::uniqueSlug($data['name']),
            'description' => $data['description'] ?? null,
            'parent_id' => $parent?->id,
            'level' => $parent ? $parent->level + 1 : 1,
            'position' => (int) Category::where('parent_id', $parent?->id)->max('position') + 1,
            'is_active' => true,
            'updated_by' => $request->user()->id,
        ]);

        AuditLog::record('platform', 'kategori_eklendi', 'Kategori eklendi', $category, $request->user(), ['ad' => $category->name, 'yol' => $category->path()]);

        return redirect()->to($this->treeUrl($category))->with('status', 'Kategori oluşturuldu.');
    }

    public function edit(Category $category): View
    {
        $this->authorize('update', $category);

        return view('panel.admin.kategoriler.form', ['category' => $category, 'parent' => $category->parent]);
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $data = $request->validate($this->validationRules($category));

        $category->update([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: $category->slug,
            'description' => $data['description'] ?? null,
            'updated_by' => $request->user()->id,
        ]);

        AuditLog::record('platform', 'kategori_guncellendi', 'Kategori güncellendi', $category, $request->user(), ['ad' => $category->name]);

        return redirect()->to($this->treeUrl($category))->with('status', 'Kategori güncellendi.');
    }

    /** Pasife Al / Aktif Et — silme yerine (görsel 11.1). Alt kategoriler seçimde zaten gizlenir. */
    public function toggle(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $category->update(['is_active' => ! $category->is_active, 'updated_by' => $request->user()->id]);

        AuditLog::record('platform', $category->is_active ? 'kategori_aktif' : 'kategori_pasif',
            $category->is_active ? 'Kategori aktif edildi' : 'Kategori pasife alındı', $category, $request->user(), ['ad' => $category->name]);

        return redirect()->to($this->treeUrl($category))->with('status', $category->is_active
            ? "\"{$category->name}\" yeniden aktif."
            : "\"{$category->name}\" pasife alındı: yeni yayın seçimlerinde görünmez, mevcut bağlar korunur.");
    }

    /** Sıra Numarası ▲▼ — kardeşler arasında bir adım yukarı / aşağı. */
    public function move(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $direction = $request->input('yon') === 'yukari' ? -1 : 1;
        $siblings = Category::where('parent_id', $category->parent_id)->ordered()->get()->values();
        $index = $siblings->search(fn (Category $c) => $c->id === $category->id);
        $target = $index + $direction;

        if ($target >= 0 && $target < $siblings->count()) {
            $ordered = $siblings->all();
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
            foreach ($ordered as $position => $sibling) {
                if ($sibling->position !== $position + 1) {
                    $sibling->forceFill(['position' => $position + 1])->saveQuietly();
                }
            }
            $category->forceFill(['updated_by' => $request->user()->id])->save();
        }

        return redirect()->to($this->treeUrl($category));
    }

    /** Gerçek silme yalnız boş kategoride (yayın ve alt kategori yok); aksi halde Pasife Al. */
    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        if ($category->children()->exists() || $category->books()->exists() || $category->articles()->exists()) {
            return back()->withErrors(['category' => "\"{$category->name}\" yayınlara ya da alt kategorilere bağlı; silinemez, pasife alabilirsiniz."]);
        }

        $parent = $category->parent;
        $category->delete();

        AuditLog::record('platform', 'kategori_silindi', 'Kategori silindi', null, $request->user(), ['ad' => $category->name]);

        return redirect()->to($parent ? $this->treeUrl($parent) : route('panel.adminpanel.kategoriler.index'))->with('status', 'Kategori silindi.');
    }

    private function pick(int $id, int $level, ?int $parentId): ?Category
    {
        if ($id <= 0) {
            return null;
        }

        return Category::whereKey($id)->where('level', $level)->where('parent_id', $parentId)->first();
    }

    /** Sütundaki kategoriler + alt kategori ve (3. seviyede) yayın sayısı. */
    private function column($query): Collection
    {
        return $query->ordered()->withCount(['children', 'books', 'articles'])->get();
    }

    /** Kategoriyi seçili gösteren ağaç adresi (?l1=&l2=&l3=). */
    private function treeUrl(Category $category): string
    {
        $chain = [];
        $node = $category;
        while ($node) {
            $chain[$node->level] = $node->id;
            $node = $node->parent_id ? Category::find($node->parent_id) : null;
        }
        ksort($chain);

        return route('panel.adminpanel.kategoriler.index', collect($chain)->mapWithKeys(fn ($id, $level) => ['l'.$level => $id])->all());
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function validationRules(?Category $category = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable', 'string', 'max:255', 'alpha_dash',
                Rule::unique('categories', 'slug')->ignore($category),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'parent_id' => $category ? ['prohibited'] : ['nullable', 'integer', 'exists:categories,id'],
        ];
    }
}
