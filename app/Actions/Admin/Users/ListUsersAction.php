<?php

namespace App\Actions\Admin\Users;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

final class ListUsersAction
{
    public function execute(array $input): LengthAwarePaginator
    {
        $staff = User::query()->select(['id', 'name', 'email', 'status'])->with('roles:id,name,alias_name');
        $search = trim($input['filter']['search'] ?? '');

        return QueryBuilder::for($staff, new Request($input))
            ->allowedFilters([
                AllowedFilter::exact('status'),
                AllowedFilter::exact('role', 'roles.id'),
                AllowedFilter::callback('search', function (Builder $query) use ($search): void {
                    if ($search === '') {
                        return;
                    }

                    $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $query->where(fn (Builder $fields) => $fields
                        ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]));
                }),
            ])
            ->orderByDesc('id')
            ->paginate((int) ($input['perPage'] ?? 20), page: (int) ($input['page'] ?? 1))
            ->appends($input);
    }
}
