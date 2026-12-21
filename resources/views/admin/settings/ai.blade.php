@php($enabled = $aiProviders->where('is_enabled', true)->pluck('name', 'key'))
@if ($workerStopped)
    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
        <p class="font-semibold">AI requests are waiting, but nothing is processing them.</p>
        <p class="mt-1">Start the queue worker on the server: <code class="font-mono">php artisan queue:work</code>. Generating questions and suggesting marks need it all the time.</p>
    </div>
@endif
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        @foreach ($aiProviders as $provider)
            @php($p = 'providers['.$provider->key.']')
            @php($needsKey = \App\Services\Ai\AiManager::driverClass($provider->driver)::requiresApiKey())
            <section class="card" id="provider-{{ $provider->key }}" aria-labelledby="heading-{{ $provider->key }}">
                <div class="card-header">
                    <h2 id="heading-{{ $provider->key }}" class="font-display font-semibold">{{ $provider->name }}</h2>
                    <span class="{{ $provider->is_enabled ? 'badge-green' : 'badge-gray' }}">{{ $provider->is_enabled ? 'On' : 'Off' }}</span>
                </div>
                <form method="POST" action="{{ route('admin.settings.ai.update', $provider) }}" id="form-{{ $provider->key }}" class="card-body grid gap-5 sm:grid-cols-2">
                    @csrf @method('PUT')
                    <x-checkbox :name="$p.'[is_enabled]'" label="Use this provider" :checked="$provider->is_enabled" class="sm:col-span-2" />
                    <x-input :name="$p.'[base_url]'" label="Base URL" :value="$provider->base_url" :required="true" class="sm:col-span-2" spellcheck="false"
                             :help="$needsKey ? 'If you change the host, enter the API key again.' : 'The address of the Ollama server as seen from this web server.'" />
                    <x-field :name="$p.'[api_key]'" :label="$needsKey ? 'API key' : 'API key (only behind an authenticating proxy)'">
                        <input type="password" name="{{ $p }}[api_key]" id="{{ $p }}[api_key]" class="input" autocomplete="new-password" placeholder="{{ $provider->hasSecret() ? '•••••••• (stored – leave blank to keep)' : 'Not set' }}">
                        @if ($provider->hasSecret())<label class="mt-1 inline-flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" name="{{ $p }}[clear_api_key]" value="1" class="checkbox"> Remove the stored value</label>@endif
                    </x-field>
                    <x-input :name="$p.'[timeout_seconds]'" type="number" min="10" max="600" label="Timeout (seconds)" :value="$provider->timeout_seconds" :required="true" help="How long to wait for one answer from the model." />
                    <x-input :name="$p.'[default_model]'" label="Default model" :value="$provider->default_model" class="sm:col-span-2" list="models-{{ $provider->key }}" autocomplete="off" spellcheck="false"
                             :help="$provider->available_models ? 'Type to choose from the '.count($provider->available_models).' models found by the last test.' : 'Save, then press Test connection to list the available models.'" />
                    <datalist id="models-{{ $provider->key }}">@foreach ($provider->available_models ?? [] as $model)<option value="{{ $model }}"></option>@endforeach</datalist>
                </form>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4">
                    <div class="min-w-0 flex-1 text-sm">
                        @if ($provider->last_tested_at)
                            <p class="{{ $provider->last_test_ok ? 'text-emerald-800' : 'text-red-800' }}">{{ $provider->last_test_message }}</p>
                            <p class="text-xs text-slate-500">Tested @dt($provider->last_tested_at)</p>
                        @else
                            <p class="text-slate-500">Not tested yet. The test uses the saved settings.</p>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('admin.settings.ai.test', $provider) }}" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <button class="btn-secondary" :disabled="busy"><span x-show="busy" x-cloak class="spinner"></span><x-icon x-show="!busy" name="signal" class="size-4" /> Test connection</button>
                    </form>
                    <button form="form-{{ $provider->key }}" class="btn-primary">Save</button>
                </div>
            </section>
        @endforeach
    </div>

    <aside class="space-y-6">
        <form method="POST" action="{{ route('admin.settings.update', 'ai') }}" class="card">
            @csrf @method('PUT')
            <div class="card-header"><h2 class="font-display font-semibold">Where AI is used</h2></div>
            <div class="card-body space-y-5">
                @foreach ([
                    'generation' => ['Generate paper questions', 'Adds "Generate with AI" to examination papers. Generated questions are reviewed by a person before they are added to a draft paper.'],
                    'marking' => ['Suggest marks', 'Lets examiners ask for suggested marks for written answers. Examiners always decide and save the marks.'],
                ] as $feature => [$label, $help])
                    <div class="space-y-3">
                        <x-checkbox :name="$feature.'_enabled'" :label="$label" :checked="$v[$feature.'_enabled']" :help="$help" />
                        <x-select :name="$feature.'_provider'" label="Provider" :options="$enabled" :value="$v[$feature.'_provider']" :placeholder="$enabled->isEmpty() ? 'Switch a provider on first' : 'Choose a provider'" />
                        @if ($v[$feature.'_enabled'] && ! $enabled->has($v[$feature.'_provider']))<p class="text-xs text-amber-800">Not available: its provider is switched off.</p>@endif
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save</button></div>
        </form>
        <div class="card card-body space-y-2 text-sm text-slate-600">
            <h2 class="card-title">What is sent</h2>
            <p>Paper generation sends the author's instructions and the paper structure.</p>
            <p>Marking sends the question, its answer key and the candidate's answer. Names and user names are not added, but an answer may contain them.</p>
            <p>Use a self-hosted Ollama model if this must not leave your network. Ollama models whose name ends in "cloud" do not run locally.</p>
        </div>
    </aside>
</div>
