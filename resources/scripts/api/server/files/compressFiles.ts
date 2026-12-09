import { FileObject } from '@/api/server/files/loadDirectory';
import http from '@/api/http';
import { rawDataToFileObject } from '@/api/transformers';
import { waitForFileOperation } from '@/api/server/files/fileOperation';

export default async (uuid: string, directory: string, files: string[]): Promise<FileObject> => {
    const { data } = await http.post(`/api/client/servers/${uuid}/files/compress`, { root: directory, files });
    const operation = await waitForFileOperation(uuid, data.attributes);

    return rawDataToFileObject(operation.file);
};
