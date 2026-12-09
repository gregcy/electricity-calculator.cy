@php
    $choices = [
        'system' => [
            'label' => __('Automatic theme (follows your device)'),
            'icon' => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/>',
        ],
        'light' => [
            'label' => __('Light theme'),
            'icon' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>',
        ],
        'dark' => [
            'label' => __('Dark theme'),
            'icon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/>',
        ],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-0.5 rounded-full bg-white/15 p-0.5']) }}
     role="radiogroup" aria-label="{{ __('Theme') }}" data-theme-switcher>
    @foreach ($choices as $choice => $option)
        <button type="button" role="radio" aria-checked="false" data-theme-choice="{{ $choice }}"
                aria-label="{{ $option['label'] }}" title="{{ $option['label'] }}"
                class="grid size-8 place-items-center rounded-full text-white/85 hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white aria-checked:bg-white aria-checked:text-blue-700 aria-checked:shadow-sm dark:aria-checked:bg-night-100 dark:aria-checked:text-night-950">
            <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $option['icon'] !!}</svg>
        </button>
    @endforeach
</div>
