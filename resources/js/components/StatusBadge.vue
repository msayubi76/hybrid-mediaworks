<script setup>
defineProps({
    status: { type: String, required: true },
});
</script>

<template>
    <span
        class="rounded px-2 py-0.5 text-xs font-medium"
        :class="status === 'paid' ? 'bg-green-100 text-green-800' : 'bg-gray-200 text-gray-700'"
    >
        {{ status }}
    </span>
</template>
