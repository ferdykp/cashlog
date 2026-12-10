import test from "node:test";
import assert from "node:assert/strict";
import { equalSplit, itemSplit, proportionalSplit } from "../../resources/js/components/debts/splitMath.js";

test("equal split keeps the remainder on the first person", () => {
    assert.deepEqual(equalSplit(100000, 3), [33334, 33333, 33333]);
});

test("proportional split always adds up", () => {
    const shares = proportionalSplit(10001, [1, 1, 1]);
    assert.equal(shares.reduce((a, b) => a + b, 0), 10001);
});

test("item split assigns items and spreads tax by subtotal", () => {
    const people = ["Kamu", "Budi"];
    const { shares, total } = itemSplit(
        [
            { price: 50000, people: ["Budi"] },
            { price: 20000, people: ["Kamu"] },
            { price: 10000, people: [] },
        ],
        people,
        { tax: 8000, service: 0, discount: 0 },
    );
    assert.equal(total, 88000);
    assert.deepEqual(shares, [27500, 60500]);
});
