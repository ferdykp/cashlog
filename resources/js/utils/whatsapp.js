// Link wa.me untuk membuka chat WhatsApp dengan teks yang sudah terisi.
export function normalizePhone(phone) {
    let digits = String(phone || "").replace(/\D/g, "");
    if (!digits) return "";
    if (digits.startsWith("0")) digits = `62${digits.slice(1)}`;
    else if (digits.startsWith("8")) digits = `62${digits}`;
    return digits;
}

export function waLink(phone, text) {
    const number = normalizePhone(phone);
    return `https://wa.me/${number}?text=${encodeURIComponent(text || "")}`;
}

const PAYMENT_KEY = "ledger.paymentInfo";
export function savedPaymentInfo() {
    try {
        return localStorage.getItem(PAYMENT_KEY) || "";
    } catch {
        return "";
    }
}
export function savePaymentInfo(value) {
    try {
        localStorage.setItem(PAYMENT_KEY, value || "");
    } catch {
        /* private mode */
    }
}
