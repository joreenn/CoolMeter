(() => {
    'use strict';
    let last = null;
    const id = name => document.getElementById(name);
    const icon = name => `<svg class="icon" aria-hidden="true"><use href="#${name}"/></svg>`;
    const capitalize = value => value.charAt(0).toUpperCase() + value.slice(1);

    window.renderCoolingStage = props => {
        last = props;
        const {state, mode, editId} = props;
        const value = Math.min(30, Math.max(16, Number(props.value) || 26));
        const running = !!state?.active && mode === 'live' && !editId;
        const heat = running ? state.active.room_heat : document.querySelector('[name="room_heat"]:checked')?.value || 'warm';
        const fan = running ? state.active.fan : id('fan').value;
        const slider = id('session-target-slider');
        slider.value = value;
        slider.disabled = running;
        slider.setAttribute('aria-valuetext', `${value} degrees Celsius`);
        id('temperature-dial').style.setProperty('--dial-progress', String((value - 16) / 14));
        id('climate-board').dataset.running = String(running);
        id('climate-board').dataset.heat = heat;
        id('room-fan-label').textContent = `${capitalize(fan)} fan`;
        id('room-heat-label').textContent = {comfortable:'Comfortable start',warm:'Warm start',hot:'Very hot start'}[heat];
        id('room-session-status').textContent = running ? 'Session running' : mode === 'manual' ? 'Logging past use' : 'Ready to log';
        id('dial-label').textContent = running ? 'Your recorded target' : editId ? 'Starting target for this session' : 'Choose your starting target';
        id('dial-caption').textContent = running ? 'Running session' : 'Session target';
        id('form-target-label').textContent = `${value}°C`;
        id('dial-help').textContent = running
            ? 'Changed the AC temperature? Log the change so later intervals use the new target.'
            : 'Slide or tap + / − to match the temperature set on your AC.';
        id('temp-minus').disabled = running || value <= 16;
        id('temp-plus').disabled = running || value >= 30;
        const action = id('hero-session-action');
        action.dataset.action = running ? 'stop' : 'focus-log';
        action.innerHTML = icon(running ? 'stop' : 'plus') + (running ? 'Finish this session' : editId ? 'Review session details' : mode === 'manual' ? 'Enter session details' : 'Set up a session');
        id('hero-temperature-action').hidden = !running;
    };

    id('session-target-slider').addEventListener('input', event => {
        if (!event.target.disabled && typeof window.setTemperature === 'function') {
            window.setTemperature(Number(event.target.value));
        }
    });
    document.addEventListener('change', event => {
        if (last && event.target.matches('[name="room_heat"], #fan')) window.renderCoolingStage(last);
    });
})();
