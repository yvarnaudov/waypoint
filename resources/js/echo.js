import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { api } from './lib/api';

window.Pusher = Pusher;

// Without a Reverb key (e.g. realtime not configured) the app still works: pages fall back to polling.
if (import.meta.env.VITE_REVERB_APP_KEY) {
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        // Behind nginx, Reverb lives under a path prefix (e.g. /ws) on the site's own host and port.
        wsPath: import.meta.env.VITE_REVERB_PATH ?? '',
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        // Private channels authorize through our fetch helper so the CSRF token (XSRF cookie) is always fresh,
        // even after sign-out and sign-in without a full page reload.
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                api('POST', '/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
                    .then((data) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        }),
    });
}
