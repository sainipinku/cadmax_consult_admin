<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">


    <title inertia>{{ config('app.name', 'Laravel') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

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
