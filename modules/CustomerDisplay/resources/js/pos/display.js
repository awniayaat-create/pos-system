import axios from 'axios';
import { displayState, paidState } from '../display-state';

/**
 * Sends the current order to the customer display: to a window on the same
 * computer through a BroadcastChannel (no server, works offline), and to
 * another device through the server when this register turned that on.
 */
export function startDisplay(pos, data, configId) {
    const channel = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel(`nuqta-display-${configId}`) : null;
    const remoteKey = `pos.display.remote.${configId}`;
    let last = '';
    let timer = null;
    let remoteTimer = null;
    let holdUntil = 0; // "thank you" stays a few seconds after a payment

    const send = (state) => {
        const json = JSON.stringify(state);
        if (json === last) return;
        last = json;
        channel?.postMessage(state);
        if (localStorage.getItem(remoteKey) === '1') {
            clearTimeout(remoteTimer);
            remoteTimer = setTimeout(() => axios.post(data.push_url, { state }).catch(() => {}), 600);
        }
    };
    const current = () => displayState(pos.current, pos.priced);

    pos.$subscribe(() => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (Date.now() < holdUntil && !pos.current?.lines.length) return;
            send(current());
        }, 120);
    }, { detached: true });
    // A new display window asks for the state.
    if (channel) channel.onmessage = (e) => e.data === 'hello' && channel.postMessage(JSON.parse(last || '{"status":"idle","lines":[]}'));

    return {
        paid(done) {
            holdUntil = Date.now() + 8000;
            send(paidState(done));
            setTimeout(() => send(current()), 8000);
        },
        remote: {
            get: () => localStorage.getItem(remoteKey) === '1',
            set: (on) => {
                localStorage.setItem(remoteKey, on ? '1' : '0');
                last = '';
                send(current());
            },
        },
    };
}
