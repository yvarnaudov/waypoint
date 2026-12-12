<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import Icon from '../../../components/Icon.vue';
import PageHeader from '../../../components/PageHeader.vue';
import SearchField from '../../../components/SearchField.vue';
import MapPicker from '../../../components/MapPicker.vue';
import SelectField from '../../../components/SelectField.vue';
import SubmitButton from '../../../components/SubmitButton.vue';
import TextAreaField from '../../../components/TextAreaField.vue';
import TextField from '../../../components/TextField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { getJson } from '../../../lib/api';
import QrSheetModal from '../../../components/QrSheetModal.vue';
import { askConfirm } from '../../../lib/confirm';
import { toast } from '../../../lib/toast';
import { __, url } from '../../../lib/i18n';
import { fromLocalInput, toLocalInput } from '../../../lib/time';
import { statusMeta } from '../../../lib/status';
import Badge from '../../../components/Badge.vue';
import { useCurrentOrganizationName } from '../../../lib/tenancy';

const props = defineProps({
    competition: { type: Object, default: null },
    checkpoints: { type: Array, default: () => [] },
    competitors: { type: Array, default: () => [] },
    guest_join: { type: Object, default: null },
    statusTransitions: { type: Array, default: () => [] },
});

const editing = computed(() => props.competition !== null);
// Once a race has started its rules and course are frozen (the server enforces this too).
const showQr = ref(false);

// ---- guest join link ----
const guestLimit = ref(props.guest_join?.limit ?? 100);
const guestUpdate = (data) => router.put(url(`/administration/competitions/${props.competition.id}/guest-join`), data, { preserveScroll: true });
const saveGuestLimit = () => guestUpdate({ action: 'limit', guest_limit: Number(guestLimit.value) });
const guestAction = (action, confirmMessage) =>
    confirmMessage ? askConfirm({ title: confirmMessage, confirmLabel: __('Confirm'), run: () => guestUpdate({ action }) }) : guestUpdate({ action });
// Prints a poster with just the QR code: everything else on the page is hidden while printing (see app.css).
function printGuestCode() {
    document.body.classList.add('printing-guest');
    window.addEventListener('afterprint', () => document.body.classList.remove('printing-guest'), { once: true });
    window.print();
}
const copyGuestLink = async () => {
    try {
        await navigator.clipboard.writeText(props.guest_join.url);
        toast('ok', __('Link copied'));
    } catch {
        toast('err', __('Could not copy the link'));
    }
};
const locked = computed(() => ['started', 'finished'].includes(props.competition?.status));

let nextKey = 0;
const withKey = (cp) => ({ ...cp, _key: ++nextKey });

const form = useForm({
    name: props.competition?.name ?? '',
    description: props.competition?.description ?? '',
    date: toLocalInput(props.competition?.date),
    type: props.competition?.type ?? 'sequential',
    start_mode: props.competition?.start_mode ?? 'per_runner',
    time_limit_minutes: props.competition?.time_limit_minutes ?? '',
    location_visibility: props.competition?.location_visibility ?? 'never',
    location_penalty_percent: props.competition?.location_penalty_percent ?? 50,
    hint_penalty_percent: props.competition?.hint_penalty_percent ?? 50,
    geofence_meters: props.competition?.geofence_meters ?? '',
    registration_closes_at: toLocalInput(props.competition?.registration_closes_at),
    checkpoints: props.checkpoints.map(withKey),
});

// After a save the server sends fresh props; keep the form in step with them (new checkpoints get their ids).
watch(() => props.checkpoints, (fresh) => (form.checkpoints = fresh.map(withKey)));

