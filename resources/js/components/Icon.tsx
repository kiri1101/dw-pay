const paths = {
    home: 'M4 11 12 4l8 7v9H4zM10 20v-6h4v6',
    send: 'M4 12 20 4l-5 16-4-7z',
    list: 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
    wallet: 'M4 7h15v13H4zM4 7l11-3v3M15 13h4',
    check: 'M5 13l4 4L19 7',
    cross: 'M6 6l12 12M18 6 6 18',
};

export type IconName = keyof typeof paths;

export default function Icon({ name }: { name: IconName }) {
    return (
        <svg
            viewBox="0 0 24 24"
            width="24"
            height="24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.8"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d={paths[name]} />
        </svg>
    );
}
