/**
 * Chunked, resumable uploads to a node (see the node's /upload/session API).
 *
 * Proxies such as Cloudflare reject request bodies over 100 MB, so files are sent in
 * chunks of at most 50 MB. A chunk that fails is retried; if the node reports a different
 * position (a chunk was partly written before a connection dropped), the upload continues
 * from where the node says it is.
 */

export const MAX_CHUNK_SIZE = 50 * 1024 * 1024;

export interface UploadSession {
    id: string;
    size: number;
    received: number;
    chunk_size: number;
    complete: boolean;
}

export interface UploadTransport {
    createSession(url: string, body: { name: string; directory: string; size: number }): Promise<UploadSession>;
    getSession(url: string): Promise<UploadSession>;
    putChunk(
        url: string,
        data: Blob,
        onProgress: (loaded: number) => void,
        signal?: AbortSignal
    ): Promise<UploadSession>;
    deleteSession(url: string): Promise<void>;
}

/** Thrown by a transport when the node answers 409 with its real position. */
export class OffsetMismatchError extends Error {
    constructor(public received: number) {
        super(`The node has ${received} bytes of this upload.`);
    }
}

export interface ChunkedUploadOptions {
    file: Blob & { name: string };
    sessionUrl: string;
    directory: string;
    transport: UploadTransport;
    signal?: AbortSignal;
    onProgress?: (loaded: number) => void;
    chunkSize?: number;
    maxRetries?: number;
    retryDelay?: (attempt: number) => number;
}

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/** "https://panel/api/node-proxy/x/upload/session?token=.." + id -> ".../upload/session/<id>" */
export const sessionResourceUrl = (sessionUrl: string, id: string): string =>
    `${sessionUrl.split('?')[0].replace(/\/+$/, '')}/${encodeURIComponent(id)}`;

export const chunkRanges = (size: number, start: number, chunkSize: number): Array<[number, number]> => {
    const out: Array<[number, number]> = [];
    for (let offset = start; offset < size; offset += chunkSize) {
        out.push([offset, Math.min(offset + chunkSize, size)]);
    }
    return out;
};

export async function chunkedUpload(options: ChunkedUploadOptions): Promise<void> {
    const { file, sessionUrl, directory, transport, signal, onProgress } = options;
    const maxRetries = options.maxRetries ?? 5;
    const retryDelay = options.retryDelay ?? ((attempt: number) => Math.min(1000 * 2 ** attempt, 15000));

    const session = await transport.createSession(sessionUrl, { name: file.name, directory, size: file.size });
    if (session.complete) {
        onProgress?.(file.size);
        return;
    }
    const resource = sessionResourceUrl(sessionUrl, session.id);
    const chunkSize = Math.min(options.chunkSize ?? MAX_CHUNK_SIZE, session.chunk_size || MAX_CHUNK_SIZE);

    let received = session.received;
    let failures = 0;
    try {
        while (received < file.size) {
            if (signal?.aborted) throw new DOMException('Upload cancelled', 'AbortError');
            const end = Math.min(received + chunkSize, file.size);
            const start = received;
            try {
                const result = await transport.putChunk(
                    `${resource}?offset=${start}`,
                    file.slice(start, end),
                    (loaded) => onProgress?.(start + loaded),
                    signal
                );
                received = result.received;
                failures = 0;
                if (result.complete) break;
            } catch (error) {
                if (signal?.aborted || (error as Error)?.name === 'AbortError') throw error;
                if (error instanceof OffsetMismatchError) {
                    received = error.received;
                    continue;
                }
                if (++failures > maxRetries) throw error;
                await sleep(retryDelay(failures));
                // Ask the node how much it really has before sending again.
                received = (await transport.getSession(resource)).received;
            }
        }
        onProgress?.(file.size);
    } catch (error) {
        transport.deleteSession(resource).catch(() => undefined);
        throw error;
    }
}
