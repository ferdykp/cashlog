// State and actions for the planning pages (Target and Investasi). Both pages
// share goals, assets and accounts because assets can fund goals.
import { askConfirm } from "@/composables/useConfirm";
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { localDate } from "@/utils/dates";
import { formatQuantity, formatRupiah } from "@/utils/formatters";
import { useGoalDetails } from "@/composables/useGoalDetails";
import {
    addDecimal,
    compareDecimal,
    divideDecimal,
    multiplyDecimal,
} from "@/utils/decimal";
import { useNotificationStore } from "@/stores/notification";
import api from "@/lib/axios";

/** @param {"goals" | "assets"} kind */
export function useFinancialWorkspace(kind) {
    const route = useRoute();
    const router = useRouter();
    const notify = useNotificationStore();
    const tab = computed(() => kind);
    const showGoalForm = ref(false);
    const showGoalEditForm = ref(false);
    const goalEditForm = ref({ name: "", target_date: "", icon: "target" });
    const showAssetForm = ref(false);
    const showAssetEditForm = ref(false);
    const assetEditForm = ref({
        name: "",
        provider: "",
        identifier: "",
        storage_type: "",
        start_date: "",
        maturity_date: "",
    });
    const deleteConfirmation = ref(null);
    const isDeletingRecord = ref(false);
    const deleteError = ref("");
    const goals = ref([]);
    const goalFundingSummaries = ref([]);
    const accounts = ref([]);
    const cashAllocationSummary = ref([]);
    const assets = ref([]);
    const savingConsistency = ref({
        current_streak: 0,
        longest_streak: 0,
        active_months: 0,
        monthly_targets: [],
    });
    const monthlyTargetForm = ref({ type: "rdpu", amount: "" });
    const selectedGoalId = ref(null);
    // Halaman Aset membuka mode lanjutan langsung ke aset tertentu lewat ?asset=ID.
    const selectedAssetId = ref(route.query.asset ? Number(route.query.asset) : null);
    const loading = ref(true);
    const hasLoadedData = ref(false);
    const busy = ref(false);
    const error = ref("");

    const {
        funding,
        contributions,
        contributionNextPage,
        contributionHasMore,
        cashHistory,
        fetchGoalDetails,
        loadMoreContributions,
        clearGoalDetails,
    } = useGoalDetails({
        selectedGoalId,
        notifyError,
        isBusy: busy,
    });
    watch(tab, () => {
        selectedGoalId.value = null;
        clearGoalDetails();
        selectedAssetId.value = assets.value[0]?.id ?? null;
    });

    const templates = {
        Lamaran: [
            "Mahar",
            "Cincin",
            "Venue",
            "Dekorasi",
            "Dokumentasi",
            "Konsumsi",
            "Dana cadangan",
        ],
        Pernikahan: [
            "Akad",
            "Resepsi",
            "Wedding organizer",
            "Catering",
            "Dekorasi",
            "Makeup",
            "Dokumentasi",
            "Dana cadangan",
        ],
        Liburan: [
            "Transportasi",
            "Penginapan",
            "Konsumsi",
            "Transportasi lokal",
            "Tiket wisata",
            "Dana cadangan",
        ],
        "Dana darurat": ["Dana darurat"],
        Custom: ["Kebutuhan 1"],
    };
    const goalForm = ref({ name: "", target_date: "", icon: "target", items: [] });
    const contribution = ref({ amount: "", date: localDate(), note: "" });
    const editingContributionId = ref(null);
    const cashForm = ref({
        account_id: "",
        amount: "",
        action: "",
        note: "",
    });
    const itemForm = ref({ name: "", quantity: "1", unit_price: "", notes: "" });
    const editingItemId = ref(null);
    const editingObligationId = ref(null);
    const obligationForm = ref({
        goal_item_id: "",
        name: "",
        amount: "",
        due_date: "",
        payee: "",
    });
    const assetForm = ref({
        type: "",
        name: "",
        provider: "",
        identifier: "",
        storage_type: "",
        ownership_source: "",
        opening_mode: "value_only",
        initial_quantity: "",
        initial_cost_basis: "",
        initial_current_value: "",
        initial_nav: "",
        initial_price: "",
        initial_date: localDate(),
        start_date: localDate(),
        maturity_date: "",
        purchase_amount: "",
        purchase_quantity: "",
        purchase_status: "pending",
        purchase_cash_account_id: "",
        purchase_cash_debited: true,
        purchase_fees: "0",
        purchase_date: localDate(),
    });
    const assetTrade = ref({
        form_mode: "simple",
        type: "",
        status: "",
        calc_mode: "",
        cash_account_id: "",
        amount: "",
        quantity: "",
        unit_price: "",
        price_unit_grams: "",
        fees: "0",
        cash_debited: true,
        transaction_date: localDate(),
        notes: "",
    });
    const customPriceUnit = ref("");
    const priceForm = ref({
        price: "",
        captured_at: localDate(),
        source: "manual",
    });
    const assetAllocation = ref({ goal_id: "", quantity: "", action: "" });
    const goalAssetAllocation = ref({
        asset_id: "",
        quantity: "",
        action: "allocate",
    });
    const completeUnitsForm = ref({
        quantity: "",
        current_value: "",
        nav: "",
        cost_basis: "",
        captured_at: localDate(),
    });
    const historicalImport = ref({
        reconcile_opening: false,
        idempotency_key: null,
        transactions: [
            {
                action: "purchase",
                transaction_date: localDate(),
                amount: "",
                quantity: "",
                unit_price: "",
                fees: "0",
                notes: "",
            },
        ],
    });
    const pendingForm = ref({
        quantity: "",
        unit_price: "",
        amount: "",
        fees: "0",
        cash_account_id: "",
        cash_debited: true,
    });

    const selectedGoal = computed(
        () => goals.value.find((goal) => goal.id === selectedGoalId.value) || null,
    );
    const selectedAsset = computed(
        () =>
            assets.value.find((asset) => asset.id === selectedAssetId.value) ||
            null,
    );
    const selectedAssetUsesManualValue = computed(
        () =>
            selectedAsset.value &&
            ["rdpu", "deposit"].includes(selectedAsset.value.type) &&
            ["manual", "value_only"].includes(selectedAsset.value.valuation_mode),
    );
    const accountChoices = computed(() =>
        accounts.value
            .filter(
                (account) =>
                    !account.is_archived &&
                    ["cash", "bank", "ewallet"].includes(account.type),
            )
            .map((account) => {
                const summary = cashAllocationSummary.value.find(
                    (row) => Number(row.account_id) === Number(account.id),
                );
                return {
                    ...account,
                    unallocated_cash: summary?.unallocated ?? account.balance,
                };
            }),
    );
    const totalGoalBudget = computed(() =>
        goals.value.reduce(
            (sum, goal) =>
                addDecimal(sum, goal.budget_total || goal.target_amount || 0),
            "0.00",
        ),
    );
    const totalGoalFunding = computed(() =>
        goalFundingSummaries.value.reduce(
            (sum, row) => addDecimal(sum, row.funding_coverage || "0.00"),
            "0.00",
        ),
    );
    const displayGoals = computed(() =>
        goals.value.map((goal) => {
            const summary = goalFundingSummaries.value.find(
                (row) => Number(row.goal_id) === Number(goal.id),
            );
            return {
                ...goal,
                funded_amount: summary?.funding_coverage ?? "0.00",
                funding_progress_percent: summary?.funding_coverage_percent ?? 0,
                funding_gap:
                    summary?.funding_gap ?? goal.budget_total ?? goal.target_amount,
            };
        }),
    );

    function normalizeError(err, fallback) {
        return (
            err.response?.data?.message ||
            Object.values(err.response?.data?.errors || {})[0]?.[0] ||
            fallback
        );
    }
    function notifyError(err, fallback) {
        notify.notify({ message: normalizeError(err, fallback), type: "error" });
    }
    function newIdempotencyKey() {
        return (
            window.crypto?.randomUUID?.() ||
            `${Date.now()}-${Math.random().toString(36).slice(2)}`
        );
    }
    function selectGoal(id) {
        selectedGoalId.value = id;
        fetchGoalDetails();
    }
    function backToGoalList() {
        selectedGoalId.value = null;
        showGoalEditForm.value = false;
    }
    function openGoalEdit() {
        if (!selectedGoal.value) return;
        goalEditForm.value = {
            name: selectedGoal.value.name,
            target_date: selectedGoal.value.target_date || "",
            icon: selectedGoal.value.icon || "target",
        };
        showGoalEditForm.value = !showGoalEditForm.value;
    }
    async function updateGoalMetadata() {
        if (!selectedGoal.value || busy.value || !goalEditForm.value.name.trim())
            return;
        busy.value = true;
        try {
            await api.put(`/api/goals/${selectedGoal.value.id}`, {
                ...goalEditForm.value,
                target_amount: selectedGoal.value.target_amount,
            });
            showGoalEditForm.value = false;
            await refreshAll();
            notify.notify({
                message: "Target berhasil diperbarui.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Target gagal diperbarui.");
        } finally {
            busy.value = false;
        }
    }
    function backToAssetList() {
        selectedAssetId.value = null;
        showAssetEditForm.value = false;
    }
    function openAssetEdit() {
        if (!selectedAsset.value) return;
        assetEditForm.value = {
            name: selectedAsset.value.name || "",
            provider: selectedAsset.value.provider || "",
            identifier: selectedAsset.value.identifier || "",
            storage_type: selectedAsset.value.storage_type || "",
            start_date: selectedAsset.value.start_date || "",
            maturity_date: selectedAsset.value.maturity_date || "",
        };
        showAssetEditForm.value = true;
    }
    function requestDelete(type, item) {
        deleteError.value = "";
        deleteConfirmation.value = {
            type,
            id: item.id,
            name: item.name,
        };
    }
    function closeDeleteConfirmation() {
        if (isDeletingRecord.value) return;
        deleteConfirmation.value = null;
        deleteError.value = "";
    }
    async function deleteSelectedRecord() {
        const record = deleteConfirmation.value;
        if (!record || isDeletingRecord.value) return;

        isDeletingRecord.value = true;
        deleteError.value = "";
        try {
            const endpoint =
                record.type === "goal"
                    ? `/api/goals/${record.id}`
                    : `/api/assets/${record.id}`;
            await api.delete(endpoint);

            if (record.type === "goal") {
                selectedGoalId.value = null;
                clearGoalDetails();
            } else {
                selectedAssetId.value = null;
            }

            deleteConfirmation.value = null;
            notify.notify({
                message:
                    record.type === "goal"
                        ? "Target berhasil dihapus."
                        : "Aset berhasil dihapus.",
                type: "success",
            });
            await fetchAll();
        } catch (err) {
            deleteError.value = normalizeError(
                err,
                record.type === "goal"
                    ? "Target belum dapat dihapus. Coba lagi."
                    : "Aset belum dapat dihapus. Saldo rekening tidak diubah.",
            );
        } finally {
            isDeletingRecord.value = false;
        }
    }
    function addTemplate(name) {
        goalForm.value.name = name === "Custom" ? "" : name;
        goalForm.value.items = templates[name].map((label) => ({
            name: label,
            quantity: "1",
            unit_price: "",
        }));
    }
    function lineTotal(item) {
        return multiplyDecimal(
            item.quantity || "0",
            item.unit_price || "0",
            4,
            2,
            2,
        );
    }
    const newGoalBudget = computed(() =>
        goalForm.value.items.reduce(
            (sum, item) => addDecimal(sum, lineTotal(item)),
            "0.00",
        ),
    );
    const effectivePriceUnit = computed(() =>
        assetTrade.value.price_unit_grams === "custom"
            ? customPriceUnit.value
            : assetTrade.value.price_unit_grams,
    );
    const tradePreview = computed(() => {
        const { amount, quantity, unit_price } = assetTrade.value;
        if (selectedAsset.value?.type !== "gold") {
            return {
                quantity: String(quantity || "0"),
                amount: String(amount || "0"),
            };
        }
        const calcMode = assetTrade.value.calc_mode;
        const priceUnit =
            selectedAsset.value?.type === "gold"
                ? effectivePriceUnit.value || "1"
                : "1";
        const pricePerGram = divideDecimal(unit_price || "0", priceUnit, 8, 8, 8);
        if (calcMode === "by_amount")
            return {
                quantity: divideDecimal(amount || "0", pricePerGram, 2, 8, 8),
                amount: String(amount || "0"),
            };
        if (calcMode === "by_quantity") {
            const pricedUnits = divideDecimal(quantity || "0", priceUnit, 8, 8, 8);
            return {
                quantity: String(quantity || "0"),
                amount: multiplyDecimal(pricedUnits, unit_price || "0", 8, 8, 2),
            };
        }
        return { quantity: String(quantity || "0"), amount: String(amount || "0") };
    });

    async function fetchAll() {
        loading.value = !hasLoadedData.value;
        error.value = "";
        try {
            const applyRequest = (request, apply) =>
                request
                    .then(({ data }) => {
                        apply(data.data);
                        return { ok: true };
                    })
                    .catch((error) => ({ ok: false, error }));
            const goalRequest = applyRequest(api.get("/api/goals"), (data) => {
                goals.value = data || [];
            });
            const accountRequest = applyRequest(
                api.get("/api/accounts"),
                (data) => {
                    accounts.value = data || [];
                },
            );
            const assetRequest = applyRequest(api.get("/api/assets"), (data) => {
                assets.value = data || [];
            });
            const fundingRequest = applyRequest(
                api.get("/api/goals/funding-summary"),
                (data) => {
                    goalFundingSummaries.value = data || [];
                },
            );
            const allocationRequest = applyRequest(
                api.get("/api/cash-allocations/accounts"),
                (data) => {
                    cashAllocationSummary.value = data || [];
                },
            );
            const consistencyRequest = applyRequest(
                api.get("/api/assets/saving-consistency"),
                (data) => {
                    savingConsistency.value = data || savingConsistency.value;
                },
            );

            const requests = [
                goalRequest,
                accountRequest,
                assetRequest,
                fundingRequest,
                allocationRequest,
                consistencyRequest,
            ];
            const primaryRequest =
                tab.value === "assets" ? assetRequest : goalRequest;
            const primaryResult = await primaryRequest;
            if (!primaryResult.ok) throw primaryResult.error;
            hasLoadedData.value = true;
            loading.value = false;
            const results = await Promise.all(requests);
            for (const result of results) {
                if (!result.ok) {
                    console.warn(
                        "Data pendukung belum dapat dimuat:",
                        result.error.message,
                    );
                }
            }
            if (selectedGoalId.value) await fetchGoalDetails();
        } catch (err) {
            error.value = normalizeError(
                err,
                "Data rencana keuangan belum dapat dimuat.",
            );
        } finally {
            loading.value = false;
        }
    }

    async function saveMonthlyTarget() {
        if (busy.value || !monthlyTargetForm.value.amount) return;
        busy.value = true;
        try {
            await api.put(
                "/api/assets/saving-consistency/target",
                monthlyTargetForm.value,
            );
            monthlyTargetForm.value.amount = "";
            const { data } = await api.get("/api/assets/saving-consistency");
            savingConsistency.value = data.data;
            notify.notify({
                message: "Target investasi bulanan disimpan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Target investasi bulanan gagal disimpan.");
        } finally {
            busy.value = false;
        }
    }
    async function deleteMonthlyTarget(type) {
        if (
            busy.value ||
            !await askConfirm(
                `Hapus target investasi bulanan ${type === "gold" ? "emas" : "RDPU"}?`,
            )
        )
            return;
        busy.value = true;
        try {
            await api.delete("/api/assets/saving-consistency/target", {
                data: { type },
            });
            await refreshAll();
            notify.notify({
                message: "Target investasi bulanan dihapus.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Target investasi bulanan gagal dihapus.");
        } finally {
            busy.value = false;
        }
    }

    function onAssetTradeTypeChange() {
        if (selectedAsset.value?.type === "gold") return;
        assetTrade.value.calc_mode = "actual";
        assetTrade.value.unit_price = "";
        assetTrade.value.quantity = "";
    }

    async function refreshAll() {
        await fetchAll();
    }
    watch(selectedAssetId, () => {
        if (selectedAsset.value) {
            pendingForm.value = {
                quantity: selectedAsset.value.quantity,
                unit_price:
                    selectedAsset.value.type === "gold"
                        ? selectedAsset.value.latest_price || ""
                        : "",
                amount: "",
                fees: "0",
                cash_account_id: "",
                cash_debited: true,
            };
            if (
                selectedAsset.value.valuation_mode === "value_only" ||
                selectedAsset.value.type === "deposit"
            ) {
                completeUnitsForm.value = {
                    quantity: "",
                    current_value: selectedAsset.value.manual_balance,
                    nav: "",
                    cost_basis: "",
                    captured_at: localDate(),
                };
            }
        }
    });
    watch(
        () => [
            contribution.value.amount,
            contribution.value.date,
            contribution.value.note,
        ],
        () => {
            contribution.value.idempotency_key = null;
        },
    );
    watch(
        () => [
            cashForm.value.account_id,
            cashForm.value.amount,
            cashForm.value.action,
            cashForm.value.note,
        ],
        () => {
            cashForm.value.idempotency_key = null;
        },
    );
    watch(
        () => [
            assetTrade.value.type,
            assetTrade.value.status,
            assetTrade.value.cash_account_id,
            assetTrade.value.amount,
            assetTrade.value.quantity,
            assetTrade.value.unit_price,
            assetTrade.value.price_unit_grams,
            assetTrade.value.fees,
            assetTrade.value.transaction_date,
        ],
        () => {
            assetTrade.value.idempotency_key = null;
        },
    );
    watch(
        () => [
            assetAllocation.value.goal_id,
            assetAllocation.value.quantity,
            assetAllocation.value.action,
        ],
        () => {
            assetAllocation.value.idempotency_key = null;
        },
    );
    watch(
        () =>
            JSON.stringify({
                reconcile_opening: historicalImport.value.reconcile_opening,
                transactions: historicalImport.value.transactions,
            }),
        () => {
            historicalImport.value.idempotency_key = null;
        },
    );

    async function createGoal() {
        if (busy.value) return;
        if (
            !goalForm.value.name.trim() ||
            compareDecimal(newGoalBudget.value, "0.00") <= 0
        ) {
            notify.notify({
                message:
                    "Isi nama target dan sedikitnya satu rincian dengan nominal anggaran.",
                type: "error",
            });
            return;
        }
        busy.value = true;
        let created = null;
        try {
            const result = await api.post("/api/goals", {
                name: goalForm.value.name.trim(),
                target_amount: newGoalBudget.value,
                current_amount: "0.00",
                target_date: goalForm.value.target_date || null,
                icon: goalForm.value.icon,
            });
            created = result.data.data;
            for (const item of goalForm.value.items.filter(
                (row) =>
                    row.name.trim() && compareDecimal(row.unit_price, "0.00") > 0,
            )) {
                await api.post(`/api/goals/${created.id}/items`, {
                    ...item,
                    name: item.name.trim(),
                    unit_price: String(item.unit_price),
                });
            }
            selectedGoalId.value = created.id;
            showGoalForm.value = false;
            goalForm.value = {
                name: "",
                target_date: "",
                icon: "target",
                items: [],
            };
            notify.notify({
                message: "Target dan rincian anggaran berhasil dibuat.",
                type: "success",
            });
            await refreshAll();
        } catch (err) {
            if (created?.id) {
                try {
                    await api.delete(`/api/goals/${created.id}`);
                } catch {
                    /* Keep the draft visible if rollback is unavailable. */
                }
            }
            notifyError(err, "Target gagal dibuat.");
        } finally {
            busy.value = false;
        }
    }

    async function addContribution() {
        if (busy.value || !selectedGoal.value) return;
        const wasEditing = Boolean(editingContributionId.value);
        busy.value = true;
        try {
            if (wasEditing) {
                await api.put(
                    `/api/goals/${selectedGoal.value.id}/contributions/${editingContributionId.value}`,
                    contribution.value,
                );
            } else if (!contribution.value.idempotency_key) {
                contribution.value.idempotency_key = newIdempotencyKey();
                await api.post(
                    `/api/goals/${selectedGoal.value.id}/contributions`,
                    contribution.value,
                );
            } else {
                await api.post(
                    `/api/goals/${selectedGoal.value.id}/contributions`,
                    contribution.value,
                );
            }
            contribution.value = { amount: "", date: localDate(), note: "" };
            editingContributionId.value = null;
            notify.notify({
                message: "Setoran dicatat di riwayat target.",
                type: "success",
            });
            await refreshAll();
        } catch (err) {
            notifyError(err, "Setoran gagal dicatat.");
        } finally {
            busy.value = false;
        }
    }

    function editContribution(row) {
        editingContributionId.value = row.id;
        contribution.value = {
            amount: String(row.amount),
            date: row.date,
            note: row.note || "",
        };
        const disclosure = document
            .querySelector(".goal-contribution-form")
            ?.closest("details");
        if (disclosure) disclosure.open = true;
    }

    async function deleteContribution(row) {
        if (
            !await askConfirm(
                `Hapus catatan setoran ${formatRupiah(row.amount)} tanggal ${row.date}? Progres target akan disesuaikan.`,
            )
        )
            return;
        try {
            await api.delete(
                `/api/goals/${selectedGoal.value.id}/contributions/${row.id}`,
            );
            await refreshAll();
            notify.notify({
                message: "Catatan setoran dihapus dan progres target diperbarui.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Catatan setoran tidak dapat dihapus.");
        }
    }

    async function allocateCash() {
        if (busy.value || !selectedGoal.value) return;
        busy.value = true;
        try {
            if (!cashForm.value.idempotency_key)
                cashForm.value.idempotency_key = newIdempotencyKey();
            await api.post(
                `/api/goals/${selectedGoal.value.id}/cash-allocations`,
                cashForm.value,
            );
            cashForm.value.amount = "";
            cashForm.value.idempotency_key = null;
            notify.notify({
                message:
                    cashForm.value.action === "allocate"
                        ? "Dana berhasil dialokasikan."
                        : "Alokasi dana berhasil dilepas.",
                type: "success",
            });
            await refreshAll();
        } catch (err) {
            notifyError(err, "Alokasi dana gagal.");
        } finally {
            busy.value = false;
        }
    }

    async function addItem() {
        if (busy.value || !selectedGoal.value) return;
        const wasEditing = Boolean(editingItemId.value);
        busy.value = true;
        try {
            if (wasEditing) {
                await api.put(
                    `/api/goals/${selectedGoal.value.id}/items/${editingItemId.value}`,
                    itemForm.value,
                );
            } else {
                await api.post(
                    `/api/goals/${selectedGoal.value.id}/items`,
                    itemForm.value,
                );
            }
            itemForm.value = { name: "", quantity: "1", unit_price: "", notes: "" };
            editingItemId.value = null;
            await refreshAll();
            notify.notify({
                message: wasEditing
                    ? "Rincian anggaran diperbarui."
                    : "Rincian anggaran ditambahkan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Rincian gagal ditambahkan.");
        } finally {
            busy.value = false;
        }
    }

    function editItem(item) {
        editingItemId.value = item.id;
        itemForm.value = {
            name: item.name,
            quantity: String(item.quantity),
            unit_price: String(item.unit_price),
            notes: item.notes || "",
        };
        const disclosure = document
            .querySelector(".goal-item-form")
            ?.closest("details");
        if (disclosure) disclosure.open = true;
        document
            .querySelector(".goal-item-form")
            ?.scrollIntoView({ behavior: "smooth", block: "center" });
    }

    async function removeItem(item) {
        if (!await askConfirm(`Hapus rincian “${item.name}”?`)) return;
        try {
            await api.delete(
                `/api/goals/${selectedGoal.value.id}/items/${item.id}`,
            );
            await refreshAll();
        } catch (err) {
            notifyError(err, "Rincian tidak dapat dihapus.");
        }
    }

    function editObligation(item, obligation) {
        editingObligationId.value = obligation.id;
        obligationForm.value = {
            goal_item_id: item.id,
            name: obligation.name,
            amount: String(obligation.amount),
            due_date: obligation.due_date || "",
            payee: obligation.payee || "",
        };
        const disclosure = document
            .querySelector(".goal-obligation-form")
            ?.closest("details");
        if (disclosure) disclosure.open = true;
    }

    async function removeObligation(item, obligation) {
        if (compareDecimal(obligation.paid_amount || "0.00", "0.00") > 0) return;
        if (!await askConfirm(`Hapus jadwal pembayaran “${obligation.name}”?`))
            return;
        try {
            await api.delete(
                `/api/goals/${selectedGoal.value.id}/items/${item.id}/obligations/${obligation.id}`,
            );
            await refreshAll();
            notify.notify({
                message: "Jadwal pembayaran dihapus.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Jadwal pembayaran tidak dapat dihapus.");
        }
    }

    async function addObligation() {
        if (busy.value || !selectedGoal.value || !obligationForm.value.goal_item_id)
            return;
        const wasEditing = Boolean(editingObligationId.value);
        busy.value = true;
        try {
            const { goal_item_id, ...payload } = obligationForm.value;
            if (editingObligationId.value) {
                await api.put(
                    `/api/goals/${selectedGoal.value.id}/items/${goal_item_id}/obligations/${editingObligationId.value}`,
                    payload,
                );
            } else {
                await api.post(
                    `/api/goals/${selectedGoal.value.id}/items/${goal_item_id}/obligations`,
                    payload,
                );
            }
            editingObligationId.value = null;
            obligationForm.value = {
                goal_item_id: "",
                name: "",
                amount: "",
                due_date: "",
                payee: "",
            };
            await refreshAll();
            notify.notify({
                message: wasEditing
                    ? "Jadwal pembayaran diperbarui."
                    : "Jadwal pembayaran ditambahkan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Jadwal pembayaran gagal dibuat.");
        } finally {
            busy.value = false;
        }
    }

    function payObligation(obligation) {
        router.push({
            path: "/transactions/create",
            query: {
                type: "expense",
                goal_obligation_id: obligation.id,
                amount: obligation.remaining_amount,
                note: `${obligation.item || "Target"}: ${obligation.name}`,
            },
        });
    }

    async function createAsset() {
        if (busy.value) return;
        busy.value = true;
        try {
            const payload = { ...assetForm.value };
            if (payload.type === "rdpu" || payload.type === "deposit") {
                payload.opening_mode = "value_only";
                if (payload.ownership_source === "new") {
                    payload.purchase_status = "confirmed";
                    payload.purchase_quantity = "";
                    payload.purchase_cash_debited = true;
                    if (payload.type === "deposit")
                        payload.purchase_date = payload.start_date;
                } else {
                    payload.initial_date =
                        payload.type === "deposit"
                            ? payload.start_date
                            : payload.initial_date;
                }
            }
            if (
                payload.type === "gold" &&
                payload.ownership_source === "existing"
            ) {
                payload.initial_nav = "";
            }
            const { data } = await api.post("/api/assets", payload);
            selectedAssetId.value = data.data.id;
            showAssetForm.value = false;
            assetForm.value = {
                type: "",
                name: "",
                provider: "",
                identifier: "",
                storage_type: "",
                ownership_source: "",
                opening_mode: "value_only",
                initial_quantity: "",
                initial_cost_basis: "",
                initial_current_value: "",
                initial_nav: "",
                initial_price: "",
                initial_date: localDate(),
                start_date: localDate(),
                maturity_date: "",
                purchase_amount: "",
                purchase_quantity: "",
                purchase_status: "pending",
                purchase_cash_account_id: "",
                purchase_cash_debited: true,
                purchase_fees: "0",
                purchase_date: localDate(),
            };
            await refreshAll();
            notify.notify({
                message: "Aset berhasil ditambahkan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Aset gagal ditambahkan.");
        } finally {
            busy.value = false;
        }
    }
    async function updateAssetMetadata() {
        if (!selectedAsset.value || busy.value || !assetEditForm.value.name.trim())
            return;
        busy.value = true;
        try {
            await api.put(`/api/assets/${selectedAsset.value.id}`, {
                ...assetEditForm.value,
                start_date: assetEditForm.value.start_date || null,
                maturity_date: assetEditForm.value.maturity_date || null,
            });
            showAssetEditForm.value = false;
            await refreshAll();
            notify.notify({
                message: "Detail aset berhasil diperbarui.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Detail aset gagal diperbarui.");
        } finally {
            busy.value = false;
        }
    }

    async function recordTrade() {
        if (busy.value || !selectedAsset.value) return;
        const manualValueAsset =
            ["rdpu", "deposit"].includes(selectedAsset.value.type) &&
            ["manual", "value_only"].includes(selectedAsset.value.valuation_mode);
        if (
            compareDecimal(tradePreview.value.amount, "0.00") <= 0 ||
            ((selectedAsset.value.type === "gold" ||
                (!manualValueAsset &&
                    (assetTrade.value.type === "sale" ||
                        assetTrade.value.status === "confirmed"))) &&
                compareDecimal(tradePreview.value.quantity, "0.00000000", 8) <= 0)
        ) {
            notify.notify({
                message:
                    selectedAsset.value.type === "rdpu" && !manualValueAsset
                        ? "Isi nominal dan jumlah unit aktual transaksi RDPU."
                        : selectedAsset.value.type === "gold"
                          ? "Isi nominal dan jumlah gram transaksi yang valid."
                          : "Isi nominal transaksi yang valid.",
                type: "error",
            });
            return;
        }
        busy.value = true;
        try {
            const payload = {
                ...assetTrade.value,
                cash_debited: assetTrade.value.cash_debited,
                amount: tradePreview.value.amount,
                price_unit_grams:
                    selectedAsset.value.type === "gold"
                        ? effectivePriceUnit.value
                        : "1.00000000",
                type:
                    selectedAsset.value.type === "gold"
                        ? assetTrade.value.type
                        : assetTrade.value.type === "purchase"
                          ? "subscription"
                          : assetTrade.value.type === "sale"
                            ? "redemption"
                            : assetTrade.value.type,
                status:
                    selectedAsset.value.type === "gold" ||
                    assetTrade.value.type === "sale" ||
                    manualValueAsset
                        ? "settled"
                        : assetTrade.value.status,
            };
            if (selectedAsset.value.type === "gold") {
                payload.quantity = tradePreview.value.quantity;
            } else if (manualValueAsset) {
                delete payload.quantity;
                delete payload.unit_price;
                delete payload.calc_mode;
                payload.cash_debited = assetTrade.value.type === "purchase";
            } else {
                if (
                    assetTrade.value.type === "purchase" &&
                    assetTrade.value.status === "pending"
                ) {
                    delete payload.quantity;
                    delete payload.unit_price;
                } else {
                    payload.quantity = tradePreview.value.quantity;
                }
                delete payload.calc_mode;
            }
            delete payload.calc_mode;
            if (payload.price_unit_grams === "custom")
                payload.price_unit_grams = customPriceUnit.value;
            if (!payload.cash_account_id) delete payload.cash_account_id;
            if (!assetTrade.value.idempotency_key)
                assetTrade.value.idempotency_key = newIdempotencyKey();
            payload.idempotency_key = assetTrade.value.idempotency_key;
            await api.post(
                `/api/assets/${selectedAsset.value.id}/transactions`,
                payload,
            );
            assetTrade.value = {
                ...assetTrade.value,
                form_mode: "simple",
                amount: "",
                quantity: "",
                unit_price: "",
                fees: "0",
                transaction_date: localDate(),
                notes: "",
                idempotency_key: null,
            };
            await refreshAll();
            notify.notify({ message: "Transaksi aset dicatat.", type: "success" });
        } catch (err) {
            notifyError(err, "Transaksi aset gagal dicatat.");
        } finally {
            busy.value = false;
        }
    }

    async function savePrice() {
        if (busy.value || !selectedAsset.value) return;
        busy.value = true;
        try {
            await api.post(
                `/api/assets/${selectedAsset.value.id}/prices`,
                priceForm.value,
            );
            await refreshAll();
            notify.notify({
                message: "Valuasi terbaru disimpan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Valuasi gagal disimpan.");
        } finally {
            busy.value = false;
        }
    }

    async function completeRdpuUnits() {
        if (busy.value || !selectedAsset.value) return;
        busy.value = true;
        try {
            await api.post(
                `/api/assets/${selectedAsset.value.id}/complete-units`,
                completeUnitsForm.value,
            );
            await refreshAll();
            notify.notify({
                message:
                    "Unit RDPU dilengkapi dan nilai lama direkonsiliasi tanpa mengubah saldo rekening.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Unit RDPU gagal dilengkapi.");
        } finally {
            busy.value = false;
        }
    }

    function addHistoryRow() {
        historicalImport.value.transactions.push({
            action: "purchase",
            transaction_date: localDate(),
            amount: "",
            quantity: "",
            unit_price: "",
            fees: "0",
            notes: "",
        });
    }

    function removeHistoryRow(index) {
        if (historicalImport.value.transactions.length > 1)
            historicalImport.value.transactions.splice(index, 1);
    }

    async function importAssetHistory() {
        if (busy.value || !selectedAsset.value) return;
        busy.value = true;
        try {
            if (!historicalImport.value.idempotency_key)
                historicalImport.value.idempotency_key = newIdempotencyKey();
            await api.post(
                `/api/assets/${selectedAsset.value.id}/transactions/import`,
                historicalImport.value,
            );
            historicalImport.value = {
                reconcile_opening: false,
                idempotency_key: null,
                transactions: [
                    {
                        action: "purchase",
                        transaction_date: localDate(),
                        amount: "",
                        quantity: "",
                        unit_price: "",
                        fees: "0",
                        notes: "",
                    },
                ],
            };
            await refreshAll();
            notify.notify({
                message:
                    "Histori pembelian berhasil diimpor tanpa mengubah saldo rekening.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Histori transaksi gagal diimpor.");
        } finally {
            busy.value = false;
        }
    }

    async function allocateAsset() {
        if (busy.value || !selectedAsset.value || !assetAllocation.value.goal_id)
            return;
        busy.value = true;
        try {
            const { goal_id, ...payload } = assetAllocation.value;
            if (!assetAllocation.value.idempotency_key)
                assetAllocation.value.idempotency_key = newIdempotencyKey();
            payload.idempotency_key = assetAllocation.value.idempotency_key;
            await api.post(
                `/api/goals/${goal_id}/assets/${selectedAsset.value.id}/allocations`,
                payload,
            );
            assetAllocation.value.idempotency_key = null;
            await refreshAll();
            notify.notify({
                message: "Alokasi aset ke target disimpan.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Aset gagal dialokasikan.");
        } finally {
            busy.value = false;
        }
    }

    async function allocateGoalAsset() {
        if (
            busy.value ||
            !selectedGoalId.value ||
            !goalAssetAllocation.value.asset_id
        )
            return;
        busy.value = true;
        try {
            const payload = {
                quantity: goalAssetAllocation.value.quantity,
                action: goalAssetAllocation.value.action,
                idempotency_key: newIdempotencyKey(),
            };
            await api.post(
                `/api/goals/${selectedGoalId.value}/assets/${goalAssetAllocation.value.asset_id}/allocations`,
                payload,
            );
            goalAssetAllocation.value.quantity = "";
            await refreshAll();
            await fetchGoalDetails();
            notify.notify({
                message: "Aset berhasil dialokasikan ke target.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Alokasi aset gagal disimpan.");
        } finally {
            busy.value = false;
        }
    }

    async function transitionAsset(tx, status) {
        if (busy.value) return;
        busy.value = true;
        try {
            const payload = {
                status,
                ...pendingForm.value,
                cash_debited: tx.cash_debited || pendingForm.value.cash_debited,
            };
            if (!payload.cash_account_id) delete payload.cash_account_id;
            await api.post(`/api/assets/transactions/${tx.id}/status`, payload);
            await refreshAll();
            notify.notify({
                message: "Status transaksi aset diperbarui.",
                type: "success",
            });
        } catch (err) {
            notifyError(err, "Status transaksi aset gagal diperbarui.");
        } finally {
            busy.value = false;
        }
    }

    onMounted(fetchAll);

    return {
        route,
        router,
        notify,
        tab,
        showGoalForm,
        showGoalEditForm,
        goalEditForm,
        showAssetForm,
        showAssetEditForm,
        assetEditForm,
        deleteConfirmation,
        isDeletingRecord,
        deleteError,
        goals,
        goalFundingSummaries,
        accounts,
        cashAllocationSummary,
        assets,
        savingConsistency,
        monthlyTargetForm,
        selectedGoalId,
        selectedAssetId,
        loading,
        hasLoadedData,
        busy,
        error,
        templates,
        goalForm,
        contribution,
        editingContributionId,
        cashForm,
        itemForm,
        editingItemId,
        editingObligationId,
        obligationForm,
        assetForm,
        assetTrade,
        customPriceUnit,
        priceForm,
        assetAllocation,
        goalAssetAllocation,
        completeUnitsForm,
        historicalImport,
        pendingForm,
        selectedGoal,
        selectedAsset,
        selectedAssetUsesManualValue,
        accountChoices,
        totalGoalBudget,
        totalGoalFunding,
        displayGoals,
        newGoalBudget,
        effectivePriceUnit,
        tradePreview,
        normalizeError,
        notifyError,
        newIdempotencyKey,
        selectGoal,
        backToGoalList,
        openGoalEdit,
        updateGoalMetadata,
        backToAssetList,
        openAssetEdit,
        requestDelete,
        closeDeleteConfirmation,
        deleteSelectedRecord,
        addTemplate,
        lineTotal,
        fetchAll,
        saveMonthlyTarget,
        deleteMonthlyTarget,
        onAssetTradeTypeChange,
        refreshAll,
        createGoal,
        addContribution,
        editContribution,
        deleteContribution,
        allocateCash,
        addItem,
        editItem,
        removeItem,
        editObligation,
        removeObligation,
        addObligation,
        payObligation,
        createAsset,
        updateAssetMetadata,
        recordTrade,
        savePrice,
        completeRdpuUnits,
        addHistoryRow,
        removeHistoryRow,
        importAssetHistory,
        allocateAsset,
        allocateGoalAsset,
        transitionAsset,
        funding,
        contributions,
        contributionNextPage,
        contributionHasMore,
        cashHistory,
        fetchGoalDetails,
        loadMoreContributions,
        clearGoalDetails,
    };
}
