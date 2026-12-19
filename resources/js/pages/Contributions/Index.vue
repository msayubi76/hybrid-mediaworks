<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { formatCents } from '../../utils/money';

defineProps({
    contributions: { type: Array, required: true },
});
</script>

<template>
    <Head title="My contributions" />
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">My contributions</h1>

        <p v-if="contributions.length === 0" class="text-gray-600">You have no contributions yet.</p>

        <table v-else class="w-full overflow-hidden rounded border bg-white text-left text-sm">
            <thead class="bg-gray-100 text-gray-600">
                <tr>
                    <th class="px-4 py-2">Date</th>
                    <th class="px-4 py-2">Pool</th>
                    <th class="px-4 py-2 text-right">Amount</th>
                    <th class="px-4 py-2">Status</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="c in contributions" :key="c.reference" class="border-t">
                    <td class="px-4 py-2">
                        <Link :href="`/contributions/${c.reference}`" class="underline">{{ c.date }}</Link>
                    </td>
                    <td class="px-4 py-2">{{ c.pool_name }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ formatCents(c.amount_cents) }}</td>
                    <td class="px-4 py-2"><StatusBadge :status="c.status" /></td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
