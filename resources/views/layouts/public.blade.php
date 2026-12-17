<!doctype html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0a0c0f">
    <meta name="description" content="Ledger bantu kamu catat jajan, pantau semua dompet, dan nabung buat target, cukup dengan ngetik kayak chat.">
    <title>@yield('title', 'Ledger | Catat uang semudah ngechat')</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script>
        // Same theme switch as the app: dark unless the visitor picked light there.
        try {
            if (localStorage.getItem('theme') === 'light') {
                document.documentElement.classList.replace('dark', 'light');
                document.querySelector('meta[name="theme-color"]').setAttribute('content', '#f3f5f2');
            }
        } catch (e) {}
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root, :root.dark {
            color-scheme: dark;
            --bg: #0a0c0f;
            --surface: #14171c;
            --surface-2: #1d2128;
            --line: #232831;
            --line-strong: #323844;
            --ink: #f3f5f7;
            --ink-2: #c7cdd6;
            --muted: #98a1ae;
            --faint: #7d8693;
            --accent: #efe6d2;
            --accent-strong: #e0d5bb;
            --on-accent: #0a0c0f;
            --accent-ink: #efe6d2;
            --accent-soft: rgba(239, 230, 210, .12);
            --neg: #ff8f78;
            --grad-green: linear-gradient(135deg, #0f3d33 0%, #1d6b55 60%, #2e8a6c 100%);
            --grad-blue: linear-gradient(135deg, #12304a 0%, #1f5b86 60%, #3a86b8 100%);
            --grad-amber: linear-gradient(135deg, #3b2a12 0%, #7a5523 60%, #b07a33 100%);
            --nav-bg: rgba(10, 12, 15, .78);
        }
        :root.light {
            color-scheme: light;
            --bg: #f3f5f2;
            --surface: #ffffff;
            --surface-2: #eef1ec;
            --line: #e1e6df;
            --line-strong: #cfd6cc;
            --ink: #0b0f0c;
            --ink-2: #2b332d;
            --muted: #59625b;
            --faint: #6f786f;
            --accent: #14170f;
            --accent-strong: #2a2e22;
            --on-accent: #efe6d2;
            --accent-ink: #4a4130;
            --accent-soft: rgba(20, 23, 15, .12);
            --neg: #b93a26;
            --nav-bg: rgba(243, 245, 242, .82);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; min-width: 320px; color: var(--ink); background: var(--bg); font: 16px/1.6 Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: var(--accent-ink); }
        a:focus-visible, button:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; border-radius: 8px; }
        h1, h2, h3 { font-family: Sora, Inter, sans-serif; font-weight: 600; letter-spacing: -.03em; line-height: 1.12; margin: 0; }
        .container { width: min(1160px, calc(100% - 40px)); margin-inline: auto; }
        .money { font-family: Sora, Inter, sans-serif; font-variant-numeric: tabular-nums; letter-spacing: -.03em; }

        /* Header */
        .site-header { position: sticky; top: 0; z-index: 20; background: var(--nav-bg); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); border-bottom: 1px solid var(--line); }
        .nav { min-height: 68px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .brand { display: inline-flex; align-items: center; gap: 10px; color: var(--ink); text-decoration: none; font: 600 19px/1 Sora, sans-serif; letter-spacing: -.03em; }
        .brand-mark { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 12px; background: var(--accent); color: var(--on-accent); }
        .brand-mark svg { width: 20px; height: 20px; }
        .nav-links { display: flex; align-items: center; gap: 6px; }
        .nav-links a { padding: 8px 12px; border-radius: 999px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; }
        .nav-links a:hover { color: var(--ink); background: var(--surface-2); }
        .nav-links .nav-cta { color: var(--on-accent); background: var(--accent); font-weight: 600; padding-inline: 18px; }
        .nav-links .nav-cta:hover { color: var(--on-accent); background: var(--accent-strong); }

        /* Buttons */
        .button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; padding: 0 24px; border-radius: 999px; border: 1px solid transparent; text-decoration: none; font-size: 15px; font-weight: 600; transition: transform 160ms ease, background-color 160ms ease, border-color 160ms ease; }
        .button:active { transform: scale(.97); }
        .button-primary { color: var(--on-accent); background: var(--accent); }
        .button-primary:hover { color: var(--on-accent); background: var(--accent-strong); }
        .button-secondary { color: var(--ink); background: var(--surface); border-color: var(--line); }
        .button-secondary:hover { color: var(--ink); border-color: var(--line-strong); }
        .button svg { width: 18px; height: 18px; }

        /* Hero */
        .hero { padding: clamp(48px, 7vw, 96px) 0 clamp(56px, 7vw, 96px); overflow-x: clip; }
        .hero-layout { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr); align-items: center; gap: clamp(36px, 6vw, 80px); }
        .pill { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border-radius: 999px; background: var(--accent-soft); color: var(--accent-ink); font-size: 13px; font-weight: 500; }
        .pill i { width: 7px; height: 7px; border-radius: 99px; background: var(--accent); }
        .hero h1 { margin: 20px 0 18px; font-size: clamp(40px, 5.6vw, 68px); letter-spacing: -.04em; line-height: 1.04; }
        .hero h1 em { font-style: normal; color: var(--accent-ink); }
        .hero-copy > p { max-width: 520px; margin: 0; color: var(--muted); font-size: clamp(16px, 1.6vw, 18px); }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 28px; }
        .hero-copy > .hero-note { margin: 16px 0 0; color: var(--faint); font-size: 13px; }

        /* Phone preview */
        .phone { position: relative; width: min(100%, 400px); margin-inline: auto; padding: 22px 18px 18px; border-radius: 20px; background: var(--surface); border: 1px solid var(--line); box-shadow: 0 40px 80px -30px rgba(0, 0, 0, .55); }
        .phone::before { content: ""; position: absolute; inset: -40px -30px auto auto; width: 220px; height: 220px; border-radius: 999px; background: radial-gradient(circle, rgba(239, 230, 210, .22), transparent 70%); z-index: -1; filter: blur(8px); }
        .phone-head { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; }
        .avatar { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 99px; background: var(--accent); color: var(--on-accent); font-weight: 600; font-size: 14px; }
        .phone-head small { display: block; color: var(--muted); font-size: 11px; }
        .phone-head b { font: 600 15px/1.2 Sora, sans-serif; }
        .total-label { color: var(--muted); font-size: 12px; }
        .total { display: block; margin: 2px 0 6px; font-size: 34px; font-weight: 600; line-height: 1.1; }
        .badge { display: inline-block; padding: 3px 9px; border-radius: 99px; background: var(--accent-soft); color: var(--accent-ink); font-size: 11px; font-weight: 600; }
        .wallets { display: flex; gap: 10px; margin: 16px -18px 0; padding: 0 18px; overflow: hidden; }
        .wallet { position: relative; overflow: hidden; flex: 0 0 78%; min-height: 128px; padding: 14px; border-radius: 22px; color: #f3f5f7; display: flex; flex-direction: column; justify-content: space-between; }
        .wallet::after { content: ""; position: absolute; right: -40px; top: -40px; width: 130px; height: 130px; border-radius: 99px; border: 1px solid rgba(239, 230, 210, .35); }
        .wallet small { font-size: 11px; color: #cfe9e0; }
        .wallet span { display: block; font-size: 13px; font-weight: 600; }
        .wallet b { font-size: 22px; font-weight: 600; }
        .wallet.green { background: var(--grad-green); }
        .wallet.blue { background: var(--grad-blue); }
        .chat { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; }
        .bubble-me { align-self: flex-end; display: inline-flex; align-items: center; gap: 7px; padding: 9px 13px; border-radius: 18px 18px 4px 18px; background: var(--accent); color: var(--on-accent); font-size: 13px; font-weight: 500; }
        .demo-form { display: flex; gap: 8px; margin-top: 6px; }
        .demo-form input { flex: 1; min-width: 0; padding: 9px 12px; border-radius: 10px; border: 1px solid var(--line-strong); background: var(--surface-2); color: var(--ink); font: 13px Inter, sans-serif; }
        .demo-form button { padding: 9px 14px; border: 0; border-radius: 10px; background: var(--accent); color: var(--on-accent); font: 600 13px Inter, sans-serif; cursor: pointer; }
        .bubble-app { align-self: flex-start; max-width: 85%; padding: 9px 13px; border-radius: 18px 18px 18px 4px; background: var(--surface-2); color: var(--ink-2); font-size: 13px; }
        .swipe { display: flex; align-items: center; gap: 12px; margin-top: 14px; padding: 5px; border-radius: 999px; background: var(--accent); color: var(--on-accent); font: 600 14px/1 Sora, sans-serif; }
        .swipe i { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 99px; background: var(--on-accent); color: var(--accent); font-style: normal; animation: nudge 2.4s ease-in-out infinite; }
        .swipe i svg { width: 16px; height: 16px; }
        @keyframes nudge { 0%, 60%, 100% { transform: translateX(0); } 30% { transform: translateX(10px); } }

        /* Sections */
        .section { padding: clamp(56px, 7vw, 92px) 0; }
        .section + .section { padding-top: 0; }
        .section-head { max-width: 620px; margin-bottom: 28px; }
        .kicker { margin: 0 0 10px; color: var(--accent-ink); font-size: 13px; font-weight: 600; }
        .section-head h2 { font-size: clamp(28px, 3.8vw, 42px); }
        .section-head p { margin: 12px 0 0; color: var(--muted); }

        .steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; counter-reset: step; }
        .step { padding: 24px; border-radius: 24px; background: var(--surface); border: 1px solid var(--line); }
        .step-num { display: grid; place-items: center; width: 34px; height: 34px; margin-bottom: 18px; border-radius: 99px; background: var(--accent); color: var(--on-accent); font: 600 15px/1 Sora, sans-serif; }
        .step h3 { font-size: 19px; margin-bottom: 8px; }
        .step p { margin: 0; color: var(--muted); font-size: 14px; }
        .step code { padding: 2px 7px; border-radius: 8px; background: var(--surface-2); color: var(--ink); font: 500 13px/1.5 Inter, sans-serif; }

        .features { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .feature { padding: 22px; border-radius: 24px; background: var(--surface); border: 1px solid var(--line); transition: border-color 160ms ease; }
        .feature:hover { border-color: var(--line-strong); }
        .feature-icon { display: grid; place-items: center; width: 42px; height: 42px; margin-bottom: 16px; border-radius: 14px; background: var(--accent-soft); color: var(--accent-ink); }
        .feature-icon svg { width: 20px; height: 20px; }
        .feature h3 { font-size: 17px; margin-bottom: 6px; letter-spacing: -.02em; }
        .feature p { margin: 0; color: var(--muted); font-size: 14px; }

        .callout { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 24px 26px; border-radius: 24px; background: var(--surface); border: 1px solid var(--line); }
        .callout-copy { display: flex; gap: 14px; align-items: flex-start; }
        .callout h3 { font-size: 17px; margin-bottom: 4px; letter-spacing: -.02em; }
        .callout p { margin: 0; max-width: 580px; color: var(--muted); font-size: 14px; }

        .cta { position: relative; overflow: hidden; padding: clamp(36px, 5vw, 56px); border-radius: 20px; background: var(--grad-green); color: #f3f5f7; }
        .cta::before, .cta::after { content: ""; position: absolute; border-radius: 999px; border: 1px solid #efe6d2; opacity: .22; }
        .cta::before { width: 420px; height: 420px; right: -140px; top: -160px; }
        .cta::after { width: 260px; height: 260px; right: -60px; top: -80px; }
        .cta h2 { position: relative; max-width: 560px; font-size: clamp(28px, 4vw, 44px); color: #f3f5f7; }
        .cta h2 em { font-style: normal; color: #efe6d2; }
        .cta p { position: relative; max-width: 480px; margin: 12px 0 24px; color: #cfe9e0; }
        .cta .button-primary { position: relative; color: #0a0c0f; background: #efe6d2; }

        /* Footer */
        .footer { padding: 28px 0 calc(28px + env(safe-area-inset-bottom, 0px)); border-top: 1px solid var(--line); color: var(--faint); font-size: 13px; }
        .footer-inner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .footer a { color: var(--muted); text-decoration: none; }
        .footer a:hover { color: var(--ink); }

        /* Privacy policy */
        .policy { padding: clamp(36px, 6vw, 64px) 0 clamp(56px, 8vw, 96px); }
        .policy-card { max-width: 820px; margin: auto; padding: clamp(24px, 5vw, 52px); border-radius: 28px; background: var(--surface); border: 1px solid var(--line); }
        .policy .pill { margin-bottom: 16px; }
        .policy h1 { font-size: clamp(30px, 4.6vw, 44px); margin-bottom: 8px; }
        .policy .updated { margin: 0 0 28px; color: var(--faint); font-size: 14px; }
        .policy h2 { margin: 34px 0 10px; font-size: 20px; letter-spacing: -.02em; }
        .policy p, .policy li { color: var(--ink-2); font-size: 15px; line-height: 1.7; }
        .policy strong { color: var(--ink); font-weight: 600; }
        .policy ul { padding-left: 20px; }
        .policy li + li { margin-top: 8px; }
        .policy li::marker { color: var(--accent-ink); }
        .policy .notice { padding: 16px 18px; border-radius: 16px; background: var(--accent-soft); border: 1px solid var(--line); }
        .policy-toc { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 8px; padding: 0; list-style: none; }
        .policy-toc a { display: inline-block; padding: 6px 12px; border-radius: 999px; background: var(--surface-2); color: var(--ink-2); text-decoration: none; font-size: 13px; }
        .policy-toc a:hover { color: var(--ink); }
        .policy-toc li + li { margin-top: 0; }

        @media (max-width: 920px) {
            .hero-layout { grid-template-columns: 1fr; }
            .hero-copy { text-align: left; }
            .steps, .features { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .steps .step:last-child { grid-column: 1 / -1; }
        }
        @media (max-width: 640px) {
            .container { width: min(1160px, calc(100% - 32px)); }
            .nav { min-height: 60px; }
            .nav-links .hide-sm { display: none; }
            .steps, .features { grid-template-columns: 1fr; }
            .steps .step:last-child { grid-column: auto; }
            .callout { flex-direction: column; align-items: flex-start; }
            .callout .button { width: 100%; }
            .actions .button { flex: 1 1 100%; }
            .footer-inner { flex-direction: column; align-items: flex-start; }
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after { animation: none !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="container nav" aria-label="Navigasi utama">
            <a class="brand" href="/" aria-label="Ledger, beranda">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none"><path d="M10 7v18h15M16 7v12h9" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><circle cx="25" cy="8" r="3" fill="currentColor"/></svg>
                </span>
                <span>Ledger</span>
            </a>
            <div class="nav-links">
                <a class="hide-sm" href="{{ route('privacy-policy') }}">Privasi</a>
                <a href="/login">Masuk</a>
                <a class="nav-cta" href="/register">Daftar</a>
            </div>
        </nav>
    </header>

    @yield('content')

    <footer class="footer">
        <div class="container footer-inner">
            <span>Ledger · catatan keuangan pribadi</span>
            <span><a href="{{ route('privacy-policy') }}">Kebijakan Privasi</a> · <a href="/login">Masuk</a></span>
        </div>
    </footer>
</body>
</html>
