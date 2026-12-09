<!doctype html>
<html lang="id" class="dark">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0a0c0f">
    <meta name="color-scheme" content="dark light">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="apple-touch-icon" href="/pwa-192x192.png">
    <link rel="manifest" href="/build/manifest.webmanifest">
    <title>{{ config('app.name', 'Ledger') }}</title>
    <script>
      // Paint the saved theme before CSS loads so there is no flash.
      try { if (localStorage.getItem('theme') === 'light') { document.documentElement.classList.replace('dark', 'light'); document.querySelector('meta[name="theme-color"]').content = '#f3f5f2'; } } catch (e) {}
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    @vite('resources/js/main.js')
  </head>
  <body>
    <noscript>Ledger butuh JavaScript supaya bisa jalan.</noscript>
    <div id="app"></div>
  </body>
</html>
