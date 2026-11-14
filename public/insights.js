(() => {
    'use strict';

    const monthFormat = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        month: 'long',
        year: 'numeric'
    });
    const pesoFormat = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const energyFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 3 });

    function runtimeLabel(hours) {
        const minutes = Math.round(hours * 60);
        if (minutes === 0) return '<1 min';

        const fullHours = Math.floor(minutes / 60);
        const remaining = minutes % 60;
        if (fullHours === 0) return `${remaining} min`;
        if (remaining === 0) return `${fullHours} hr`;
        return `${fullHours} hr ${remaining} min`;
    }

    function renderBudget(state) {
        const budget = Math.round(Number(state.settings?.monthly_budget ?? 0) * 100);
        const spent = Math.round(Number(state.month?.cost ?? 0) * 100);
        const hasBudget = budget > 0;
        document.getElementById('budget-empty').hidden = hasBudget;
        document.getElementById('budget-details').hidden = !hasBudget;
        document.getElementById('budget-settings').textContent = hasBudget ? 'Edit budget' : 'Set budget';
        if (!hasBudget) return;

        const budgetLabel = pesoFormat.format(budget / 100);
        const spentLabel = pesoFormat.format(spent / 100);
        const progress = document.getElementById('budget-progress');
        progress.max = budget;
        progress.value = Math.min(spent, budget);
        progress.setAttribute('aria-valuetext', `${spentLabel} estimated out of ${budgetLabel}`);
        progress.classList.toggle('budget-limit-reached', spent >= budget);
        document.getElementById('budget-total').textContent = `${spentLabel} of ${budgetLabel} estimated`;

        const difference = pesoFormat.format(Math.abs(budget - spent) / 100);
        const status = document.getElementById('budget-remaining');
        if (spent > budget) {
            status.textContent = `${difference} over budget`;
        } else if (spent === budget) {
            status.textContent = 'Budget reached';
        } else {
            status.textContent = `${difference} left in your budget`;
        }
    }

    function renderTemperatureComparison(comparison) {
        const list = document.getElementById('temperature-comparison');
        const template = document.getElementById('temperature-comparison-template');
        const rows = comparison.filter(row => Number(row.hours) > 0)
            .sort((first, second) => first.temperature - second.temperature);
        const entries = document.createDocumentFragment();
        for (const row of rows) {
            const entry = template.content.cloneNode(true);
            entry.querySelector('[data-temperature]').textContent = `${Number(row.temperature)}°C`;
            entry.querySelector('[data-runtime]').textContent = runtimeLabel(Number(row.hours));
            entry.querySelector('[data-energy]').textContent = `${energyFormat.format(Number(row.kwh))} kWh`;
            entry.querySelector('[data-hourly-cost]').textContent = pesoFormat.format(row.cost / row.hours);
            entries.append(entry);
        }

        const hasEntries = rows.length > 0;
        list.replaceChildren(entries);
        list.hidden = !hasEntries;
        document.getElementById('temperature-comparison-empty').hidden = hasEntries;
        document.getElementById('temperature-comparison-note').hidden = !hasEntries;
    }

    window.renderCoolingInsights = (state) => {
        const month = monthFormat.format(new Date(state.server_now));
        document.querySelectorAll('[data-insight-month]').forEach(label => {
            label.textContent = `${month} · completed sessions`;
        });
        renderBudget(state);
        renderTemperatureComparison(state.temperature_comparison ?? []);
    };
})();
