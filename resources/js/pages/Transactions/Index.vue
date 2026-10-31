<script setup lang="ts">
import { ref, computed, onMounted, reactive } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import {
    Plus,
    Trash2,
    Banknote,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import { transactions as transactionsRoute } from '@/routes';

const page = usePage();

const authUser = computed(() => page.props.auth?.user);
const userId = computed(() => authUser.value?.id);

const transactions = ref<Array<any>>([]);
const loading = ref(false);
const moneyLocations = ref<Array<{ value: number; label: string }>>([]);
const categories = ref<Array<{ value: number; label: string }>>([]);
const filterType = ref('');

const form = reactive({
    type: 'expense',
    amount: '',
    transaction_date: new Date().toISOString().split('T')[0],
    money_location_id: '',
    category_id: '',
    destination_money_location_id: '',
    description: '',
});

const showForm = ref(false);

const fetchTransactions = async () => {
    loading.value = true;
    const params = new URLSearchParams();
    if (filterType.value) params.set('type', filterType.value);
    try {
        const res = await fetch(`/api/transactions?${params}`);
        const data = await res.json();
        transactions.value = data.data ?? data;
    } catch (e: any) {
        toast.error('Gagal memuat transaksi.', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const submitForm = async (e: Event) => {
    e.preventDefault();
    loading.value = true;
    const payload = {
        type: form.type,
        amount: parseInt(form.amount, 10),
        transaction_date: form.transaction_date,
        money_location_id: parseInt(form.money_location_id, 10),
        category_id: form.category_id ? parseInt(form.category_id, 10) : null,
        destination_money_location_id: form.destination_money_location_id ? parseInt(form.destination_money_location_id, 10) : null,
        description: form.description,
    };
    try {
        const res = await fetch('/api/transactions', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        });
        if (!res.ok) {
            const err = await res.json();
            throw new Error(err.message ?? 'Gagal menyimpan transaksi');
        }
        await res.json();
        form.type = 'expense';
        form.amount = '';
        form.money_location_id = '';
        form.category_id = '';
        form.destination_money_location_id = '';
        form.description = '';
        showForm.value = false;
        await fetchTransactions();
        toast.success('Transaksi disimpan', { description: 'Transaksi berhasil dicatat.' });
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const removeTransaction = async (id: number) => {
    if (!confirm('Hapus transaksi ini?')) return;
    loading.value = true;
    try {
        const res = await fetch(`/api/transactions/${id}`, { method: 'DELETE' });
        if (!res.ok) throw new Error('Gagal menghapus');
        await fetchTransactions();
        toast.success('Dihapus', { description: 'Transaksi berhasil dihapus.' });
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const typeLabel = (t: string) => ({
    income: 'Pemasukan',
    expense: 'Pengeluaran',
    transfer: 'Transfer',
}[t] ?? t);

const typeVariant = (t: string) => ({
    income: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    expense: 'bg-rose-50 text-rose-700 border-rose-200',
    transfer: 'bg-amber-50 text-amber-700 border-amber-200',
}[t] ?? '');

onMounted(async () => {
    await fetchTransactions();
    const dl = (page.props as any).dashboard?.money_locations ?? [];
    moneyLocations.value = dl.map((l: any) => ({
        value: l.id,
        label: l.name,
    }));
});
</script>

<template>
    <Head title="Transaksi" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <!-- Tambah Transaksi -->
        <Card v-if="showForm">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm">Tambah Transaksi</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <form @submit.prevent="submitForm" class="space-y-3 p-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <Label>Jenis</Label>
                            <Select v-model="form.type">
                                <option value="expense">Pengeluaran</option>
                                <option value="income">Pemasukan</option>
                                <option value="transfer">Transfer</option>
                            </Select>
                        </div>
                        <div>
                            <Label>Nominal (Rp)</Label>
                            <Input v-model="form.amount" type="number" min="1" required placeholder="0" />
                        </div>
                        <div>
                            <Label>Tanggal</Label>
                            <Input v-model="form.transaction_date" type="date" required />
                        </div>
                        <div>
                            <Label>Lokasi Uang</Label>
                            <Select v-model="form.money_location_id" required>
                                <option v-for="ml in moneyLocations" :key="ml.value" :value="ml.value">
                                    {{ ml.label }}
                                </option>
                            </Select>
                        </div>
                        <div v-if="form.type !== 'transfer'">
                            <Label>Kategori</Label>
                            <Select v-model="form.category_id">
                                <option value="">Pilih kategori</option>
                            </Select>
                        </div>
                        <div v-if="form.type === 'transfer'">
                            <Label>Lokasi Tujuan</Label>
                            <Select v-model="form.destination_money_location_id" required>
                                <option v-for="ml in moneyLocations" :key="ml.value" :value="ml.value">
                                    {{ ml.label }}
                                </option>
                            </Select>
                        </div>
                        <div class="md:col-span-2">
                            <Label>Deskripsi</Label>
                            <Input v-model="form.description" placeholder="Contoh: Beli makan siang" />
                        </div>
                    </div>
                    <CardFooter class="flex flex-row gap-2 p-3 pt-0">
                        <Button type="button" variant="outline" @click="showForm = false">Batal</Button>
                        <Button type="submit" :disabled="loading">Simpan Transaksi</Button>
                    </CardFooter>
                </form>
            </CardContent>
        </Card>

        <!-- Daftar Transaksi -->
        <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
                <div class="flex items-center gap-2">
                    <Banknote class="h-4 w-4" />
                    <CardTitle class="text-sm">Daftar Transaksi</CardTitle>
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="outline" size="sm" @click="showForm = !showForm">
                        <Plus class="h-4 w-4" />
                        Tambah
                    </Button>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-neutral-500 border-b border-neutral-200/50">
                                <th class="pb-3">Tanggal</th>
                                <th class="pb-3">Deskripsi</th>
                                <th class="pb-3">Jenis</th>
                                <th class="pb-3 text-right">Nominal</th>
                                <th class="pb-3 text-right">Lokasi</th>
                                <th class="pb-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200/50">
                            <tr v-for="(t, i) in transactions" :key="i">
                                <td class="py-3">{{ t.transaction_date }}</td>
                                <td class="py-3">{{ t.description }}</td>
                                <td class="py-3">
                                    <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium"
                                        :class="typeVariant(t.type)">
                                        {{ typeLabel(t.type) }}
                                    </span>
                                </td>
                                <td class="py-3 text-right font-medium"
                                    :class="t.type === 'income' ? 'text-emerald-600 dark:text-emerald-400' :
                                        t.type === 'expense' ? 'text-rose-600 dark:text-rose-400' : 'text-amber-600 dark:text-amber-400'">
                                    {{
                                        t.type === 'income' ? '+' : t.type === 'expense' ? '-' : '↔'
                                    }}
                                    Rp{{ t.amount.toLocaleString('id-ID') }}
                                </td>
                                <td class="py-3 text-right">{{ t.money_location?.name ?? '-' }}</td>
                                <td class="py-3 text-right">
                                    <Button variant="ghost" size="icon-sm" @click="removeTransaction(t.id)">
                                        <Trash2 class="h-4 w-4 text-rose-500" />
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="transactions.length === 0">
                                <td colspan="6" class="py-8 text-center text-neutral-500">
                                    Belum ada transaksi. Tambah transaksi pertama Anda.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
