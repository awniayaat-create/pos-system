<script setup>
import { computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiIcon, UiInput, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** Photos: small copies on the site, originals and a locked database copy in the owner's Google Drive, Cloudflare in front. */
const props = defineProps({ configured: Boolean, connected: Boolean, problem: String, account: Object, clientId: String, cdn: String, callback: String, counts: Object, backup: Object });
const { t } = useTrans();
const client = useForm({ client_id: props.clientId ?? '', client_secret: '' });
const cdn = useForm({ cdn: props.cdn ?? '' });
const lock = useForm({ password: '', password_confirmation: '' });
const gb = (n) => `${(n / 1024 ** 3).toFixed(1)} GB`;
const full = computed(() => (props.account?.limit ? Math.min(100, Math.round((props.account.used / props.account.limit) * 100)) : 0));
const connect = () => router.post(route('admin.photos.connect'));
const disconnect = () => confirm(t('Disconnect Google Drive?')) && router.delete(route('admin.photos.disconnect'));
const saveLock = () => lock.put(route('admin.photos.backup'), { preserveScroll: true, onSuccess: () => lock.reset() });
</script>

<template>
    <Head :title="t('Product photos')" />
    <AdminLayout :title="t('Product photos')">
        <UiPageHeader :title="t('Product photos')" :description="t('Every photo is made small on the site, so menus open fast. The originals can be kept in your Google Drive, and Cloudflare can deliver the photos.')" />

        <div class="grid gap-4 lg:grid-cols-2">
            <UiCard>
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-semibold"><UiIcon name="cloud-upload" /> {{ t('Google Drive: the archive') }}</h2>
                    <UiBadge :tone="connected ? 'success' : 'neutral'">{{ connected ? t('Connected') : t('Not connected') }}</UiBadge>
                </div>
                <p v-if="problem" class="mb-4 rounded-control bg-danger/10 px-4 py-3 text-sm text-danger">{{ t('Google ended the permission. Photos on the site are fine; connect again to go on with the archive.') }}</p>
                <template v-if="connected">
                    <p v-if="account" class="text-sm"><span dir="ltr">{{ account.email }}</span> · <span class="num" dir="ltr">{{ gb(account.used) }} / {{ gb(account.limit) }}</span></p>
                    <div v-if="account" class="mt-2 h-2 overflow-hidden rounded-full bg-ink/10"><div class="h-full bg-primary" :style="{ width: `${full}%` }" /></div>
                    <p class="mt-4 text-sm text-muted">{{ t('Sent') }} <span class="num">{{ counts.sent }}</span> · {{ t('Waiting') }} <span class="num">{{ counts.waiting }}</span><template v-if="counts.stuck"> · {{ t('Failed') }} <span class="num text-danger">{{ counts.stuck }}</span></template></p>
                    <div class="mt-4 flex gap-2">
                        <UiButton icon="cloud-upload" @click="router.post(route('admin.photos.send'))">{{ t('Send all photos now') }}</UiButton>
                        <UiButton variant="ghost" @click="disconnect">{{ t('Disconnect') }}</UiButton>
                    </div>
                </template>
                <template v-else>
                    <ol class="mb-4 list-decimal space-y-1.5 ps-5 text-sm">
                        <li>{{ t('Make a project in Google Cloud with the same account.') }} <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="text-primary">Google Cloud</a></li>
                        <li>{{ t('Turn on the Google Drive API.') }} <a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener" class="text-primary">Drive API</a></li>
                        <li>{{ t('On the consent screen pick “External”, then press “Publish app” (left in Testing, the connection ends every 7 days).') }} <a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener" class="text-primary">Google Auth</a></li>
                        <li>{{ t('Make a client of the kind “Web application” with this redirect address:') }} <code class="block select-all break-all rounded-control bg-ink/5 px-3 py-2 text-start" dir="ltr">{{ callback }}</code></li>
                        <li>{{ t('Paste its ID and secret here, then connect.') }}</li>
                    </ol>
                    <form class="space-y-3" @submit.prevent="client.post(route('admin.photos.configure'), { preserveScroll: true, onSuccess: () => client.reset('client_secret') })">
                        <UiInput v-model="client.client_id" label="Client ID" dir="ltr" :error="client.errors.client_id" autocomplete="off" required />
                        <UiInput v-model="client.client_secret" type="password" label="Client secret" dir="ltr" :hint="configured ? t('Saved. Leave empty to keep it.') : ''" :error="client.errors.client_secret" autocomplete="off" :required="!configured" />
                        <div class="flex gap-2">
                            <UiButton type="submit" variant="secondary" icon="save" :loading="client.processing">{{ t('Save') }}</UiButton>
                            <UiButton v-if="configured" type="button" icon="plug" data-test="connect" @click="connect">{{ t('Connect Google Drive') }}</UiButton>
                        </div>
                    </form>
                    <p class="mt-3 text-sm text-muted">{{ t('The system sees only the files it puts there itself, nothing else in your Drive.') }}</p>
                </template>
            </UiCard>

            <div class="space-y-4">
                <UiCard>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2 class="flex items-center gap-2 font-semibold"><UiIcon name="sparkles" /> {{ t('Cloudflare: delivery') }}</h2>
                        <UiBadge :tone="props.cdn ? 'success' : 'neutral'">{{ props.cdn ? t('In use') : t('Not used') }}</UiBadge>
                    </div>
                    <p class="mb-3 text-sm text-muted">{{ t('Needs a domain of your own. Point a name of it (such as img.example.com) at this server through Cloudflare, then write it here. It is tried before it is used.') }}</p>
                    <form class="flex items-end gap-2" @submit.prevent="cdn.put(route('admin.photos.cdn'), { preserveScroll: true })">
                        <UiInput v-model="cdn.cdn" class="flex-1" dir="ltr" placeholder="https://img.example.com" :label="t('Address')" :error="cdn.errors.cdn" />
                        <UiButton type="submit" variant="secondary" :loading="cdn.processing">{{ t('Save') }}</UiButton>
                    </form>
                </UiCard>

                <UiCard>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <h2 class="flex items-center gap-2 font-semibold"><UiIcon name="lock" /> {{ t('Nightly copy of the database') }}</h2>
                        <UiBadge :tone="backup.failed ? 'danger' : backup.on ? 'success' : 'neutral'">{{ backup.failed ? t('Failed') : backup.on ? t('On') : t('Off') }}</UiBadge>
                    </div>
                    <p class="mb-3 text-sm text-muted">{{ t('A copy goes to your Google Drive every night, locked with this password, and the last 14 stay. Keep the password somewhere safe: without it nobody can open the copy, not even us.') }}</p>
                    <p v-if="backup.last" class="mb-3 text-sm">{{ t('Last copy') }}: <span class="num">{{ backup.last.slice(0, 16).replace('T', ' ') }}</span></p>
                    <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveLock">
                        <UiInput v-model="lock.password" type="password" :label="t('Password of the copy')" :error="lock.errors.password" autocomplete="new-password" minlength="10" required />
                        <UiInput v-model="lock.password_confirmation" type="password" :label="t('The password again')" autocomplete="new-password" required />
                        <UiButton type="submit" variant="secondary" icon="save" class="sm:col-span-2" :loading="lock.processing">{{ backup.on ? t('Change the password') : t('Turn it on') }}</UiButton>
                    </form>
                </UiCard>
            </div>
        </div>
    </AdminLayout>
</template>
