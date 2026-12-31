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

/** Persen dari balance awal -> nominal (sen). null bila persen kosong. */
export const percentOf = (start, percent) => (start && percent ? Math.round((start * percent) / 100) : null);

/** Posisi akun terhadap target dan batas drawdown. Semua nominal dalam sen. */
export function progress(account) {
    const { start_balance: start, balance } = account;
    const gain = balance - start;
    const goal = percentOf(start, account.target_percent);
    const limit = percentOf(start, account.max_drawdown_percent);
    const drawdown = Math.max(0, -gain);

    const steps = goal
        ? [
              { label: 'Balik modal', at: start },
              ...[25, 50, 75].map((p) => ({ label: `${p}%`, at: start + Math.round((goal * p) / 100) })),
              { label: 'Target', at: start + goal },
          ].map((s) => ({ ...s, done: balance >= s.at }))
        : [];

    // Batang: kiri = batas drawdown, kanan = target. Tanpa salah satunya, sisi itu selebar sisi lain.
    const below = limit ?? Math.max(goal ?? 0, drawdown);
    const above = goal ?? Math.max(limit ?? 0, gain);
    const showBelow = limit !== null || gain < 0;
    const span = (showBelow ? below : 0) + above || 1;
    const zero = showBelow ? (below / span) * 100 : 0;
    const at = Math.min(100, Math.max(0, zero + (gain / span) * 100));

    return {
        gain,
        goal,
        limit,
        drawdown,
        steps,
        next: steps.find((s) => !s.done) ?? null,
        room: limit === null ? null : limit - drawdown, // sisa ruang sebelum batas; <= 0 = terlewati
        used: limit ? (drawdown / limit) * 100 : 0,
        bar: { zero, left: Math.min(zero, at), width: Math.abs(at - zero) },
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
