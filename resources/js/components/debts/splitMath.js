// Hitungan bagi tagihan dalam rupiah bulat. Sisa pembulatan masuk ke orang pertama.

const toInt = (value) => Math.round(Number(value) || 0);

export function equalSplit(total, count) {
    const people = Math.max(1, count);
    const totalInt = toInt(total);
    const base = Math.floor(totalInt / people);
    const shares = Array(people).fill(base);
    shares[0] += totalInt - base * people;
    return shares;
}

// Bagi `amount` ke tiap orang sebanding dengan `weights`, hasil bulat & jumlahnya pas.
export function proportionalSplit(amount, weights) {
    const totalWeight = weights.reduce((sum, w) => sum + w, 0);
    const amountInt = toInt(amount);
    if (!totalWeight) return equalSplit(amountInt, weights.length);
    const raw = weights.map((w) => (amountInt * w) / totalWeight);
    const shares = raw.map(Math.floor);
    let rest = amountInt - shares.reduce((a, b) => a + b, 0);
    // Sisa dibagikan ke pecahan terbesar dulu.
    const order = raw.map((v, i) => [v - Math.floor(v), i]).sort((a, b) => b[0] - a[0]);
    for (let k = 0; rest > 0; k = (k + 1) % order.length, rest--) shares[order[k][1]]++;
    return shares;
}

/**
 * items: [{ price, quantity, people: [names] }] (price = total baris)
 * people: [names] (urutan dipakai untuk hasil)
 * charges: { tax, service, discount }
 * Item tanpa pemilik dibagi rata ke semua orang. Pajak/servis/diskon dibagi
 * sebanding subtotal masing-masing.
 */
export function itemSplit(items, people, charges = {}) {
    const subtotals = people.map(() => 0);
    for (const item of items) {
        const owners = (item.people?.length ? item.people : people).filter((name) => people.includes(name));
        const indexes = (owners.length ? owners : people).map((name) => people.indexOf(name));
        const parts = equalSplit(toInt(item.price), indexes.length);
        indexes.forEach((personIndex, k) => (subtotals[personIndex] += parts[k]));
    }
    const extra = toInt(charges.tax) + toInt(charges.service) - toInt(charges.discount);
    const extras = extra >= 0 ? proportionalSplit(extra, subtotals) : proportionalSplit(-extra, subtotals).map((v) => -v);
    const shares = subtotals.map((value, i) => value + extras[i]);
    return { shares, subtotal: subtotals.reduce((a, b) => a + b, 0), total: subtotals.reduce((a, b) => a + b, 0) + extra };
}
