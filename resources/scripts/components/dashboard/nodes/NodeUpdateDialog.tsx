import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import { Dialog } from '@/components/elements/dialog';
import { Button } from '@/components/elements/button/index';
import Select from '@/components/elements/Select';
import Label from '@/components/elements/Label';
import Spinner from '@/components/elements/Spinner';
import { Alert } from '@/components/elements/alert';
import { httpErrorToHuman } from '@/api/http';
import { PairedNode } from '@/api/nodes';
import { startNodeUpdate, useNodeUpdate } from '@/api/nodeUpdate';
import { bytesToString } from '@/lib/formatters';

const WARNINGS = [
    { seconds: 60, label: 'Warn players, update in 1 minute' },
    { seconds: 300, label: 'Warn players, update in 5 minutes' },
    { seconds: 0, label: 'Update now, no warning' },
];

const players = (n: number | null) => (n === null ? '' : n === 1 ? ' · 1 player online' : ` · ${n} players online`);

interface Props {
    node: PairedNode;
    release: string;
    open: boolean;
    onClose: () => void;
    onUpdated: () => void;
}

export default ({ node, release, open, onClose, onUpdated }: Props) => {
    const [started, setStarted] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [warn, setWarn] = useState(60);
    // Poll while the update runs; the node drops offline while it restarts.
    const { data, error: loadError } = useNodeUpdate(open ? node.uuid : null, !started, {
        refreshInterval: started ? 2000 : 0,
        revalidateOnFocus: false,
    });

    useEffect(() => {
        if (!open) {
            setStarted(false);
            setError(null);
        }
    }, [open]);

    const status = data?.status;
    const done = started && data?.current === release;
    const failed = started && status?.state === 'failed';
    useEffect(() => {
        if (done) onUpdated();
    }, [done]);

    const start = () => {
        setBusy(true);
        setError(null);
        startNodeUpdate(node.uuid, release, warn)
            .then(() => setStarted(true))
            .catch((e) => setError(httpErrorToHuman(e)))
            .then(() => setBusy(false));
    };

    let progress = 'Starting';
    if (done) {
        progress = `Updated to ${release}. The servers that were running are starting again.`;
    } else if (status?.state === 'downloading') {
        progress =
            status.size > 0
                ? `Downloading ${bytesToString(status.downloaded)} of ${bytesToString(status.size)}`
                : 'Downloading';
    } else if (status?.state === 'waiting') {
        progress = status.installAt
            ? `Players warned. Installing at ${status.installAt.toLocaleTimeString()}`
            : 'Players warned';
    } else if (status?.state === 'installing' || (started && !status)) {
        progress = 'Installing: the node stops its servers, updates and starts again. This takes a minute or two.';
    }

    return (
        <Dialog
            open={open}
            onClose={() => !busy && onClose()}
            title={`Update ${node.name}`}
            description={`From ${node.version ?? 'unknown'} to ${release}`}
            preventExternalClose={busy}
        >
            {(error || loadError) && (
                <Alert type={'danger'} className={'mt-4'}>
                    {error || httpErrorToHuman(loadError)}
                </Alert>
            )}
            {!started && !data && !loadError && (
                <div css={tw`flex justify-center py-8`}>
                    <Spinner size={'large'} />
                </div>
            )}
            {!started && data && !data.supported && (
                <div css={tw`mt-4 space-y-3 text-sm text-neutral-300`}>
                    <Alert type={'warning'}>
                        {node.name} runs {node.version ?? 'a version'} from before updates from the Panel.
                    </Alert>
                    <p>
                        Run the{' '}
                        <a
                            href={`/api/client/nodes/${node.uuid}/update/installer`}
                            css={tw`text-primary-300 underline`}
                        >
                            {release} installer
                        </a>{' '}
                        on that computer once (as an administrator). It keeps the node paired and its servers, and stops
                        and starts them like an update from here would. After that, updates can come from here.
                    </p>
                </div>
            )}
            {!started && data && data.supported && (
                <div css={tw`mt-4 space-y-4 text-sm text-neutral-300`}>
                    <p>
                        The node downloads the update from this Panel and checks that it is a signed VAManager release.
                        Then it stops its servers cleanly, installs the update and starts the same servers again.
                    </p>
                    {data.servers.length > 0 ? (
                        <div>
                            <p css={tw`mb-1`}>These servers restart:</p>
                            <ul css={tw`list-disc pl-5 space-y-0.5`}>
                                {data.servers.map((s) => (
                                    <li key={s.name}>
                                        <span css={tw`text-neutral-100`}>{s.name}</span>
                                        {players(s.players)}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ) : (
                        <p>No servers are running on this node.</p>
                    )}
                    {data.servers.length > 0 && (
                        <div>
                            <Label htmlFor={'nu-warn'}>When</Label>
                            <Select
                                id={'nu-warn'}
                                value={warn}
                                onChange={(e) => setWarn(Number(e.currentTarget.value))}
                            >
                                {WARNINGS.map((w) => (
                                    <option key={w.seconds} value={w.seconds}>
                                        {w.label}
                                    </option>
                                ))}
                            </Select>
                            <p css={tw`text-xs text-neutral-400 mt-1`}>
                                Minecraft servers get a chat message; other games just restart.
                            </p>
                        </div>
                    )}
                    {!data.available && (
                        <Alert type={'warning'}>This node cannot take this update. Reload the page.</Alert>
                    )}
                </div>
            )}
            {started && (
                <div css={tw`mt-4 text-sm`}>
                    {failed ? (
                        <Alert type={'danger'}>The update failed: {status?.error}</Alert>
                    ) : (
                        <div css={tw`flex items-center gap-3 text-neutral-200`}>
                            {!done && <Spinner size={'small'} />}
                            <p>{progress}</p>
                        </div>
                    )}
                </div>
            )}
            <Dialog.Footer>
                <Button.Text disabled={busy} onClick={onClose}>
                    {started ? 'Close' : 'Cancel'}
                </Button.Text>
                {!started && (
                    <Button disabled={busy || !data?.available || !data?.supported} onClick={start}>
                        Update to {release}
                    </Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
};
