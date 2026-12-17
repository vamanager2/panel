import styled from 'styled-components/macro';
import tw from 'twin.macro';

const SubNavigation = styled.div`
    ${tw`w-full bg-neutral-800 border-b-2 border-edge overflow-x-auto`};
    /* Still scrolls sideways on narrow screens, without a chunky scroll bar under the tabs. */
    scrollbar-width: none;

    &::-webkit-scrollbar {
        display: none;
    }

    & > div {
        ${tw`flex items-center text-xs mx-auto`};
        max-width: 1200px;

        & > a,
        & > div {
            ${tw`flex items-center py-3 px-2.5 font-header text-neutral-400 no-underline whitespace-nowrap transition-colors duration-100`};

            &:hover {
                ${tw`text-neutral-100`};
            }

            &:active,
            &.active {
                ${tw`text-neutral-100 bg-neutral-700`};
                box-shadow: inset 0 -3px 0 0 rgb(var(--vm-accent-600));
            }
        }
    }
`;

export default SubNavigation;
