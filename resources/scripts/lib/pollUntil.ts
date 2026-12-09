/**
 * Calls `check` until it returns a value for which `done` is true, waiting `interval` ms
 * between calls. Used for long operations that run as queued jobs on the Panel, so that
 * no single request has to stay open (proxies such as Cloudflare cut them at 100 s).
 */
export interface PollOptions {
    interval?: number;
    timeout?: number;
    sleep?: (ms: number) => Promise<void>;
    now?: () => number;
}

export class PollTimeoutError extends Error {}

export async function pollUntil<T>(
    check: () => Promise<T>,
    done: (value: T) => boolean,
    options: PollOptions = {}
): Promise<T> {
    const interval = options.interval ?? 2000;
    const timeout = options.timeout ?? 30 * 60 * 1000;
    const sleep = options.sleep ?? ((ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms)));
    const now = options.now ?? Date.now;

    const deadline = now() + timeout;
    for (;;) {
        const value = await check();
        if (done(value)) return value;
        if (now() >= deadline) {
            throw new PollTimeoutError('This is taking a long time. It keeps running in the background.');
        }
        await sleep(interval);
    }
}
