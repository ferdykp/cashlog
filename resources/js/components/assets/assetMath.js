// Pure helpers for the Aset page; no Vue, so they run under node --test.
import { compareDecimal, percentOfDecimal, subtractDecimal, sumDecimal } from "../../utils/decimal.js";
import { formatQuantity, formatRupiah } from "../../utils/formatters.js";

export const KINDS = [
    { key: "gold_physical", label: "Emas fisik", short: "Au", type: "gold", storage: "physical" },
    { key: "gold_digital", label: "Emas digital", short: "Au", type: "gold", storage: "digital" },
    { key: "rdpu", label: "RDPU", short: "RD", type: "rdpu" },
    { key: "deposit", label: "Deposito", short: "DP", type: "deposit" },
];

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];

export function kindOf(asset) {
    if (asset?.type === "gold") return asset.storage_type === "digital" ? "gold_digital" : "gold_physical";
    return asset?.type || "deposit";
}

export function kindMeta(asset) {
    const key = typeof asset === "string" ? asset : kindOf(asset);
    return KINDS.find((k) => k.key === key) || KINDS[3];
}

export function shortDate(value, withYear = false) {
    if (!value) return "";
    const date = new Date(value.length === 10 ? `${value}T00:00:00` : value);
    if (Number.isNaN(date.getTime())) return "";
    const thisYear = new Date().getFullYear();
    const year = withYear || date.getFullYear() !== thisYear ? ` ${date.getFullYear()}` : "";
    return `${date.getDate()} ${MONTHS[date.getMonth()]}${year}`;
}

export function shortDateTime(value) {
    if (!value) return "";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "";
    const time = `${String(date.getHours()).padStart(2, "0")}.${String(date.getMinutes()).padStart(2, "0")}`;
    return `${shortDate(value)} ${time}`;
}

/** Nilai yang ditampilkan: estimasi RDPU berjalan > harga terbaru > nilai buku. */
export function currentValue(asset) {
    return asset?.projected_value ?? asset?.estimated_value ?? asset?.book_value ?? "0.00";
}

/** Untung/rugi terhadap modal; null kalau modal gak diisi. */
export function profitOf(asset) {
    if (!asset?.cost_basis_known || compareDecimal(asset.cost_basis || "0", "0") <= 0) return null;
    const amount = subtractDecimal(currentValue(asset), asset.cost_basis);
    return { amount, percent: percentOfDecimal(amount, asset.cost_basis) };
}

export function totals(assets) {
    const value = sumDecimal(assets.map(currentValue));
    const withBasis = assets.filter((a) => profitOf(a));
    const basis = sumDecimal(withBasis.map((a) => a.cost_basis));
    const profit = sumDecimal(withBasis.map((a) => profitOf(a).amount));
    return { value, basis, profit, percent: percentOfDecimal(profit, basis), counted: withBasis.length };
}

export function sourceLabel(source) {
    if (!source) return "";
    if (source === "manual") return "kamu isi sendiri";
    if (source === "saldo-awal") return "harga waktu dicatat";
    if (/buyback/i.test(source)) return "buyback";
    if (/dunia/i.test(source)) return "estimasi harga dunia";
    return source;
}

export function subtitle(asset) {
    const kind = kindOf(asset);
    if (asset.type === "gold") {
        const grams = `${formatQuantity(asset.quantity || "0", 4)} gram`;
        if (!asset.valuation_at) return `${grams} · belum ada harga`;
        const label = sourceLabel(asset.price_source);
        return `${grams} · ${label === "buyback" ? `buyback ${shortDate(asset.valuation_at)}` : label}`;
    }
    if (kind === "rdpu") {
        const yieldText = asset.annual_yield ? `±${formatQuantity(asset.annual_yield, 2)}%/thn · ` : "";
        return `${yieldText}${asset.valuation_at ? `dikoreksi ${shortDate(asset.valuation_at)}` : "belum dikoreksi"}`;
    }
    return asset.maturity_date ? `cair ${shortDate(asset.maturity_date, true)}` : "deposito";
}

export function priceNote(asset) {
    if (asset.type === "gold") {
        if (!asset.latest_price) return "Belum ada harga. Isi harga per gram biar nilainya kehitung.";
        const label = sourceLabel(asset.price_source);
        const kind = label === "buyback" ? "Harga buyback" : label === "estimasi harga dunia" ? "Estimasi harga dunia" : "Harga";
        const source = label === "buyback" ? " · sumber: Logam Mulia" : label === "kamu isi sendiri" ? " · diisi manual" : "";
        return `${kind} ${formatRupiah(asset.latest_price, 0)}/gr · ${shortDateTime(asset.valuation_at)}${source}`;
    }
    const base = asset.valuation_at ? `Nilai terakhir ${formatRupiah(asset.estimated_value ?? asset.book_value, 0)} per ${shortDate(asset.valuation_at)}` : "Nilai dari saat dicatat";
    return asset.projected_value && asset.projected_value !== asset.estimated_value ? `${base}, ditambah estimasi imbal hasil sampai hari ini.` : `${base}.`;
}

/** RDPU/deposito yang nilainya udah lebih dari 30 hari gak dikoreksi. */
export function needsUpdate(asset, now = new Date()) {
    if (asset.type === "gold") return false;
    if (!asset.valuation_at) return asset.type === "rdpu";
    return now.getTime() - new Date(asset.valuation_at).getTime() > 30 * 86400000;
}

/** Baris "keping" dari riwayat: beli/punya yang udah berjalan. */
export function pieces(asset) {
    return (asset.transactions || [])
        .filter((tx) => ["purchase", "subscription"].includes(tx.type) && ["confirmed", "settled"].includes(tx.status))
        .map((tx) => ({
            id: tx.id,
            quantity: tx.quantity,
            date: tx.transaction_date,
            opening: tx.origin === "opening",
            amount: tx.cost_basis_known === false ? null : tx.amount,
        }));
}

/** "Rp12,4 jt" buat ringkasan yang sempit. */
export function compactRupiah(value) {
    const n = Number(value || 0);
    const abs = Math.abs(n);
    const sign = n < 0 ? "−" : "";
    const fmt = (x) => x.toLocaleString("id-ID", { maximumFractionDigits: x >= 100 ? 0 : x >= 10 ? 1 : 2 });
    if (abs >= 1e9) return `${sign}Rp${fmt(abs / 1e9)} M`;
    if (abs >= 1e6) return `${sign}Rp${fmt(abs / 1e6)} jt`;
    if (abs >= 1e3) return `${sign}Rp${fmt(abs / 1e3)} rb`;
    return `${sign}Rp${Math.round(abs)}`;
}
