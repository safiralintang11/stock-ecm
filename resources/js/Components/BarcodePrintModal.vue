<script setup>
import { nextTick, ref, watch } from 'vue'
import JsBarcode from 'jsbarcode'
import Modal from '@/Components/Modal.vue'
import InputLabel from '@/Components/InputLabel.vue'
import TextInput from '@/Components/TextInput.vue'
import PrimaryButton from '@/Components/PrimaryButton.vue'
import SecondaryButton from '@/Components/SecondaryButton.vue'

const props = defineProps({
    show: { type: Boolean, default: false },
    product: { type: Object, default: null },
})

const emit = defineEmits(['close'])

const svgRef = ref(null)
const copies = ref(1)
const error = ref('')

const escapeHtml = (s) =>
    String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

const render = async () => {
    error.value = ''
    await nextTick()
    if (!svgRef.value || !props.product) return

    try {
        // Barcode content = SKU product (dibaca oleh scanner di Stock Transfer)
        JsBarcode(svgRef.value, String(props.product.sku), {
            format: 'CODE128',
            width: 2,
            height: 70,
            fontSize: 16,
            margin: 8,
            displayValue: true,
        })
    } catch {
        error.value = 'SKU tidak dapat dibuat menjadi barcode.'
    }
}

watch(
    () => props.show,
    (open) => {
        if (open) {
            copies.value = 1
            render()
        }
    },
)

const print = () => {
    if (!svgRef.value || error.value) return

    const n = Math.min(Math.max(parseInt(copies.value, 10) || 1, 1), 200)
    const svg = svgRef.value.outerHTML
    const p = props.product

    const label = `
        <div class="label">
            <div class="name">${escapeHtml(p.name)}</div>
            ${svg}
            <div class="qty">Isi Karton: ${escapeHtml(p.carton_qty)} ${escapeHtml(p.unit)}</div>
        </div>`

    const win = window.open('', '_blank', 'width=800,height=600')
    if (!win) {
        error.value = 'Pop-up diblokir browser. Izinkan pop-up untuk mencetak.'
        return
    }

    win.document.write(`<!DOCTYPE html>
<html><head><title>Barcode ${escapeHtml(p.sku)}</title>
<style>
    @page { margin: 8mm; }
    body { font-family: Arial, sans-serif; margin: 0; }
    .sheet { display: flex; flex-wrap: wrap; gap: 6mm; }
    .label { border: 1px dashed #999; padding: 3mm 4mm; text-align: center; page-break-inside: avoid; }
    .label svg { display: block; margin: 0 auto; max-width: 100%; }
    .name { font-size: 13px; font-weight: bold; max-width: 70mm; }
    .qty { font-size: 12px; margin-top: 2px; }
</style></head>
<body><div class="sheet">${label.repeat(n)}</div>
<script>window.onload = function () { window.focus(); window.print(); };<\/script>
</body></html>`)
    win.document.close()
}
</script>

<template>
    <Modal :show="show" max-width="md" @close="emit('close')">
        <div v-if="product" class="p-6">
            <h2 class="text-lg font-bold text-slate-800">Cetak Barcode</h2>
            <p class="mt-1 text-sm text-slate-500">Tempel di karton. Scan di menu Stock Transfer = transfer 1 karton.</p>

            <div class="mt-4 rounded-xl border border-slate-200 p-4 text-center">
                <div class="font-semibold text-slate-800">{{ product.name }}</div>
                <svg ref="svgRef" class="mx-auto max-w-full"></svg>
                <div class="text-sm text-slate-600">Isi Karton: <span class="font-semibold">{{ product.carton_qty }} {{ product.unit }}</span></div>
            </div>

            <p v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-600">{{ error }}</p>

            <div class="mt-4">
                <InputLabel for="copies" value="Jumlah label" />
                <TextInput id="copies" v-model="copies" type="number" min="1" max="200" class="mt-1.5 block w-32" />
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <SecondaryButton type="button" @click="emit('close')">Tutup</SecondaryButton>
                <PrimaryButton type="button" :disabled="!!error" @click="print">Cetak</PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
