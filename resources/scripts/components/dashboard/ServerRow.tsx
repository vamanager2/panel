import React, { useEffect, useRef, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faEthernet, faServer } from '@fortawesome/free-solid-svg-icons';
import { Link } from 'react-router-dom';
import { Server } from '@/api/server/getServer';
import getServerResourceUsage, { ServerStats } from '@/api/server/getServerResourceUsage';
import { bytesToString, ip, mbToBytes } from '@/lib/formatters';
import tw from 'twin.macro';
import GreyRowBox from '@/components/elements/GreyRowBox';
import Spinner from '@/components/elements/Spinner';
import styled from 'styled-components/macro';
import StatusLight from '@/components/elements/StatusLight';
import XpBar from '@/components/elements/XpBar';

const StatusIndicatorBox = styled(GreyRowBox)`
    ${tw`grid grid-cols-12 gap-4 relative`};
`;

type Timer = ReturnType<typeof setInterval>;

export default ({ server, className }: { server: Server; className?: string }) => {
    const interval = useRef<Timer>(null) as React.MutableRefObject<Timer>;
    const [isSuspended, setIsSuspended] = useState(server.status === 'suspended');
    const [stats, setStats] = useState<ServerStats | null>(null);

    const getStats = () =>
        getServerResourceUsage(server.uuid)
            .then((data) => setStats(data))
            .catch((error) => console.error(error));

    useEffect(() => {
        setIsSuspended(stats?.isSuspended || server.status === 'suspended');
    }, [stats?.isSuspended, server.status]);

    useEffect(() => {
        // Don't waste a HTTP request if there is nothing important to show to the user because
        // the server is suspended.
        if (isSuspended || server.isNodeUnderMaintenance) return;

        getStats().then(() => {
            interval.current = setInterval(() => getStats(), 30000);
        });

        return () => {
            interval.current && clearInterval(interval.current);
        };
    }, [isSuspended, server.isNodeUnderMaintenance]);

    const diskLimit = server.limits.disk !== 0 ? bytesToString(mbToBytes(server.limits.disk)) : '\u221e';
    const memoryLimit = server.limits.memory !== 0 ? bytesToString(mbToBytes(server.limits.memory)) : '\u221e';
    const cpuLimit = server.limits.cpu !== 0 ? server.limits.cpu + '%' : '\u221e';

    return (
        <StatusIndicatorBox as={Link} to={`/server/${server.id}`} className={className}>
            <div css={tw`flex items-center col-span-12 sm:col-span-5 lg:col-span-6`}>
                <div className={'icon mr-4'}>
                    <FontAwesomeIcon icon={faServer} />
                </div>
                <div>
                    <p css={tw`text-lg break-words flex items-center gap-2`}>
                        <StatusLight status={isSuspended ? 'offline' : stats?.status} />
                        {server.name}
                    </p>
                    {!!server.description && (
                        <p css={tw`text-sm text-neutral-300 break-words line-clamp-2`}>{server.description}</p>
                    )}
                </div>
            </div>
            <div css={tw`flex-1 ml-4 lg:block lg:col-span-2 hidden`}>
                <div css={tw`flex justify-center`}>
                    <FontAwesomeIcon icon={faEthernet} css={tw`text-neutral-500`} />
                    <p css={tw`text-sm text-neutral-400 ml-2`}>
                        {server.allocations
                            .filter((alloc) => alloc.isDefault)
                            .map((allocation) => (
                                <React.Fragment key={allocation.ip + allocation.port.toString()}>
                                    {allocation.alias || ip(allocation.ip)}:{allocation.port}
                                </React.Fragment>
                            ))}
                    </p>
                </div>
            </div>
            <div css={tw`hidden col-span-7 lg:col-span-4 sm:flex items-baseline justify-center`}>
                {!stats || isSuspended || server.isNodeUnderMaintenance ? (
                    isSuspended ? (
                        <div css={tw`flex-1 text-center`}>
                            <span
                                css={tw`bg-danger px-2 py-1 text-xs font-pixel border-2 border-edge`}
                                style={{ color: 'rgb(var(--vm-danger-fg))' }}
                            >
                                {server.status === 'suspended' ? 'Suspended' : 'Connection Error'}
                            </span>
                        </div>
                    ) : server.isNodeUnderMaintenance ? (
                        <div css={tw`flex-1 text-center`}>
                            <span
                                css={tw`bg-warning px-2 py-1 text-xs font-pixel border-2 border-edge`}
                                style={{ color: 'rgb(var(--vm-neutral-900))' }}
                            >
                                Under Maintenance
                            </span>
                        </div>
                    ) : server.isTransferring || server.status ? (
                        <div css={tw`flex-1 text-center`}>
                            <span
                                css={tw`bg-neutral-500 px-2 py-1 text-neutral-50 text-xs font-pixel border-2 border-edge`}
                            >
                                {server.isTransferring
                                    ? 'Transferring'
                                    : server.status === 'installing'
                                    ? 'Installing'
                                    : server.status === 'restoring_backup'
                                    ? 'Restoring Backup'
                                    : 'Unavailable'}
                            </span>
                        </div>
                    ) : (
                        <Spinner size={'small'} />
                    )
                ) : (
                    <div css={tw`flex-1 grid grid-cols-3 gap-3 w-full`}>
                        <XpBar
                            label={'CPU'}
                            value={stats.cpuUsagePercent}
                            max={server.limits.cpu}
                            segments={10}
                            valueText={`${stats.cpuUsagePercent.toFixed(0)}% / ${cpuLimit}`}
                        />
                        <XpBar
                            label={'RAM'}
                            value={stats.memoryUsageInBytes}
                            max={mbToBytes(server.limits.memory)}
                            segments={10}
                            valueText={`${bytesToString(stats.memoryUsageInBytes)} / ${memoryLimit}`}
                        />
                        <XpBar
                            label={'Disk'}
                            value={stats.diskUsageInBytes}
                            max={mbToBytes(server.limits.disk)}
                            segments={10}
                            valueText={`${bytesToString(stats.diskUsageInBytes)} / ${diskLimit}`}
                        />
                    </div>
                )}
            </div>
        </StatusIndicatorBox>
    );
};
