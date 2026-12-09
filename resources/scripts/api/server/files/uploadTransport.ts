import axios, { AxiosError } from 'axios';
import { OffsetMismatchError, UploadSession, UploadTransport } from '@/lib/chunkedUpload';

// Plain axios: these requests go to the node (through the Panel's /api/node-proxy), so
// the Panel's session headers must not be attached.
const client = axios.create({ headers: { Accept: 'application/json' } });

const axiosUploadTransport: UploadTransport = {
    createSession: async (url, body) => (await client.post<UploadSession>(url, body)).data,

    getSession: async (url) => (await client.get<UploadSession>(url)).data,

    putChunk: async (url, data, onProgress, signal) => {
        try {
            const res = await client.put<UploadSession>(url, data, {
                signal,
                headers: { 'Content-Type': 'application/octet-stream' },
                onUploadProgress: (e) => onProgress(e.loaded),
            });
            return res.data;
        } catch (error) {
            const response = (error as AxiosError<{ received?: number }>).response;
            if (response?.status === 409 && typeof response.data?.received === 'number') {
                throw new OffsetMismatchError(response.data.received);
            }
            throw error;
        }
    },

    deleteSession: async (url) => {
        await client.delete(url);
    },
};

export default axiosUploadTransport;
