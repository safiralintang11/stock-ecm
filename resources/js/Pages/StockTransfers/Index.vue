<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TextInput from '@/Components/TextInput.vue'
import PrimaryButton from '@/Components/PrimaryButton.vue'
import InputError from '@/Components/InputError.vue'
import InputLabel from '@/Components/InputLabel.vue'
import Modal from '@/Components/Modal.vue'
import SecondaryButton from '@/Components/SecondaryButton.vue'
import ProductSelect from '@/Components/ProductSelect.vue'
import StockFormModal from '@/Components/StockFormModal.vue'
import BarcodeScanModal from '@/Components/BarcodeScanModal.vue'
import ExcelActions from '@/Components/ExcelActions.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    transfers: Object,
    products: Array,
    balances: Object,
    filters: Object,
})

const modalOpen = ref(false)
const scanOpen = ref(false)

// ---- Hasil scan barcode karton: 1 scan = 1 karton (qty = isi karton) ----
const scanned = ref(null)
const today = new Date().toISOString().slice(0, 10)
const scanForm = useForm({ product_id: '', qty: '', trx_date: today, note: '' })

const scanAvailable = computed(() => (scanned.value ? Number(props.balances?.[String(scanned.value.id)] ?? 0) : 0))
const scanInsufficient = computed(() => !!scanned.value && Number(scanForm.qty) > scanAvailable.value)

const onScanned = (product) => {
    scanOpen.value = false
    scanned.value = product
    scanForm.product_id = product.id
    scanForm.qty = Number(product.carton_qty ?? 1)
    scanForm.trx_date = today
    scanForm.note = 'Scan barcode karton'
    scanForm.clearErrors()
}

const closeScanned = () => {
    scanned.value = null
}

const saveScanned = (scanNext = false) => {
    if (scanInsufficient.value) return

    scanForm.post(route('stock-transfers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            scanned.value = null
            if (scanNext) scanOpen.value = true
        },
    })
}

const filters = useForm({
    search: props.filters.search ?? '',
    from_date: props.filters.from_date ?? '',
    to_date: props.filters.to_date ?? '',
})

const applyFilter = () => {
    router.get(route('stock-transfers.index'), filters.data(), { preserveState: true, replace: true })
}
</script>

