/**
 * The cashier screen's sounds, from what the store does: one place instead of
 * a beep in every button. Scans are told apart from taps on the grid, and the
 * order a payment closes does not play "remove".
 *
 * Returns the function that stops listening.
 */
export function wireSounds(pos, sound) {
    let paying = 0;
    let scanning = 0;
    return pos.$onAction(({ name, args, after, onError }) => {
        switch (name) {
            case 'scan':
                scanning++;
                after((line) => {
                    scanning--;
                    // A miss shows a toast, which plays the error sound itself.
                    if (line && line !== 'sold_out') sound.play('scan');
                });
                onError(() => scanning--);
                break;
            case 'addProduct':
            case 'addCombo':
                after((line) => line && !scanning && sound.play('add'));
                break;
            case 'removeLine':
                sound.play('remove');
                break;
            case 'discardOrder':
                if (!paying && pos.orders.find((o) => o.uid === (args[0] ?? pos.currentUid))?.lines.length) sound.play('remove');
                break;
            case 'pay':
                paying++;
                after((done) => {
                    paying--;
                    if (done) sound.play('paid');
                });
                onError(() => {
                    paying--;
                    sound.play('error');
                });
                break;
            case 'receivePayment':
                after((ok) => ok !== false && sound.play('paid'));
                break;
            case 'openSession':
                after(() => sound.play('drawer'));
                break;
        }
    });
}
