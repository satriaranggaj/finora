<script setup lang="ts">
import { ref, onMounted, reactive } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import {
    Plus,
    Wallet,
    Trash2,
} from '@lucide/vue';

const page = usePage();

const locations = ref<Array<any>>([]);
const loading = ref(false);
const showForm = ref(false);
const deletingId = ref<number | null>(null);

const form = reactive({
    name: '',
    type: 'cash',
    initial_balance: '0',
});

const fetchLocations = async () => {
    loading.value = true;
    try {
        const res = await fetch('/api/money-locations');
        locations.value = await res.json();
    } catch (e: any) {
        toast.error('Gagal memuat lokasi uang.', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const submitForm = async (e: Event) => {
    e.preventDefault();
    loading.value = true;
    try {
        const res = await fetch('/api/money-locations', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                name: form.name,
                type: form.type,
                initial_balance: parseInt(form.initial_balance, 10),
            }),
        });
        if (!res.ok) {
            const err = await res.json();
            throw new Error(err.message ?? 'Gagal menyimpan');
        }
        await res.json();
        form.name = '';
        form.type = 'cash';
        form.initial_balance = '0';
        showForm.value = false;
        await fetchLocations();
        toast.success('Lokasi uang ditambahkan.');
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const removeLocation = async (id: number) => {
    if (!confirm('Hapus lokasi uang ini? Transaksi terkait akan mencegah penghapusan.')) return;

    deletingId.value = id;
    try {
        const res = await fetch(`/api/money-locations/${id}`, { method: 'DELETE' });
        if (!res.ok) {
            const err = await res.json();
            throw new Error(err.message ?? 'Gagal menghapus');
        }
        await fetchLocations();
        toast.success('Dihapus', { description: 'Lokasi uang berhasil dihapus.' });
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        deletingId.value = null;
    }
};

onMounted(() => fetchLocations());
</script>

<template>
    <Head title="Lokasi Uang" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <Card v-if="showForm">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm">Tambah Lokasi Uang</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <form @submit.prevent="submitForm" class="space-y-3 p-3">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="md:col-span-2">
                            <Label>Nama</Label>
                            <Input v-model="form.name" required placeholder="Contoh: Dompet, BCA, GoPay" />
                        </div>
                        <div>
                            <Label>Tipe</Label>
                            <Select v-model="form.type">
                                <option value="cash">Tunai</option>
                                <option value="bank">Bank</option>
                                <option value="e-wallet">E-Wallet</option>
                                <option value="tabungan">Tabungan</option>
                            </Select>
                        </div>
                        <div>
                            <Label>Saldo Awal (Rp)</Label>
                            <Input v-model="form.initial_balance" type="number" min="0" required placeholder="0" />
                        </div>
                    </div>
                    <CardFooter class="flex flex-row gap-2 p-3 pt-0">
                        <Button type="button" variant="outline" @click="showForm = false">Batal</Button>
                        <Button type="submit" :disabled="loading">Simpan</Button>
                    </CardFooter>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
                <div class="flex items-center gap-2">
                    <Wallet class="h-4 w-4" />
                    <CardTitle class="text-sm">Lokasi Uang</CardTitle>
                </div>
                <Button variant="outline" size="sm" @click="showForm = !showForm">
                    <Plus class="h-4 w-4" />
                    Tambah
                </Button>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-neutral-500 border-b border-neutral-200/50">
                                <th class="pb-3">Nama</th>
                                <th class="pb-3">Tipe</th>
                                <th class="pb-3 text-right">Saldo Awal</th>
                                <th class="pb-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200/50">
                            <tr v-for="(l, i) in locations" :key="l.id || i">
                                <td class="py-3">{{ l.name }}</td>
                                <td class="py-3 capitalize">{{ l.type }}</td>
                                <td class="py-3 text-right font-medium">
                                    Rp{{ l.initial_balance?.toLocaleString('id-ID') ?? '0' }}
                                </td>
                                <td class="py-3 text-right">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :disabled="deletingId === l.id"
                                        @click="removeLocation(l.id)"
                                    >
                                        <Trash2 class="h-4 w-4 text-rose-500" />
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="locations.length === 0">
                                <td colspan="4" class="py-8 text-center text-neutral-500">
                                    Belum ada lokasi uang. Tambah lokasi pertama.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
