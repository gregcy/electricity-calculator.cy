@php
    $currentLocale = app()->getLocale();
    $languages = [
        'en' => ['name' => 'English', 'short' => 'EN', 'flag' => '/images/gb.png'],
        'el' => ['name' => 'Ελληνικά', 'short' => 'ΕΛ', 'flag' => '/images/gr.png'],
    ];
    $itemClass = 'flex h-8 items-center gap-2 rounded-full px-3 text-sm font-semibold';
@endphp
<nav {{ $attributes->merge(['class' => 'inline-flex items-center gap-0.5 rounded-full bg-white/15 p-0.5']) }}
     aria-label="{{ __('Language') }}">
    @foreach ($languages as $locale => $language)
        @if ($locale === $currentLocale)
            <span aria-current="page" lang="{{ $locale }}"
                  class="{{ $itemClass }} bg-white text-blue-700 shadow-sm dark:bg-night-100 dark:text-night-950">
        @else
            <a href="/{{ $locale }}/" hreflang="{{ $locale }}" lang="{{ $locale }}"
               class="{{ $itemClass }} text-white/85 hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
        @endif
                <img class="h-3.5 w-[21px] rounded-[2px] object-cover" src="{{ $language['flag'] }}" width="21" height="14" alt="">
                <span class="sm:hidden" aria-hidden="true">{{ $language['short'] }}</span>
                <span class="sr-only sm:not-sr-only">{{ $language['name'] }}</span>
        @if ($locale === $currentLocale)
            </span>
        @else
            </a>
        @endif
    @endforeach
</nav>
