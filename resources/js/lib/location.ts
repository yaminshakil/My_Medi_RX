export type Place = { latitude: number; longitude: number; accuracy: number };

const GOOD_ENOUGH = 40;
const LONGEST_WAIT = 20_000;

/** The most exact position the device finds within a few seconds. Rejects when it is not allowed or not found. */
export function findPlace(): Promise<Place> {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject(new Error("No location on this device."));

            return;
        }

        let best: Place | null = null;

        const finish = (error?: unknown) => {
            navigator.geolocation.clearWatch(watch);
            clearTimeout(timer);

            if (best) {
                resolve(best);
            } else {
                reject(error);
            }
        };

        // The first answer is often a rough guess from the network, so keep listening for a better one.
        const watch = navigator.geolocation.watchPosition(
            ({ coords }) => {
                if (!best || coords.accuracy < best.accuracy) {
                    best = {
                        latitude: coords.latitude,
                        longitude: coords.longitude,
                        accuracy: coords.accuracy,
                    };
                }

                if (coords.accuracy <= GOOD_ENOUGH) {
                    finish();
                }
            },
            finish,
            { enableHighAccuracy: true, maximumAge: 0, timeout: LONGEST_WAIT },
        );
        const timer = setTimeout(
            () => finish(new Error("The location was not found.")),
            LONGEST_WAIT,
        );
    });
}
