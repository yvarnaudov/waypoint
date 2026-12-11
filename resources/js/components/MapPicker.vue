<script setup>
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { __ } from '../lib/i18n';

const props = defineProps({
    /** The point being placed: { lat, lon } or null. Tapping the map sets it. */
    modelValue: { type: Object, default: null },
    /** Other checkpoints, shown as numbered dots for orientation: [{ lat, lon, order }] */
    others: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const el = ref(null);
const locating = ref(false);
const locateError = ref(null);

// Bulgaria, until there is something better to centre on.
const DEFAULT_VIEW = { center: [42.7339, 25.4858], zoom: 7 };

let map = null;
let marker = null;
let othersLayer = null;

const round = (n) => Math.round(n * 1e6) / 1e6;
const valid = (p) => p && Number.isFinite(Number(p.lat)) && Number.isFinite(Number(p.lon));

const tok = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

function pin(point) {
    const latlng = [Number(point.lat), Number(point.lon)];

    if (marker) marker.setLatLng(latlng);
    else marker = L.circleMarker(latlng, { radius: 11, color: tok('--wp-green'), fillColor: tok('--wp-green-bright'), fillOpacity: 0.9, weight: 3 }).addTo(map);

    return latlng;
}

function drawOthers() {
    othersLayer.clearLayers();
    props.others.filter(valid).forEach((o) => {
        L.marker([Number(o.lat), Number(o.lon)], {
            interactive: false,
            icon: L.divIcon({
                className: '',
                iconSize: [24, 24],
                html: `<div style="width:24px;height:24px;border-radius:12px;background:${tok('--wp-surface')};border:2px solid ${tok('--wp-muted')};color:${tok('--wp-text')};font:600 11px/20px sans-serif;text-align:center">${Number(o.order) || ''}</div>`,
            }),
        }).addTo(othersLayer);
    });
}

onMounted(() => {
    map = L.map(el.value, { center: DEFAULT_VIEW.center, zoom: DEFAULT_VIEW.zoom });
    // Map tiles: OpenStreetMap's own servers by default. Set VITE_MAP_TILE_URL (and VITE_MAP_TILE_ATTRIBUTION) to use
    // another provider; OSM's tile usage policy does not allow heavy use of its servers.
    L.tileLayer(import.meta.env.VITE_MAP_TILE_URL || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution:
            import.meta.env.VITE_MAP_TILE_ATTRIBUTION ||
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    othersLayer = L.layerGroup().addTo(map);
    drawOthers();

    if (valid(props.modelValue)) {
        map.setView(pin(props.modelValue), 17);
    } else if (props.others.some(valid)) {
        map.fitBounds(L.latLngBounds(props.others.filter(valid).map((o) => [Number(o.lat), Number(o.lon)])), { maxZoom: 16, padding: [30, 30] });
    }

    if (!props.readonly) {
        map.on('click', (e) => emit('update:modelValue', { lat: round(e.latlng.lat), lon: round(e.latlng.lng) }));
    }
});

onBeforeUnmount(() => map?.remove());

watch(() => props.modelValue, (point) => {
    if (map && valid(point)) pin(point);
}, { deep: true });
watch(() => props.others, () => map && drawOthers(), { deep: true });

// A read-only overview keeps the whole course in view as checkpoints are added or removed.
watch(() => props.others.length, () => {
    if (props.readonly && map && props.others.some(valid)) {
        map.fitBounds(L.latLngBounds(props.others.filter(valid).map((o) => [Number(o.lat), Number(o.lon)])), { maxZoom: 16, padding: [30, 30] });
    }
});

function locate() {
    locateError.value = null;
    if (!navigator.geolocation) return (locateError.value = __('Location is not available on this device.'));

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            locating.value = false;
            const point = { lat: round(coords.latitude), lon: round(coords.longitude) };
            emit('update:modelValue', point);
            map.setView(pin(point), 18);
        },
        () => {
            locating.value = false;
            locateError.value = __('Could not get your location. Allow location access and try again.');
        },
        { enableHighAccuracy: true, timeout: 15000 },
    );
}
</script>

<template>
    <div>
        <div ref="el" class="isolate h-72 w-full overflow-hidden rounded-xl border border-line sm:h-96 lg:h-[26rem]" />
        <div v-if="!readonly" class="mt-2 flex items-center justify-between gap-3 text-sm">
            <span class="text-muted">{{ __('Tap the map to place the checkpoint.') }}</span>
            <button type="button" class="rounded-lg border border-line px-3 py-1.5" :disabled="locating" @click="locate">
                {{ locating ? __('Locating…') : __('Use my location') }}
            </button>
        </div>
        <p v-if="locateError" class="mt-1 text-sm text-danger">{{ locateError }}</p>
    </div>
</template>
