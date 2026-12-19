<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { formatCents } from '../../utils/money';

defineProps({
    contribution: { type: Object, required: true },
});
</script>

<template>
    <Head title="Contribution" />
    <AppLayout>
        <Link href="/contributions" class="text-sm text-gray-600 underline">&larr; My contributions</Link>

        <div class="mt-4 rounded border bg-white p-6">
            <h1 class="mb-4 text-xl font-semibold">{{ contribution.pool_name }}</h1>
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-gray-600">Amount</dt>
                <dd class="tabular-nums">{{ formatCents(contribution.amount_cents) }}</dd>
                <dt class="text-gray-600">Date</dt>
                <dd>{{ contribution.date }}</dd>
                <dt class="text-gray-600">Status</dt>
                <dd><StatusBadge :status="contribution.status" /></dd>
            </dl>
        </div>
    </AppLayout>
</template>
