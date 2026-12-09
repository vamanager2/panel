import styled from 'styled-components/macro';
import tw from 'twin.macro';
import { stonePanel } from '@/assets/css/blocky';

export default styled.div<{ $hoverable?: boolean }>`
    ${stonePanel};
    ${tw`flex no-underline text-neutral-200 items-center p-4 transition-colors duration-100 overflow-hidden`};

    ${(props) => props.$hoverable !== false && tw`hover:bg-neutral-600`};

    & .icon {
        ${tw`w-16 flex items-center justify-center bg-neutral-900 p-3 border-2 border-edge`};
    }
`;
