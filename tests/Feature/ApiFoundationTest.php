<?php

namespace Tests\Feature;

use App\Helpers\ApiResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class ApiFoundationTest extends TestCase
{
    public function test_health_check_has_a_stable_public_response(): void
    {
        $this->get('/api/health')->assertOk()->assertExactJson([
            'success' => true, 'message' => __('api.healthy'), 'data' => null,
        ]);
    }

    public function test_missing_routes_return_json_even_without_an_accept_header(): void
    {
        $this->get('/api/unknown')->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => __('api.errors.404'), 'errors' => []]);
    }

    public function test_server_errors_never_publish_exception_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test/failure', fn () => throw new RuntimeException('Internal detail'));

        $this->getJson('/api/test/failure')->assertInternalServerError()
            ->assertJsonPath('message', __('api.errors.500'))
            ->assertDontSee('Internal detail')
            ->assertJsonMissingPath('trace');
    }

    public function test_paginated_resources_keep_public_fields_links_and_camel_case_metadata(): void
    {
        Route::get('/api/test/products', function () {
            $product = ['id' => 9, 'productName' => 'Linen'];
            $page = new LengthAwarePaginator([$product], 3, 1, 2, ['path' => '/api/test/products']);

            return ApiResponse::success(JsonResource::collection($page));
        });

        $this->getJson('/api/test/products')->assertOk()
            ->assertJsonPath('data.0.productName', 'Linen')
            ->assertJsonMissingPath('data.data')
            ->assertJsonMissingPath('meta.current_page')
            ->assertJsonPath('meta.currentPage', 2)
            ->assertJsonPath('meta.perPage', 1)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('links.prev', '/api/test/products?page=1')
            ->assertJsonPath('links.next', '/api/test/products?page=3');
    }
}