<template>
    <Head title="Stock Transfer" />

    <AuthenticatedLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-800 sm:text-2xl">Stock Transfer</h1>
                <p class="text-sm text-slate-500">Pindah stok dari Stock Utama ke Stock Display</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <ExcelActions
                    export-route="stock-transfers.export"
                    :export-params="{ search: filters.search, from_date: filters.from_date, to_date: filters.to_date }"
                    template-route="stock-transfers.template"
                    import-route="stock-transfers.import"
                    can-import
                />
                <button
                    type="button"
                    title="Scan barcode karton"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"
                    @click="scanOpen = true"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 7h2v2h-2zM4 9h2v2H4zM9 9h2v2H9zM14 9h2v2h-2zM19 9h1v2h-1zM4 14h2v2H4zM9 14h2v2H9zM14 14h2v2h-2zM19 14h1v2h-1zM2 5a1 1 0 011-1h4a1 1 0 011 1v14a1 1 0 01-1 1H3a1 1 0 01-1-1V5z" />
                    </svg>
                    Scan
                </button>
                <PrimaryButton @click="modalOpen = true">+ Stock Transfer</PrimaryButton>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <form class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row" @submit.prevent="applyFilter">
                <TextInput v-model="filters.search" type="text" placeholder="No. transfer, produk, SKU..." class="w-full sm:max-w-xs" />
                <TextInput v-model="filters.from_date" type="date" class="sm:max-w-[170px]" />
                <TextInput v-model="filters.to_date" type="date" class="sm:max-w-[170px]" />
                <SecondaryButton type="submit">Filter</SecondaryButton>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <th class="px-4 py-3">No. Transfer</th>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">Produk</th>
                            <th class="px-4 py-3 text-right">Qty</th>
                            <th class="px-4 py-3 text-center">From → To</th>
                            <th class="px-4 py-3 text-center">User</th>
                            <th class="px-4 py-3">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="transfers.data.length === 0">
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">Belum ada transfer</td>
                        </tr>
                        <tr v-for="t in transfers.data" :key="t.id" class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-mono text-xs font-bold text-slate-700">{{ t.trx_no }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ t.transfer_date }}</td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ t.product.name }}</div>
                                <div class="font-mono text-[11px] text-slate-400">{{ t.product.sku }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-bold tabular-nums text-brand-700">{{ t.qty }} {{ t.product.unit }}</td>
                            <td class="px-4 py-3 text-center text-xs">
                                <span class="rounded bg-brown-50 px-1.5 py-0.5 font-medium text-brown-600">{{ t.from_location }}</span>
                                <span class="mx-1 text-slate-400">→</span>
                                <span class="rounded bg-brand-50 px-1.5 py-0.5 font-medium text-brand-700">{{ t.to_location }}</span>
                            </td>
                            <td class="px-4 py-3 text-center text-slate-500">{{ t.user?.name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ t.note ?? '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="transfers.links.length > 3" class="border-t border-slate-100 p-4">
                <Pagination :links="transfers.links" />
            </div>
        </div>

        <StockFormModal
            :show="modalOpen"
            title="Stock Transfer: Utama → Display"
            :action="route('stock-transfers.store')"
            :products="products"
            :balances="balances"
            balance-label="Stock Utama tersedia"
            submit-label="Transfer"
            @close="modalOpen = false"
        />

        <!-- Konfirmasi hasil scan barcode karton -->
        <Modal :show="!!scanned" max-width="md" @close="closeScanned">
            <div v-if="scanned" class="p-6">
                <h2 class="text-lg font-bold text-slate-800">Hasil Scan Karton</h2>
                <p class="mt-1 text-sm text-slate-500">Transfer 1 karton dari Stock Utama ke Stock Display.</p>

                <dl class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm">
                    <div class="flex justify-between gap-4 px-4 py-2.5">
                        <dt class="text-slate-500">SKU</dt>
                        <dd class="font-mono font-semibold text-slate-800">{{ scanned.sku }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-2.5">
                        <dt class="text-slate-500">Nama Produk</dt>
                        <dd class="text-right font-semibold text-slate-800">{{ scanned.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-2.5">
                        <dt class="text-slate-500">Qty (isi karton)</dt>
                        <dd class="font-bold tabular-nums text-brand-700">{{ scanForm.qty }} {{ scanned.unit }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-2.5">
                        <dt class="text-slate-500">Stock Utama tersedia</dt>
                        <dd class="font-semibold tabular-nums" :class="scanInsufficient ? 'text-red-600' : 'text-slate-800'">
                            {{ scanAvailable }} {{ scanned.unit }}
                        </dd>
                    </div>
                </dl>

                <p v-if="scanInsufficient" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm font-semibold text-red-600">
                    Stock tidak mencukupi. Stock Utama hanya {{ scanAvailable }} {{ scanned.unit }}, butuh {{ scanForm.qty }} {{ scanned.unit }} (1 karton).
                </p>
                <InputError class="mt-2" :message="scanForm.errors.qty || scanForm.errors.product_id || scanForm.errors.trx_date" />

                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <SecondaryButton type="button" @click="closeScanned">Batal</SecondaryButton>
                    <SecondaryButton type="button" :disabled="scanInsufficient || scanForm.processing" @click="saveScanned(true)">
                        Simpan &amp; Scan Lagi
                    </SecondaryButton>
                    <PrimaryButton type="button" :disabled="scanInsufficient || scanForm.processing" @click="saveScanned(false)">
                        Simpan
                    </PrimaryButton>
                </div>
            </div>
        </Modal>

        <BarcodeScanModal
            :show="scanOpen"
            :products="products"
            @scanned="onScanned"
            @close="scanOpen = false"
        />
    </AuthenticatedLayout>
</template>
