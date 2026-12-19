<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <div class="min-h-screen">
        <nav class="border-b bg-white">
            <div class="mx-auto flex max-w-4xl items-center justify-between px-4 py-3">
                <Link href="/" class="font-semibold">TeamPool</Link>
                <div v-if="user" class="flex items-center gap-4 text-sm">
                    <Link href="/contributions" class="underline">My contributions</Link>
                    <span>{{ user.name }}</span>
                    <Link href="/logout" method="post" as="button" class="text-gray-600 underline">
                        Log out
                    </Link>
                </div>
            </div>
        </nav>
        <main class="mx-auto max-w-4xl px-4 py-8">
            <slot />
        </main>
    </div>
</template>
