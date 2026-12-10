import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import Button from '@/components/elements/Button';
import Input from '@/components/elements/Input';
import Spinner from '@/components/elements/Spinner';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { useFlashKey } from '@/plugins/useFlash';
import { lookupMinecraftProfile, readOptionalFile, saveFileContents, sendServerCommand } from '@/api/server/minecraft';
import {
    AccessList,
    accessListCommand,
    accessListFile,
    accessListToFile,
    addToAccessList,
    OpEntry,
    parseAccessList,
    PLAYER_NAME,
    removeFromAccessList,
    WhitelistEntry,
} from '@/lib/minecraft';

interface Props {
    list: AccessList;
    title: string;
    description: string;
    offlineMode: boolean;
    // Bumped by the parent when something else (the player list) changed the files.
    reloadKey: number;
}

export default ({ list, title, description, offlineMode, reloadKey }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const [canConsole, canUpdate] = usePermissions(['control.console', 'file.update']);
    const flashKey = `minecraft:${list}`;
    const { clearFlashes, clearAndAddHttpError, addError } = useFlashKey(flashKey);
    const [entries, setEntries] = useState<(WhitelistEntry | OpEntry)[] | null>(null);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);

    const running = status === 'running';
    // A running server keeps the list in memory and overwrites the file, so changes go
    // through console commands; a stopped one is edited directly.
    const canEdit = running ? canConsole : canUpdate;

    const load = () =>
        readOptionalFile(uuid, accessListFile[list])
            .then((text) => setEntries(text === null ? [] : parseAccessList(text)))
            .catch((error) => {
                setEntries([]);
                clearAndAddHttpError(error);
            });

    useEffect(() => {
        load();
    }, [uuid, reloadKey]);

    const change = async (action: 'add' | 'remove', player: string) => {
        clearFlashes();
        setBusy(true);
        try {
            if (running) {
                await sendServerCommand(uuid, accessListCommand(list, action, player));
                // The server writes the file shortly after the command; wait until it shows.
                for (let i = 0; i < 10; i++) {
                    await new Promise((resolve) => setTimeout(resolve, 600));
                    const text = await readOptionalFile(uuid, accessListFile[list]);
                    const listed = parseAccessList(text ?? '[]').some(
                        (e) => e.name.toLowerCase() === player.toLowerCase()
                    );
                    if (listed === (action === 'add')) break;
                }
            } else {
                const current = parseAccessList<WhitelistEntry>(
                    (await readOptionalFile(uuid, accessListFile[list])) ?? '[]'
                );
                const next =
                    action === 'add'
                        ? addToAccessList(list, current, await lookupMinecraftProfile(uuid, player, offlineMode))
                        : removeFromAccessList(current, player);
                await saveFileContents(uuid, accessListFile[list], accessListToFile(next));
            }
            if (action === 'add') setName('');
            await load();
        } catch (error: any) {
            if (error?.response) clearAndAddHttpError(error);
            else addError(error?.message || String(error));
        } finally {
            setBusy(false);
        }
    };

    const valid = PLAYER_NAME.test(name);

    return (
        <TitledGreyBox title={title} css={tw`mb-6`}>
            <FlashMessageRender byKey={flashKey} css={tw`mb-3`} />
            <p css={tw`text-xs text-neutral-400 mb-3`}>{description}</p>
            {entries === null ? (
                <Spinner size={'small'} centered />
            ) : (
                <>
                    {entries.length === 0 ? (
                        <p css={tw`text-sm text-neutral-300 mb-3`}>Nobody yet.</p>
                    ) : (
                        <ul css={tw`mb-3`}>
                            {entries.map((e) => (
                                <li
                                    key={e.uuid || e.name}
                                    css={tw`flex items-center justify-between py-1 border-b border-neutral-700 last:border-0`}
                                >
                                    <span css={tw`text-sm text-neutral-100`}>
                                        {e.name}
                                        {'level' in e && e.level !== 4 && (
                                            <span css={tw`text-xs text-neutral-400`}> · level {e.level}</span>
                                        )}
                                    </span>
                                    {canEdit && (
                                        <Button
                                            size={'xsmall'}
                                            color={'red'}
                                            isSecondary
                                            disabled={busy}
                                            onClick={() => change('remove', e.name)}
                                        >
                                            Remove
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {canEdit ? (
                        <form
                            css={tw`flex gap-2`}
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (valid) change('add', name);
                            }}
                        >
                            <Input
                                type={'text'}
                                placeholder={'Player name'}
                                value={name}
                                maxLength={16}
                                onChange={(e) => setName(e.currentTarget.value.trim())}
                            />
                            <Button type={'submit'} size={'small'} disabled={!valid || busy} isLoading={busy}>
                                Add
                            </Button>
                        </form>
                    ) : (
                        <p css={tw`text-xs text-neutral-400`}>
                            {running
                                ? 'Changing this list while the server runs needs console access.'
                                : 'Changing this list needs permission to edit files.'}
                        </p>
                    )}
                </>
            )}
        </TitledGreyBox>
    );
};
