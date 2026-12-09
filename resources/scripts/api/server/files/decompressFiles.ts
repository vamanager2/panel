import http from '@/api/http';
import { waitForFileOperation } from '@/api/server/files/fileOperation';

export default async (uuid: string, directory: string, file: string): Promise<void> => {
    const { data } = await http.post(`/api/client/servers/${uuid}/files/decompress`, { root: directory, file });
    await waitForFileOperation(uuid, data.attributes);
};
