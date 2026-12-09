import test from "node:test";
import assert from "node:assert/strict";
import {
    formatRupiah,
    normalizeMoneyInput,
} from "../../resources/js/utils/formatters.js";
import { transactionPrintDocument } from "../../resources/js/utils/export.js";

test("rupiah uses Rp, Indonesian grouping, and preserves cents and signs", () => {
    for (const [input, expected] of [
        [0, "Rp 0"],
        [1250000, "Rp 1.250.000"],
        ["1250000.50", "Rp 1.250.000,5"],
        ["9007199254740993.01", "Rp 9.007.199.254.740.993,01"],
        ["999.999999", "Rp 1.000"],
        [-35000, "-Rp 35.000"],
        [null, "Rp 0"],
        [NaN, "Rp 0"],
        [Infinity, "Rp 0"],
    ]) {
        assert.equal(formatRupiah(input), expected);
    }
});
test("money input groups digits without changing the amount sent to the API", () => {
    assert.deepEqual(normalizeMoneyInput("Rp 1.250.000,50"), {
        display: "1.250.000,50",
        value: "1250000.50",
    });
    assert.deepEqual(normalizeMoneyInput("50000,"), {
        display: "50.000,",
        value: "50000",
    });
    assert.deepEqual(normalizeMoneyInput("-1200,25", true), {
        display: "-1.200,25",
        value: "-1200.25",
    });
    assert.deepEqual(normalizeMoneyInput(""), { display: "", value: "" });
});
test("money input supports precise asset prices when requested", () => {
    assert.deepEqual(normalizeMoneyInput("1.234,12345678", false, 8), {
        display: "1.234,12345678",
        value: "1234.12345678",
    });
});
test("print document uses the same Rupiah format", () => {
    assert.match(
        transactionPrintDocument([{ amount: "1250000.25" }]),
        /Rp 1\.250\.000,25/,
    );
});

test("compact money keeps Indonesian units and decimal comma", async () => {
    const { formatCompact } = await import("../../resources/js/utils/formatters.js");
    for (const [input, expected] of [
        [0, "Rp 0"],
        [850000, "Rp 850 rb"],
        [3657700, "Rp 3,66 jt"],
        [15000000, "Rp 15 jt"],
        [-1240000, "-Rp 1,24 jt"],
        ["2500000000", "Rp 2,5 M"],
        [NaN, "Rp 0"],
    ]) {
        assert.equal(formatCompact(input), expected);
    }
});
