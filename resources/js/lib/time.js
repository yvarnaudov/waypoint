/** 3725 -> "1:02:05"; 125 -> "2:05". */
export function clock(totalSeconds) {
    const s = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const sec = String(s % 60).padStart(2, '0');

    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${m}:${sec}`;
}

const pad = (n) => String(n).padStart(2, '0');

/** ISO instant -> value for <input type="datetime-local"> in the viewer's own timezone. */
export function toLocalInput(iso) {
    if (!iso) return '';
    const d = new Date(iso);

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

/** <input type="datetime-local"> value (viewer's timezone) -> ISO instant with an explicit UTC offset, or null. */
export function fromLocalInput(value) {
    if (!value) return null;
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date.toISOString();
}
