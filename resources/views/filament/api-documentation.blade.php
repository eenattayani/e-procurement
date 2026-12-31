<x-filament-panels::page>
    <x-filament::section :heading="__('Memulai')">
        <div class="space-y-3 text-sm">
            <p>{{ __('Alamat dasar:') }} <code class="font-mono break-all">{{ $server }}</code></p>
            @foreach (explode("\n\n", $info['description']) as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
            <pre class="overflow-x-auto rounded-lg bg-gray-950 p-4 font-mono text-xs text-gray-100">curl -H "Authorization: Bearer TOKEN" "{{ $server }}/purchase-orders?status=sent&per_page=50"</pre>
        </div>
    </x-filament::section>

    @foreach ($groups as $tag => $operations)
        <x-filament::section :heading="$tag">
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($operations as $operation)
                    <details class="py-3">
                        <summary class="cursor-pointer text-sm">
                            <x-filament::badge class="inline-flex" :color="$operation['method'] === 'GET' ? 'info' : 'warning'">{{ $operation['method'] }}</x-filament::badge>
                            <code class="font-mono font-medium break-all">{{ $operation['path'] }}</code>
                            <span class="block pt-1 text-gray-600 dark:text-gray-400">{{ $operation['summary'] }}</span>
                        </summary>
                        <div class="space-y-4 pt-3 text-sm">
                            @if ($operation['scope'])
                                <p>{{ $operation['scope'] }}</p>
                            @endif
                            @if ($operation['parameters'] !== [])
                                @include('filament.api-fields', ['title' => __('Parameter'), 'rows' => $operation['parameters']])
                            @endif
                            @if ($operation['body'] !== [])
                                @include('filament.api-fields', ['title' => __('Isi permintaan (:type)', ['type' => $operation['bodyType']]), 'rows' => $operation['body']])
                            @endif
                            @if ($operation['schema'])
                                <p>{{ __('Jawaban:') }} <a class="text-primary-600 underline dark:text-primary-400" href="#schema-{{ $operation['schema'] }}">{{ $operation['schema'] }}</a></p>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach

    @foreach ($schemas as $name => $rows)
        <x-filament::section :heading="$name" id="schema-{{ $name }}">
            @include('filament.api-fields', ['title' => null, 'rows' => $rows])
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