form.transform((data) => ({
    ...data,
    date: fromLocalInput(data.date),
    registration_closes_at: fromLocalInput(data.registration_closes_at),
    time_limit_minutes: data.time_limit_minutes === '' ? null : Number(data.time_limit_minutes),
    location_penalty_percent: Number(data.location_penalty_percent),
    hint_penalty_percent: Number(data.hint_penalty_percent),
    geofence_meters: data.geofence_meters === '' || data.geofence_meters === null ? null : Number(data.geofence_meters),
    checkpoints: data.checkpoints.map(({ _key, ...cp }) => ({
        ...cp,
        id: cp.id ?? null,
        lat: Number(cp.lat),
        lon: Number(cp.lon),
        points: Number(cp.points ?? 10),
    })),
}));

const save = () => {
    if (editing.value) form.put(url(`/administration/competitions/${props.competition.id}`), { preserveScroll: true });
    else form.post(url('/administration/competitions'));
};

const typeOptions = computed(() => [
    { value: 'sequential', label: __('One by one (in order)') },
    { value: 'free_order', label: __('Any order') },
]);
const startOptions = computed(() => [
    { value: 'per_runner', label: __('Each runner starts their own clock') },
    { value: 'mass', label: __('Everyone starts together') },
]);
const visibilityOptions = computed(() => [
    { value: 'with_clue', label: __('Shown with the clue') },
    { value: 'on_request', label: __('Hidden until the runner pays points') },
    { value: 'never', label: __('Never shown') },
]);

// ---- checkpoints ----
const editingIndex = ref(null);
const draft = ref(null);

function addCheckpoint() {
    const last = form.checkpoints.at(-1);
    draft.value = withKey({ name: '', description: '', hint: '', lat: last?.lat ?? '', lon: last?.lon ?? '', points: 10 });
    editingIndex.value = -1;
}
function editCheckpoint(index) {
    draft.value = { ...form.checkpoints[index] };
    editingIndex.value = index;
}
function applyCheckpoint() {
    if (!draft.value.name || draft.value.lat === '' || draft.value.lon === '') return;
    if (editingIndex.value === -1) form.checkpoints.push(draft.value);
    else form.checkpoints[editingIndex.value] = draft.value;
    editingIndex.value = null;
}
function moveCheckpoint(index, by) {
    const target = index + by;
    if (target < 0 || target >= form.checkpoints.length) return;
    [form.checkpoints[index], form.checkpoints[target]] = [form.checkpoints[target], form.checkpoints[index]];
}
const request = ref(null);
function removeCheckpoint(index) {
    request.value = {
        title: __('Remove checkpoint ":name"?', { name: form.checkpoints[index].name }),
        confirmLabel: __('Remove'),
        danger: true,
        run: () => form.checkpoints.splice(index, 1),
    };
}
const point = computed({
    get: () => (draft.value && draft.value.lat !== '' && draft.value.lon !== '' ? { lat: draft.value.lat, lon: draft.value.lon } : null),
    set: (p) => { draft.value.lat = p.lat; draft.value.lon = p.lon; },
});
const otherPoints = computed(() => form.checkpoints
    .map((cp, i) => ({ ...cp, order: i + 1 }))
    .filter((_, i) => i !== editingIndex.value));

// ---- status ----
// Where the race can go next comes from the server (undoing a start is only offered while nobody has started a run).
const undoingStart = (status) => props.competition.status === 'started' && status === 'active';
const statusLabel = (status) => (undoingStart(status) ? __('Undo the start') : __(status));
const changeStatus = (status) =>
    askConfirm({
        title: undoingStart(status) ? __('Undo the start?') : __('Change status to :status?', { status: __(status) }),
        message: undoingStart(status)
            ? __('Nobody has started yet. The race goes back to open, and it can be started again later.')
            : { started: __('Runners will be able to start and scan checkpoints. The rules and course become locked.'), finished: __('The race will be closed and no more scans will be accepted.') }[status],
        confirmLabel: __('Confirm'),
        danger: status === 'finished',
        run: () => router.put(url(`/competitions/${props.competition.id}/status`), { status }, { preserveScroll: true }),
    });

