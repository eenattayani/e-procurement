<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use App\Support\Modules\Module;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Daftar dan rincian satu jenis data. Turunannya hanya menyatakan field, saringan, dan batas datanya, dan OpenApi membaca
 * pernyataan yang sama.
 */
abstract class ReadController
{
    public const int PER_PAGE = 25;

    public const int MAX_PER_PAGE = 100;

    abstract public static function scope(): ApiScope;

    /** Nama skema OpenAPI, misalnya PurchaseOrder. */
    abstract public static function name(): string;

    abstract public static function label(): string;

    /** @return array<string, Field> Ada di daftar dan rincian */
    abstract public static function fields(): array;

    /** @return array<string, Field> Hanya ada di rincian */
    public static function detailFields(): array
    {
        return [];
    }

    /** @return array<string, Filter> */
    abstract public static function filters(): array;

    /** @return Builder<covariant Model> Data yang boleh dilihat pengguna ini */
    abstract protected function query(User $user): Builder;

    /** @return list<string> Relasi yang dibaca fields() */
    protected function relations(): array
    {
        return [];
    }

    /** @return list<string> Relasi yang dibaca detailFields() */
    protected function detailRelations(): array
    {
        return [];
    }

    public static function module(): ?Module
    {
        return null;
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $query = $this->query($user);
        Gate::forUser($user)->authorize('viewAny', $query->getModel()::class);

        $filters = static::filters();
        $input = Validator::make($request->query(), [
            ...array_map(fn (Filter $filter): array => ['sometimes', ...$filter->rules], $filters),
            'sort' => ['sometimes', Rule::in(['id', '-id'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE],
        ])->validate();

        foreach ($filters as $name => $filter) {
            if (array_key_exists($name, $input)) {
                ($filter->apply)($query, $input[$name]);
            }
        }

        $page = $query->with($this->relations())->orderBy('id', ($input['sort'] ?? '-id') === 'id' ? 'asc' : 'desc')
            ->paginate((int) ($input['per_page'] ?? self::PER_PAGE), page: (int) ($input['page'] ?? 1));

        return new JsonResponse([
            'data' => array_map(fn (Model $record): array => Field::read(static::fields(), $record), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $record = $this->query($user)->find($id);

        // Tanpa izin sama sekali dijawab 403. Data di luar jangkauan dijawab 404 agar keberadaannya tidak terbaca.
        if ($record === null || Gate::forUser($user)->denies('view', $record)) {
            Gate::forUser($user)->authorize('viewAny', $this->query($user)->getModel()::class);
            abort(404);
        }

        return new JsonResponse(['data' => $this->detail($record)]);
    }

    /** @return array<string, mixed> */
    public function detail(Model $record): array
    {
        $record->load([...$this->relations(), ...$this->detailRelations()]);

        return Field::read([...static::fields(), ...static::detailFields()], $record);
    }
}
