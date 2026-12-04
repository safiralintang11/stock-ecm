<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Html5Qrcode } from 'html5-qrcode'
import Modal from '@/Components/Modal.vue'
import TextInput from '@/Components/TextInput.vue'
import PrimaryButton from '@/Components/PrimaryButton.vue'
import SecondaryButton from '@/Components/SecondaryButton.vue'

const props = defineProps({
    show: { type: Boolean, default: false },
    products: { type: Array, default: () => [] },
})

const emit = defineEmits(['scanned', 'close'])

const manualSku = ref('')
const error = ref('')
const cameraState = ref('idle') // idle | starting | scanning | failed

let scanner = null
let scannerRunning = false

const stopScanner = async () => {
    if (scanner && scannerRunning) {
        try {
            await scanner.stop()
            await scanner.clear()
        } catch {
            // ignore teardown errors
        }
        scannerRunning = false
    }
}

const startScanner = async () => {
    if (!props.show) return

    error.value = ''
    cameraState.value = 'starting'
    await nextTick()

    try {
        scanner = new Html5Qrcode('barcode-reader')

        await scanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 240, height: 160 } },
            (decodedText) => {
                const sku = String(decodedText).trim()
                const product = props.products.find((p) => String(p.sku) === sku)

                if (product) {
                    emit('scanned', product)
                } else {
                    error.value = `Kode "${sku}" tidak ditemukan di Master Produk.`
                }
            },
            () => {},
        )

        scannerRunning = true
        cameraState.value = 'scanning'
    } catch (e) {
        cameraState.value = 'failed'
        error.value = 'Kamera tidak dapat diakses. Gunakan kolom input kode di bawah ini.'
    }
}

watch(
    () => props.show,
    (open) => {
        if (open) {
            manualSku.value = ''
            error.value = ''
            startScanner()
        } else {
            stopScanner()
            cameraState.value = 'idle'
        }
    },
)

onBeforeUnmount(() => stopScanner())

const submitManual = () => {
    const sku = manualSku.value.trim()

    if (!sku) return

    const product = props.products.find((p) => String(p.sku) === sku)

    if (product) {
        emit('scanned', product)
    } else {
        error.value = `Kode "${sku}" tidak ditemukan di Master Produk.`
    }
}
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <div class="p-6">
            <h2 class="text-lg font-bold text-slate-800">Scan Barcode Karton</h2>
            <p class="mt-1 text-sm text-slate-500">Arahkan kamera ke barcode SKU di karton, atau masukkan kode secara manual.</p>

            <div class="mt-4 overflow-hidden rounded-xl border border-slate-200 bg-slate-900">
                <div id="barcode-reader" class="mx-auto max-w-md"></div>
                <p v-if="cameraState === 'starting'" class="py-6 text-center text-sm text-slate-300">Menyalakan kamera...</p>
                <p v-else-if="cameraState === 'failed'" class="py-6 text-center text-sm text-slate-300">Kamera tidak tersedia</p>
            </div>

            <p v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-600">{{ error }}</p>

            <form class="mt-4 flex gap-2" @submit.prevent="submitManual">
                <TextInput
                    v-model="manualSku"
                    type="text"
                    class="w-full"
                    placeholder="Ketik kode SKU lalu Enter, atau scan di atas"
                    autocomplete="off"
                />
                <PrimaryButton type="submit">Cari</PrimaryButton>
            </form>

            <div class="mt-4 flex justify-end gap-2">
                <SecondaryButton type="button" @click="emit('close')">Tutup</SecondaryButton>
            </div>
        </div>
    </Modal>
</template>