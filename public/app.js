'use strict';
const $ = (id) => document.getElementById(id);
const icon = (name) => `<svg class="icon" aria-hidden="true"><use href="#${name}"/></svg>`;
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const number = (value, digits = 2) => Number(value || 0).toLocaleString('en-PH', {minimumFractionDigits:digits,maximumFractionDigits:digits});
const money = (value) => '₱' + number(value);
const rateMoney = value => '₱' + Number(value || 0).toLocaleString('en-PH', {minimumFractionDigits:2,maximumFractionDigits:4});
const fmt = (date, options) => new Intl.DateTimeFormat('en-PH', {timeZone:'Asia/Manila',...options}).format(new Date(date));
const dateLabel = (d) => fmt(d,{month:'short',day:'numeric',year:'numeric'});
const timeLabel = (d) => fmt(d,{hour:'numeric',minute:'2-digit'});
const toInput = (date = new Date()) => new Date(new Date(date).getTime() + 8 * 3600000).toISOString().slice(0,19);
const fromInput = (value) => new Date((value.length === 16 ? value + ':00' : value) + '+08:00');
const duration = (hours) => {const minutes=Math.round(hours*60);return `${Math.floor(minutes/60)}h ${minutes%60}m`;};
let state, mode='live', editId=null, pending=null, selectedRecord=null, ecoContext='manual', clockOffset=0, deleteTarget=null;
let toastTimeout, initialLoad=true, loadPromise=null, lastLoadedAt=0, household=null;
let historyView = null, historyPage = 1, historyRequest = 0;
let deletedView = null, deletedRequest = 0;
const restoringSessions = new Set();
let sessionWriteSequence = 0, sessionConfirmation = '';
let rateHistoryRequest = 0;
let temperatureSessionId, stopSessionId, ecoSessionId, editRevision, ecoRevision, deleteRevision;
let editStale=false, ecoRecord=null, conflictTarget=null;
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const draftKey = 'coolmeter-manual-draft';
const draftOwner = $('session-form').dataset.draftOwner;
let manualEcoRows = [];

async function api(path, method = 'GET', body) {
    const attempts = method === 'GET' ? 2 : 1;
    for (let attempt = 1; attempt <= attempts; attempt++) {
        const canRetry = attempt < attempts;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch('/api/' + path, {
                method, credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: body === undefined ? undefined : JSON.stringify(body),
            });
            if (!canRetry || ![502, 503, 504].includes(response.status)) {
                // Await the body here so the timeout covers more than the response headers.
                return await readApiResponse(response);
            }
        } catch (error) {
            if (!controller.signal.aborted && !['AbortError', 'TypeError'].includes(error.name)) throw error;
            if (!canRetry) {
                throw new Error(method === 'GET'
                    ? 'Connection interrupted. Check your internet connection and tap Retry.'
                    : 'Connection interrupted. Refresh to check whether your change was saved before trying again.');
            }
        } finally {
            clearTimeout(timeout);
            controller.abort();
        }
        await new Promise(resolve => setTimeout(resolve, 500));
    }
}

async function readApiResponse(response) {
    if (response.status === 204) return null;
    if (response.status === 401) {
        window.location.assign('/login');
        throw new Error('Please sign in to your journal.');
    }
    if (response.status === 419) throw new Error('Your page session expired. Reload the app before saving.');
    if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
        throw new Error('Your sign-in may have expired. Reload the app to sign in again.');
    }
    let data;
    try {
        data = await response.json();
    } catch (error) {
        if (error.name !== 'SyntaxError') throw error;
        throw new Error('The server returned an unexpected response. Reload the app and try again.');
    }
    if (!response.ok) {
        const error = new Error(data?.errors ? Object.values(data.errors).flat().join(' ')
            : data?.message || 'Something went wrong. Please try again.');
        error.status = response.status;
        error.conflicts = data?.conflicts;
        throw error;
    }
    return data;
}
function errorAt(id, message='') { $(id).textContent=message; $(id).hidden=!message; }
function toast(message) { $('toast').textContent=message;$('toast').hidden=false;clearTimeout(toastTimeout);toastTimeout=setTimeout(()=>$('toast').hidden=true,4500); }
async function busy(button, action, errorId) {
    button.disabled=true; if(errorId) errorAt(errorId);
    try { await action(); } catch(error) {
        if(errorId) errorAt(errorId,error.message);else toast(error.message);
        if(errorId==='result-error' && error.status===422 && pending) {
            delete pending.preview_token;
            $('review-estimate').hidden=false;
        }
        if(error.status===409 || error.status===404) {
            if(editId && ['session-error','result-error','eco-error'].includes(errorId) && !(errorId==='eco-error' && ecoContext==='live')) {
                conflictTarget=editId;
                editStale=true;
                if(pending) delete pending.preview_token;
                $('edit-conflict').hidden=false;
                document.querySelectorAll('[data-review-latest]').forEach(control=>control.hidden=false);
                $('save-session').disabled=true;
            }
            if((errorId==='eco-error' && ecoContext==='live') || errorId==='confirm-error') {
                conflictTarget=errorId==='eco-error'?ecoSessionId:deleteTarget;
                document.querySelectorAll('[data-review-latest]').forEach(control=>control.hidden=false);
            }
            await load().catch(()=>{});
            if(!state?.active) {
                $('stop-dialog').close();
                if (ecoContext === 'live') $('eco-dialog').close();
                $('temperature-dialog').close();
                toast(error.message);
            }
        }
    }
    finally {
        button.disabled=button.id==='session-submit' ? !state||editStale||(mode==='live'&&!!state.active)
            : button.id==='save-session' ? editStale||!pending?.preview_token : false;
    }
}
function showDialog(id) { if(!$(id).open) $(id).showModal(); }
function now() { return new Date(Date.now()+clockOffset); }
function changePage(page) {
    if(!['overview','history','settings'].includes(page)) page='overview';
    document.querySelectorAll('main>.page').forEach(p=>p.hidden=p.id!=='page-'+page);
    document.querySelectorAll('nav .nav-item').forEach(b=>{b.classList.toggle('active',b.dataset.page===page);b.setAttribute('aria-current',b.dataset.page===page?'page':'false');});
    $('page-context').textContent={overview:'Overview',history:'Session history',settings:'Settings'}[page];
    history.replaceState(null,'','#'+page); window.scrollTo({top:0,behavior:'instant'});
    if(page==='settings') loadHousehold().catch(error=>{if($('household-members'))$('household-members').textContent=error.message;});
    if (page === 'history') {
        loadHistory();
        if ($('recently-deleted').open) loadDeletedSessions();
    }
}
function setTemperature(value) {
    value=Math.min(30,Math.max(16,Math.round(Number(value)||26)));
    $('temperature').value=value; $('temp-output').innerHTML=value+'<span>°C</span>';
    $('temp-minus').disabled=value===16; $('temp-plus').disabled=value===30;
    renderACPreview();
}
function renderACPreview() {
    const followsRunning=mode==='live'&&!editId&&state?.active;
    const value=Number(followsRunning?currentTarget(state.active):$('temperature').value);
    if(followsRunning&&Number($('temperature').value)!==value) {setTemperature(value);return;}
    window.renderCoolingStage?.({state,mode,editId,value});
}
function currentTarget(session) {
    return session.temperature_changes?.at(-1)?.temperature ?? session.temperature;
}
function eventDate(value) {
    return typeof value==='string' && value.length<=19 ? fromInput(value) : new Date(value);
}
function ecoChanges(session) {
    if(Array.isArray(session?.eco_changes)) return session.eco_changes;
    return session?.eco_at ? [{at:session.eco_at,enabled:true}] : [];
}
function ecoEnabled(session) {
    let enabled=false;
    for(const change of ecoChanges(session)) if(eventDate(change.at)<=now()) enabled=change.enabled;
    return enabled;
}
const legacyTemperatureText = 'This session keeps its saved calculation: temperature changes are recorded, but do not change its assumed power. Its saved electricity rate and power assumptions stay preserved.';
function legacyTemperatureNote(session) {
    return session && Number(session.assumptions?.temperature_percent_per_degree ?? 0) === 0 ? legacyTemperatureText : '';
}
function refreshDateBounds() {
    const latest=toInput(now());
    $('started-at').max=latest;
    $('ended-at').max=latest;
    const start=$('started-at').value, end=$('ended-at').value;
    $('ended-at').min=start ? toInput(new Date(fromInput(start).getTime()+1000)) : '';
    for(const input of $('manual-temperature-changes').querySelectorAll('[data-change-time]')) {
        input.min=start ? toInput(new Date(fromInput(start).getTime()+1000)) : '';
        input.max=end ? toInput(new Date(Math.min(fromInput(end).getTime()-1000,now().getTime()))) : latest;
    }
    if($('eco-dialog').open) {
        const ecoStart=ecoContext==='live' ? ecoRecord?.started_at : pending?.started_at;
        const ecoEnd=ecoContext==='live' ? now() : pending?.ended_at;
        for(const input of $('eco-timeline-rows').querySelectorAll('[data-eco-time]')) {
            input.min=ecoStart ? toInput(eventDate(ecoStart)) : '';
            input.max=ecoEnd ? toInput(new Date(eventDate(ecoEnd).getTime()-(ecoContext==='manual'?1000:0))) : latest;
        }
    }
    $('temperature-time').max=latest;
    $('stop-time').max=latest;
}

