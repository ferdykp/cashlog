// resources/js/router/index.js
import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { useAccountStore } from "@/stores/account";
import api from "@/lib/axios";

let welcomeChecked = false;

const AppLayout = () => import("@/layouts/AppLayout.vue");
const Login = () => import("@/views/Login.vue");
const Register = () => import("@/views/Register.vue");
const VerifyGoogle = () => import("@/views/VerifyGoogle.vue");
const ForgotPassword = () => import("@/views/ForgotPassword.vue");
const ResetPassword = () => import("@/views/ResetPassword.vue");
const Dashboard = () => import("@/views/Dashboard.vue");
const TransactionCreate = () => import("@/views/TransactionCreate.vue");
const AccountCreate = () => import("../views/AccountCreate.vue");
const Account = () => import("../views/Account.vue");
const Category = () => import("../views/Category.vue");
const TransactionHistory = () => import("../views/TransactionHistory.vue");
const Budget = () => import("../views/Budget.vue");
const Goals = () => import("../views/Goals.vue");
const Investments = () => import("../views/Investments.vue");
const Assets = () => import("../views/Assets.vue");
const Report = () => import("../views/Report.vue");
const Settings = () => import("../views/Settings.vue");
const SmartImport = () => import("../views/SmartImport.vue");
const Bills = () => import("../views/Bills.vue");
const Debts = () => import("../views/Debts.vue");
const CsvImport = () => import("../views/CsvImport.vue");
const Welcome = () => import("../views/Welcome.vue");
const WhatsAppIntegration = () => import("../views/WhatsAppIntegration.vue");
const EmailIntegration = () => import("../views/EmailIntegration.vue");
const SharedWorkspace = () => import("../views/SharedWorkspace.vue");
const NotFound = () => import("../views/NotFound.vue");

const routes = [
    {
        path: "/login",
        name: "login",
        component: Login,
        meta: { requiresGuest: true },
    },
    {
        path: "/forgot-password",
        name: "forgot-password",
        component: ForgotPassword,
        meta: { requiresGuest: true },
    },
    {
        path: "/reset-password",
        name: "reset-password",
        component: ResetPassword,
        meta: { requiresGuest: true },
    },
    {
        path: "/register",
        name: "register",
        component: Register,
        meta: { requiresGuest: true },
    },
    {
        path: "/mulai",
        name: "welcome",
        component: Welcome,
        meta: { requiresAuth: true },
    },
    {
        path: "/verify-google",
        name: "verify-google",
        component: VerifyGoogle,
    },
    {
        path: "/",
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
            {
                path: "",
                redirect: "/dashboard",
            },
            {
                path: "dashboard",
                name: "dashboard",
                component: Dashboard,
                meta: { title: "Beranda", ownHeader: true },
            },
            {
                path: "accounts",
                name: "accounts",
                component: Account,
                meta: { requiresAuth: true, title: "Dompet" },
            },
            {
                path: "/history",
                redirect: "/transactions",
            },
            {
                path: "transactions",
                name: "transactions",
                component: TransactionHistory,
                meta: { title: "Aktivitas" },
            },
            {
                path: "transactions/:id/edit",
                name: "transactions.edit",
                component: TransactionCreate,
                meta: { title: "Ubah transaksi", focus: true },
            },
            { path: "scan", name: "scan", component: SmartImport, meta: { title: "Scan struk" } },
            { path: "bills", name: "bills", component: Bills, meta: { title: "Tagihan" } },
            { path: "patungan", name: "debts", component: Debts, meta: { title: "Patungan & Utang" } },
            { path: "utang", redirect: "/patungan" },
            { path: "impor-mutasi", name: "csv-import", component: CsvImport, meta: { title: "Impor mutasi" } },
            {
                path: "settings/whatsapp",
                name: "settings.whatsapp",
                component: WhatsAppIntegration,
                meta: { title: "WhatsApp" },
            },
            {
                path: "settings/email",
                name: "settings.email",
                component: EmailIntegration,
                meta: { title: "Email bank" },
            },
            { path: "budgets", redirect: "/budget" },
            { path: "reports", redirect: "/report" },

            {
                path: "transactions/create",
                name: "transactions.create",
                component: TransactionCreate,
                meta: { requiresAuth: true, title: "Catat transaksi", focus: true },
            },
            {
                path: "categories",
                name: "categories.index",
                component: Category,
                meta: { requiresAuth: true, title: "Kategori" },
            },
            {
                path: "budget",
                name: "budget.index",
                component: Budget,
                meta: { requiresAuth: true, title: "Anggaran" },
            },
            {
                path: "goals",
                name: "goals.index",
                component: Goals,
                meta: { requiresAuth: true, title: "Target" },
            },
            {
                path: "aset",
                name: "assets.index",
                component: Assets,
                meta: { requiresAuth: true, title: "Aset" },
            },
            {
                // Halaman Investasi lama: riwayat beli/jual lengkap, unit RDPU, alokasi target.
                path: "aset/lanjutan",
                name: "assets.advanced",
                component: Investments,
                meta: { requiresAuth: true, title: "Aset · mode lanjutan" },
            },
            // Link lama ke /investasi?asset=… tetap membuka tampilan lengkap.
            { path: "investasi", redirect: (to) => (Object.keys(to.query).length ? { path: "/aset/lanjutan", query: to.query } : "/aset") },
            {
                path: "kolaborasi",
                name: "collaboration.index",
                component: SharedWorkspace,
                meta: { requiresAuth: true, title: "Tabungan bareng" },
            },
            { path: "assets", redirect: "/aset" },

            {
                path: "report",
                name: "report.index",
                component: Report,
                meta: { requiresAuth: true, title: "Laporan" },
            },
            {
                path: "settings",
                name: "settings.index",
                component: Settings,
                meta: { requiresAuth: true, title: "Pengaturan" },
            },
        ],
    },
    { path: "/:pathMatch(.*)*", name: "not-found", component: NotFound },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior(to, from, savedPosition) {
        if (savedPosition) return savedPosition;
        if (to.hash) return { el: to.hash, behavior: "smooth" };
        // Route changes should feel immediate; reserve smooth scrolling for anchors.
        return { top: 0 };
    },
});

router.beforeEach(async (to) => {
    const authStore = useAuthStore();
    // Old links opened investments as a tab of the goals page.
    if (to.path === "/goals" && to.query.tab === "assets") return "/aset";

    if ((to.meta.requiresAuth || to.meta.requiresGuest) && !authStore.user) {
        await authStore.fetchUser();
    }

    if (to.meta.requiresAuth && !authStore.isAuthenticated) {
        return { path: "/login", query: { redirect: to.fullPath } };
    }

    if (to.meta.requiresGuest && authStore.isAuthenticated) {
        return "/dashboard";
    }

    // Teman baru tanpa dompet: tawarkan onboarding singkat sekali saja.
    if (to.name === "dashboard" && authStore.isAuthenticated && !welcomeChecked) {
        welcomeChecked = true;
        const userId = authStore.user?.id;
        if (userId && localStorage.getItem(`ledger:welcomed:${userId}`) !== "1") {
            const accountStore = useAccountStore();
            let count = accountStore.accounts.length;
            if (!count) {
                try {
                    const { data } = await api.get("/api/accounts");
                    count = (Array.isArray(data?.data) ? data.data : Array.isArray(data) ? data : []).length;
                } catch {
                    count = -1; // gagal cek: jangan paksa ke onboarding
                }
            }
            if (count === 0) return "/mulai";
            if (count > 0) localStorage.setItem(`ledger:welcomed:${userId}`, "1");
        }
    }
});

export default router;
