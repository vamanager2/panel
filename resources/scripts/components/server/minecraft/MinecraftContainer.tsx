import React, { useState } from 'react';
import tw from 'twin.macro';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Can from '@/components/elements/Can';
import PlayersBox from '@/components/server/minecraft/PlayersBox';
import AccessListBox from '@/components/server/minecraft/AccessListBox';
import PropertiesBox from '@/components/server/minecraft/PropertiesBox';
import QuickBackupBox from '@/components/server/minecraft/QuickBackupBox';

export default () => {
    const [reloadKey, setReloadKey] = useState(0);
    const [props, setProps] = useState<Record<string, string>>({});
    const offlineMode = props['online-mode'] === 'false';

    return (
        <ServerContentBlock title={'Minecraft'}>
            <div css={tw`md:flex md:gap-6`}>
                <div css={tw`md:flex-1`}>
                    <Can action={'websocket.connect'}>
                        <PlayersBox onChanged={() => setReloadKey((k) => k + 1)} />
                    </Can>
                    <QuickBackupBox />
                </div>
                <Can action={'file.read-content'}>
                    <div css={tw`md:flex-1`}>
                        <AccessListBox
                            list={'whitelist'}
                            title={'Whitelist'}
                            description={
                                props['white-list'] === 'true'
                                    ? 'The whitelist is on: only these players can join.'
                                    : 'The whitelist is off, so anyone can join. Turn it on under Server properties.'
                            }
                            offlineMode={offlineMode}
                            reloadKey={reloadKey}
                        />
                        <AccessListBox
                            list={'ops'}
                            title={'Operators'}
                            description={'Operators can use every command in game.'}
                            offlineMode={offlineMode}
                            reloadKey={reloadKey}
                        />
                    </div>
                </Can>
            </div>
            <Can action={'file.read-content'}>
                <PropertiesBox onLoaded={setProps} />
            </Can>
        </ServerContentBlock>
    );
};
