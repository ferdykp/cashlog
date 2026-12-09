import { reactive } from "vue";

// One app-wide confirmation dialog (rendered by ConfirmDialog.vue in App.vue),
// used instead of window.confirm so it matches the app's look and works in the PWA.
export const confirmState = reactive({
    open: false,
    message: "",
    confirmLabel: "Ya, lanjutkan",
    danger: true,
    resolve: null,
});

export function askConfirm(message, options = {}) {
    if (confirmState.resolve) confirmState.resolve(false);
    return new Promise((resolve) => {
        Object.assign(confirmState, {
            open: true,
            message,
            confirmLabel: options.confirmLabel || "Ya, lanjutkan",
            danger: options.danger ?? true,
            resolve,
        });
    });
}

export function settleConfirm(result) {
    const resolve = confirmState.resolve;
    confirmState.open = false;
    confirmState.resolve = null;
    if (resolve) resolve(result);
}
