<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Services\Clients\ClientPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

final class ListClientsAction
{
    public function execute(array $input): LengthAwarePaginator
    {
        $search = trim($input['filter']['search'] ?? '');

        return QueryBuilder::for(Client::query()->select(['id', 'name', 'phone', 'email', 'status']), new Request($input))
            ->allowedFilters([
                AllowedFilter::exact('status'),
                AllowedFilter::callback('search', function (Builder $query) use ($search): void {
                    if ($search === '') {
                        return;
                    }

                    $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $phone = ClientPhone::searchFragment($search);
                    $query->where(function (Builder $fields) use ($pattern, $phone): void {
                        $fields->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);

                        if (preg_match('/^\+?[0-9]+$/D', $phone)) {
                            $fields->orWhere('phone', 'like', '%'.ltrim($phone, '+').'%');
                        }
                    });
                }),
            ])
            ->orderByDesc('id')
            ->paginate((int) ($input['perPage'] ?? 20), page: (int) ($input['page'] ?? 1))
            ->appends($input);
    }
}
