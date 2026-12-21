@props(['mode' => \App\Enums\LogoDisplayMode::Circle])

<div>
    <label class="mb-1 block text-sm font-medium" for="logo_display_mode">Logoweergave</label>
    <select class="form-select w-full" id="logo_display_mode" name="logo_display_mode" aria-describedby="logo-display-help">
        @foreach (\App\Enums\LogoDisplayMode::options() as $value => $label)
            <option value="{{ $value }}" @selected(old('logo_display_mode', $mode->value) === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <p class="mt-2 text-xs text-slate-500" id="logo-display-help">{{ \App\Enums\LogoDisplayMode::HELP }}</p>
    @error('logo_display_mode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
</div>
