/*
| Curva suave (Catmull-Rom convertida em Bézier) para os gráficos de linha,
| no mesmo estilo ondulado do template.
*/
export function smoothPath(points) {
    if (points.length === 0) return '';
    if (points.length === 1) return `M${points[0][0]},${points[0][1]}`;

    let d = `M${points[0][0]},${points[0][1]}`;

    for (let i = 0; i < points.length - 1; i++) {
        const p0 = points[i - 1] ?? points[i];
        const p1 = points[i];
        const p2 = points[i + 1];
        const p3 = points[i + 2] ?? p2;
        const t = 0.18;

        // Pontos de controle presos entre os dois pontos: a curva não passa
        // abaixo do zero nem acima do pico.
        const lo = Math.min(p1[1], p2[1]);
        const hi = Math.max(p1[1], p2[1]);
        const clamp = (v) => Math.min(hi, Math.max(lo, v));
        const c1 = [p1[0] + (p2[0] - p0[0]) * t, clamp(p1[1] + (p2[1] - p0[1]) * t)];
        const c2 = [p2[0] - (p3[0] - p1[0]) * t, clamp(p2[1] - (p3[1] - p1[1]) * t)];
        d += ` C${c1[0].toFixed(1)},${c1[1].toFixed(1)} ${c2[0].toFixed(1)},${c2[1].toFixed(1)} ${p2[0]},${p2[1]}`;
    }

    return d;
}

// Teto "redondo" para o eixo Y: 7 → 10, 23 → 25, 340 → 400.
export function niceMax(value) {
    if (value <= 0) return 4;
    const exp = Math.pow(10, Math.floor(Math.log10(value)));
    const f = value / exp;
    const nice = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10;
    return nice * exp;
}

let uid = 0;
export function chartId(prefix) {
    uid += 1;
    return `${prefix}-${uid}`;
}
