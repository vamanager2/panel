import http from '@/api/http';
import { pollUntil } from '@/lib/pollUntil';

export interface FileOperation {
    id: string;
    type: 'compress' | 'decompress';
    status: 'running' | 'completed' | 'failed';
    error: string | null;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    file: any | null;
}

/**
 * Compress/decompress run as queued jobs on the Panel; this waits for one to finish and
 * throws its error if it failed.
 */
export const waitForFileOperation = async (uuid: string, operation: FileOperation): Promise<FileOperation> => {
    const final = await pollUntil(
        async () => {
            if (operation.status !== 'running') return operation;
            const { data } = await http.get(`/api/client/servers/${uuid}/files/operations/${operation.id}`);
            return (operation = data.attributes as FileOperation);
        },
        (op) => op.status !== 'running'
    );

    if (final.status === 'failed') {
        throw new Error(final.error || 'The node could not complete the operation.');
    }

    return final;
};
