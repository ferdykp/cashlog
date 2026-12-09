// resources/js/router/index.js
import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";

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
const Report = () => import("../views/Report.vue");
const Settings = () => import("../views/Settings.vue");
const SmartImport = () => import("../views/SmartImport.vue");
const Bills = () => import("../views/Bills.vue");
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
                path: "investasi",
                name: "assets.index",
                component: Investments,
                meta: { requiresAuth: true, title: "Investasi" },
            },
            {
                path: "kolaborasi",
                name: "collaboration.index",
                component: SharedWorkspace,
                meta: { requiresAuth: true, title: "Keuangan bersama" },
            },
            { path: "assets", redirect: "/investasi" },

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
    if (to.path === "/goals" && to.query.tab === "assets") return "/investasi";

    if ((to.meta.requiresAuth || to.meta.requiresGuest) && !authStore.user) {
        await authStore.fetchUser();
    }

    if (to.meta.requiresAuth && !authStore.isAuthenticated) {
        return { path: "/login", query: { redirect: to.fullPath } };
    }

    if (to.meta.requiresGuest && authStore.isAuthenticated) {
        return "/dashboard";
    }
});

export default router;
