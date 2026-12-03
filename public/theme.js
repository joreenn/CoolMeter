(() => {
    const root = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    let preference;
    try { preference = localStorage.getItem('coolmeter-theme'); } catch (_) {}
    const apply = (theme) => {
        root.dataset.theme = theme;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#0b1627' : '#f2f7fc');
        document.querySelectorAll('[data-theme-toggle]').forEach(button => {
            const dark = theme === 'dark';
            button.setAttribute('aria-label', `Switch to ${dark ? 'light' : 'dark'} theme`);
            button.setAttribute('aria-pressed', String(dark));
            button.innerHTML = `<span class="theme-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${dark ? '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1 1M18 18l1 1M5 19l1-1M18 6l1-1"/>' : '<path d="M20 14A8.5 8.5 0 0 1 10 4a8.5 8.5 0 1 0 10 10Z"/>'}</svg></span><span>${dark ? 'Light theme' : 'Dark theme'}</span>`;
        });
    };
    const current = () => preference === 'light' || preference === 'dark' ? preference : system.matches ? 'dark' : 'light';
    apply(current());
    document.addEventListener('DOMContentLoaded', () => apply(current()));
    document.addEventListener('click', event => {
        if (!event.target.closest('[data-theme-toggle]')) return;
        preference = root.dataset.theme === 'dark' ? 'light' : 'dark';
        try { localStorage.setItem('coolmeter-theme', preference); } catch (_) {}
        apply(preference);
    });
    system.addEventListener('change', () => { if (!preference) apply(current()); });
    window.addEventListener('storage', event => {
        if (event.key !== 'coolmeter-theme') return;
        preference = event.newValue;
        apply(current());
    });
})();

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-password-toggle]').forEach(button => {
        const field = document.getElementById(button.getAttribute('aria-controls'));
        if (!field) return;

        button.hidden = false;
        button.addEventListener('click', () => {
            const showPassword = field.type === 'password';
            field.type = showPassword ? 'text' : 'password';

            const action = showPassword ? 'Hide' : 'Show';
            button.textContent = action;
            button.setAttribute('aria-label', `${action} ${button.dataset.passwordToggle}`);
        });
    });
});
