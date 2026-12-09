import {
    chunkedUpload,
    chunkRanges,
    OffsetMismatchError,
    sessionResourceUrl,
    UploadSession,
    UploadTransport,
} from '@/lib/chunkedUpload';

const fileOf = (size: number, name = 'world.zip') => Object.assign(new Blob([new Uint8Array(size)]), { name });

/** A fake node that stores received bytes and can be told to fail. */
const fakeNode = (opts: { failPuts?: number; partialOnFail?: number } = {}) => {
    let size = 0;
    let received = 0;
    let failPuts = opts.failPuts ?? 0;
    const calls: string[] = [];
    const state = (): UploadSession => ({
        id: 'abc',
        size,
        received,
        chunk_size: 50 << 20,
        complete: received === size,
    });
    const transport: UploadTransport = {
        createSession: async (url, body) => {
            calls.push(`create ${url} ${body.name} ${body.size}`);
            size = body.size;
            return state();
        },
        getSession: async (url) => {
            calls.push(`get ${url}`);
            return state();
        },
        putChunk: async (url, data, onProgress) => {
            calls.push(`put ${url} ${data.size}`);
            const offset = Number(new URL(url).searchParams.get('offset'));
            if (offset !== received) throw new OffsetMismatchError(received);
            if (failPuts > 0) {
                failPuts--;
                received += opts.partialOnFail ?? 0; // part of the chunk landed before the drop
                throw new Error('network error');
            }
            received += data.size;
            onProgress(data.size);
            return state();
        },
        deleteSession: async (url) => {
            calls.push(`delete ${url}`);
        },
    };
    return { transport, calls, received: () => received };
};

describe('chunkedUpload', () => {
    const sessionUrl = 'https://panel.test/api/node-proxy/n1/upload/session?token=jwt';

    it('builds session urls and ranges', () => {
        expect(sessionResourceUrl(sessionUrl, 'abc')).toBe('https://panel.test/api/node-proxy/n1/upload/session/abc');
        expect(chunkRanges(10, 0, 4)).toEqual([
            [0, 4],
            [4, 8],
            [8, 10],
        ]);
        expect(chunkRanges(10, 8, 4)).toEqual([[8, 10]]);
    });

    it('sends the file in chunks no larger than the chunk size', async () => {
        const node = fakeNode();
        const progress: number[] = [];
        await chunkedUpload({
            file: fileOf(10),
            sessionUrl,
            directory: '/',
            transport: node.transport,
            chunkSize: 4,
            onProgress: (n) => progress.push(n),
        });

        expect(node.received()).toBe(10);
        expect(node.calls.filter((c) => c.startsWith('put')).map((c) => c.split(' ')[2])).toEqual(['4', '4', '2']);
        expect(progress[progress.length - 1]).toBe(10);
    });

    it('never sends chunks above 50 MB', async () => {
        const node = fakeNode();
        await chunkedUpload({
            file: fileOf(120 << 20),
            sessionUrl,
            directory: '/',
            transport: node.transport,
            chunkSize: 500 << 20,
        });
        const sizes = node.calls.filter((c) => c.startsWith('put')).map((c) => Number(c.split(' ')[2]));
        expect(Math.max(...sizes)).toBeLessThanOrEqual(50 << 20);
        expect(node.received()).toBe(120 << 20);
    });

    it('resumes from the position the node reports after a dropped chunk', async () => {
        const node = fakeNode({ failPuts: 2, partialOnFail: 1 });
        await chunkedUpload({
            file: fileOf(10),
            sessionUrl,
            directory: '/',
            transport: node.transport,
            chunkSize: 4,
            retryDelay: () => 0,
        });

        expect(node.received()).toBe(10);
        expect(node.calls.some((c) => c.startsWith('get'))).toBe(true);
    });

    it('gives up after too many failures and cancels the session', async () => {
        const node = fakeNode({ failPuts: 100 });
        await expect(
            chunkedUpload({
                file: fileOf(10),
                sessionUrl,
                directory: '/',
                transport: node.transport,
                maxRetries: 2,
                retryDelay: () => 0,
            })
        ).rejects.toThrow('network error');
        expect(node.calls[node.calls.length - 1]).toMatch(/^delete /);
    });

    it('stops and cancels when aborted', async () => {
        const node = fakeNode();
        const controller = new AbortController();
        controller.abort();
        await expect(
            chunkedUpload({
                file: fileOf(10),
                sessionUrl,
                directory: '/',
                transport: node.transport,
                chunkSize: 4,
                signal: controller.signal,
            })
        ).rejects.toThrow('cancelled');
        expect(node.calls.some((c) => c.startsWith('delete'))).toBe(true);
    });

    it('finishes empty files without sending chunks', async () => {
        const node = fakeNode();
        await chunkedUpload({ file: fileOf(0), sessionUrl, directory: '/', transport: node.transport });
        expect(node.calls.filter((c) => c.startsWith('put'))).toHaveLength(0);
    });
});
