/**
 * Light / dark theme.
 *
 * The visitor's choice is one of 'system', 'light' or 'dark' and is kept in
 * localStorage under 'theme'; with nothing saved it is 'system', which follows
 * prefers-color-scheme. The inline script in calculator/page.blade.php applies
 * the same rule before first paint, so the page never flashes the wrong theme;
 * this module keeps it in step afterwards and drives the switcher.
 *
 * Whenever the applied theme changes, a 'themechange' event is fired on
 * document with { dark: boolean } as its detail (used by the cost chart).
 */

const STORAGE_KEY = 'theme';
const CHOICES = ['system', 'light', 'dark'];
const THEME_COLORS = { light: '#1d4ed8', dark: '#0d2560' };

const systemQuery = window.matchMedia('(prefers-color-scheme: dark)');

function savedChoice() {
    try {
        const choice = localStorage.getItem(STORAGE_KEY);
        return CHOICES.includes(choice) ? choice : 'system';
    } catch {
        return 'system';
    }
}

function saveChoice(choice) {
    try {
        if (choice === 'system') {
            localStorage.removeItem(STORAGE_KEY);
        } else {
            localStorage.setItem(STORAGE_KEY, choice);
        }
    } catch {
        // Storage can be unavailable (private browsing); the choice then lasts for this page only.
    }
}

function isDark(choice) {
    return choice === 'dark' || (choice === 'system' && systemQuery.matches);
}

let currentChoice = savedChoice();

function apply() {
    const root = document.documentElement;
    const dark = isDark(currentChoice);
    const changed = root.classList.contains('dark') !== dark;

    root.classList.toggle('dark', dark);
    document
        .querySelector('meta[name="theme-color"]')
        ?.setAttribute('content', dark ? THEME_COLORS.dark : THEME_COLORS.light);

    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
        const checked = button.dataset.themeChoice === currentChoice;
        button.setAttribute('aria-checked', String(checked));
        button.tabIndex = checked ? 0 : -1;
    });

    if (changed) {
        document.dispatchEvent(new CustomEvent('themechange', { detail: { dark } }));
    }
}

function choose(choice) {
    currentChoice = choice;
    saveChoice(choice);
    apply();
}

/**
 * The switcher is a radio group: arrow keys move the choice, as with native radios.
 */
function initSwitcher(group) {
    const buttons = [...group.querySelectorAll('[data-theme-choice]')];

    buttons.forEach((button, index) => {
        button.addEventListener('click', () => {
            choose(button.dataset.themeChoice);
        });
        button.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
            if (!step) {
                return;
            }
            event.preventDefault();
            const next = buttons[(index + step + buttons.length) % buttons.length];
            choose(next.dataset.themeChoice);
            next.focus();
        });
    });
}

systemQuery.addEventListener('change', apply);

window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_KEY) {
        currentChoice = savedChoice();
        apply();
    }
});

document.querySelectorAll('[data-theme-switcher]').forEach(initSwitcher);
apply();
