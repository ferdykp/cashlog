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
    HandCoins,
    FileSpreadsheet,
    Tags,
    Target,
    Gem,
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
    { name: "Aset", path: "/aset", icon: Gem },
    { name: "Tagihan", path: "/bills", icon: ReceiptText },
    { name: "Patungan", path: "/patungan", icon: HandCoins },
    { name: "Laporan", path: "/report", icon: BarChart3 },
    { name: "Tabungan bareng", path: "/kolaborasi", icon: UsersRound },
];

export const moreNav = [
    { name: "Scan struk", detail: "Catat dari foto bukti bayar", path: "/scan", icon: ScanLine },
    { name: "Impor mutasi", detail: "Masukin banyak transaksi dari CSV bank", path: "/impor-mutasi", icon: FileSpreadsheet },
    { name: "Kategori", detail: "Atur kategori dan warnanya", path: "/categories", icon: Tags },
    { name: "WhatsApp", detail: "Catat lewat chat WA", path: "/settings/whatsapp", icon: MessageCircle },
    { name: "Email bank", detail: "Tarik transaksi dari Gmail", path: "/settings/email", icon: Mail },
    { name: "Pengaturan", detail: "Profil, tema, keamanan", path: "/settings", icon: Settings },
];

export const planPaths = ["/budget", "/goals", "/aset", "/bills"];

export function isActivePath(route, path) {
    if (path === "/settings") return route.path === "/settings";
    if (path === "/transactions") return route.path === "/transactions" || /^\/transactions\/\d+/.test(route.path);
    return route.path === path || route.path.startsWith(`${path}/`);
}
