(() => {
    'use strict';

    const timeFormat = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit', second: '2-digit'
    });
    const dayFormat = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila', month: 'short', day: 'numeric'
    });
    const numberFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 });
    const pesoFormat = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const escape = value => String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[character]));
    const icon = name => `<svg class="icon" aria-hidden="true"><use href="#${name}"/></svg>`;

    function date(value) {
        if (value === null || value === undefined || value === '') return null;
        if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/.test(value)) {
            value += '+08:00';
        }
        const parsed = new Date(value);
        return Number.isFinite(parsed.getTime()) ? parsed : null;
    }

    function target(value) {
        const parsed = Number(value);
        return Number.isInteger(parsed) && parsed >= 16 && parsed <= 30 ? parsed : null;
    }

    function runtime(value) {
        const minutes = Math.max(0, Math.round(Number(value) * 60));
        if (!Number.isFinite(minutes)) return '';
        if (minutes < 1) return 'under 1 min';
        return [minutes >= 60 ? `${Math.floor(minutes / 60)} hr` : '', minutes % 60 ? `${minutes % 60} min` : '']
            .filter(Boolean).join(' ');
    }

    function estimateSummary(record) {
        const energy = Number(record.estimate?.kwh);
        const cost = Number(record.estimate?.cost);
        if (!Number.isFinite(energy) || !Number.isFinite(cost)) return '';
        return `${numberFormat.format(energy)} kWh · ${pesoFormat.format(cost)} estimated`;
    }

    // The overview and detail dialogs use the same chronological, recorded events.
    function timelineEvents(record, cutoff = null) {
        if (!record) return [];
        const start = date(record.started_at);
        if (!start) return [];
        const end = date(record.ended_at);
        const until = end ?? date(cutoff);
        const events = [{
            at: start.toISOString(), type: 'start', order: 0, icon: 'play', title: 'Session started',
            detail: [target(record.temperature) !== null ? `${target(record.temperature)}°C` : '',
                record.fan ? `${record.fan} fan` : '',
                record.started_by_name ? `Started by ${record.started_by_name}`
                    : record.logged_by_name ? `Logged by ${record.logged_by_name}` : ''].filter(Boolean).join(' · ')
        }];
        const withinSession = at => at && at >= start && (!until || (end ? at < until : at <= until));

        for (const change of record.temperature_changes ?? []) {
            const at = date(change.at);
            const temperature = target(change.temperature);
            if (!withinSession(at) || temperature === null) continue;
            events.push({ at: at.toISOString(), type: 'temperature', order: 1, icon: 'thermometer',
                title: `Target changed to ${temperature}°C`, detail: 'Recorded temperature change', temperature });
        }

        const eco = Array.isArray(record.eco_changes) ? record.eco_changes
            : record.eco_changes == null && record.eco_at ? [{ at: record.eco_at, enabled: true, legacy: true }] : [];
        for (const change of eco) {
            const recordedAt = date(change.at);
            // The estimator preserves old Eco-on times before the session as on from its start.
            const inherited = change.legacy && recordedAt && recordedAt < start;
            const at = inherited ? start : recordedAt;
            if (!withinSession(at) || ![true, false, 0, 1, '0', '1', 'true', 'false'].includes(change.enabled)) continue;
            const enabled = [true, 1, '1', 'true'].includes(change.enabled);
            events.push({ at: at.toISOString(), type: 'eco', order: 2, icon: 'leaf', enabled,
                title: inherited ? 'Eco already on at session start' : `Eco turned ${enabled ? 'on' : 'off'}`,
                detail: inherited
                    ? `Saved legacy Eco-on time: ${dayFormat.format(recordedAt)} · ${timeFormat.format(recordedAt)} PHT. Applied from session start.`
                    : 'Recorded Eco setting' });
        }

        if (end && end >= start) {
            events.push({ at: end.toISOString(), type: 'stop', order: 3, icon: 'stop', title: 'Session ended',
                detail: [record.stopped_by_name ? `Stopped by ${record.stopped_by_name}` : '',
                    estimateSummary(record)].filter(Boolean).join(' · ') });
        }

        return events.sort((first, second) => new Date(first.at) - new Date(second.at) || first.order - second.order);
    }

    function eventMarkup(event, compact = false) {
        const at = date(event.at);
        return `<li class="${compact ? 'activity-event' : 'event-item'} event-${event.type}">
            <span class="${compact ? 'activity-event-dot' : 'event-icon'}" aria-hidden="true">${compact ? '' : icon(event.icon)}</span>
            <div class="event-copy"><strong class="event-type">${escape(event.title)}</strong>
                ${!compact && event.detail ? `<p class="event-detail">${escape(event.detail)}</p>` : ''}
                <time class="event-time" datetime="${escape(event.at)}">${escape(dayFormat.format(at))} · ${escape(timeFormat.format(at))} PHT</time>
            </div>
        </li>`;
    }

    function timelineMarkup(record) {
        const events = timelineEvents(record);
        if (!events.length) return '';
        return `<section class="recorded-timeline"><h3>Session timeline</h3>
            <p class="field-help">The settings you recorded, in order. All times are Philippine time.</p>
            <ol class="event-timeline" aria-label="Recorded session timeline">${events.map(event => eventMarkup(event)).join('')}</ol>
        </section>`;
    }

    function sessionMarkup(record, active, expanded, cutoff) {
        const start = date(record.started_at);
        const events = timelineEvents(record, cutoff);
        const changes = events.filter(event => event.type === 'temperature');
        const latestTarget = changes.at(-1)?.temperature ?? target(record.temperature);
        const heading = active ? 'Cooling session in progress' : 'Cooling session saved';
        const meta = [start ? `${dayFormat.format(start)} · ${timeFormat.format(start)} PHT` : '',
            active ? 'Running timer' : runtime(record.estimate?.hours),
            latestTarget !== null ? `${latestTarget}°C last recorded target` : ''].filter(Boolean).join(' · ');
        const recentEvents = events.slice(-5);
        const id = Number(record.id);
        return `<li class="activity-item${active ? ' is-running' : ''}">
            <span class="activity-icon" aria-hidden="true">${icon(active ? 'snow' : 'clock')}</span>
            <div class="activity-copy"><div class="activity-topline"><strong>${heading}</strong>
                <span class="activity-status">${active ? 'Recording' : 'Saved'}</span></div>
                <p class="activity-meta">${escape(meta)}</p>
                ${!active && estimateSummary(record) ? `<p class="activity-summary">${escape(estimateSummary(record))}</p>` : ''}
                ${expanded ? `<ol class="activity-events" aria-label="Latest recorded changes">${recentEvents.map(event => eventMarkup(event, true)).join('')}</ol>
                    ${events.length > 5 ? `<p class="activity-meta">Showing the latest 5 of ${events.length} recorded events.</p>` : ''}` : ''}
                ${!active && Number.isSafeInteger(id) && id > 0 ? `<button type="button" class="text-button activity-view" data-detail="${id}">View session ${icon('arrow')}</button>` : ''}
            </div>
        </li>`;
    }

    function coolingNote(state) {
        if (state.active) {
            const events = timelineEvents(state.active, state.server_now);
            const temperature = events.filter(event => event.type === 'temperature').at(-1)?.temperature ?? target(state.active.temperature);
            const eco = events.filter(event => event.type === 'eco').at(-1)?.enabled ?? false;
            return { text: `${temperature !== null ? `${temperature}°C` : 'Cooling'} is your last recorded target.`,
                caption: `Eco is recorded ${eco ? 'on' : 'off'}. Log changes when you make them on your AC; the running estimate uses this session’s saved assumptions.` };
        }

        const comparison = [...(state.temperature_comparison ?? [])]
            .filter(row => target(row.temperature) !== null && Number(row.hours) > 0)
            .sort((first, second) => Number(second.hours) - Number(first.hours) || Number(first.temperature) - Number(second.temperature));
        if (comparison.length) {
            const preferred = comparison[0];
            return { text: `${target(preferred.temperature)}°C is your most-used target this month.`,
                caption: `${runtime(preferred.hours)} in completed sessions. Estimated use also reflects room conditions, Eco settings, and each session’s saved assumptions.` };
        }

        const latest = [...(state.sessions ?? [])].sort((first, second) => (date(second.started_at)?.getTime() ?? 0) - (date(first.started_at)?.getTime() ?? 0))[0];
        if (latest && estimateSummary(latest)) {
            return { text: `Your last session used an estimated ${numberFormat.format(Number(latest.estimate.kwh))} kWh.`,
                caption: `${runtime(latest.estimate.hours)} recorded · ${pesoFormat.format(Number(latest.estimate.cost))} estimated. Each new session adds to your cooling story.` };
        }
        return { text: 'Your first cooling session starts the story.',
            caption: 'Record time, temperature, and Eco changes to see your estimated energy use and cost take shape.' };
    }

    function renderActivity(state) {
        if (!state) return;
        const list = document.getElementById('activity-list');
        const empty = document.getElementById('activity-empty');
        const completed = [...(state.sessions ?? [])]
            .filter(record => date(record.started_at))
            .sort((first, second) => date(second.started_at) - date(first.started_at))
            .slice(0, 4);
        const records = [...(state.active ? [{ record: state.active, active: true }] : []),
            ...completed.map(record => ({ record, active: false }))];
        if (list) {
            list.innerHTML = records.map(({ record, active }, index) => sessionMarkup(record, active, index === 0, state.server_now)).join('');
            list.hidden = !records.length;
        }
        if (empty) empty.hidden = records.length > 0;

        const note = coolingNote(state);
        const noteText = document.getElementById('cooling-note-text');
        const noteCaption = document.getElementById('cooling-note-caption');
        if (noteText) noteText.textContent = note.text;
        if (noteCaption) noteCaption.textContent = note.caption;
    }

    const api = { timelineEvents, timelineMarkup, coolingNote, runtime, renderActivity };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    if (typeof window !== 'undefined') {
        window.renderCoolingActivity = renderActivity;
        window.coolingTimelineMarkup = timelineMarkup;
        window.coolingTimelineEvents = timelineEvents;
    }
})();
