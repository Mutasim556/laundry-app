<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code', 'Error') — @yield('title', 'Fresh Go')</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: linear-gradient(135deg, #FFFDF7 0%, #FFF8E5 55%, #FEF3C7 100%);
            color: #171717;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
        }
        .fg-err-card {
            width: 100%;
            max-width: 540px;
            background: #FFFFFF;
            border: 1px solid #FDE68A;
            border-radius: 24px;
            padding: 2.25rem 1.75rem;
            text-align: center;
            box-shadow: 0 18px 45px rgba(23, 23, 23, 0.08);
            position: relative;
            overflow: hidden;
        }
        .fg-err-bar {
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 6px;
            background: linear-gradient(90deg, #FFC629, #F59E0B, #3B82F6);
        }
        .fg-err-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: #FFF8E5;
            border: 1px solid #FDE68A;
            color: #171717;
            font-weight: 700;
            font-size: 0.78rem;
            padding: 0.3rem 0.85rem;
            border-radius: 999px;
            margin-bottom: 1rem;
        }
        .fg-err-code {
            font-size: clamp(3.4rem, 9vw, 4.75rem);
            font-weight: 900;
            line-height: 1;
            letter-spacing: -0.04em;
            color: #171717;
            margin: 0.25rem 0 0.5rem;
        }
        .fg-err-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: #171717;
            margin: 0 0 0.6rem;
        }
        .fg-err-desc {
            font-size: 0.95rem;
            line-height: 1.55;
            color: #475569;
            margin: 0 0 1.65rem;
        }
        .fg-err-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.65rem;
        }
        .fg-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.65rem 1.35rem;
            border-radius: 999px;
            font-size: 0.88rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .fg-btn:focus-visible { outline: 3px solid #3B82F6; outline-offset: 2px; }
        .fg-btn:hover { transform: translateY(-1px); }
        .fg-btn-primary { background: #FFC629; color: #171717; box-shadow: 0 6px 16px rgba(255, 198, 41, 0.32); }
        .fg-btn-dark { background: #171717; color: #FFFFFF; }
        .fg-btn-outline { background: #FFFFFF; color: #171717; border-color: #CBD5E1; }
        @media (prefers-reduced-motion: reduce) {
            .fg-btn { transition: none; }
            .fg-btn:hover { transform: none; }
        }
    </style>
</head>
<body>
    <main class="fg-err-card" role="main">
        <div class="fg-err-bar" aria-hidden="true"></div>
        <div class="fg-err-brand">Fresh Go Laundry &amp; Dry Cleaning</div>
        <div class="fg-err-code">@yield('code')</div>
        <h1 class="fg-err-title">@yield('title')</h1>
        <p class="fg-err-desc">@yield('message')</p>
        <div class="fg-err-actions">
            @yield('actions')
        </div>
    </main>
</body>
</html>