function copyLastSettings(previous = state?.sessions[0]) {
    if (!previous) return;
    $('fan').value = previous.fan;
    $('session-form').querySelectorAll('[name="room_heat"]').forEach(option => {
        option.checked = option.value === previous.room_heat;
    });
    setTemperature(currentTarget(previous));
}

function addTemperatureRow(change = null) {
    const container = $('manual-temperature-changes');
    if (container.children.length >= 100) return;
    const row = $('temperature-change-row').content.firstElementChild.cloneNode(true);
    row.querySelector('[data-change-temperature]').value = change?.temperature ?? $('temperature').value;
    const time = row.querySelector('[data-change-time]');
    if (change) time.value = change.at;
    container.append(row);
    refreshDateBounds();
    if (!change) time.focus();
}

function readTemperatureRows() {
    return [...$('manual-temperature-changes').children].map(row => {
        const at = row.querySelector('[data-change-time]').value;
        const target = row.querySelector('[data-change-temperature]');
        if (!at || !target.value || !target.checkValidity()) {
            throw new Error('Enter a time and a whole temperature from 16°C to 30°C for each change.');
        }
        return { at, temperature: Number(target.value) };
    }).sort((first, second) => fromInput(first.at) - fromInput(second.at));
}
function setMode(next) {
    mode=next;
    $('started-at').max=toInput(now());$('ended-at').max=toInput(now());
    $('mode-live').classList.toggle('selected',mode==='live'); $('mode-manual').classList.toggle('selected',mode==='manual');
    $('mode-live').setAttribute('aria-pressed',mode==='live'); $('mode-manual').setAttribute('aria-pressed',mode==='manual');
    $('manual-times').hidden=mode!=='manual';
    for (const field of [$('started-at'), $('ended-at')]) {
        field.required = mode === 'manual';
        field.disabled = mode !== 'manual';
    }
    $('use-last-settings').hidden=!!editId || !state?.sessions.length;
    for (const input of $('manual-temperature-changes').querySelectorAll('input')) {
        input.disabled = mode !== 'manual';
    }
    $('cancel-edit').textContent = editId ? 'Cancel edit' : 'Discard draft';
    $('cancel-edit').hidden = mode !== 'manual';
    $('session-submit').innerHTML=icon(mode==='live'?'play':'arrow')+(mode==='live'?'Start session':editId?'Review changes':'Continue');
    $('session-submit').disabled=!state || editStale || (mode==='live' && !!state.active);
    $('mode-hint').textContent='';$('mode-hint').hidden=true;
    errorAt('session-error');
    refreshDateBounds();
    renderACPreview();
}
function resetForm(savedRecord = null) {
    editId=null; editRevision=null; editStale=false; conflictTarget=null; pending=null; $('session-form').reset();
    manualEcoRows = [];
    $('edit-conflict').hidden=true;$('legacy-calculation-note').hidden=true;
    document.querySelectorAll('[data-review-latest]').forEach(control=>control.hidden=true);
    $('review-estimate').hidden=true;
    $('manual-temperature-changes').replaceChildren();
    setTemperature(state?.active ? currentTarget(state.active) : 26);
    const latest = savedRecord
        ? [savedRecord, ...state.sessions.filter(record => record.id !== savedRecord.id)]
            .sort((a, b) => new Date(b.started_at) - new Date(a.started_at) || b.id - a.id)[0]
        : state?.sessions[0];
    copyLastSettings(latest);
    if (state?.active) setTemperature(currentTarget(state.active));
    $('started-at').value=toInput(new Date(now().getTime()-3600000)); $('ended-at').value=toInput(now());
    $('started-at').max=toInput(now()); $('ended-at').max=toInput(now());
    $('log-heading').textContent='Cooling session'; $('cancel-edit').hidden=true; $('mode-live').disabled=false; $('mode-manual').disabled=false;
    setMode('live');
}
function saveManualDraft() {
    if (mode !== 'manual') return;
    const fields = Object.fromEntries(new FormData($('session-form')));
    const temperatureRows = [...$('manual-temperature-changes').children].map(row => ({
        at: row.querySelector('[data-change-time]').value,
        temperature: row.querySelector('[data-change-temperature]').value,
    }));
    const edit = editId ? {
        id: editId,
        revision: editRevision,
        legacyCalculation: !$('legacy-calculation-note').hidden,
    } : null;
    try {
        sessionStorage.setItem(draftKey, JSON.stringify({
            owner: draftOwner, fields, temperatureRows, ecoRows: manualEcoRows, edit,
        }));
    } catch {
        // The form remains usable if the browser blocks tab storage.
    }
}

function clearManualDraft() {
    try { sessionStorage.removeItem(draftKey); } catch {}
}

function fillManualForm({fields, temperatureRows, ecoRows, edit}) {
    editId = edit?.id ?? null;
    editRevision = edit?.revision ?? null;
    editStale = false;
    conflictTarget = null;
    pending = null;
    manualEcoRows = ecoRows;
    $('edit-conflict').hidden = true;
    $('review-estimate').hidden = true;
    document.querySelectorAll('[data-review-latest]').forEach(control => control.hidden = true);
    $('mode-live').disabled = !!editId;
    $('log-heading').textContent = editId ? 'Edit cooling session' : 'Cooling session';
    setMode('manual');
    $('started-at').value = fields.started_at;
    $('ended-at').value = fields.ended_at;
    setTemperature(fields.temperature);
    $('session-form').elements.room_heat.value = fields.room_heat;
    $('fan').value = fields.fan;
    $('notes').value = fields.notes ?? '';
    $('manual-temperature-changes').replaceChildren();
    for (const change of temperatureRows) addTemperatureRow(change);
    $('mode-hint').textContent = editId ? 'This session keeps its original rate and assumptions.' : '';
    $('mode-hint').hidden = !editId;
    const note = edit?.legacyCalculation ? legacyTemperatureText : '';
    $('legacy-calculation-note').textContent = note;
    $('legacy-calculation-note').hidden = !note;
    refreshDateBounds();
}

function restoreManualDraft() {
    try {
        const draft = JSON.parse(sessionStorage.getItem(draftKey));
        if (!draft) return false;
        if (draft.owner === draftOwner && draft.fields && Array.isArray(draft.temperatureRows) && Array.isArray(draft.ecoRows)) {
            fillManualForm(draft);
            return true;
        }
    } catch {}
    clearManualDraft();
    return false;
}

