(() => {
    'use strict';
    const id = name => document.getElementById(name);

    window.renderCoolingStage = ({state, mode, editId, value}) => {
        value = Math.min(30, Math.max(16, Number(value) || 26));
        const running = !!state?.active && mode === 'live' && !editId;
        const slider = id('session-target-slider');
        slider.value = value;
        slider.disabled = running;
        slider.setAttribute('aria-valuetext', `${value} degrees Celsius`);
        id('temperature-dial').style.setProperty('--dial-progress', String((value - 16) / 14));
        id('temperature-dial-panel').dataset.running = String(running);
        const status = id('session-control-status');
        status.textContent = running ? 'Session running' : editId ? 'Editing session' : mode === 'manual' ? 'Logging past use' : 'Ready to log';
        status.dataset.running = String(running);
        id('dial-label').textContent = running ? 'Recorded target' : 'Starting temperature';
        id('dial-caption').textContent = running ? 'Running session' : 'Session target';
        id('dial-help').textContent = running
            ? 'Changed the AC setting? Log the new temperature and its time.'
            : 'Match the target set on your AC.';
        id('temp-minus').disabled = running || value <= 16;
        id('temp-plus').disabled = running || value >= 30;
        id('hero-temperature-action').hidden = !running;
    };

    id('session-target-slider').addEventListener('input', event => {
        if (!event.target.disabled && typeof window.setTemperature === 'function') {
            window.setTemperature(Number(event.target.value));
        }
    });
})();
