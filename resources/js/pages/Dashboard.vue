<script setup lang="ts">
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { dashboard } from '@/routes';
import AIChatPanel from '@/components/AIChatPanel.vue';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DollarSign,
    Plus,
    Minus,
    Activity,
    Banknote,
    Wallet,
} from '@lucide/vue';
import { defineOptions } from 'vue';

const page = usePage();
const dashboardData = computed(() => page.props.dashboard as {
    total_money: number;
    monthly_income: number;
    monthly_expense: number;
    difference: number;
    money_locations: Array<{
        id: number;
        name: string;
        type: string | null;
        initial_balance: number | null;
        current_balance: number | null;
    }>;
    recent_transactions: Array<{ type: string; amount: number; transaction_date: string; description: string }>;
} | null);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <!-- Ringkasan Keuangan -->
        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm">Total Uang</CardTitle>
                        <CardDescription class="text-xs">Seluruh money location</CardDescription>
                    </div>
                    <Wallet class="h-4 w-4 text-neutral-400" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold">
                        Rp{{ dashboardData?.total_money?.toLocaleString('id-ID') ?? '0' }}
                    </div>
                </CardContent>
                <CardFooter class="flex items-center gap-2">
                    <span class="text-xs text-neutral-500">
                        {{ dashboardData?.money_locations?.length ?? 0 }} lokasi
                    </span>
                    <span class="text-xs font-medium"
                        :class="(dashboardData?.money_locations?.reduce((acc: number, l: any) => acc + (l.current_balance || 0), 0) || 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                        Saldo: Rp{{ (dashboardData?.money_locations?.reduce((acc: number, l: any) => acc + (l.current_balance || 0), 0) || 0).toLocaleString('id-ID') }}
                    </span>
                </CardFooter>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm">Pemasukan Bulan Ini</CardTitle>
                        <CardDescription class="text-xs">IDR · Asia/Jakarta</CardDescription>
                    </div>
                    <Plus class="h-4 w-4 text-emerald-500" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                        +Rp{{ dashboardData?.monthly_income?.toLocaleString('id-ID') ?? '0' }}
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm">Pengeluaran Bulan Ini</CardTitle>
                        <CardDescription class="text-xs">IDR · Asia/Jakarta</CardDescription>
                    </div>
                    <Minus class="h-4 w-4 text-rose-500" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold text-rose-600 dark:text-rose-400">
                        -Rp{{ dashboardData?.monthly_expense?.toLocaleString('id-ID') ?? '0' }}
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Saldo & AI Chat -->
        <div class="grid auto-rows-min gap-4 md:grid-cols-3 lg:grid-cols-4">
            <Card class="lg:col-span-3">
                <CardHeader class="flex flex-row items-center justify-between pb-2">
                    <div>
                        <CardTitle class="text-sm">Selisih Pemasukan vs Pengeluaran</CardTitle>
                        <CardDescription class="text-xs">Bulan berjalan</CardDescription>
                    </div>
                    <Activity class="h-4 w-4" />
                </CardHeader>
                <CardContent>
                    <div class="text-2xl font-bold"
                        :class="(dashboardData?.difference ?? 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                        {{
                            (dashboardData?.difference ?? 0) >= 0 ? '+' : ''
                        }}
                        Rp{{ Math.abs(dashboardData?.difference ?? 0).toLocaleString('id-ID') }}
                    </div>
                </CardContent>
            </Card>

            <!-- AI Chat Panel -->
            <Card class="lg:col-span-1">
                <CardHeader class="pb-2">
                    <CardTitle class="text-sm flex items-center gap-1">
                        <DollarSign class="h-4 w-4" />
                        AI Catat Transaksi
                    </CardTitle>
                    <CardDescription class="text-xs mt-1">
                        Input via percakapan atau foto struk.
                    </CardDescription>
                </CardHeader>
                <CardContent class="p-0">
                    <AIChatPanel class="h-full" />
                </CardContent>
            </Card>
        </div>

        <!-- Transaksi Terbaru -->
        <div class="md:min-h-[300px] flex-1 rounded-xl border border-sidebar-border/70 dark:border-sidebar-border flex flex-col">
            <div class="p-4 border-b border-sidebar-border/70">
                <h3 class="text-sm font-semibold">Transaksi Terbaru</h3>
            </div>
            <div class="flex-1 overflow-y-auto p-4">
                <div v-if="!dashboardData?.recent_transactions?.length" class="text-center py-8 text-neutral-500">
                    <Banknote class="mx-auto h-8 w-8 mb-2 opacity-50" />
                    <p class="text-sm">Belum ada transaksi.</p>
                    <p class="text-xs mt-1">Coba catat melalui AI chat di sebelah kanan, atau tambahkan transaksi secara manual.</p>
                </div>
                <table v-else class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500">
                            <th class="pb-2">Tanggal</th>
                            <th class="pb-2">Deskripsi</th>
                            <th class="pb-2 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200/50 dark:divide-neutral-800/50">
                        <tr v-for="(t, i) in dashboardData.recent_transactions" :key="i">
                            <td class="py-2">{{ t.transaction_date }}</td>
                            <td class="py-2">{{ t.description }}</td>
                            <td class="py-2 text-right font-medium"
                                :class="t.type === 'income' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                {{
                                    t.type === 'income' ? '+' : t.type === 'expense' ? '-' : '↔'
                                }}
                                Rp{{ t.amount.toLocaleString('id-ID') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
