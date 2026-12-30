<script setup>
import { Head } from '@inertiajs/vue3';
import { useTrans } from '@/Composables/useTrans';

/** Who took the sample photos: their licences ask for a credit people can reach. */
defineProps({ photos: Array });
const { t } = useTrans();
</script>

<template>
    <Head :title="t('Photo credits')" />
    <main class="mx-auto min-h-screen max-w-3xl bg-bg px-4 py-8">
        <h1 class="text-xl font-semibold">{{ t('Photo credits') }}</h1>
        <p class="mt-1 text-sm text-muted">{{ t('Sample photos from Wikimedia Commons, cropped and resized.') }}</p>
        <ul class="mt-5 divide-y divide-line rounded-card border border-line bg-surface">
            <li v-for="p in photos" :key="p.file" class="flex items-center gap-3 p-3 text-sm">
                <img :src="p.url" alt="" loading="lazy" class="h-14 w-14 shrink-0 rounded-control object-cover" />
                <div class="min-w-0" dir="ltr">
                    <a :href="p.page" class="block truncate font-medium text-primary" target="_blank" rel="noopener">{{ p.title }}</a>
                    <p class="truncate text-muted">{{ p.by }} · <a v-if="p.license_url" :href="p.license_url" target="_blank" rel="noopener">{{ p.license }}</a><span v-else>{{ p.license }}</span></p>
                </div>
            </li>
        </ul>
    </main>
</template>
