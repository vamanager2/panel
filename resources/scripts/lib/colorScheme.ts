/**
 * Light/dark handling for VAManager 2.0.
 *
 * - No saved choice: follow the OS (prefers-color-scheme), live.
 * - Saved choice: set <html data-theme="light|dark"> (see assets/css/theme-vars.css).
 *
 * The same storage key is read by an inline script in templates/wrapper.blade.php so the page
 * never flashes the wrong theme before the bundle loads.
 */
export type Scheme = 'light' | 'dark';

export const STORAGE_KEY = 'vm-theme';

const media = (): MediaQueryList | null =>
    typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;

export const systemScheme = (): Scheme => (media()?.matches ? 'light' : 'dark');

export const storedScheme = (): Scheme | null => {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);
        return value === 'light' || value === 'dark' ? value : null;
    } catch {
        return null;
    }
};

export const activeScheme = (): Scheme => storedScheme() ?? systemScheme();

export const applyScheme = (scheme: Scheme | null): void => {
    const root = document.documentElement;
    if (scheme) {
        root.setAttribute('data-theme', scheme);
    } else {
        root.removeAttribute('data-theme');
    }
    window.dispatchEvent(new CustomEvent('vm:scheme', { detail: activeScheme() }));
};

export const setScheme = (scheme: Scheme | null): void => {
    try {
        if (scheme) {
            window.localStorage.setItem(STORAGE_KEY, scheme);
        } else {
            window.localStorage.removeItem(STORAGE_KEY);
        }
    } catch {
        // Storage can be unavailable (private mode); the choice then lasts for this page only.
    }
    applyScheme(scheme);
};

/** Flip between light and dark, saving the choice. If the result equals the OS setting, forget it again. */
export const toggleScheme = (): Scheme => {
    const next: Scheme = activeScheme() === 'dark' ? 'light' : 'dark';
    setScheme(next === systemScheme() ? null : next);
    return next;
};

/** Subscribe to scheme changes from either the toggle or the OS. Returns an unsubscribe function. */
export const onSchemeChange = (callback: (scheme: Scheme) => void): (() => void) => {
    const handler = () => callback(activeScheme());
    const mq = media();
    window.addEventListener('vm:scheme', handler);
    mq?.addEventListener?.('change', handler);
    return () => {
        window.removeEventListener('vm:scheme', handler);
        mq?.removeEventListener?.('change', handler);
    };
};