function applyState(data) {
    const previous = state;
    state = { ...state, ...data };
    clockOffset = new Date(data.server_now).getTime() - Date.now();
    lastLoadedAt = Date.now();
    render({
        summaryChanged: previous?.summary_key !== state.summary_key,
        activeChanged: !previous || previous.active?.revision !== state.active?.revision,
        budgetChanged: previous?.settings.monthly_budget !== state.settings.monthly_budget,
    });
    populateSettings();
    if (previous && $('rate-history').open &&
        ['rate', 'rate_from', 'rate_until'].some(field => previous.settings[field] !== state.settings[field])) {
        loadRateHistory();
    }
    if (previous && previous.history_revision !== state.history_revision && !$('page-history').hidden) {
        loadHistory();
        if ($('recently-deleted').open) loadDeletedSessions();
    }
    if (initialLoad) {
        resetForm();
        if (restoreManualDraft()) toast('Draft restored in Enter times.');
        initialLoad = false;
    }
    sessionConfirmation = '';
    hideRefreshError();
}

function hideRefreshError() {
    $('load-error').hidden = true;
    $('detail-refresh-error').hidden = true;
}

function showRefreshError(error) {
    const retryMessage = 'The journal could not refresh. ' + error.message;
    $('load-error-text').textContent = sessionConfirmation
        ? sessionConfirmation + '. ' + retryMessage
        : (state ? 'Showing the last loaded sessions. ' : '') + error.message;
    $('load-error').hidden = false;
    if (sessionConfirmation) {
        $('detail-refresh-text').textContent = retryMessage;
        $('detail-refresh-error').hidden = false;
    }
}

async function load() {
    if(loadPromise) return loadPromise;
    const readSequence = sessionWriteSequence;
    loadPromise=(async()=>{
        const path = state?.summary_key ? 'state?summary=' + encodeURIComponent(state.summary_key) : 'state';
        try {
            const data = await api(path);
            // An older read cannot replace a confirmed timer change.
            if (readSequence === sessionWriteSequence) applyState(data);
        } catch (error) {
            if (readSequence === sessionWriteSequence) showRefreshError(error);
            throw error;
        }
    })();
    try {await loadPromise;} finally {loadPromise=null;}
}
async function refreshAfterWrite() {
    // A refresh already running may have read the journal before this write.
    if(loadPromise)await loadPromise.catch(()=>{});
    await load();
}

function refreshAfterSessionWrite(confirmation) {
    sessionWriteSequence++;
    sessionConfirmation = confirmation;
    hideRefreshError();
    refreshAfterWrite().catch(() => {});
}

function setRunningSession(record) {
    state.active = record;
    render({ summaryChanged: false, budgetChanged: false });
}
function render({ summaryChanged = true, activeChanged = true, budgetChanged = true } = {}) {
    if (summaryChanged) {
        $('today-date').textContent=fmt(now(),{weekday:'short',day:'numeric',month:'short',year:'numeric'});
        $('month-name').textContent=fmt(now(),{month:'long'});
        $('month-cost').textContent=money(state.month.cost); $('month-kwh').textContent=number(state.month.kwh);
        $('month-hours').textContent=number(state.month.hours,1); $('today-cost').textContent=money(state.today.cost);
        $('history-count').textContent=state.sessions_count;
        $('recent-sessions').innerHTML=sessionTable(state.sessions);
        window.renderEnergyExplorer(state);
    }
    const s = state.overview_rate ?? state.settings;
    renderSavedRate();
    $('rate-number').innerHTML=rateMoney(s.rate)+' <span>/ kWh</span>';
    $('rate-period').textContent = billingPeriodLabel(s);
    $('rate-source').textContent=(s.rate_status==='reported'?'Reported rate':'Manually set rate')+' · view source ↗';
    $('rate-source').href=s.rate_source_url;
    const day=toInput(now()).slice(0,10); $('rate-warning').hidden=day>=s.rate_from&&day<=s.rate_until;
    $('rate-warning').textContent = 'No saved rate covers today. Add the billing period from your bill.';
    if (activeChanged) renderActive();
    else updateTimer();
    renderACPreview();
    if (summaryChanged || activeChanged) window.renderCoolingActivity(state);
    if (summaryChanged || budgetChanged) window.renderCoolingInsights(state);
    $('use-last-settings').hidden=!!editId || !state.sessions.length;
    $('session-submit').disabled=editStale||(mode==='live'&&!!state.active);
    refreshDateBounds();
}
function emptyState() { return `<div class="empty-state"><div class="empty-icon">${icon('clock')}</div><h3>No sessions yet</h3><button class="text-button" data-action="focus-log">Log a session ${icon('arrow')}</button></div>`; }
function temperatureLabel(session) {
    const temperatures = session.month_estimate?.temperatures
        ?? [session.temperature, ...(session.temperature_changes ?? []).map(change => change.temperature)];
    const min = Math.min(...temperatures);
    const max = Math.max(...temperatures);
    return min === max ? min + '°C' : min + '–' + max + '°C';
}
function sessionTable(records) {
    if(!records.length) return emptyState();
    return `<div class="table-scroll"><table><thead><tr><th>Session</th><th>Duration</th><th>Settings</th><th>Energy</th><th>Est. cost</th><th><span class="sr-only">Details</span></th></tr></thead><tbody>${records.map(s=>{
        const estimate = s.month_estimate ?? s.estimate;
        const usedEco = s.month_estimate ? estimate.eco_minutes > 0 : ecoChanges(s).some(change => change.enabled);
        const cooling = usedEco ? Math.round(estimate.eco_minutes) + ' min in Eco' : 'Normal cooling';
        const activity = s.month_estimate ? 'Selected month \u00b7 ' + cooling : cooling;
        return `<tr><td><span class="row-main">${dateLabel(s.started_at)}</span><small>${timeLabel(s.started_at)} – ${timeLabel(s.ended_at)}${dateLabel(s.started_at)!==dateLabel(s.ended_at)?' (+day)':''}</small></td><td data-label="Duration">${duration(estimate.hours)}<small>${activity}</small></td><td data-label="Settings"><span class="pill ${usedEco?'':'neutral'}">${icon(usedEco?'leaf':'snow')}${temperatureLabel(s)} · ${usedEco?'Eco recorded':'Cool'}</span></td><td data-label="Energy">${number(estimate.kwh)} <small style="display:inline">kWh</small></td><td class="session-cost" data-label="Est. cost">${money(estimate.cost)}</td><td><button class="icon-button" data-detail="${s.id}" aria-label="View session from ${dateLabel(s.started_at)}">${icon('arrow')}</button></td></tr>`;
    }).join('')}</tbody></table></div>`;
}
async function loadHistory(page = historyPage, scrollToStart = false) {
    const request = ++historyRequest;
    const month = $('history-month').value;
    historyPage = page;
    const list = $('all-sessions');
    const totals = $('filtered-total');
    const pagination = $('history-pagination');
    const previous = $('history-previous');
    const next = $('history-next');
    const retry = $('retry-history');

    errorAt('history-error');
    retry.hidden = true;
    previous.disabled = next.disabled = true;
    list.setAttribute('aria-busy', 'true');
    if (historyView?.month !== month) {
        historyView = null;
        list.replaceChildren();
        totals.textContent = 'Loading sessions…';
        pagination.hidden = true;
    }

    const filters = new URLSearchParams({ page });
    if (month) filters.set('month', month);
    try {
        const view = await api('sessions?' + filters);
        if (request !== historyRequest) return;
        historyView = { ...view, month };
        historyPage = view.page;
        list.innerHTML = view.sessions.length ? sessionTable(view.sessions) : month
            ? '<div class="empty-state"><h3>No cooling recorded this month</h3><p>Choose another month or show all sessions.</p></div>'
            : emptyState();
        totals.textContent = view.total + (view.total === 1 ? ' session' : ' sessions')
            + ' · ' + number(view.kwh) + ' kWh · ' + money(view.cost);
        $('history-page-label').textContent = 'Page ' + view.page + ' of ' + view.pages;
        pagination.hidden = view.pages <= 1;
        if (scrollToStart && !$('page-history').hidden) $('history-tools').scrollIntoView({ block: 'start' });
    } catch (error) {
        if (request !== historyRequest) return;
        if (!historyView) totals.textContent = '';
        errorAt('history-error', (historyView ? 'Showing the last loaded sessions. ' : '') + error.message);
        retry.hidden = false;
    } finally {
        if (request === historyRequest) {
            list.setAttribute('aria-busy', 'false');
            previous.disabled = !historyView || historyView.page <= 1;
            next.disabled = !historyView || historyView.page >= historyView.pages;
        }
    }
}

