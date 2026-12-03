(() => {
    'use strict';

    const shortDate = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', weekday: 'short' });
    const fullDate = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    const energyFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 3 });
    const moneyFormat = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const svgNamespace = 'http://www.w3.org/2000/svg';

    let root = null;
    let days = [];
    let selectedDate = null;
    let metric = 'kwh';
    let drawnSignature = null;

    const amount = value => Number.isFinite(Number(value)) ? Math.max(0, Number(value)) : 0;
    const atNoon = date => new Date(date + 'T12:00:00+08:00');

    function runtime(hours) {
        if (hours <= 0) return '0 min';
        const minutes = Math.round(hours * 60);
        if (minutes === 0) return '<1 min';
        const whole = Math.floor(minutes / 60);
        const rest = minutes % 60;
        return [whole ? whole + ' hr' : '', rest ? rest + ' min' : ''].filter(Boolean).join(' ');
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function svgElement(tag, attributes) {
        const node = document.createElementNS(svgNamespace, tag);
        for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, String(value));
        return node;
    }

    function description(day) {
        return fullDate.format(atNoon(day.date)) + ': ' + energyFormat.format(day.kwh) + ' kWh, '
            + moneyFormat.format(day.cost) + ' estimated, ' + runtime(day.hours) + ' cooling';
    }

    function drawChart() {
        const chart = root.querySelector('#energy-explorer-chart');
        if (!chart) return;
        const focusedDate = chart.contains(document.activeElement) ? document.activeElement.dataset.energyDate : null;
        const plot = element('div', 'explorer-plot');
        plot.dataset.metric = metric;

        const ceiling = Math.max(metric === 'cost' ? 1 : 0.1, ...days.map(day => day[metric])) * 1.15;
        if (days.length) {
            // A real-data trend joins the same daily values as the selectable bars.
            const width = days.length * 100;
            const points = days.map((day, index) => [index * 100 + 50, 200 - day[metric] / ceiling * 200]);
            const trend = svgElement('svg', { class: 'energy-trend', viewBox: '0 0 ' + width + ' 200', preserveAspectRatio: 'none', 'aria-hidden': 'true', focusable: 'false' });
            const line = points.map(([x, y], index) => (index ? 'L' : 'M') + x + ' ' + y).join(' ');
            trend.append(
                svgElement('path', { class: 'energy-trend-area', d: line + ' L' + points.at(-1)[0] + ' 200 L' + points[0][0] + ' 200 Z' }),
                svgElement('path', { class: 'energy-trend-line', d: line })
            );
            points.forEach(([cx, cy], index) => {
                const point = svgElement('circle', { class: 'energy-trend-point', cx, cy, r: 4 });
                point.dataset.energyPoint = days[index].date;
                trend.append(point);
            });
            plot.append(trend);
        }

        const choices = element('div', 'energy-days');
        choices.setAttribute('role', 'group');
        choices.setAttribute('aria-label', 'Choose a day to see its estimated energy and cost');
        for (const day of days) {
            const button = element('button', 'energy-day');
            button.type = 'button';
            button.dataset.energyDate = day.date;
            button.setAttribute('aria-label', description(day));
            button.title = description(day);
            button.style.setProperty('--day-level', (day[metric] / ceiling * 100).toFixed(3) + '%');

            const value = element('span', 'energy-day-value', metric === 'cost' ? moneyFormat.format(day.cost) : energyFormat.format(day.kwh) + ' kWh');
            value.setAttribute('aria-hidden', 'true');
            const track = element('span', 'energy-day-track');
            track.setAttribute('aria-hidden', 'true');
            const fill = element('span', 'energy-day-fill');
            fill.style.height = (day[metric] / ceiling * 100).toFixed(3) + '%';
            track.append(fill);
            const label = element('span', 'energy-day-label', shortDate.format(atNoon(day.date)));
            label.setAttribute('aria-hidden', 'true');
            button.append(value, track, label);
            choices.append(button);
        }
        plot.append(choices);
        chart.replaceChildren(plot);
        if (focusedDate) {
            const focusTarget = [...chart.querySelectorAll('[data-energy-date]')].find(button => button.dataset.energyDate === focusedDate);
            focusTarget?.focus({ preventScroll: true });
        }
    }

    function updateSelection() {
        const selected = days.find(day => day.date === selectedDate);
        for (const button of root.querySelectorAll('[data-energy-date]')) {
            const active = button.dataset.energyDate === selectedDate;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('is-selected', active);
        }
        for (const point of root.querySelectorAll('[data-energy-point]')) {
            point.classList.toggle('is-selected', point.dataset.energyPoint === selectedDate);
        }
        for (const button of root.querySelectorAll('[data-energy-metric]')) {
            const active = button.dataset.energyMetric === metric;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('is-selected', active);
        }

        const fields = {
            'energy-selected-date': selected ? fullDate.format(atNoon(selected.date)) : 'Choose a day',
            'energy-selected-kwh': energyFormat.format(selected?.kwh ?? 0) + ' kWh',
            'energy-selected-cost': moneyFormat.format(selected?.cost ?? 0),
            'energy-selected-hours': runtime(selected?.hours ?? 0),
        };
        for (const [id, text] of Object.entries(fields)) {
            const field = root.querySelector('#' + id);
            if (field && field.textContent !== text) field.textContent = text;
        }
        const empty = root.querySelector('#energy-explorer-empty');
        if (empty) {
            empty.hidden = days.some(day => day.kwh > 0 || day.cost > 0 || day.hours > 0);
            empty.textContent = days.length
                ? 'Your week is ready for its first cooling session. Choose any day to explore, then log a session to bring the chart to life.'
                : 'Complete a cooling session to start exploring your daily energy and cost.';
        }
    }

    function select(date) {
        if (!days.some(day => day.date === date)) return;
        selectedDate = date;
        updateSelection();
    }

    function handleClick(event) {
        const choice = event.target.closest('[data-energy-metric]');
        if (choice && root.contains(choice) && ['kwh', 'cost'].includes(choice.dataset.energyMetric)) {
            metric = choice.dataset.energyMetric;
            drawnSignature = null;
            drawChart();
            updateSelection();
            return;
        }
        const day = event.target.closest('[data-energy-date]');
        if (day && root.contains(day)) select(day.dataset.energyDate);
    }

    function handleFocus(event) {
        const day = event.target.closest('[data-energy-date]');
        if (day && root.contains(day)) select(day.dataset.energyDate);
    }

    function handleKeydown(event) {
        const current = event.target.closest('[data-energy-date]');
        if (!current || !root.contains(current)) return;
        const index = days.findIndex(day => day.date === current.dataset.energyDate);
        let next;
        if (event.key === 'ArrowRight') next = Math.min(days.length - 1, index + 1);
        else if (event.key === 'ArrowLeft') next = Math.max(0, index - 1);
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = days.length - 1;
        else return;
        if (!days[next]) return;
        event.preventDefault();
        select(days[next].date);
        root.querySelectorAll('[data-energy-date]')[next]?.focus({ preventScroll: true });
    }

    function bind(nextRoot) {
        if (root === nextRoot) return;
        if (root) {
            root.removeEventListener('click', handleClick);
            root.removeEventListener('focusin', handleFocus);
            root.removeEventListener('keydown', handleKeydown);
        }
        root = nextRoot;
        drawnSignature = null;
        root.addEventListener('click', handleClick);
        root.addEventListener('focusin', handleFocus);
        root.addEventListener('keydown', handleKeydown);
    }

    window.renderEnergyExplorer = state => {
        const nextRoot = document.getElementById('energy-explorer');
        if (!nextRoot) return;
        bind(nextRoot);
        days = (Array.isArray(state?.week) ? state.week : [])
            .filter(day => typeof day.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(day.date))
            .map(day => ({ date: day.date, kwh: amount(day.kwh), cost: amount(day.cost), hours: amount(day.hours) }))
            .sort((first, second) => first.date.localeCompare(second.date));

        if (!days.some(day => day.date === selectedDate)) {
            selectedDate = [...days].reverse().find(day => day.kwh > 0 || day.cost > 0 || day.hours > 0)?.date
                ?? days.at(-1)?.date ?? null;
        }
        const signature = JSON.stringify([metric, days]);
        if (signature !== drawnSignature) {
            drawChart();
            drawnSignature = signature;
        }
        updateSelection();
    };
})();
