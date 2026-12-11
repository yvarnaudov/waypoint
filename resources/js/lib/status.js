import { __ } from './i18n';

/**
 * Competition status -> how it is shown. Each status has its own hue (draft amber, open blue, live green, finished
 * purple), always as text on a 13% tint of the same colour, so none of them shouts. Colours are CSS variables so they
 * follow the light/dark theme; the light theme deepens them to 4.5:1 on their tint (app.css).
 * Server statuses: inactive (draft), active (registration open), started (live), finished.
 */
const tint = (color) => `color-mix(in oklab, ${color} 13%, transparent)`;
const edge = (color) => `color-mix(in oklab, ${color} 30%, transparent)`;
const meta = (key, label, color, icon) => ({ key, label, color, bg: tint(color), border: edge(color), icon });

const META = {
    started: meta('live', 'In Progress', 'var(--wp-green-bright)', 'radio'),
    active: meta('open', 'Registration Open', 'var(--wp-blue)', 'calendar'),
    finished: meta('done', 'Completed', 'var(--wp-purple)', 'circlecheck'),
    inactive: meta('draft', 'Draft', 'var(--wp-amber)', 'clock'),
};

export function statusMeta(status) {
    const meta = META[status] ?? META.finished;

    return { ...meta, label: __(meta.label) };
}

/** Podium colours: gold, silver, bronze. */
export const MEDALS = ['#fbbf24', '#c9d3dc', '#d98a4a'];