function deletedSessionItem(session) {
    const day = dateLabel(session.started_at);
    const endDay = dateLabel(session.ended_at);
    const time = timeLabel(session.started_at) + ' \u2013 ' + (endDay === day ? '' : endDay + ', ') + timeLabel(session.ended_at);
    const id = esc(session.id);
    const cost = session.cost === null ? '' : ' &middot; ' + money(session.cost);
    const disabled = restoringSessions.has(String(session.id)) ? ' disabled' : '';
    return `<li><div class="deleted-session-meta"><strong>${esc(day)} &middot; ${esc(time)}</strong><small>Deleted ${esc(dateLabel(session.deleted_at))}${cost}</small></div>
        <button type="button" class="btn btn-white" id="restore-session-${id}" data-restore-session="${id}" aria-label="Restore session from ${esc(day + ', ' + time)}"${disabled}>Restore</button></li>`;
}

async function loadDeletedSessions(page = deletedView?.page ?? 1, scrollToStart = false) {
    const request = ++deletedRequest;
    const list = $('deleted-list');
    const previous = $('deleted-previous');
    const next = $('deleted-next');
    const status = $('deleted-status');
    const retry = $('retry-deleted');
    previous.disabled = next.disabled = true;
    retry.hidden = true;
    errorAt('deleted-error');
    list.setAttribute('aria-busy', 'true');
    if (!deletedView) {
        status.textContent = 'Loading deleted sessions\u2026';
        status.hidden = false;
    }
    try {
        const view = await api('sessions/deleted?' + new URLSearchParams({ page }));
        if (request !== deletedRequest) return;
        const focused = document.activeElement?.dataset.restoreSession;
        deletedView = view;
        list.innerHTML = view.sessions.map(deletedSessionItem).join('');
        if (focused && $('recently-deleted').open) {
            ($('restore-session-' + focused) ?? $('deleted-summary')).focus({ preventScroll: true });
        }
        status.textContent = view.sessions.length ? '' : 'No deleted sessions.';
        status.hidden = view.sessions.length > 0;
        $('deleted-page-label').textContent = 'Page ' + view.page + ' of ' + view.pages;
        $('deleted-pagination').hidden = view.pages <= 1;
        if (scrollToStart && $('recently-deleted').open && !$('page-history').hidden) {
            $('deleted-summary').scrollIntoView({ block: 'start' });
        }
    } catch (error) {
        if (request !== deletedRequest) return;
        if (!deletedView) status.hidden = true;
        errorAt('deleted-error', error.message);
        retry.hidden = false;
    } finally {
        if (request === deletedRequest) {
            list.setAttribute('aria-busy', 'false');
            previous.disabled = !deletedView || deletedView.page <= 1;
            next.disabled = !deletedView || deletedView.page >= deletedView.pages;
        }
    }
}

async function restoreDeletedSession(button) {
    const id = button.dataset.restoreSession;
    const session = deletedView?.sessions.find(record => String(record.id) === id);
    if (!session || restoringSessions.has(id)) return;
    const wasFocused = document.activeElement === button;
    restoringSessions.add(id);
    button.disabled = true;
    errorAt('restore-error');
    try {
        await api('sessions/' + id + '/restore', 'POST', { revision: session.revision });
        const currentButton = $('restore-session-' + id);
        currentButton?.closest('li').remove();
        if (wasFocused && document.activeElement === document.body && $('recently-deleted').open) {
            $('deleted-summary').focus({ preventScroll: true });
        }
        toast('Session restored.');
        refreshAfterSessionWrite('Session restored');
        if ($('recently-deleted').open) loadDeletedSessions();
    } catch (error) {
        errorAt('restore-error', error.message);
        if ([404, 409].includes(error.status) && $('recently-deleted').open) loadDeletedSessions();
    } finally {
        restoringSessions.delete(id);
        const currentButton = $('restore-session-' + id);
        if (currentButton) currentButton.disabled = false;
    }
}

function findSession(id) {
    return state?.sessions.find(session => session.id === id)
        ?? historyView?.sessions.find(session => session.id === id);
}

