const HEALTH_CHECK_INTERVAL = 5000;
const HEALTH_CHECK_TIMEOUT = 3000;

let serverConnected = null;

export function isServerConnected() {
    return serverConnected === true;
}

export function monitorServerConnection(onChange) {
    let active = true;
    let checking = false;

    function report(connected) {
        if (serverConnected === connected) {
            return;
        }
        serverConnected = connected;
        onChange(connected);
    }

    async function check() {
        if (!active || checking) {
            return;
        }

        checking = true;
        let connected = false;
        const controller = new AbortController();
        const timeout = window.setTimeout(function () {
            controller.abort();
        }, HEALTH_CHECK_TIMEOUT);
        try {
            const response = await fetch('/up', {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: controller.signal
            });
            connected = response.ok;
        } catch {
            connected = false;
        } finally {
            window.clearTimeout(timeout);
        }

        checking = false;
        if (active) {
            report(connected);
        }
    }

    const handleOffline = function () {
        check();
    };
    const handleOnline = function () {
        check();
    };

    window.addEventListener('offline', handleOffline);
    window.addEventListener('online', handleOnline);
    const interval = window.setInterval(check, HEALTH_CHECK_INTERVAL);
    check();

    return function stopMonitoring() {
        active = false;
        window.clearInterval(interval);
        window.removeEventListener('offline', handleOffline);
        window.removeEventListener('online', handleOnline);
    };
}
