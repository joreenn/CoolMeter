<div class="cooling-insights">
    <section class="card insight-card" aria-labelledby="budget-heading">
        <div class="section-heading insight-heading">
            <div>
                <h2 id="budget-heading">Monthly AC budget</h2>
                <p data-insight-month>Completed sessions this month</p>
            </div>
            <button id="budget-settings" class="text-button" type="button" data-page="settings">Set budget</button>
        </div>
        <p id="budget-empty" class="insight-note">Set a budget in pesos to track your estimated AC spending.</p>
        <div id="budget-details" hidden>
            <p id="budget-total" class="budget-status"></p>
            <progress id="budget-progress" class="budget-progress" value="0" max="1" aria-label="Estimated monthly AC spending"></progress>
            <p id="budget-remaining" class="insight-note"></p>
        </div>
    </section>

    <section class="card insight-card" aria-labelledby="temperature-comparison-heading">
        <div class="section-heading">
            <div>
                <h2 id="temperature-comparison-heading">Cooling by temperature</h2>
                <p data-insight-month>Completed sessions this month</p>
            </div>
        </div>
        <p id="temperature-comparison-empty" class="insight-note">Complete a session this month to see your time and estimated cost at each temperature.</p>
        <ul id="temperature-comparison" class="temperature-comparison" role="list" hidden></ul>
        <p id="temperature-comparison-note" class="insight-note" hidden>Sessions without recorded changes use their saved temperature. Estimated cost per hour also reflects room conditions, Eco mode, and the saved electricity rate.</p>
        <template id="temperature-comparison-template">
            <li class="temperature-comparison-entry">
                <h3 data-temperature></h3>
                <dl class="temperature-metrics">
                    <div>
                        <dt>Runtime</dt>
                        <dd data-runtime></dd>
                    </div>
                    <div>
                        <dt>Energy used</dt>
                        <dd data-energy></dd>
                    </div>
                    <div>
                        <dt>Est. cost/hour</dt>
                        <dd data-hourly-cost></dd>
                    </div>
                </dl>
            </li>
        </template>
    </section>
</div>
