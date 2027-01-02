<?php

namespace App\Repositories;

use App\Models\Commerce;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommerceRepository
{
    public function getByName(array $input, string $commerceName): Commerce
    {
        $commerce = Commerce::whereName($commerceName)->first();

        if (!$commerce) abort(404, 'No commerce found');

        if (isset($input['simplified']) && $input['simplified']) {
            return $commerce;
        }

        return $commerce->load(['branches.commerce_branch_order_time_options', 'currency', 'rubros' => function (BelongsToMany $query) use ($commerce) {
            return $query->select(['rubros.id', 'rubros.name', 'rubros.link_name'])
                ->with(['subrubros' => function (HasMany $query) use ($commerce) {
                    return $query
                        ->leftJoin('commerce_subrubro as cs_order', function ($join) use ($commerce) {
                            $join->on('cs_order.subrubro_id', '=', 'subrubros.id')
                                ->where('cs_order.commerce_id', '=', $commerce->id);
                        })
                        ->select([
                            'subrubros.id',
                            'subrubros.rubro_id',
                            'subrubros.name',
                            'subrubros.link_name',
                            DB::raw('COALESCE(cs_order.is_general, subrubros.is_general) as is_general'),
                        ])
                        ->with(['products' => function (HasMany $query) use ($commerce) {
                            return $query
                                ->select(['id', 'name', 'description', 'price', 'avatar', 'avatar_dirname', 'disabled', 'commerce_id', 'subrubro_id'])
                                ->with(['product_hashtags', 'product_prices'])->where('commerce_id', $commerce->id)
                                ->orderBy('code');   // me trae los productos solo de ese comercio
                        }, 'commerces' => function (BelongsToMany $query) use ($commerce) {
                            return $query->where('commerces.id', $commerce->id);   // me trae la tabla pivot de commerces_subrubros
                        }])
                        ->whereHas('commerces', function (Builder $query) use ($commerce) {
                            return $query->where('commerce_id', $commerce->id);   // me trae los subrubros solo de ese comercio
                        })
                        ->whereHas('products', function (Builder $query) use ($commerce) {
                            return $query->where('commerce_id', $commerce->id);
                        })
                        ->orderByRaw('COALESCE(cs_order.sort, subrubros.sort) ASC, subrubros.id ASC');
                }])
                ->whereHas('subrubros', function (Builder $query) use ($commerce) {
                    return $query->whereHas('commerces', function (Builder $query) use ($commerce) {
                        return $query->where('commerce_id', $commerce->id);   // me trae los subrubros solo de ese comercio
                    })
                        ->whereHas('products', function (Builder $query) use ($commerce) {
                            return $query->where('commerce_id', $commerce->id);
                        });
                })
                ->where('commerce_rubro.commerce_id', $commerce->id)
                ->orderBy('commerce_rubro.sort')
                ->orderBy('rubros.id');
        }]);
    }

    public function getAll(array $input, $user = null): Collection
    {
        if ($user) {
            return Commerce::ofUser($user)->get();
        }

        return Commerce::all();
    }

    public function getOne(Commerce $commerce, $user = null): Commerce
    {
        if (!$user) {
            return $commerce;
        }

        if (!$user->admin && !$commerce->users->contains($user->id)) {
            abort(404, 'No commerce found for authenticated user');
        }

        return $commerce->load('currency');
    }

    public function save($input, $user): Commerce
    {
        $commerce = new Commerce();

        $input['name'] = Str::slug($input['fullname']);

        $commerce->currency()->associate(isset($input['currency']['id']) ? $input['currency']['id'] : $input['currency_id']);
        $commerce->fill($input);

        $commerce->saveOrFail();

        $commerce->users()->syncWithoutDetaching($user->id);

        return $commerce->load('users');
    }

    public function update(array $input, Commerce $commerce): Commerce
    {
        $commerce->fill($input);

        $commerce->save();

        return $commerce;
    }
}