function liveEstimate(s) {
    const settings = s.assumptions;
    const start = new Date(s.started_at).getTime();
    const end = Math.max(start, Math.floor(now().getTime() / 1000) * 1000);
    const eco = new Map(ecoChanges(s).map(change=>[eventDate(change.at).getTime(),change.enabled]));
    const cooldown = start + Math.round(settings.cooldown_minutes * { comfortable: .5, warm: 1, hot: 1.5 }[s.room_heat] * 60) * 1000;
    const changes = new Map((s.temperature_changes ?? []).map(change => [new Date(change.at).getTime(), change.temperature]));
    const points = [...new Set([start, end, cooldown, ...eco.keys(), ...changes.keys()])]
        .filter(point => point >= start && point <= end)
        .sort((first, second) => first - second);
    let temperature = s.temperature;
    let ecoOn = false;
    let kwh = 0;
    const effect = Number(settings.temperature_percent_per_degree ?? 0) / 100;
    for (let index = 0; index < points.length - 1; index++) {
        const from = points[index];
        temperature = changes.get(from) ?? temperature;
        ecoOn = eco.get(from) ?? ecoOn;
        let watts = settings.rated_watts;
        if (from >= cooldown) {
            const settled = Number(ecoOn ? settings.eco_watts : settings.normal_watts);
            watts = effect > 0 ? Math.max(50, settled * (1 + effect * (26 - temperature))) : settled;
        }
        kwh += Math.min(watts, settings.max_watts) * (points[index + 1] - from) / 3600000000;
    }
    return { kwh, cost: kwh * settings.rate };
}
function updateTimer() {
    if(!state?.active||!$('live-clock')) return;
    const s=state.active; const seconds=Math.max(0,Math.floor((now()-new Date(s.started_at))/1000));
    $('live-clock').textContent=[Math.floor(seconds/3600),Math.floor(seconds/60)%60,seconds%60].map(n=>String(n).padStart(2,'0')).join(':');
    const e=liveEstimate(s); $('live-estimate').textContent=`${number(e.kwh)} kWh · ${money(e.cost)} estimated so far`;
    $('forgot-to-stop').hidden = seconds < 6 * 3600;
}
function renderActive() {
    const s=state.active; $('active-session').hidden=!s;
    if(!s) {$('active-session').innerHTML='';return;}
    const startedBy = s.started_by_name ? `<div class="live-copy">Started by ${esc(s.started_by_name)}</div>` : '';
    $('active-session').innerHTML=`
        <span class="live-indicator"></span>
        <div><div class="live-title">Cooling in progress · ${currentTarget(s)}°C · Eco ${ecoEnabled(s)?'on':'off'}</div>
            <div class="live-copy" id="live-estimate"></div>${startedBy}
            <button class="text-button" data-action="discard-live">Discard timer</button>
        </div>
        <div class="live-time" id="live-clock">00:00:00</div>
        <div class="live-actions">
            <button class="btn btn-white" data-action="live-temperature">Change temperature</button>
            <button class="btn btn-white" data-action="live-eco">${icon('leaf')}Manage Eco</button>
            <button class="btn btn-primary" data-action="stop">${icon('stop')}Stop session</button>
        </div>
        <div class="forgot-to-stop" id="forgot-to-stop" hidden>
            <span>Still cooling? This timer has been running for at least 6 hours.</span>
            <button type="button" class="text-button" data-action="forgot-stop">Enter actual stop time</button>
        </div>`;
    updateTimer();
}
function resultMarkup(e, data, settings) {
    const startDate = toInput(data.started_at).slice(0, 10);
    const covered = startDate >= settings.rate_from && startDate <= settings.rate_until;
    const rateWarning = covered
        ? 'This session crosses a billing boundary. Its estimate uses the starting rate.'
        : 'The saved billing period does not cover this session’s start date. Check the applicable rate in Settings.';
    const ecoSummary=ecoChanges(data).some(change=>change.enabled) ? `${number(e.eco_minutes,1)} min recorded in Eco` : 'Not used';
    return `<div class="result-summary"><div><span>Estimated session cost</span><strong>${money(e.cost)}</strong><p>Scenario: ${money(e.low_cost)} – ${money(e.high_cost)}</p></div><div><span>Estimated energy used</span><strong>${number(e.kwh)} <small>kWh</small></strong><p>Scenario: ${number(e.low_kwh)} – ${number(e.high_kwh)} kWh</p></div></div><dl class="result-meta"><div><dt>AC turned on</dt><dd>${dateLabel(data.started_at)} · ${timeLabel(data.started_at)}</dd></div><div><dt>AC turned off</dt><dd>${dateLabel(data.ended_at)} · ${timeLabel(data.ended_at)}</dd></div><div><dt>Cooling duration</dt><dd>${duration(e.hours)}</dd></div><div><dt>Eco mode</dt><dd>${ecoSummary}</dd></div><div><dt>Room & settings</dt><dd>${esc({comfortable:'Comfortable',warm:'Warm',hot:'Very hot'}[data.room_heat])} · ${data.temperature}°C · ${esc(data.fan)} fan</dd></div><div><dt>Saved electricity rate</dt><dd>${rateMoney(e.rate)} / kWh</dd></div></dl>${data.notes?`<p class="result-note">Note: ${esc(data.notes)}</p>`:''}<p class="result-note">Assumed initial cooling: ${number(e.cooldown_minutes,0)} min at ${settings.rated_watts} W. Settled input: ${settings.normal_watts} W normal / ${settings.eco_watts} W Eco.<br>Illustrative ±${settings.uncertainty_percent}% range, capped at ${settings.max_watts} W × duration; actual usage can fall outside it.</p><p class="result-note">Rate: ${esc(settings.rate_source)}. ${dateLabel(settings.rate_from+'T12:00:00+08:00')} – ${dateLabel(settings.rate_until+'T12:00:00+08:00')}.</p>${e.rate_outside_period ? '<div class="rate-alert">' + rateWarning + '</div>' : ''}`;
}
function sessionAdditions(estimate, record, settings) {
    const people = [
        ['Started by', record.started_by_name],
        ['Stopped by', record.stopped_by_name],
        ['Logged by', record.logged_by_name],
    ].filter(([, name]) => name);
    const attribution = people.length
        ? `<p class="result-note">${people.map(([label, name]) => `${label} ${esc(name)}`).join(' · ')}</p>`
        : '';
    const changes = record.temperature_changes ?? [];
    const effect = Number(estimate.temperature_percent_per_degree ?? settings.temperature_percent_per_degree ?? 0);
    const eco=ecoChanges(record);
    const ecoHistory=window.coolingTimelineMarkup ? window.coolingTimelineMarkup(record) : eco.length ? `<section class="temperature-results"><h3>Eco changes</h3><p class="field-help">Eco starts off. Each change applies until the next change or the end of this session.</p><ul>${eco.map(change=>`<li>${dateLabel(eventDate(change.at))} · ${timeLabel(eventDate(change.at))} · Eco ${change.enabled?'on':'off'}</li>`).join('')}</ul></section>` : '';
    const preserved=!effect ? '<p class="info-box">This session keeps its original calculation: changing the target temperature does not change its assumed power. Its saved rate and power assumptions are preserved.</p>' : '';
    if (!changes.length && !effect) return attribution+ecoHistory+preserved;

    const history = !window.coolingTimelineMarkup && changes.length
        ? `<ul><li>Started at ${record.temperature}°C</li>${changes.map(change => {
            const at = typeof change.at === 'string' && change.at.length <= 19 ? fromInput(change.at) : change.at;
            return `<li>${dateLabel(at)} · ${timeLabel(at)} · ${Number(change.temperature)}°C</li>`;
        }).join('')}</ul>`
        : '';
    const totals = (estimate.temperature_breakdown ?? []).map(slice =>
        `<li>${Number(slice.temperature)}°C · ${duration(slice.hours)} · ${number(slice.kwh, 3)} kWh · ${money(slice.cost)}</li>`
    ).join('');
    const explanation = effect
        ? `Assumed settled power changes by ${effect}% per degree from 26°C after the initial cooldown.`
        : 'This session uses the same assumed power at each temperature.';
    return `${attribution}${ecoHistory}<section class="temperature-results"><h3>Temperature and estimated use</h3>${history}
        ${totals ? `<ul>${totals}</ul>` : ''}<p class="field-help">${explanation}</p></section>${preserved}`;
}
function openDetail(record, heading = 'Session details') {
    selectedRecord=record;
    $('detail-heading').textContent = heading;
    $('detail-content').innerHTML=resultMarkup(record.estimate,record,record.assumptions)
        + sessionAdditions(record.estimate, record, record.assumptions);
    showDialog('detail-dialog');
}
function openEco(context) {
    ecoContext=context; errorAt('eco-error');
    if(context==='live') {
        if(!state.active) return;
        ecoRecord=state.active;ecoSessionId=ecoRecord.id;ecoRevision=ecoRecord.revision;
    }
    const start=context==='live'?new Date(ecoRecord.started_at):fromInput(pending.started_at);
    const end=context==='live'?now():fromInput(pending.ended_at);
    const changes = context === 'live' ? ecoChanges(ecoRecord) : manualEcoRows;
    $('eco-timeline-rows').replaceChildren();
    for (const change of changes) addEcoRow(change);
    $('eco-help').textContent=`Choose times from ${dateLabel(start)} ${timeLabel(start)} to ${context==='live'?'now':dateLabel(end)+' '+timeLabel(end)}. All times are Philippine time.`;
    $('eco-current').textContent=context==='live'?`Currently recorded: Eco ${ecoEnabled(ecoRecord)?'on':'off'}. Save the times you actually changed it on your AC.`:'Start with Eco off. Record every time you turned it on or off.';
    $('no-eco').hidden=context==='live';
    $('save-eco-history').textContent=context==='live'?'Save Eco changes':'Review estimate';
    refreshEcoActions();
    showDialog('eco-dialog');refreshDateBounds();
}

function ecoShortcutTime() {
    if (ecoContext !== 'manual' || !pending || $('eco-timeline-rows').children.length) return null;
    const tenMinutesLater = new Date(fromInput(pending.started_at).getTime() + 10 * 60000);
    return tenMinutesLater < fromInput(pending.ended_at) ? toInput(tenMinutesLater) : null;
}

function ecoRowsFromForm() {
    return [...$('eco-timeline-rows').children].map(row => ({
        at: row.querySelector('[data-eco-time]').value,
        enabled: row.querySelector('[data-eco-enabled]').value === 'true',
    }));
}

function saveManualEcoDraft() {
    if (ecoContext !== 'manual') return;
    manualEcoRows = ecoRowsFromForm();
    saveManualDraft();
}

function refreshEcoActions() {
    const count = $('eco-timeline-rows').children.length;
    $('eco-after-ten').hidden = !ecoShortcutTime();
    $('clear-eco-changes').hidden = count === 0;
    $('eco-now').hidden = ecoContext !== 'live' || count >= 100;
    if (!$('eco-now').hidden) {
        const latest = ecoRowsFromForm().reduce((latest, change) =>
            change.at && (!latest || change.at >= latest.at) ? change : latest, null);
        $('eco-now').textContent = latest?.enabled ? 'Turn Eco off now' : 'Turn Eco on now';
    }
}

