import axios from "axios";

type Challenge = {
    challenge: string;
    site: { id: string; name: string };
    user: { id: string; name: string };
    algorithms: number[];
    credentials: string[];
};

const TIME_LIMIT = 120_000;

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

async function challenge(): Promise<Challenge> {
    return (await axios.post<Challenge>("/patient/security/challenge")).data;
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
): Promise<void> {
    const {
        challenge: value,
        site,
        user,
        algorithms,
        credentials,
    } = await challenge();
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
            },
            timeout: TIME_LIMIT,
        },
    })) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAttestationResponse;

    await axios.post("/patient/security/devices", {
        password,
        device_name: deviceName,
        credential_id: credential.id,
        public_key: toText(response.getPublicKey()!),
        client_data: toText(response.clientDataJSON),
        authenticator_data: toText(response.getAuthenticatorData()),
    });
}

/** Opens the records and says which page to go to. */
export async function unlock(): Promise<string> {
    const { challenge: value, site, credentials } = await challenge();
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
    const { data } = await axios.post<{ redirect: string }>(
        "/patient/security/unlock/device",
        {
            credential_id: credential.id,
            client_data: toText(response.clientDataJSON),
            authenticator_data: toText(response.authenticatorData),
            signature: toText(response.signature),
        },
    );

    return data.redirect;
}
