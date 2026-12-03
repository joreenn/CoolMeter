<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f2f7fc"><meta name="description" content="Your personal LG air conditioner energy and cost journal.">
    <title>CoolMeter · AC energy &amp; cost</title>
    <link rel="icon" type="image/svg+xml" href="/icon.svg"><link rel="manifest" href="/manifest.webmanifest">
    <script src="/theme.js?v=15"></script>
    <link rel="stylesheet" href="/app.css?v=15">
    <link rel="stylesheet" href="/experience.css?v=15">
    <script type="application/json" id="initial-state">{!! json_encode($initialState ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script src="/insights.js?v=15" defer></script>
    <script src="/energy-chart.js?v=15" defer></script>
    <script src="/activity.js?v=15" defer></script>
    <script src="/climate.js?v=15" defer></script>
    <script src="/app.js?v=15" defer></script>
</head>
<body class="dashboard-page">
<a class="skip-link" href="#main-content">Skip to content</a>
<svg class="svg-library" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><defs>
    <symbol id="snow" viewBox="0 0 24 24"><path d="M12 2v20M3.34 7l17.32 10M3.34 17L20.66 7M8 4l4 3 4-3M8 20l4-3 4 3M3 11l4-2-1-5M21 13l-4 2 1 5M3 13l4 2-1 5M21 11l-4-2 1-5"/></symbol>
    <symbol id="home" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10H3ZM9 20v-7h6v7"/></symbol>
    <symbol id="clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="settings" viewBox="0 0 24 24"><path d="M4 7h16M4 17h16M8 4v6M16 14v6"/></symbol>
    <symbol id="plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="arrow" viewBox="0 0 24 24"><path d="M4 12h16m-6-6 6 6-6 6"/></symbol>
    <symbol id="leaf" viewBox="0 0 24 24"><path d="M20 3C9 2 2 8 5 15s15 5 15-12ZM4 21 16 9"/></symbol>
    <symbol id="bolt" viewBox="0 0 24 24"><path d="m13 2-9 12h7l-1 8 10-13h-7Z"/></symbol>
    <symbol id="play" viewBox="0 0 24 24"><path d="m8 4 12 8-12 8Z"/></symbol>
    <symbol id="stop" viewBox="0 0 24 24"><rect x="6" y="6" width="12" height="12" rx="2"/></symbol>
    <symbol id="info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7v1"/></symbol>
    <symbol id="download" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></symbol>
    <symbol id="close" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
    <symbol id="check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
    <symbol id="edit" viewBox="0 0 24 24"><path d="m15 4 5 5M4 20l5-1L21 7l-5-5L4 14Z"/></symbol>
    <symbol id="trash" viewBox="0 0 24 24"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></symbol>
    <symbol id="chart" viewBox="0 0 24 24"><path d="M4 3v18h17M9 17v-5M14 17V7M19 17V4"/></symbol>
    <symbol id="sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5"/></symbol>
    <symbol id="thermometer" viewBox="0 0 24 24"><path d="M9 14.5V5a3 3 0 0 1 6 0v9.5a5 5 0 1 1-6 0ZM12 8v10"/></symbol>
    <symbol id="fan-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="2"/><path d="M12 10C6 2 17 1 17 6c0 2-2 4-3 5M14 12c10-1 5 10 1 7-2-1-2-4-2-5M11 14c-4 9-10 0-6-3 2-1 4 0 5 0"/></symbol>
</defs></svg>
<aside class="sidebar">
    <a class="brand" href="/#overview"><span class="brand-icon"><svg aria-hidden="true"><use href="#snow"/></svg></span>CoolMeter<span class="brand-dot">.</span></a>
    <div class="workspace"><span class="home-avatar"><svg aria-hidden="true" class="icon"><use href="#home"/></svg></span><div>Our home<small>Davao City, Philippines</small></div><span class="status-dot"></span></div>
    <p class="nav-label">COOLING WORKSPACE</p>
    <nav aria-label="Main navigation">
        <button class="nav-item active" data-page="overview"><svg aria-hidden="true" class="icon"><use href="#home"/></svg>Overview<span class="nav-active-dot"></span></button>
        <button class="nav-item" data-page="history"><svg aria-hidden="true" class="icon"><use href="#clock"/></svg>Session history<span id="history-count" class="count">0</span></button>
        <button class="nav-item" data-page="settings"><svg aria-hidden="true" class="icon"><use href="#settings"/></svg>Settings</button>
    </nav>
    <div class="sidebar-bottom"><div class="little-snow"><svg aria-hidden="true"><use href="#snow"/></svg></div><h3>A little cooler.<br>A lot more clarity.</h3><p>Track your AC usage. Understand the cost of comfort.</p><div class="local-badge"><span class="status-dot"></span>{{ config('journal.hosted') ? 'Saved in your private journal' : 'Stored on your home PC' }}</div></div>
    <div class="sidebar-foot"><span class="avatar">{{ auth()->check() ? strtoupper(mb_substr(auth()->user()->name, 0, 1)) : 'J' }}</span><div>{{ auth()->user()?->name ?? 'Home workspace' }}<small>One AC, a shared journal</small></div>@auth<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="text-button">Sign out</button></form>@endauth</div>
</aside>
<main id="main-content" tabindex="-1">
    <header class="topbar">
        <a class="mobile-brand" href="/#overview"><svg aria-hidden="true"><use href="#snow"/></svg>CoolMeter<span>.</span></a>
        <div class="topbar-context"><span>HOME WORKSPACE</span><strong id="page-context">Overview</strong></div>
        <div class="topbar-controls">
            <div class="topbar-date"><span class="timezone">PHT · </span><time id="today-date"></time></div>
            <div class="topbar-actions"><button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch color theme">Change theme</button>@auth<form class="mobile-signout" method="POST" action="{{ route('logout') }}">@csrf<button class="text-button" type="submit">Sign out</button></form>@endauth</div>
        </div>
    </header>
    <div class="page" id="page-overview">
        <section class="page-heading life-heading"><div><div class="greeting"><svg class="icon" aria-hidden="true"><use href="#snow"/></svg> YOUR PERSONAL COOLING SPACE</div><h1>A little cooler. A little wiser<span>.</span></h1><p>Bring your AC habits into focus, one session at a time.</p></div><span class="journal-chip"><span></span>Home energy journal</span></section>
        <section class="climate-board" id="climate-board" aria-labelledby="climate-heading" data-running="false" data-heat="warm">
            <div class="climate-room">
                <div class="room-topline"><div><span class="eyebrow">LG LA100ENT · 1 HP INVERTER</span><h2 id="climate-heading">Your cooling space</h2></div><span class="room-status" id="room-session-status">Ready to log</span></div>
                <div class="room-illustration" aria-hidden="true"><div class="room-window"><div class="room-sun"></div><i></i><i></i></div><div class="room-light"></div><div class="room-floor"></div><div class="room-rug"></div><div class="room-chair"><span></span><i></i><i></i></div><div class="room-plant"><span></span><i></i><i></i><i></i></div>
                    <div class="ac-scene" id="ac-preview-scene" aria-hidden="true"><div class="scene-circle"></div><div class="ac-unit"><div class="ac-grille"></div><div class="ac-panel"><span class="lg-mark">LG</span><span class="ac-display"><span id="ac-preview-temperature">26</span><span class="ac-degree">°</span></span><span class="ac-led"></span></div><div class="ac-louver"></div></div><div class="air-flow"><i></i><i></i><i></i></div></div>
                    <div class="room-air-lines"><i></i><i></i><i></i></div>
                </div>
                <p class="sr-only" id="ac-preview-caption" role="status" aria-live="polite" aria-atomic="true">Selected target 26°C</p>
                <div class="room-footer"><div><svg class="icon" aria-hidden="true"><use href="#snow"/></svg><span>Cool mode</span></div><div><svg class="icon" aria-hidden="true"><use href="#fan-icon"/></svg><span id="room-fan-label">Low fan</span></div><div><svg class="icon" aria-hidden="true"><use href="#thermometer"/></svg><span id="room-heat-label">Warm start</span></div></div>
                <p class="room-disclaimer">A visual of your recorded settings. CoolMeter does not control the physical AC.</p>
            </div>
            <div class="climate-remote" id="temperature-dial-panel">
                <div class="remote-heading"><span class="eyebrow">MAKE COMFORT COUNT</span><h2 id="dial-label">Choose your starting target</h2></div>
                <div class="temperature-dial" id="temperature-dial"><svg class="dial-track" viewBox="0 0 240 240" aria-hidden="true"><circle class="dial-base" cx="120" cy="120" r="100"/><circle class="dial-progress" cx="120" cy="120" r="100"/></svg><div class="dial-center"><svg class="icon" aria-hidden="true"><use href="#snow"/></svg><output id="temp-output" for="session-target-slider">26<span>°C</span></output><span id="dial-caption">Session target</span></div></div>
                <div class="dial-controls"><button type="button" id="temp-minus" aria-label="Lower target temperature">−</button><div><label class="sr-only" for="session-target-slider">Session target temperature</label><input type="range" id="session-target-slider" min="16" max="30" step="1" value="26" aria-describedby="dial-help"><div class="dial-range-labels"><span>16°C</span><span>30°C</span></div></div><button type="button" id="temp-plus" aria-label="Raise target temperature">+</button></div>
                <input type="hidden" name="temperature" id="temperature" value="26" form="session-form">
                <p id="dial-help" class="field-help">Slide or tap + / − to match the temperature set on your AC.</p>
                <div class="remote-actions"><button type="button" class="btn btn-primary" id="hero-session-action" data-action="focus-log"><svg class="icon" aria-hidden="true"><use href="#plus"/></svg>Set up a session</button><button type="button" class="text-button" id="hero-temperature-action" data-action="live-temperature" hidden>Log a temperature change</button></div>
            </div>
        </section>
        <section class="stats" aria-label="Completed session totals this month">
            <article class="stat stat-featured"><div class="stat-top">Estimated cost this month<span class="stat-icon mint">₱</span></div><div class="stat-value" id="month-cost">₱0.00</div><div class="stat-foot"><span class="small-dot"></span><span id="month-name">This month</span> · completed sessions</div></article>
            <article class="stat"><div class="stat-top">Energy used this month<span class="stat-icon sand"><svg aria-hidden="true" class="icon"><use href="#bolt"/></svg></span></div><div class="stat-value"><span id="month-kwh">0.00</span> <span class="unit">kWh</span></div><div class="stat-foot">Estimated electricity consumption</div></article>
            <article class="stat"><div class="stat-top">Cooling time this month<span class="stat-icon lavender"><svg aria-hidden="true" class="icon"><use href="#clock"/></svg></span></div><div class="stat-value"><span id="month-hours">0</span> <span class="unit">hrs</span></div><div class="stat-foot"><span id="today-cost">₱0.00</span> estimated cost today</div></article>
        </section>
        <div id="active-session" class="active-session" hidden></div>
        <div class="dashboard-grid">
            <section class="card log-card" id="log-card">
                <div class="section-heading"><div><span class="eyebrow green">SESSION CONTROL</span><h2 id="log-heading">Log a cooling session</h2></div><span class="step-tag"><svg class="icon" aria-hidden="true"><use href="#snow"/></svg> COOL MODE</span></div>
                <p class="section-intro">Record the settings on your AC. We’ll estimate the energy and cost.</p><div class="segmented" aria-label="Session entry mode"><button id="mode-live" type="button" class="selected"><svg aria-hidden="true" class="icon"><use href="#play"/></svg>Live timer</button><button id="mode-manual" type="button"><svg aria-hidden="true" class="icon"><use href="#clock"/></svg>Enter times</button></div>
                <form id="session-form">
                    <button type="button" id="use-last-settings" class="text-button" hidden>Use last session’s settings</button>
                    <div class="info-box edit-conflict" id="edit-conflict" role="status" hidden><p>Someone else changed this session. Your draft is still here. Review the latest saved session before editing again; this replaces your current draft.</p><button type="button" class="btn btn-white" data-review-latest hidden>Review latest session</button></div>
                    <div id="manual-times" hidden>
                        <div class="field-grid"><label>AC turned on<input type="datetime-local" step="1" id="started-at" name="started_at"></label><label>AC turned off<input type="datetime-local" step="1" id="ended-at" name="ended_at"></label></div>
                        <p class="field-help">Use the next date for an overnight session. All times are Philippine time.</p>
                        <fieldset class="temperature-timeline">
                            <legend>Temperature changes <span class="optional">optional</span></legend>
                            <p class="field-help">Use the dial above for the starting temperature. Add each later change with its time.</p>
                            <div id="manual-temperature-changes"></div>
                            <button type="button" class="text-button" id="add-temperature-change">Add a temperature change</button>
                        </fieldset>
                        <p class="info-box" id="legacy-calculation-note" hidden></p>
                    </div>
                    <fieldset class="heat-field"><legend>How did the room feel when you started?</legend><div class="heat-options"><label><input type="radio" name="room_heat" value="comfortable"><span><span class="heat-glyph" aria-hidden="true"><svg aria-hidden="true" class="icon"><use href="#snow"/></svg></span>Comfortable<small>Already quite cool</small></span></label><label><input type="radio" name="room_heat" value="warm" checked><span><span class="heat-glyph" aria-hidden="true"><svg aria-hidden="true" class="icon"><use href="#sun"/></svg></span>A little warm<small>Needs cooling down</small></span></label><label><input type="radio" name="room_heat" value="hot"><span><span class="heat-glyph" aria-hidden="true"><svg aria-hidden="true" class="icon"><use href="#thermometer"/></svg></span>Very hot<small>Heat built up</small></span></label></div></fieldset>
                    <div class="field-grid settings-row"><div class="selected-target-note"><span>Starting temperature</span><strong id="form-target-label">26°C</strong><button type="button" class="text-button" data-action="focus-dial">Adjust on the dial <svg class="icon" aria-hidden="true"><use href="#arrow"/></svg></button></div><label>Fan speed<select name="fan" id="fan"><option value="low">Low fan</option><option value="medium">Medium fan</option><option value="high">High fan</option><option value="auto">Auto fan</option></select><span class="field-help">Mode: Cool · your usual setup</span></label></div>
                    <label class="notes-label">Session note <span class="optional">optional</span><input name="notes" id="notes" maxlength="1000" placeholder="e.g. Warm afternoon, curtains closed"></label>
                    <div class="form-error" id="session-error" role="alert" hidden></div>
                    <div class="form-bottom"><span id="mode-hint"><svg aria-hidden="true" class="icon"><use href="#info"/></svg>Tap Start when you turn on your AC.</span><div class="button-group"><button type="button" class="btn btn-white" id="cancel-edit" hidden>Cancel edit</button><button class="btn btn-primary" id="session-submit" type="submit"><svg aria-hidden="true" class="icon"><use href="#play"/></svg>Start session</button></div></div>
                </form>
            </section>
            <aside class="right-column">
                <section class="card cooling-note"><span class="eyebrow">A LITTLE COOLING CONTEXT</span><svg class="icon" aria-hidden="true"><use href="#leaf"/></svg><h2 id="cooling-note-text">Small details, clearer estimates.</h2><p id="cooling-note-caption">Record your temperature and Eco changes as you go.</p></section>
                <section class="rate-card"><div class="rate-top"><span class="rate-logo"><svg aria-hidden="true" class="icon"><use href="#bolt"/></svg></span><div><h3>Davao Light</h3><p>Residential electricity rate</p></div><button class="icon-button" data-page="settings" data-focus-rate aria-label="Edit electricity rate"><svg aria-hidden="true" class="icon"><use href="#edit"/></svg></button></div><div class="rate-number" id="rate-number">₱13.48 <span>/ kWh</span></div><div class="rate-period" id="rate-period">Nov 11 – Dec 10, 2026</div><a class="rate-source" id="rate-source" href="#" target="_blank" rel="noopener">Reported rate · view source ↗</a><p id="rate-warning" class="rate-warning" hidden>Rate period has expired. Update it from your latest bill.</p><button type="button" class="btn btn-white rate-update-button" data-page="settings" data-focus-rate>Update electricity rate</button></section>
            </aside>
        </div>
        @include('cooling-insights')
        <div class="exploration-grid">
            <section class="card energy-explorer" id="energy-explorer" aria-labelledby="energy-heading">
                <div class="section-heading"><div><span class="eyebrow green">YOUR WEEK, AT A GLANCE</span><h2 id="energy-heading">Explore your cooling</h2><p>Tap a day to see what your cooling cost.</p></div><div class="energy-metric-switch" aria-label="Chart metric"><button type="button" data-energy-metric="kwh" aria-pressed="true">kWh</button><button type="button" data-energy-metric="cost" aria-pressed="false">Pesos</button></div></div>
                <div id="energy-explorer-chart" class="explorer-chart"></div><p id="energy-explorer-empty" class="field-help" hidden>Log a completed session to bring this chart to life.</p>
                <div class="explorer-selection" aria-live="polite" aria-atomic="true"><div><span>Selected day</span><strong id="energy-selected-date"></strong></div><div><span>Estimated energy</span><strong id="energy-selected-kwh"></strong></div><div><span>Estimated cost</span><strong id="energy-selected-cost"></strong></div><div><span>Cooling time</span><strong id="energy-selected-hours"></strong></div></div>
            </section>
            <section class="card activity-card" aria-labelledby="activity-heading"><div class="section-heading"><div><span class="eyebrow green">THE STORY BEHIND THE NUMBERS</span><h2 id="activity-heading">Cooling activity</h2><p>Your recent sessions and recorded changes.</p></div></div><ol id="activity-list" class="activity-list"></ol><p id="activity-empty" class="field-help">Your cooling story starts with your first session.</p></section>
        </div>
        <section class="card history-card"><div class="section-heading"><div><h2>Recent sessions</h2><p>Your comfort, with a little more context.</p></div><button class="text-button" data-page="history">View all sessions <svg aria-hidden="true" class="icon"><use href="#arrow"/></svg></button></div><div id="recent-sessions"></div></section>
        <footer><svg aria-hidden="true" class="icon"><use href="#info"/></svg>Estimates help you spot habits. Actual consumption varies with your room and compressor load.<button class="text-button" data-action="method">How we estimate ↗</button></footer>
    </div>
    <div class="page" id="page-history" hidden><section class="page-heading"><div><div class="greeting">YOUR ENERGY JOURNAL</div><h1>Your cooling history<span>.</span></h1><p>Every session, saved with its estimated energy and cost.</p></div><a class="btn btn-white" href="/api/export"><svg aria-hidden="true" class="icon"><use href="#download"/></svg>Export CSV</a></section><section class="card"><div class="history-tools"><label>Filter by month<input type="month" id="history-month"></label><button class="text-button" id="clear-filter">Show all</button><span id="filtered-total"></span></div><div id="all-sessions"></div></section></div>
    <div class="page" id="page-settings" hidden><section class="page-heading"><div><div class="greeting">YOUR HOME, YOUR SETTINGS</div><h1>Fine-tune your estimates<span>.</span></h1><p>Manage your electricity rate, power assumptions, and shared access.</p></div></section><div class="settings-layout">
<form id="rate-form" class="card rate-settings-card" aria-labelledby="rate-settings-heading">
    <div class="section-heading"><div><h2 id="rate-settings-heading">Update electricity rate</h2><p>Davao Light · residential</p></div><svg class="icon" aria-hidden="true"><use href="#bolt"/></svg></div>
    <p class="field-help" id="saved-rate-summary"></p>
    <div class="form-fields">
        <label for="electricity-rate">New rate per kWh (₱)</label><input id="electricity-rate" type="number" step="0.0001" min="0.01" max="100" name="rate" inputmode="decimal" aria-describedby="electricity-rate-help" required>
        <div class="field-grid"><label>Billing period starts<input type="date" name="rate_from" required></label><label>Billing period ends<input type="date" name="rate_until" required></label></div>
        <p class="field-help" id="electricity-rate-help">Enter the overall residential rate from your Davao Light announcement or bill, in pesos per kWh.</p>
        <p class="info-box" id="rate-cost-example" aria-live="polite" aria-atomic="true"></p>
        <p class="field-help">Save the rate once. New session calculations will use it automatically. Completed sessions, a timer already running, and an estimate you have already reviewed keep their saved rate. A rate change affects peso cost; estimated kWh stays the same.</p>
        <a class="text-button" href="https://www.davaolight.com/customer-services/faqs-rates" target="_blank" rel="noopener">Check Davao Light rates ↗</a>
        <div class="form-error" id="rate-error" role="alert" hidden></div><p id="rate-message" role="status"></p>
        <button class="btn btn-primary" id="save-rate" type="submit">Save electricity rate<svg class="icon" aria-hidden="true"><use href="#check"/></svg></button>
    </div>
</form>
<form id="settings-form" class="power-settings-form"><section class="card"><div class="section-heading"><div><h2>Power assumptions</h2><p>Adjust with measured data when available.</p></div><svg aria-hidden="true" class="icon"><use href="#settings"/></svg></div><div class="form-fields"><div class="info-box">Your label confirms 1,030 W normal and 1,250 W maximum. Settled power below is an assumption. Eco and normal start equal because this unit’s Eco savings have not been measured.</div><div class="field-grid"><label>Settled power, normal (W)<input type="number" name="normal_watts" min="50" max="1250" required></label><label>Settled power, Eco (W)<input type="number" name="eco_watts" min="50" max="1250" required></label><label>Warm-room cooldown (min)<input type="number" name="cooldown_minutes" min="0" max="120" required></label><label>Temperature effect (% per °C)<input type="number" name="temperature_percent_per_degree" min="0" max="10" step="0.1" required></label><label>Scenario spread (±%)<input type="number" name="uncertainty_percent" min="10" max="80" required></label></div><p class="field-help">Comfortable: half the cooldown time. Warm: full time. Very hot: 1.5×. Settled power is based on 26°C and adjusts by the chosen percentage per degree. Set it to 0 to turn off the adjustment.</p></div></section><section class="card"><div class="section-heading"><h2>Monthly AC budget</h2></div><label>Target spending (₱)<input id="monthly-budget" name="monthly_budget" type="number" min="0" max="1000000" step="0.01" inputmode="decimal"></label><p class="field-help">Leave blank or enter 0 to turn off the budget. The overview counts completed sessions in the current Philippine calendar month.</p></section><div class="settings-actions"><span id="settings-message" role="status"></span><button class="btn btn-primary" type="submit">Save settings<svg aria-hidden="true" class="icon"><use href="#check"/></svg></button></div></form></div>
<section class="card household-panel" id="household-panel">
    <div class="section-heading"><div><h2>One AC, together</h2><p>Invite your household to the same cooling journal.</p></div><svg aria-hidden="true" class="icon"><use href="#home"/></svg></div>
    <p class="household-intro">You and your invited family can see the same sessions, start or stop the timer, and record Eco mode. Changes sync while the app is open.</p>
    @if(config('journal.require_login'))
    <div class="household-layout">
        <div><h3>People with access</h3><div id="household-members" class="household-list" aria-live="polite"><p class="field-help">Open this section to load your household.</p></div></div>
        <div>
            @if(auth()->user()?->isJournalOwner())
            <h3>Invite someone</h3>
            <p class="field-help">Enter their email, then share the private invitation link with them. They’ll choose their own password.</p>
            <form id="invite-form" class="invite-form"><label>Email address<input id="invite-email" type="email" name="email" maxlength="254" placeholder="Your brother’s email" required></label><button class="btn btn-primary" type="submit">Create invite link</button></form>
            <div id="invite-error" class="form-error" role="alert" hidden></div>
            <div id="invite-result" class="invite-result" role="status" hidden></div>
            <div class="household-invites"><h3>Pending invitations</h3><div id="household-invites" class="household-list"></div></div>
            @else
            <p class="household-member-note">You share this AC with your household. Only the journal owner can invite or remove people.</p>
            @endif
        </div>
    </div>
    @else
    <p class="household-member-note">Household invitations are available in the online app with sign-in enabled. On your home Wi-Fi, open this PC’s app address to share this local journal.</p>
    @endif
</section>
<section class="card home-guide"><h2>{{ config('journal.hosted') ? 'Your journal, wherever you are' : 'Made for your home' }}</h2>@if(config('journal.hosted'))<p>Your journal is saved in a hosted database. Sign in on your phone or PC to see the same sessions. Your PC does not need to stay on.</p><p>On Android, use your browser’s Install app or Add to Home screen option for easy access.</p>@else<p>Your journal lives in a SQLite database on this PC. Both devices see the same records when your Android opens the PC’s local network address on home Wi-Fi. Keep the PC and app server running.</p><p>A home-screen shortcut works on Android. Full PWA installation needs HTTPS (or localhost); the ordinary home Wi-Fi browser app works over HTTP.</p>@endif<button class="text-button" data-action="method">Read the estimation method <svg aria-hidden="true" class="icon"><use href="#arrow"/></svg></button></section></div>
</main>
<dialog id="eco-dialog" class="modal" aria-labelledby="eco-heading">
    <button class="modal-close icon-button" data-close="eco-dialog" aria-label="Close Eco dialog"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button>
    <span class="modal-symbol"><svg aria-hidden="true"><use href="#leaf"/></svg></span><span class="eyebrow green">A SMALL DETAIL THAT HELPS</span>
    <h2 id="eco-heading">Track Eco on and off</h2><p id="eco-current"></p>
    <form id="eco-form">
        <div id="eco-timeline-rows"></div>
        <div class="eco-history-actions"><button type="button" id="add-eco-change" class="text-button">Add an Eco change</button><button type="button" id="clear-eco-changes" class="text-button">Clear all Eco changes</button></div>
        <p class="field-help" id="eco-help"></p><p class="field-help">Remove an incorrect entry, or clear all entries if Eco was never used. Changes affect the estimate only after you save.</p>
        <div class="form-error" id="eco-error" role="alert" hidden></div><button type="button" class="btn btn-white full-width" data-review-latest hidden>Review latest session</button>
        <button type="submit" id="save-eco-history" class="btn btn-primary full-width">Review estimate</button><button type="button" id="no-eco" class="text-button full-width">I didn’t use Eco mode</button>
    </form>
</dialog>
<template id="eco-change-row"><div class="eco-change-row"><label>Time of change (PHT)<input type="datetime-local" step="1" data-eco-time required></label><label>Eco setting<select data-eco-enabled><option value="true">On</option><option value="false">Off</option></select></label><button type="button" class="text-button" data-remove-eco-change>Remove</button></div></template>
<dialog id="result-dialog" class="modal result-modal" aria-labelledby="result-heading"><button class="modal-close icon-button" data-close="result-dialog" aria-label="Close estimate"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button><span class="eyebrow green">YOUR SESSION AT A GLANCE</span><h2 id="result-heading">Your cooling estimate</h2><div id="result-content"></div><div class="form-error" id="result-error" role="alert" hidden></div><button type="button" class="btn btn-white full-width" data-review-latest hidden>Review latest session and replace draft</button><button type="button" class="btn btn-white full-width" id="review-estimate" hidden>Review estimate again</button><div class="modal-actions"><button class="btn btn-white" data-close="result-dialog">Back</button><button class="btn btn-primary" id="save-session">Save session <svg aria-hidden="true" class="icon"><use href="#check"/></svg></button></div></dialog>
<dialog id="detail-dialog" class="modal result-modal" aria-labelledby="detail-heading"><button class="modal-close icon-button" data-close="detail-dialog" aria-label="Close session details"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button><span class="eyebrow green">FROM YOUR COOLING JOURNAL</span><h2 id="detail-heading">Session details</h2><div id="detail-content"></div><div class="modal-actions"><button class="btn btn-white" id="delete-session"><svg aria-hidden="true" class="icon"><use href="#trash"/></svg>Delete</button><button class="btn btn-primary" id="edit-session"><svg aria-hidden="true" class="icon"><use href="#edit"/></svg>Edit session</button></div></dialog>
<dialog id="confirm-dialog" class="modal" aria-labelledby="confirm-title"><h2 id="confirm-title">Delete this session?</h2><p id="confirm-copy">This removes the session from your journal and totals.</p><div class="form-error" id="confirm-error" role="alert" hidden></div><button type="button" class="btn btn-white full-width" data-review-latest hidden>Review latest session</button><div class="modal-actions"><button class="btn btn-white" data-close="confirm-dialog">Keep session</button><button class="btn btn-danger" id="confirm-delete">Delete session</button></div></dialog>
<dialog id="stop-dialog" class="modal" aria-labelledby="stop-heading"><button class="modal-close icon-button" data-close="stop-dialog" aria-label="Close stop dialog"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button><h2 id="stop-heading">Finish your cooling session</h2><p>Stop now, or enter when you turned the AC off if you forgot to stop the timer.</p><form id="stop-form"><label>When did you turn it off?<select id="stop-choice"><option value="now">Just now</option><option value="earlier">Earlier — enter a time</option></select></label><label id="stop-time-label" hidden>AC turned off<input id="stop-time" type="datetime-local" step="1"><span class="field-help">Any changes recorded after this time will be left out of the session.</span></label><div class="form-error" id="stop-error" role="alert" hidden></div><button class="btn btn-primary full-width" type="submit">Stop & save session <svg aria-hidden="true" class="icon"><use href="#check"/></svg></button></form></dialog>
<dialog id="method-dialog" class="modal method-modal" aria-labelledby="method-heading"><button class="modal-close icon-button" data-close="method-dialog" aria-label="Close estimation method"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button><span class="eyebrow green">A LITTLE TRANSPARENCY</span><h2 id="method-heading">How your estimate works</h2><p>Energy (kWh) = electrical input (W) ÷ 1,000 × hours. Cost = estimated kWh × the saved Davao Light rate.</p><div class="method-step"><span>01</span><div><h3>Cooling the room</h3><p>We assume the label’s normal 1,030 W during initial cooling. The default period is 10, 20, or 30 minutes for comfortable, warm, or very hot rooms. These durations are editable modelling assumptions.</p></div></div><div class="method-step"><span>02</span><div><h3>Keeping it comfortable</h3><p>After cooldown, we use your assumed average input: initially 670 W for both normal and Eco. Eco timing is logged, but no savings are promised. Use measured average power to refine these settings.</p></div></div><div class="method-step"><span>03</span><div><h3>A range, with context</h3><p>The default range is ±35%, capped at 1,250 W × hours. This is an illustrative scenario range, not a tested accuracy interval or a guaranteed minimum/maximum. Your actual usage can fall outside it.</p></div></div><p>For new estimates, CoolMeter divides the session at every logged temperature change. After initial cooldown, each degree below 26°C increases the assumed settled input, and each degree above 26°C decreases it. The default is 5% per degree, adjustable in Settings. This is a modelling assumption. Fan speed is recorded for reference. Billing rates are dated, manually maintained, and saved per session. Monthly/day totals split overnight sessions at Philippine midnight. Running sessions are separate until stopped.</p><p class="info-box">This is a personal estimate of your AC’s energy cost, not a prediction of your full electricity bill. Meter readings are needed to measure actual consumption.</p></dialog>
<template id="temperature-change-row">
    <div class="temperature-change-row">
        <label>Time of change (PHT)<input type="datetime-local" step="1" data-change-time></label>
        <label>New target (°C)<input type="number" min="16" max="30" step="1" inputmode="numeric" data-change-temperature></label>
        <button type="button" class="text-button" data-remove-temperature-change>Remove</button>
    </div>
</template>
<dialog id="temperature-dialog" class="modal" aria-labelledby="temperature-dialog-heading">
    <button class="modal-close icon-button" data-close="temperature-dialog" aria-label="Close temperature dialog"><svg aria-hidden="true" class="icon"><use href="#close"/></svg></button>
    <h2 id="temperature-dialog-heading">Log a temperature change</h2>
    <p>Enter the new setting and when you changed it on the AC.</p>
    <p class="info-box" id="live-legacy-calculation-note" hidden></p>
    <form id="temperature-form">
        <div class="field-grid">
            <label>New target (°C)<input type="number" id="live-target-temperature" min="16" max="30" step="1" inputmode="numeric" required></label>
            <label>When did you change it?<select id="temperature-time-choice"><option value="now">Just now</option><option value="earlier">Earlier</option></select></label>
            <label class="full" id="temperature-time-label" hidden>Time of change (PHT)<input id="temperature-time" type="datetime-local" step="1"></label>
        </div>
        <div class="form-error" id="temperature-error" role="alert" hidden></div>
        <button class="btn btn-primary full-width" type="submit">Save temperature change</button>
    </form>
</dialog>
<div id="toast" class="toast" role="status" hidden></div>
<div id="load-error" class="load-error" role="alert" hidden><span id="load-error-text"></span><button class="btn btn-white" id="retry-load">Retry</button></div>
</body></html>
