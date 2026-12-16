@php
    $currentLocale = app()->getLocale();
@endphp

<!DOCTYPE html>
<html class="bg-white dark:bg-night-900 h-screen flex flex-col" lang="{{ str_replace('_', '-', $currentLocale ) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="Estimate your electricity cost in Cyprus with our user-friendly calculator. Easily calculate your energy expenses via Web or using our API.">
        <meta property="og:image" content="https://electricity-calculator.cy/images/calculator-full.png">
        <meta property="og:image:alt" content ="Electricity Cost Calculator in Cyprus">
        <meta property="og:type" content="website">
        <meta property="og:description" content="Estimate your electricity cost in Cyprus with our user-friendly calculator. Easily calculate your energy expenses via Web or using our API.">
        <meta property="og:title" content="Cyprus Electricity Calculator">
        <meta property="og:url" content="https://electricity-calculator.cy/">
        <meta name="theme-color" content="#1d4ed8">

        <title>{{ __('Cyprus Electricity Calculator') }}</title>

        <!-- Theme: applied before first paint; resources/js/theme.js keeps it in step afterwards -->
        <script>
            (function () {
                var choice = null;
                try { choice = localStorage.getItem('theme'); } catch (e) {}
                var dark = choice === 'dark' || (choice !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) {
                    document.documentElement.classList.add('dark');
                    document.querySelector('meta[name="theme-color"]').setAttribute('content', '#0d2560');
                }
            })();
        </script>


        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link rel="preload" as="style" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet">

        <!-- Icons -->
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
        <link rel="manifest" href="/site.webmanifest">
        <link rel="service-desc" type="application/json" href="/api/openapi.json">
        <link rel="alternate" type="text/markdown" title="llms.txt" href="/llms.txt">
        <!-- Multilingual -->
        <link rel="alternate" hreflang="en" href="https://electricity-calculator.cy/en/" />
        <link rel="alternate" hreflang="el" href="https://electricity-calculator.cy/el/" />
        <link rel="alternate" hreflang="x-default" href="https://electricity-calculator.cy/" />
        <!-- Canonical -->
        @if($currentLocale == 'el')
        <link rel="canonical" href="https://electricity-calculator.cy/el/" />
        @else
        <link rel="canonical" href="https://electricity-calculator.cy/" />
        @endif
        <!-- Scripts -->
        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'http://schema.org',
                '@type' => 'TechArticle',
                'headline' => 'Electricity Cost Calculator in Cyprus',
                'description' => 'Calculate your electricity cost in Cyprus with our user-friendly online calculator. Optimize energy usage and make informed decisions to manage your utility expenses.',
                'datePublished' => '2023-12-26T12:00:00+02:00',
                'author' => [
                    '@type' => 'Person',
                    'name' => 'Greg Andreou',
                    'url' => 'https://greg.cy/'
                ],
                'image' => 'https://electricity-calculator.cy/images/calculator-full.png',
                'publisher' => [
                    '@type' => 'Person',
                    'name' => 'Greg Andreou',
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => 'https://electricity-calculator.cy/images/calculator-full.png'
                    ]
                ],
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => 'https://electricity-calculator.cy/'
                ]
            ], JSON_UNESCAPED_SLASHES) !!}
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <!-- Matomo -->
        <script>
            var _paq = window._paq = window._paq || [];
            /* tracker methods like "setCustomDimension" should be called before "trackPageView" */
            _paq.push(["disableCookies"]);
            _paq.push(['trackPageView']);
            _paq.push(['enableLinkTracking']);
            (function() {
                var u="https://matomo.greg.cy/";
                _paq.push(['setTrackerUrl', u+'matomo.php']);
                _paq.push(['setSiteId', '1']);
                    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
                    g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
            })();
        </script>
    </head>
    <body class="font-sans antialiased h-screen w-full flex flex-col dark:text-night-100">
        <header class="bg-blue-700 dark:bg-night-950 w-full">
            <div class="max-w-6xl m-auto p-5">
                <div class="w-full flex flex-wrap items-center gap-x-5 gap-y-3">
                    <span class="shrink-0 whitespace-nowrap"><a href="/api" class="text-white items-center px-4 py-2 bg-green-700 font-bold rounded-md shadow-md">{{ __('Try the API') }}</a></span>
                    <div class="ml-auto flex items-center gap-3">
                        <x-language-switcher />
                        <x-theme-switcher />
                    </div>
                </div>
                <h1 class="text-4xl font-bold text-white w-full text-center p-8">{{ __('Cyprus Electricity Calculator') }}</h1>
                <div class="text-white text-xl w-full">
                    {{ __('The calculator uses the latest tariffs from the Electricity Authority of Cyprus to calculate the cost of your electricity consumption.') }}
                </div>
                <x-current-price :price="$currentPrice ?? null" />
                <div class="text-sm text-white w-full pt-4 pb-2">
                    <p>{{ __('This site is not affiliated with the Electricity Authority of Cyprus.') }}</p>
                </div>
                <div class="text-sm w-full text-white flex justify-between items-center">
                    <p class="align-self-center"> <a href="{{__('https://www.eac.com.cy/EN/Pages/default.aspx') }}" target="_blank" class="underline">{{ __('Click here to go to the EAC website.') }}</a></p>
                    <img height="65" width="78" src="{{asset('/images/calculator.webp')}}" alt="">
                </div>
            </div>
        </header>
        <main class="w-full">
        <div class="bg-gray-100 dark:bg-night-800 w-full">
            <div class="max-w-6xl m-auto">
                @isset($cost)
                    @include('calculator.calculator', ['cost' => $cost])
                @else
                    @include('calculator.calculator')
                @endisset
            </div>
        </div>
        @isset($cost)
        <div class="bg-white dark:bg-night-900 w-full">
            <div class="max-w-6xl m-auto">
                @include('calculator.cost', ['cost' => $cost])
            </div>
        </div>
        @endisset
        </main>
        @isset($cost)
        <footer class="bg-gray-100 dark:bg-night-800 w-full">
        @else
        <footer class="bg-white-100 dark:bg-night-900 w-full">
        @endisset
            <div class="max-w-6xl mx-auto mt-auto p-5 w-full flex flex-col md:flex-row">
                <div>
                    <div class="text-sm">{{ __('Source Code') }}: <a href="https://github.com/gregcy/electricity-calculator.cy" target="_blank" class="underline text-blue-700 dark:text-night-link">https://github.com/gregcy/electricity-calculator.cy</a></div>
                    <div class="text-sm">{{ __('License') }}: <a href="https://opensource.org/licenses/MIT" target="_blank" class="underline text-blue-700 dark:text-night-link">{{ __('MIT') }}</a></div>
                    <div class="text-sm">{{ __('Calculator Icon') }}: Boca Tutor, <a target="_blank" class="underline text-blue-700 dark:text-night-link" href="https://commons.wikimedia.org/wiki/File:Calculator_icon.svg">Calculator icon</a>, <a target="_blank" class="underline text-blue-700 dark:text-night-link" href="https://creativecommons.org/licenses/by-sa/3.0/legalcode" rel="license">CC BY-SA 3.0</a> </div>
                </div>
                <div class="ml-0 md:ml-auto">
                    <div class="text-sm">{{ __('This site only uses first-party & strictly necessary cookies') }}</div>
                    <div class="text-sm text-right"><a href="https://greg.cy/form/contact" target="_blank" class="underline text-blue-700 dark:text-night-link">{{ __('Contact') }}</a></div>
                </div>
            </div>
        </footer>
    </body>
</html>
