<?php

namespace App\Filament\Admin\Pages;

use App\Domain\Integration\Models\ApiToken;
use App\Filament\Admin\NavigationGroup;
use App\Http\Api\OpenApi;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Dibentuk dari dokumen OpenAPI di server, tanpa memuat penampil dari layanan luar. */
class ApiDocumentation extends Page
{
    use BelongsToModule {
        canAccess as private moduleAllows;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCodeBracket;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Configuration;

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'api-documentation';

    protected string $view = 'filament.api-documentation';

    public static function getModule(): Module
    {
        return Module::RestApi;
    }

    public static function canAccess(): bool
    {
        return self::moduleAllows() && Gate::allows('viewAny', ApiToken::class);
    }

    public static function getNavigationLabel(): string
    {
        return __('Dokumentasi API');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Dokumentasi REST API');
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')->label(__('Unduh OpenAPI'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn (): StreamedResponse => response()->streamDownload(function (): void {
                    echo json_encode(app(OpenApi::class)->document(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                }, 'openapi.json', ['Content-Type' => 'application/json'])),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $document = app(OpenApi::class)->document();
        $groups = [];

        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $body = $operation['requestBody']['content'] ?? [];
                $schema = $body === [] ? [] : (array) reset($body)['schema'];
                $success = $operation['responses'][200] ?? $operation['responses'][201];
                $data = $success['content']['application/json']['schema']['properties']['data'];
                $reference = $data['$ref'] ?? $data['items']['$ref'] ?? null;

                $groups[$operation['tags'][0]][] = [
                    'method' => Str::upper($method), 'path' => $path, 'summary' => $operation['summary'], 'scope' => $operation['description'] ?? null,
                    'parameters' => array_map(fn (array $parameter): array => ['name' => $parameter['name'], 'type' => $this->type($parameter['schema']), 'required' => $parameter['required'] ?? false, 'description' => $parameter['description'] ?? ''], $operation['parameters'] ?? []),
                    'bodyType' => array_key_first($body), 'body' => $this->rows($schema), 'schema' => $reference === null ? null : Str::afterLast($reference, '/'),
                ];
            }
        }

        $schemas = array_diff_key($document['components']['schemas'], ['Page' => true]);

        return ['info' => $document['info'], 'server' => $document['servers'][0]['url'], 'groups' => $groups, 'schemas' => array_map($this->rows(...), $schemas)];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<array{name: string, type: string, required: bool, description: string}>
     */
    private function rows(array $schema, string $prefix = ''): array
    {
        $rows = [];

        foreach ($schema['properties'] ?? [] as $name => $property) {
            $rows[] = ['name' => $prefix.$name, 'type' => $this->type($property), 'required' => in_array($name, $schema['required'] ?? [], true), 'description' => $property['description'] ?? ''];
            $isList = isset($property['items']['properties']);
            array_push($rows, ...$this->rows($isList ? $property['items'] : $property, $prefix.$name.($isList ? '[].' : '.')));
        }

        return $rows;
    }

    /** @param array<string, mixed> $schema */
    private function type(array $schema): string
    {
        return implode(' | ', (array) $schema['type']).(isset($schema['format']) ? " ({$schema['format']})" : '');
    }
}
