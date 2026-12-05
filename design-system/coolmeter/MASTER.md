# CoolMeter design system

A home AC energy and cost journal for PC and Android browsers. Laravel 12, Blade and vanilla JavaScript.

## Direction
A cooling workspace with clear estimated cost, kWh, runtime, a compact temperature dial and selected target. Solid surfaces, outline icons, visible labels, clear focus rings and spacious forms. The interface must not imply a physical AC connection or measured consumption.

UI UX Pro Max was queried for home energy cooling dashboard, minimal flat dashboard, analytics dashboard colors, keyboard focus modal and Laravel forms. The operations pattern, minimal dashboard style and blue analytics palette fit this product. Glass blur and marketing conversion sections were omitted to respect the user’s legibility and loading concerns. Laravel 13/Inertia-specific results do not apply to this Laravel 12/Blade application.

## Semantic tokens
| Role | Light | Dark |
| --- | --- | --- |
| Background | #f2f7fc | #0b1627 |
| Surface | #ffffff | #12243a |
| Main text | #172e46 | #eef5ff |
| Secondary text | #53677d | #acbfd4 |
| Accent | #0965bd | #91ceff |
| Accent surface | #e9f4ff | #193751 |
| Border | #d8e3ef | #30465f |
| Primary button text | #ffffff | #102c46 |

Native system typography (Segoe UI / Roboto) avoids remote font dependencies. Body and inputs16px; form labels15px; headings23–44px; primary data34–44px. Small text supplements larger primary labels. Use4/8px spacing steps. Cards19–24px radius, controls10–13px. Primary controls48px tall; icon controls44px.

Input borders use #7892ac in light mode and #7591ad in dark mode for visible control boundaries.

## Layout
Desktop navy sidebar248px (218px below1280px). Content maximum1680px. Overview has monthly totals, a running session, one merged session card containing the target dial and entry fields, a contextual cooling note/rate panel, insights, an interactive energy explorer, chronological activity, and recent history. The dashboard room illustration and separate target hero are removed to reduce scrolling. Mobile at800px switches to brand header and three bottom navigation tabs with safe-area clearance. At580px forms stack and session tables become cards. Dialogs stay inside the viewport and scroll internally.

## Behavior
Preserve every estimation contract, preview token, session revision, household permission and saved session. Use estimated usage, recorded Eco and selected target wording. Keep CSRF, password-manager support, semantic native inputs and keyboard navigation. Reduced motion disables decorative transitions. No new UI library or remote font requests.

## Validation
Check desktop, tablet,375px and320px phone in light/dark and landscape. Verify manual review/save; live temperature/Eco/stop; history/details/edit; independent rate/power saves; account/setup/invitation/offline; focus visibility, labels, hidden states and contrast. Asset cache version20.

## Compact session interactions
The starting-temperature dial lives inside the session form, beside room and fan settings on desktop. On phones it becomes a compact row with 44px +/− buttons and a native 16–30°C range slider. The dial is the only starting-temperature field; there is no separate setup button or jump between controls. A status badge identifies live, past-use and edit states. While a live session runs, the dial shows its last recorded target; later changes use the timed-change dialog to preserve earlier intervals.

The seven-day explorer switches between saved estimated kWh and pesos and selects a day with native buttons or arrow/Home/End keys. Selection persists across refreshes. Its numerical summary accompanies the visual chart. Activity shows real start, temperature, Eco and end events in Philippine time; details show the full chronological timeline and retain interval energy breakdowns. Contextual notes come from saved data, with honest empty states.

Dial transitions respect reduced motion. The dial, explorer and activity use local CSS/JavaScript without external assets or new dependencies. Check live-target updates, manual form ownership, edits, keyboard chart selection and 320px through desktop layouts.

The compact merge uses the skill’s form-label and horizontal-overflow UX guidance. Existing API validation keeps drafts and inline errors; Laravel 13/Livewire-specific examples are not applied to this Laravel 12/Blade application. Both themes use the existing semantic tokens, including control-line for visible input boundaries.

Session field legends sit above their bordered surfaces with a 14px gap. Temperature card padding keeps the dial, slider and help text clear of borders. The numeric target and °C have explicit separation. Room cards use at least 12px interior gutters, with separate icon, title and description spacing; mobile rows retain 44px controls and fluid text.

The redundant inner dial caption is omitted. The visible field legend and session status identify the target and running state.

## Product copy
Omit grey subtitles that repeat section headings, control labels, or visible actions. Keep actual dates, runtime/cost data, errors, permission notices, billing-period behavior, overnight/PHT guidance, password requirements, and estimation assumptions. Empty states name the missing data plainly. The idle form has no dial/footer instructions; timed-change and historical-assumption guidance appears only when relevant.
