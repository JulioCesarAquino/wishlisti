import { useId, type SVGAttributes } from 'react';

/**
 * The Wishlisti cake: three tiers in sage with cream icing, a caramel heart
 * on top. The stand takes the text color — dark on light backgrounds
 * (text-[#2A211D]), cream on dark ones (text-[#F4F1EC]). Drawn from the
 * brand sheet (docs/marca).
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    const id = `wl${useId().replace(/[^a-zA-Z0-9]/g, '')}`;

    return (
        <svg
            {...props}
            viewBox="22 28 414 362"
            xmlns="http://www.w3.org/2000/svg"
            role="img"
            aria-label="Wishlisti"
        >
            <clipPath id={`${id}-t1`}>
                <rect x="74" y="252" width="310" height="90" rx="11" />
            </clipPath>
            <rect
                x="70"
                y="248"
                width="318"
                height="98"
                rx="14"
                fill="#93A389"
            />
            <rect
                x="74"
                y="252"
                width="310"
                height="90"
                rx="11"
                fill="#7F9175"
            />
            <g clipPath={`url(#${id}-t1)`} fill="#FAF6EE">
                <rect x="70" y="248" width="318" height="9" />
                <circle cx="93.4" cy="257" r="19.4" />
                <circle cx="132.1" cy="257" r="19.4" />
                <circle cx="170.9" cy="257" r="19.4" />
                <circle cx="209.6" cy="257" r="19.4" />
                <circle cx="248.4" cy="257" r="19.4" />
                <circle cx="287.1" cy="257" r="19.4" />
                <circle cx="325.9" cy="257" r="19.4" />
                <circle cx="364.6" cy="257" r="19.4" />
            </g>
            <circle cx="93.4" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="132.1" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="170.9" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="209.6" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="248.4" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="287.1" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="325.9" cy="329" r="6" fill="#E9E8DE" />
            <circle cx="364.6" cy="329" r="6" fill="#E9E8DE" />
            <rect
                x="82"
                y="338"
                width="294"
                height="2"
                rx="1"
                fill="#000"
                fillOpacity="0.08"
            />
            <clipPath id={`${id}-t2`}>
                <rect x="117" y="167" width="224" height="76" rx="11" />
            </clipPath>
            <rect
                x="113"
                y="163"
                width="232"
                height="84"
                rx="14"
                fill="#A6B39B"
            />
            <rect
                x="117"
                y="167"
                width="224"
                height="76"
                rx="11"
                fill="#94A389"
            />
            <g clipPath={`url(#${id}-t2)`} fill="#FAF6EE">
                <rect x="113" y="163" width="232" height="9" />
                <circle cx="135.7" cy="172" r="18.7" />
                <circle cx="173.0" cy="172" r="18.7" />
                <circle cx="210.3" cy="172" r="18.7" />
                <circle cx="247.7" cy="172" r="18.7" />
                <circle cx="285.0" cy="172" r="18.7" />
                <circle cx="322.3" cy="172" r="18.7" />
            </g>
            <circle cx="135.7" cy="230" r="6" fill="#E9E8DE" />
            <circle cx="173.0" cy="230" r="6" fill="#E9E8DE" />
            <circle cx="210.3" cy="230" r="6" fill="#E9E8DE" />
            <circle cx="247.7" cy="230" r="6" fill="#E9E8DE" />
            <circle cx="285.0" cy="230" r="6" fill="#E9E8DE" />
            <circle cx="322.3" cy="230" r="6" fill="#E9E8DE" />
            <rect
                x="125"
                y="239"
                width="208"
                height="2"
                rx="1"
                fill="#000"
                fillOpacity="0.08"
            />
            <clipPath id={`${id}-t3`}>
                <rect x="162" y="92" width="135" height="67" rx="11" />
            </clipPath>
            <rect
                x="158"
                y="88"
                width="143"
                height="75"
                rx="14"
                fill="#B9C4B0"
            />
            <rect
                x="162"
                y="92"
                width="135"
                height="67"
                rx="11"
                fill="#A9B79F"
            />
            <g clipPath={`url(#${id}-t3)`} fill="#FAF6EE">
                <rect x="158" y="88" width="143" height="9" />
                <circle cx="184.5" cy="97" r="22.5" />
                <circle cx="229.5" cy="97" r="22.5" />
                <circle cx="274.5" cy="97" r="22.5" />
            </g>
            <circle cx="178.9" cy="146" r="6" fill="#E9E8DE" />
            <circle cx="212.6" cy="146" r="6" fill="#E9E8DE" />
            <circle cx="246.4" cy="146" r="6" fill="#E9E8DE" />
            <circle cx="280.1" cy="146" r="6" fill="#E9E8DE" />
            <rect
                x="170"
                y="155"
                width="119"
                height="2"
                rx="1"
                fill="#000"
                fillOpacity="0.08"
            />
            <path
                fill="#9A5A1E"
                d="M230 89 C 215 76 198 68 198 52 C 198 42 206 35 215 35 C 222 35 227 39 230 44 C 233 39 238 35 245 35 C 254 35 262 42 262 52 C 262 68 245 76 230 89 Z"
            />
            <rect
                x="30"
                y="345"
                width="398"
                height="13"
                rx="6.5"
                fill="currentColor"
            />
            <path fill="currentColor" d="M193 356 H267 L251 385 H209 Z" />
        </svg>
    );
}
