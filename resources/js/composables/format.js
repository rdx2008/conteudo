// Formatação compartilhada do painel.

const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

/** 15000 → "R$ 150,00" */
export function money(cents) {
    return brl.format((cents ?? 0) / 100);
}

/** 90 → "1h30", 60 → "1h", 45 → "45 min" */
export function duration(minutes) {
    const m = Math.abs(minutes ?? 0);
    const h = Math.floor(m / 60);
    const rest = m % 60;
    const sign = minutes < 0 ? '−' : '';

    if (h === 0) return `${sign}${rest} min`;
    return `${sign}${h}h${rest ? String(rest).padStart(2, '0') : ''}`;
}

/** Minutos em créditos de 60 min: 90 → "1,5 crédito(s)" */
export function credits(minutes) {
    const value = (minutes ?? 0) / 60;
    const text = value.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    return `${text} ${Math.abs(value) === 1 ? 'crédito' : 'créditos'}`;
}
