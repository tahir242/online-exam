<form method="POST" action="{{ route('admin.settings.update', 'branding') }}" enctype="multipart/form-data" class="grid gap-6 lg:grid-cols-3"
      x-data="{ c: @js(collect($v)->only(['color_primary', 'color_primary_dark', 'color_secondary', 'color_accent', 'color_sidebar', 'color_header'])) }">
    @csrf @method('PUT')
    <div class="card lg:col-span-2">
        <div class="card-header"><h2 class="font-display font-semibold">Colours</h2><span class="text-xs text-slate-500">Defaults come from BRAND_COLOR_* in .env</span></div>
        <div class="card-body grid gap-5 sm:grid-cols-2">
            @foreach (['color_primary' => 'Primary (buttons, links)', 'color_primary_dark' => 'Primary – dark (hover)', 'color_secondary' => 'Secondary (accents)', 'color_accent' => 'Tint (highlights)', 'color_sidebar' => 'Sidebar', 'color_header' => 'Top bar'] as $key => $label)
                <x-field :name="$key" :label="$label" :required="true">
                    <div class="flex gap-2">
                        <input type="color" x-model="c.{{ $key }}" class="h-10 w-14 cursor-pointer rounded border border-line" aria-label="{{ $label }} picker">
                        <input type="text" name="{{ $key }}" id="{{ $key }}" x-model="c.{{ $key }}" class="input font-mono" pattern="#[0-9A-Fa-f]{6}" required>
                    </div>
                </x-field>
            @endforeach
        </div>
        <div class="card-body border-t border-line">
            <p class="label">Preview</p>
            <div class="flex overflow-hidden rounded-xl border border-line">
                <div class="w-28 p-3 text-xs text-white/80" :style="`background:${c.color_sidebar}`">Sidebar<br><span class="mt-2 block rounded px-2 py-1 text-white" :style="`background:${c.color_primary}`">Active</span></div>
                <div class="flex-1">
                    <div class="border-b border-line px-4 py-3 text-sm font-semibold" :style="`background:${c.color_header}`">Top bar</div>
                    <div class="space-y-2 p-4">
                        <span class="inline-block rounded-lg px-4 py-2 text-sm font-semibold text-white" :style="`background:${c.color_primary}`">Primary button</span>
                        <span class="inline-block rounded-lg px-4 py-2 text-sm font-semibold" :style="`background:${c.color_accent}; color:${c.color_primary_dark}`">Highlight</span>
                        <p class="text-sm" :style="`color:${c.color_secondary}`">Secondary text</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body border-t border-line space-y-4">
            <x-input name="email_app_name" label="Name used in e-mails" :value="$v['email_app_name']" :required="true" />
            <x-textarea name="custom_css" label="Custom CSS" :value="$v['custom_css']" rows="6" class="font-mono" help="Plain CSS declarations only. HTML, @import, url() and scripts are removed." />
        </div>
    </div>
    <div class="card h-fit">
        <div class="card-header"><h2 class="font-display font-semibold">Images</h2></div>
        <div class="card-body space-y-5">
            @foreach (['logo_path' => ['logo', 'Logo (PNG/SVG/JPG, max 1 MB)'], 'login_logo_path' => ['login_logo', 'Login page logo'], 'favicon_path' => ['favicon', 'Favicon (PNG/ICO/SVG, max 256 KB)'], 'login_background_path' => ['login_background', 'Login background image (max 3 MB)']] as $key => [$input, $label])
                <x-field :name="$input" :label="$label">
                    @if ($v[$key])
                        <div class="mb-2 flex items-center gap-3"><img src="{{ route('branding.asset', $input) }}?v={{ md5($v[$key]) }}" alt="" class="h-10 max-w-32 rounded border border-line bg-slate-50 object-contain p-1">
                            <label class="inline-flex items-center gap-1 text-xs"><input type="checkbox" name="remove[]" value="{{ $key }}" class="checkbox"> Remove</label></div>
                    @endif
                    <input type="file" name="{{ $input }}" id="{{ $input }}" class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-tint file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-dark">
                </x-field>
            @endforeach
        </div>
        <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save branding</button></div>
    </div>
</form>
