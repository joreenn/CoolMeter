# CoolMeter design system

A home AC energy and cost journal for PC and Android browsers. Laravel 12, Blade and vanilla JavaScript.

## Direction
A cooling workspace with clear estimated cost, kWh, runtime, a recognizable window AC and selected target. Solid surfaces, outline icons, visible labels, clear focus rings and spacious forms. The interface must not imply a physical AC connection or measured consumption.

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
Desktop navy sidebar248px (218px below1280px). Content maximum1680px. Overview opens with a full-width illustrated room and interactive target dial, followed by monthly totals, a running session, entry form and contextual cooling note/rate panel, insights, an interactive energy explorer, chronological activity, and recent history. Mobile at800px switches to brand header and three bottom navigation tabs with safe-area clearance. At580px forms stack and session tables become cards. Dialogs stay inside the viewport and scroll internally.

## Behavior
Preserve every estimation contract, preview token, session revision, household permission and saved session. Use estimated usage, recorded Eco and selected target wording. Keep CSRF, password-manager support, semantic native inputs and keyboard navigation. Reduced motion disables decorative airflow. No new UI library or remote font requests.

## Validation
Check desktop, tablet,375px and320px phone in light/dark and landscape. Verify manual review/save; live temperature/Eco/stop; history/details/edit; independent rate/power saves; account/setup/invitation/offline; focus visibility, labels, hidden states and contrast. Asset cache version15.

## Cooling space interactions
The illustrated window AC follows the session target. The room scene reflects the recorded starting warmth and fan label. A native 16–30°C range slider and 44px target buttons update the form and illustration together. While a live session runs, the dial shows its last recorded target; later changes use the existing timed-change dialog to preserve earlier intervals. The illustration explicitly does not control a physical AC.

The seven-day explorer switches between saved estimated kWh and pesos and selects a day with native buttons or arrow/Home/End keys. Selection persists across refreshes. Its numerical summary accompanies the visual chart. Activity shows real start, temperature, Eco and end events in Philippine time; details show the full chronological timeline and retain interval energy breakdowns. Contextual notes come from saved data, with honest empty states.

Airflow animates only during a running session. Dial transitions and airflow respect reduced motion. The room, dial, explorer and activity use local CSS/JavaScript without external assets or new dependencies. Check live-target updates, manual form ownership, edits, keyboard chart selection and 320px through desktop layouts.