// ---- competitors ----
const query = ref('');
const results = ref([]);
let searchTimer = null;
watch(query, (q) => {
    clearTimeout(searchTimer);
    if (q.trim().length < 2) return (results.value = []);
    searchTimer = setTimeout(async () => {
        try {
            const found = await getJson(url(`/administration/users/search?q=${encodeURIComponent(q.trim())}`));
            const taken = new Set(props.competitors.map((c) => c.id));
            results.value = found.filter((u) => !taken.has(u.id));
        } catch {
            results.value = [];
        }
    }, 250);
});
const addCompetitor = (user) => router.post(
    url(`/administration/competitions/${props.competition.id}/competitors`),
    { user_id: user.id },
    { preserveScroll: true, onSuccess: () => { query.value = ''; results.value = []; } },
);
const removeCompetitor = (c) => {
    request.value = {
        title: __('Remove :name from this competition?', { name: c.name }),
        confirmLabel: __('Remove'),
        danger: true,
        run: () => router.delete(url(`/administration/competitions/${props.competition.id}/competitors/${c.id}`), { preserveScroll: true }),
    };
};

const currentOrganization = useCurrentOrganizationName();
</script>

<template>
    <AppLayout :title="editing ? competition.name : __('New competition')">
        <PageHeader :title="editing ? competition.name : __('New competition')" :organization="editing ? competition.organization : currentOrganization" :back-href="url('/administration/competitions')" :back-label="__('Manage competitions')" />

        <p v-if="locked" class="wp-card p-3 text-sm text-muted">
            {{ __('This race has started. Its rules and course are locked; names, clues and dates can still be fixed.') }}
        </p>

        <section v-if="editing" class="flex flex-wrap items-center gap-2 wp-card p-4">
            <span class="flex items-center gap-2 text-sm text-muted">{{ __('Status') }}: <Badge v-bind="(({ label, color, bg, icon }) => ({ label, color, bg, icon }))(statusMeta(competition.status))" /></span>
            <!-- Each move is drawn in the colour of the status it leads to. -->
            <button
                v-for="status in statusTransitions"
                :key="status"
                class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-sm font-semibold transition-[filter] hover:brightness-95"
                :style="{ color: statusMeta(status).color, background: statusMeta(status).bg, borderColor: statusMeta(status).border }"
                @click="changeStatus(status)"
            >
                <Icon :name="statusMeta(status).icon" :size="14" />{{ statusLabel(status) }}
            </button>
            <Link v-if="['started', 'finished'].includes(competition.status)" :href="url(`/administration/competitions/${competition.id}/race-control`)" class="ml-auto text-sm wp-link">{{ __('Race control') }}</Link>
        </section>

        <form class="grid items-start gap-5 lg:grid-cols-2 lg:gap-6" @submit.prevent="save">
            <!-- Left on a desktop: what the race is and how it is run. -->
            <div class="flex flex-col gap-5 lg:gap-6">
            <section class="flex flex-col gap-4 wp-card p-4 lg:p-6">
                <h2 class="font-semibold">{{ __('General') }}</h2>
                <TextField required v-model="form.name" :label="__('Name')" :error="form.errors.name" />
                <TextAreaField v-model="form.description" :label="__('Description')" :error="form.errors.description" />
                <TextField required v-model="form.date" :label="__('Date and time')" type="datetime-local" :error="form.errors.date" />
                <TextField v-model="form.registration_closes_at" :label="__('Registration closes (optional)')" type="datetime-local" :error="form.errors.registration_closes_at" />
            </section>

            <section class="flex flex-col gap-4 wp-card p-4">
                <h2 class="font-semibold">{{ __('Rules') }}</h2>
                <SelectField v-model="form.type" :label="__('Type')" :options="typeOptions" :disabled="locked" :error="form.errors.type" />
                <SelectField v-model="form.start_mode" :label="__('Start')" :options="startOptions" :disabled="locked" :error="form.errors.start_mode" />
                <TextField v-model="form.time_limit_minutes" :label="__('Time limit in minutes (empty = none)')" type="number" :error="form.errors.time_limit_minutes" />
                <SelectField v-model="form.location_visibility" :label="__('Checkpoint locations')" :options="visibilityOptions" :disabled="locked" :error="form.errors.location_visibility" />
                <TextField
                    v-if="form.location_visibility === 'on_request'"
                    v-model="form.location_penalty_percent"
                    :label="__('Share of the checkpoint\'s points lost for showing its location (%)')"
                    type="number"
                    min="0"
                    max="100"
                    :error="form.errors.location_penalty_percent"
                />
                <TextField
                    v-model="form.hint_penalty_percent"
                    :label="__('Share of the checkpoint\'s points lost for showing its extra hint (%)')"
                    type="number"
                    min="0"
                    max="100"
                    :disabled="locked"
                    :error="form.errors.hint_penalty_percent"
                />
                <div>
                    <TextField
                        v-model="form.geofence_meters"
                        :label="__('Only accept scans within this many meters of the checkpoint (empty = no check)')"
                        type="number"
                        :disabled="locked"
                        :error="form.errors.geofence_meters"
                    />
                    <p class="mt-1.5 text-xs text-dim">
                        {{ __('Stops scanning from a photo of the QR code. Phone GPS is only good to about 5–50 m under trees, so use at least 30–50 m. Runners must allow location.') }}
                    </p>
                </div>
            </section>

            </div>

            <!-- Right on a desktop: the course, where it is, and who runs it. -->
            <div class="flex flex-col gap-5 lg:gap-6">
            <section class="flex flex-col gap-3 wp-card p-4 lg:p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="min-w-0 break-words font-semibold" style="overflow-wrap: break-word; min-width: 0">{{ __('Checkpoints') }} ({{ form.checkpoints.length }})</h2>
                    <div class="flex shrink-0 items-center gap-4">
                        <button v-if="editing" type="button" class="wp-link text-sm" @click="showQr = true">{{ __('QR codes') }}</button>
                        <button v-if="!locked" type="button" class="wp-btn wp-btn-primary wp-btn-compact" @click="addCheckpoint">
                            <Icon name="plus" :size="16" />{{ __('Add') }}
                        </button>
                    </div>
                </div>
                <p v-if="form.errors.checkpoints" class="text-sm text-danger">{{ form.errors.checkpoints }}</p>
                <p v-if="!form.checkpoints.length" class="text-sm text-muted">{{ __('No checkpoints yet.') }}</p>

                <ol class="flex flex-col gap-2">
                    <li v-for="(cp, index) in form.checkpoints" :key="cp._key" class="rounded-xl border border-line p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium"><span class="font-mono text-muted">{{ __('CP:n', { n: index + 1 }) }}</span> {{ cp.name }}</span>
                            <span class="text-sm text-muted">{{ cp.points }} {{ __('pts') }}</span>
                        </div>
                        <p v-if="cp.description" class="mt-1 text-sm text-muted">{{ cp.description }}</p>
                        <p v-if="cp.hint" class="mt-1 text-sm text-muted"><span class="font-semibold">{{ __('Extra hint') }}:</span> {{ cp.hint }}</p>
                        <p class="mt-1 text-xs text-muted">{{ cp.lat }}, {{ cp.lon }}</p>
                        <p
                            v-for="field in ['name', 'description', 'hint', 'lat', 'lon', 'points', 'id']"
                            :key="field"
                            class="text-sm text-danger"
                        >
                            {{ form.errors[`checkpoints.${index}.${field}`] }}
                        </p>
                        <div class="mt-2 flex flex-wrap gap-4 text-sm">
                            <button type="button" class="wp-link" @click="editCheckpoint(index)">{{ __('Edit') }}</button>
                            <template v-if="!locked">
                                <button type="button" class="wp-link disabled:opacity-30" :disabled="index === 0" @click="moveCheckpoint(index, -1)" :aria-label="__('Move up')"><Icon name="arrowup" :size="15" /></button>
                                <button type="button" class="wp-link disabled:opacity-30" :disabled="index === form.checkpoints.length - 1" @click="moveCheckpoint(index, 1)" :aria-label="__('Move down')"><Icon name="arrowup" :size="15" class="rotate-180" /></button>
                                <button type="button" class="wp-link wp-link-danger" @click="removeCheckpoint(index)">{{ __('Remove') }}</button>
                            </template>
                        </div>
                    </li>
                </ol>
            </section>

            <section v-if="form.checkpoints.length" class="hidden flex-col gap-3 wp-card p-6 lg:flex">
                <h2 class="font-semibold">{{ __('Course map') }}</h2>
                <MapPicker :others="form.checkpoints.map((c, i) => ({ ...c, order: i + 1 }))" readonly />
            </section>

        <section v-if="editing && guest_join" class="flex flex-col gap-3 wp-card p-4 lg:p-6">
            <h2 class="font-semibold">{{ __('Guest join') }}</h2>
            <p class="text-sm text-muted">
                {{ __('Show this QR code at the event. Kids scan it, choose a nickname and are registered for this race, without creating an account. Only people with the link can join.') }}
            </p>

            <template v-if="guest_join.enabled">
                <div class="flex flex-col items-start gap-4 sm:flex-row">
                    <img :src="guest_join.qr" :alt="__('Guest join QR code')" class="size-40 shrink-0 rounded-xl border border-line bg-paper p-1" />
                    <div class="flex min-w-0 flex-col gap-3">
                        <input :value="guest_join.url" readonly class="w-full rounded-xl border border-field-edge bg-field px-3 py-2 text-sm" @focus="$event.target.select()" />
                        <p class="text-sm text-muted">{{ __(':n of :max guests joined', { n: guest_join.count, max: guest_join.limit }) }}</p>
                        <div class="flex flex-wrap gap-4 text-sm">
                            <button type="button" class="wp-link" @click="copyGuestLink">{{ __('Copy link') }}</button>
                            <button type="button" class="wp-link" @click="printGuestCode">{{ __('Print') }}</button>
                            <button type="button" class="wp-link" @click="guestAction('regenerate', __('Create a new link? The old link and printed QR codes will stop working.'))">{{ __('New link') }}</button>
                            <button type="button" class="wp-link wp-link-danger" @click="guestAction('disable')">{{ __('Turn off') }}</button>
                        </div>
                    </div>
                </div>
                <form class="flex items-end gap-3" @submit.prevent="saveGuestLimit">
                    <div class="w-40"><TextField v-model="guestLimit" :label="__('Maximum guests')" type="number" min="1" max="1000" /></div>
                    <button type="submit" class="wp-btn wp-btn-ghost wp-btn-compact">{{ __('Save') }}</button>
                </form>
            </template>
            <button v-else type="button" class="wp-btn wp-btn-ghost wp-btn-compact w-fit" @click="guestAction('enable')">{{ __('Turn on guest join') }}</button>
        </section>

        <Teleport v-if="editing && guest_join?.enabled" to="body">
            <div class="guest-print">
                <p class="guest-print-name">{{ competition.name }}</p>
                <p class="guest-print-title">{{ __('Scan to join the race') }}</p>
                <img :src="guest_join.qr" :alt="__('Guest join QR code')" class="guest-print-qr" />
                <p class="guest-print-hint">{{ __('Choose a nickname, not your real name.') }}</p>
                <p class="guest-print-url">{{ guest_join.url }}</p>
            </div>
        </Teleport>

        <section v-if="editing" class="flex flex-col gap-3 wp-card p-4 lg:p-6">
            <h2 class="min-w-0 break-words font-semibold" style="overflow-wrap: break-word; min-width: 0">{{ __('Runners') }} ({{ competitors.length }})</h2>
            <SearchField v-model="query" :placeholder="__('Search a user to add...')" class="lg:w-full" />
            <ul v-if="results.length" class="rounded-xl border border-line">
                <li v-for="user in results" :key="user.id">
                    <button type="button" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left" @click="addCompetitor(user)">
                        <span>{{ user.name }} <span class="text-sm text-muted">{{ user.email }}</span></span>
                        <span class="text-accent-strong">+</span>
                    </button>
                </li>
            </ul>
            <ul class="flex flex-col gap-1">
                <li v-for="c in competitors" :key="c.id" class="flex items-center justify-between gap-2 rounded-lg px-1 py-1.5">
                    <span>{{ c.name }} <span v-if="c.has_run" class="text-xs text-accent-strong">{{ __('started') }}</span></span>
                    <button v-if="!c.has_run" type="button" class="wp-link wp-link-danger text-sm" @click="removeCompetitor(c)">{{ __('Remove') }}</button>
                </li>
            </ul>
        </section>
            </div>

            <!-- Always in reach, wherever you have scrolled to. -->
            <div class="sticky bottom-24 z-20 md:bottom-4 lg:col-span-2 lg:ml-auto lg:w-72">
                <SubmitButton :processing="form.processing">{{ editing ? __('Save changes') : __('Create competition') }}</SubmitButton>
            </div>
        </form>

        <!-- Checkpoint editor. Phone: a full-screen sheet so the map has room. Desktop: a dialog, form left and map right. -->
        <div
            v-if="editingIndex !== null"
            class="fixed inset-0 z-40 overflow-y-auto bg-page lg:flex lg:items-center lg:justify-center lg:bg-black/70 lg:p-8"
            @click.self="editingIndex = null"
        >
            <div class="mx-auto grid max-w-2xl gap-4 p-4 lg:max-w-5xl lg:grid-cols-2 lg:gap-x-8 lg:rounded-2xl lg:border lg:border-line lg:bg-page lg:p-8">
                <div class="flex items-center justify-between lg:col-span-2">
                    <h2 class="text-lg font-semibold">{{ editingIndex === -1 ? __('New checkpoint') : __('Edit checkpoint') }}</h2>
                    <button type="button" class="rounded-lg border border-line px-3 py-1.5 text-sm" @click="editingIndex = null">{{ __('Cancel') }}</button>
                </div>
                <TextField required v-model="draft.name" :label="__('Name')" />
                <TextAreaField v-model="draft.description" :label="__('Clue shown to runners')" />
                <div>
                    <TextAreaField v-model="draft.hint" :label="__('Extra hint (optional)')" />
                    <p class="mt-1.5 text-xs text-dim">{{ __('Runners see it only if they choose to, and lose points for it. Leave empty for no extra hint.') }}</p>
                </div>
                <TextField v-if="!locked" v-model="draft.points" :label="__('Points')" type="number" />
                <div class="lg:col-start-2 lg:row-span-5 lg:row-start-2">
                    <MapPicker v-model="point" :others="otherPoints" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <TextField required v-model="draft.lat" :label="__('Latitude')" type="number" />
                    <TextField required v-model="draft.lon" :label="__('Longitude')" type="number" />
                </div>
                <button
                    type="button"
                    class="wp-btn wp-btn-primary h-12 disabled:opacity-50"
                    :disabled="!draft.name || draft.lat === '' || draft.lon === ''"
                    @click="applyCheckpoint"
                >
                    {{ __('Done') }}
                </button>
            </div>
        </div>
        <ConfirmDialog :request="request" @close="request = null" />
        <QrSheetModal :competition="showQr ? competition : null" @close="showQr = false" />
    </AppLayout>
</template>

<style scoped>
h1, h2 { overflow-wrap: break-word; min-width: 0; }
</style>
