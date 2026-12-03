<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="#f0f6fb"><meta name="referrer" content="no-referrer">
    <title>{{ $setup ? 'Set up your journal' : 'Sign in' }} · CoolMeter</title>
    <script src="/theme.js?v=13"></script>
    <link rel="icon" href="/icon.svg"><link rel="stylesheet" href="/app.css?v=13">
    @include('partials.password-field-styles')
</head>
<body class="auth-page">
<main class="auth-shell">
    <aside class="auth-story" aria-label="About CoolMeter">
        <a href="/" class="auth-brand"><span class="auth-brand-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M3.34 7l17.32 10M3.34 17 20.66 7M8.5 4.2 12 7.7l3.5-3.5M8.5 19.8l3.5-3.5 3.5 3.5M3.5 11.1l4.8-1.3L7 5M17 19l-1.3-4.8 4.8-1.3M7 19l1.3-4.8-4.8-1.3M20.5 11.1l-4.8-1.3L17 5"/></svg></span>CoolMeter<span class="brand-dot">.</span></a>
        <div class="auth-story-copy"><span class="auth-kicker">YOUR HOME COOLING JOURNAL</span><h2>Comfort at home.<br>Clarity on cost.</h2><p>A clearer view of the energy behind your everyday comfort.</p></div>
        <div class="auth-visual" aria-hidden="true">
    <div class="auth-visual-orbit"></div>
    <svg class="auth-ac-illustration" viewBox="0 0 440 260" fill="none">
        <ellipse cx="220" cy="230" rx="146" ry="12" fill="currentColor" opacity=".07"/>
        <rect x="55" y="50" width="330" height="158" rx="24" fill="var(--auth-ac-body, #f8fcff)" stroke="var(--auth-ac-border, #b4c9dd)" stroke-width="2"/>
        <rect x="72" y="66" width="216" height="113" rx="8" fill="var(--auth-ac-vent, #e6eff6)"/>
        <g stroke="var(--auth-ac-border, #b4c9dd)" stroke-width="3" stroke-linecap="round">
            <path d="M83 77h194M83 87h194M83 97h194M83 107h194M83 117h194M83 127h194M83 137h194M83 147h194M83 157h194M83 167h194"/>
        </g>
        <path d="M75 190h290" stroke="var(--auth-ac-border, #b4c9dd)" stroke-width="6" stroke-linecap="round"/>
        <circle cx="337" cy="94" r="9" stroke="var(--auth-ac-accent, #1478d4)" stroke-width="3"/>
        <path d="M337 78v14" stroke="var(--auth-ac-accent, #1478d4)" stroke-width="3" stroke-linecap="round"/>
        <rect x="310" y="123" width="54" height="28" rx="7" fill="var(--auth-ac-display, #d9edf9)"/>
        <path d="M321 137h9m6 0h14" stroke="var(--auth-ac-accent, #1478d4)" stroke-width="3" stroke-linecap="round"/>
        <circle cx="337" cy="170" r="3" fill="var(--auth-ac-accent, #1478d4)"/>
        <g stroke="var(--auth-ac-accent, #1478d4)" stroke-width="2.5" stroke-linecap="round" opacity=".6">
            <path d="M145 211c9 8-9 14 0 22M220 211c9 8-9 14 0 22M295 211c9 8-9 14 0 22"/>
        </g>
    </svg>
    <p class="auth-visual-caption">Designed for your LG LA100ENT inverter AC</p>
</div>
        <ul class="auth-feature-list"><li><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m13 2-8 12h6l-1 8 9-12h-6l1-8Z"/></svg></span><span><strong>See your estimated use</strong><small>Session energy in kWh, with cost in pesos.</small></span></li><li><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v4l3 2"/><circle cx="12" cy="12" r="9"/></svg></span><span><strong>Keep every cooling session</strong><small>Log time, temperature, and Eco changes.</small></span></li><li><span class="auth-feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5V21H3V10.5Z"/><path d="M9 21v-8h6v8"/></svg></span><span><strong>One AC, together</strong><small>Your household shares the same journal.</small></span></li></ul>
        <p class="auth-estimate-note">Useful estimates for better habits. Actual electricity use varies.</p>
    </aside>
    <section class="auth-card" aria-label="CoolMeter account">
        <div class="auth-top"><span class="auth-kicker">{{ $setup ? 'LET’S GET STARTED' : 'WELCOME HOME' }}</span><button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch color theme">Change theme</button></div>
        <h1>{{ $setup ? 'Your journal, just for you.' : 'Welcome back.' }}</h1>
        <p>{{ $setup ? 'Choose the email and password you’ll use to open your cooling journal on any device.' : 'Sign in to track your cooling, wherever you are.' }}</p>
        @if($errors->any())<div class="form-error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ $setup ? url()->current() : route('login') }}">
            @csrf
            <label>Email address<input name="email" type="email" autocomplete="username" maxlength="254" value="{{ old('email') }}" required autofocus></label>
            @include('partials.password-field', [
                'name' => 'password',
                'label' => 'Password',
                'description' => 'password',
                'autocomplete' => $setup ? 'new-password' : 'current-password',
                'minlength' => $setup ? 12 : null,
            ])
            @if($setup)
                @include('partials.password-field', [
                    'name' => 'password_confirmation',
                    'label' => 'Confirm password',
                    'description' => 'confirmation password',
                    'autocomplete' => 'new-password',
                    'minlength' => 12,
                ])
                <p class="field-help">Use at least 12 characters. Keep your password in a safe place.</p>
            @else
                <label class="remember"><input type="checkbox" name="remember" value="1">Keep me signed in on this device</label>
            @endif
            <button class="btn btn-primary full-width" type="submit"><span>{{ $setup ? 'Create my private journal' : 'Sign in to my journal' }}</span><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
        </form>
        <p class="auth-foot">Your personal energy journal · LG LA100ENT</p>
    </section>
</main>
</body>
</html>
