<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Mail, MessageCircle, CheckCircle2, Clock, RotateCw, Save } from '@lucide/vue';

const page = usePage();
const auth = computed(() => page.props.auth as { user: { id: number; name: string } } | null);

const messages = ref<Array<{ role: 'user' | 'assistant'; content: string; time: string }>>([]);
const input = ref('');
const loading = ref(false);
const available = ref<boolean | null>(null);
const statusMessage = ref<string>('');
const draft = ref<{
    type: string | null;
    amount: number | null;
    date: string | null;
    category: string | null;
    description: string | null;
    money_location: string | null;
    source_money_location: string | null;
    destination_money_location: string | null;
    clarifications: string[];
} | null>(null);
const showingDraft = ref(false);
const saving = ref(false);

const now = () => new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });

const addMessage = (role: 'user' | 'assistant', content: string) => {
    messages.value.push({ role, content, time: now() });
};

const checkStatus = async () => {
    try {
        const res = await fetch('/ai/status');
        const data = await res.json();
        available.value = data.enabled && data.provider;
        statusMessage.value = data.enabled
            ? `AI aktif (${data.provider})`
            : 'AI tidak diaktifkan. Atur AI_ENABLED=true di .env dan jalankan FastAPI AI service.';
    } catch {
        available.value = false;
        statusMessage.value = 'Tidak dapat memeriksa status layanan AI.';
    }
};

const sendMessage = async () => {
    const text = input.value.trim();
    if (!text) return;

    addMessage('user', text);
    input.value = '';
    loading.value = true;
    showingDraft.value = false;
    draft.value = null;

    try {
        const res = await fetch('/ai/chat', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ message: text }),
        });

        const data = await res.json();

        if (data.available) {
            addMessage('assistant', data.content);
        } else {
            addMessage('assistant', data.content || 'Maaf, AI tidak tersedia saat ini.');
        }
    } catch {
        addMessage('assistant', 'Terjadi kesalahan saat menghubungi layanan AI.');
    } finally {
        loading.value = false;
    }
};

const extractDraft = async () => {
    const text = input.value.trim();
    if (!text) return;

    loading.value = true;
    showingDraft.value = false;
    draft.value = null;

    try {
        const res = await fetch('/ai/transaction-draft', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ message: text }),
        });

        const data = await res.json();

        if (data.available && data.transaction) {
            draft.value = {
                type: data.transaction.type ?? null,
                amount: data.transaction.amount ?? null,
                date: data.transaction.date ?? null,
                category: data.transaction.category ?? null,
                description: data.transaction.description ?? null,
                money_location: data.transaction.money_location ?? null,
                source_money_location: data.transaction.source_money_location ?? null,
                destination_money_location: data.transaction.destination_money_location ?? null,
                clarifications: Array.isArray(data.clarifications) ? data.clarifications : [],
            };
            showingDraft.value = true;
            addMessage('assistant', data.content || 'Saya telah menyusun draft transaksi. Silakan periksa dan konfirmasi.');
        } else {
            addMessage('assistant', data.content || 'Maaf, saya tidak dapat menyusun draft transaksi dari pesan tersebut.');
        }
    } catch {
        addMessage('assistant', 'Terjadi kesalahan saat mengekstrak draft transaksi.');
    } finally {
        loading.value = false;
    }
};

const confirmDraft = async () => {
    if (!draft.value) return;

    const d = draft.value;
    const missing: string[] = [];
    if (!d.type) missing.push('jenis transaksi');
    if (!d.amount) missing.push('nominal');
    if (!d.date) missing.push('tanggal');
    if (!d.description) missing.push('deskripsi');

    if (d.clarifications.length > 0 || missing.length > 0) {
        const q = [...d.clarifications, ...missing].filter(Boolean);
        addMessage('assistant', 'Sebelum menyimpan, mohon lengkapi informasi berikut:\n- ' + q.join('\n- '));
        showingDraft.value = false;
        draft.value = null;
        return;
    }

    saving.value = true;

    try {
        const res = await fetch('/ai/transaction-draft/save', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                type: d.type,
                amount: d.amount,
                date: d.date,
                description: d.description,
                money_location: d.money_location,
                category: d.category,
                source_money_location: d.source_money_location,
                destination_money_location: d.destination_money_location,
            }),
        });

        const result = await res.json();

        if (!res.ok) {
            throw new Error(result.message ?? 'Gagal menyimpan draft');
        }

        addMessage('assistant', `✅ Draft transaksi berhasil disimpan:\n- Jenis: ${d.type}\n- Nominal: Rp${Number(d.amount).toLocaleString('id-ID')}\n- Tanggal: ${d.date}\n- Kategori: ${d.category ?? '-'}\n- Deskripsi: ${d.description}\n- Lokasi uang: ${d.money_location ?? '-'}\n\nTransaksi telah dicatat dalam sistem.`);
        showingDraft.value = false;
        draft.value = null;
    } catch (e: any) {
        addMessage('assistant', `❌ Gagal menyimpan draft: ${e.message}`);
    } finally {
        saving.value = false;
    }
};

const dismissDraft = () => {
    showingDraft.value = false;
    draft.value = null;
    addMessage('assistant', 'Draft dibatalkan. Anda dapat mencoba lagi dengan pesan lain.');
};

