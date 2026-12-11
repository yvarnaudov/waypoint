import { setZXingModuleOverrides } from 'vue-qrcode-reader';
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';

/*
 * The QR decoder is a WebAssembly module. By default the library downloads it from a public CDN the first time the
 * camera opens, which would (a) fail with no signal, exactly when a runner needs it, and (b) send every kid's phone
 * to a third party. Serve our own copy instead; the service worker precaches it, so the scanner works offline.
 */
setZXingModuleOverrides({
    locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path),
});
