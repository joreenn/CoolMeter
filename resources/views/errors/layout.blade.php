<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#f2f7fc"><meta name="robots" content="noindex,nofollow">
    <title>@yield('title') · CoolMeter</title>
    <link rel="icon" href="/icon.svg"><script src="/theme.js?v=15"></script><link rel="stylesheet" href="/app.css?v=15">
</head>
<body class="auth-page">
<main class="auth-card" style="max-width:480px" aria-labelledby="error-heading">
    <div class="auth-top">
        <a href="{{ url('/') }}" class="auth-brand"><span class="auth-brand-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M3.34 7l17.32 10M3.34 17 20.66 7M8.5 4.2 12 7.7l3.5-3.5M8.5 19.8l3.5-3.5 3.5 3.5M3.5 11.1l4.8-1.3L7 5M17 19l-1.3-4.8 4.8-1.3M7 19l1.3-4.8-4.8-1.3M20.5 11.1l-4.8-1.3L17 5"/></svg></span>CoolMeter<span class="brand-dot">.</span></a>
        <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch color theme">Change theme</button>
    </div>
    <span class="modal-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v4m0 4h.01"/><circle cx="12" cy="12" r="9"/></svg></span>
    <span class="auth-kicker">@yield('status-label')</span>
    <h1 id="error-heading">@yield('heading')</h1>
    <p>@yield('message')</p>
    <div class="modal-actions"><a href="{{ url('/') }}" class="btn btn-primary">Open my journal<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a><a href="{{ url('/login') }}" class="btn btn-white">Sign in</a></div>
    <p class="auth-foot">CoolMeter · AC energy &amp; cost estimates</p>
</main>
</body>
</html>
