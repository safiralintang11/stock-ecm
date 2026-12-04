<script setup>
import { computed, ref } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TextInput from '@/Components/TextInput.vue'
import PrimaryButton from '@/Components/PrimaryButton.vue'
import SecondaryButton from '@/Components/SecondaryButton.vue'
import InputLabel from '@/Components/InputLabel.vue'
import InputError from '@/Components/InputError.vue'
import ProductSelect from '@/Components/ProductSelect.vue'
import Modal from '@/Components/Modal.vue'
import ExcelActions from '@/Components/ExcelActions.vue'
import Pagination from '@/Components/Pagination.vue'

const props = defineProps({
    products: Array,
    histories: Object,
    productOptions: Array,
    filters: Object,
})

const modalOpen = ref(false)
const search = ref(props.filters.search ?? '')

const today = new Date().toISOString().slice(0, 10)

const form = useForm({
    product_id: '',
    from_location: 'main',
    qty: '',
    reject_date: today,
    note: '',
})

const openModal = (productId = '') => {
    form.reset()
    form.clearErrors()
    form.product_id = productId
    form.reject_date = today
    modalOpen.value = true
}

const selectedProduct = computed(() => props.products.find((p) => String(p.id) === String(form.product_id)))

const availableBalance = computed(() => {
    if (!selectedProduct.value) return null
    return form.from_location === 'main' ? selectedProduct.value.main_qty : selectedProduct.value.display_qty
})

const overBalance = computed(() => {
    if (form.qty === '' || availableBalance.value === null) return false
    return Number(form.qty) > availableBalance.value
})

const submit = () => {
    form.post(route('reject-stocks.store'), {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false
            form.reset()
        },
    })
}

router.on('success', () => {
    // keep page in sync after import/export style redirects
})

const fmt = (n) => Number(n).toLocaleString('id-ID')

const locationBadge = (loc) => (loc === 'main' ? 'Dari Utama' : 'Dari Display')
</script>

<template>
    <Head title="Stock Reject" />

    <AuthenticatedLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-800 sm:text-2xl">Stock Reject</h1>
                <p class="text-sm text-slate-500">Barang rusak/ditolak yang dipindahkan dari Stock Utama atau Stock Display</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <ExcelActions
                    export-route="reject-stocks.export"
                    :export-params="{ search }"
                    template-route="reject-stocks.template"
                    import-route="reject-stocks.import"
                    can-import
                />
                <PrimaryButton @click="openModal()">+ Catat Reject</PrimaryButton>
            </div>
        </div>

        <div class="grid gap-5 xl:grid-cols-2">
            <!-- Reject balances -->
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-4">
                    <h2 class="font-bold text-slate-800">Saldo Reject per Produk</h2>
                    <TextInput
                        v-model="search"
                        type="text"
                        placeholder="Cari produk atau SKU..."
                        class="mt-3 w-full"
                    />
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3 text-right">Stock Utama</th>
                                <th class="px-4 py-3 text-right">Stock Display</th>
                                <th class="px-4 py-3 text-right">Reject Utama</th>
                                <th class="px-4 py-3 text-right">Reject Display</th>
                                <th class="px-4 py-3 text-right">Total Reject</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="products.length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">Tidak ada produk</td>
                            </tr>
                            <tr v-for="p in products" :key="p.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-800">{{ p.name }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ p.sku }}</div>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ fmt(p.main_qty) }} {{ p.unit }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ fmt(p.display_qty) }} {{ p.unit }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-amber-700">{{ fmt(p.reject_main) }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-amber-700">{{ fmt(p.reject_display) }}</td>
                                <td class="px-4 py-3 text-right font-bold tabular-nums text-red-600">{{ fmt(p.reject_total) }}</td>
                                <td class="px-4 py-3 text-center">
                                    <SecondaryButton @click="openModal(p.id)">Reject</SecondaryButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reject history -->
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 p-4">
                    <h2 class="font-bold text-slate-800">Riwayat Reject</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3 text-center">Lokasi</th>
                                <th class="px-4 py-3 text-right">Qty</th>
                                <th class="px-4 py-3 text-center">User</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="histories.data.length === 0">
                                <td colspan="5" class="px-4 py-10 text-center text-slate-400">Belum ada transaksi reject</td>
                            </tr>
                            <tr v-for="h in histories.data" :key="h.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-mono text-[11px] font-bold text-slate-600">{{ h.trx_no }}</div>
                                    <div>{{ h.reject_date }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-800">{{ h.product.name }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ h.product.sku }}</div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                        :class="h.from_location === 'main' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700'"
                                    >
                                        {{ locationBadge(h.from_location) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-bold tabular-nums text-red-600">-{{ h.qty }} {{ h.product.unit }}</td>
                                <td class="px-4 py-3 text-center text-slate-500">{{ h.user?.name }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="histories.links.length > 3" class="border-t border-slate-100 p-4">
                    <Pagination :links="histories.links" />
                </div>
            </div>
        </div>

        <!-- Reject form modal -->
        <Modal :show="modalOpen" max-width="lg" @close="modalOpen = false">
            <div class="p-6">
                <h2 class="text-lg font-bold text-slate-800">Catat Stock Reject</h2>

                <form class="mt-4 space-y-4" @submit.prevent="submit">
                    <div>
                        <InputLabel for="product" value="Produk *" />
                        <div class="mt-1.5">
                            <ProductSelect :products="productOptions" v-model="form.product_id" placeholder="Cari nama produk atau SKU..." />
                        </div>
                        <InputError class="mt-2" :message="form.errors.product_id" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <InputLabel for="from_location" value="Dari Stok *" />
                            <select
                                id="from_location"
                                v-model="form.from_location"
                                class="mt-1.5 block w-full rounded-lg border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option value="main">Stock Utama</option>
                                <option value="display">Stock Display</option>
                            </select>
                            <InputError class="mt-2" :message="form.errors.from_location" />
                        </div>
                        <div>
                            <InputLabel for="qty" value="Qty Reject *" />
                            <TextInput
                                id="qty"
                                v-model="form.qty"
                                type="number"
                                min="1"
                                class="mt-1.5 block w-full"
                                :placeholder="selectedProduct ? `dalam ${selectedProduct.unit}` : 'Qty'"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.qty" />
                            <p v-if="overBalance" class="mt-1 text-xs font-medium text-red-600">
                                Melebihi stok tersedia ({{ availableBalance }}).
                            </p>
                            <p v-else-if="selectedProduct && availableBalance !== null" class="mt-1 text-xs text-slate-500">
                                Tersedia: <span class="font-semibold text-slate-700">{{ availableBalance }} {{ selectedProduct.unit }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <InputLabel for="reject_date" value="Tanggal *" />
                            <TextInput
                                id="reject_date"
                                v-model="form.reject_date"
                                type="date"
                                :max="today"
                                class="mt-1.5 block w-full"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.reject_date" />
                        </div>
                        <div>
                            <InputLabel for="note" value="Keterangan" />
                            <TextInput
                                id="note"
                                v-model="form.note"
                                type="text"
                                class="mt-1.5 block w-full"
                                placeholder="Contoh: barang rusak saat diterima"
                            />
                            <InputError class="mt-2" :message="form.errors.note" />
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <SecondaryButton type="button" @click="modalOpen = false">Batal</SecondaryButton>
                        <PrimaryButton :disabled="form.processing">{{ 'Simpan Reject' }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>