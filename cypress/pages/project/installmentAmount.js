// The money input receives digits in cents.
export function formatAmount(cents) {
    return (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}
