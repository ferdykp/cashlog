// Small presentation helpers shared by the redesigned screens.
import { compareDecimal, subtractDecimal } from "@/utils/decimal";
import { formatRupiah } from "@/utils/formatters";

const WALLET_THEMES = {
    green: { bg: "var(--grad-green)", ring: "#C4F25A", sub: "#CFE9E0" },
    blue: { bg: "var(--grad-blue)", ring: "#9CC3E0", sub: "#D3E6F5" },
    amber: { bg: "var(--grad-amber)", ring: "#FFD772", sub: "#F2E0C2" },
    slate: { bg: "var(--grad-slate)", ring: "#C4F25A", sub: "#B9C0CA" },
    olive: { bg: "var(--grad-olive)", ring: "#D8FA8C", sub: "#E1EFC4" },
    plum: { bg: "var(--grad-plum)", ring: "#D9C2FF", sub: "#E6DAF5" },
};
const BY_TYPE = { bank: ["green", "plum", "blue"], ewallet: ["blue", "plum", "green"], cash: ["amber"], credit_card: ["slate"], investment: ["olive"] };

/** CSS variables for a wallet card: type picks the family, repeats rotate within it. */
export function walletStyle(type, repeat = 0) {
    const family = BY_TYPE[type] || ["green"];
    const theme = WALLET_THEMES[family[repeat % family.length]];
    return { "--wallet-bg": theme.bg, "--wallet-ring": theme.ring, "--wallet-sub": theme.sub };
}

export function accountTypeLabel(type) {
    return { bank: "Bank", ewallet: "E-wallet", cash: "Tunai", credit_card: "Kartu kredit" }[type] || "Dompet";
}

/** Available limit for a credit card, or null when the card has no limit set. */
export function creditAvailable(account) {
    if (account?.type !== "credit_card" || account.credit_limit == null) return null;
    const left = subtractDecimal(account.credit_limit, account.credit_used || "0");
    return compareDecimal(left, "0.00") > 0 ? left : "0.00";
}

/** Inline style for category tone classes (.cat-tone, .cat-badge, .chip). */
export function categoryStyle(color) {
    return { "--cat": color || "#8A929E" };
}

/** Two-letter mark for a category or name: "Makan & minum" → "Mk". */
export function initials(name) {
    const clean = String(name || "?").replace(/[^\p{L}\p{N} ]/gu, " ").trim();
    if (!clean) return "?";
    return clean[0].toUpperCase() + (clean[1] || "").toLowerCase();
}

export function shortDate(date) {
    if (!date) return "";
    const value = new Date(`${String(date).slice(0, 10)}T00:00:00`);
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);
    const same = (a, b) => a.toDateString() === b.toDateString();
    if (same(value, today)) return "Hari ini";
    if (same(value, yesterday)) return "Kemarin";
    return value.toLocaleDateString("id-ID", { day: "numeric", month: "short" });
}

/** Light haptic tick for the PWA; silently ignored where unsupported. */
export function haptic(pattern = 12) {
    try {
        navigator.vibrate?.(pattern);
    } catch {
        /* not supported */
    }
}

/** Card data for every live wallet account, in order, with rotating gradients per type. */
export function walletCards(accounts) {
    const seen = {};
    return accounts.map((account) => {
        seen[account.type] = (seen[account.type] ?? -1) + 1;
        const credit = creditAvailable(account);
        const isCard = account.type === "credit_card";
        return {
            key: `a${account.id}`,
            account,
            type: account.type,
            typeLabel: isCard ? "Kartu kredit" : account.purpose === "savings" ? `${accountTypeLabel(account.type)} · tabungan` : accountTypeLabel(account.type),
            name: isCard && credit !== null ? `Sisa limit ${account.name}` : account.name,
            value: isCard ? (credit ?? account.credit_used ?? "0") : account.balance || "0",
            note: isCard
                ? compareDecimal(account.credit_used || "0", "0.00") > 0
                    ? `Utang ${formatRupiah(account.credit_used, 0)}`
                    : "Belum ada utang, mantap"
                : account.purpose === "savings"
                  ? "Uang tabungan, jangan dipakai jajan"
                  : "Siap dipakai",
            style: walletStyle(account.type, seen[account.type]),
        };
    });
}
