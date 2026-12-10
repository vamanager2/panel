import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import Button from '@/components/elements/Button';
import Spinner from '@/components/elements/Spinner';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import { useFlashKey } from '@/plugins/useFlash';
import { getMinecraftPlayers, MinecraftPlayers, sendServerCommand } from '@/api/server/minecraft';

const POLL_MS = 15_000;

export default ({ onChanged }: { onChanged: () => void }) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const [canConsole] = usePermissions('control.console');
    const { clearFlashes, clearAndAddHttpError } = useFlashKey('minecraft:players');
    const [data, setData] = useState<MinecraftPlayers | null>(null);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);

    const load = () => {
        setLoading(true);
        getMinecraftPlayers(uuid)
            .then((d) => {
                setData(d);
                clearFlashes();
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setLoading(false));
    };

    useEffect(() => {
        if (status !== 'running') {
            setData(null);
            return;
        }
        load();
        const timer = setInterval(() => {
            if (document.visibilityState === 'visible') load();
        }, POLL_MS);

        return () => clearInterval(timer);
    }, [uuid, status]);

    const run = (name: string, command: string) => {
        setBusy(name);
        sendServerCommand(uuid, command)
            .then(() => new Promise((resolve) => setTimeout(resolve, 1500)))
            .then(() => {
                load();
                onChanged();
            })
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setBusy(null));
    };

    return (
        <TitledGreyBox title={'Players'} css={tw`mb-6`}>
            <FlashMessageRender byKey={'minecraft:players'} css={tw`mb-3`} />
            {status !== 'running' ? (
                <p css={tw`text-sm text-neutral-300`}>Start the server to see who is online.</p>
            ) : !data ? (
                <Spinner size={'small'} centered />
            ) : !data.reachable ? (
                <p css={tw`text-sm text-neutral-300`}>
                    The server is not answering yet. If it has just started, it will show up in a moment.
                </p>
            ) : (
                <>
                    <div css={tw`flex items-center justify-between text-sm mb-3`}>
                        <span css={tw`text-neutral-100`}>
                            <span css={tw`font-pixel text-lg`}>{data.online}</span>
                            <span css={tw`text-neutral-400`}> / {data.max} online</span>
                        </span>
                        <span css={tw`text-neutral-400 text-xs text-right`}>
                            {data.version}
                            {data.latencyMs !== null && ` · ${data.latencyMs} ms`}
                            {loading && ' · checking…'}
                        </span>
                    </div>
                    {data.motd && <p css={tw`text-xs text-neutral-400 mb-3 break-words`}>{data.motd}</p>}
                    {data.players.length === 0 ? (
                        <p css={tw`text-sm text-neutral-300`}>Nobody is online.</p>
                    ) : (
                        <ul>
                            {data.players.map((p) => (
                                <li
                                    key={p.name}
                                    css={tw`flex items-center justify-between py-1 border-b border-neutral-700 last:border-0`}
                                >
                                    <span css={tw`text-sm text-neutral-100`}>{p.name}</span>
                                    {canConsole && (
                                        <span css={tw`flex gap-2`}>
                                            <Button
                                                size={'xsmall'}
                                                color={'grey'}
                                                isSecondary
                                                disabled={busy !== null}
                                                onClick={() => run(p.name, `op ${p.name}`)}
                                            >
                                                Op
                                            </Button>
                                            <Button
                                                size={'xsmall'}
                                                color={'red'}
                                                isSecondary
                                                disabled={busy !== null}
                                                isLoading={busy === p.name}
                                                onClick={() => run(p.name, `kick ${p.name}`)}
                                            >
                                                Kick
                                            </Button>
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {!data.complete && (
                        <p css={tw`text-xs text-neutral-400 mt-3`}>
                            Showing {data.players.length} of {data.online}. Turn on RCON under Properties to list
                            everyone.
                        </p>
                    )}
                </>
            )}
        </TitledGreyBox>
    );
};