function addEcoRow(change=null) {
    const container=$('eco-timeline-rows');
    if(container.children.length>=100) return;
    const row=$('eco-change-row').content.firstElementChild.cloneNode(true);
    const last=container.lastElementChild?.querySelector('[data-eco-enabled]').value==='true';
    row.querySelector('[data-eco-enabled]').value=String(change?.enabled ?? !last);
    const end=ecoContext==='live'?now():fromInput(pending.ended_at);
    const time = row.querySelector('[data-eco-time]');
    if (change) time.value = change.at ? toInput(eventDate(change.at)) : '';
    else time.value = toInput(new Date(end.getTime() - (ecoContext === 'manual' ? 1000 : 0)));
    container.append(row);refreshDateBounds();
    refreshEcoActions();
    if(!change) row.querySelector('[data-eco-time]').focus();
    return row;
}
function readEcoRows() {
    const start=eventDate(ecoContext==='live'?ecoRecord.started_at:pending.started_at);
    const end=ecoContext==='live'?now():fromInput(pending.ended_at);
    const changes = ecoRowsFromForm();
    if (changes.some(({at}) => !at || !Number.isFinite(fromInput(at).getTime()))) {
        throw new Error('Enter a valid time for every Eco change, or remove the empty row.');
    }
    changes.sort((a, b) => fromInput(a.at) - fromInput(b.at));
    let previous=null;
    for(const change of changes) {
        const time=fromInput(change.at);
        if(time<start||time>end||(ecoContext==='manual'&&time>=end)) throw new Error('Every Eco change must be at or after the session start, before its end, and no later than now.');
        if(previous && time.getTime()===previous.getTime()) throw new Error('Use a different time for each Eco change.');
        previous=time;
    }
    return changes;
}
async function preview(changes) {
    manualEcoRows = changes;
    saveManualDraft();
    const draft={...pending,eco_changes:changes,eco_at:changes.find(change=>change.enabled)?.at ?? null};
    delete draft.preview_token;
    if(editId)draft.revision=editRevision;
    pending=draft;
    const estimate=await api('estimate','POST',{...draft,session_id:editId});
    if(pending!==draft) return;
    const display={...draft,started_at:fromInput(draft.started_at),ended_at:fromInput(draft.ended_at)};
    const settings=estimate.assumptions;
    if(!estimate.preview_token || !settings) throw new Error('This preview could not be verified. Review the estimate again before saving.');
    pending.preview_token=estimate.preview_token;
    $('result-content').innerHTML=resultMarkup(estimate,display,settings)+sessionAdditions(estimate,display,settings);
    $('save-session').textContent=editId?'Save changes':'Save session';errorAt('result-error');
    $('save-session').disabled=editStale;$('review-estimate').hidden=true;
    $('eco-dialog').close();showDialog('result-dialog');
}
function openTemperatureDialog() {
    const running = state?.active;
    if (!running) return;
    temperatureSessionId = running.id;
    errorAt('temperature-error');
    $('live-target-temperature').value = currentTarget(running);
    $('temperature-time').min = toInput(new Date(new Date(running.started_at).getTime() + 1000));
    $('temperature-time').max = toInput(now());
    $('temperature-time').value = toInput(now());
    $('temperature-time-choice').value = 'now';
    $('temperature-time-choice').onchange();
    const note=legacyTemperatureNote(running);
    $('live-legacy-calculation-note').textContent=note;$('live-legacy-calculation-note').hidden=!note;
    showDialog('temperature-dialog');
}

function openStopDialog(earlier) {
    const running = state?.active;
    if (!running) return;
    stopSessionId = running.id;
    errorAt('stop-error');
    $('stop-time').min = toInput(new Date(new Date(running.started_at).getTime() + 1000));
    $('stop-time').value = earlier ? '' : toInput(now());
    $('stop-time').max = toInput(now());
    $('stop-choice').value = earlier ? 'earlier' : 'now';
    $('stop-choice').onchange();
    showDialog('stop-dialog');
    if (earlier) $('stop-time').focus();
}
function settingHasEdit(input) {
    if (input.validity.badInput) return true;
    if (input.value === input.defaultValue) return false;
    if (input.type === 'number' && (input.value !== '' || input.name === 'monthly_budget')) {
        return Number(input.value) !== Number(input.defaultValue);
    }
    return true;
}

function setSettingInput(input, saved) {
    const value = String(saved ?? '');
    if (input.defaultValue !== value) input.defaultValue = value;
    if (input.value !== value) input.value = value;
}

function rateExample() {
    const input=$('electricity-rate'), value=Number(input.value);
    const example=input.value&&input.validity.valid
        ? `At this rate, 1 kWh costs ${rateMoney(value)}. A 2 kWh session costs ${money(2*value)}.`
        : 'Enter a valid rate to see an example cost.';
    if ($('rate-cost-example').textContent !== example) $('rate-cost-example').textContent = example;
}
function billingPeriodLabel(rate) {
    return dateLabel(rate.rate_from + 'T12:00:00+08:00') + ' – ' + dateLabel(rate.rate_until + 'T12:00:00+08:00');
}

function renderSavedRate() {
    const settings = state.settings;
    $('saved-rate-summary').textContent = 'Last entered rate: ' + rateMoney(settings.rate) + ' / kWh · ' + billingPeriodLabel(settings);
}

async function loadRateHistory() {
    const request = ++rateHistoryRequest;
    const status = $('rate-history-status');
    status.textContent = 'Loading saved rates…';
    try {
        const rates = await api('rates');
        if (request !== rateHistoryRequest) return;
        const entries = document.createDocumentFragment();
        for (const rate of rates) {
            const item = document.createElement('li');
            item.textContent = billingPeriodLabel(rate) + ' · ' + rateMoney(rate.rate) + ' / kWh';
            entries.append(item);
        }
        $('rate-history-list').replaceChildren(entries);
        status.textContent = rates.length ? '' : 'No saved rates yet.';
    } catch (error) {
        if (request === rateHistoryRequest) status.textContent = error.message;
    }
}
function refreshRateFields() {
    const { rate_from, rate_until } = $('rate-form').elements;
    rate_until.min = rate_from.value;
    rateExample();
}

function populateSettings(savedForm = null) {
    for (const form of [$('rate-form'), $('settings-form')]) {
        for (const input of form.querySelectorAll('input[name]')) {
            // The default value is the saved value this draft started from.
            if (!initialLoad && form !== savedForm && (settingHasEdit(input) || input === document.activeElement)) continue;
            setSettingInput(input, state.settings[input.name]);
        }
    }
    refreshRateFields();
}

function bindSettingsForm(path) {
    const updatingRate = path === 'rate';
    const form = $(path + '-form');
    const notice = $(path + '-message');
    const errorId = path + '-error';
    const useSaved = form.querySelector('[data-use-saved-settings]');
    const inputs = [...form.querySelectorAll('input[name]')];
    const saveButton = form.querySelector('[type="submit"]');

    form.addEventListener('input', () => {
        notice.textContent = '';
        if (useSaved.hidden) errorAt(errorId);
        if (updatingRate) refreshRateFields();
    });

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!state) return;
        const data = { original: {} };
        for (const input of inputs) {
            if (!settingHasEdit(input)) continue;
            data[input.name] = input.value;
            data.original[input.name] = input.defaultValue;
        }
        if (Object.keys(data.original).length === 0) {
            notice.textContent = 'No settings changed.';
            return;
        }

        useSaved.hidden = true;
        busy(saveButton, async () => {
            notice.textContent = updatingRate ? 'Saving electricity rate…' : 'Saving settings…';
            for (const input of inputs) input.readOnly = true;
            try {
                state.settings = await api(path, 'PUT', data);
            } catch (error) {
                notice.textContent = '';
                if (error.status !== 409 || !error.conflicts) throw error;

                const conflicts = Object.entries(error.conflicts)
                    .map(([name, value]) => [form.elements.namedItem(name), value]);
                const details = conflicts.map(([input, value]) =>
                    input.labels[0].textContent.trim() + ' is now ' + (value ?? 'blank') + '.');
                errorAt(errorId, 'Someone else saved changes. ' + details.join(' '));
                useSaved.hidden = false;
                useSaved.onclick = () => {
                    for (const [input, value] of conflicts) setSettingInput(input, value);
                    useSaved.hidden = true;
                    errorAt(errorId);
                    notice.textContent = 'Saved values loaded. Review any remaining edits.';
                    if (updatingRate) refreshRateFields();
                    saveButton.focus();
                };
                return;
            } finally {
                for (const input of inputs) input.readOnly = false;
            }

            render();
            populateSettings(form);
            notice.textContent = updatingRate
                ? 'Saved ' + rateMoney(state.settings.rate) + ' / kWh for ' + billingPeriodLabel(state.settings) + '.'
                : 'Saved. New sessions will use these settings.';
            toast(updatingRate ? 'Electricity rate saved.' : 'Settings saved.');
            if (updatingRate && $('rate-history').open) loadRateHistory();
            await refreshAfterWrite().catch(() => toast('Saved. Refresh the journal when your connection returns.'));
        }, errorId);
    });
}
async function loadHousehold() {
    if(!$('household-members'))return;
    household=await api('household');
    if($('invite-form'))$('invite-form').hidden=!household.enabled||!household.owner;
    if(!household.enabled) {
        $('household-members').textContent='Invitations are available in your online journal. Sign in there to share this AC.';
        if($('household-invites'))$('household-invites').innerHTML='';return;
    }
    $('household-members').innerHTML=household.members.map(member=>`<div class="household-row"><div><strong>${esc(member.name)}</strong><small>${esc(member.email)} · ${member.is_owner?'Owner':'Member'}${member.id===household.current_user.id?' · You':''}</small></div>${household.owner&&!member.is_owner?`<button class="btn btn-white" data-remove-member="${member.id}">Remove access</button>`:''}</div>`).join('');
    if($('household-invites'))$('household-invites').innerHTML=household.owner&&household.invites.length?household.invites.map(invite=>`<div class="household-row"><div><strong>${esc(invite.email)}</strong><small>Expires ${dateLabel(invite.expires_at)} · ${timeLabel(invite.expires_at)}</small></div><button class="btn btn-white" data-revoke-invite="${invite.id}">Revoke</button></div>`).join(''):'<p class="field-help">No pending invitations.</p>';
}

