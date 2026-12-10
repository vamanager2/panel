import React, { useState } from 'react';
import tw from 'twin.macro';
import { Link } from 'react-router-dom';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import Button from '@/components/elements/Button';
import FlashMessageRender from '@/components/FlashMessageRender';
import { ServerContext } from '@/state/server';
import { usePermissions } from '@/plugins/usePermissions';
import useFlash from '@/plugins/useFlash';
import createServerBackup from '@/api/server/backups/createServerBackup';
import { sendServerCommand } from '@/api/server/minecraft';

const FLASH = 'minecraft:backup';

const stamp = () => {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(
        d.getMinutes()
    )}`;
};

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const id = ServerContext.useStoreState((state) => state.server.data!.id);
    const status = ServerContext.useStoreState((state) => state.status.value);
    const limit = ServerContext.useStoreState((state) => state.server.data!.featureLimits.backups);
    const [canCreate, canConsole] = usePermissions(['backup.create', 'control.console']);
    const { addFlash, clearFlashes, clearAndAddHttpError } = useFlash();
    const [step, setStep] = useState<string | null>(null);

    if (!canCreate) return null;

    const backup = async () => {
        clearFlashes(FLASH);
        try {
            // Write the world to disk first so the backup has the latest state.
            if (status === 'running' && canConsole) {
                setStep('Saving the world…');
                await sendServerCommand(uuid, 'save-all flush');
                await new Promise((resolve) => setTimeout(resolve, 3000));
            }
            setStep('Starting the backup…');
            await createServerBackup(uuid, { name: `Quick backup ${stamp()}`, isLocked: false });
            addFlash({
                key: FLASH,
                type: 'success',
                message: 'Backup started. It appears under Backups when it is done.',
            });
        } catch (error: any) {
            clearAndAddHttpError({ key: FLASH, error });
        } finally {
            setStep(null);
        }
    };

    return (
        <TitledGreyBox title={'Backup'} css={tw`mb-6`}>
            <FlashMessageRender byKey={FLASH} css={tw`mb-3`} />
            {limit === 0 ? (
                <p css={tw`text-sm text-neutral-300`}>This server has no backup slots.</p>
            ) : (
                <>
                    <p css={tw`text-xs text-neutral-400 mb-3`}>
                        Saves the world, then backs up the whole server folder.{' '}
                        <Link to={`/server/${id}/backups`} css={tw`text-primary-300 underline`}>
                            See all backups
                        </Link>
                    </p>
                    <Button type={'button'} onClick={backup} disabled={step !== null} isLoading={step !== null}>
                        Back up now
                    </Button>
                    {step && <p css={tw`text-xs text-neutral-400 mt-2`}>{step}</p>}
                </>
            )}
        </TitledGreyBox>
    );
};
