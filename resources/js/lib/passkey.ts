import axios from "axios";

type Challenge = {
    challenge: string;
    site: { id: string; name: string };
    user: { id: string; name: string } | null;
    algorithms: number[];
    credentials: string[];
};

/** What the server needs to check that the fingerprint or face was right. */
export type DeviceAnswer = {
    credential_id: string;
    client_data: string;
    authenticator_data: string;
    signature: string;
};

const TIME_LIMIT = 120_000;
const RECORDS_LOCK = "/patient/security";
const SIGN_IN_DEVICES = "/admin/settings/devices";

function toBytes(value: string): Uint8Array<ArrayBuffer> {
    const text = atob(value.replace(/-/g, "+").replace(/_/g, "/"));

    return Uint8Array.from(text, (letter) => letter.charCodeAt(0));
}

function toText(value: ArrayBuffer): string {
    let text = "";

    new Uint8Array(value).forEach((byte) => {
        text += String.fromCharCode(byte);
    });

    return btoa(text)
        .replace(/\+/g, "-")
        .replace(/\//g, "_")
        .replace(/=+$/, "");
}

async function challenge(path: string): Promise<Challenge> {
    return (await axios.post<Challenge>(path)).data;
}

/** Whether this phone or computer has a fingerprint, face or PIN check a web page may use. */
export async function hasDeviceLock(): Promise<boolean> {
    return (
        typeof window.PublicKeyCredential === "function" &&
        (await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable())
    );
}

/** The person closed or let the fingerprint window run out. */
export function wasCancelled(error: unknown): boolean {
    return error instanceof DOMException && error.name === "NotAllowedError";
}

/** Registers this device; the fingerprint itself never leaves it. */
export async function addDevice(
    password: string,
    deviceName: string,
    area: "records-lock" | "sign-in" = "records-lock",
): Promise<void> {
    const base = area === "sign-in" ? SIGN_IN_DEVICES : RECORDS_LOCK;
    const {
        challenge: value,
        site,
        user,
        algorithms,
        credentials,
    } = await challenge(`${base}/challenge`);

    if (!user) {
        throw new Error("Not signed in.");
    }

    const credential = (await navigator.credentials.create({
        publicKey: {
            challenge: toBytes(value),
            rp: site,
            user: {
                id: new TextEncoder().encode(user.id),
                name: user.name,
                displayName: user.name,
            },
            pubKeyCredParams: algorithms.map((alg) => ({
                type: "public-key",
                alg,
            })),
            excludeCredentials: credentials.map((id) => ({
                type: "public-key",
                id: toBytes(id),
            })),
            authenticatorSelection: {
                authenticatorAttachment: "platform",
                userVerification: "required",
                // Lets the device offer itself on the login page, before anyone has typed an email.
                residentKey: "required",
            },
            timeout: TIME_LIMIT,
        },
    })) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAttestationResponse;

    await axios.post(area === "sign-in" ? base : `${base}/devices`, {
        password,
        device_name: deviceName,
        credential_id: credential.id,
        public_key: toText(response.getPublicKey()!),
        client_data: toText(response.clientDataJSON),
        authenticator_data: toText(response.getAuthenticatorData()),
    });
}

/** Asks for the fingerprint or face and returns the signed answer. */
async function answer(challengePath: string): Promise<DeviceAnswer> {
    const {
        challenge: value,
        site,
        credentials,
    } = await challenge(challengePath);
    const credential = (await navigator.credentials.get({
        publicKey: {
            challenge: toBytes(value),
            rpId: site.id,
            allowCredentials: credentials.map((id) => ({
                type: "public-key",
                id: toBytes(id),
                transports: ["internal"],
            })),
            userVerification: "required",
            timeout: TIME_LIMIT,
        },
    })) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAssertionResponse;

    return {
        credential_id: credential.id,
        client_data: toText(response.clientDataJSON),
        authenticator_data: toText(response.authenticatorData),
        signature: toText(response.signature),
    };
}

/** Opens the records and says which page to go to. */
export async function unlock(): Promise<string> {
    const { data } = await axios.post<{ redirect: string }>(
        `${RECORDS_LOCK}/unlock/device`,
        await answer(`${RECORDS_LOCK}/challenge`),
    );

    return data.redirect;
}

/** Signs in whoever this device belongs to and says which page to go to. */
export async function signInWithDevice(): Promise<string> {
    const { data } = await axios.post<{ redirect: string }>(
        "/login/device",
        await answer("/login/device/challenge"),
    );

    return data.redirect;
}

/** Proves that the signed-in person is the one holding this device. */
export function confirmWithDevice(): Promise<DeviceAnswer> {
    return answer(`${SIGN_IN_DEVICES}/challenge`);
}

const DEVICE_NAMES: [RegExp, string][] = [
    [/iPhone/, "iPhone"],
    [/iPad/, "iPad"],
    [/Android/, "Android"],
    [/Windows/, "Windows"],
    [/Mac/, "Mac"],
];

export function thisDevice(): string {
    return (
        DEVICE_NAMES.find(([pattern]) =>
            pattern.test(navigator.userAgent),
        )?.[1] ?? "Device"
    );
}
