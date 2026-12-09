/**
 * @jest-environment jsdom
 */
import { activeScheme, setScheme, STORAGE_KEY, toggleScheme } from '@/lib/colorScheme';

const mockSystem = (light: boolean) => {
    Object.defineProperty(window, 'matchMedia', {
        writable: true,
        configurable: true,
        value: jest.fn().mockImplementation((query: string) => ({
            matches: light && query.includes('light'),
            media: query,
            addEventListener: jest.fn(),
            removeEventListener: jest.fn(),
        })),
    });
};

describe('@/lib/colorScheme', () => {
    beforeEach(() => {
        window.localStorage.clear();
        document.documentElement.removeAttribute('data-theme');
    });

    it('follows the OS when nothing is saved', () => {
        mockSystem(true);
        expect(activeScheme()).toBe('light');
        mockSystem(false);
        expect(activeScheme()).toBe('dark');
    });

    it('saves an explicit choice and sets data-theme', () => {
        mockSystem(false);
        setScheme('light');
        expect(window.localStorage.getItem(STORAGE_KEY)).toBe('light');
        expect(document.documentElement).toHaveAttribute('data-theme', 'light');
        expect(activeScheme()).toBe('light');
    });

    it('toggles and forgets the choice when it matches the OS again', () => {
        mockSystem(false);
        expect(toggleScheme()).toBe('light');
        expect(window.localStorage.getItem(STORAGE_KEY)).toBe('light');

        expect(toggleScheme()).toBe('dark');
        expect(window.localStorage.getItem(STORAGE_KEY)).toBeNull();
        expect(document.documentElement).not.toHaveAttribute('data-theme');
    });
});
