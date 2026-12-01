(() => {
    const storageKey = 'campusmate-theme';
    const root = document.documentElement;

    const readTheme = () => {
        try {
            return window.localStorage.getItem(storageKey) === 'dark'
                ? 'dark'
                : 'light';
        } catch (error) {
            console.warn('Could not read the saved theme preference.', error);
            return 'light';
        }
    };

    const updateButton = (theme) => {
        let button = document.querySelector('[data-theme-toggle]');
        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'theme-toggle theme-toggle-floating';
            button.setAttribute('data-theme-toggle', '');
            document.body.append(button);
        }

        const isDark = theme === 'dark';
        const icon = document.createElement('span');
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = isDark ? '☀️' : '🌙';
        button.replaceChildren(icon);
        button.setAttribute('aria-pressed', String(isDark));
        button.setAttribute(
            'aria-label',
            isDark ? 'Switch to light mode' : 'Switch to dark mode'
        );
        button.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
    };

    const setTheme = (theme, savePreference) => {
        root.dataset.theme = theme;
        updateButton(theme);

        if (savePreference) {
            try {
                window.localStorage.setItem(storageKey, theme);
            } catch (error) {
                console.warn('Could not save the theme preference.', error);
            }
        }
    };

    root.dataset.theme = readTheme();

    const mountToggle = () => {
        const button = document.querySelector('[data-theme-toggle]');
        if (!button) {
            updateButton(root.dataset.theme);
        }

        document
            .querySelector('[data-theme-toggle]')
            .addEventListener('click', () => {
                setTheme(
                    root.dataset.theme === 'dark' ? 'light' : 'dark',
                    true
                );
            });
        updateButton(root.dataset.theme);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountToggle, { once: true });
    } else {
        mountToggle();
    }
})();
