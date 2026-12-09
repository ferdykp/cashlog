import {
    BarChart3,
    House,
    List,
    Mail,
    MessageCircle,
    PiggyBank,
    ReceiptText,
    ScanLine,
    Settings,
    Tags,
    Target,
    TrendingUp,
    UsersRound,
    Wallet,
} from "@lucide/vue";

// One source for every navigation surface (rail, bottom nav, menu sheet).
export const primaryNav = [
    { name: "Beranda", path: "/dashboard", icon: House },
    { name: "Aktivitas", path: "/transactions", icon: List },
    { name: "Dompet", path: "/accounts", icon: Wallet },
    { name: "Anggaran", path: "/budget", icon: PiggyBank },
    { name: "Target", path: "/goals", icon: Target },
    { name: "Investasi", path: "/investasi", icon: TrendingUp },
    { name: "Tagihan", path: "/bills", icon: ReceiptText },
    { name: "Laporan", path: "/report", icon: BarChart3 },
    { name: "Bersama", path: "/kolaborasi", icon: UsersRound },
];

export const moreNav = [
    { name: "Scan struk", detail: "Catat dari foto bukti bayar", path: "/scan", icon: ScanLine },
    { name: "Kategori", detail: "Atur kategori dan warnanya", path: "/categories", icon: Tags },
    { name: "WhatsApp", detail: "Catat lewat chat WA", path: "/settings/whatsapp", icon: MessageCircle },
    { name: "Email bank", detail: "Tarik transaksi dari Gmail", path: "/settings/email", icon: Mail },
    { name: "Pengaturan", detail: "Profil, tema, keamanan", path: "/settings", icon: Settings },
];

export const planPaths = ["/budget", "/goals", "/investasi", "/bills"];

export function isActivePath(route, path) {
    if (path === "/settings") return route.path === "/settings";
    if (path === "/transactions") return route.path === "/transactions" || /^\/transactions\/\d+/.test(route.path);
    return route.path === path || route.path.startsWith(`${path}/`);
}
