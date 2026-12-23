@php
    $seo = $seo ?? [
        'locale' => str_replace('_', '-', app()->getLocale()),
        'title' => config('app.name', 'Track My Survey'),
        'description' => 'Simple surveying business management and field operations software.',
        'robots' => 'index, follow',
        'canonical' => url()->current(),
        'alternates' => [],
        'og_locale' => 'en_US',
        'og_locale_alternate' => 'hi_IN',
        'og_type' => 'website',
        'og_image' => asset('images/Logo_1.jpeg'),
        'twitter_card' => 'summary_large_image',
        'site_name' => 'Track My Survey',
        'schemas' => [],
        'noscript_summary' => null,
    ];
    $htmlLang = $seo['locale'] ?? str_replace('_', '-', app()->getLocale());
    $isHindi = $htmlLang === 'hi';
    $navPrefix = $isHindi ? '/hi' : '';
@endphp
<!DOCTYPE html>
<html lang="{{ $htmlLang }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title inertia>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}" inertia="description">
    <meta name="robots" content="{{ $seo['robots'] }}" inertia="robots">
    @if(!empty($seo['canonical']))
        <link rel="canonical" href="{{ $seo['canonical'] }}" inertia="canonical">
    @endif
    @foreach(($seo['alternates'] ?? []) as $hreflang => $hrefUrl)
        <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $hrefUrl }}" inertia="hreflang-{{ $hreflang }}">
    @endforeach

    <!-- Open Graph -->
    <meta property="og:locale" content="{{ $seo['og_locale'] ?? ($isHindi ? 'hi_IN' : 'en_US') }}" inertia="og:locale">
    @if(!empty($seo['og_locale_alternate']))
        <meta property="og:locale:alternate" content="{{ $seo['og_locale_alternate'] }}" inertia="og:locale:alternate">
    @endif
    <meta property="og:type" content="{{ $seo['og_type'] }}" inertia="og:type">
    <meta property="og:site_name" content="{{ $seo['site_name'] ?? 'Track My Survey' }}" inertia="og:site_name">
    <meta property="og:title" content="{{ $seo['title'] }}" inertia="og:title">
    <meta property="og:description" content="{{ $seo['description'] }}" inertia="og:description">
    @if(!empty($seo['canonical']))
        <meta property="og:url" content="{{ $seo['canonical'] }}" inertia="og:url">
    @endif
    @if(!empty($seo['og_image']))
        <meta property="og:image" content="{{ $seo['og_image'] }}" inertia="og:image">
        <meta property="og:image:alt" content="{{ $seo['title'] }}" inertia="og:image:alt">
    @endif

    <!-- Twitter / X -->
    <meta name="twitter:card" content="{{ $seo['twitter_card'] ?? 'summary_large_image' }}" inertia="twitter:card">
    <meta name="twitter:title" content="{{ $seo['title'] }}" inertia="twitter:title">
    <meta name="twitter:description" content="{{ $seo['description'] }}" inertia="twitter:description">
    @if(!empty($seo['og_image']))
        <meta name="twitter:image" content="{{ $seo['og_image'] }}" inertia="twitter:image">
    @endif

    @foreach(($seo['schemas'] ?? []) as $idx => $schema)
        <script type="application/ld+json" inertia="jsonld-{{ $idx }}"><?= json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
    @endforeach

    <!-- Pre-paint Theme Sync to Prevent CLS -->
    <script>
        (function () {
            try {
                if (localStorage.getItem('theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="/favicon.ico?v=trackmysurvey-1">
    <link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32x32.png?v=trackmysurvey-1">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/favicon.png?v=trackmysurvey-1">
    <link rel="shortcut icon" type="image/x-icon" href="/images/favicon.ico?v=trackmysurvey-1">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/apple-touch-icon.png?v=trackmysurvey-1">

    <!-- Scripts -->
    @routes
    @viteReactRefresh
@vite(['resources/js/app.jsx'])
    @inertiaHead
</head>

<body class="font-sans antialiased">
    @inertia

    @if(!empty($seo['noscript_summary']))
        <noscript>
            <div style="max-width:760px;margin:2rem auto;padding:1.5rem;font-family:sans-serif;line-height:1.6;">
                <h1>{{ $seo['title'] }}</h1>
                <p>{{ $seo['noscript_summary'] }}</p>
                @if($isHindi)
                    <p>पेज देखें: <a href="{{ $navPrefix }}/homepage">होम</a> | <a href="{{ $navPrefix }}/about">हमारे बारे में</a> | <a href="{{ $navPrefix }}/jobs">जॉब्स</a> | <a href="{{ $navPrefix }}/companies">कंपनियां</a> | <a href="{{ $navPrefix }}/contact">संपर्क करें</a> | <a href="{{ $navPrefix }}/privacy-policy">प्राइवेसी पॉलिसी</a> | <a href="{{ $navPrefix }}/terms-and-conditions">नियम और शर्तें</a> | <a href="/homepage">English</a></p>
                @else
                    <p>Explore: <a href="/homepage">Home</a> | <a href="/about">About</a> | <a href="/jobs">Browse Jobs</a> | <a href="/companies">Companies</a> | <a href="/contact">Contact</a> | <a href="/privacy-policy">Privacy Policy</a> | <a href="/terms-and-conditions">Terms &amp; Conditions</a> | <a href="/hi/homepage">हिंदी</a></p>
                @endif
            </div>
        </noscript>
    @endif

    <script>
        @if (Session::has('success'))
            toastr.success("{{ Session::get('success') }}");
        @endif

        @if (Session::has('error'))
            toastr.error("{{ Session::get('error') }}");
        @endif

        @if (Session::has('warning'))
            toastr.warning("{{ Session::get('warning') }}");
        @endif

        @if (Session::has('info'))
            toastr.info("{{ Session::get('info') }}");
        @endif
    </script>
    <script>
    window.__APP_SETTINGS = @json(\App\Models\SiteSetting::getAllSettings());
    window.GOOGLE_MAPS_API_KEY = @json((string) (config('services.google.maps_api_key') ?: env('GOOGLE_MAPS_API_KEY') ?: env('VITE_GOOGLE_MAPS_API_KEY') ?: ''));
</script>

</body>

</html>
