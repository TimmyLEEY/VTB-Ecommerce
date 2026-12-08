/*
|--------------------------------------------------------------------------
| VTB Server-Controlled Reservation Clock
|--------------------------------------------------------------------------
*/

export function createReservationClock(
    initialSeconds,
    onTick,
    onExpire = () => {}
) {

    let deadline = 0;

    let timer = null;

    let expired = false;

    let destroyed = false;

    function normalizeSeconds(value) {

        const seconds = Number(value);

        return Number.isFinite(seconds)
            ? Math.max(0, Math.floor(seconds))
            : 0;
    }

    function remaining() {

        return Math.max(

            0,

            Math.ceil(
                (deadline - performance.now()) / 1000
            )

        );
    }

    function format(seconds) {

        const hours = Math.floor(seconds / 3600);

        const minutes = Math.floor(
            (seconds % 3600) / 60
        );

        const remainder = seconds % 60;

        const mm = String(minutes).padStart(2, '0');

        const ss = String(remainder).padStart(2, '0');

        if (hours > 0) {

            return `${String(hours).padStart(2, '0')}:${mm}:${ss}`;
        }

        return `${mm}:${ss}`;
    }

    function tick() {

        if (destroyed) {
            return;
        }

        const seconds = remaining();

        onTick(seconds, format(seconds));

        if (seconds <= 0) {

            clearInterval(timer);

            timer = null;

            if (!expired) {

                expired = true;

                onExpire();
            }
        }
    }

    function sync(serverRemainingSeconds) {

        if (destroyed) {
            return;
        }

        clearInterval(timer);

        timer = null;

        const seconds = normalizeSeconds(
            serverRemainingSeconds
        );

        deadline = performance.now()
            + seconds * 1000;

        if (seconds > 0) {
            expired = false;
        }

        tick();

        if (seconds > 0) {

            timer = setInterval(tick, 250);
        }
    }

    function destroy() {

        destroyed = true;

        clearInterval(timer);

        timer = null;
    }

    sync(initialSeconds);

    return {

        sync,

        remaining,

        destroy,

    };
}