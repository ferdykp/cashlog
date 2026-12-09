<script setup>
import { computed } from "vue";
import { formatRupiah } from "@/utils/formatters";
import { addDecimal } from "@/utils/decimal";

const props = defineProps({
    assets: { type: Array, default: () => [] },
});
const allAssetBasisKnown = computed(() =>
    props.assets.every((asset) => asset.cost_basis_known !== false),
);
</script>
<template>
    <section class="asset-summary-grid">
        <article
            class="surface-card asset-summary-card asset-summary-primary"
        >
            <p>Nilai aset terestimasi</p>
            <b>{{
                formatRupiah(
                    assets.reduce(
                        (sum, a) =>
                            addDecimal(sum, a.estimated_value || 0),
                        "0.00",
                    ),
                )
            }}</b>
        </article>
        <article class="surface-card asset-summary-card">
            <p>Modal tercatat</p>
            <b>{{
                allAssetBasisKnown
                    ? formatRupiah(
                          assets.reduce(
                              (sum, a) =>
                                  addDecimal(sum, a.cost_basis || 0),
                              "0.00",
                          ),
                      )
                    : "Sebagian belum diketahui"
            }}</b>
        </article>
        <article class="surface-card asset-summary-card">
            <p>Keuntungan / kerugian belum terealisasi</p>
            <b>{{
                allAssetBasisKnown
                    ? formatRupiah(
                          assets.reduce(
                              (sum, a) =>
                                  addDecimal(
                                      sum,
                                      a.unrealized_profit_loss || 0,
                                  ),
                              "0.00",
                          ),
                      )
                    : "Belum lengkap"
            }}</b>
        </article>
    </section>
</template>
