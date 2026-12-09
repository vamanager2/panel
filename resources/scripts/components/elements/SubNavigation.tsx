import styled from 'styled-components/macro';
import tw from 'twin.macro';

const SubNavigation = styled.div`
    ${tw`w-full bg-neutral-800 border-b-2 border-edge overflow-x-auto`};

    & > div {
        ${tw`flex items-center text-sm mx-auto px-2`};
        max-width: 1200px;

        & > a,
        & > div {
            ${tw`inline-block py-3 px-4 font-header text-neutral-300 no-underline whitespace-nowrap transition-colors duration-100`};

            &:not(:first-of-type) {
                ${tw`ml-2`};
            }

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
