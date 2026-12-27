<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#0e0e1a">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'Not Alone') }}">
        <link rel="icon" href="/not_alone_favicon.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon-180x180-v3.png">
        <link rel="manifest" href="/build/manifest.webmanifest">

        <title inertia>{{ config('app.name', 'Not Alone') }}</title>

        <!-- Prevent theme & unstyled content flash (FOUC) -->
        @if(request()->is('admin*'))
        <script>
            (function() {
                try {
                    var t = localStorage.getItem('admin_theme') || 'violet';
                    document.documentElement.setAttribute('data-admin-theme', t);
                } catch (e) {}
            })();
        </script>
        @endif
        <style>
            html, body {
                background-color: #05040a;
            }
        </style>
        @if(app()->isLocal() && file_exists(public_path('hot')))
        <style>
            html.vite-dev-pending #app {
                opacity: 0;
            }
            #app {
                transition: opacity 0.14s ease;
            }
            html.vite-dev-pending body::after {
                content: '';
                position: fixed;
                top: 50%;
                left: 50%;
                width: 28px;
                height: 28px;
                margin: -14px 0 0 -14px;
                border-radius: 50%;
                border: 2px solid rgba(255, 178, 239, 0.18);
                border-top-color: #ffb2ef;
                animation: na-dev-spin 0.7s linear infinite;
                z-index: 99999;
                pointer-events: none;
            }
            @keyframes na-dev-spin {
                to { transform: rotate(360deg); }
            }
        </style>
        <script>
            document.documentElement.classList.add('vite-dev-pending');
            setTimeout(function() {
                document.documentElement.classList.remove('vite-dev-pending');
            }, 12000);
        </script>
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
