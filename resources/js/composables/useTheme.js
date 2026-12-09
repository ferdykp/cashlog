import { ref } from "vue";

// Dark is the default look; light is an opt-in that uses the same tokens.
const storedTheme = typeof window !== "undefined" ? window.localStorage.getItem("theme") : null;
const isDark = ref(storedTheme !== "light");

function apply() {
    if (typeof document === "undefined") return;
    const root = document.documentElement;
    root.classList.toggle("dark", isDark.value);
    root.classList.toggle("light", !isDark.value);
    document.querySelector('meta[name="theme-color"]')?.setAttribute("content", isDark.value ? "#0a0c0f" : "#f3f5f2");
}

function setTheme(mode) {
    isDark.value = mode !== "light";
    apply();
    if (typeof window !== "undefined") window.localStorage.setItem("theme", isDark.value ? "dark" : "light");
}

function toggleTheme() {
    setTheme(isDark.value ? "light" : "dark");
}

// Apply the persisted preference before the first screen paints.
apply();

export function useTheme() {
    return { isDark, setTheme, toggleTheme };
}
