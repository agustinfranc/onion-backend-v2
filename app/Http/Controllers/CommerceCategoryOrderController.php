<?php

namespace App\Http\Controllers;

use App\Models\Commerce;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommerceCategoryOrderController extends Controller
{
    /**
     * Return the commerce's active categories (rubros) and subcategories (subrubros)
     * in their exact storefront display order, with product counts and display flags.
     */
    public function index(Commerce $commerce)
    {
        return response()->json([
            'commerce_id' => $commerce->id,
            'commerce_name' => $commerce->name,
            'rubros' => $this->loadOrderedCategories($commerce),
        ]);
    }

    /**
     * Atomically persist per-commerce category (commerce_rubro.sort, highlighted)
     * and subcategory (commerce_subrubro.sort, slideable, is_general) settings.
     */
    public function update(Request $request, Commerce $commerce)
    {
        $validated = $request->validate([
            'rubros' => ['required', 'array'],
            'rubros.*.id' => ['required', 'integer', 'distinct'],
            'rubros.*.sort' => ['required', 'integer', 'min:0', 'max:32000'],
            'rubros.*.highlighted' => ['sometimes', 'boolean'],
            'rubros.*.subrubros' => ['sometimes', 'array'],
            'rubros.*.subrubros.*.id' => ['required', 'integer', 'distinct'],
            'rubros.*.subrubros.*.sort' => ['required', 'integer', 'min:0', 'max:32000'],
            'rubros.*.subrubros.*.slideable' => ['sometimes', 'boolean'],
            'rubros.*.subrubros.*.is_general' => ['sometimes', 'boolean'],
        ]);

        // Restrict updates strictly to rubros & subrubros attached to THIS commerce
        $ownedRubroIds = DB::table('commerce_rubro')
            ->where('commerce_id', $commerce->id)
            ->pluck('rubro_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $ownedSubrubroIds = DB::table('commerce_subrubro')
            ->where('commerce_id', $commerce->id)
            ->pluck('subrubro_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        DB::transaction(function () use ($commerce, $validated, $ownedRubroIds, $ownedSubrubroIds) {
            foreach ($validated['rubros'] as $rubroInput) {
                $rubroId = (int) $rubroInput['id'];
                if ($ownedRubroIds->has($rubroId)) {
                    $rubroUpdate = ['sort' => (int) $rubroInput['sort']];
                    if (array_key_exists('highlighted', $rubroInput)) {
                        $rubroUpdate['highlighted'] = (bool) $rubroInput['highlighted'];
                    }

                    DB::table('commerce_rubro')
                        ->where('commerce_id', $commerce->id)
                        ->where('rubro_id', $rubroId)
                        ->update($rubroUpdate);
                }

                foreach ($rubroInput['subrubros'] ?? [] as $subInput) {
                    $subrubroId = (int) $subInput['id'];
                    if ($ownedSubrubroIds->has($subrubroId)) {
                        $subUpdate = ['sort' => (int) $subInput['sort']];
                        if (array_key_exists('slideable', $subInput)) {
                            $subUpdate['slideable'] = (bool) $subInput['slideable'];
                        }
                        if (array_key_exists('is_general', $subInput)) {
                            $subUpdate['is_general'] = (bool) $subInput['is_general'];
                        }

                        DB::table('commerce_subrubro')
                            ->where('commerce_id', $commerce->id)
                            ->where('subrubro_id', $subrubroId)
                            ->update($subUpdate);
                    }
                }
            }
        });

        return response()->json([
            'commerce_id' => $commerce->id,
            'commerce_name' => $commerce->name,
            'rubros' => $this->loadOrderedCategories($commerce),
        ]);
    }

    private function loadOrderedCategories(Commerce $commerce): array
    {
        $rubros = $commerce->rubros()
            ->select(['rubros.id', 'rubros.name', 'rubros.link_name'])
            ->with(['subrubros' => function (HasMany $query) use ($commerce) {
                $query
                    ->leftJoin('commerce_subrubro as cs_order', function ($join) use ($commerce) {
                        $join->on('cs_order.subrubro_id', '=', 'subrubros.id')
                            ->where('cs_order.commerce_id', '=', $commerce->id);
                    })
                    ->select([
                        'subrubros.id',
                        'subrubros.rubro_id',
                        'subrubros.name',
                        'subrubros.link_name',
                        DB::raw('COALESCE(cs_order.is_general, subrubros.is_general) as effective_is_general'),
                        DB::raw('COALESCE(cs_order.sort, subrubros.sort) as effective_sort'),
                    ])
                    ->withCount(['products' => function (Builder $productQuery) use ($commerce) {
                        $productQuery->where('commerce_id', $commerce->id);
                    }])
                    ->with(['commerces' => function (BelongsToMany $cQuery) use ($commerce) {
                        $cQuery->where('commerces.id', $commerce->id);
                    }])
                    ->whereHas('commerces', function (Builder $cQuery) use ($commerce) {
                        $cQuery->where('commerce_id', $commerce->id);
                    })
                    ->whereHas('products', function (Builder $productQuery) use ($commerce) {
                        $productQuery->where('commerce_id', $commerce->id);
                    })
                    ->orderByRaw('COALESCE(cs_order.sort, subrubros.sort) ASC, subrubros.id ASC');
            }])
            ->whereHas('subrubros', function (Builder $subQuery) use ($commerce) {
                $subQuery
                    ->whereHas('commerces', function (Builder $cQuery) use ($commerce) {
                        $cQuery->where('commerce_id', $commerce->id);
                    })
                    ->whereHas('products', function (Builder $productQuery) use ($commerce) {
                        $productQuery->where('commerce_id', $commerce->id);
                    });
            })
            ->where('commerce_rubro.commerce_id', $commerce->id)
            ->orderBy('commerce_rubro.sort')
            ->orderBy('rubros.id')
            ->get();

        return $rubros->map(function ($rubro) {
            $subrubros = $rubro->subrubros->values()->map(function ($subrubro, $index) {
                $pivot = $subrubro->commerces->first()?->pivot;

                return [
                    'id' => (int) $subrubro->id,
                    'rubro_id' => (int) $subrubro->rubro_id,
                    'name' => $subrubro->name,
                    'link_name' => $subrubro->link_name,
                    'is_general' => (bool) $subrubro->effective_is_general,
                    'sort' => $pivot && $pivot->sort !== null ? (int) $pivot->sort : (int) $subrubro->effective_sort,
                    'slideable' => (bool) ($pivot->slideable ?? false),
                    'products_count' => (int) $subrubro->products_count,
                    'position' => $index,
                ];
            });

            return [
                'id' => (int) $rubro->id,
                'name' => $rubro->name,
                'link_name' => $rubro->link_name,
                'sort' => (int) ($rubro->pivot->sort ?? 0),
                'highlighted' => (bool) ($rubro->pivot->highlighted ?? false),
                'products_count' => $subrubros->sum('products_count'),
                'subrubros' => $subrubros->all(),
            ];
        })->values()->all();
    }
}
