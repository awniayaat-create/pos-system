<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiPageHeader, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ settings: Object, recent: Array });
const { t } = useTrans();
const form = useForm({ ...props.settings, cloud_token: '', sms_secret: '' });
function save() {
    form.put(route('admin.messaging.settings.update'), { preserveScroll: true, onSuccess: () => form.reset('cloud_token', 'sms_secret') });
}
const testPhone = ref('');
const testResult = ref(null);
async function test() {
    testResult.value = (await axios.post(route('admin.messaging.settings.test'), { phone: testPhone.value })).data;
    if (testResult.value.link) window.open(testResult.value.link, '_blank', 'noopener');
}
const when = (iso) => new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'short', timeStyle: 'short' });
const kinds = { receipt: 'Receipt', debt: 'Debt reminder', installment: 'Installment', test: 'Test' };
const smsModes = { off: 'Off', fallback: 'When WhatsApp fails', always: 'Always by SMS' };
</script>

<template>
    <Head :title="t('WhatsApp')" />
    <AdminLayout :title="t('WhatsApp')">
        <UiPageHeader :title="t('WhatsApp')" :description="t('Digital receipts and debt reminders on WhatsApp.')" />
        <div class="grid gap-6 lg:grid-cols-[3fr_2fr]">
            <UiCard>
                <form class="space-y-5" @submit.prevent="save">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button type="button" class="rounded-card border p-4 text-start" :class="form.driver === 'link' ? 'border-primary ring-1 ring-primary' : 'border-line'" @click="form.driver = 'link'">
                            <p class="font-semibold">{{ t('Open WhatsApp on the device') }}</p>
                            <p class="mt-1 text-sm text-muted">{{ t('Free, nothing to set up. The message opens ready in WhatsApp and the person presses send.') }}</p>
                        </button>
                        <button type="button" class="rounded-card border p-4 text-start" :class="form.driver === 'cloud' ? 'border-primary ring-1 ring-primary' : 'border-line'" @click="form.driver = 'cloud'">
                            <p class="font-semibold">{{ t('Send automatically (Cloud API)') }}</p>
                            <p class="mt-1 text-sm text-muted">{{ t('From the shop\'s WhatsApp Business number through Meta. Needs a Meta business account; messages may cost.') }}</p>
                        </button>
                    </div>
                    <template v-if="form.driver === 'cloud'">
                        <UiInput v-model="form.cloud_phone_id" dir="ltr" :label="t('Phone number ID')" :error="form.errors.cloud_phone_id" :hint="t('From Meta: WhatsApp → API setup.')" />
                        <UiInput v-model="form.cloud_token" type="password" dir="ltr" autocomplete="off" :label="t('Access token')" :placeholder="settings.has_token ? '••••••••' : ''" :hint="settings.has_token ? t('Saved. Type a new one only to change it.') : t('A permanent token of a system user.')" />
                        <UiInput v-model="form.debt_template" dir="ltr" :label="t('Debt reminder template')" :error="form.errors.debt_template" :hint="t('An approved template with {{1}} name, {{2}} balance, {{3}} link. Without one, reminders only reach customers who wrote in the last 24 hours.')" />
                        <UiToggle v-model="form.auto_remind" :label="t('Remind customers who owe once a week, automatically')" />
                    </template>
                    <div>
                        <label class="ui-label">{{ t('Receipt message') }}</label>
                        <textarea v-model="form.receipt_text" rows="4" class="ui-field" />
                        <p class="mt-1 text-xs text-muted" dir="ltr">{shop} {number} {total} {link}</p>
                    </div>
                    <div>
                        <label class="ui-label">{{ t('Debt reminder message') }}</label>
                        <textarea v-model="form.debt_text" rows="5" class="ui-field" />
                        <p class="mt-1 text-xs text-muted" dir="ltr">{shop} {name} {balance} {link}</p>
                    </div>
                    <!-- SMS for customers without WhatsApp -->
                    <div class="space-y-4 rounded-card border border-line p-4" data-test="sms">
                        <div>
                            <p class="font-semibold">{{ t('Text messages (SMS)') }}</p>
                            <p class="mt-1 text-sm text-muted">{{ t('For customers without WhatsApp, through your SMS company.') }}</p>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <button v-for="m in ['off', 'fallback', 'always']" :key="m" type="button" class="rounded-control border px-3 py-2 text-sm" :class="form.sms_mode === m ? 'border-primary bg-primary/5 font-semibold text-primary' : 'border-line'" @click="form.sms_mode = m">{{ t(smsModes[m]) }}</button>
                        </div>
                        <template v-if="form.sms_mode !== 'off'">
                            <div class="grid gap-2 sm:grid-cols-2">
                                <button type="button" class="rounded-control border px-3 py-2 text-sm" :class="form.sms_driver === 'http' ? 'border-primary bg-primary/5 font-semibold text-primary' : 'border-line'" @click="form.sms_driver = 'http'">{{ t('Any SMS company (web API)') }}</button>
                                <button type="button" class="rounded-control border px-3 py-2 text-sm" :class="form.sms_driver === 'twilio' ? 'border-primary bg-primary/5 font-semibold text-primary' : 'border-line'" @click="form.sms_driver = 'twilio'">Twilio</button>
                            </div>
                            <template v-if="form.sms_driver === 'http'">
                                <div class="grid gap-3 sm:grid-cols-[1fr_8rem]">
                                    <UiInput v-model="form.sms_url" dir="ltr" :label="t('Address of the SMS company\'s API')" :error="form.errors.sms_url" placeholder="https://sms.example.iq/api/send" />
                                    <div>
                                        <label class="ui-label">{{ t('Method') }}</label>
                                        <select v-model="form.sms_method" class="ui-field" dir="ltr"><option>POST</option><option>GET</option></select>
                                    </div>
                                </div>
                                <div v-if="form.sms_method === 'POST'">
                                    <label class="ui-label">{{ t('Request body (JSON)') }}</label>
                                    <textarea v-model="form.sms_body" rows="3" class="ui-field font-mono text-xs" dir="ltr" placeholder='{"to":"{to}","message":"{message}"}' />
                                </div>
                                <p class="text-xs text-muted" dir="ltr">{to} {to_plus} {message} {from}</p>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <UiInput v-model="form.sms_auth_header" dir="ltr" :label="t('Key header (optional)')" placeholder="Authorization" :error="form.errors.sms_auth_header" />
                                    <UiInput v-model="form.sms_secret" type="password" dir="ltr" autocomplete="off" :label="t('Key')" :placeholder="settings.has_sms_secret ? '••••••••' : 'Bearer …'" />
                                </div>
                            </template>
                            <div v-else class="grid gap-3 sm:grid-cols-2">
                                <UiInput v-model="form.sms_account" dir="ltr" label="Account SID" :error="form.errors.sms_account" />
                                <UiInput v-model="form.sms_secret" type="password" dir="ltr" autocomplete="off" label="Auth token" :placeholder="settings.has_sms_secret ? '••••••••' : ''" />
                            </div>
                            <UiInput v-model="form.sms_from" dir="ltr" :label="t('Sender name or number')" placeholder="NUQTA" />
                        </template>
                    </div>
                    <div class="flex justify-end"><UiButton type="submit" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton></div>
                </form>
            </UiCard>
            <div class="space-y-6">
                <UiCard>
                    <h2 class="mb-3 font-semibold">{{ t('Try it') }}</h2>
                    <form class="flex gap-2" @submit.prevent="test">
                        <UiInput v-model="testPhone" type="tel" dir="ltr" placeholder="0770 000 0000" class="flex-1" />
                        <UiButton type="submit" variant="secondary" icon="send">{{ t('Send a test') }}</UiButton>
                    </form>
                    <p v-if="testResult" class="mt-2 text-sm" :class="testResult.ok ? 'text-success' : 'text-danger'">{{ testResult.ok ? t('Done') : testResult.error }}</p>
                </UiCard>
                <UiCard>
                    <h2 class="mb-3 font-semibold">{{ t('Latest messages') }}</h2>
                    <ul v-if="recent.length" class="divide-y divide-line text-sm">
                        <li v-for="(m, i) in recent" :key="i" class="flex items-center gap-2 py-2">
                            <span class="num flex-1" dir="ltr">{{ m.phone }}</span>
                            <span class="text-muted">{{ t(kinds[m.kind] ?? m.kind) }}<template v-if="m.channel === 'sms'"> · SMS</template></span>
                            <UiBadge :tone="m.status === 'failed' ? 'danger' : m.status === 'sent' ? 'success' : 'neutral'" :title="m.error">{{ m.status === 'failed' ? t('Failed') : m.status === 'sent' ? t('Sent') : t('Opened') }}</UiBadge>
                            <span class="num text-xs text-muted">{{ when(m.created_at) }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted">{{ t('No messages yet') }}</p>
                </UiCard>
            </div>
        </div>
    </AdminLayout>
</template>