document.addEventListener('click', event=>{
    const reviewLatest=event.target.closest('[data-review-latest]');
    if(reviewLatest) {
        busy(reviewLatest,async()=>{
            const id=conflictTarget ?? editId;
            const reopenEco=$('eco-dialog').open && ecoContext==='live';
            await load();
            let record;
            if (id && state.active?.id !== id) {
                try { record = await api('sessions/' + id); }
                catch (error) { if (error.status !== 404) throw error; }
            }
            ['eco-dialog','result-dialog','confirm-dialog','detail-dialog'].forEach(dialog=>$(dialog).close());
            if (editId === id) {
                clearManualDraft();
                resetForm();
            }
            document.querySelectorAll('[data-review-latest]').forEach(control=>control.hidden=true);
            if(record) openDetail(record);
            else if(state.active?.id===id) {
                changePage('overview');
                if(reopenEco) openEco('live');
                else toast('Latest running session loaded. Review it before making another change.');
            } else toast('This session was removed by another person.');
        });
        return;
    }
    const removeMember=event.target.closest('[data-remove-member]');
    if(removeMember) {
        if(window.confirm('Remove this person’s access to your shared AC journal? Your cooling sessions will stay saved.'))busy(removeMember,async()=>{await api('household/members/'+removeMember.dataset.removeMember,'DELETE');await loadHousehold();toast('Member access removed.');});
        return;
    }
    const revokeInvite=event.target.closest('[data-revoke-invite]');
    if(revokeInvite) {busy(revokeInvite,async()=>{await api('household/invites/'+revokeInvite.dataset.revokeInvite,'DELETE');await loadHousehold();$('invite-result').hidden=true;toast('Invitation revoked.');});return;}
    if(event.target.closest('[data-copy-invite]')) {
        const input=$('invite-link');input.select();
        if(navigator.clipboard)navigator.clipboard.writeText(input.value).then(()=>toast('Invitation link copied.')).catch(()=>toast('Select and copy the invitation link.'));
        else toast('Select and copy the invitation link.');return;
    }
    const close=event.target.closest('[data-close]');if(close){$(close.dataset.close).close();return;}
    const page=event.target.closest('[data-page]');if(page){
        changePage(page.dataset.page);
        if (page.id === 'budget-settings') $('monthly-budget').focus();
        if(page.hasAttribute('data-focus-rate')) { $('rate-form').scrollIntoView({block:'start',behavior:'instant'});$('electricity-rate').focus({preventScroll:true}); }
        return;
    }
    const detail = event.target.closest('[data-detail]');
    if (detail) {
        const record = findSession(Number(detail.dataset.detail));
        if (record) openDetail(record);
        return;
    }
    const action=event.target.closest('[data-action]')?.dataset.action;
    if(action==='method') showDialog('method-dialog');
    if(action==='focus-log'){changePage('overview');$('log-card').scrollIntoView({behavior:'smooth',block:'center'});$('mode-'+mode).focus({preventScroll:true});}
    if(action==='live-eco') openEco('live');
    if(action==='live-temperature') openTemperatureDialog();
    if(action==='stop'||action==='forgot-stop') openStopDialog(action==='forgot-stop');
    if(action==='discard-live') confirmDelete(state.active.id,true);
});
$('mode-live').onclick = () => {
    if (!editId && mode !== 'live') {
        saveManualDraft();
        setMode('live');
    }
};
$('mode-manual').onclick = () => {
    if (mode !== 'manual' && !restoreManualDraft()) {
        setMode('manual');
        saveManualDraft();
    }
};
for (const [id, delta] of [['temp-minus', -1], ['temp-plus', 1]]) {
    $(id).onclick = () => {
        setTemperature(Number($('temperature').value) + delta);
        saveManualDraft();
    };
}
$('cancel-edit').onclick = () => {
    clearManualDraft();
    resetForm();
};
$('use-last-settings').onclick = () => {
    copyLastSettings();
    saveManualDraft();
    toast('Previous temperature, fan speed, and room condition filled in.');
};
$('session-form').addEventListener('input', saveManualDraft);
$('add-temperature-change').onclick = () => {
    addTemperatureRow();
    saveManualDraft();
};
$('manual-temperature-changes').onclick = event => {
    const remove = event.target.closest('[data-remove-temperature-change]');
    if (!remove) return;
    remove.closest('.temperature-change-row').remove();
    saveManualDraft();
};
$('add-eco-change').onclick = () => {
    addEcoRow();
    saveManualEcoDraft();
};
$('eco-after-ten').onclick = () => {
    const at = ecoShortcutTime();
    if (!at) return;
    addEcoRow({at, enabled: true}).querySelector('[data-eco-time]').focus();
    saveManualEcoDraft();
};
$('eco-now').onclick = () => {
    errorAt('eco-error');
    try {
        const last = readEcoRows().at(-1);
        const at = toInput(now());
        if (last && fromInput(last.at) >= fromInput(at)) {
            throw new Error('An Eco change already uses this second. Try again in a moment.');
        }
        addEcoRow({at, enabled: !last?.enabled})?.querySelector('[data-eco-time]').focus();
    } catch (error) {
        errorAt('eco-error', error.message);
    }
};
$('eco-timeline-rows').addEventListener('input', () => {
    refreshEcoActions();
    saveManualEcoDraft();
});
$('eco-timeline-rows').onclick = event => {
    const remove = event.target.closest('[data-remove-eco-change]');
    if (!remove) return;
    remove.closest('.eco-change-row').remove();
    refreshEcoActions();
    saveManualEcoDraft();
};
$('clear-eco-changes').onclick = () => {
    $('eco-timeline-rows').replaceChildren();
    errorAt('eco-error');
    refreshEcoActions();
    saveManualEcoDraft();
};
$('temperature-time-choice').onchange = () => {
    const earlier = $('temperature-time-choice').value === 'earlier';
    $('temperature-time-label').hidden = !earlier;
    $('temperature-time').required = earlier;
    $('temperature-time').disabled = !earlier;
    $('temperature-time').max = toInput(now());
};
$('temperature-form').onsubmit = event => {
    event.preventDefault();
    busy(event.submitter, async () => {
        const record = await api('sessions/' + temperatureSessionId + '/temperature', 'POST', {
            temperature: Number($('live-target-temperature').value),
            at: $('temperature-time-choice').value === 'earlier' ? $('temperature-time').value : null,
        });
        $('temperature-dialog').close();
        if (state.active?.id === record.id) setRunningSession(record);
        toast('Temperature change saved.');
        refreshAfterSessionWrite('Temperature change saved');
    }, 'temperature-error');
};
$('session-form').onsubmit=event=>{
    event.preventDefault(); if(!state) return;
    const data=Object.fromEntries(new FormData(event.currentTarget));
    data.temperature=Number(data.temperature);
    if(mode==='live') busy($('session-submit'),async()=>{
        const record = await api('sessions/start', 'POST', data);
        if (!state.active || state.active.id === record.id) setRunningSession(record);
        toast('Session started.');
        $('active-session').scrollIntoView({behavior:'smooth',block:'center'});
        refreshAfterSessionWrite('Session started');
    },'session-error');
    else {
        try {
            data.temperature_changes = readTemperatureRows();
            const start = fromInput(data.started_at);
            const end = fromInput(data.ended_at);
            if (end <= start || end > now()) throw new Error('Choose an end time after the start and no later than now.');
            let previous = start;
            for (const change of data.temperature_changes) {
                const time = fromInput(change.at);
                if (time <= previous || time >= end) throw new Error('Use a different time for each change, between the start and end.');
                previous = time;
            }
            pending = data;
            if (editId) pending.revision = editRevision;
            saveManualDraft();
            errorAt('session-error');
            openEco('manual');
        } catch (error) {
            errorAt('session-error', error.message);
        }
    }
};
$('eco-form').onsubmit=event=>{
    event.preventDefault();busy(event.submitter,async()=>{
        const changes=readEcoRows();
        if (ecoContext === 'live') {
            const record = await api('sessions/' + ecoSessionId + '/eco', 'PUT', {eco_changes: changes, revision: ecoRevision});
            $('eco-dialog').close();
            if (state.active?.id === record.id) setRunningSession(record);
            toast('Eco changes saved.');
            refreshAfterSessionWrite('Eco changes saved');
        }
        else await preview(changes);
    },'eco-error');
};
$('no-eco').onclick = () => busy($('no-eco'), () => {
    $('eco-timeline-rows').replaceChildren();
    refreshEcoActions();
    return preview([]);
}, 'eco-error');
$('review-estimate').onclick=()=>{$('result-dialog').close();openEco('manual');};
$('save-session').onclick=()=>busy($('save-session'),async()=>{
    const heading = editId ? 'Session changes saved' : 'Session saved';
    const record = await api(editId ? 'sessions/' + editId : 'sessions', editId ? 'PUT' : 'POST', pending);
    clearManualDraft();
    $('result-dialog').close();
    resetForm(record);
    openDetail(record, heading);
    refreshAfterSessionWrite(heading);
},'result-error');
$('edit-session').onclick = () => {
    const session = selectedRecord;
    changePage('overview');
    $('detail-dialog').close();
    const localTime = change => ({ ...change, at: toInput(eventDate(change.at)) });
    fillManualForm({
        fields: { ...session, started_at: toInput(session.started_at), ended_at: toInput(session.ended_at) },
        temperatureRows: (session.temperature_changes ?? []).map(localTime),
        ecoRows: ecoChanges(session).map(localTime),
        edit: { id: session.id, revision: session.revision, legacyCalculation: !!legacyTemperatureNote(session) },
    });
    saveManualDraft();
    $('log-card').scrollIntoView({behavior: 'smooth', block: 'center'});
};
function confirmDelete(id,live=false) {
    deleteTarget=id;
    const record=live?state.active:selectedRecord?.id===id?selectedRecord:findSession(id);
    deleteRevision=record?.revision;
    $('confirm-dialog').querySelector('[data-review-latest]').hidden=true;
    errorAt('confirm-error');$('confirm-title').textContent=live?'Discard this timer?':'Delete this session?';
    $('confirm-copy').textContent=live?'This removes the running timer without saving an energy estimate.':'You can restore this session from Recently Deleted in History.';
    $('confirm-delete').textContent=live?'Discard timer':'Delete session';showDialog('confirm-dialog');
}
$('delete-session').onclick=()=>confirmDelete(selectedRecord.id);
$('confirm-delete').onclick=()=>busy($('confirm-delete'),async()=>{
    const id = deleteTarget;
    const discardTimer = state.active?.id === id;
    await api('sessions/' + id, 'DELETE', {revision: deleteRevision});
    $('confirm-dialog').close();
    $('detail-dialog').close();
    if (state.active?.id === id) setRunningSession(null);
    if (editId === id) {
        clearManualDraft();
        resetForm();
    }
    const confirmation = discardTimer ? 'Timer discarded' : 'Moved to Recently Deleted';
    toast(confirmation + '.');
    refreshAfterSessionWrite(confirmation);
},'confirm-error');
$('stop-choice').onchange = () => {
    const earlier = $('stop-choice').value === 'earlier';
    $('stop-time-label').hidden = !earlier;
    $('stop-time').required = earlier;
    $('stop-time').disabled = !earlier;
    $('stop-time').max = toInput(now());
};
$('stop-form').onsubmit=event=>{
    event.preventDefault();busy(event.submitter,async()=>{
        const record=await api(`sessions/${stopSessionId}/stop`,'POST',{ended_at:$('stop-choice').value==='earlier'?$('stop-time').value:null});
        $('stop-dialog').close();
        if (state.active?.id === record.id) setRunningSession(null);
        openDetail(record, 'Session saved');
        refreshAfterSessionWrite('Session saved');
    },'stop-error');
};
$('rate-history').ontoggle = () => {
    if ($('rate-history').open) loadRateHistory();
};
bindSettingsForm('rate');
bindSettingsForm('settings');
$('history-month').onchange = () => loadHistory(1);
$('clear-filter').onclick = () => {
    $('history-month').value = '';
    loadHistory(1);
};
$('history-previous').onclick = () => loadHistory(historyView.page - 1, true);
$('history-next').onclick = () => loadHistory(historyView.page + 1, true);
$('retry-history').onclick = () => loadHistory();
$('recently-deleted').ontoggle = () => {
    if ($('recently-deleted').open && !$('page-history').hidden) loadDeletedSessions();
};
$('deleted-list').onclick = event => {
    const button = event.target.closest('[data-restore-session]');
    if (button) restoreDeletedSession(button);
};
$('deleted-previous').onclick = () => loadDeletedSessions(deletedView.page - 1, true);
$('deleted-next').onclick = () => loadDeletedSessions(deletedView.page + 1, true);
$('retry-deleted').onclick = () => loadDeletedSessions();
$('retry-detail-refresh').onclick = $('retry-load').onclick = () => load().catch(() => {});
if($('invite-form'))$('invite-form').onsubmit=event=>{
    event.preventDefault();busy(event.submitter,async()=>{
        const data=await api('household/invites','POST',{email:$('invite-email').value});
        $('invite-result').innerHTML=`<label>Share this one-time invitation link<input id="invite-link" type="text" readonly value="${esc(data.invite_url)}"></label><button type="button" class="btn btn-white" data-copy-invite>Copy link</button><p>Send this link directly to ${esc(data.invite.email)}. It expires in 48 hours. They will create their own sign-in and join this AC’s existing sessions.</p>`;
        $('invite-result').hidden=false;await loadHousehold();toast('Invitation ready to share.');
    },'invite-error');
};
$('session-submit').disabled=true;$('mode-live').disabled=true;$('mode-manual').disabled=true;
let initialState;try{initialState=JSON.parse($('initial-state')?.textContent||'null');}catch{}
if(initialState)applyState(initialState);else load().catch(()=>{});
changePage(location.hash.slice(1)||'overview');
setInterval(()=>{refreshDateBounds();updateTimer();},1000);
document.addEventListener('focusin',refreshDateBounds);
document.addEventListener('input',refreshDateBounds);
document.addEventListener('click',refreshDateBounds,true);
document.addEventListener('keydown',event=>{if(event.key==='Enter')refreshDateBounds();},true);
setInterval(()=>{if(!document.hidden&&!document.querySelector('dialog[open]')&&Date.now()-lastLoadedAt>(state?.active?14000:29000))load().catch(()=>{});},15000);
window.addEventListener('focus',()=>{if(state&&Date.now()-lastLoadedAt>5000&&!document.querySelector('dialog[open]'))load().catch(()=>{});});
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&Date.now()-lastLoadedAt>5000&&!document.querySelector('dialog[open]'))load().catch(()=>{});});
if('serviceWorker' in navigator && window.isSecureContext) navigator.serviceWorker.register('/sw.js').catch(()=>{});
