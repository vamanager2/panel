import * as React from 'react';
import { useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import PixelIcon from '@/components/elements/PixelIcon';
import { useStoreState } from 'easy-peasy';
import { ApplicationStore } from '@/state';
import SearchContainer from '@/components/dashboard/search/SearchContainer';
import tw from 'twin.macro';
import styled from 'styled-components/macro';
import http from '@/api/http';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Tooltip from '@/components/elements/tooltip/Tooltip';
import Avatar from '@/components/Avatar';
import ThemeToggle from '@/components/elements/ThemeToggle';

const RightNavigation = styled.div`
    & > a,
    & > button,
    & > .navigation-link {
        ${tw`flex items-center h-full no-underline text-neutral-300 px-5 cursor-pointer transition-colors duration-100`};

        &:active,
        &:hover {
            ${tw`text-neutral-100 bg-neutral-700`};
        }

        &:active,
        &:hover,
        &.active {
            box-shadow: inset 0 -3px 0 0 rgb(var(--vm-accent-600));
        }
    }
`;

export default () => {
    const name = useStoreState((state: ApplicationStore) => state.settings.data!.name);
    const rootAdmin = useStoreState((state: ApplicationStore) => state.user.data!.rootAdmin);
    const [isLoggingOut, setIsLoggingOut] = useState(false);

    const onTriggerLogout = () => {
        setIsLoggingOut(true);
        http.post('/auth/logout').finally(() => {
            // @ts-expect-error this is valid
            window.location = '/';
        });
    };

    return (
        <div className={'w-full bg-neutral-900 border-b-2 border-edge overflow-x-auto'}>
            <SpinnerOverlay visible={isLoggingOut} />
            <div className={'mx-auto w-full flex items-center h-[3.5rem] max-w-[1200px]'}>
                <div id={'logo'} className={'flex-1'}>
                    <Link
                        to={'/'}
                        className={
                            'flex items-center gap-3 px-4 no-underline text-neutral-100 hover:text-accent-400 transition-colors duration-100'
                        }
                    >
                        <img src={'/assets/brand/icon.svg'} alt={''} className={'w-8 h-8 pixelated'} />
                        <span className={'text-lg font-header whitespace-nowrap'}>{name}</span>
                    </Link>
                </div>
                <RightNavigation className={'flex h-full items-center justify-center'}>
                    <SearchContainer />
                    <Tooltip placement={'bottom'} content={'Dashboard'}>
                        <NavLink to={'/'} exact>
                            <PixelIcon name={'dashboard'} title={'Dashboard'} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Invites'}>
                        <NavLink to={'/invites'}>
                            <PixelIcon name={'users'} title={'Invites'} />
                        </NavLink>
                    </Tooltip>
                    <Tooltip placement={'bottom'} content={'Nodes'}>
                        <NavLink to={'/nodes'}>
                            <PixelIcon name={'server'} title={'Nodes'} />
                        </NavLink>
                    </Tooltip>
                    {rootAdmin && (
                        <Tooltip placement={'bottom'} content={'Admin'}>
                            <a href={'/admin'} rel={'noreferrer'}>
                                <PixelIcon name={'admin'} title={'Admin'} />
                            </a>
                        </Tooltip>
                    )}
                    <Tooltip placement={'bottom'} content={'Account Settings'}>
                        <NavLink to={'/account'}>
                            <span className={'flex items-center w-5 h-5'}>
                                <Avatar.User />
                            </span>
                        </NavLink>
                    </Tooltip>
                    <ThemeToggle />
                    <Tooltip placement={'bottom'} content={'Sign Out'}>
                        <button onClick={onTriggerLogout}>
                            <PixelIcon name={'logout'} title={'Sign Out'} />
                        </button>
                    </Tooltip>
                </RightNavigation>
            </div>
        </div>
    );
};
