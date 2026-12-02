const NBSP = ' ';

export function formatFcfa(value: string): string {
    const trimmed = value.trim();
    const negative = trimmed.startsWith('-');
    const unsigned = negative ? trimmed.slice(1) : trimmed;
    const [rawInteger = '', rawFraction = ''] = unsigned.split('.');
    const integer = rawInteger.replace(/^0+(?=\d)/, '') || '0';
    const fraction = rawFraction.replace(/0+$/, '');
    const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
    const number = fraction === '' ? grouped : `${grouped},${fraction}`;

    return `${negative ? '-' : ''}${number}${NBSP}FCFA`;
}
