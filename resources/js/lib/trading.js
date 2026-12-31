import { addDays, fromIso } from './dates';

/** Pecahan milestone disiplin (hari berturut-turut). */
export const STREAKS = [3, 7, 14, 30, 60, 100, 200, 365];

const isWeekend = (iso) => [0, 6].includes(fromIso(iso).getDay());

/**
 * Hari disiplin berturut-turut. days = { "YYYY-MM-DD": true|false }.
 * Sabtu/Minggu yang tidak diisi dilewati (pasar tutup), hari ini yang belum diisi
 * tidak memutus; hari kerja kosong atau "tidak disiplin" memutus.
 */
export function streaks(days, today) {
    const first = Object.keys(days).sort()[0];
    let current = 0;
    let best = 0;
    if (!first) return { current, best };
    for (let d = first; d <= today; d = addDays(d, 1)) {
        if (days[d] === true) best = Math.max(best, ++current);
        else if (days[d] === false || (d !== today && !isWeekend(d))) current = 0;
    }
    return { current, best };
}

/** Progres ke target. Semua nominal dalam sen. */
export function progress(account) {
    const { start_balance: start, balance, target_percent: pct } = account;
    const gain = balance - start;
    const goal = pct ? Math.round((start * pct) / 100) : null;
    const drawdown = Math.max(0, -gain);
    const base = { gain, goal, drawdown, drawdownPct: (drawdown / start) * 100 };
    if (!goal) return { ...base, steps: [] };

    const steps = [
        { label: 'Balik modal', at: start },
        ...[25, 50, 75].map((p) => ({ label: `${p}%`, at: start + Math.round((goal * p) / 100) })),
        { label: 'Target', at: start + goal },
    ].map((s) => ({ ...s, done: balance >= s.at }));

    return {
        ...base,
        steps,
        next: steps.find((s) => !s.done) ?? null,
        left: Math.max(0, start + goal - balance),
        percent: Math.min(100, Math.max(0, (gain / goal) * 100)),
    };
}

/** Ringkasan sekumpulan catatan; penyesuaian saldo (tanpa side) tidak dihitung. */
export function summarize(trades) {
    const real = trades.filter((t) => t.side);
    const wins = real.filter((t) => t.pnl > 0).length;
    const losses = real.filter((t) => t.pnl < 0).length;
    return {
        count: real.length,
        total: real.reduce((sum, t) => sum + t.pnl, 0),
        winRate: wins + losses ? Math.round((wins / (wins + losses)) * 100) : null,
    };
}
