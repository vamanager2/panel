import http from '@/api/http';

export interface FileUploadUrls {
    /** Single multipart POST (classic). */
    url: string;
    /** Chunked, resumable upload session; works behind Cloudflare's body size limit. */
    sessionUrl: string;
}

export const getFileUploadUrls = async (uuid: string): Promise<FileUploadUrls> => {
    const { data } = await http.get(`/api/client/servers/${uuid}/files/upload`);

    return {
        url: data.attributes.url,
        sessionUrl: data.attributes.session_url ?? data.attributes.url.replace('/upload/file?', '/upload/session?'),
    };
};

export default async (uuid: string): Promise<string> => (await getFileUploadUrls(uuid)).url;
