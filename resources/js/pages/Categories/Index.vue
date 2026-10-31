<script setup lang="ts">
import { ref, onMounted, reactive } from 'vue';
import { Head } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle, CardFooter } from '@/components/ui/card';
import { Plus, BookOpen, Trash2 } from '@lucide/vue';

const categories = ref<Array<any>>([]);
const loading = ref(false);
const showForm = ref(false);
const deletingId = ref<number | null>(null);

const form = reactive({
    name: '',
    type: 'expense',
});

const fetchCategories = async () => {
    loading.value = true;
    try {
        const res = await fetch('/api/categories');
        categories.value = await res.json();
    } catch (e: any) {
        toast.error('Gagal memuat kategori.', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const submitForm = async (e: Event) => {
    e.preventDefault();
    loading.value = true;
    try {
        const res = await fetch('/api/categories', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                name: form.name,
                type: form.type,
            }),
        });
        if (!res.ok) {
            const err = await res.json();
            throw new Error(err.message ?? 'Gagal menyimpan');
        }
        await res.json();
        form.name = '';
        form.type = 'expense';
        showForm.value = false;
        await fetchCategories();
        toast.success('Kategori ditambahkan.');
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        loading.value = false;
    }
};

const removeCategory = async (id: number) => {
    if (!confirm('Hapus kategori ini? Transaksi terkait akan mencegah penghapusan.')) return;

    deletingId.value = id;
    try {
        const res = await fetch(`/api/categories/${id}`, { method: 'DELETE' });
        if (!res.ok) {
            const err = await res.json();
            throw new Error(err.message ?? 'Gagal menghapus');
        }
        await fetchCategories();
        toast.success('Dihapus', { description: 'Kategori berhasil dihapus.' });
    } catch (e: any) {
        toast.error('Gagal', { description: e.message });
    } finally {
        deletingId.value = null;
    }
};

onMounted(() => fetchCategories());
</script>

<template>
    <Head title="Kategori" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <Card v-if="showForm">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm">Tambah Kategori</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <form @submit.prevent="submitForm" class="space-y-3 p-3">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="md:col-span-2">
                            <Label>Nama Kategori</Label>
                            <Input v-model="form.name" required placeholder="Contoh: Makanan, Transportasi, Gaji" />
                        </div>
                        <div>
                            <Label>Tipe</Label>
                            <Select v-model="form.type">
                                <option value="expense">Pengeluaran</option>
                                <option value="income">Pemasukan</option>
                            </Select>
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
                    <BookOpen class="h-4 w-4" />
                    <CardTitle class="text-sm">Kategori</CardTitle>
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
                                <th class="pb-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200/50">
                            <tr v-for="(c, i) in categories" :key="c.id || i">
                                <td class="py-3">{{ c.name }}</td>
                                <td class="py-3 capitalize">{{ c.type }}</td>
                                <td class="py-3 text-right">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :disabled="deletingId === c.id"
                                        @click="removeCategory(c.id)"
                                    >
                                        <Trash2 class="h-4 w-4 text-rose-500" />
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="categories.length === 0">
                                <td colspan="3" class="py-8 text-center text-neutral-500">
                                    Belum ada kategori. Tambah kategori pertama.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
