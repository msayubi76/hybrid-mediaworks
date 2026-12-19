<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
</script>

<template>
    <Head title="Home" />
    <AppLayout>
        <h1 class="mb-4 text-2xl font-semibold">Welcome to TeamPool</h1>
        <Link href="/contributions" class="underline">See my contributions</Link>
    </AppLayout>
</template>