onMounted(() => {
    checkStatus();
    if (messages.value.length === 0) {
        addMessage('assistant', 'Halo! Saya asisten AI Finora. Saya dapat membantu mencatat pemasukan, pengeluaran, atau transfer uang. Coba ketik: "Saya gajian 7 juta masuk rekening gaji" atau "Beli makan siang 35 ribu pakai dompet".');
    }
});
</script>

<template>
    <div class="flex h-full flex-col gap-4">
        <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
                <div class="flex items-center gap-2">
                    <MessageCircle class="h-4 w-4" />
                    <CardTitle class="text-sm">Asisten AI Finora</CardTitle>
                </div>
                <Badge :variant="available === true ? 'default' : 'secondary'" size="sm">
                    {{ available === true ? 'Online' : available === false ? 'Offline' : 'Memeriksa...' }}
                </Badge>
            </CardHeader>
            <CardContent class="flex-1 min-h-[200px] overflow-y-auto space-y-3 p-3">
                <p v-if="statusMessage" class="text-xs text-neutral-500 dark:text-neutral-400 mb-2">
                    {{ statusMessage }}
                </p>
                <div v-if="messages.length === 0 && available !== false" class="text-xs text-neutral-400 text-center py-4">
                    <Clock class="mx-auto h-4 w-4 mb-1 opacity-50" />
                    Mulai percakapan di bawah...
                </div>
                <div
                    v-for="(msg, idx) in messages"
                    :key="idx"
                    class="max-w-[85%] break-words p-3 rounded-lg rounded-tr-none shadow-sm"
                    :class="[
                        msg.role === 'user'
                            ? 'ml-auto bg-primary text-primary-foreground rounded-tl-none'
                            : 'mr-auto bg-neutral-100 dark:bg-neutral-800 text-neutral-900 dark:text-neutral-100 rounded-tr-none',
                    ]"
                >
                    <div class="text-xs font-medium opacity-70 mb-1">
                        {{ msg.role === 'user' ? 'Anda' : 'AI' }} · {{ msg.time }}
                    </div>
                    <div class="text-sm whitespace-pre-wrap">{{ msg.content }}</div>
                </div>
                <div v-if="loading" class="flex items-center gap-2 text-xs text-neutral-500">
                    <RotateCw class="h-3 w-3 animate-spin" />
                    Mengetik...
                </div>
            </CardContent>
            <CardFooter class="flex flex-row gap-2 p-3">
                <Input
                    v-model="input"
                    placeholder="Ketik pesan... (contoh: beli makan siang 35 ribu)"
                    :disabled="loading || available === false"
                    @keyup.enter="sendMessage"
                />
                <Button
                    :disabled="loading || !input.trim() || available === false"
                    @click="sendMessage"
                    size="sm"
                >
                    <Mail class="h-4 w-4" />
                    Kirim
                </Button>
            </CardFooter>
        </Card>

        <Card v-if="showingDraft && draft" class="border-l-2 border-primary">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm flex items-center gap-1">
                    <CheckCircle2 class="h-4 w-4 text-primary" />
                    Draft Transaksi
                </CardTitle>
                <CardDescription class="text-xs mt-1">
                    Periksa sebelum disimpan. AI tidak menyimpan otomatis tanpa konfirmasi Anda.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-2 p-3">
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div><span class="font-medium text-neutral-500">Jenis:</span> {{ draft.type }}</div>
                    <div><span class="font-medium text-neutral-500">Nominal:</span> Rp{{ Number(draft.amount || 0).toLocaleString('id-ID') }}</div>
                    <div><span class="font-medium text-neutral-500">Tanggal:</span> {{ draft.date }}</div>
                    <div><span class="font-medium text-neutral-500">Kategori:</span> {{ draft.category ?? '-' }}</div>
                </div>
                <div>
                    <span class="font-medium text-neutral-500 block text-xs">Deskripsi:</span>
                    <div class="text-sm">{{ draft.description }}</div>
                </div>
                <div v-if="draft.type === 'transfer'">
                    <div>
                        <span class="font-medium text-neutral-500 block text-xs">Sumber:</span>
                        <div class="text-sm">{{ draft.source_money_location }}</div>
                    </div>
                    <div>
                        <span class="font-medium text-neutral-500 block text-xs">Tujuan:</span>
                        <div class="text-sm">{{ draft.destination_money_location }}</div>
                    </div>
                </div>
                <div v-if="draft.clarifications.length > 0" class="p-2 bg-yellow-50 rounded border border-yellow-200">
                    <span class="font-medium text-xs text-yellow-800">Perlu klarifikasi:</span>
                    <ul class="list-disc list-inside text-xs text-yellow-700 mt-1">
                        <li v-for="(c, i) in draft.clarifications" :key="i">{{ c }}</li>
                    </ul>
                </div>
            </CardContent>
            <CardFooter class="flex flex-row gap-2 p-3">
                <Button variant="outline" size="sm" @click="dismissDraft">
                    Batalkan
                </Button>
                <Button size="sm" @click="confirmDraft" :disabled="draft.clarifications.length > 0 || saving">
                    <Save class="h-4 w-4 mr-1" />
                    {{ saving ? 'Menyimpan...' : 'Konfirmasi' }}
                </Button>
            </CardFooter>
        </Card>
    </div>
</template>
