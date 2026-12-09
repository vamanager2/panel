import { pollUntil, PollTimeoutError } from '@/lib/pollUntil';

describe('pollUntil', () => {
    it('returns as soon as the value is done', async () => {
        const values = ['running', 'running', 'completed'];
        const check = jest.fn(async () => values.shift()!);
        const sleep = jest.fn(async () => undefined);

        await expect(pollUntil(check, (v) => v !== 'running', { sleep })).resolves.toBe('completed');
        expect(check).toHaveBeenCalledTimes(3);
        expect(sleep).toHaveBeenCalledTimes(2);
    });

    it('does not wait when the first answer is final', async () => {
        const sleep = jest.fn(async () => undefined);
        await pollUntil(
            async () => 'failed',
            (v) => v !== 'running',
            { sleep }
        );
        expect(sleep).not.toHaveBeenCalled();
    });

    it('gives up after the timeout', async () => {
        let t = 0;
        const result = pollUntil(
            async () => 'running',
            () => false,
            {
                interval: 1000,
                timeout: 5000,
                now: () => t,
                sleep: async (ms) => {
                    t += ms;
                },
            }
        );
        await expect(result).rejects.toBeInstanceOf(PollTimeoutError);
    });
});
