import test from "node:test";
import assert from "node:assert/strict";
import { currentValue, kindOf, needsUpdate, profitOf, subtitle, totals } from "../../resources/js/components/assets/assetMath.js";

const gold = { type: "gold", storage_type: "physical", quantity: "25.00000000", cost_basis: "45500000.00", cost_basis_known: true, estimated_value: "48375000.00", book_value: "45500000.00", latest_price: "1935000", price_source: "Logam Mulia (buyback)", valuation_at: "2026-12-10T00:00:00Z" };

test("gold value, profit and subtitle follow the buyback price", () => {
    assert.equal(kindOf(gold), "gold_physical");
    assert.equal(currentValue(gold), "48375000.00");
    assert.deepEqual(profitOf(gold), { amount: "2875000.00", percent: 6 });
    assert.match(subtitle(gold), /^25 gram · buyback 10 Des/);
});

test("unknown cost basis has no profit and projected RDPU value wins", () => {
    const rdpu = { type: "rdpu", cost_basis: "0.00", cost_basis_known: false, estimated_value: "12000000.00", projected_value: "12045000.00", annual_yield: "4.600", valuation_at: "2026-12-02T00:00:00Z" };
    assert.equal(profitOf(rdpu), null);
    assert.equal(currentValue(rdpu), "12045000.00");
    assert.match(subtitle(rdpu), /±4,6%\/thn · dikoreksi 2 Des/);
    assert.equal(needsUpdate(rdpu, new Date("2026-12-10")), false);
    assert.equal(needsUpdate(rdpu, new Date("2027-01-10")), true);
});

test("totals only count profit where modal is known", () => {
    const rdpu = { type: "rdpu", cost_basis_known: false, estimated_value: "1000000.00" };
    const t = totals([gold, rdpu]);
    assert.equal(t.value, "49375000.00");
    assert.equal(t.profit, "2875000.00");
    assert.equal(t.counted, 1);
});
